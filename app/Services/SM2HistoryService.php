<?php

declare(strict_types=1);

namespace App\Services;

// Recalcula el SM-2 de los temas de un usuario reaplicando, en orden, todos sus repasos guardados
// (tests, autoevaluaciones, academia, prácticas y simulacros) con las reglas actuales.
//
// Sirve para que un cambio en las reglas (p. ej. la conversión de % de aciertos a nota SM-2)
// también cuente para lo ya hecho. Las notas de los repasos de tests se vuelven a calcular a partir
// de las respuestas guardadas; el resto de repasos conservan la nota que se puso.
// Es idempotente: ejecutarlo dos veces deja el mismo resultado.
//
// Limitación: se usa la importancia actual de cada tema y las fechas de las pruebas actuales,
// porque no se guarda su historial.
class SM2HistoryService
{
    public const INITIAL_EASE_FACTOR   = 2.5;
    public const INITIAL_INTERVAL_DAYS = 1;
    public const MASTERY_INTERVAL_DAYS = 21;

    private SM2Service $sm2;
    private TestScoringService $scoring;

    public function __construct()
    {
        $this->sm2     = new SM2Service();
        $this->scoring = new TestScoringService();
    }

    // Fuentes cuyos repasos del mismo día se fusionan en uno solo (test y autoevaluación miden lo mismo:
    // hacer el test y luego marcar la nota de estudio no debe contar dos veces).
    private const MERGEABLE_SOURCES = ['test', 'self'];

    // Reaplica una secuencia de repasos ya ordenada. Cada repaso: ['score' => float (0–10), 'source' => string,
    // 'date' => 'Y-m-d' (opcional)]. Los repasos seguidos de test/self del mismo día (con 'date') cuentan como uno
    // solo; todos ellos guardan el resultado fusionado. Si hay algún test manda su nota (la más alta, si hay varios):
    // la autoevaluación solo cuenta los días sin test.
    // Devuelve el resultado tras cada repaso y el estado final del tema.
    public function replay(array $reviews, ?int $importance): array
    {
        $ef       = self::INITIAL_EASE_FACTOR;
        $interval = self::INITIAL_INTERVAL_DAYS;
        $count    = 0;
        $status   = 'not_started';
        $steps    = [];
        $lastDate = null;

        foreach ($this->groupSameDay($reviews) as $group) {
            $source = $reviews[$group[0]]['source'] ?? 'self';
            $tests  = array_filter($group, static fn (int $i) => ($reviews[$i]['source'] ?? 'self') === 'test');
            $score  = max(array_map(static fn (int $i) => (float) $reviews[$i]['score'], $tests !== [] ? $tests : $group));
            $date   = $reviews[$group[0]]['date'] ?? null;
            // Días reales desde el repaso anterior (sin fechas, se asume que se repasó a su tiempo)
            $elapsed  = $lastDate !== null && $date !== null ? $this->sm2->elapsedDays($lastDate, $date) : null;
            $lastDate = $date ?? $lastDate;
            $calc     = $this->sm2->calculate($ef, $interval, $score, $count, $importance, $elapsed);

            // Igual que TopicReviewController: lo visto en la academia cuenta la mitad
            if ($source === 'academia') {
                $calc['new_interval_days'] = max(1, (int) round($calc['new_interval_days'] / 2));
                $calc['new_ease_factor']   = (float) round(($ef + $calc['new_ease_factor']) / 2, 2);
            }

            $ef       = $calc['new_ease_factor'];
            $interval = $calc['new_interval_days'];
            $count    = $calc['new_study_count'];
            $status   = match (true) {
                $interval >= self::MASTERY_INTERVAL_DAYS && $source !== 'academia' => 'mastered',
                $count > 0                                                         => 'in_progress',
                default                                                            => 'not_started',
            };

            foreach ($group as $i) {
                $steps[$i] = [
                    'score'             => (float) $reviews[$i]['score'],
                    'effective_score'   => $score,
                    'new_interval_days' => $interval,
                    'new_ease_factor'   => $ef,
                ];
            }
        }

        ksort($steps);

        return [
            'steps' => array_values($steps),
            'final' => [
                'status'        => $status,
                'study_count'   => $count,
                'ease_factor'   => $ef,
                'interval_days' => $interval,
            ],
        ];
    }

    // Agrupa los índices de repasos consecutivos fusionables (mismo día y fuente test/self)
    private function groupSameDay(array $reviews): array
    {
        $groups = [];

        foreach ($reviews as $i => $review) {
            $last = count($groups) - 1;
            if ($last >= 0 && $this->mergeable($reviews[$groups[$last][0]], $review)) {
                $groups[$last][] = $i;
            } else {
                $groups[] = [$i];
            }
        }

        return $groups;
    }

    private function mergeable(array $a, array $b): bool
    {
        return ! empty($a['date']) && ($a['date'] ?? null) === ($b['date'] ?? null)
            && in_array($a['source'] ?? 'self', self::MERGEABLE_SOURCES, true)
            && in_array($b['source'] ?? 'self', self::MERGEABLE_SOURCES, true);
    }

