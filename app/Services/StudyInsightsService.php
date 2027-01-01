<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuestionModel;
use App\Models\TestAttemptModel;

// Análisis de los tests del usuario: dónde falla más, qué preguntas se le resisten y qué
// conviene repasar. Lo usan Oppy (la mascota) en la app, el servidor MCP y el chat con IA.
//
// "Fallo" = respuesta incorrecta o en blanco en un test corregido.
class StudyInsightsService
{
    // Respuestas mínimas en un tema para considerarlo en el ranking de temas débiles
    public const MIN_ANSWERS = 3;

    // Temas con peor % de aciertos (de menor a mayor)
    public function weakTopics(int $userId, int $limit = 5, int $minAnswers = self::MIN_ANSWERS): array
    {
        $rows = db_connect()->query(
            "SELECT q.topic_id, t.title, t.topic_number, tc.name AS category_name,
                    COUNT(*) AS total,
                    SUM(taa.result = 'correct') AS correct,
                    SUM(taa.result = 'wrong') AS wrong,
                    SUM(taa.result = 'blank') AS blank,
                    MAX(ta.completed_at) AS last_seen_at
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             JOIN questions q ON q.id = taa.question_id
             JOIN topics t ON t.id = q.topic_id
             LEFT JOIN topic_categories tc ON tc.id = t.category_id
             WHERE ta.user_id = ? AND ta.status = 'completed' AND taa.result IS NOT NULL
             GROUP BY q.topic_id, t.title, t.topic_number, tc.name
             HAVING COUNT(*) >= ?
             ORDER BY SUM(taa.result = 'correct') / COUNT(*) ASC, COUNT(*) DESC
             LIMIT ?",
            [$userId, max(1, $minAnswers), max(1, $limit)],
        )->getResultArray();

        return array_map(fn (array $r) => $this->topicRow($r), $rows);
    }

    // Bloques con peor % de aciertos. El bloque de una pregunta es el suyo o el de su tema.
    public function weakBlocks(int $userId, int $limit = 5, int $minAnswers = self::MIN_ANSWERS): array
    {
        $rows = db_connect()->query(
            "SELECT tc.id AS category_id, tc.name AS category_name,
                    COUNT(*) AS total,
                    SUM(taa.result = 'correct') AS correct,
                    SUM(taa.result = 'wrong') AS wrong,
                    SUM(taa.result = 'blank') AS blank
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             JOIN questions q ON q.id = taa.question_id
             LEFT JOIN topics t ON t.id = q.topic_id
             JOIN topic_categories tc ON tc.id = COALESCE(q.category_id, t.category_id)
             WHERE ta.user_id = ? AND ta.status = 'completed' AND taa.result IS NOT NULL
             GROUP BY tc.id, tc.name
             HAVING COUNT(*) >= ?
             ORDER BY SUM(taa.result = 'correct') / COUNT(*) ASC, COUNT(*) DESC
             LIMIT ?",
            [$userId, max(1, $minAnswers), max(1, $limit)],
        )->getResultArray();

        return array_map(static function (array $r): array {
            $total = (int) $r['total'];

            return [
                'category_id'   => (int) $r['category_id'],
                'category_name' => $r['category_name'],
                'total'         => $total,
                'correct'       => (int) $r['correct'],
                'wrong'         => (int) $r['wrong'],
                'blank'         => (int) $r['blank'],
                'accuracy'      => $total > 0 ? round((int) $r['correct'] / $total * 100) : 0,
            ];
        }, $rows);
    }

