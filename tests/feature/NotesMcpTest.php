<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Un asistente de IA lee y modifica los apuntes del opositor por MCP.
 *
 * @internal
 */
final class NotesMcpTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private int $userId;
    private int $topicId;
    private int $otherTopicId;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'email'      => 'apuntes@example.com',
            'password'   => '',
            'role_id'    => (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => $now,
        ]);
        $this->userId = (int) $this->db->insertID();

        foreach ([[1, 'La Constitución'], [2, 'La Corona']] as [$number, $title]) {
            $this->db->table('topics')->insert(['title' => $title, 'topic_number' => $number, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $id = (int) $this->db->insertID();
            $this->db->table('user_topics')->insert(['user_id' => $this->userId, 'topic_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            $number === 1 ? $this->topicId = $id : $this->otherTopicId = $id;
        }

        // Apuntes del tema 1 tal como los guarda el editor
        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [['type' => 'text', 'text' => 'Título preliminar']]],
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'España se constituye en un '],
                ['type' => 'text', 'text' => 'Estado social y democrático de Derecho', 'marks' => [['type' => 'textStyle', 'attrs' => ['color' => '#e11d48']]]],
                ['type' => 'text', 'text' => '.'],
            ]],
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Mis fallos']]],
            ['type' => 'failureCard', 'attrs' => ['questionId' => 1, 'statement' => '¿Artículo 1?', 'options' => []], 'content' => [['type' => 'paragraph']]],
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [['type' => 'text', 'text' => 'Derechos fundamentales']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Artículos 14 a 29.']]],
        ]];
        (new \App\Services\NoteService())->save($this->userId, $this->topicId, $doc, 0);

        $this->token = service('oauth')->createPersonalToken($this->userId, 'Claude')['token'];
    }

    private function tool(string $name, array $args = []): array
    {
        return json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->token])
            ->withBodyFormat('json')
            ->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])
            ->getJSON(), true)['result'];
    }

    private function savedDoc(): array
    {
        $row = $this->db->table('topic_notes')->where('user_id', $this->userId)->where('topic_id', $this->topicId)->get()->getRowArray();

        return json_decode($row['content'], true);
    }

    public function testToolsAreListed(): void
    {
        $tools = json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->token])
            ->withBodyFormat('json')->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->getJSON(), true)['result']['tools'];

        foreach (['list_notes', 'get_notes', 'search_notes', 'update_notes', 'get_note_failures', 'reinforce_notes', 'get_failure_progress', 'clean_learned_failures'] as $name) {
            $this->assertContains($name, array_column($tools, 'name'));
        }
    }

    public function testListAndReadNotesAsMarkdown(): void
    {
        $list = $this->tool('list_notes')['structuredContent'];
        $byId = array_column($list['topics'], null, 'topic_id');
        $this->assertTrue($byId[$this->topicId]['has_notes']);
        $this->assertFalse($byId[$this->otherTopicId]['has_notes']);

        $note = $this->tool('get_notes', ['topic_id' => $this->topicId])['structuredContent'];
        $this->assertSame('La Constitución', $note['title']);
        $this->assertSame(1, $note['revision']);
        $this->assertStringStartsWith("# Título preliminar\n\nEspaña se constituye en un Estado social", $note['markdown']);
        $this->assertStringContainsString('<!-- opotime:failureCard 1 -->', $note['markdown']);

        // Solo una sección
        $section = $this->tool('get_notes', ['topic_id' => $this->topicId, 'section' => 'derechos'])['structuredContent'];
        $this->assertSame("# Derechos fundamentales\n\nArtículos 14 a 29.", $section['markdown']);

        $text = $this->tool('get_notes', ['topic_id' => $this->topicId, 'format' => 'text'])['structuredContent'];
        $this->assertStringContainsString('Artículos 14 a 29.', $text['text']);

        // Tema sin apuntes: vacío; tema ajeno: error
        $this->assertTrue($this->tool('get_notes', ['topic_id' => $this->otherTopicId])['structuredContent']['empty']);
        $this->assertTrue($this->tool('get_notes', ['topic_id' => 999999])['isError']);
    }

    public function testSearchNotes(): void
    {
        $found = $this->tool('search_notes', ['query' => 'democrático'])['structuredContent']['results'];
        $this->assertCount(1, $found);
        $this->assertSame($this->topicId, $found[0]['topic_id']);
        $this->assertStringContainsString('democrático', $found[0]['snippet']);
    }

    public function testEditsKeepTheRestOfTheDocument(): void
    {
        $before = $this->savedDoc();
        $result = $this->tool('update_notes', ['topic_id' => $this->topicId, 'edits' => [
            ['old_text' => 'Artículos 14 a 29.', 'new_text' => 'Artículos 14 a 29 (**sección 1.ª**).'],
        ]])['structuredContent'];

        $this->assertTrue($result['saved']);
        $this->assertSame(2, $result['revision']);

        $after = $this->savedDoc();
        // El párrafo con color y la tarjeta de fallo, intactos
        $this->assertSame(array_slice($before['content'], 0, 5), array_slice($after['content'], 0, 5));
        $this->assertSame('sección 1.ª', $after['content'][5]['content'][1]['text']);
        $this->assertSame([['type' => 'bold']], $after['content'][5]['content'][1]['marks']);

        // El texto a reemplazar tiene que existir y ser único
        $this->assertTrue($this->tool('update_notes', ['topic_id' => $this->topicId, 'edits' => [['old_text' => 'no existe', 'new_text' => 'x']]])['isError']);
    }

    public function testAppendUnderHeading(): void
    {
        $this->tool('update_notes', [
            'topic_id'        => $this->topicId,
            'under_heading'   => 'Título preliminar',
            'append_markdown' => "- Libertad\n- Justicia\n- Igualdad\n- Pluralismo político",
        ]);

        $types = array_column($this->savedDoc()['content'], 'type');
        // La lista entra al final de la sección (antes de "Mis fallos", que es un subtítulo, va dentro)
        $this->assertSame(['heading', 'paragraph', 'heading', 'failureCard', 'bulletList', 'heading', 'paragraph'], $types);

        // Al final del documento, en un tema sin apuntes
        $this->tool('update_notes', ['topic_id' => $this->otherTopicId, 'append_markdown' => '## Resumen']);
        $other = $this->tool('get_notes', ['topic_id' => $this->otherTopicId])['structuredContent'];
        $this->assertSame('## Resumen', $other['markdown']);
    }

    public function testReplaceNeedsCurrentRevisionAndWarnsOfLostCards(): void
    {
        $this->assertTrue($this->tool('update_notes', ['topic_id' => $this->topicId, 'markdown' => '# Nuevo'])['isError']);
        $this->assertTrue($this->tool('update_notes', ['topic_id' => $this->topicId, 'markdown' => '# Nuevo', 'revision' => 7])['isError']);

        $result = $this->tool('update_notes', ['topic_id' => $this->topicId, 'markdown' => "# Nuevo\n\nTexto", 'revision' => 1])['structuredContent'];
        $this->assertTrue($result['saved']);
        $this->assertStringContainsString('1 preguntas falladas', $result['warning']);

        // La app ve los apuntes nuevos con la revisión siguiente
        $app = $this->db->table('topic_notes')->where('topic_id', $this->topicId)->get()->getRowArray();
        $this->assertSame(2, (int) $app['revision']);
        $this->assertSame("Nuevo\nTexto", $app['content_text']);
        $this->assertSame(0, $this->db->table('topic_note_questions')->where('topic_id', $this->topicId)->countAllResults());
    }

    public function testJsonFormatAndAnnexes(): void
    {
        $json = $this->tool('get_notes', ['topic_id' => $this->topicId, 'format' => 'json'])['structuredContent'];
        $this->assertSame($this->savedDoc(), $json['content']);

        $json['content']['content'][5]['content'][0]['text'] = 'Artículos 14 a 29 y 30.';
        $this->assertTrue($this->tool('update_notes', ['topic_id' => $this->topicId, 'content_json' => $json['content'], 'revision' => 1])['structuredContent']['saved']);
        $this->assertSame('Artículos 14 a 29 y 30.', $this->savedDoc()['content'][5]['content'][0]['text']);

        // Anexo asociado al tema
        $now = date('Y-m-d H:i:s');
        $this->db->table('note_annexes')->insert(['user_id' => $this->userId, 'topic_id' => $this->topicId, 'title' => 'Constitución', 'revision' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $annexId = (int) $this->db->insertID();

        $this->assertSame([['annex_id' => $annexId, 'title' => 'Constitución']], $this->tool('get_notes', ['topic_id' => $this->topicId])['structuredContent']['annexes']);
        $this->tool('update_notes', ['annex_id' => $annexId, 'append_markdown' => 'Artículo 1. España se constituye…']);
        $annex = $this->tool('get_notes', ['annex_id' => $annexId])['structuredContent'];
        $this->assertSame('Artículo 1. España se constituye…', $annex['markdown']);
        $this->assertSame(2, $annex['revision']);
    }

    public function testFailuresAreIntegratedIntoTheExplanation(): void
    {
        // Segunda tarjeta, con una nota del opositor
        $doc = $this->savedDoc();
        array_splice($doc['content'], 4, 0, [[
            'type'    => 'failureCard',
            'attrs'   => ['questionId' => 2, 'statement' => '¿Qué artículos?', 'result' => 'wrong', 'options' => [
                ['text' => '14 a 29', 'correct' => true, 'selected' => false], ['text' => '15 a 29', 'correct' => false, 'selected' => true],
            ]],
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'El 14 también cuenta']]]],
        ]]);
        (new \App\Services\NoteService())->save($this->userId, $this->topicId, $doc, 1);

        $this->assertSame([['topic_id' => $this->topicId, 'failures' => 2]], array_map(
            static fn ($t) => array_intersect_key($t, ['topic_id' => 1, 'failures' => 1]),
            $this->tool('get_note_failures')['structuredContent']['topics'],
        ));
        $data  = $this->tool('get_note_failures', ['topic_ids' => [$this->topicId]])['structuredContent'];
        $topic = $data['topics'][0];
        $this->assertNotEmpty($data['instructions']);
        $this->assertSame([1, 2], array_column($topic['failures'], 'question_id'));
        $this->assertSame([['14 a 29'], ['15 a 29'], 'El 14 también cuenta'], [
            $topic['failures'][1]['correct_options'], $topic['failures'][1]['user_options'], $topic['failures'][1]['user_note'],
        ]);

        $call = fn (string $old, string $new, array $ids, int $revision = 2) => $this->tool('reinforce_notes', [
            'topic_id' => $this->topicId, 'revision' => $revision, 'integrated_question_ids' => $ids, 'edits' => [['old_text' => $old, 'new_text' => $new]],
        ]);
        $better = 'Artículos **14 a 29**: la igualdad del artículo 14 entra.';

        // No guarda si se pierde algo: revisión vieja, tarjeta inexistente, texto recortado, nota del opositor o tarjeta borrada
        $this->assertTrue($call('Artículos 14 a 29.', $better, [2], 1)['isError']);
        $this->assertTrue($call('Artículos 14 a 29.', $better, [77])['isError']);
        $this->assertTrue($call('Artículos 14 a 29.', '14 a 29', [1])['isError']);
        $this->assertStringContainsString('El 14 también cuenta', $call('Artículos 14 a 29.', $better, [2])['content'][0]['text']);
        $this->assertTrue($call('El 14 también cuenta', 'Otra cosa mucho más larga', [1])['isError']);
        $this->assertSame($doc, $this->savedDoc());

        // Integra una: su tarjeta desaparece y la otra sigue
        $result = $call('Artículos 14 a 29.', $better . "\n\n<!-- opotime:callout icono=⚠️ -->\nEl 14 **también** cuenta.\n<!-- /opotime:callout -->", [2])['structuredContent'];
        $this->assertSame([true, 1, 1], [$result['saved'], $result['integrated'], $result['pending_failures']]);
        $this->assertArrayNotHasKey('warning', $result);
        $this->assertSame($doc['content'][1], $this->savedDoc()['content'][1]);
        $this->assertSame(['heading', 'paragraph', 'heading', 'failureCard', 'heading', 'paragraph', 'callout'], array_column($this->savedDoc()['content'], 'type'));

        // Integrada la última, desaparece también la sección «Mis fallos»
        $this->assertTrue($call('social y democrático', 'social y democrático (artículo 1.1)', [1], 3)['structuredContent']['saved']);
        $this->assertSame(['heading', 'paragraph', 'heading', 'paragraph', 'callout'], array_column($this->savedDoc()['content'], 'type'));
        $this->assertSame([], $this->tool('get_note_failures')['structuredContent']['topics']);
    }

    // Pregunta del banco fallada alguna vez; $dueDate null = ya aprendida
    private function failedQuestion(string $statement, int $step, ?string $dueDate): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('questions')->insert(['user_id' => $this->userId, 'topic_id' => $this->topicId, 'statement' => $statement, 'created_at' => $now, 'updated_at' => $now]);
        $id = (int) $this->db->insertID();
        foreach ([['Bien', 1], ['Mal', 0]] as $i => [$text, $correct]) {
            $this->db->table('question_options')->insert(['question_id' => $id, 'text' => $text, 'is_correct' => $correct, 'position' => $i]);
        }
        $this->db->table('question_schedules')->insert(['user_id' => $this->userId, 'question_id' => $id, 'step' => $step, 'due_date' => $dueDate, 'lapses' => 2, 'updated_at' => $now]);

        return $id;
    }

    public function testLearnedFailuresAreCleanedFromTheNotes(): void
    {
        $learned = $this->failedQuestion('Aprendida', 4, null);
        $noted   = $this->failedQuestion('Aprendida con nota', 4, null);
        $pending = $this->failedQuestion('Pendiente', 2, '2030-01-01');

        $card = static fn (int $id, array $text = []) => ['type' => 'failureCard', 'attrs' => ['questionId' => $id, 'statement' => 'P', 'options' => []],
            'content' => [['type' => 'paragraph', ...($text !== [] ? ['content' => $text] : [])]]];
        $box = static fn (string $text) => ['type' => 'callout', 'attrs' => ['icon' => '⚠️', 'tone' => 'idea'], 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
        $doc = ['type' => 'doc', 'content' => [
            $box('Superado'), $box('A medias'), $box('Sin enlazar'),
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Mis fallos']]],
            $card($learned), $card($noted, [['type' => 'text', 'text' => 'Mi truco']]), $card($pending),
        ]];
        (new \App\Services\NoteService())->save($this->userId, $this->topicId, $doc, 1);

        // Enlazar un recuadro que ya existía solo cambia sus preguntas
        $this->assertTrue($this->tool('update_notes', ['topic_id' => $this->topicId, 'edits' => [
            ['old_text' => '<!-- opotime:callout 1 icono=⚠️ -->', 'new_text' => "<!-- opotime:callout 1 icono=⚠️ preguntas={$learned} -->"],
            ['old_text' => '<!-- opotime:callout 2 icono=⚠️ -->', 'new_text' => "<!-- opotime:callout 2 icono=⚠️ preguntas={$learned},{$pending} -->"],
        ]])['structuredContent']['saved']);
        $saved = $this->savedDoc();
        $this->assertSame(['icon' => '⚠️', 'tone' => 'idea', 'questionIds' => [$learned, $pending]], $saved['content'][1]['attrs']);
        $this->assertSame($doc['content'][2], $saved['content'][2]);
        // Editar el texto del recuadro no pierde el enlace
        $this->tool('update_notes', ['topic_id' => $this->topicId, 'edits' => [['old_text' => 'A medias', 'new_text' => 'A medias aún']]]);
        $this->assertSame([$learned, $pending], $this->savedDoc()['content'][1]['attrs']['questionIds']);

        $topics = $this->tool('get_failure_progress')['structuredContent']['topics'];
        $this->assertSame([[$this->topicId, 1, 2]], array_map(static fn ($t) => [$t['topic_id'], $t['pending'], $t['learned']], $topics));
        $list = $this->tool('get_failure_progress', ['topic_id' => $this->topicId])['structuredContent'];
        $this->assertSame([1, $pending, ['Bien'], 2, 4, 'card'], [$list['total'], ...array_map(static fn ($k) => $list['questions'][0][$k], ['question_id', 'correct_options', 'step', 'steps_total', 'in_notes'])]);
        $page = $this->tool('get_failure_progress', ['topic_id' => $this->topicId, 'include_learned' => true, 'limit' => 1, 'offset' => 1])['structuredContent'];
        $this->assertSame([3, [$noted]], [$page['total'], array_column($page['questions'], 'question_id')]);

        $result = $this->tool('clean_learned_failures', ['topic_id' => $this->topicId])['structuredContent'];
        $this->assertSame([true, 1, 1, [$noted]], [$result['saved'], $result['removed_cards'], $result['removed_callouts'], $result['kept_with_note']]);
        $after = $this->savedDoc()['content'];
        $this->assertSame(['callout', 'callout', 'heading', 'failureCard', 'failureCard'], array_column($after, 'type'));
        $this->assertSame('A medias aún', $after[0]['content'][0]['content'][0]['text']);
        $this->assertFalse($this->tool('clean_learned_failures', ['topic_id' => $this->topicId])['structuredContent']['saved']);

        // Los fallos de otra persona no cuentan como aprendidos
        $this->db->table('question_schedules')->where('question_id', $pending)->update(['due_date' => null, 'user_id' => $this->otherUser()]);
        $this->assertFalse($this->tool('clean_learned_failures', ['topic_id' => $this->topicId])['structuredContent']['saved']);
    }

    private function otherUser(): int
    {
        $this->db->table('users')->insert(['email' => 'otra@example.com', 'password' => '', 'role_id' => (int) $this->db->table('roles')->get()->getRow()->id, 'created_at' => date('Y-m-d H:i:s')]);

        return (int) $this->db->insertID();
    }

    public function testReinforcePromptIsListed(): void
    {
        $rpc = fn (string $method, array $params = []) => json_decode($this->withHeaders(['Authorization' => 'Bearer ' . $this->token])
            ->withBodyFormat('json')->post('mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params])->getJSON(), true);

        $this->assertSame('reforzar_apuntes', $rpc('prompts/list')['result']['prompts'][0]['name']);
        $this->assertStringContainsString('3, 5', $rpc('prompts/get', ['name' => 'reforzar_apuntes', 'arguments' => ['temas' => '3, 5']])['result']['messages'][0]['content']['text']);
        $this->assertSame(-32602, $rpc('prompts/get', ['name' => 'otro'])['error']['code']);
    }
}
