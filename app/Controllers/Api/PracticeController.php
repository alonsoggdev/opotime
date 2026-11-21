<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\TopicReviewModel;
use App\Models\UserTopicModel;
use App\Services\ProcessService;
use App\Services\SM2Service;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

// Práctica de casos prácticos y de idiomas: sesiones registradas por el usuario.
// Los temas trabajados con su autoevaluación actualizan el SM-2 (source = tipo de la prueba).
class PracticeController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    private const KINDS = ['caso_practico', 'idiomas'];

    // GET /api/practice?exam_id= — sesiones de una prueba (o de todas) y estadísticas
    public function index(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $examId = (int) ($this->request->getGet('exam_id') ?? 0);

        $builder = db_connect()->table('practice_sessions')
            ->where('user_id', $userId)
            ->orderBy('practiced_at', 'DESC')
            ->orderBy('id', 'DESC');
        if ($examId > 0) {
            $builder->where('exam_id', $examId);
        }
        $sessions = $builder->get()->getResultArray();

        $topics = [];
        if ($sessions !== []) {
            $rows = db_connect()->table('practice_session_topics pst')
                ->select('pst.practice_session_id, pst.topic_id, pst.score, t.title, t.topic_number')
                ->join('topics t', 't.id = pst.topic_id')
                ->whereIn('pst.practice_session_id', array_column($sessions, 'id'))
                ->orderBy('t.topic_number', 'ASC')
                ->get()
                ->getResultArray();
            foreach ($rows as $row) {
                $topics[(int) $row['practice_session_id']][] = $row;
            }
        }

        $sessions = array_map(static fn (array $s): array => [
            ...$s,
            'topics' => $topics[(int) $s['id']] ?? [],
        ], $sessions);

        return $this->respond([
            'sessions' => $sessions,
            'stats'    => $this->stats($sessions),
        ]);
    }

    // POST /api/practice — { exam_id, title?, skill?, duration_minutes?, score?, notes?, topics?: [{ topic_id, score }] }
    public function create(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $data   = $this->payload();

        if (! $this->validateData($data, [
            'exam_id'          => 'required|integer',
            'title'            => 'permit_empty|max_length[255]',
            'skill'            => 'permit_empty|in_list[' . implode(',', ProcessService::LANGUAGE_SKILLS) . ']',
            'duration_minutes' => 'permit_empty|integer|greater_than[0]|less_than_equal_to[1440]',
            'score'            => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[10]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $globalScore = SM2Service::parseScore($data['score'] ?? null);
        if (($data['score'] ?? '') !== '' && ($data['score'] ?? null) !== null && $globalScore === null) {
            return $this->fail('La nota debe estar entre 0 y 10, en pasos de medio punto');
        }

        $exam = service('process')->findOwnedExam($userId, (int) $data['exam_id']);
        if ($exam === null || ! in_array($exam['type'], self::KINDS, true)) {
            return $this->failNotFound('Prueba de caso práctico o de idioma no encontrada');
        }

        // Solo temas del temario de la prueba, con nota 0–10 (medios puntos)
        $allowed = array_flip(service('process')->effectiveTopicIds((int) $exam['id']));
        $topics  = [];
        foreach ((array) ($data['topics'] ?? []) as $item) {
            $item    = (array) $item;
            $topicId = (int) ($item['topic_id'] ?? 0);
            $score   = SM2Service::parseScore($item['score'] ?? null);
            if (! isset($allowed[$topicId])) {
                return $this->fail('Un tema no pertenece al temario de esta prueba');
            }
            if ($score === null) {
                return $this->fail('La nota de cada tema debe estar entre 0 y 10, en pasos de medio punto');
            }
            $topics[$topicId] = $score;
        }

        $now = date('Y-m-d H:i:s');
        $db  = db_connect();
        $db->table('practice_sessions')->insert([
            'user_id'          => $userId,
            'exam_id'          => (int) $exam['id'],
            'kind'             => $exam['type'],
            'title'            => trim((string) ($data['title'] ?? '')) ?: null,
            'skill'            => $exam['type'] === 'idiomas' ? (($data['skill'] ?? '') ?: null) : null,
            'duration_minutes' => ($data['duration_minutes'] ?? '') !== '' && $data['duration_minutes'] !== null ? (int) $data['duration_minutes'] : null,
            'score'            => $globalScore,
            'notes'            => trim((string) ($data['notes'] ?? '')) ?: null,
            'practiced_at'     => $now,
            'created_at'       => $now,
        ]);
        $sessionId = (int) $db->insertID();

        foreach ($topics as $topicId => $score) {
            $db->table('practice_session_topics')->insert([
                'practice_session_id' => $sessionId,
                'topic_id'            => $topicId,
                'score'               => $score,
            ]);
        }

        $this->applyToTopics($userId, $topics, $exam['type'], $now);

        return $this->respondCreated(['session' => $db->table('practice_sessions')->where('id', $sessionId)->get()->getRowArray()]);
    }

    // DELETE /api/practice/:id — borra la sesión del historial (los cambios en el SM-2 se mantienen)
    public function delete(int $id): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $db     = db_connect();

        if ($db->table('practice_sessions')->where('id', $id)->where('user_id', $userId)->countAllResults() === 0) {
            return $this->failNotFound('Sesión no encontrada');
        }

        $db->table('practice_sessions')->where('id', $id)->delete();

        return $this->respondDeleted(['id' => $id]);
    }

    // Aplica el SM-2 a cada tema trabajado, igual que un repaso propio pero con el origen de la práctica
    private function applyToTopics(int $userId, array $topics, string $source, string $now): void
    {
        if ($topics === []) {
            return;
        }

        $userTopicModel = new UserTopicModel();
        $reviewModel    = new TopicReviewModel();
        $sm2            = new SM2Service();
        $deadlines      = service('process')->topicDeadlines($userId);

        foreach ($topics as $topicId => $score) {
            $userTopic = $userTopicModel->findByUserAndTopic($userId, $topicId);
            if ($userTopic === null) {
                continue;
            }

            $calc = $sm2->calculate(
                (float) $userTopic['ease_factor'],
                (int)   $userTopic['interval_days'],
                $score,
                (int)   $userTopic['study_count'],
                isset($userTopic['importance']) ? (int) $userTopic['importance'] : null,
                $sm2->elapsedDays($userTopic['last_studied_at'] ?? null, $now),
            );

            $reviewDays   = $sm2->daysUntilReview($calc['new_interval_days'], $deadlines[$topicId]['date'] ?? null);
            $nextReviewAt = date('Y-m-d H:i:s', strtotime("{$now} +{$reviewDays} days"));
            $newStatus    = match (true) {
                $calc['new_interval_days'] >= 21 => 'mastered',
                $calc['new_study_count'] > 0     => 'in_progress',
                default                          => 'not_started',
            };

            $reviewModel->insert([
                'user_id'           => $userId,
                'topic_id'          => $topicId,
                'reviewed_at'       => $now,
                'performance_score' => $score,
                'source'            => $source,
                'new_interval_days' => $calc['new_interval_days'],
                'new_ease_factor'   => $calc['new_ease_factor'],
                'created_at'        => $now,
            ]);

            $userTopicModel->update($userTopic['id'], [
                'status'          => $newStatus,
                'study_count'     => $calc['new_study_count'],
                'last_studied_at' => $now,
                'next_review_at'  => $nextReviewAt,
                'ease_factor'     => $calc['new_ease_factor'],
                'interval_days'   => $calc['new_interval_days'],
                'updated_at'      => $now,
            ]);
        }
    }

    // Totales: sesiones, minutos (también de los últimos 7 días y por destreza) y nota media
    private function stats(array $sessions): array
    {
        $weekAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
        $minutes = 0;
        $week    = 0;
        $bySkill = [];
        $scores  = [];

        foreach ($sessions as $s) {
            $m        = (int) ($s['duration_minutes'] ?? 0);
            $minutes += $m;
            if ($s['practiced_at'] >= $weekAgo) {
                $week += $m;
            }
            if ($s['skill'] !== null) {
                $bySkill[$s['skill']] = ($bySkill[$s['skill']] ?? 0) + $m;
            }
            if ($s['score'] !== null) {
                $scores[] = (float) $s['score'];
            }
        }

        return [
            'count'            => count($sessions),
            'minutes'          => $minutes,
            'minutes_week'     => $week,
            'minutes_by_skill' => $bySkill,
            'avg_score'        => $scores !== [] ? round(array_sum($scores) / count($scores), 1) : null,
        ];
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