    // Recalcula todos los temas con repasos de un usuario (o solo $onlyTopicId). Con $dryRun no guarda nada.
    // Devuelve un resumen por tema con los valores antes y después.
    public function recalculateUser(int $userId, bool $dryRun = false, ?int $onlyTopicId = null): array
    {
        $db = db_connect();

        $query = $db->table('topic_reviews')->where('user_id', $userId);
        if ($onlyTopicId !== null) {
            $query->where('topic_id', $onlyTopicId);
        }

        $reviews = $query
            ->orderBy('reviewed_at', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        if ($reviews === []) {
            return [];
        }

        $byTopic = [];
        foreach ($reviews as $review) {
            $byTopic[(int) $review['topic_id']][] = $review;
        }

        $userTopics = [];
        foreach ($db->table('user_topics')->where('user_id', $userId)->get()->getResultArray() as $ut) {
            $userTopics[(int) $ut['topic_id']] = $ut;
        }

        $testScores = $this->testScores($userId);
        $deadlines  = service('process')->topicDeadlines($userId);
        $summary    = [];

        if (! $dryRun) {
            $db->transStart();
        }

        foreach ($byTopic as $topicId => $topicReviews) {
            $userTopic = $userTopics[$topicId] ?? null;
            if ($userTopic === null) {
                continue;
            }

            $input = array_map(fn (array $r) => [
                'score'  => (float) ($r['source'] === 'test'
                    ? ($testScores[$r['reviewed_at']][$topicId] ?? $r['performance_score'])
                    : $r['performance_score']),
                'source' => $r['source'],
                'date'   => substr((string) $r['reviewed_at'], 0, 10),
            ], $topicReviews);

            $importance = isset($userTopic['importance']) ? (int) $userTopic['importance'] : null;
            $result     = $this->replay($input, $importance);
            $final      = $result['final'];

            $lastReviewedAt = end($topicReviews)['reviewed_at'];
            $reviewDays     = $this->sm2->daysUntilReview(
                $final['interval_days'],
                $deadlines[$topicId]['date'] ?? null,
                substr($lastReviewedAt, 0, 10),
            );

            $summary[] = [
                'topic_id' => $topicId,
                'before'   => [
                    'ease_factor'   => (float) $userTopic['ease_factor'],
                    'interval_days' => (int) $userTopic['interval_days'],
                    'study_count'   => (int) $userTopic['study_count'],
                    'status'        => $userTopic['status'],
                ],
                'after'      => $final,
                'last_score' => end($result['steps'])['effective_score'] ?? null,
            ];

            if ($dryRun) {
                continue;
            }

            foreach ($topicReviews as $i => $review) {
                $step = $result['steps'][$i];
                if ((float) $review['performance_score'] === $step['score']
                    && (int) $review['new_interval_days'] === $step['new_interval_days']
                    && (float) $review['new_ease_factor'] === $step['new_ease_factor']) {
                    continue;
                }

                $db->table('topic_reviews')->where('id', $review['id'])->update([
                    'performance_score' => $step['score'],
                    'new_interval_days' => $step['new_interval_days'],
                    'new_ease_factor'   => $step['new_ease_factor'],
                ]);
            }

            $db->table('user_topics')->where('id', $userTopic['id'])->update([
                'status'          => $final['status'],
                'study_count'     => $final['study_count'],
                'ease_factor'     => $final['ease_factor'],
                'interval_days'   => $final['interval_days'],
                'last_studied_at' => $lastReviewedAt,
                'next_review_at'  => date('Y-m-d H:i:s', strtotime("{$lastReviewedAt} +{$reviewDays} days")),
                'updated_at'      => date('Y-m-d H:i:s'),
            ]);
        }

        if (! $dryRun) {
            $db->transComplete();
        }

        return $summary;
    }

    // Recalcula un solo tema: se usa tras guardar un repaso de test/autoevaluación cuando ya había otro el mismo día,
    // para que ambos cuenten como uno (manda la nota del test). Devuelve la nota efectiva del último repaso.
    public function recalculateTopic(int $userId, int $topicId): ?float
    {
        $summary = $this->recalculateUser($userId, false, $topicId);

        return $summary[0]['last_score'] ?? null;
    }

    // Recalcula a todos los usuarios con repasos. Devuelve [user_id => nº de temas recalculados].
    public function recalculateAll(bool $dryRun = false): array
    {
        $userIds = array_map(
            'intval',
            array_column(db_connect()->table('topic_reviews')->select('user_id')->distinct()->get()->getResultArray(), 'user_id'),
        );

        $result = [];
        foreach ($userIds as $userId) {
            $result[$userId] = count($this->recalculateUser($userId, $dryRun));
        }

        return $result;
    }

    // Nota de repaso (0–10) de cada tema en cada test corregido, recalculada desde las respuestas guardadas:
    // [completed_at => [topic_id => score]]. Un repaso de test se guarda con reviewed_at = completed_at.
    private function testScores(int $userId): array
    {
        $rows = db_connect()->table('test_attempt_answers taa')
            // El tema que tenía la pregunta entonces: moverla después no cambia los repasos ya hechos
            ->select('ta.completed_at, COALESCE(taa.past_topic_id, q.topic_id) AS topic_id, taa.result')
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->join('questions q', 'q.id = taa.question_id')
            ->where('ta.user_id', $userId)
            ->where('ta.status', 'completed')
            // Los parciales no guardan repaso de sus temas
            ->where('ta.mode <>', TestService::MODE_CUSTOM)
            ->get()->getResultArray();

        $graded = [];
        foreach ($rows as $row) {
            $graded[$row['completed_at']][] = ['topic_id' => $row['topic_id'], 'result' => $row['result']];
        }

        $scores = [];
        foreach ($graded as $completedAt => $answers) {
            foreach ($this->scoring->groupByTopic($answers) as $topicId => $counts) {
                // Si el tema ya no llega al mínimo (p. ej. se reasignaron preguntas) se conserva la nota guardada
                if ($counts['total'] < TestScoringService::MIN_QUESTIONS_PER_TOPIC) {
                    continue;
                }
                $scores[$completedAt][$topicId] = $this->scoring->reviewScoreFromAccuracy($counts['correct'] / $counts['total']);
            }
        }

        return $scores;
    }
}
