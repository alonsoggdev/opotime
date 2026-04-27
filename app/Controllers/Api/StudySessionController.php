<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\StudySessionModel;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class StudySessionController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // POST /api/study-sessions — abre una sesión de estudio
    public function start(): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        if (! $this->validateData($data, [
            'topic_id' => 'required|integer|greater_than[0]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $now   = date('Y-m-d H:i:s');
        $model = new StudySessionModel();

        $model->insert([
            'user_id'          => $userId,
            'topic_id'         => (int) $data['topic_id'],
            'pomodoro_enabled' => empty($data['pomodoro_enabled']) ? 0 : 1,
            'started_at'       => $now,
            'created_at'       => $now,
        ]);

        return $this->respondCreated(['session' => $model->find((int) $model->getInsertID())]);
    }

    // POST /api/study-sessions/:id/end — cierra la sesión
    public function end(int $id): ResponseInterface
    {
        $user   = $this->request->user;
        $model  = new StudySessionModel();
        $session = $model->find($id);

        if ($session === null || (int) $session['user_id'] !== (int) $user['id']) {
            return $this->failNotFound('Sesión no encontrada');
        }

        if ($session['ended_at'] !== null) {
            return $this->respond(['session' => $session]);
        }

        $model->closeSession($id);

        return $this->respond(['session' => $model->find($id)]);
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
