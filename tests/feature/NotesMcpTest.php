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

        foreach (['list_notes', 'get_notes', 'search_notes', 'update_notes'] as $name) {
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
}
