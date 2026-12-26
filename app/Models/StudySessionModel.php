<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

// Registro de sesiones de estudio.
// Una sesión se abre con started_at y se cierra actualizando ended_at y duration_minutes.
// topic_id NULL es la sesión de hoy completa o una sesión libre, no la de un tema.
// ended_at NULL significa que la sesión está todavía abierta.
class StudySessionModel extends Model
{
    protected $table      = 'study_sessions';
    protected $primaryKey = 'id';
    protected $returnType = 'array';

    protected $useTimestamps = false;

    protected $allowedFields = [
        'user_id',
        'topic_id',
        'pomodoro_enabled',
        'started_at',
        'ended_at',
        'duration_minutes',
        'notes',
        'created_at',
    ];

    protected $validationRules = [
        'user_id'  => 'required|integer',
        'topic_id' => 'permit_empty|integer',
    ];

    // Abre una sesión nueva para el usuario y tema dados
    public function openSession(int $userId, int $topicId): int
    {
        $now = date('Y-m-d H:i:s');

        $this->insert([
            'user_id'    => $userId,
            'topic_id'   => $topicId,
            'started_at' => $now,
            'created_at' => $now,
        ]);

        return (int) $this->getInsertID();
    }

    // Cierra una sesión existente calculando la duración
    public function closeSession(int $sessionId, ?string $notes = null): bool
    {
        $session = $this->find($sessionId);

        if ($session === null || $session['ended_at'] !== null) {
            return false;
        }

        $now            = date('Y-m-d H:i:s');
        $startedAt      = strtotime($session['started_at']);
        $durationMinutes = (int) round((time() - $startedAt) / 60);

        return $this->update($sessionId, [
            'ended_at'         => $now,
            'duration_minutes' => $durationMinutes,
            'notes'            => $notes,
        ]);
    }

    // Sesión actualmente abierta de un usuario para un tema (si existe)
    public function findOpenSession(int $userId, int $topicId): ?array
    {
        $row = $this->where('user_id', $userId)
            ->where('topic_id', $topicId)
            ->where('ended_at IS NULL', null, false)
            ->orderBy('started_at', 'DESC')
            ->first();

        return $row ?: null;
    }

    // Historial de sesiones de un usuario con info del tema
    public function findForUser(int $userId, int $limit = 20): array
    {
        return $this->select('study_sessions.*, topics.title, topics.topic_number')
            ->join('topics', 'topics.id = study_sessions.topic_id', 'left')
            ->where('study_sessions.user_id', $userId)
            ->orderBy('study_sessions.started_at', 'DESC')
            ->findAll($limit);
    }
}
