<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\NoteAnnexModel;
use App\Models\UserTopicModel;
use App\Services\NoteService;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Anexos: fuentes de información (la Constitución, una ley…) que amplían los temas
class AnnexController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const TITLE_MAX = 200;

    // GET /api/annexes — todos los anexos del usuario (sin el documento)
    public function index(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];

        return $this->respond(['annexes' => (new NoteAnnexModel())->summaryForUser($userId)]);
    }

    // POST /api/annexes — { title, topic_id? }
    public function store(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, ['title' => 'required|max_length[' . self::TITLE_MAX . ']'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $topicId = $this->resolveTopic($userId, $data);
        if ($topicId === false) {
            return $this->failValidationErrors(['topic_id' => 'Tema no encontrado']);
        }

        $model = new NoteAnnexModel();
        if ($model->where('user_id', $userId)->countAllResults() >= NoteAnnexModel::MAX_PER_USER) {
            return $this->fail('Has alcanzado el máximo de ' . NoteAnnexModel::MAX_PER_USER . ' anexos');
        }

        $now = date('Y-m-d H:i:s');
        $model->insert([
            'user_id'    => $userId,
            'topic_id'   => $topicId,
            'title'      => trim((string) $data['title']),
            'revision'   => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->respondCreated(['annex' => (new NoteService())->presentAnnex($model->findOwned($userId, (int) $model->getInsertID()))]);
    }

    // GET /api/annexes/:id — anexo con su documento
    public function show(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $annex  = (new NoteAnnexModel())->findOwned($userId, $id);

        return $annex === null ? $this->failNotFound('Anexo no encontrado') : $this->respond(['annex' => (new NoteService())->presentAnnex($annex)]);
    }

    // PUT /api/annexes/:id — { title?, topic_id? } (topic_id null = suelto)
    public function update(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $model  = new NoteAnnexModel();
        $annex  = $model->findOwned($userId, $id);

        if ($annex === null) {
            return $this->failNotFound('Anexo no encontrado');
        }

        $data   = $this->payload();
        $update = ['updated_at' => date('Y-m-d H:i:s')];

        if (array_key_exists('title', $data)) {
            if (! $this->validateData($data, ['title' => 'required|max_length[' . self::TITLE_MAX . ']'])) {
                return $this->failValidationErrors($this->validator->getErrors());
            }
            $update['title'] = trim((string) $data['title']);
        }

        if (array_key_exists('topic_id', $data)) {
            $topicId = $this->resolveTopic($userId, $data);
            if ($topicId === false) {
                return $this->failValidationErrors(['topic_id' => 'Tema no encontrado']);
            }
            $update['topic_id'] = $topicId;
        }

        $model->update($id, $update);

        return $this->respond(['annex' => (new NoteService())->presentAnnex($model->findOwned($userId, $id))]);
    }

    // PUT /api/annexes/:id/content — { content: <documento>, revision: n, force?: bool }
    public function saveContent(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];

        if ((new NoteAnnexModel())->findOwned($userId, $id) === null) {
            return $this->failNotFound('Anexo no encontrado');
        }

        if (strlen((string) $this->request->getBody()) > NoteService::MAX_BYTES + 4096) {
            return $this->fail('Este anexo es demasiado largo', 413);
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

        $result = $service->saveAnnex($userId, $id, $doc, (int) $data['revision'], ! empty($data['force']));

        if (isset($result['conflict'])) {
            return $this->respond([
                'message' => 'Este anexo se ha modificado desde otra ventana',
                'annex'   => $result['conflict'],
            ], 409);
        }

        return $this->respond($result);
    }

    // DELETE /api/annexes/:id
    public function delete(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $model  = new NoteAnnexModel();

        if ($model->findOwned($userId, $id) === null) {
            return $this->failNotFound('Anexo no encontrado');
        }

        $model->delete($id);

        return $this->respondDeleted(['deleted' => 1]);
    }

    // topic_id del cuerpo: null (sin tema), el id si es un tema del usuario o false si no lo es
    private function resolveTopic(int $userId, array $data): int|false|null
    {
        $value = $data['topic_id'] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || (new UserTopicModel())->findByUserAndTopic($userId, (int) $value) === null) {
            return false;
        }

        return (int) $value;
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
