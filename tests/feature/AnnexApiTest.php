<?php

declare(strict_types=1);

use App\Controllers\Api\AnnexController;
use App\Controllers\Api\NoteController;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;

/**
 * @internal
 */
final class AnnexApiTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';

    private int $userId;
    private int $topicId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->userId  = $this->createUser('a@example.com');
        $this->topicId = $this->createTopic($this->userId, 1, 'Constitución');
    }

    protected function tearDown(): void
    {
        // El validador de CodeIgniter es compartido: sin esto, un error de validación de un test se arrastra al siguiente
        Services::resetSingle('validation');
        parent::tearDown();
    }

    private function call(string $controller, string $action, int $userId, array $args = [], ?array $body = null, array $query = []): ResponseInterface
    {
        Services::resetSingle('validation');
        $request = Services::incomingrequest(null, false);
        if ($body !== null) {
            $request->setBody(json_encode($body));
            $request->setHeader('Content-Type', 'application/json');
        }
        $request->setGlobal('get', $query);
        $request->user = ['id' => $userId];

        $instance = new $controller();
        $instance->initController($request, Services::response(null, false), Services::logger());

        return $instance->{$action}(...$args);
    }

    private function annex(string $action, int $userId, array $args = [], ?array $body = null): ResponseInterface
    {
        return $this->call(AnnexController::class, $action, $userId, $args, $body);
    }

    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true);
    }

    private function createUser(string $email): int
    {
        $this->db->table('users')->insert([
            'email' => $email, 'password' => '', 'role_id' => (int) $this->db->table('roles')->get()->getRow()->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    private function createTopic(int $userId, int $number, string $title): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('topics')->insert(['title' => $title, 'topic_number' => $number, 'created_at' => $now, 'updated_at' => $now]);
        $topicId = (int) $this->db->insertID();
        $this->db->table('user_topics')->insert(['user_id' => $userId, 'topic_id' => $topicId, 'created_at' => $now, 'updated_at' => $now]);

        return $topicId;
    }

    private function doc(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }

    private function createAnnex(string $title = 'Constitución Española', ?int $topicId = null): array
    {
        return $this->json($this->annex('store', $this->userId, [], ['title' => $title, 'topic_id' => $topicId]))['annex'];
    }

    public function testCreateAnnexAttachedToATopicOrLoose(): void
    {
        $attached = $this->createAnnex('Constitución Española', $this->topicId);
        $loose    = $this->createAnnex('Ley 39/2015');

        $this->assertSame($this->topicId, $attached['topic_id']);
        $this->assertNull($loose['topic_id']);
        $this->assertSame(1, $attached['revision']);
        $this->assertNull($attached['content']);

        $list = $this->json($this->annex('index', $this->userId))['annexes'];
        $this->assertSame(['Constitución Española', 'Ley 39/2015'], array_column($list, 'title'));
    }

    public function testCreateValidatesTitleAndTopic(): void
    {
        $this->assertSame(400, $this->annex('store', $this->userId, [], ['title' => ''])->getStatusCode());
        $this->assertSame(400, $this->annex('store', $this->userId, [], ['title' => 'X', 'topic_id' => 9999])->getStatusCode());

        $other      = $this->createUser('b@example.com');
        $foreignTop = $this->createTopic($other, 1, 'Ajeno');
        $this->assertSame(400, $this->annex('store', $this->userId, [], ['title' => 'X', 'topic_id' => $foreignTop])->getStatusCode());
    }

    public function testRenameAndMoveAnnex(): void
    {
        $annex = $this->createAnnex();

        $updated = $this->json($this->annex('update', $this->userId, [$annex['id']], ['title' => 'CE 1978', 'topic_id' => $this->topicId]))['annex'];
        $this->assertSame('CE 1978', $updated['title']);
        $this->assertSame($this->topicId, $updated['topic_id']);

        $detached = $this->json($this->annex('update', $this->userId, [$annex['id']], ['topic_id' => null]))['annex'];
        $this->assertNull($detached['topic_id']);
        $this->assertSame('CE 1978', $detached['title']);
    }

    public function testSaveContentBumpsRevisionAndDetectsConflicts(): void
    {
        $annex = $this->createAnnex();

        $first = $this->json($this->annex('saveContent', $this->userId, [$annex['id']], ['content' => $this->doc('Artículo 1'), 'revision' => 1]));
        $this->assertSame(2, $first['annex']['revision']);
        $this->assertSame(2, $first['annex']['word_count']);

        $stale = $this->annex('saveContent', $this->userId, [$annex['id']], ['content' => $this->doc('Otra'), 'revision' => 1]);
        $this->assertSame(409, $stale->getStatusCode());
        $this->assertSame('Artículo 1', $this->json($stale)['annex']['content']['content'][0]['content'][0]['text']);

        $forced = $this->annex('saveContent', $this->userId, [$annex['id']], ['content' => $this->doc('Otra'), 'revision' => 1, 'force' => true]);
        $this->assertSame(200, $forced->getStatusCode());

        $shown = $this->json($this->annex('show', $this->userId, [$annex['id']]))['annex'];
        $this->assertSame('Otra', $shown['content']['content'][0]['content'][0]['text']);
    }

    public function testAnnexesArePrivate(): void
    {
        $annex = $this->createAnnex();
        $other = $this->createUser('b@example.com');

        $this->assertSame(404, $this->annex('show', $other, [$annex['id']])->getStatusCode());
        $this->assertSame(404, $this->annex('update', $other, [$annex['id']], ['title' => 'X'])->getStatusCode());
        $this->assertSame(404, $this->annex('saveContent', $other, [$annex['id']], ['content' => $this->doc('x'), 'revision' => 1])->getStatusCode());
        $this->assertSame(404, $this->annex('delete', $other, [$annex['id']])->getStatusCode());
        $this->assertSame([], $this->json($this->annex('index', $other))['annexes']);
    }

    public function testDeleteAnnexAndKeepItWhenItsTopicIsDeleted(): void
    {
        $kept    = $this->createAnnex('Se queda', $this->topicId);
        $removed = $this->createAnnex('Se borra');

        $this->assertSame(200, $this->annex('delete', $this->userId, [$removed['id']])->getStatusCode());
        $this->assertSame(404, $this->annex('show', $this->userId, [$removed['id']])->getStatusCode());

        $this->db->table('topics')->where('id', $this->topicId)->delete();

        $shown = $this->json($this->annex('show', $this->userId, [$kept['id']]))['annex'];
        $this->assertNull($shown['topic_id']);
    }

    public function testNoteSearchAlsoFindsAnnexes(): void
    {
        $annex = $this->createAnnex('Constitución Española');
        $this->annex('saveContent', $this->userId, [$annex['id']], ['content' => $this->doc('La soberanía nacional reside en el pueblo'), 'revision' => 1]);

        $byText  = $this->json($this->call(NoteController::class, 'search', $this->userId, [], null, ['q' => 'soberanía']))['results'];
        $byTitle = $this->json($this->call(NoteController::class, 'search', $this->userId, [], null, ['q' => 'Constitución']))['results'];

        $this->assertSame([['annex', $annex['id']]], array_map(static fn ($r) => [$r['kind'], $r['id']], $byText));
        $this->assertContains('annex', array_column($byTitle, 'kind'));
    }

    public function testNoteLinksBetweenNotesAreSavedSanitized(): void
    {
        $annex = $this->createAnnex();
        $link  = ['type' => 'noteLink', 'attrs' => ['kind' => 'annex', 'id' => '7', 'quote' => 'art. 1', 'prefix' => 'p', 'suffix' => 's', 'extra' => 'x']];
        $doc   = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'ver', 'marks' => [$link]],
            ['type' => 'text', 'text' => 'mal', 'marks' => [['type' => 'noteLink', 'attrs' => ['kind' => 'evil', 'id' => 1]]]],
        ]]]];

        $this->annex('saveContent', $this->userId, [$annex['id']], ['content' => $doc, 'revision' => 1]);
        $nodes = $this->json($this->annex('show', $this->userId, [$annex['id']]))['annex']['content']['content'][0]['content'];

        $this->assertSame(['kind' => 'annex', 'id' => 7, 'quote' => 'art. 1', 'prefix' => 'p', 'suffix' => 's'], $nodes[0]['marks'][0]['attrs']);
        $this->assertArrayNotHasKey('marks', $nodes[1]);
    }
}
