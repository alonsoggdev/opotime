<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Calendario de estudio: creación desde la app, sincronización con la fecha del examen y el progreso real,
 * edición de días y herramientas MCP.
 *
 * @internal
 */
final class StudyPlanTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private const TODAY = '2027-01-11';   // lunes

    private int $userId;
    private int $examId;
    private string $token;
    /** @var array<int, int> número de tema => topic_id */
    private array $topicIds = [];
    /** @var array<string, int> */
    private array $blockIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        service('studyPlan')->setToday(self::TODAY);

        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'email'      => 'plan@example.com',
            'password'   => '',
            'role_id'    => (int) $this->db->table('roles')->where('name', 'user')->get()->getRow()?->id
                ?: (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => $now,
        ]);
        $this->userId = (int) $this->db->insertID();

        $this->token = bin2hex(random_bytes(16));
        $this->db->table('user_tokens')->insert([
            'user_id' => $this->userId, 'token' => $this->token, 'expires_at' => date('Y-m-d H:i:s', time() + 3600), 'created_at' => $now,
        ]);

        $this->db->table('processes')->insert([
            'user_id' => $this->userId, 'name' => 'Convocatoria 2027', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $processId = (int) $this->db->insertID();
        $this->db->table('exams')->insert([
            'process_id' => $processId, 'name' => 'Primer ejercicio', 'type' => 'test', 'position' => 1, 'is_eliminatory' => 1,
            'exam_date' => '2027-05-17', 'test_question_count' => 100, 'test_duration_minutes' => 90, 'status' => 'pending',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->examId = (int) $this->db->insertID();

        // Dos bloques de 12 y 20 temas, con preguntas en el banco
        $number = 0;
        foreach (['Bloque A' => 12, 'Bloque B' => 20] as $block => $count) {
            $this->db->table('topic_categories')->insert(['name' => $block, 'created_at' => $now, 'updated_at' => $now]);
            $this->blockIds[$block] = (int) $this->db->insertID();
            for ($i = 0; $i < $count; $i++) {
                $number++;
                $this->db->table('topics')->insert([
                    'title' => "Tema {$number}", 'topic_number' => $number, 'category_id' => $this->blockIds[$block],
                    'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $topicId = (int) $this->db->insertID();
                $this->db->table('user_topics')->insert([
                    'user_id' => $this->userId, 'topic_id' => $topicId, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->topicIds[$number] = $topicId;

                for ($q = 0; $q < 3; $q++) {
                    $this->db->table('questions')->insert([
                        'user_id' => $this->userId, 'statement' => "Pregunta {$q} del tema {$number}", 'topic_id' => $topicId,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $questionId = (int) $this->db->insertID();
                    foreach ([true, false, false] as $o => $correct) {
                        $this->db->table('question_options')->insert([
                            'question_id' => $questionId, 'text' => "Opción {$o}", 'is_correct' => (int) $correct, 'position' => $o + 1,
                        ]);
                    }
                }
            }
        }
    }

    protected function tearDown(): void
    {
        service('studyPlan')->setToday(null);
        parent::tearDown();
    }

    private function api(): self
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->token])->withBodyFormat('json');
    }

    private function json($response): array
    {
        return json_decode($response->getJSON(), true);
    }

    private function createPlan(): array
    {
        $response = $this->api()->post('api/study-plan', ['start_from_scratch' => true]);
        $response->assertStatus(201);

        return $this->json($response);
    }

    private function days(string $from = '2027-01-01', string $to = '2027-06-01'): array
    {
        $days = $this->json($this->api()->get("api/study-plan/calendar?from={$from}&to={$to}"))['days'];

        return array_column($days, null, 'date');
    }

    public function testCreatesPlanFromTomorrowUntilExam(): void
    {
        $state = $this->json($this->api()->get('api/study-plan'));
        $this->assertNull($state['plan']);
        $this->assertSame('2027-05-17', $state['target_exam']['exam_date']);

        $plan = $this->createPlan()['plan'];
        $this->assertSame('2027-01-12', $plan['start_date']);
        $this->assertSame(32, $plan['summary']['topics_total']);
        $this->assertSame(0, $plan['summary']['topics_unscheduled']);

        $days = $this->days();
        $this->assertArrayNotHasKey(self::TODAY, $days);
        $this->assertSame('nuevo', $days['2027-01-12']['type']);
        $this->assertSame($this->topicIds[1], $days['2027-01-12']['topics'][0]['topic_id']);
        $this->assertSame('descanso', $days['2027-01-17']['type']);   // domingo
        $this->assertSame('examen', $days['2027-05-17']['type']);
        $this->assertSame('festivo', $days['2027-03-26']['type']);    // Viernes Santo
        $this->assertArrayNotHasKey('2027-05-18', $days);

        // Cada tema sale como nuevo exactamente una vez, en orden y sin mezclar bloques en un día
        $seen = [];
        foreach ($days as $day) {
            $blocks = array_unique(array_column(array_filter($day['topics'], static fn ($t) => $day['type'] === 'nuevo'), 'block_id'));
            $this->assertLessThanOrEqual(1, count($blocks), $day['date']);
            if ($day['type'] === 'nuevo') {
                array_push($seen, ...array_column($day['topics'], 'topic_id'));
            }
        }
        $this->assertSame(array_values($this->topicIds), $seen);

        // Fase final con simulacros parciales y algún caso práctico, y descanso la víspera
        $types = array_count_values(array_column($days, 'type'));
        $this->assertGreaterThan(0, $types['simulacro_parcial'] ?? 0);
        $this->assertGreaterThan(0, $types['simulacro_bloque'] ?? 0);
        $this->assertSame('descanso', $days['2027-05-16']['type']);

        // Solo un plan por proceso
        $this->api()->post('api/study-plan', [])->assertStatus(400);
    }

    public function testTodayWithoutPlannedDayIsNullNotAnError(): void
    {
        // Sin calendario: "Hoy" pregunta igualmente y no debe dar error
        $response = $this->api()->get('api/study-plan/days/today');
        $response->assertStatus(200);
        $this->assertSame('null', trim($response->response()->getBody()));

        // El plan empieza mañana: hoy sigue sin día planificado
        $this->createPlan();
        $this->assertSame('null', trim($this->api()->get('api/study-plan/days/today')->response()->getBody()));
        $this->assertSame('2027-01-12', $this->json($this->api()->get('api/study-plan/days/2027-01-12'))['date']);
    }

    public function testExamDateChangeInProcessRegeneratesPlan(): void
    {
        $this->createPlan();
        $this->db->table('exams')->where('id', $this->examId)->update(['exam_date' => '2027-04-19']);

        $state = $this->json($this->api()->get('api/study-plan'));
        $this->assertSame('2027-04-19', $state['plan']['exam_date']);
        $days = $this->days();
        $this->assertSame('examen', $days['2027-04-19']['type']);
        $this->assertArrayNotHasKey('2027-05-17', $days);
    }

    public function testStudyingAheadPullsTheRestForward(): void
    {
        $this->createPlan();
        $before = $this->days();

        // Estudia hoy los temas 1 a 4 (Hoy deja un repaso "self")
        foreach ([1, 2, 3, 4] as $n) {
            $this->db->table('topic_reviews')->insert([
                'user_id' => $this->userId, 'topic_id' => $this->topicIds[$n], 'reviewed_at' => self::TODAY . ' 10:00:00',
                'performance_score' => 4, 'source' => 'self', 'new_interval_days' => 1, 'new_ease_factor' => 2.5, 'created_at' => self::TODAY . ' 10:00:00',
            ]);
        }
        $after = $this->days();
        $this->assertNotSame($before['2027-01-12']['topics'], $after['2027-01-12']['topics']);
        $this->assertSame($this->topicIds[5], $after['2027-01-12']['topics'][0]['topic_id']);
    }

    public function testFallingBehindKeepsThePastAndReschedules(): void
    {
        $this->createPlan();
        $before = $this->days();

        // Pasa una semana sin estudiar nada
        service('studyPlan')->setToday('2027-01-18');
        $after = $this->days();

        // El pasado no se toca y sale como no hecho
        $this->assertSame($before['2027-01-12']['topics'], $after['2027-01-12']['topics']);
        $this->assertSame('missed', $after['2027-01-12']['status']);
        // El tema 1 vuelve a tocar desde hoy
        $this->assertSame($this->topicIds[1], $after['2027-01-18']['topics'][0]['topic_id']);
        $state = $this->json($this->api()->get('api/study-plan'));
        $this->assertLessThan(0, $state['plan']['summary']['delta']);
        $this->assertSame(0, $state['plan']['summary']['topics_unscheduled']);
    }

    public function testManualEditsAreKeptOnRegenerate(): void
    {
        $this->createPlan();

        // Un festivo personal el miércoles y un tema movido a mano al jueves
        $this->api()->post('api/study-plan/exceptions', ['date' => '2027-01-13', 'type' => 'festivo', 'reason' => 'Boda'])->assertStatus(201);
        $days = $this->days();
        $this->assertSame('festivo', $days['2027-01-13']['type']);
        $tuesday = $days['2027-01-12']['topics'][0]['topic_id'];

        $moved = $this->json($this->api()->put('api/study-plan/days/2027-01-12', ['move_topic_ids' => [$tuesday], 'move_to' => '2027-01-15']));
        $this->assertNotContains($tuesday, array_column($moved['topics'], 'topic_id'));
        $friday = $this->days()['2027-01-15'];
        $this->assertTrue($friday['is_locked']);
        $this->assertContains($tuesday, array_column($friday['topics'], 'topic_id'));

        $this->api()->post('api/study-plan/regenerate', ['reason' => 'prueba'])->assertOK();
        $days = $this->days();
        $this->assertSame('festivo', $days['2027-01-13']['type']);
        $this->assertContains($tuesday, array_column($days['2027-01-15']['topics'], 'topic_id'));
        // Ningún tema se repite como nuevo
        $nuevos = [];
        foreach ($days as $day) {
            foreach ($day['topics'] as $t) {
                if ($t['role'] === 'nuevo') {
                    $nuevos[] = $t['topic_id'];
                }
            }
        }
        $this->assertSame(count($nuevos), count(array_unique($nuevos)));

        // Marcar hecho y la checklist
        $done = $this->json($this->api()->put('api/study-plan/days/2027-01-12', ['status' => 'done', 'checklist' => ['lectura' => true]]));
        $this->assertSame('done', $done['status']);
        $this->assertTrue(array_column($done['checklist'], 'done', 'key')['lectura']);

        // Los días pasados no se reorganizan
        $this->api()->put('api/study-plan/days/2027-01-05', ['type' => 'repaso'])->assertStatus(400);
    }

    public function testDayTestIsCreatedAndReused(): void
    {
        $this->createPlan();
        $first = $this->json($this->api()->post('api/study-plan/days/2027-01-12/test'));
        $this->assertGreaterThan(0, $first['test_id']);
        $this->assertStringContainsString('/tests?open=' . $first['test_id'], $first['app_url']);

        $day = $this->json($this->api()->get('api/study-plan/days/2027-01-12'));
        $this->assertSame($first['test_id'], $day['test']['test_attempt_id']);

        $again = $this->json($this->api()->post('api/study-plan/days/2027-01-12/test'));
        $this->assertSame($first['test_id'], $again['test_id']);
    }

    private function mcp(string $token, string $name, array $args = []): array
    {
        return json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $token])
            ->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])
            ->getJSON(), true)['result'];
    }

    public function testPaceWarnsWhenTheRealRhythmIsNotEnough(): void
    {
        $plan = $this->createPlan()['plan'];
        $this->assertSame('unknown', $plan['pace']['status']);

        // Cuatro semanas después solo se han visto 2 temas
        foreach ([1 => '2027-01-13', 2 => '2027-01-20'] as $number => $date) {
            $this->db->table('topic_reviews')->insert([
                'user_id' => $this->userId, 'topic_id' => $this->topicIds[$number], 'performance_score' => 8, 'source' => 'self',
                'reviewed_at' => $date . ' 10:00:00', 'created_at' => $date . ' 10:00:00', 'new_interval_days' => 5, 'new_ease_factor' => 2.5,
            ]);
        }
        service('studyPlan')->setToday('2027-02-08');
        $plan = $this->json($this->api()->get('api/study-plan'))['plan'];

        $this->assertSame('behind', $plan['pace']['status']);
        $this->assertLessThan(20, $plan['pace']['compliance']);
        $this->assertGreaterThan(10, $plan['pace']['topics_left_at_exam']);
        $this->assertStringContainsString('A tu ritmo real', implode(' ', $plan['warnings']));
    }

    public function testMcpCalendarTools(): void
    {
        $token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];

        $tools = json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $token])->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->getJSON(), true)['result']['tools'];
        $names = array_column($tools, 'name');
        foreach (['get_calendar_plan', 'get_calendar_day', 'regenerate_calendar_plan', 'update_calendar_day', 'set_block_pace', 'add_calendar_exception'] as $tool) {
            $this->assertContains($tool, $names);
        }

        // Sin plan: el asistente lo crea al regenerar
        $this->assertTrue($this->mcp($token, 'get_calendar_plan')['isError']);
        $created = $this->mcp($token, 'regenerate_calendar_plan')['structuredContent'];
        $this->assertSame('2027-01-12', $created['plan']['start_date']);

        $range = $this->mcp($token, 'get_calendar_plan', ['from' => '2027-01-12', 'to' => '2027-01-18'])['structuredContent'];
        $this->assertCount(7, $range['days']);

        $day = $this->mcp($token, 'get_calendar_day', ['date' => '2027-01-12'])['structuredContent'];
        $this->assertSame('nuevo', $day['type']);
        $this->assertNotEmpty($day['test']['create_practice_test_args']['topic_ids']);

        // Bloque A a 2 temas por día
        $paced = $this->mcp($token, 'set_block_pace', ['block_id' => $this->blockIds['Bloque A'], 'topics_per_day' => 2])['structuredContent'];
        $this->assertSame(2, array_column($paced['plan']['paces'], 'topics_per_day', 'block_id')[$this->blockIds['Bloque A']]);
        $this->assertCount(2, $this->mcp($token, 'get_calendar_day', ['date' => '2027-01-12'])['structuredContent']['topics']);

        // Vacaciones y quitarlas
        $this->mcp($token, 'add_calendar_exception', ['date' => '2027-02-01', 'until' => '2027-02-03', 'type' => 'descanso', 'reason' => 'Viaje']);
        $this->assertSame('descanso', $this->mcp($token, 'get_calendar_day', ['date' => '2027-02-02'])['structuredContent']['type']);
        $this->mcp($token, 'add_calendar_exception', ['date' => '2027-02-01', 'until' => '2027-02-03', 'remove' => true]);
        $this->assertNotSame('descanso', $this->mcp($token, 'get_calendar_day', ['date' => '2027-02-02'])['structuredContent']['type']);

        // Un día cambiado a mano
        $updated = $this->mcp($token, 'update_calendar_day', ['date' => '2027-01-14', 'type' => 'caso_practico', 'note' => 'Caso de la academia'])['structuredContent'];
        $this->assertSame('caso_practico', $updated['type']);
        $this->assertTrue($updated['is_locked']);

        // Nueva fecha de examen: cambia en Mi proceso y en el plan
        $moved = $this->mcp($token, 'regenerate_calendar_plan', ['exam_date' => '2027-06-14'])['structuredContent'];
        $this->assertSame('2027-06-14', $moved['plan']['exam_date']);
        $this->assertSame('2027-06-14', $this->db->table('exams')->where('id', $this->examId)->get()->getRow()->exam_date);
        $this->assertSame('caso_practico', $this->mcp($token, 'get_calendar_day', ['date' => '2027-01-14'])['structuredContent']['type']);
    }

    private function change(string $date, array $changes): array
    {
        $response = $this->api()->put("api/study-plan/days/{$date}", $changes);
        $response->assertOK();

        return $this->json($response);
    }

    // Tests creados y corregidos ese día
    private function solve(int $testId, string $date): void
    {
        $this->db->table('test_attempts')->where('id', $testId)->update(['status' => 'completed', 'completed_at' => "{$date} 12:00:00"]);
    }

    public function testDayCanMixSeveralTypes(): void
    {
        $this->createPlan();
        [$date, $blockA, $blockB] = ['2027-01-12', $this->blockIds['Bloque A'], $this->blockIds['Bloque B']];
        $new = $this->days()[$date]['topics'];

        // El simulacro y el caso se suman a los temas nuevos; sin decir nada, es del bloque del día
        $day = $this->change($date, ['types' => ['caso_practico', 'nuevo', 'simulacro_bloque']]);
        $this->assertSame(['nuevo', ['nuevo', 'simulacro_bloque', 'caso_practico']], [$day['type'], $day['types']]);
        $this->assertSame('Temas nuevos + Simulacro de bloque + Caso práctico', $day['label']);
        $this->assertSame($new, $day['topics']);
        $this->assertTrue($day['is_locked']);
        $activities = array_column($day['activities'], null, 'type');
        $this->assertSame([$blockA], array_column($activities['simulacro_bloque']['blocks'], 'block_id'));
        $this->assertContains('simulacro_bloque:simulacro', array_column($day['checklist'], 'key'));

        // Otro bloque y otro nº de preguntas
        $day        = $this->change($date, ['blocks' => ['simulacro_bloque' => [$blockB]], 'question_counts' => ['simulacro_bloque' => 25]]);
        $activities = array_column($day['activities'], null, 'type');
        $this->assertSame([[$blockB], 25], [$activities['simulacro_bloque']['test']['params']['block_ids'], $activities['simulacro_bloque']['question_count']]);

        // Se conserva al recalcular
        $this->api()->post('api/study-plan/regenerate', [])->assertOK();
        $this->assertSame($day, $this->days()[$date]);

        // Cada actividad tiene su test, y el día está hecho cuando lo están todas
        service('studyPlan')->setToday($date);
        $sim   = $this->json($this->api()->post("api/study-plan/days/{$date}/test", ['type' => 'simulacro_bloque']));
        $again = $this->json($this->api()->post("api/study-plan/days/{$date}/test", ['type' => 'simulacro_bloque']));
        $topic = $this->json($this->api()->post("api/study-plan/days/{$date}/test"));
        $this->assertSame($sim['test_id'], $again['test_id']);
        $this->assertNotSame($sim['test_id'], $topic['test_id']);
        $done = fn (): array => array_column($this->days()[$date]['activities'], 'done', 'type');
        $this->assertSame(['nuevo' => false, 'simulacro_bloque' => false, 'caso_practico' => false], $done());
        $this->solve($sim['test_id'], $date);
        $this->assertSame(['nuevo' => false, 'simulacro_bloque' => true, 'caso_practico' => false], $done());
        $this->db->table('topic_reviews')->insert([
            'user_id' => $this->userId, 'topic_id' => $new[0]['topic_id'], 'reviewed_at' => "{$date} 10:00:00", 'performance_score' => 8,
            'source' => 'self', 'new_interval_days' => 1, 'new_ease_factor' => 2.5, 'created_at' => "{$date} 10:00:00",
        ]);
        $this->assertSame('pending', $this->days()[$date]['status']);
        $this->db->table('practice_sessions')->insert([
            'user_id' => $this->userId, 'exam_id' => $this->examId, 'kind' => 'caso_practico', 'practiced_at' => "{$date} 18:00:00", 'created_at' => "{$date} 18:00:00",
        ]);
        $this->assertSame(['done', ['nuevo' => true, 'simulacro_bloque' => true, 'caso_practico' => true]], [$this->days()[$date]['status'], $done()]);
    }

    public function testRestDaysDoNotMix(): void
    {
        $this->createPlan();
        foreach ([['nuevo', 'descanso'], ['festivo', 'caso_practico'], ['examen'], ['examen', 'nuevo'], []] as $types) {
            $this->api()->put('api/study-plan/days/2027-01-13', ['types' => $types])->assertStatus(400);
        }
        // Pasar a descanso quita todo lo demás
        $this->change('2027-01-13', ['types' => ['nuevo', 'repaso_fallos']]);
        $day = $this->change('2027-01-13', ['types' => ['descanso']]);
        $this->assertSame([['descanso'], [], []], [$day['types'], $day['topics'], $day['activities']]);
        // Y de descanso se puede volver a juntar varias cosas
        $this->assertSame(['repaso_fallos', 'caso_practico'], $this->change('2027-01-13', ['types' => ['repaso_fallos', 'caso_practico']])['types']);
    }

    public function testNewTopicsCanBeAddedToAnyStudyDay(): void
    {
        $this->createPlan();
        $sim = array_values(array_filter($this->days(), static fn ($d) => $d['type'] === 'simulacro_bloque'))[0];

        // El plan pone los temas nuevos y el simulacro sigue siendo del mismo bloque
        $day = $this->change($sim['date'], ['types' => ['simulacro_bloque', 'nuevo']]);
        $this->assertSame(['nuevo', 'simulacro_bloque'], $day['types']);
        $this->assertNotEmpty($day['topics']);
        $this->assertSame(['nuevo'], array_values(array_unique(array_column($day['topics'], 'role'))));
        $this->assertSame($sim['blocks'], array_column($day['activities'], 'blocks', 'type')['simulacro_bloque']);
        $this->assertCount(32, array_unique(array_merge(...array_map(
            static fn ($d) => array_column(array_filter($d['topics'], static fn ($t) => $t['role'] === 'nuevo'), 'topic_id'),
            array_values($this->days()),
        ))));

        // Al quitar sus temas nuevos queda el simulacro, y añadir uno a mano los vuelve a juntar
        $day = $this->change($sim['date'], ['remove_topic_ids' => array_column($day['topics'], 'topic_id')]);
        $this->assertSame([['simulacro_bloque'], $sim['blocks']], [$day['types'], $day['blocks']]);
        $day = $this->change($sim['date'], ['add_new_topic_ids' => [$this->topicIds[30]]]);
        $this->assertSame([['nuevo', 'simulacro_bloque'], [30]], [$day['types'], array_column($day['topics'], 'number')]);

        // Mover un tema a un día con otra cosa no la quita
        $this->change('2027-01-15', ['types' => ['caso_practico']]);
        $this->change('2027-01-12', ['move_to' => '2027-01-15']);
        $this->assertSame(['nuevo', 'caso_practico'], $this->days()['2027-01-15']['types']);
    }

    public function testWeeklyReviewJoinsNewTopicsWithTheRecentOnes(): void
    {
        $this->createPlan();
        $before = $this->days();
        $recent = array_merge(...array_map(static fn ($d) => array_column($before[$d]['topics'], 'topic_id'), ['2027-01-12', '2027-01-13', '2027-01-14']));

        $day   = $this->change('2027-01-15', ['types' => ['nuevo', 'repaso']]);
        $roles = array_column($day['topics'], 'role', 'topic_id');
        $this->assertSame([['nuevo', 'repaso'], 'Temas nuevos y repaso'], [$day['types'], $day['label']]);
        $this->assertSame($recent, array_keys($roles, 'repaso', true));
        $this->assertNotEmpty(array_keys($roles, 'nuevo', true));
        // El sábado ya solo repasa lo del viernes
        $this->assertSame(array_keys($roles, 'nuevo', true), array_column($this->days()['2027-01-16']['topics'], 'topic_id'));

        // Quitar el repaso deja los temas nuevos, y al revés: el día de repaso admite temas nuevos sin perder los suyos
        $this->assertSame(array_keys($roles, 'nuevo', true), array_column($this->change('2027-01-15', ['types' => ['nuevo']])['topics'], 'topic_id'));
        $saturday = $this->days()['2027-01-16'];
        $mixed    = $this->change('2027-01-16', ['types' => ['repaso', 'nuevo']]);
        $this->assertEqualsCanonicalizing(
            array_column($saturday['topics'], 'topic_id'),
            array_column(array_filter($mixed['topics'], static fn ($t) => $t['role'] === 'repaso'), 'topic_id'),
        );
        $this->assertContains('nuevo', array_column($mixed['topics'], 'role'));
    }

    public function testBlockReviewWithNewTopics(): void
    {
        $this->createPlan();
        $day = $this->change('2027-01-12', ['types' => ['nuevo', 'repaso_bloque'], 'blocks' => ['repaso_bloque' => [$this->blockIds['Bloque B']]]]);
        $this->assertSame([['nuevo', 'repaso_bloque'], 1], [$day['types'], count($day['topics'])]);
        $this->assertSame([$this->blockIds['Bloque B']], $day['activities'][1]['test']['params']['block_ids']);

        // Con temas de ese bloque para repasar, se repasa tema a tema y lo cierra el test de todos
        $day = $this->change('2027-01-12', ['add_review_topic_ids' => [$this->topicIds[20], $this->topicIds[21]]]);
        $this->assertSame([['nuevo', 'repaso_bloque'], null], [$day['types'], $day['activities'][1]['test']]);
        $this->assertCount(3, $day['test']['params']['topic_ids']);
    }
}
