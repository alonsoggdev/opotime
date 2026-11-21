<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\StudySessionModel;
use App\Models\TopicReviewModel;
use App\Models\UserTopicModel;
use App\Services\SM2HistoryService;
use App\Services\SM2Service;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class TopicReviewController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // POST /api/topic-reviews — registra un repaso y actualiza SM-2
    public function create(): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        if (! $this->validateData($data, [
            'topic_id'          => 'required|integer|greater_than[0]',
            'performance_score' => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[10]',
            'source'            => 'permit_empty|in_list[self,academia]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $score = SM2Service::parseScore($data['performance_score']);
        if ($score === null) {
            return $this->fail('La nota debe estar entre 0 y 10, en pasos de medio punto');
        }

        $topicId   = (int) $data['topic_id'];
        $sessionId = isset($data['session_id']) ? (int) $data['session_id'] : null;
        $source    = $data['source'] ?? 'self';

        $userTopicModel = new UserTopicModel();
        $userTopic      = $userTopicModel->findOrCreate($userId, $topicId);

        $now    = date('Y-m-d H:i:s');
        $sm2    = new SM2Service();
        $result = $sm2->calculate(
            (float) $userTopic['ease_factor'],
            (int)   $userTopic['interval_days'],
            $score,
            (int)   $userTopic['study_count'],
            isset($userTopic['importance']) ? (int) $userTopic['importance'] : null,
            $sm2->elapsedDays($userTopic['last_studied_at'] ?? null, $now),
        );

        // Un repaso "visto en la academia" cuenta para el progreso, pero con un
        // efecto más débil que un repaso propio: la exposición pasiva en clase
        // no refuerza la memoria tanto como el autoestudio con recuerdo activo.
        if ($source === 'academia') {
            $result['new_interval_days'] = max(1, (int) round($result['new_interval_days'] / 2));
            $result['new_ease_factor']   = (float) round(
                ((float) $userTopic['ease_factor'] + $result['new_ease_factor']) / 2,
                2,
            );
        }

        // El SM-2 guarda su intervalo, pero el repaso se adelanta si la prueba del tema llega antes
        $deadline     = service('process')->topicDeadlines($userId)[$topicId]['date'] ?? null;
        $reviewDays   = $sm2->daysUntilReview($result['new_interval_days'], $deadline);
        $nextReviewAt = date('Y-m-d H:i:s', strtotime("+{$reviewDays} days"));

        $newStatus = match (true) {
            // Dominar un tema requiere haberlo autoevaluado, no solo haberlo visto en clase
            $result['new_interval_days'] >= 21 && $source !== 'academia' => 'mastered',
            $result['new_study_count'] > 0                               => 'in_progress',
            default                                                      => 'not_started',
        };

        $reviewModel = new TopicReviewModel();
        // Si hoy ya hay un repaso de test o autoevaluación de este tema, este se fusiona con él
        // (cuenta la nota más alta del día) en vez de avanzar el SM-2 por segunda vez
        $merge    = $source === 'self' && $reviewModel->hasMergeableToday($userId, $topicId, date('Y-m-d'));
        $inserted = $reviewModel->insert([
            'user_id'           => $userId,
            'topic_id'          => $topicId,
            'reviewed_at'       => $now,
            'performance_score' => $score,
            'source'            => $source,
            'new_interval_days' => $result['new_interval_days'],
            'new_ease_factor'   => $result['new_ease_factor'],
            'created_at'        => $now,
        ]);

        // Si el repaso no se guarda no hay que tocar el SM-2: el tema no aparecería como estudiado hoy
        if ($inserted === false) {
            return $this->fail($reviewModel->errors() ?: 'No se pudo guardar el repaso');
        }

        if ($merge) {
            (new SM2HistoryService())->recalculateTopic($userId, $topicId);
        } else {
            $userTopicModel->update($userTopic['id'], [
                'status'          => $newStatus,
                'study_count'     => $result['new_study_count'],
                'last_studied_at' => $now,
                'next_review_at'  => $nextReviewAt,
                'ease_factor'     => $result['new_ease_factor'],
                'interval_days'   => $result['new_interval_days'],
                'updated_at'      => $now,
            ]);
        }

        if ($sessionId !== null) {
            (new StudySessionModel())->closeSession($sessionId);
        }

        return $this->respondCreated([
            'review'     => $reviewModel->find((int) $reviewModel->getInsertID()),
            'user_topic' => $userTopicModel->find($userTopic['id']),
        ]);
    }

    // GET /api/topic-reviews/history — todos los repasos del usuario, por tema y en orden cronológico
    // (con ellos se dibuja la curva del olvido real de cada tema)
    public function history(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];

        $rows = db_connect()->table('topic_reviews')
            ->select('topic_id, reviewed_at, performance_score, new_interval_days, source')
            ->where('user_id', $userId)
            ->orderBy('reviewed_at', 'ASC')
            ->get()
            ->getResultArray();

        $byTopic = [];
        foreach ($rows as $row) {
            $byTopic[(int) $row['topic_id']][] = [
                'reviewed_at'       => $row['reviewed_at'],
                'performance_score' => (float) $row['performance_score'],
                'interval_days'     => (int) $row['new_interval_days'],
                'source'            => $row['source'],
            ];
        }

        return $this->respond(['history' => (object) $byTopic]);
    }

    // GET /api/topic-reviews/today — repasos realizados hoy (un registro por tema, el más reciente)
    public function today(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $today  = date('Y-m-d');

        $db        = db_connect();
        $todayStart = $today . ' 00:00:00';
        $todayEnd   = $today . ' 23:59:59';

        $rows = $db->table('topic_reviews')
            ->select('topic_id, performance_score')
            ->where('user_id', $userId)
            ->where('reviewed_at >=', $todayStart)
            ->where('reviewed_at <=', $todayEnd)
            // Tests y práctica de casos/idiomas no cuentan como estudio del día
            ->whereIn('source', ['self', 'academia'])
            ->orderBy('reviewed_at', 'DESC')
            ->get()
            ->getResultArray();

        // Un score por tema: el primero (más reciente gracias al ORDER BY DESC)
        $byTopic = [];
        foreach ($rows as $row) {
            $tid = (int) $row['topic_id'];
            if (! isset($byTopic[$tid])) {
                $byTopic[$tid] = (float) $row['performance_score'];
            }
        }

        return $this->respond(['reviews' => $byTopic]);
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
