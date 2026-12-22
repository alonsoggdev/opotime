<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TopicReviewModel;
use App\Models\UserTopicModel;

// Corrección de simulacros tipo test y su efecto en el SM-2.
//
// - Una pregunta es correcta solo si se marcan exactamente todas sus opciones correctas
//   (sirve igual para preguntas de respuesta única o múltiple). Sin marcar = en blanco.
// - Nota sobre 10: (aciertos - fallos × penalización) / total × 10, mínimo 0.
// - SM-2: solo las preguntas con tema asignado afectan al algoritmo, una actualización
//   por tema y test, y solo si el tema tiene al menos MIN_QUESTIONS_PER_TOPIC preguntas
//   en el test. Las preguntas sin tema (o solo con bloque) cuentan únicamente para la nota.
class TestScoringService
{
    public const MIN_QUESTIONS_PER_TOPIC = 3;

    // Resultado de una pregunta: 'correct' | 'wrong' | 'blank'
    public function gradeQuestion(array $correctOptionIds, array $selectedOptionIds): string
    {
        if ($selectedOptionIds === []) {
            return 'blank';
        }

        $correct  = array_map('intval', $correctOptionIds);
        $selected = array_values(array_unique(array_map('intval', $selectedOptionIds)));
        sort($correct);
        sort($selected);

        return $correct === $selected ? 'correct' : 'wrong';
    }

    // Nota sobre 10 con penalización por fallo
    public function score(int $correct, int $wrong, int $total, float $penalty): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        $net = $correct - $wrong * $penalty;

        return round(max(0.0, $net / $total * 10), 2);
    }

    // Convierte el % de aciertos de un tema en la nota de repaso (0–10) que recibe el SM-2.
    // Las preguntas en blanco cuentan como no acertadas. Un 70 % ya cuenta como 8 (no penaliza
    // la facilidad): con la penalización por fallo de los tests, el 6 (aprobado) es duro.
    public function reviewScoreFromAccuracy(float $accuracy): int
    {
        return match (true) {
            $accuracy >= 0.9  => 10,
            $accuracy >= 0.7  => 8,
            $accuracy >= 0.6  => 6,
            $accuracy >= 0.4  => 4,
            $accuracy >= 0.2  => 2,
            default           => 0,
        };
    }

    // Agrupa resultados por tema: [topic_id => ['total' => n, 'correct' => n]]
    // $graded: lista de ['topic_id' => ?int, 'result' => string]
    public function groupByTopic(array $graded): array
    {
        $byTopic = [];

        foreach ($graded as $row) {
            if (empty($row['topic_id'])) {
                continue;
            }

            $topicId = (int) $row['topic_id'];
            $byTopic[$topicId] ??= ['total' => 0, 'correct' => 0];
            $byTopic[$topicId]['total']++;

            if ($row['result'] === 'correct') {
                $byTopic[$topicId]['correct']++;
            }
        }

        return $byTopic;
    }

    // Aplica el SM-2 a los temas con suficientes preguntas. Devuelve el resumen por tema
    // (incluidos los que no llegan al mínimo, con applied = false).
    public function applyToTopics(int $userId, array $byTopic, string $now): array
    {
        $userTopicModel = new UserTopicModel();
        $reviewModel    = new TopicReviewModel();
        $sm2            = new SM2Service();
        $deadlines      = service('process')->topicDeadlines($userId);
        $summary        = [];

        foreach ($byTopic as $topicId => $counts) {
            $accuracy = $counts['correct'] / $counts['total'];
            $entry    = [
                'topic_id' => $topicId,
                'total'    => $counts['total'],
                'correct'  => $counts['correct'],
                'review_score' => null,
                'applied'  => false,
            ];

            if ($counts['total'] < self::MIN_QUESTIONS_PER_TOPIC) {
                $summary[] = $entry;
                continue;
            }

            // Solo temas del propio usuario
            $userTopic = $userTopicModel->findByUserAndTopic($userId, $topicId);
            if ($userTopic === null) {
                $summary[] = $entry;
                continue;
            }

            $score = $this->reviewScoreFromAccuracy($accuracy);
            $calc  = $sm2->calculate(
                (float) $userTopic['ease_factor'],
                (int)   $userTopic['interval_days'],
                $score,
                (int)   $userTopic['study_count'],
                isset($userTopic['importance']) ? (int) $userTopic['importance'] : null,
                $sm2->elapsedDays($userTopic['last_studied_at'] ?? null, $now),
            );

            $reviewDays   = $sm2->daysUntilReview($calc['new_interval_days'], $deadlines[$topicId]['date'] ?? null, substr($now, 0, 10));
            $nextReviewAt = date('Y-m-d H:i:s', strtotime("{$now} +{$reviewDays} days"));
            $newStatus    = match (true) {
                $calc['new_interval_days'] >= 21 => 'mastered',
                $calc['new_study_count'] > 0     => 'in_progress',
                default                          => 'not_started',
            };

            // Si hoy ya hay un repaso de test o autoevaluación de este tema, ambos cuentan como uno solo
            // y manda la nota del test: se guarda este y se recalcula el tema con la fusión del día.
            $merge = $reviewModel->hasMergeableToday($userId, $topicId, substr($now, 0, 10));

            $reviewModel->insert([
                'user_id'           => $userId,
                'topic_id'          => $topicId,
                'reviewed_at'       => $now,
                'performance_score' => $score,
                'source'            => 'test',
                'new_interval_days' => $calc['new_interval_days'],
                'new_ease_factor'   => $calc['new_ease_factor'],
                'created_at'        => $now,
            ]);

            if ($merge) {
                $score = (new SM2HistoryService())->recalculateTopic($userId, $topicId) ?? $score;

                $entry['review_score'] = $score;
                $entry['applied']      = true;
                $summary[]             = $entry;
                continue;
            }

            $userTopicModel->update($userTopic['id'], [
                'status'          => $newStatus,
                'study_count'     => $calc['new_study_count'],
                'last_studied_at' => $now,
                'next_review_at'  => $nextReviewAt,
                'ease_factor'     => $calc['new_ease_factor'],
                'interval_days'   => $calc['new_interval_days'],
                'updated_at'      => $now,
            ]);

            $entry['review_score'] = $score;
            $entry['applied']   = true;
            $summary[]          = $entry;
        }

        return $summary;
    }
}
