<?php

declare(strict_types=1);

use App\Controllers\Api\NoteController;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;

/**
 * @internal
 */
final class NoteApiTest extends CIUnitTestCase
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

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function call(string $action, int $userId, array $args = [], ?array $body = null, array $query = []): ResponseInterface
    {
        $request = Services::incomingrequest(null, false);
        if ($body !== null) {
            $request->setBody(json_encode($body));
            $request->setHeader('Content-Type', 'application/json');
        }
        $request->setGlobal('get', $query);
        $request->user = ['id' => $userId];

        $controller = new NoteController();
        $controller->initController($request, Services::response(null, false), Services::logger());

        return $controller->{$action}(...$args);
    }

    private function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true);
    }

    private function createUser(string $email): int
    {
        $this->db->table('users')->insert([
            'email'      => $email,
            'password'   => '',
            'role_id'    => (int) $this->db->table('roles')->get()->getRow()->id,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    private function createTopic(int $userId, int $number, string $title, bool $link = true): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('topics')->insert(['title' => $title, 'topic_number' => $number, 'created_at' => $now, 'updated_at' => $now]);
        $topicId = (int) $this->db->insertID();

        if ($link) {
            $this->db->table('user_topics')->insert(['user_id' => $userId, 'topic_id' => $topicId, 'created_at' => $now, 'updated_at' => $now]);
        }

        return $topicId;
    }

    // Pregunta con dos opciones (la segunda es la correcta); devuelve [id pregunta, id opción 1, id opción 2]
    private function createQuestion(int $userId, ?int $topicId, string $statement = '¿Plazo del recurso?'): array
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('questions')->insert([
            'user_id' => $userId, 'statement' => $statement, 'explanation' => 'Art. 122', 'topic_id' => $topicId,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $questionId = (int) $this->db->insertID();

        $this->db->table('question_options')->insert(['question_id' => $questionId, 'text' => '1 mes', 'is_correct' => 0, 'position' => 0]);
        $wrong = (int) $this->db->insertID();
        $this->db->table('question_options')->insert(['question_id' => $questionId, 'text' => '3 meses', 'is_correct' => 1, 'position' => 1]);
        $right = (int) $this->db->insertID();

        return [$questionId, $wrong, $right];
    }

    // Test corregido en el que se contestó mal la pregunta; devuelve el id del test
    private function createFailedTest(int $userId, int $questionId, int $wrongOptionId): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('test_attempts')->insert([
            'user_id' => $userId, 'question_count' => 1, 'status' => 'completed', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $testId = (int) $this->db->insertID();
        $this->db->table('test_attempt_answers')->insert([
            'test_attempt_id' => $testId, 'question_id' => $questionId, 'position' => 1,
            'selected_option_ids' => json_encode([$wrongOptionId]), 'result' => 'wrong', 'created_at' => $now,
        ]);

        return $testId;
    }

    private function paragraphDoc(string $text): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    }

    // ── Guardar y leer ───────────────────────────────────────────────────────

    public function testShowReturnsEmptyNoteBeforeTheFirstSave(): void
    {
        $note = $this->json($this->call('show', $this->userId, [$this->topicId]))['note'];

        $this->assertNull($note['content']);
        $this->assertSame(0, $note['revision']);
    }

    public function testSaveCreatesTheNoteAndBumpsTheRevision(): void
    {
        $first = $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('El Título Preliminar'), 'revision' => 0]);
        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(1, $this->json($first)['note']['revision']);
        $this->assertSame(3, $this->json($first)['note']['word_count']);

        $second = $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Texto nuevo'), 'revision' => 1]);
        $this->assertSame(2, $this->json($second)['note']['revision']);

        $note = $this->json($this->call('show', $this->userId, [$this->topicId]))['note'];
        $this->assertSame('Texto nuevo', $note['content']['content'][0]['content'][0]['text']);
        $this->assertSame(2, $note['revision']);
    }

    public function testSaveWithStaleRevisionIsAConflictAndKeepsTheStoredNote(): void
    {
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Versión A'), 'revision' => 0]);

        $stale = $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Versión B'), 'revision' => 0]);

        $this->assertSame(409, $stale->getStatusCode());
        $this->assertSame('Versión A', $this->json($stale)['note']['content']['content'][0]['content'][0]['text']);
        $this->assertSame(1, $this->json($stale)['note']['revision']);
    }

    public function testForceOverwritesDespiteTheConflict(): void
    {
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Versión A'), 'revision' => 0]);

        $forced = $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Versión B'), 'revision' => 0, 'force' => true]);

        $this->assertSame(200, $forced->getStatusCode());
        $this->assertSame(2, $this->json($forced)['note']['revision']);
    }

    public function testSaveRejectsInvalidDocuments(): void
    {
        $response = $this->call('save', $this->userId, [$this->topicId], ['content' => 'texto', 'revision' => 0]);

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testSaveDropsUnsafeLinks(): void
    {
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'x', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
        ]]]];

        $this->call('save', $this->userId, [$this->topicId], ['content' => $doc, 'revision' => 0]);

        $stored = $this->db->table('topic_notes')->get()->getRowArray();
        $this->assertStringNotContainsString('javascript', $stored['content']);
    }

    public function testNotesAreNotVisibleNorWritableForOtherUsers(): void
    {
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Privado'), 'revision' => 0]);
        $other = $this->createUser('b@example.com');

        $this->assertSame(404, $this->call('show', $other, [$this->topicId])->getStatusCode());
        $this->assertSame(404, $this->call('save', $other, [$this->topicId], ['content' => $this->paragraphDoc('Intruso'), 'revision' => 0])->getStatusCode());
        $this->assertSame([], $this->json($this->call('index', $other))['notes']);
        $this->assertSame([], $this->json($this->call('search', $other, [], null, ['q' => 'Privado']))['results']);
    }

    public function testIndexListsOnlyNotesWithContent(): void
    {
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Los derechos fundamentales'), 'revision' => 0]);
        $emptyTopic = $this->createTopic($this->userId, 2, 'Vacío');
        $this->call('save', $this->userId, [$emptyTopic], ['content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]], 'revision' => 0]);

        $notes = $this->json($this->call('index', $this->userId))['notes'];

        $this->assertCount(1, $notes);
        $this->assertSame($this->topicId, $notes[0]['topic_id']);
        $this->assertSame(3, $notes[0]['word_count']);
        $this->assertSame('Los derechos fundamentales', $notes[0]['preview']);
    }

    public function testSearchFindsTextAndTreatsWildcardsLiterally(): void
    {
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('La reforma exige mayoría del 100% de las Cortes'), 'revision' => 0]);

        $hit = $this->json($this->call('search', $this->userId, [], null, ['q' => 'mayoría']))['results'];
        $this->assertCount(1, $hit);
        $this->assertStringContainsString('mayoría', $hit[0]['snippet']);

        $this->assertCount(1, $this->json($this->call('search', $this->userId, [], null, ['q' => '100%']))['results']);
        $this->assertSame([], $this->json($this->call('search', $this->userId, [], null, ['q' => '%%']))['results']);
        $this->assertSame([], $this->json($this->call('search', $this->userId, [], null, ['q' => 'x']))['results']);
    }

    // ── Enviar fallos a apuntes ──────────────────────────────────────────────

    public function testSendingAFailureCreatesTheSectionWithTheAnswersAndMarksIt(): void
    {
        [$questionId, $wrong] = $this->createQuestion($this->userId, $this->topicId);
        $testId               = $this->createFailedTest($this->userId, $questionId, $wrong);

        $result = $this->json($this->call('addFailures', $this->userId, [], ['question_ids' => [$questionId], 'test_id' => $testId]));

        $this->assertSame([['question_id' => $questionId, 'topic_id' => $this->topicId]], $result['added']);
        $this->assertSame([], $result['skipped']);

        $doc  = $this->json($this->call('show', $this->userId, [$this->topicId]))['note']['content'];
        $card = $doc['content'][1];
        $this->assertSame('Mis fallos', $doc['content'][0]['content'][0]['text']);
        $this->assertSame('failureCard', $card['type']);
        $this->assertSame($questionId, $card['attrs']['questionId']);
        $this->assertSame('wrong', $card['attrs']['result']);
        $this->assertTrue($card['attrs']['options'][0]['selected']);
        $this->assertTrue($card['attrs']['options'][1]['correct']);

        $this->assertSame(1, $this->db->table('topic_note_questions')->where('question_id', $questionId)->countAllResults());
    }

    public function testSendingTheSameFailureTwiceIsSkipped(): void
    {
        [$questionId] = $this->createQuestion($this->userId, $this->topicId);

        $this->call('addFailures', $this->userId, [], ['question_ids' => [$questionId]]);
        $again = $this->json($this->call('addFailures', $this->userId, [], ['question_ids' => [$questionId]]));

        $this->assertSame([], $again['added']);
        $this->assertSame([['question_id' => $questionId, 'reason' => 'already']], $again['skipped']);
        $cards = array_filter(
            $this->json($this->call('show', $this->userId, [$this->topicId]))['note']['content']['content'],
            static fn ($n) => $n['type'] === 'failureCard',
        );
        $this->assertCount(1, $cards);
    }

    public function testFailuresWithoutTopicOrFromOthersAreSkipped(): void
    {
        [$noTopic]    = $this->createQuestion($this->userId, null);
        $other        = $this->createUser('b@example.com');
        $otherTopic   = $this->createTopic($other, 1, 'Ajeno');
        [$notMine]    = $this->createQuestion($other, $otherTopic);
        $unlinkedTopic = $this->createTopic($this->userId, 5, 'Sin vincular', false);
        [$unlinked]   = $this->createQuestion($this->userId, $unlinkedTopic);

        $result = $this->json($this->call('addFailures', $this->userId, [], ['question_ids' => [$noTopic, $notMine, $unlinked, 99999]]));

        $this->assertSame([], $result['added']);
        $reasons = array_column($result['skipped'], 'reason', 'question_id');
        $this->assertSame('no_topic', $reasons[$noTopic]);
        $this->assertSame('not_found', $reasons[$notMine]);
        $this->assertSame('no_topic', $reasons[$unlinked]);
        $this->assertSame('not_found', $reasons[99999]);
    }

    public function testFailuresAreGroupedByTopicAndAppendedToExistingNotes(): void
    {
        $second = $this->createTopic($this->userId, 2, 'Corona');
        [$q1]   = $this->createQuestion($this->userId, $this->topicId, 'Pregunta 1');
        [$q2]   = $this->createQuestion($this->userId, $second, 'Pregunta 2');
        [$q3]   = $this->createQuestion($this->userId, $this->topicId, 'Pregunta 3');
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Mis apuntes previos'), 'revision' => 0]);

        $result = $this->json($this->call('addFailures', $this->userId, [], ['question_ids' => [$q1, $q2, $q3]]));

        $this->assertCount(3, $result['added']);
        $first = $this->json($this->call('show', $this->userId, [$this->topicId]))['note'];
        $this->assertSame('Mis apuntes previos', $first['content']['content'][0]['content'][0]['text']);
        $this->assertSame(['paragraph', 'heading', 'failureCard', 'failureCard', 'paragraph'], array_column($first['content']['content'], 'type'));
        $this->assertSame(2, $first['revision']);

        $this->assertSame(1, $this->json($this->call('show', $this->userId, [$second]))['note']['revision']);
    }

    public function testDeletingTheCardInTheEditorFreesTheQuestionToBeSentAgain(): void
    {
        [$questionId] = $this->createQuestion($this->userId, $this->topicId);
        $this->call('addFailures', $this->userId, [], ['question_ids' => [$questionId]]);
        $revision = $this->json($this->call('show', $this->userId, [$this->topicId]))['note']['revision'];

        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Borré la tarjeta'), 'revision' => $revision]);

        $this->assertSame(0, $this->db->table('topic_note_questions')->countAllResults());
        $again = $this->json($this->call('addFailures', $this->userId, [], ['question_ids' => [$questionId]]));
        $this->assertCount(1, $again['added']);
    }

    public function testAddFailuresValidatesTheRequest(): void
    {
        $this->assertSame(400, $this->call('addFailures', $this->userId, [], ['question_ids' => 'x'])->getStatusCode());
        $this->assertSame(400, $this->call('addFailures', $this->userId, [], ['question_ids' => []])->getStatusCode());
        $this->assertSame(400, $this->call('addFailures', $this->userId, [], ['question_ids' => range(1, 101)])->getStatusCode());

        $otherTest = $this->createUser('b@example.com');
        [$questionId, $wrong] = $this->createQuestion($otherTest, null);
        $foreignTest = $this->createFailedTest($otherTest, $questionId, $wrong);
        $this->assertSame(400, $this->call('addFailures', $this->userId, [], ['question_ids' => [1], 'test_id' => $foreignTest])->getStatusCode());
    }

    public function testTestDetailFlagsQuestionsAlreadyInNotes(): void
    {
        [$sent, $wrongSent]   = $this->createQuestion($this->userId, $this->topicId, 'Enviada');
        $now                  = date('Y-m-d H:i:s');
        $testId               = $this->createFailedTest($this->userId, $sent, $wrongSent);
        [$notSent]            = $this->createQuestion($this->userId, $this->topicId, 'No enviada');
        $this->db->table('test_attempt_answers')->insert([
            'test_attempt_id' => $testId, 'question_id' => $notSent, 'position' => 2, 'result' => 'blank', 'created_at' => $now,
        ]);
        $this->call('addFailures', $this->userId, [], ['question_ids' => [$sent], 'test_id' => $testId]);

        $attempt = $this->db->table('test_attempts')->where('id', $testId)->get()->getRowArray();
        $detail  = service('tests')->detail($attempt);
        $flags   = array_column($detail['questions'], 'in_notes', 'question_id');

        $this->assertTrue($flags[$sent]);
        $this->assertFalse($flags[$notSent]);
    }

    public function testDeletingTheTopicRemovesItsNotes(): void
    {
        $this->call('save', $this->userId, [$this->topicId], ['content' => $this->paragraphDoc('Adiós'), 'revision' => 0]);

        $this->db->table('topics')->where('id', $this->topicId)->delete();

        $this->assertSame(0, $this->db->table('topic_notes')->countAllResults());
    }
}
