<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\NoteAnnexModel;
use App\Models\TopicNoteModel;
use App\Models\UserTopicModel;
use App\Services\NoteService;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Apuntes del usuario: un documento por tema
class NoteController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const SEARCH_MIN_LENGTH = 2;

    // GET /api/notes — resumen de los temas que tienen apuntes (sin el documento)
    public function index(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];

        return $this->respond(['notes' => (new TopicNoteModel())->summaryForUser($userId)]);
    }

    // GET /api/notes/search?q=texto — temas cuyos apuntes contienen el texto, con un fragmento
    public function search(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $term   = trim((string) $this->request->getGet('q'));

        if (mb_strlen($term) < self::SEARCH_MIN_LENGTH) {
            return $this->respond(['results' => []]);
        }

        $term    = mb_substr($term, 0, 100);
        $results = [];
        foreach ((new TopicNoteModel())->search($userId, $term) as $row) {
            $results[] = [
                'kind'       => 'topic',
                'id'         => (int) $row['topic_id'],
                'topic_id'   => (int) $row['topic_id'],
                'snippet'    => $this->snippet((string) $row['content_text'], $term),
                'updated_at' => $row['updated_at'],
            ];
        }
        foreach ((new NoteAnnexModel())->search($userId, $term) as $row) {
            $results[] = [
                'kind'       => 'annex',
                'id'         => (int) $row['id'],
                'topic_id'   => null,
                'snippet'    => $this->snippet((string) $row['content_text'], $term) ?: (string) $row['title'],
                'updated_at' => $row['updated_at'],
            ];
        }

        return $this->respond(['results' => $results]);
    }

    // GET /api/notes/topics/:id — apuntes de un tema (sin fila: documento vacío y revision 0)
    public function show(int $topicId): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];

        if ((new UserTopicModel())->findByUserAndTopic($userId, $topicId) === null) {
            return $this->failNotFound('Tema no encontrado');
        }

        $service = new NoteService();

        return $this->respond(['note' => $service->present($topicId, (new TopicNoteModel())->findForTopic($userId, $topicId))]);
    }

    // PUT /api/notes/topics/:id — { content: <documento>, revision: n, force?: bool }
    // Con una revisión distinta a la guardada responde 409 con la nota actual.
    public function save(int $topicId): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];

        if ((new UserTopicModel())->findByUserAndTopic($userId, $topicId) === null) {
            return $this->failNotFound('Tema no encontrado');
        }

        if (strlen((string) $this->request->getBody()) > NoteService::MAX_BYTES + 4096) {
            return $this->fail('Los apuntes de este tema son demasiado largos', 413);
        }

        $data = $this->payload();

        if (! $this->validateData($data, ['revision' => 'required|integer|greater_than_equal_to[0]'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $service = new NoteService();
        $doc     = $service->normalize($data['content'] ?? null);

        if (is_string($doc)) {
            return $this->failValidationErrors(['content' => $doc]);
        }

        $result = $service->save($userId, $topicId, $doc, (int) $data['revision'], ! empty($data['force']));

        if (isset($result['conflict'])) {
            return $this->respond([
                'message' => 'Estos apuntes se han modificado desde otra ventana',
                'note'    => $result['conflict'],
            ], 409);
        }

        return $this->respond($result);
    }

    // POST /api/notes/failures — { question_ids: [...], test_id?: n }
    // Añade las preguntas falladas a la sección "Mis fallos" de los apuntes de su tema.
    public function addFailures(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! isset($data['question_ids']) || ! is_array($data['question_ids'])) {
            return $this->failValidationErrors(['question_ids' => 'Indica las preguntas a enviar']);
        }

        $testId = isset($data['test_id']) && is_numeric($data['test_id']) ? (int) $data['test_id'] : null;
        $result = (new NoteService())->addFailures($userId, $data['question_ids'], $testId);

        return is_string($result) ? $this->fail($result) : $this->respond($result);
    }

    // Fragmento de texto alrededor de la primera aparición del término
    private function snippet(string $text, string $term): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $pos  = mb_stripos($text, $term);

        if ($pos === false) {
            return mb_substr($text, 0, 120);
        }

        $start   = max(0, $pos - 50);
        $snippet = mb_substr($text, $start, 140);

        return ($start > 0 ? '…' : '') . $snippet . (mb_strlen($text) > $start + 140 ? '…' : '');
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);

        if (is_array($json)) {
            return $json;
        }

        $raw = $this->request->getRawInput();

        return is_array($raw) ? $raw : [];
    }
}
