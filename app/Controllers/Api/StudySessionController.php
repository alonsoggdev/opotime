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

    // POST /api/study-sessions — abre una sesión de estudio de un tema, de la sesión de hoy completa (daily)
    // o libre (free), en la que se estudia lo que se quiera
    public function start(): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        $free   = ($data['free'] ?? false) === true;
        $whole  = $free || ($data['daily'] ?? false) === true;

        if (! $whole && ! $this->validateData($data, [
            'topic_id' => 'required|integer|greater_than[0]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        if ($free) {
            service('dailySession')->fixTopics($userId);
        }

        $now   = date('Y-m-d H:i:s');
        $model = new StudySessionModel();

        $model->insert([
            'user_id'          => $userId,
            'topic_id'         => $whole ? null : (int) $data['topic_id'],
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

    // GET /api/study-sessions/activity — minutos estudiados por día en el último año (para el mapa de calor)
    public function activity(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $since  = date('Y-m-d 00:00:00', strtotime('-365 days'));

        $rows = db_connect()->table('study_sessions')
            ->select('DATE(started_at) AS day, SUM(duration_minutes) AS minutes, COUNT(*) AS sessions')
            ->where('user_id', $userId)
            ->where('ended_at IS NOT NULL', null, false)
            ->where('started_at >=', $since)
            ->groupBy('DATE(started_at)')
            ->orderBy('day', 'ASC')
            ->get()
            ->getResultArray();

        $days = array_map(static fn (array $r): array => [
            'date'     => $r['day'],
            'minutes'  => (int) $r['minutes'],
            'sessions' => (int) $r['sessions'],
        ], $rows);

        return $this->respond(['days' => $days]);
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