    // Preguntas que más veces ha fallado (o dejado en blanco), con sus opciones y la correcta.
    // $topicId limita a un tema.
    public function mostFailedQuestions(int $userId, int $limit = 10, ?int $topicId = null, bool $withOptions = true): array
    {
        $params = [$userId];
        $topicFilter = '';
        if ($topicId !== null) {
            $topicFilter = ' AND q.topic_id = ?';
            $params[]    = $topicId;
        }
        $params[] = max(1, $limit);

        $rows = db_connect()->query(
            "SELECT q.id, q.statement, q.explanation, q.topic_id, t.title AS topic_title, t.topic_number,
                    COUNT(*) AS times_seen,
                    SUM(taa.result <> 'correct') AS times_failed,
                    SUM(taa.result = 'blank') AS times_blank,
                    SUBSTRING_INDEX(GROUP_CONCAT(taa.result ORDER BY ta.completed_at DESC, taa.id DESC), ',', 1) AS last_result,
                    MAX(ta.completed_at) AS last_seen_at
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             JOIN questions q ON q.id = taa.question_id
             LEFT JOIN topics t ON t.id = q.topic_id
             WHERE q.user_id = ? AND ta.status = 'completed' AND taa.result IS NOT NULL{$topicFilter}
             GROUP BY q.id, q.statement, q.explanation, q.topic_id, t.title, t.topic_number
             HAVING SUM(taa.result <> 'correct') > 0
             ORDER BY SUM(taa.result <> 'correct') DESC, SUM(taa.result <> 'correct') / COUNT(*) DESC, MAX(ta.completed_at) DESC
             LIMIT ?",
            $params,
        )->getResultArray();

        if ($withOptions) {
            $rows = (new QuestionModel())->attachOptions($rows);
        }

        return array_map(static function (array $r) use ($withOptions): array {
            $question = [
                'question_id'  => (int) $r['id'],
                'statement'    => $r['statement'],
                'topic_id'     => $r['topic_id'] !== null ? (int) $r['topic_id'] : null,
                'topic_title'  => $r['topic_title'],
                'topic_number' => $r['topic_number'] !== null ? (int) $r['topic_number'] : null,
                'times_seen'   => (int) $r['times_seen'],
                'times_failed' => (int) $r['times_failed'],
                'times_blank'  => (int) $r['times_blank'],
                'last_result'  => $r['last_result'],
                'last_seen_at' => $r['last_seen_at'],
            ];
            if ($withOptions) {
                $question['explanation'] = $r['explanation'];
                $question['options']     = array_map(static fn (array $o) => [
                    'text'       => $o['text'] ?? $o['option_text'] ?? '',
                    'is_correct' => (int) ($o['is_correct'] ?? 0) === 1,
                ], $r['options'] ?? []);
            }

            return $question;
        }, $rows);
    }

