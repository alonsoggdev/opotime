<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Revisión del banco por MCP: list_questions lo recorre entero y update_questions corrige preguntas.
 *
 * @internal
 */
final class QuestionBankMcpTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private int $userId;
    private int $otherId;
    private string $token;
    private int $blockId;
    private int $topicId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userId  = $this->createUser('banco@example.com');
        $this->otherId = $this->createUser('otro@example.com');
        $this->token   = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];

        $now = date('Y-m-d H:i:s');
        $this->db->table('topic_categories')->insert(['name' => 'Bloque A', 'created_at' => $now, 'updated_at' => $now]);
        $this->blockId = (int) $this->db->insertID();
        $this->db->table('topics')->insert([
            'title' => 'Constitución', 'topic_number' => 7, 'category_id' => $this->blockId, 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->topicId = (int) $this->db->insertID();
        $this->db->table('user_topics')->insert([
            'user_id' => $this->userId, 'topic_id' => $this->topicId, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function testToolsAreAnnotated(): void
    {
        $tools = json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->token])
            ->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->getJSON(), true)['result']['tools'];
        $tools = array_column($tools, null, 'name');

        $this->assertTrue($tools['list_questions']['annotations']['readOnlyHint']);
        $this->assertFalse($tools['update_questions']['annotations']['readOnlyHint']);
        $this->assertTrue($tools['update_questions']['annotations']['destructiveHint']);
        $this->assertTrue($tools['update_questions']['annotations']['idempotentHint']);
    }

    public function testListReturnsFullQuestion(): void
    {
        $long = str_repeat('Explicación larga. ', 300) . "\n\nSegundo párrafo.";
        $id   = $this->question('¿Cuántos artículos?', $long, ['topic_id' => $this->topicId]);

        $page = $this->tool('list_questions', [])['structuredContent'];
        $this->assertSame([
            'questions' => [[
                'question_id'  => $id,
                'statement'    => '¿Cuántos artículos?',
                'topic_id'     => $this->topicId,
                'topic_number' => 7,
                'block_id'     => $this->blockId,
                'explanation'  => $long,
                'options'      => [['option_id' => $this->optionIds($id)[0], 'text' => 'Buena', 'is_correct' => true], ['option_id' => $this->optionIds($id)[1], 'text' => 'Mala', 'is_correct' => false]],
            ]],
            'total'       => 1,
            'next_cursor' => null,
        ], $page);
    }

    public function testExplanationStatusFilter(): void
    {
        $missing = [
            $this->question('Nula', null),
            $this->question('Vacía', ''),
            $this->question('En blanco', " \n "),
        ];
        $source = [
            $this->question('Fuente', 'Fuente: Preparatic - Test Tema 2 #1'),
            $this->question('Fuente en minúscula', "\n\nfuente: https://ejemplo.test/a?b=1  \n"),
            $this->question('Dos fuentes', "Fuente: BOE\r\n\r\nFuente: Preparatic #2"),
        ];
        $explained = [
            $this->question('Con explicación y fuente', "Art. 169 CE.\n\nFuente: Preparatic #3"),
            $this->question('Fuente antes', "Fuente: BOE\n\nEl artículo 169 lo prohíbe."),
            $this->question('Fuente dentro', 'La fuente: el BOE.'),
            $this->question('Fuente larguísima', 'Fuente: BOE. ' . str_repeat('Porque sí, a a a. ', 550)),
        ];

        $this->assertSame($missing, $this->listIds(['explanation_status' => 'missing']));
        $this->assertSame([...$missing, ...$source], $this->listIds(['explanation_status' => 'source_only']));
        $this->assertSame([...$missing, ...$source, ...$explained], $this->listIds(['explanation_status' => 'all']));
        $this->assertTrue($this->tool('list_questions', ['explanation_status' => 'otra'])['isError']);
    }

    public function testTopicBlockAndSearchFilters(): void
    {
        $inTopic = $this->question('Plazo del 100% en días', null, ['topic_id' => $this->topicId]);
        $inBlock = $this->question('Plazo del 1000 en meses', 'Fuente: X', ['category_id' => $this->blockId]);
        $loose   = $this->question('Recurso de alzada', 'Art. 121');

        $this->assertSame([$inTopic], $this->listIds(['topic_id' => $this->topicId]));
        $this->assertSame([$inTopic, $inBlock], $this->listIds(['block_id' => $this->blockId]));
        $this->assertSame([$inBlock, $loose], $this->listIds(['without_topic' => true]));
        $this->assertSame([$inBlock], $this->listIds(['without_topic' => true, 'block_id' => $this->blockId]));
        $this->assertSame([$inTopic, $inBlock], $this->listIds(['search' => 'plazo']));
        $this->assertSame([$inTopic], $this->listIds(['search' => '100%']));   // % es literal, no comodín
        $quoted = $this->question("Ley d'Hondt_1!", 'Art. 163 LOREG');
        $this->assertSame([$quoted], $this->listIds(['search' => "d'hondt_1!"]));
        $this->assertSame([], $this->listIds(['search' => 'Buena']));          // solo en el enunciado
        $this->assertSame([$inBlock], $this->listIds(['search' => 'plazo', 'explanation_status' => 'source_only', 'without_topic' => true]));

        $this->assertTrue($this->tool('list_questions', ['topic_id' => 999999])['isError']);
        $this->assertTrue($this->tool('list_questions', ['topic_id' => $this->topicId, 'without_topic' => true])['isError']);
    }

    public function testPaginationVisitsEveryQuestionOnce(): void
    {
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = $this->question("Pregunta {$i}", 'Fuente: X');
            $this->question("Ajena {$i}", 'Fuente: X', [], $this->otherId);
        }

        $first = $this->tool('list_questions', ['limit' => 3])['structuredContent'];
        $this->assertSame($ids[2], $first['next_cursor']);
        $this->assertSame($ids, $this->listIds(['limit' => 3]));
        $this->assertSame($ids, $this->listIds(['limit' => 7]));   // página exacta: no queda otra vacía
        $this->assertNull($this->tool('list_questions', ['limit' => 7])['structuredContent']['next_cursor']);
        $this->assertTrue($this->tool('list_questions', ['cursor' => 'abc'])['isError']);

        // Reescribir mientras se recorre saca preguntas del filtro, pero no se salta ninguna
        $seen   = [];
        $cursor = 0;
        do {
            $page = $this->tool('list_questions', ['explanation_status' => 'source_only', 'limit' => 2, 'cursor' => $cursor])['structuredContent'];
            $this->assertSame(7 - count($seen), $page['total']);
            $pageIds = array_column($page['questions'], 'question_id');
            $this->tool('update_questions', ['questions' => array_map(static fn ($id) => ['question_id' => $id, 'explanation' => 'Porque sí.'], $pageIds)]);
            array_push($seen, ...$pageIds);
            $cursor = $page['next_cursor'];
        } while ($cursor !== null);
        $this->assertSame($ids, $seen);
        $this->assertSame([], $this->listIds(['explanation_status' => 'source_only']));
    }

    public function testUpdateMixedBatchAndUserIsolation(): void
    {
        // La conexión de tests usa utf8 (3 bytes); la de la app, utf8mb4
        $this->db->query('SET NAMES utf8mb4');

        $a       = $this->question('A', 'Fuente: X');
        $b       = $this->question('B', null);
        $foreign = $this->question('Ajena', 'Fuente: Y', [], $this->otherId);
        $text    = "  Primer párrafo: 5 < 6 «ñ» 😀.\n\nSegundo párrafo.\n";

        $args   = ['questions' => [
            ['question_id' => $a, 'explanation' => $text],
            ['question_id' => $foreign, 'explanation' => 'Intrusión'],
            ['question_id' => 999999, 'explanation' => 'Nada'],
            ['question_id' => $b, 'explanation' => str_repeat('😀', 10000)],
            ['question_id' => $b, 'explanation' => 'Repetida'],
            ['question_id' => $a, 'explanation' => " \n"],
            ['question_id' => $a, 'explanation' => str_repeat('x', 10001)],
            ['question_id' => 'abc', 'explanation' => 'Nada'],
        ]];
        $result = $this->tool('update_questions', $args)['structuredContent'];

        $this->assertSame(2, $result['updated_count']);
        $this->assertSame([$a, $b], $result['updated_ids']);
        $this->assertSame([$foreign, 999999, $b, $a, $a, 'abc'], array_column($result['errors'], 'question_id'));
        $this->assertSame($result['errors'][0]['reason'], $result['errors'][1]['reason']);   // no revela que existe

        $this->assertSame($text, $this->row($a)['explanation']);   // tal cual, sin recortar ni añadir la fuente
        $this->assertSame(str_repeat('😀', 10000), $this->row($b)['explanation']);
        $this->assertSame('Fuente: Y', $this->row($foreign)['explanation']);
        $this->assertSame([$a, $b], $this->listIds([]));

        // Repetir la llamada da la misma respuesta y no cambia nada
        $this->db->table('questions')->where('id', $a)->update(['updated_at' => '2026-01-01 00:00:00']);
        $before = $this->row($a);
        $again = $this->tool('update_questions', $args)['structuredContent'];
        $this->assertSame([[], []], array_column($again['updated'], 'changed'));
        $this->assertSame(array_diff_key($result, ['updated' => 1]), array_diff_key($again, ['updated' => 1]));
        $this->assertSame($before, $this->row($a));
    }

    public function testUpdateRejectsEmptyAndOversizedBatches(): void
    {
        $id = $this->question('A', 'Fuente: X');

        $this->assertTrue($this->tool('update_questions', [])['isError']);
        $this->assertTrue($this->tool('update_questions', ['questions' => []])['isError']);
        $this->assertTrue($this->tool('update_questions', [
            'questions' => array_fill(0, 101, ['question_id' => $id, 'explanation' => 'Nueva']),
        ])['isError']);
        $this->assertSame('Fuente: X', $this->row($id)['explanation']);
    }

    public function testUpdateOnlyChangesTheExplanation(): void
    {
        $id  = $this->question('Enunciado', 'Fuente: X', ['topic_id' => $this->topicId]);
        $now = '2026-06-01 10:00:00';
        $this->db->table('test_attempts')->insert([
            'user_id' => $this->userId, 'mode' => 'full', 'question_count' => 1, 'penalty' => 0, 'status' => 'completed',
            'correct_count' => 0, 'wrong_count' => 1, 'blank_count' => 0, 'score' => 0,
            'started_at' => $now, 'completed_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('test_attempt_answers')->insert([
            'test_attempt_id' => (int) $this->db->insertID(), 'question_id' => $id, 'position' => 1, 'result' => 'wrong', 'created_at' => $now,
        ]);
        $this->db->table('question_schedules')->insert([
            'user_id' => $this->userId, 'question_id' => $id, 'step' => 1, 'due_date' => '2026-06-04', 'updated_at' => $now,
        ]);

        $tables   = ['question_options', 'test_attempts', 'test_attempt_answers', 'question_schedules', 'user_topics'];
        $snapshot = fn () => array_map(fn ($t) => $this->db->table($t)->get()->getResultArray(), $tables);
        $before   = $snapshot();
        $question = $this->row($id);

        $result = $this->tool('update_questions', ['questions' => [['question_id' => $id, 'explanation' => 'Art. 1 CE.']]])['structuredContent'];
        $this->assertSame([1, [$id], []], [$result['updated_count'], $result['updated_ids'], $result['errors']]);
        $this->assertSame([['question_id' => $id, 'changed' => ['explanation'], 'correct_answer_changed' => false, 'review_restarted' => false]], $result['updated']);

        $after = $this->row($id);
        $this->assertSame('Art. 1 CE.', $after['explanation']);
        unset($question['explanation'], $question['updated_at'], $after['explanation'], $after['updated_at']);
        $this->assertSame($question, $after);
        $this->assertSame($before, $snapshot());
    }

    public function testChangingTheCorrectAnswerRestartsReviewAndKeepsPastTests(): void
    {
        $id           = $this->question('¿Plazo?', null, ['topic_id' => $this->topicId]);
        [$old, $new]  = $this->optionIds($id);
        $testId       = $this->completedTest([$id => [$old]]);
        $this->db->table('question_schedules')->insert(['user_id' => $this->userId, 'question_id' => $id, 'step' => 4, 'due_date' => null, 'lapses' => 2, 'updated_at' => '2026-06-01 10:00:00']);
        $box = ['type' => 'callout', 'attrs' => ['icon' => '⚠️', 'tone' => 'idea', 'questionIds' => [$id]], 'content' => [['type' => 'paragraph']]];
        (new \App\Services\NoteService())->save($this->userId, $this->topicId, ['type' => 'doc', 'content' => [$box]], 0);
        $past = fn () => [
            $this->db->table('test_attempts')->get()->getResultArray(),
            $this->db->table('test_attempt_answers')->select('question_id, selected_option_ids, result')->get()->getResultArray(),
        ];
        $before = $past();

        // Cambiar solo textos u orden, o añadir una incorrecta, no reinicia nada
        $result = $this->update($id, ['options' => [
            ['option_id' => $new, 'text' => 'Mala corregida', 'is_correct' => false], ['text' => 'Buena', 'is_correct' => true], ['text' => 'Extra', 'is_correct' => false],
        ]]);
        $this->assertSame([['options'], false, false], [$result['changed'], $result['correct_answer_changed'], $result['review_restarted']]);
        $this->assertSame([$new, $old], array_slice($this->optionIds($id), 0, 2));
        $this->assertNull($this->schedule($id)['due_date']);
        $this->assertNull($this->db->table('test_attempt_answers')->get()->getRow()->past_correct_option_ids);

        $result = $this->update($id, ['options' => [
            ['option_id' => $old, 'text' => 'Buena', 'is_correct' => false], ['option_id' => $new, 'text' => 'Mala corregida', 'is_correct' => true],
        ]]);
        $this->assertSame([['options'], true, true, [$this->topicId]], [$result['changed'], $result['correct_answer_changed'], $result['review_restarted'], $result['notes_to_review']]);
        $this->assertSame([$old, $new], $this->optionIds($id));
        $this->assertSame(['0', date('Y-m-d', strtotime('+1 day')), '2'], array_map('strval', array_values($this->schedule($id))));
        $this->assertSame($before, $past());

        // El test antiguo se ve como se corrigió; el banco, con la correcta nueva
        $service = service('tests');
        $shown   = $service->detail($this->db->table('test_attempts')->where('id', $testId)->get()->getRowArray())['questions'][0];
        $this->assertSame([$old], $this->correctIds($shown['options'], 'id'));
        $this->assertArrayNotHasKey('past_correct_option_ids', $shown);
        $listed = $this->tool('list_questions', [])['structuredContent']['questions'][0]['options'];
        $this->assertSame([$new], $this->correctIds($listed, 'option_id'));

        // Un segundo cambio conserva lo que era correcto en el primer test
        $this->update($id, ['options' => [['option_id' => $old, 'text' => 'Buena', 'is_correct' => true], ['option_id' => $new, 'text' => 'Mala', 'is_correct' => true]]]);
        $this->assertSame([$old], json_decode($this->db->table('test_attempt_answers')->get()->getRow()->past_correct_option_ids));
    }

    // El editor de la app (PUT /api/questions/:id) cuida el historial igual que update_questions
    public function testAppEditorKeepsHistory(): void
    {
        $id          = $this->question('P', 'Antes', ['topic_id' => $this->topicId]);
        [$old, $new] = $this->optionIds($id);
        $testId      = $this->completedTest([$id => [$old]]);

        $edit = fn (array $options, ?int $topicId) => $this->put($id, ['statement' => 'P2', 'explanation' => null, 'topic_id' => $topicId, 'category_id' => null, 'options' => $options]);
        $this->assertSame(200, $edit([['option_id' => $old, 'text' => 'Bien', 'is_correct' => true], ['option_id' => $new, 'text' => 'Mal', 'is_correct' => false]], $this->topicId)->getStatusCode());
        $this->assertSame([$old, $new], $this->optionIds($id));
        $this->assertNull($this->schedule($id));
        $answer = $this->db->table('test_attempt_answers')->get()->getRow();
        $this->assertSame([null, null], [$answer->past_correct_option_ids, $answer->past_topic_id]);

        // Quitar la que se marcó en un test: no se guarda nada
        $response = $edit([['option_id' => $new, 'text' => 'Mal', 'is_correct' => true], ['text' => 'Otra', 'is_correct' => false]], null);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringContainsString('«Bien» aparece en tests ya hechos', json_decode((string) $response->getBody(), true)['messages']['error']);
        $this->assertSame((string) $this->topicId, (string) $this->row($id)['topic_id']);

        $this->assertSame(200, $edit([['option_id' => $old, 'text' => 'Bien', 'is_correct' => false], ['option_id' => $new, 'text' => 'Mal', 'is_correct' => true]], null)->getStatusCode());
        $this->assertNull($this->row($id)['topic_id']);
        $this->assertSame(date('Y-m-d', strtotime('+1 day')), $this->schedule($id)['due_date']);
        $this->assertSame((string) $this->topicId, (string) $this->db->table('test_attempt_answers')->get()->getRow()->past_topic_id);
        $shown = service('tests')->detail($this->db->table('test_attempts')->where('id', $testId)->get()->getRowArray())['questions'][0];
        $this->assertSame([$old], $this->correctIds($shown['options'], 'id'));

        // Sin options, las opciones no se tocan
        $this->assertSame(200, $this->put($id, ['explanation' => 'Nueva'])->getStatusCode());
        $this->assertSame([$old, $new], $this->optionIds($id));
        $this->assertSame(404, $this->put($this->question('Ajena', null, [], $this->otherId), ['statement' => 'x'])->getStatusCode());
    }

    private function put(int $id, array $body): \CodeIgniter\HTTP\ResponseInterface
    {
        $request = \Config\Services::incomingrequest(null, false);
        $request->setBody(json_encode($body));
        $request->setHeader('Content-Type', 'application/json');
        $request->user = ['id' => $this->userId];
        $controller    = new \App\Controllers\Api\QuestionController();
        $controller->initController($request, \Config\Services::response(null, false), \Config\Services::logger());

        return $controller->update($id);
    }

    public function testRestartOnlyIfTheQuestionWasAnswered(): void
    {
        $swap = fn (int $id) => ['options' => array_map(static fn ($o, $i) => ['option_id' => $o, 'text' => "T{$i}", 'is_correct' => $i === 1], $this->optionIds($id), [0, 1])];
        $new  = $this->question('Nunca ha salido', null);
        $this->assertSame([true, false], array_values(array_intersect_key($this->update($new, $swap($new)), ['correct_answer_changed' => 1, 'review_restarted' => 1])));
        $this->assertNull($this->schedule($new));

        // Acertada siempre: no tenía repaso programado, pero lo acertado era la respuesta antigua
        $right = $this->question('Siempre acertada', null);
        $this->completedTest([$right => [$this->optionIds($right)[0]]]);
        $this->assertTrue($this->update($right, $swap($right))['review_restarted']);
        $this->assertSame(date('Y-m-d', strtotime('+1 day')), $this->schedule($right)['due_date']);
    }

    public function testMovingAQuestionChangesItsBlockButNotPastReviews(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('topic_categories')->insert(['name' => 'Bloque B', 'created_at' => $now, 'updated_at' => $now]);
        $blockB = (int) $this->db->insertID();
        $topics = [];
        foreach (['Mío', 'Ajeno'] as $title) {
            $this->db->table('topics')->insert(['title' => $title, 'topic_number' => 9, 'category_id' => $blockB, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $topics[] = (int) $this->db->insertID();
        }
        [$target, $foreign] = $topics;
        $this->db->table('user_topics')->insert(['user_id' => $this->userId, 'topic_id' => $target, 'created_at' => $now, 'updated_at' => $now]);

        // Tres preguntas en un test: el mínimo para que cuente como repaso del tema
        $ids = array_map(fn ($s) => $this->question($s, null, ['topic_id' => $this->topicId, 'category_id' => $this->blockId]), ['A', 'B', 'C']);
        $this->completedTest(array_combine($ids, array_map(fn ($id) => [$this->optionIds($id)[0]], $ids)));
        $this->db->table('question_schedules')->insert(['user_id' => $this->userId, 'question_id' => $ids[0], 'step' => 2, 'due_date' => '2030-01-01', 'updated_at' => $now]);
        $scores = fn () => (new ReflectionMethod(\App\Services\SM2HistoryService::class, 'testScores'))->invoke(new \App\Services\SM2HistoryService(), $this->userId);
        $before = [$scores(), $this->schedule($ids[0])];
        $this->assertArrayHasKey($this->topicId, reset($before[0]));

        $result = $this->update($ids[0], ['topic_id' => $target]);
        $this->assertSame([['topic_id'], false], [$result['changed'], $result['review_restarted']]);
        $this->assertSame([(string) $target, null], [(string) $this->row($ids[0])['topic_id'], $this->row($ids[0])['category_id']]);
        $this->assertSame([$ids[0]], $this->listIds(['block_id' => $blockB]));
        $this->assertSame($before, [$scores(), $this->schedule($ids[0])]);

        foreach ([[$foreign, 'El tema no existe'], [999999, 'El tema no existe'], [null, 'topic_id no es válido'], ['x', 'topic_id no es válido']] as [$bad, $reason]) {
            $this->assertSame($reason, $this->updateError($ids[1], ['topic_id' => $bad]));
            $this->assertSame((string) $this->topicId, (string) $this->row($ids[1])['topic_id']);
        }
    }

    public function testInvalidOptionsAreRejected(): void
    {
        $id          = $this->question('P', 'Antes');
        $other       = $this->optionIds($this->question('Q', null))[0];
        [$a, $b]     = $this->optionIds($id);
        $ok          = ['option_id' => $a, 'text' => 'Buena', 'is_correct' => true];
        $wrong       = ['option_id' => $b, 'text' => 'Mala', 'is_correct' => false];
        $before      = $this->db->table('question_options')->get()->getResultArray();
        foreach ([
            'una sola'         => [$ok],
            'once'             => array_fill(0, 11, ['text' => 'x', 'is_correct' => true]),
            'texto vacío'      => [$ok, ['text' => '  ', 'is_correct' => false]],
            'ninguna correcta' => [['is_correct' => false] + $ok, $wrong],
            'sin is_correct'   => [$ok, ['text' => 'x']],
            'false de texto'   => [$ok, ['text' => 'x', 'is_correct' => 'false']],
            'id de otra'       => [$ok, ['option_id' => $other] + $wrong],
            'id repetido'      => [$ok, $ok],
            'no es lista'      => 'x',
        ] as $case => $options) {
            // El resto de cambios de esa pregunta tampoco se guarda
            $this->assertNotSame('', $this->updateError($id, ['explanation' => 'Después', 'options' => $options]), $case);
        }
        $this->assertSame('Antes', $this->row($id)['explanation']);
        $this->assertSame($before, $this->db->table('question_options')->get()->getResultArray());
        $this->assertStringContainsString('al menos un campo', $this->updateError($id, []));

        // Una opción que sale en un test hecho no se puede quitar; si no ha salido, sí
        $third = ['text' => 'Tercera', 'is_correct' => false];
        $this->assertSame(['options'], $this->update($id, ['options' => [$ok, $third]])['changed']);
        $this->completedTest([$id => [$this->optionIds($id)[1]]]);
        $this->assertStringContainsString('tests ya hechos', $this->updateError($id, ['options' => [$ok, ['text' => 'Otra', 'is_correct' => false]]]));
        $this->assertStringContainsString('tests ya hechos', $this->updateError($id, ['options' => [$third, ['text' => 'Otra', 'is_correct' => true]]]));
    }

    public function testDuplicateStatementsAndMixedBatch(): void
    {
        $a       = $this->question('Primera pregunta', null);
        $b       = $this->question('Segunda', null);
        $c       = $this->question('Tercera', null);
        $foreign = $this->question('Ajena', null, [], $this->otherId);

        $result = $this->tool('update_questions', ['questions' => [
            ['question_id' => $a, 'statement' => ' Primera pregunta corregida '],
            ['question_id' => $b, 'statement' => '3.  PRIMERA   pregunta corregida', 'explanation' => 'No se guarda'],
            ['question_id' => $foreign, 'statement' => 'Robada', 'options' => [['text' => 'x', 'is_correct' => true], ['text' => 'y', 'is_correct' => false]]],
            ['question_id' => $c, 'statement' => 'Primera pregunta', 'explanation' => 'Libre: A ya no se llama así'],
            ['question_id' => $c, 'statement' => 'Repetida'],
            ['question_id' => $b, 'statement' => 'Ajena'],
        ]])['structuredContent'];

        $this->assertSame([$a, $c, $b], $result['updated_ids']);
        $this->assertSame([['statement'], ['explanation', 'statement'], ['statement']], array_column($result['updated'], 'changed'));
        $this->assertSame([$b, $foreign, $c], array_column($result['errors'], 'question_id'));
        $this->assertStringContainsString("question_id {$a}", $result['errors'][0]['reason']);
        $this->assertSame('La pregunta no existe', $result['errors'][1]['reason']);
        $this->assertSame(['Primera pregunta corregida', 'Ajena', 'Primera pregunta', 'Ajena'], array_map(fn ($id) => $this->row($id)['statement'], [$a, $b, $c, $foreign]));
        $this->assertNull($this->row($b)['explanation']);
        $this->assertCount(2, $this->optionIds($foreign));
        $this->assertSame([], $this->update($a, ['statement' => 'Primera pregunta corregida'])['changed']);
    }

    private function update(int $id, array $changes): array
    {
        $result = $this->tool('update_questions', ['questions' => [['question_id' => $id, ...$changes]]])['structuredContent'];
        $this->assertSame([], $result['errors']);

        return $result['updated'][0];
    }

    private function updateError(int $id, array $changes): string
    {
        $result = $this->tool('update_questions', ['questions' => [['question_id' => $id, ...$changes]]])['structuredContent'];
        $this->assertSame([], $result['updated']);

        return $result['errors'][0]['reason'];
    }

    // Test corregido con estas respuestas: [question_id => [option_id, …]]
    private function completedTest(array $answers): int
    {
        $now = '2026-06-01 10:00:00';
        $this->db->table('test_attempts')->insert([
            'user_id' => $this->userId, 'mode' => 'full', 'question_count' => count($answers), 'penalty' => 0, 'status' => 'in_progress',
            'started_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();
        foreach (array_keys($answers) as $i => $questionId) {
            $this->db->table('test_attempt_answers')->insert(['test_attempt_id' => $id, 'question_id' => $questionId, 'position' => $i, 'created_at' => $now]);
        }
        service('tests')->complete(
            $this->userId,
            $this->db->table('test_attempts')->where('id', $id)->get()->getRowArray(),
            array_map(static fn ($q, $o) => ['question_id' => $q, 'option_ids' => $o], array_keys($answers), $answers),
        );

        return $id;
    }

    private function optionIds(int $questionId): array
    {
        return array_map('intval', array_column($this->db->table('question_options')->where('question_id', $questionId)->orderBy('position')->get()->getResultArray(), 'id'));
    }

    private function correctIds(array $options, string $key): array
    {
        return array_values(array_map(static fn ($o) => (int) $o[$key], array_filter($options, static fn ($o) => (bool) $o['is_correct'])));
    }

    private function schedule(int $questionId): ?array
    {
        return $this->db->table('question_schedules')->select('step, due_date, lapses')->where('question_id', $questionId)->get()->getRowArray();
    }

    private function createUser(string $email): int
    {
        $this->db->table('users')->insert([
            'email'      => $email,
            'password'   => '',
            'role_id'    => (int) $this->db->table('roles')->where('name', 'user')->get()->getRow()?->id
                ?: (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    private function question(string $statement, ?string $explanation, array $extra = [], ?int $userId = null): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('questions')->insert([
            'user_id' => $userId ?? $this->userId, 'statement' => $statement, 'explanation' => $explanation,
            'created_at' => $now, 'updated_at' => $now, ...$extra,
        ]);
        $id = (int) $this->db->insertID();
        foreach (['Buena', 'Mala'] as $i => $text) {
            $this->db->table('question_options')->insert(['question_id' => $id, 'text' => $text, 'is_correct' => $i === 0 ? 1 : 0, 'position' => $i]);
        }

        return $id;
    }

    private function row(int $id): array
    {
        return $this->db->table('questions')->where('id', $id)->get()->getRowArray();
    }

    // Recorre todas las páginas; comprueba que total coincide con lo recorrido
    private function listIds(array $args): array
    {
        $ids = [];
        do {
            $page = $this->tool('list_questions', $args)['structuredContent'];
            array_push($ids, ...array_column($page['questions'], 'question_id'));
            $args['cursor'] = $page['next_cursor'];
        } while ($page['next_cursor'] !== null);
        $this->assertSame($page['total'], count($ids));

        return $ids;
    }

    private function tool(string $name, array $args): array
    {
        return json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->token])
            ->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])
            ->getJSON(), true)['result'];
    }
}
