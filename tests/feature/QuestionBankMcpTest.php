<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Revisión del banco por MCP: list_questions lo recorre entero y update_questions reescribe explicaciones.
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
        $this->assertFalse($tools['update_questions']['annotations']['destructiveHint']);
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
                'options'      => [['text' => 'Buena', 'is_correct' => true], ['text' => 'Mala', 'is_correct' => false]],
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
        $this->assertSame($result, $this->tool('update_questions', $args)['structuredContent']);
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

        // Los campos de más se ignoran
        $result = $this->tool('update_questions', ['questions' => [[
            'question_id' => $id, 'explanation' => 'Art. 1 CE.', 'statement' => 'Otro', 'topic_id' => null,
            'options'     => [['text' => 'Z', 'is_correct' => true]],
        ]]])['structuredContent'];
        $this->assertSame([$id], $result['updated_ids']);

        $after = $this->row($id);
        $this->assertSame('Art. 1 CE.', $after['explanation']);
        unset($question['explanation'], $question['updated_at'], $after['explanation'], $after['updated_at']);
        $this->assertSame($question, $after);
        $this->assertSame($before, $snapshot());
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
