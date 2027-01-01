<?php

use App\Services\QuestionScheduleService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Sesión de hoy: repaso mixto, temas nuevos y test de cierre.
 *
 * @internal
 */
final class DailySessionTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private int $userId;
    private string $token;
    /** @var array<int, int> número de tema => topic_id */
    private array $topicIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'email' => 'sesion@example.com', 'password' => '',
            'role_id' => (int) $this->db->table('roles')->where('name', 'user')->get()->getRow()?->id ?: (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => $now,
        ]);
        $this->userId = (int) $this->db->insertID();
        $this->token  = bin2hex(random_bytes(16));
        $this->db->table('user_tokens')->insert([
            'user_id' => $this->userId, 'token' => $this->token, 'expires_at' => date('Y-m-d H:i:s', time() + 3600), 'created_at' => $now,
        ]);
        $this->db->table('processes')->insert(['user_id' => $this->userId, 'name' => 'Proceso', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->db->table('exams')->insert([
            'process_id' => (int) $this->db->insertID(), 'name' => 'Test', 'type' => 'test', 'position' => 1, 'is_eliminatory' => 1,
            'exam_date' => date('Y-m-d', strtotime('+200 days')), 'test_question_count' => 100, 'test_duration_minutes' => 100,
            'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('topic_categories')->insert(['name' => 'Bloque', 'created_at' => $now, 'updated_at' => $now]);
        $block = (int) $this->db->insertID();

        // 12 temas con 8 preguntas cada uno, menos el 9, que no tiene
        for ($n = 1; $n <= 12; $n++) {
            $this->db->table('topics')->insert(['title' => "Tema {$n}", 'topic_number' => $n, 'category_id' => $block, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $this->topicIds[$n] = (int) $this->db->insertID();
            $this->db->table('user_topics')->insert(['user_id' => $this->userId, 'topic_id' => $this->topicIds[$n], 'created_at' => $now, 'updated_at' => $now]);
            for ($q = 0; $n !== 9 && $q < 8; $q++) {
                $this->db->table('questions')->insert(['user_id' => $this->userId, 'statement' => "P{$q} T{$n}", 'topic_id' => $this->topicIds[$n], 'created_at' => $now, 'updated_at' => $now]);
                $question = (int) $this->db->insertID();
                foreach ([1, 0, 0] as $o => $correct) {
                    $this->db->table('question_options')->insert(['question_id' => $question, 'text' => "O{$o}", 'is_correct' => $correct, 'position' => $o + 1]);
                }
            }
        }
    }

    // Tema estudiado hace $daysAgo días cuyo repaso tocaba hace $overdue
    private function study(int $number, int $overdue, int $daysAgo = 40): void
    {
        $date = date('Y-m-d', strtotime("-{$daysAgo} days")) . ' 10:00:00';
        $due  = date('Y-m-d', strtotime("-{$overdue} days")) . ' 00:00:00';
        $this->db->table('user_topics')->where('topic_id', $this->topicIds[$number])->update([
            'status' => 'in_progress', 'study_count' => 1, 'interval_days' => 5, 'last_studied_at' => $date, 'next_review_at' => $due,
        ]);
        $this->db->table('topic_reviews')->insert([
            'user_id' => $this->userId, 'topic_id' => $this->topicIds[$number], 'performance_score' => 7, 'source' => 'self', 'reviewed_at' => $date, 'created_at' => $date,
            'new_interval_days' => 5, 'new_ease_factor' => 2.5,
        ]);
    }

    private function call_(string $method, string $path, array $body = []): array
    {
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $this->token])->withBodyFormat('json')->{$method}('api/' . $path, $body);

        return json_decode($response->getJSON(), true) ?? [];
    }

    private function preference(string $key, string $value): void
    {
        $this->call_('put', "preferences/{$key}", ['value' => $value]);
    }

    // Responde un test: bien todo salvo las preguntas de $wrong temas
    private function solve(int $testId, array $wrongTopics = []): array
    {
        $rows = $this->db->table('test_attempt_answers taa')->select('taa.question_id, q.topic_id')
            ->join('questions q', 'q.id = taa.question_id')->where('taa.test_attempt_id', $testId)->get()->getResultArray();
        $answers = [];
        foreach ($rows as $r) {
            $right     = in_array((int) $r['topic_id'], $wrongTopics, true) ? 0 : 1;
            $answers[] = [
                'question_id' => (int) $r['question_id'],
                'option_ids'  => [(int) $this->db->table('question_options')->where('question_id', $r['question_id'])->where('is_correct', $right)->get()->getRow()->id],
            ];
        }

        return $this->call_('post', "tests/{$testId}/complete", ['duration_seconds' => 60, 'answers' => $answers]);
    }

    public function testMixedReviewTakesTheMostOverdueTopicsFirst(): void
    {
        // El tema 8 es el más atrasado aunque sea el último por número
        foreach ([1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 6, 8 => 20] as $number => $overdue) {
            $this->study($number, $overdue);
        }
        $state = $this->call_('get', 'daily-session');

        $this->assertSame('pending', $state['review']['status']);
        $this->assertSame(25, $state['review']['question_count']);
        $this->assertSame([8, 6, 5, 4, 3], array_column($state['review']['topics'], 'number'));
        $this->assertSame(20, $state['review']['topics'][0]['days_overdue']);
        $this->assertSame(2, $state['review']['deferred']);
        $this->assertFalse($state['done']);

        // Se crea una vez y se reutiliza hasta terminarlo
        $test = $this->call_('post', 'daily-session/review-test');
        $this->assertSame(25, $test['question_count']);
        $this->assertSame($test['test_id'], $this->call_('post', 'daily-session/review-test')['test_id']);
        $this->assertSame('in_progress', $this->call_('get', 'daily-session')['review']['status']);

        $this->solve($test['test_id'], [$this->topicIds[8]]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame('done', $state['review']['status']);
        $this->assertSame(5, $state['mistakes']['count']);

        // El test mueve el próximo repaso de sus temas; los que no cabían siguen pendientes y salen en el siguiente
        $next = fn (int $n) => substr($this->db->table('user_topics')->where('topic_id', $this->topicIds[$n])->get()->getRow()->next_review_at, 0, 10);
        $this->assertGreaterThan(date('Y-m-d'), $next(6));
        $this->assertGreaterThan($next(8), $next(6));
        $this->assertSame([2, 1], array_column($state['review']['topics'], 'number'));
    }

    public function testFailedQuestionsComeBackInTheMixedReview(): void
    {
        $test = $this->call_('post', 'tests', ['mode' => 'topics', 'topic_ids' => [$this->topicIds[1]], 'question_count' => 4]);
        $this->solve($test['test']['id'], [$this->topicIds[1]]);

        $schedules = $this->db->table('question_schedules')->get()->getResultArray();
        $this->assertCount(4, $schedules);
        $this->assertSame(date('Y-m-d', strtotime('+1 day')), $schedules[0]['due_date']);
        $this->assertSame('none', $this->call_('get', 'daily-session')['review']['status']);

        // Al día siguiente vuelven, con un tope de 2 para no mover el repaso de un tema que no toca
        $this->db->table('question_schedules')->where('id >', 0)->update(['due_date' => date('Y-m-d')]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(2, $state['review']['failed_questions']);
        $this->assertSame([], $state['review']['topics']);

        $review = $this->call_('post', 'daily-session/review-test');
        $this->solve($review['test_id']);
        $steps = array_column($this->db->table('question_schedules')->orderBy('step')->get()->getResultArray(), 'step');
        $this->assertSame([0, 0, 1, 1], array_map('intval', $steps));

        // Rehacer el calendario desde el historial da lo mismo salvo las fechas tocadas a mano en este test
        (new QuestionScheduleService())->rebuildAll();
        $this->assertSame(4, $this->db->table('question_schedules')->countAllResults());
    }

    public function testNewTopicsAndClosingTestWithoutCalendar(): void
    {
        $this->study(9, 3);   // sin preguntas: se repasa a mano
        $state = $this->call_('get', 'daily-session');
        $this->assertSame('none', $state['review']['status']);
        $this->assertSame([9], array_column($state['manual_reviews'], 'number'));
        $this->assertSame([1, 2], array_column($state['new_topics'], 'number'));
        $this->assertSame(['pending', 16], [$state['closing']['status'], $state['closing']['question_count']]);

        $test = $this->call_('post', 'daily-session/closing-test');
        $this->assertSame($test['test_id'], $this->call_('post', 'daily-session/closing-test')['test_id']);
        $this->solve($test['test_id']);

        $state = $this->call_('get', 'daily-session');
        $this->assertSame('done', $state['closing']['status']);
        $this->assertSame([true, true], array_column($state['new_topics'], 'studied'));
        $this->assertFalse($state['done']);

        $this->call_('post', 'topic-reviews', ['topic_id' => $this->topicIds[9], 'performance_score' => 8]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([true], array_column($state['manual_reviews'], 'studied'));
        $this->assertTrue($state['done']);
    }

    public function testCalendarDayIsCompletedByItsClosingTest(): void
    {
        $this->call_('post', 'study-plan', ['start_date' => date('Y-m-d'), 'start_from_scratch' => true]);
        // Sea el día de la semana que sea, hoy toca el tema 3
        $planned = array_diff(array_column($this->call_('get', 'study-plan/days/today')['topics'], 'topic_id'), [$this->topicIds[3]]);
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), [
            'type' => 'nuevo', 'add_topic_ids' => [$this->topicIds[3]], 'remove_topic_ids' => array_values($planned),
        ]);

        $state = $this->call_('get', 'daily-session');
        $this->assertSame([3], array_column($state['new_topics'], 'number'));
        $this->assertSame('pending', $state['calendar']['status']);

        $test = $this->call_('post', 'daily-session/closing-test');
        $this->assertSame(8, $test['question_count']);
        $this->solve($test['test_id']);

        $state = $this->call_('get', 'daily-session');
        $this->assertSame('done', $state['calendar']['status']);
        $this->assertSame('done', $state['closing']['status']);
        $this->assertTrue($state['done']);
        $checks = array_column($state['calendar']['checklist'], 'done', 'key');
        $this->assertTrue($checks['estudiado']);
        $this->assertTrue($checks['test']);
    }

    public function testAvailableMinutesResizeTheSession(): void
    {
        foreach (range(1, 8) as $n) {
            $this->study($n, 1);
        }
        $this->preference('study_minutes', json_encode(array_fill_keys(range(1, 7), 120)));
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([120, 'weekday', 30], [$state['minutes']['available'], $state['minutes']['source'], $state['review']['question_count']]);

        $this->preference('study_minutes_today', json_encode(['date' => date('Y-m-d'), 'minutes' => 40]));
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([40, 'today', 10], [$state['minutes']['available'], $state['minutes']['source'], $state['review']['question_count']]);

        // El ajuste de otro día no cuenta
        $this->preference('study_minutes_today', json_encode(['date' => '2020-01-01', 'minutes' => 40]));
        $this->assertSame(120, $this->call_('get', 'daily-session')['minutes']['available']);
    }

    private function topics(array $numbers): array
    {
        return $this->call_('put', 'daily-session/topics', ['topic_ids' => array_map(fn ($n) => $this->topicIds[$n], $numbers)]);
    }

    public function testTopicsCanChangeDuringTheSessionWithoutCalendar(): void
    {
        $this->study(5, 3);
        $this->preference('daily_topics_goal', '1');
        $this->assertSame([1], array_column($this->call_('get', 'daily-session')['new_topics'], 'number'));

        // Cambiar el 1 por el 3 y añadir el 5, que ya estaba estudiado (repaso a mano)
        $state = $this->topics([3, 5]);
        $this->assertSame([3], array_column($state['new_topics'], 'number'));
        $this->assertSame([5], array_column($state['extra_topics'], 'number'));

        // El añadido se repasa con su propio test, no en el mixto, y entra en el cierre
        $this->assertSame('none', $state['review']['status']);
        $this->assertSame([$this->topicIds[3], $this->topicIds[5]], $state['closing']['topic_ids']);

        // Hecho el cierre, un tema añadido después necesita su propio test y otro cierre que los lleve todos
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        $state = $this->topics([2]);
        $this->assertSame([3, 2], array_column($state['new_topics'], 'number'));
        $this->assertSame([5], array_column($state['extra_topics'], 'number'));
        $this->assertSame(['pending', false], [$state['closing']['status'], $state['done']]);
        $this->assertSame(['done', 'pending'], array_column(array_column($state['new_topics'], 'test'), 'status'));
        $this->solve($this->topicTest(2)['test_id']);
        $this->assertSame('pending', $this->call_('get', 'daily-session')['closing']['status']);
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        // Los estudiados hoy no se pueden quitar
        $this->assertTrue($this->topics([])['done']);
        $this->assertSame([3, 2], array_column($this->topics([])['new_topics'], 'number'));

        $this->assertArrayHasKey('messages', $this->call_('put', 'daily-session/topics', ['topic_ids' => [999999]]));
        $this->assertArrayHasKey('messages', $this->call_('put', 'daily-session/topics', ['topic_ids' => 'x']));
    }

    private function topicTest(int $number): array
    {
        return $this->call_('post', 'daily-session/topic-test', ['topic_id' => $this->topicIds[$number]]);
    }

    private function questionIds(int $testId): array
    {
        return array_map('intval', array_column($this->db->table('test_attempt_answers')->where('test_attempt_id', $testId)->get()->getResultArray(), 'question_id'));
    }

    public function testEachTopicHasItsTestWhenThereAreSeveral(): void
    {
        // Más preguntas, para que el cierre no tenga que repetir ninguna
        foreach ([1, 2] as $n) {
            for ($q = 0; $q < 17; $q++) {
                $this->db->table('questions')->insert(['user_id' => $this->userId, 'statement' => "Más {$q}", 'topic_id' => $this->topicIds[$n], 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
                $question = (int) $this->db->insertID();
                foreach ([1, 0] as $o => $correct) {
                    $this->db->table('question_options')->insert(['question_id' => $question, 'text' => "O{$o}", 'is_correct' => $correct, 'position' => $o + 1]);
                }
            }
        }
        $this->call_('post', 'study-plan', ['start_date' => date('Y-m-d')]);
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), ['type' => 'nuevo', 'topic_ids' => [$this->topicIds[1], $this->topicIds[2], $this->topicIds[9]]]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([false, false, true], array_column($state['new_topics'], 'self_rated'));
        $this->assertSame([10, 10, null], array_map(static fn ($t) => $t['test']['question_count'] ?? null, $state['new_topics']));
        $this->assertArrayHasKey('messages', $this->topicTest(9));
        $this->assertArrayHasKey('messages', $this->topicTest(5));

        // El test del primero le da su nota, sin dar por hecho ni el otro tema ni el cierre
        $first = $this->topicTest(1);
        $this->assertSame([10, $first['test_id']], [$first['question_count'], $this->topicTest(1)['test_id']]);
        $this->assertSame('in_progress', $this->call_('get', 'daily-session')['new_topics'][0]['test']['status']);
        $this->solve($first['test_id'], [$this->topicIds[1]]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([true, false, false], array_column($state['new_topics'], 'studied'));
        $this->assertSame(['done', 'pending', 'pending'], [$state['new_topics'][0]['test']['status'], $state['new_topics'][1]['test']['status'], $state['closing']['status']]);
        $this->assertSame(1, $state['mistakes']['tests'][0]['topic_number']);
        $this->assertFalse(array_column($state['calendar']['checklist'], 'done', 'key')['test']);

        $second = $this->topicTest(2);
        $this->solve($second['test_id']);
        $this->call_('post', 'topic-reviews', ['topic_id' => $this->topicIds[9], 'performance_score' => 8]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['pending', false], [$state['closing']['status'], $state['done']]);

        // El cierre mezcla los dos con preguntas que no han salido hoy
        $closing = $this->call_('post', 'daily-session/closing-test');
        $this->assertSame(30, $closing['question_count']);
        $this->assertSame([], array_intersect($this->questionIds($closing['test_id']), $this->questionIds($first['test_id'])));
        $this->assertSame([], array_intersect($this->questionIds($closing['test_id']), $this->questionIds($second['test_id'])));
        $this->solve($closing['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['done', true], [$state['closing']['status'], $state['done']]);
        $this->assertTrue(array_column($state['calendar']['checklist'], 'done', 'key')['test']);
    }

    // Hoy es día de repaso de estos temas en el calendario
    private function reviewDay(array $numbers, int $questions = 10): void
    {
        $this->call_('post', 'study-plan', ['start_date' => date('Y-m-d')]);
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), [
            'type' => 'repaso', 'topic_ids' => array_map(fn ($n) => $this->topicIds[$n], $numbers), 'question_count' => $questions,
        ]);
    }

    public function testReviewDayGoesTopicByTopicBeforeItsFinalTest(): void
    {
        foreach ([1, 2, 9] as $n) {
            $this->study($n, 1, 5);
        }
        $this->reviewDay([1, 2, 9]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([1, 2, 9], array_column($state['review_topics'], 'number'));
        $this->assertSame([8, 8, null], array_map(static fn ($t) => $t['test']['question_count'] ?? null, $state['review_topics']));
        // Se repasan en el paso 2, no en el mixto ni a mano
        $this->assertSame([[], [], null], [$state['review']['topics'], $state['manual_reviews'], $state['closing']]);

        // El test de un tema no completa el día
        $this->solve($this->topicTest(1)['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([true, false, false], array_column($state['review_topics'], 'studied'));
        $this->assertSame('pending', $state['calendar']['status']);

        // El test final completa el día en el calendario, pero no sustituye al de cada tema
        $final = $this->call_('post', 'study-plan/days/' . date('Y-m-d') . '/test');
        $this->assertSame(10, $final['question_count']);
        $this->assertSame($final['test_id'], $this->call_('post', 'study-plan/days/' . date('Y-m-d') . '/test')['test_id']);
        $this->solve($final['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame('done', $state['calendar']['status']);
        $this->assertSame(['done', 'pending'], array_column(array_filter(array_column($state['review_topics'], 'test')), 'status'));
        $this->assertFalse($state['done']);

        $this->solve($this->topicTest(2)['test_id']);
        $this->call_('post', 'topic-reviews', ['topic_id' => $this->topicIds[9], 'performance_score' => 8]);
        $this->assertTrue($this->call_('get', 'daily-session')['done']);
    }

    public function testReviewDayLeavesTimeToRead(): void
    {
        foreach (range(1, 6) as $n) {
            $this->study($n, 1, 5);
        }
        $this->preference('study_minutes', json_encode(array_fill_keys(range(1, 7), 120)));
        $this->reviewDay([1, 2, 3]);
        $state = $this->call_('get', 'daily-session');
        // 34 preguntas del día = 41 min; de los 79 restantes, 18 de repaso mixto y el resto para los apuntes
        $this->assertSame(15, $state['review']['question_count']);
        $this->assertGreaterThanOrEqual(55, $state['minutes']['new_topics']);

        // Con muchos temas, el test de cada uno es más corto
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), ['topic_ids' => array_map(fn ($n) => $this->topicIds[$n], range(1, 6))]);
        $this->assertSame(array_fill(0, 6, 5), array_column(array_column($this->call_('get', 'daily-session')['review_topics'], 'test'), 'question_count'));
    }

    public function testReviewDayWithOneTopicOnlyHasItsDayTest(): void
    {
        $this->study(1, 1, 5);
        $this->reviewDay([1], 8);
        $this->assertNull($this->call_('get', 'daily-session')['review_topics'][0]['test']);
        $test = $this->topicTest(1);
        $this->assertSame($test['test_id'], $this->call_('post', 'study-plan/days/' . date('Y-m-d') . '/test')['test_id']);
        $this->solve($test['test_id']);
        $this->assertTrue($this->call_('get', 'daily-session')['done']);
    }

    public function testDayMixesNewTopicsAndReviews(): void
    {
        $this->study(1, 1, 5);
        $this->study(2, 1, 5);
        $this->reviewDay([1, 2]);
        $today = date('Y-m-d');
        $roles = static fn (array $day): array => array_column($day['topics'], 'role', 'number');

        // Mover un tema nuevo a hoy conserva el repaso
        $from = $this->db->table('study_plan_day_topics dt')->select('d.date, dt.topic_id')->join('study_plan_days d', 'd.id = dt.day_id')
            ->where('d.date >', $today)->where('dt.role', 'nuevo')->where('dt.topic_id', $this->topicIds[3])->get()->getRow();
        $this->call_('put', "study-plan/days/{$from->date}", ['move_topic_ids' => [$this->topicIds[3]], 'move_to' => $today]);
        $day = $this->call_('get', 'study-plan/days/today');
        $this->assertSame(['nuevo', 'Temas nuevos y repaso', [1 => 'repaso', 2 => 'repaso', 3 => 'nuevo']], [$day['type'], $day['label'], $roles($day)]);

        // Desde la sesión de hoy se quita el nuevo y vuelve a ser un repaso, y al revés
        $state = $this->topics([]);
        $this->assertSame(['repaso', 'pending', [1, 2]], [$state['calendar']['type'], $state['calendar']['status'], array_column($state['review_topics'], 'number')]);
        $state = $this->topics([3]);
        $this->assertSame([[3], [1, 2], []], [array_column($state['new_topics'], 'number'), array_column($state['review_topics'], 'number'), $state['extra_topics']]);
        $this->assertSame([[], []], [$state['review']['topics'], $state['manual_reviews']]);
        $this->assertEqualsCanonicalizing([$this->topicIds[1], $this->topicIds[2], $this->topicIds[3]], $state['closing']['topic_ids']);

        // Cada tema tiene su test; el día se completa con el de cierre
        foreach ([3, 1, 2] as $n) {
            $this->solve($this->topicTest($n)['test_id']);
        }
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['pending', 'pending', false], [$state['calendar']['status'], $state['closing']['status'], $state['done']]);
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['done', 'done', true], [$state['calendar']['status'], $state['closing']['status'], $state['done']]);
    }

    public function testAddedTopicsAreNewOrReviewDependingOnTheirProgress(): void
    {
        $today = date('Y-m-d');
        $put   = fn (array $changes): array => array_column($this->call_('put', "study-plan/days/{$today}", $changes)['topics'], 'role', 'number');
        $this->call_('post', 'study-plan', ['start_date' => $today, 'start_from_scratch' => false]);
        $this->study(1, 1, 5);
        $ids = $this->topicIds;

        // El 1 ya está visto: aunque el día sea de temas nuevos, entra como repaso
        $this->assertSame([4 => 'nuevo'], $put(['type' => 'nuevo', 'topic_ids' => [$ids[4]]]));
        $this->assertSame([4 => 'nuevo', 1 => 'repaso'], $put(['add_topic_ids' => [$ids[1]]]));
        // Y se puede cambiar de papel
        $this->assertSame([4 => 'nuevo', 1 => 'nuevo'], $put(['add_new_topic_ids' => [$ids[1]]]));
        $this->assertSame([4 => 'nuevo', 1 => 'repaso'], $put(['add_review_topic_ids' => [$ids[1]]]));
        // Quitado el nuevo queda un día de repaso, y uno sin empezar lo vuelve mixto
        $this->assertSame([1 => 'repaso'], $put(['remove_topic_ids' => [$ids[4]]]));
        $this->assertSame('repaso', $this->call_('get', 'study-plan/days/today')['type']);
        $this->assertSame([1 => 'repaso', 5 => 'nuevo'], $put(['add_topic_ids' => [$ids[5]]]));
    }

    public function testReviewDayDoneByHandAsksForNothingElse(): void
    {
        $this->study(1, 1, 5);
        $this->study(2, 1, 5);
        $this->reviewDay([1, 2]);
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), ['status' => 'done']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([[], true], [$state['review_topics'], $state['done']]);
    }

    public function testSingleTopicOnlyHasTheClosingTest(): void
    {
        $this->topics([4]);
        $state = $this->call_('get', 'daily-session');
        $this->assertNull($state['new_topics'][0]['test']);
        $test = $this->topicTest(4);
        $this->assertSame($test['test_id'], $this->call_('post', 'daily-session/closing-test')['test_id']);
        $this->solve($test['test_id']);
        $this->assertTrue($this->call_('get', 'daily-session')['done']);
    }

    public function testChangingTopicsUpdatesTheCalendar(): void
    {
        $this->assertArrayHasKey('plan', $this->call_('post', 'study-plan', ['start_date' => date('Y-m-d')]));
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), ['type' => 'nuevo', 'topic_ids' => [$this->topicIds[1]]]);
        $first = $this->call_('post', 'daily-session/closing-test')['test_id'];
        $this->assertSame('in_progress', $this->call_('get', 'daily-session')['closing']['status']);

        // El test empezado ya no es de los temas de hoy: se prepara otro
        $state = $this->topics([4, 2]);
        $this->assertSame([4, 2], array_column($state['new_topics'], 'number'));
        $this->assertSame([4, 2], array_column($state['calendar']['topics'], 'number'));
        $this->assertSame('pending', $state['closing']['status']);
        $second = $this->call_('post', 'daily-session/closing-test')['test_id'];
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $this->call_('post', 'daily-session/closing-test')['test_id']);

        // El tema quitado pasa a otro día y los de hoy no se repiten
        $future = $this->db->table('study_plan_day_topics dt')->select('dt.topic_id')->join('study_plan_days d', 'd.id = dt.day_id')
            ->where('d.date >', date('Y-m-d'))->where('dt.role', 'nuevo')->get()->getResultArray();
        $future = array_map('intval', array_column($future, 'topic_id'));
        $this->assertContains($this->topicIds[1], $future);
        $this->assertNotContains($this->topicIds[4], $future);

        // Sin temas, el calendario no vuelve a llenar el día
        $state = $this->topics([]);
        $this->assertSame([], $state['new_topics']);
        $this->assertSame('skipped', $state['calendar']['status']);
        $this->assertSame([], $this->call_('get', 'daily-session')['new_topics']);
        $this->assertTrue($state['done']);
        $this->assertSame('pending', $this->topics([1])['calendar']['status']);
    }

    private function mcp(string $name, array $args): array
    {
        $token    = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $token])->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]]);

        return json_decode($response->getJSON(), true)['result'];
    }

    private function ids(int ...$numbers): array
    {
        return array_map(fn ($n) => $this->topicIds[$n], $numbers);
    }

    private function topicRow(int $number): array
    {
        return $this->db->table('user_topics')->where('topic_id', $this->topicIds[$number])->get()->getRowArray();
    }

    public function testClosingNeedsATestWithEveryTopicOfTheDay(): void
    {
        $today = date('Y-m-d');
        $this->call_('post', 'study-plan', ['start_date' => $today]);
        $this->call_('put', "study-plan/days/{$today}", ['type' => 'nuevo', 'topic_ids' => $this->ids(1, 2, 3)]);
        $checks = static fn (array $state): bool => array_column($state['calendar']['checklist'], 'done', 'key')['test'];

        // Un test de dos de los tres temas no es el cierre
        $this->solve($this->mcp('create_practice_test', ['topic_ids' => $this->ids(1, 2), 'question_count' => 10, 'balanced' => true])['structuredContent']['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['pending', false], [$state['closing']['status'], $checks($state)]);

        // Uno preparado por el asistente con todos, sí
        $this->solve($this->mcp('create_practice_test', $state['calendar']['test']['create_practice_test_args'])['structuredContent']['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['done', true], [$state['closing']['status'], $checks($state)]);
    }

    public function testClosingIgnoresTopicsWithoutQuestions(): void
    {
        $today = date('Y-m-d');
        $this->call_('post', 'study-plan', ['start_date' => $today]);
        $this->call_('put', "study-plan/days/{$today}", ['type' => 'nuevo', 'topic_ids' => $this->ids(1, 2, 9)]);
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['done', true], [$state['closing']['status'], array_column($state['calendar']['checklist'], 'done', 'key')['test']]);
    }

    public function testReviewDayTestNeedsEveryTopic(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->study($n, 1, 5);
        }
        $this->reviewDay([1, 2]);
        $this->solve($this->call_('post', 'study-plan/days/' . date('Y-m-d') . '/test')['test_id']);
        $this->assertSame('done', $this->call_('get', 'study-plan/days/today')['status']);

        // Con otro tema, el test enlazado ya no los lleva todos
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), ['add_review_topic_ids' => $this->ids(3)]);
        $this->assertSame('pending', $this->call_('get', 'study-plan/days/today')['status']);
    }

    public function testMarkedTopicsCountAsTheirOwnTest(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->study($n, 1, 5);
        }
        $this->reviewDay([1, 2, 3]);
        $today = date('Y-m-d');

        // El test que mezcla los tres completa el día, pero no el test de cada tema
        $test = $this->mcp('create_practice_test', ['topic_ids' => $this->ids(1, 2, 3), 'question_count' => 12, 'balanced' => true])['structuredContent']['test_id'];
        $this->assertTrue($this->mcp('mark_topics_studied', ['date' => $today, 'topic_ids' => $this->ids(1), 'test_id' => $test])['isError']);   // sin corregir
        $this->solve($test, $this->ids(2));
        $this->assertSame([false, false, false], array_column($this->call_('get', 'daily-session')['review_topics'], 'studied'));
        $before = $this->topicRow(2);

        $args   = ['date' => $today, 'topic_ids' => $this->ids(1, 2), 'test_id' => $test];
        $result = $this->mcp('mark_topics_studied', $args)['structuredContent'];
        $this->assertSame([null, null], array_column($result['marked'], 'review_score'));
        $this->assertSame([[], false], [$result['not_in_session'], $result['session_done']]);
        // El test ya había movido su repaso: no cuenta dos veces, tampoco al repetir la llamada
        $this->mcp('mark_topics_studied', $args);
        $this->assertSame($before, $this->topicRow(2));

        $state = $this->call_('get', 'daily-session');
        $this->assertSame([true, true, false], array_column($state['review_topics'], 'studied'));
        $this->assertSame(['done', 'done', 'pending'], array_column(array_column($state['review_topics'], 'test'), 'status'));
        $this->assertTrue($this->mcp('mark_topics_studied', ['date' => $today, 'topic_ids' => $this->ids(3)])['structuredContent']['session_done']);
    }

    public function testMarkingWithoutTestSchedulesTheReview(): void
    {
        $today = date('Y-m-d');
        $this->call_('post', 'study-plan', ['start_date' => $today]);
        $this->call_('put', "study-plan/days/{$today}", ['type' => 'nuevo', 'topic_ids' => $this->ids(1, 2)]);

        $result = $this->mcp('mark_topics_studied', ['date' => $today, 'topic_ids' => $this->ids(1, 2, 5)])['structuredContent'];
        $this->assertEquals([8, 8, 8], array_column($result['marked'], 'review_score'));
        $this->assertSame($this->ids(5), $result['not_in_session']);
        // Con varios temas, el cierre sigue pendiente
        $this->assertSame(['pending', false], [$result['closing_status'], $result['session_done']]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([true, true], array_column($state['new_topics'], 'studied'));
        $this->assertSame(['done', 'done'], array_column(array_column($state['new_topics'], 'test'), 'status'));
        $this->assertSame('in_progress', $this->topicRow(1)['status']);
        $this->assertGreaterThan($today, substr($this->topicRow(1)['next_review_at'], 0, 10));

        // Un test hecho después manda sobre el 8
        $test = $this->call_('post', 'tests', ['mode' => 'topics', 'topic_ids' => $this->ids(1), 'question_count' => 5])['test'];
        $this->assertEquals(0, $this->solve((int) $test['id'], $this->ids(1))['topic_summary'][0]['review_score']);
        $this->assertSame(0, (int) $this->topicRow(1)['study_count']);
    }

    public function testMarkingTheOnlyTopicFinishesTheDay(): void
    {
        $today = date('Y-m-d');
        $this->call_('post', 'study-plan', ['start_date' => $today]);
        $this->call_('put', "study-plan/days/{$today}", ['type' => 'nuevo', 'topic_ids' => $this->ids(1)]);
        $result = $this->mcp('mark_topics_studied', ['date' => $today, 'topic_ids' => $this->ids(1)])['structuredContent'];
        $this->assertSame(['done', 'done', true], [$result['calendar_status'], $result['closing_status'], $result['session_done']]);
    }

    public function testMarkingAPastDayKeepsLaterReviews(): void
    {
        $this->study(1, 0, 10);
        $last   = $this->topicRow(1)['last_studied_at'];
        $past   = date('Y-m-d', strtotime('-20 days'));
        $result = $this->mcp('mark_topics_studied', ['date' => $past, 'topic_ids' => $this->ids(1)])['structuredContent'];
        $this->assertSame($past, $result['date']);
        $this->assertArrayNotHasKey('session_done', $result);
        $this->assertSame([$last, 2], [$this->topicRow(1)['last_studied_at'], (int) $this->topicRow(1)['study_count']]);
    }

    public function testMarkingRejectsWrongArguments(): void
    {
        $today = date('Y-m-d');
        $test  = $this->call_('post', 'tests', ['mode' => 'topics', 'topic_ids' => $this->ids(1), 'question_count' => 5])['test'];
        $this->solve((int) $test['id']);
        foreach ([
            ['date' => 'ayer', 'topic_ids' => $this->ids(1)],
            ['date' => date('Y-m-d', strtotime('+1 day')), 'topic_ids' => $this->ids(1)],
            ['date' => $today, 'topic_ids' => []],
            ['date' => $today, 'topic_ids' => [999999]],
            ['date' => $today, 'topic_ids' => $this->ids(1), 'test_id' => 999999],
            ['date' => $today, 'topic_ids' => $this->ids(1, 2), 'test_id' => (int) $test['id']],
            ['date' => date('Y-m-d', strtotime('-1 day')), 'topic_ids' => $this->ids(1), 'test_id' => (int) $test['id']],
        ] as $args) {
            $this->assertTrue($this->mcp('mark_topics_studied', $args)['isError'] ?? false, json_encode($args));
        }
        $this->assertSame(0, $this->db->table('topic_study_marks')->countAllResults());
    }

    public function testBalancedPracticeTestSplitsQuestionsEvenly(): void
    {
        $test = $this->mcp('create_practice_test', ['topic_ids' => $this->ids(1, 2, 3), 'question_count' => 12, 'balanced' => true])['structuredContent'];
        $rows = $this->db->table('test_attempt_answers taa')->select('q.topic_id, COUNT(*) AS n')->join('questions q', 'q.id = taa.question_id')
            ->where('taa.test_attempt_id', $test['test_id'])->groupBy('q.topic_id')->get()->getResultArray();
        $this->assertSame([4, 4, 4], array_map('intval', array_column($rows, 'n')));
    }

    private function questionsOf(int ...$numbers): array
    {
        return array_map('intval', array_column(
            $this->db->table('questions')->select('id')->whereIn('topic_id', $this->ids(...$numbers))->orderBy('id')->get()->getResultArray(),
            'id',
        ));
    }

    // Hace un test parcial con todas las preguntas de esos temas (lo que más se parece al suyo) y comprueba que
    // ni el calendario, ni la sesión de hoy, ni los temas cambian al prepararlo o al corregirlo
    private function assertPartialTestChangesNothing(int ...$numbers): void
    {
        $snapshot = function (): array {
            $state = $this->call_('get', 'daily-session');
            // Los fallos del test sí salen en la lista de fallos de hoy
            unset($state['mistakes']);

            return [
                $state,
                $this->call_('get', 'study-plan/days/today'),
                $this->db->table('user_topics')->orderBy('id')->get()->getResultArray(),
                $this->db->table('topic_reviews')->countAllResults(),
                $this->db->table('topic_study_marks')->countAllResults(),
            ];
        };
        $before = $snapshot();
        $testId = $this->mcp('create_practice_test', ['question_ids' => $this->questionsOf(...$numbers)])['structuredContent']['test_id'];
        $this->assertSame($before, $snapshot());
        $this->assertSame([], $this->solve($testId, $this->ids($numbers[0]))['topic_summary']);
        $this->assertSame($before, $snapshot());
    }

    public function testPartialTestDoesNotFinishNewTopics(): void
    {
        $today = date('Y-m-d');
        $this->call_('post', 'study-plan', ['start_date' => $today]);
        foreach ([[1], [1, 2]] as $numbers) {
            $this->call_('put', "study-plan/days/{$today}", ['type' => 'nuevo', 'topic_ids' => $this->ids(...$numbers)]);
            $this->assertPartialTestChangesNothing(1);
            $this->assertPartialTestChangesNothing(...$numbers);
        }
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['pending', 'pending', false], [$state['closing']['status'], $state['calendar']['status'], $state['new_topics'][0]['studied']]);

        // El de verdad sí lo completa
        $this->solve($this->mcp('create_practice_test', $state['calendar']['test']['create_practice_test_args'])['structuredContent']['test_id']);
        $this->assertSame('done', $this->call_('get', 'daily-session')['closing']['status']);
    }

    public function testPartialTestDoesNotFinishReviews(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->study($n, 1, 5);
        }
        $this->reviewDay([1, 2]);
        $this->assertPartialTestChangesNothing(1);
        $this->assertPartialTestChangesNothing(1, 2);
    }

    public function testPartialTestDoesNotFinishOtherActivities(): void
    {
        $today = date('Y-m-d');
        $block = (int) $this->db->table('topic_categories')->get()->getRow()->id;
        $this->call_('post', 'study-plan', ['start_date' => $today]);
        foreach (['simulacro_bloque', 'repaso_bloque', 'simulacro_parcial', 'repaso_fallos'] as $type) {
            $this->call_('put', "study-plan/days/{$today}", ['type' => $type, 'topic_ids' => []] + (str_ends_with($type, 'bloque') ? ['block_ids' => [$block]] : []));
            $this->assertSame([$type, 'pending'], [$this->call_('get', 'study-plan/days/today')['type'], $this->call_('get', 'study-plan/days/today')['status']]);
            $this->assertPartialTestChangesNothing(1, 2);
        }
    }

    public function testPartialTestDoesNotFinishTheSessionWithoutCalendar(): void
    {
        $this->assertPartialTestChangesNothing(1, 2, 3);
    }

    public function testPartialTestRecordsFailuresAndStats(): void
    {
        $ids    = $this->questionsOf(1);
        $testId = $this->mcp('create_practice_test', ['question_ids' => $ids, 'title' => 'Lo de hoy'])['structuredContent']['test_id'];
        $result = $this->solve($testId, $this->ids(1))['test'];
        $this->assertSame(['completed', 8, 'Lo de hoy'], [$result['status'], (int) $result['wrong_count'], $result['title']]);

        // Vuelven a tocar mañana, como las de cualquier test
        $due = $this->db->table('question_schedules')->whereIn('question_id', $ids)->get()->getResultArray();
        $this->assertSame([date('Y-m-d', strtotime('+1 day'))], array_values(array_unique(array_column($due, 'due_date'))));
        $this->assertCount(8, $due);

        $stats = $this->call_('get', 'tests')['stats'];
        $this->assertSame([1, 8], [$stats['summary']['completed'], $stats['by_topic'][0]['total']]);
        $this->assertSame(8, $this->call_('get', 'daily-session')['mistakes']['count']);
        $this->assertSame('Lo de hoy', $this->mcp('list_tests', [])['structuredContent']['tests'][0]['title']);
    }

    // Recalcular el SM-2 no mezcla un test parcial con otro corregido en el mismo segundo
    public function testRecalculationIgnoresPartialTests(): void
    {
        $topic   = (int) $this->call_('post', 'tests', ['mode' => 'topics', 'topic_ids' => $this->ids(1), 'question_count' => 8])['test']['id'];
        $partial = $this->mcp('create_practice_test', ['question_ids' => $this->questionsOf(1)])['structuredContent']['test_id'];
        $this->solve($topic);
        $this->solve($partial, $this->ids(1));
        $this->db->query('UPDATE test_attempts SET completed_at = (SELECT MAX(reviewed_at) FROM topic_reviews)');
        $before = $this->topicRow(1);
        (new \App\Services\SM2HistoryService())->recalculateUser($this->userId);
        $this->assertSame([$before['study_count'], $before['interval_days']], [$this->topicRow(1)['study_count'], $this->topicRow(1)['interval_days']]);
        $this->assertEquals(10, $this->db->table('topic_reviews')->get()->getRow()->performance_score);
    }

    public function testFocusSessionRecordsItsTimeWithoutTopic(): void
    {
        $this->assertArrayNotHasKey('session', $this->call_('post', 'study-sessions', []));

        $session = $this->call_('post', 'study-sessions', ['daily' => true, 'pomodoro_enabled' => true])['session'];
        $this->assertNull($session['topic_id']);
        $this->assertSame(1, (int) $session['pomodoro_enabled']);

        $this->db->table('study_sessions')->where('id', $session['id'])->update(['started_at' => date('Y-m-d H:i:s', time() - 45 * 60)]);
        $ended = $this->call_('post', "study-sessions/{$session['id']}/end")['session'];
        $this->assertSame(45, (int) $ended['duration_minutes']);
        $this->assertSame(45, array_sum(array_column($this->call_('get', 'study-sessions/activity')['days'], 'minutes')));
    }

    public function testFreeSessionCountsWithoutReopeningTheDailySession(): void
    {
        $this->preference('daily_topics_goal', '1');
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        $this->assertTrue($this->call_('get', 'daily-session')['done']);

        $session = $this->call_('post', 'study-sessions', ['free' => true, 'pomodoro_enabled' => true])['session'];
        $this->assertNull($session['topic_id']);
        $this->assertSame(1, (int) $session['pomodoro_enabled']);

        // Un tema nuevo con su test y otro con nota puesta a mano
        $test = $this->call_('post', 'tests', ['mode' => 'topics', 'topic_ids' => [$this->topicIds[5]], 'category_ids' => [], 'include_untagged' => false, 'question_count' => 5])['test'];
        $this->solve((int) $test['id']);
        $this->call_('post', 'topic-reviews', ['topic_id' => $this->topicIds[9], 'performance_score' => 8]);

        foreach ([5, 9] as $number) {
            $row = $this->db->table('user_topics')->where('topic_id', $this->topicIds[$number])->get()->getRowArray();
            $this->assertSame(1, (int) $row['study_count'], "Tema {$number}");
        }
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([1], array_column($state['new_topics'], 'number'));
        $this->assertTrue($state['done']);

        // Los temas de hoy se pueden seguir cambiando
        $this->assertSame([1, 3], array_column($this->topics([1, 3])['new_topics'], 'number'));

        $this->db->table('study_sessions')->where('id', $session['id'])->update(['started_at' => date('Y-m-d H:i:s', time() - 30 * 60)]);
        $this->assertSame(30, (int) $this->call_('post', "study-sessions/{$session['id']}/end")['session']['duration_minutes']);
        $this->assertSame(30, array_sum(array_column($this->call_('get', 'study-sessions/activity')['days'], 'minutes')));
    }

    public function testFreeSessionTests(): void
    {
        // Los temas 1 a 4 tienen 25 preguntas; el 5, 8; el 9, ninguna
        $now = date('Y-m-d H:i:s');
        foreach ([1, 2, 3, 4] as $n) {
            for ($q = 8; $q < 25; $q++) {
                $this->db->table('questions')->insert(['user_id' => $this->userId, 'statement' => "P{$q} T{$n}", 'topic_id' => $this->topicIds[$n], 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $create = fn (array $numbers): array => $this->call_('post', 'daily-session/free-test', ['topic_ids' => array_map(fn ($n) => $this->topicIds[$n], $numbers)]);
        // Preguntas de cada tema, de menos a más
        $split = function (array $numbers) use ($create): array {
            $rows = $this->db->table('test_attempt_answers taa')->select('q.topic_id, COUNT(*) AS n')->join('questions q', 'q.id = taa.question_id')
                ->where('taa.test_attempt_id', $create($numbers)['test_id'])->groupBy('q.topic_id')->get()->getResultArray();
            $counts = array_map('intval', array_column($rows, 'n'));
            sort($counts);

            return $counts;
        };

        $this->assertSame([20], $split([1]));
        $this->assertSame([8], $split([5]));
        $this->assertSame([10, 10], $split([1, 2]));
        $this->assertSame([10, 10, 10], $split([1, 2, 3]));
        $this->assertSame([7, 7, 8, 8], $split([1, 2, 3, 4]));
        // Un tema con menos preguntas no hace que los demás pasen de 10
        $this->assertSame([8, 10], $split([1, 5, 9]));
        $this->assertArrayNotHasKey('test_id', $create([9]));
        $this->assertArrayNotHasKey('test_id', $this->call_('post', 'daily-session/free-test', ['topic_ids' => 'x']));
    }

    public function testFreeSessionKeepsTheCalendarDayDone(): void
    {
        $this->call_('post', 'study-plan', ['start_date' => date('Y-m-d')]);
        $this->call_('put', 'study-plan/days/' . date('Y-m-d'), ['type' => 'nuevo', 'topic_ids' => [$this->topicIds[1]]]);
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        $this->assertTrue($this->call_('get', 'daily-session')['done']);

        $this->call_('post', 'study-sessions', ['free' => true]);
        $this->call_('post', 'topic-reviews', ['topic_id' => $this->topicIds[2], 'performance_score' => 8]);

        $state = $this->call_('get', 'daily-session');
        $this->assertSame([1], array_column($state['new_topics'], 'number'));
        $this->assertTrue($state['done']);
    }

    public function testDigestSummaryMatchesTheSession(): void
    {
        $this->study(5, 2);
        $summary = service('dailySession')->summary($this->userId);

        $this->assertSame('Repaso mixto: 8 preguntas de 1 tema', $summary[0]);
        $this->assertSame('Tema nuevo: T1. Tema 1', $summary[1]);
    }

    public function testDayWithNewTopicAndBlockMock(): void
    {
        $today = date('Y-m-d');
        $this->call_('post', 'study-plan', ['start_date' => $today, 'start_from_scratch' => false]);
        $this->call_('put', "study-plan/days/{$today}", ['types' => ['nuevo', 'simulacro_bloque'], 'topic_ids' => [$this->topicIds[1]], 'question_counts' => ['simulacro_bloque' => 5]]);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame([1], array_column($state['new_topics'], 'number'));
        $this->assertStringContainsString('Simulacro de bloque (5 preguntas)', implode("\n", service('dailySession')->summary($this->userId)));

        // El simulacro no vale como cierre de los temas, ni al revés
        $this->solve($this->call_('post', "study-plan/days/{$today}/test", ['type' => 'simulacro_bloque'])['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertTrue(array_column($state['calendar']['activities'], 'done', 'type')['simulacro_bloque']);
        $this->assertSame(['pending', false], [$state['closing']['status'], $state['done']]);
        $this->solve($this->call_('post', 'daily-session/closing-test')['test_id']);
        $state = $this->call_('get', 'daily-session');
        $this->assertSame(['done', 'done', true], [$state['calendar']['status'], $state['closing']['status'], $state['done']]);

        // Quitar el tema de hoy no salta el simulacro
        $this->call_('put', "study-plan/days/{$today}", ['types' => ['nuevo', 'caso_practico'], 'topic_ids' => [$this->topicIds[5]]]);
        $state = $this->topics([]);
        $this->assertSame([['caso_practico'], 'pending', false], [$state['calendar']['types'], $state['calendar']['status'], $state['done']]);
    }
}
