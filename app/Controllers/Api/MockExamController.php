<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\MockExamModel;
use App\Models\TopicReviewModel;
use App\Models\UserTopicModel;
use App\Services\SM2Service;
use CodeIgniter\API\ResponseTrait;
use CodeIgniter\HTTP\ResponseInterface;

class MockExamController extends BaseController
{
    use ResponseTrait;

    protected $format = 'json';

    // GET /api/mock-exams
    public function index(): ResponseInterface
    {
        $userId = (int) $this->request->user['id'];
        $model  = new MockExamModel();
        $mocks  = $model->findForUser($userId);

        foreach ($mocks as &$mock) {
            $mock['drawn_topics'] = $model->findDrawnTopics((int) $mock['id']);
        }

        return $this->respond(['mock_exams' => $mocks, 'total' => count($mocks)]);
    }

    // POST /api/mock-exams — crea e inicia el simulacro en un solo paso
    public function create(): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        if (! $this->validateData($data, [
            'topic_ids'         => 'required',
            'topics_per_draw'   => 'required|integer|greater_than[0]',
            'topics_to_develop' => 'required|integer|greater_than[0]',
            'duration_minutes'  => 'required|integer|greater_than[0]',
        ])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }

        $topicIds        = array_map('intval', (array) $data['topic_ids']);
        $topicsPerDraw   = (int) $data['topics_per_draw'];
        $topicsToDevelop = (int) $data['topics_to_develop'];
        $duration        = (int) $data['duration_minutes'];
        $examId          = isset($data['exam_id']) ? (int) $data['exam_id'] : null;

        // Solo se guarda la prueba si es del usuario
        if ($examId !== null && service('process')->findOwnedExam($userId, $examId) === null) {
            $examId = null;
        }

        if (count($topicIds) < $topicsPerDraw) {
            return $this->fail('Hay menos temas disponibles que los necesarios para el sorteo.');
        }

        $now = date('Y-m-d H:i:s');
        $db  = db_connect();

        // Crear el simulacro
        $mockModel = new MockExamModel();
        $mockModel->insert([
            'user_id'           => $userId,
            'exam_id'           => $examId,
            'topics_per_draw'   => $topicsPerDraw,
            'topics_to_develop' => $topicsToDevelop,
            'duration_minutes'  => $duration,
            'status'            => 'in_progress',
            'started_at'        => $now,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $mockId = (int) $mockModel->getInsertID();

        // Guardar pool de temas seleccionados
        foreach ($topicIds as $topicId) {
            $db->table('mock_exam_topics')->insert([
                'mock_exam_id' => $mockId,
                'topic_id'     => $topicId,
                'created_at'   => $now,
            ]);
        }

        // Sortear aleatoriamente N temas del pool
        $drawn = $topicIds;
        shuffle($drawn);
        $drawn = array_slice($drawn, 0, $topicsPerDraw);

        // Guardar temas sorteados en results (sin desarrollar aún)
        foreach ($drawn as $topicId) {
            $db->table('mock_exam_results')->insert([
                'mock_exam_id'      => $mockId,
                'topic_id'          => $topicId,
                'was_developed'     => 0,
                'performance_score' => null,
                'created_at'        => $now,
            ]);
        }

        $mock                  = $mockModel->find($mockId);
        $mock['drawn_topics']  = $mockModel->findDrawnTopics($mockId);

        return $this->respondCreated(['mock_exam' => $mock]);
    }

    // POST /api/mock-exams/:id/complete — registra resultados y actualiza SM-2
    public function complete(int $id): ResponseInterface
    {
        $user   = $this->request->user;
        $data   = $this->payload();
        $userId = (int) $user['id'];

        $mockModel = new MockExamModel();
        $mock      = $mockModel->find($id);

        if ($mock === null || (int) $mock['user_id'] !== $userId) {
            return $this->failNotFound('Simulacro no encontrado');
        }
        if ($mock['status'] === 'completed') {
            return $this->fail('El simulacro ya está completado');
        }

        $results = (array) ($data['results'] ?? []);
        $now     = date('Y-m-d H:i:s');
        $db      = db_connect();

        $userTopicModel = new UserTopicModel();
        $reviewModel    = new TopicReviewModel();
        $sm2            = new SM2Service();
        $deadlines      = service('process')->topicDeadlines($userId);

        foreach ($results as $result) {
            $topicId     = (int) ($result['topic_id'] ?? 0);
            $developed   = ! empty($result['was_developed']);
            $score       = SM2Service::parseScore($result['performance_score'] ?? null);

            // Actualizar fila en mock_exam_results
            $db->table('mock_exam_results')
                ->where('mock_exam_id', $id)
                ->where('topic_id', $topicId)
                ->update([
                    'was_developed'     => $developed ? 1 : 0,
                    'performance_score' => $developed ? $score : null,
                ]);

            // Si desarrolló el tema y hay puntuación → actualizar SM-2
            if ($developed && $score !== null) {
                $userTopic = $userTopicModel->findOrCreate($userId, $topicId);
                $calc      = $sm2->calculate(
                    (float) $userTopic['ease_factor'],
                    (int)   $userTopic['interval_days'],
                    $score,
                    (int)   $userTopic['study_count'],
                    isset($userTopic['importance']) ? (int) $userTopic['importance'] : null,
                    $sm2->elapsedDays($userTopic['last_studied_at'] ?? null, date('Y-m-d H:i:s')),
                );

                $reviewDays   = $sm2->daysUntilReview($calc['new_interval_days'], $deadlines[$topicId]['date'] ?? null);
                $nextReviewAt = date('Y-m-d H:i:s', strtotime("+{$reviewDays} days"));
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

        $mockModel->update($id, [
            'status'       => 'completed',
            'completed_at' => $now,
            'updated_at'   => $now,
        ]);

        $mock                 = $mockModel->find($id);
        $mock['drawn_topics'] = $mockModel->findDrawnTopics($id);

        return $this->respond(['mock_exam' => $mock]);
    }

    private function payload(): array
    {
        $json = $this->request->getJSON(true);
        return is_array($json) ? $json : (is_array($this->request->getRawInput()) ? $this->request->getRawInput() : []);
    }
}