    // Últimos tests corregidos (sin preguntas)
    public function recentTests(int $userId, int $limit = 10): array
    {
        $rows = (new TestAttemptModel())
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->orderBy('completed_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll(max(1, $limit));

        return array_map(fn (array $t) => $this->testRow($t), $rows);
    }

    // Último test corregido del usuario, o null
    public function lastCompletedTestId(int $userId): ?int
    {
        $row = (new TestAttemptModel())
            ->select('id')
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->orderBy('completed_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        return $row ? (int) $row['id'] : null;
    }

    // Análisis de un test corregido: fallos por tema dentro del test, preguntas que ya se habían
    // fallado antes, comparación con la media y los consejos de Oppy. null si no existe o no está corregido.
    public function testInsights(int $userId, int $attemptId): ?array
    {
        $attemptModel = new TestAttemptModel();
        $attempt      = $attemptModel->findOwned($userId, $attemptId);
        if ($attempt === null || $attempt['status'] !== 'completed') {
            return null;
        }

        $answers = array_values(array_filter(
            $attemptModel->findAnswers($attemptId),
            static fn (array $a) => $a['statement'] !== null && $a['result'] !== null,
        ));

        // Fallos por tema dentro de este test
        $byTopic = [];
        foreach ($answers as $a) {
            $key = $a['topic_id'] !== null ? (int) $a['topic_id'] : 0;
            $byTopic[$key] ??= [
                'topic_id'     => $key ?: null,
                'title'        => $key ? $a['topic_title'] : null,
                'topic_number' => $key && $a['topic_number'] !== null ? (int) $a['topic_number'] : null,
                'total'        => 0,
                'correct'      => 0,
                'wrong'        => 0,
                'blank'        => 0,
            ];
            $byTopic[$key]['total']++;
            $byTopic[$key][$a['result']]++;
        }
        $topics = array_values(array_map(static function (array $t): array {
            $t['failed']   = $t['wrong'] + $t['blank'];
            $t['accuracy'] = $t['total'] > 0 ? round($t['correct'] / $t['total'] * 100) : 0;

            return $t;
        }, $byTopic));
        usort($topics, static fn ($a, $b) => [$b['failed'], $a['accuracy']] <=> [$a['failed'], $b['accuracy']]);

        // Preguntas falladas aquí que ya se habían fallado en tests anteriores
        $failedHere = array_values(array_filter($answers, static fn ($a) => $a['result'] !== 'correct'));
        $history    = $this->questionHistory($userId, array_map(static fn ($a) => (int) $a['question_id'], $failedHere), $attemptId);
        $repeated   = [];
        foreach ($failedHere as $a) {
            $h = $history[(int) $a['question_id']] ?? null;
            if ($h !== null && $h['failed'] > 0) {
                $repeated[] = [
                    'question_id'         => (int) $a['question_id'],
                    'statement'           => $a['statement'],
                    'topic_id'            => $a['topic_id'] !== null ? (int) $a['topic_id'] : null,
                    'topic_title'         => $a['topic_title'],
                    'topic_number'        => $a['topic_number'] !== null ? (int) $a['topic_number'] : null,
                    'times_failed_before' => $h['failed'],
                    'times_seen_before'   => $h['seen'],
                ];
            }
        }
        usort($repeated, static fn ($a, $b) => $b['times_failed_before'] <=> $a['times_failed_before']);

        // Dudas: preguntas en las que se marcaron opciones posibles
        $doubted        = array_filter($answers, static fn ($a) => ! empty($a['possible_option_ids']));
        $doubtedCorrect = count(array_filter($doubted, static fn ($a) => $a['result'] === 'correct'));

        $previousAverage = $this->previousAverage($userId, $attempt);

        $insights = [
            'test'             => $this->testRow($attempt),
            'topics'           => $topics,
            'repeated_failures' => array_slice($repeated, 0, 10),
            'doubts'           => ['total' => count($doubted), 'correct' => $doubtedCorrect],
            'previous_average' => $previousAverage,
            'weak_topics'      => $this->weakTopics($userId, 5),
        ];

        return [...$insights, ...$this->oppyAdvice($insights)];
    }

    // Resumen general para Oppy y para el MCP
    public function overview(int $userId): array
    {
        $db = db_connect();

        $totals = $db->query(
            "SELECT COUNT(*) AS tests, AVG(score) AS avg_score
             FROM test_attempts WHERE user_id = ? AND status = 'completed'",
            [$userId],
        )->getRowArray();

        $answers = $db->query(
            "SELECT COUNT(*) AS total, SUM(taa.result = 'correct') AS correct
             FROM test_attempt_answers taa
             JOIN test_attempts ta ON ta.id = taa.test_attempt_id
             WHERE ta.user_id = ? AND ta.status = 'completed' AND taa.result IS NOT NULL",
            [$userId],
        )->getRowArray();

        $recent      = $this->recentTests($userId, 5);
        $recentAvg   = $recent === [] ? null : round(array_sum(array_column($recent, 'score')) / count($recent), 2);
        $weakTopics  = $this->weakTopics($userId, 5);
        $weakBlocks  = $this->weakBlocks($userId, 3);
        $questions   = (int) $db->table('questions')->where('user_id', $userId)->countAllResults();
        $totalAnswers = (int) ($answers['total'] ?? 0);

        $overview = [
            'tests_completed'    => (int) ($totals['tests'] ?? 0),
            'average_score'      => $totals['avg_score'] !== null ? round((float) $totals['avg_score'], 2) : null,
            'recent_average'     => $recentAvg,
            'questions_in_bank'  => $questions,
            'answers_total'      => $totalAnswers,
            'accuracy'           => $totalAnswers > 0 ? round((int) $answers['correct'] / $totalAnswers * 100) : null,
            'recent_tests'       => $recent,
            'weak_topics'        => $weakTopics,
            'weak_blocks'        => $weakBlocks,
            'most_failed'        => $this->mostFailedQuestions($userId, 5, null, false),
        ];

        $overview['tips'] = $this->overviewTips($overview);

        return $overview;
    }

    // ── Consejos de Oppy (sin IA) ──────────────────────────────────────────────

    // Titular, consejos y temas sugeridos para repasar tras un test
    private function oppyAdvice(array $insights): array
    {
        $test     = $insights['test'];
        $score    = (float) ($test['score'] ?? 0);
        $tips     = [];
        $suggest  = [];

        if ($score >= 8) {
            $headline = '¡Muy buen test! Vas fuerte.';
        } elseif ($score >= 5) {
            $headline = 'Aprobado. Vamos a pulir los fallos.';
        } else {
            $headline = 'Este ha costado, pero de los fallos se aprende. Te digo por dónde empezar.';
        }

        $previous = $insights['previous_average'];
        if ($previous !== null) {
            $diff = round($score - $previous, 2);
            if ($diff >= 0.5) {
                $tips[] = sprintf('Has sacado %s puntos más que tu media de los últimos tests (%s).', $this->num($diff), $this->num($previous));
            } elseif ($diff <= -0.5) {
                $tips[] = sprintf('Estás %s puntos por debajo de tu media de los últimos tests (%s). Un mal día lo tiene cualquiera.', $this->num(abs($diff)), $this->num($previous));
            }
        }

        $failingTopics = array_values(array_filter($insights['topics'], static fn ($t) => $t['topic_id'] !== null && $t['failed'] > 0));
        if ($failingTopics !== []) {
            $worst  = $failingTopics[0];
            $tips[] = sprintf(
                'Donde más has fallado es %s: %d de %d sin acertar.',
                $this->topicLabel($worst),
                $worst['failed'],
                $worst['total'],
            );
            foreach (array_slice($failingTopics, 0, 3) as $t) {
                $suggest[] = (int) $t['topic_id'];
            }
            if (isset($failingTopics[1])) {
                $tips[] = sprintf('Le sigue %s (%d de %d).', $this->topicLabel($failingTopics[1]), $failingTopics[1]['failed'], $failingTopics[1]['total']);
            }
        } elseif ((int) $test['wrong_count'] + (int) $test['blank_count'] === 0) {
            $tips[] = 'Ni un solo fallo. Perfecto.';
        }

        $repeated = $insights['repeated_failures'];
        if ($repeated !== []) {
            $tips[] = count($repeated) === 1
                ? 'Hay 1 pregunta que ya habías fallado antes. Esa se te resiste: repásala con calma.'
                : sprintf('Hay %d preguntas que ya habías fallado antes. Esas se te resisten: repásalas con calma.', count($repeated));
        }

        $total = max(1, (int) $test['question_count']);
        $blank = (int) $test['blank_count'];
        if ($blank / $total >= 0.2) {
            $tips[] = (float) $test['penalty'] > 0
                ? sprintf('Has dejado %d en blanco. Con penalización está bien no arriesgar, pero si dudas solo entre dos opciones suele compensar contestar.', $blank)
                : sprintf('Has dejado %d en blanco y los fallos no restan: ¡contesta siempre!', $blank);
        }

        $doubts = $insights['doubts'];
        if ($doubts['total'] >= 3) {
            $tips[] = sprintf(
                'Cuando dudabas acertaste %d de %d (%d%%).',
                $doubts['correct'],
                $doubts['total'],
                round($doubts['correct'] / $doubts['total'] * 100),
            );
        }

        // Si este test no deja temas claros, se sugieren los más débiles de siempre
        if ($suggest === []) {
            foreach (array_slice($insights['weak_topics'], 0, 3) as $t) {
                if ($t['accuracy'] < 70) {
                    $suggest[] = (int) $t['topic_id'];
                }
            }
        }

        return [
            'headline'           => $headline,
            'tips'               => $tips,
            'suggested_topic_ids' => array_values(array_unique($suggest)),
        ];
    }

    // Consejos generales a partir del historial
    private function overviewTips(array $o): array
    {
        if ($o['tests_completed'] === 0) {
            return $o['questions_in_bank'] > 0
                ? ['Ya tienes preguntas en tu banco. Haz tu primer test y te diré en qué fallas más.']
                : ['Añade preguntas a tu banco y haz un test: después te diré en qué temas fallas más.'];
        }

        $tips = [];
        if ($o['weak_topics'] !== []) {
            $w      = $o['weak_topics'][0];
            $tips[] = sprintf('Tu tema más flojo ahora mismo es %s: aciertas el %d%%.', $this->topicLabel($w), $w['accuracy']);
        }
        if ($o['weak_blocks'] !== [] && $o['weak_blocks'][0]['accuracy'] < 60) {
            $tips[] = sprintf('Por bloques, el que más se te atraganta es %s (%d%% de aciertos).', $o['weak_blocks'][0]['category_name'], $o['weak_blocks'][0]['accuracy']);
        }
        if ($o['most_failed'] !== [] && $o['most_failed'][0]['times_failed'] >= 2) {
            $tips[] = sprintf('Tienes una pregunta que has fallado %d veces. Mírala en el apartado de falladas.', $o['most_failed'][0]['times_failed']);
        }
        if ($o['recent_average'] !== null && $o['average_score'] !== null) {
            $diff = $o['recent_average'] - $o['average_score'];
            if ($diff >= 0.5) {
                $tips[] = sprintf('Tus últimos tests van mejor que tu media (%s frente a %s). ¡Sigue así!', $this->num($o['recent_average']), $this->num($o['average_score']));
            } elseif ($diff <= -0.5) {
                $tips[] = sprintf('Tus últimos tests van algo peor que tu media (%s frente a %s). Quizá toca repasar antes de seguir.', $this->num($o['recent_average']), $this->num($o['average_score']));
            }
        }

        return $tips === [] ? ['Vas bien. Sigue haciendo tests y te aviso en cuanto vea un patrón.'] : $tips;
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    // [question_id => ['seen' => n, 'failed' => n]] en tests corregidos distintos de $excludeAttemptId
    private function questionHistory(int $userId, array $questionIds, int $excludeAttemptId): array
    {
        if ($questionIds === []) {
            return [];
        }

        $rows = db_connect()->table('test_attempt_answers taa')
            ->select("taa.question_id, COUNT(*) AS seen, SUM(taa.result <> 'correct') AS failed", false)
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('ta.user_id', $userId)
            ->where('ta.status', 'completed')
            ->where('ta.id !=', $excludeAttemptId)
            ->where('taa.result IS NOT NULL', null, false)
            ->whereIn('taa.question_id', $questionIds)
            ->groupBy('taa.question_id')
            ->get()
            ->getResultArray();

        $history = [];
        foreach ($rows as $r) {
            $history[(int) $r['question_id']] = ['seen' => (int) $r['seen'], 'failed' => (int) $r['failed']];
        }

        return $history;
    }

    // Nota media de los 5 tests corregidos anteriores a este
    private function previousAverage(int $userId, array $attempt): ?float
    {
        $row = db_connect()->query(
            "SELECT AVG(score) AS avg_score, COUNT(*) AS n FROM (
                SELECT score FROM test_attempts
                WHERE user_id = ? AND status = 'completed' AND id <> ? AND completed_at <= ?
                ORDER BY completed_at DESC, id DESC LIMIT 5
             ) prev",
            [$userId, (int) $attempt['id'], $attempt['completed_at']],
        )->getRowArray();

        return (int) ($row['n'] ?? 0) > 0 ? round((float) $row['avg_score'], 2) : null;
    }

    private function topicRow(array $r): array
    {
        $total = (int) $r['total'];

        return [
            'topic_id'      => (int) $r['topic_id'],
            'title'         => $r['title'],
            'topic_number'  => $r['topic_number'] !== null ? (int) $r['topic_number'] : null,
            'category_name' => $r['category_name'] ?? null,
            'total'         => $total,
            'correct'       => (int) $r['correct'],
            'wrong'         => (int) $r['wrong'],
            'blank'         => (int) $r['blank'],
            'accuracy'      => $total > 0 ? round((int) $r['correct'] / $total * 100) : 0,
            'last_seen_at'  => $r['last_seen_at'] ?? null,
        ];
    }

    private function testRow(array $t): array
    {
        return [
            'test_id'        => (int) $t['id'],
            'mode'           => $t['mode'],
            'title'          => $t['title'],
            'question_count' => (int) $t['question_count'],
            'correct_count'  => $t['correct_count'] !== null ? (int) $t['correct_count'] : null,
            'wrong_count'    => $t['wrong_count'] !== null ? (int) $t['wrong_count'] : null,
            'blank_count'    => $t['blank_count'] !== null ? (int) $t['blank_count'] : null,
            'score'          => $t['score'] !== null ? round((float) $t['score'], 2) : null,
            'penalty'        => (float) $t['penalty'],
            'completed_at'   => $t['completed_at'],
        ];
    }

    private function topicLabel(array $t): string
    {
        $title = (string) ($t['title'] ?? 'Tema');

        return $t['topic_number'] !== null ? "el T{$t['topic_number']} · {$title}" : "«{$title}»";
    }

    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
