<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\StudyPlan\DailyReview;
use App\Models\UserPreferenceModel;
use App\Models\UserTopicModel;

// Sesión de estudio de hoy: une el repaso espaciado (SM-2), las preguntas falladas y el calendario en un solo plan.
//   1. Repaso mixto: un test con los temas que tocan, los más atrasados primero.
//   2. Lo del día: el tema nuevo (o el test que toque en el calendario).
//   3. Cierre: test del tema nuevo y revisión de los fallos.
// La usan la pantalla Hoy, el email diario y el servidor MCP.
class DailySessionService
{
    private const DEFAULT_TOPICS_GOAL = 3;

    // Días del calendario cuyo test ya repasa los temas del propio día
    private const TOPIC_TEST_TYPES = ['repaso', 'simulacro_bloque', 'repaso_bloque'];

    public function today(): string
    {
        return service('studyPlan')->today();
    }

    public function state(int $userId): array
    {
        $ctx    = $this->context($userId);
        $today  = $ctx['today'];
        $review = $this->composeReview($userId, $ctx);
        $daily  = $this->attemptsToday($userId, $today, ['daily']);
        $open   = array_values(array_filter($daily, static fn ($a) => $a['status'] !== 'completed'))[0] ?? null;
        $done   = array_values(array_filter($daily, static fn ($a) => $a['status'] === 'completed'));

        $newTopics = $this->newTopics($userId, $ctx);
        $closing   = $this->closing($userId, $ctx, $newTopics);
        $questions = $review['question_count'];
        $status    = match (true) {
            $open !== null   => 'in_progress',
            $done !== []     => 'done',
            $questions === 0 => 'none',
            default          => 'pending',
        };
        $manual    = $this->manualReviews($ctx);
        $dayStatus = $ctx['day']['status'] ?? null;

        $reviewMinutes  = $status === 'none' ? 0 : DailyReview::minutes($open !== null ? (int) $open['question_count'] : $questions);
        $closingMinutes = $closing === null ? 0 : DailyReview::minutes($closing['question_count']);

        return [
            'date'          => $today,
            'rest'          => $ctx['rest'],
            'calendar'      => $ctx['day'],
            'minutes'       => [
                'available'  => $ctx['minutes'],
                'source'     => $ctx['minutes_source'],
                'review'     => $reviewMinutes,
                'closing'    => $closingMinutes,
                'new_topics' => $ctx['minutes'] !== null && ($newTopics !== [] || ($ctx['day']['type'] ?? null) === 'caso_practico')
                    ? max(0, $ctx['minutes'] - $reviewMinutes - $closingMinutes)
                    : null,
            ],
            'review'        => [
                'status'           => $status,
                'question_count'   => $open !== null ? (int) $open['question_count'] : $questions,
                'failed_questions' => $review['failed'],
                'topics'           => $review['topics'],
                // Temas que tocan pero no caben hoy: se reparten entre los próximos días
                'deferred'         => $review['deferred'],
                'open_test_id'     => $open !== null ? (int) $open['id'] : null,
                'completed'        => array_map(static fn ($a) => [
                    'test_id'        => (int) $a['id'],
                    'score'          => (float) $a['score'],
                    'question_count' => (int) $a['question_count'],
                    'correct'        => (int) $a['correct_count'],
                ], $done),
            ],
            'manual_reviews' => $manual,
            'new_topics'     => $newTopics,
            'extra_topics'   => $this->extraTopics($userId, $ctx, $newTopics),
            'closing'        => $closing,
            'mistakes'       => $this->mistakes($userId, $today),
            'done'           => ! $ctx['rest']
                && in_array($status, ['done', 'none'], true)
                && array_filter($manual, static fn ($t) => ! $t['studied']) === []
                && array_filter($newTopics, static fn ($t) => ! $t['studied']) === []
                && ($closing === null || $closing['status'] === 'done')
                && ($dayStatus === null || in_array($dayStatus, ['done', 'skipped'], true)),
        ];
    }

    // Crea el repaso mixto de hoy, o devuelve el que está sin terminar
    public function createReviewTest(int $userId): array|string
    {
        $today = $this->today();
        foreach ($this->attemptsToday($userId, $today, ['daily']) as $a) {
            if ($a['status'] !== 'completed') {
                return ['test_id' => (int) $a['id'], 'question_count' => (int) $a['question_count'], 'reused' => true];
            }
        }

        $ctx    = $this->context($userId);
        $groups = $this->composeReview($userId, $ctx)['questions'];
        $ids    = $groups === [] ? [] : array_merge(...array_values($groups));
        if ($ids === []) {
            return 'No tienes nada que repasar hoy';
        }
        // Intercalar temas ayuda a recordar; en modo bloques las preguntas van agrupadas por tema
        if (! $ctx['by_blocks']) {
            shuffle($ids);
        }
        $test = service('tests')->createFromQuestions($userId, 'daily', $ids)['test'];

        return ['test_id' => (int) $test['id'], 'question_count' => (int) $test['question_count'], 'reused' => false];
    }

    // Test de los temas nuevos de hoy: el del calendario o, sin calendario, uno equivalente
    public function createClosingTest(int $userId): array|string
    {
        $ctx     = $this->context($userId);
        $topics  = $this->newTopics($userId, $ctx);
        $closing = $this->closing($userId, $ctx, $topics);
        if ($closing === null) {
            return 'Los temas de hoy no tienen preguntas en tu banco';
        }
        if ($closing['open_test_id'] !== null) {
            return ['test_id' => $closing['open_test_id'], 'question_count' => $closing['question_count'], 'reused' => true];
        }
        if (($ctx['day']['type'] ?? null) === 'nuevo') {
            return service('studyPlan')->createDayTest($userId, $ctx['today']);
        }

        return service('tests')->createPractice($userId, [
            'mode' => 'topics', 'topic_ids' => array_column($topics, 'topic_id'), 'question_count' => $closing['question_count'], 'balanced' => true,
        ]);
    }

    // Resumen de lo que toca hoy, en frases cortas (email diario)
    public function summary(int $userId): array
    {
        $state = $this->state($userId);
        $label = static fn (array $t): string => 'T' . $t['number'] . '. ' . $t['title'];
        $items = [];
        if ($state['review']['status'] === 'pending') {
            $topics  = count($state['review']['topics']);
            $items[] = 'Repaso mixto: ' . $state['review']['question_count'] . ' preguntas'
                . ($topics > 0 ? ' de ' . $topics . ($topics === 1 ? ' tema' : ' temas') : ' que fallaste');
        }
        foreach ($state['manual_reviews'] as $t) {
            if (! $t['studied']) {
                $items[] = 'Repasar ' . $label($t);
            }
        }
        foreach ($state['new_topics'] as $t) {
            if (! $t['studied']) {
                $items[] = 'Tema nuevo: ' . $label($t);
            }
        }
        $day = $state['calendar'];
        if ($day !== null && ! $state['rest'] && $day['type'] !== 'nuevo' && $day['status'] !== 'done') {
            $items[] = $day['label'] . ($day['question_count'] ? ' (' . $day['question_count'] . ' preguntas)' : '');
        }

        return $items;
    }

    // ── Contexto ──────────────────────────────────────────────────────────────

    private function context(int $userId): array
    {
        $prefs    = (new UserPreferenceModel())->getForUser($userId);
        $today    = $this->today();
        $day      = service('studyPlan')->day($userId, $today);
        $day      = is_array($day) ? $day : null;
        $topics   = $this->scope($userId);
        $byBlocks = ($prefs['study_by_blocks'] ?? '0') === '1';
        $due      = $this->due($topics, $today);
        if ($byBlocks && $due !== []) {
            // Modo bloques: primero el bloque del tema más atrasado, después el resto (el orden de PHP es estable)
            $first = reset($due)['category_id'];
            uasort($due, static fn ($a, $b) => ($b['category_id'] === $first) <=> ($a['category_id'] === $first));
        }
        [$minutes, $source] = $this->minutesFor($prefs, $today);

        return [
            'today'          => $today,
            'day'            => $day,
            'rest'           => $day !== null && in_array($day['type'], StudyPlanService::REST_TYPES, true),
            'topics'         => $topics,
            'due'            => $due,
            'by_blocks'      => $byBlocks,
            'goal'           => max(1, (int) ($prefs['daily_topics_goal'] ?? self::DEFAULT_TOPICS_GOAL)),
            'extra'          => $this->extraIds($prefs, $today),
            'minutes'        => $minutes,
            'minutes_source' => $source,
            'question_counts' => $this->questionCounts($userId),
            'reviewed_today' => $this->reviewedToday($userId, $today),
        ];
    }

    // Temario activo: sin los temas de pruebas ya hechas
    private function scope(int $userId): array
    {
        $retired = array_flip(service('process')->retiredTopicIds($userId));
        $topics  = [];
        foreach ((new UserTopicModel())->findForUser($userId) as $t) {
            if (! isset($retired[(int) $t['topic_id']])) {
                $topics[(int) $t['topic_id']] = $t;
            }
        }

        return $topics;
    }

    // Temas ya estudiados cuyo repaso toca hoy o está atrasado: [topic_id => fila], por orden de prioridad
    // (días de retraso, importancia y nº de tema)
    private function due(array $topics, string $today): array
    {
        $due = array_filter($topics, static fn ($t) => ! empty($t['last_studied_at']) && ! empty($t['next_review_at'])
            && substr((string) $t['next_review_at'], 0, 10) <= $today);
        $key = static fn ($t) => [substr((string) $t['next_review_at'], 0, 10), -(int) ($t['importance'] ?? 2), (int) $t['topic_number']];
        uasort($due, static fn ($a, $b) => $key($a) <=> $key($b));

        return $due;
    }

    // Tiempo disponible: el indicado para hoy o el habitual de este día de la semana
    private function minutesFor(array $prefs, string $today): array
    {
        $override = json_decode((string) ($prefs['study_minutes_today'] ?? ''), true);
        if (is_array($override) && ($override['date'] ?? null) === $today && (int) ($override['minutes'] ?? 0) > 0) {
            return [min(960, (int) $override['minutes']), 'today'];
        }
        $weekly  = json_decode((string) ($prefs['study_minutes'] ?? ''), true);
        $weekday = (new \DateTimeImmutable($today))->format('N');
        $minutes = is_array($weekly) ? (int) ($weekly[$weekday] ?? 0) : 0;

        return $minutes > 0 ? [min(960, $minutes), 'weekday'] : [null, null];
    }

    private function extraIds(array $prefs, string $today): array
    {
        $extra = json_decode((string) ($prefs['daily_extra_topics'] ?? ''), true);

        return is_array($extra) && ($extra['date'] ?? null) === $today ? array_map('intval', (array) ($extra['ids'] ?? [])) : [];
    }

    private function questionCounts(int $userId): array
    {
        $rows = db_connect()->table('questions')->select('topic_id, COUNT(*) AS n')
            ->where('user_id', $userId)->where('topic_id IS NOT NULL', null, false)
            ->groupBy('topic_id')->get()->getResultArray();

        return array_map('intval', array_column($rows, 'n', 'topic_id'));
    }

    // Temas repasados hoy: [topic_id => ['sources' => [...], 'first' => bool (hoy se ha visto por primera vez)]]
    private function reviewedToday(int $userId, string $today): array
    {
        $rows = db_connect()->query(
            'SELECT topic_id, MIN(DATE(reviewed_at)) AS first_date,
                    GROUP_CONCAT(DISTINCT CASE WHEN DATE(reviewed_at) = ? THEN source END) AS sources
             FROM topic_reviews WHERE user_id = ? GROUP BY topic_id HAVING MAX(DATE(reviewed_at)) = ?',
            [$today, $userId, $today],
        )->getResultArray();

        $reviewed = [];
        foreach ($rows as $r) {
            $reviewed[(int) $r['topic_id']] = ['sources' => explode(',', (string) $r['sources']), 'first' => $r['first_date'] === $today];
        }

        return $reviewed;
    }

    // ── Pasos ─────────────────────────────────────────────────────────────────

    // Reparto del repaso mixto. Fuera los temas que ya se trabajan hoy en el calendario.
    private function composeReview(int $userId, array $ctx): array
    {
        $day      = $ctx['day'];
        $type     = $day['type'] ?? null;
        $excluded = $day !== null && ($type === 'nuevo' || in_array($type, self::TOPIC_TEST_TYPES, true))
            ? array_column($day['topics'], 'topic_id')
            : [];

        $topics = [];
        foreach ($ctx['due'] as $id => $t) {
            if (! in_array($id, $excluded, true) && $this->hasEnoughQuestions($ctx, $id)) {
                $topics[$id] = $t;
            }
        }
        $failed = array_filter(
            service('questionSchedule')->due($userId, $ctx['today']),
            static fn ($topic) => ! in_array($topic, $excluded, true) && ($topic === null || isset($ctx['topics'][$topic])),
        );

        $dayTest = $ctx['rest'] || $type === null || $type === 'nuevo' ? null : (int) ($day['question_count'] ?? 0);
        $budget  = $type === 'examen' ? 0 : DailyReview::budget($ctx['minutes'], $dayTest, count($topics));
        $result  = DailyReview::compose(array_keys($topics), $this->questionPool($userId, array_keys($topics)), $failed, $budget);

        $summary = [];
        foreach ($result['questions'] as $id => $questions) {
            if ($id !== 0) {
                $summary[] = $this->topicInfo($topics[$id], $ctx) + ['questions' => count($questions)];
            }
        }

        return [
            'questions'      => $result['questions'],
            'question_count' => array_sum(array_map('count', $result['questions'])),
            'failed'         => $result['failed'],
            'topics'         => $summary,
            'deferred'       => count($result['deferred']),
        ];
    }

    // Preguntas de esos temas con la última vez que salieron en un test corregido
    private function questionPool(int $userId, array $topicIds): array
    {
        if ($topicIds === []) {
            return [];
        }
        $rows = db_connect()->table('questions q')
            ->select("q.id, q.topic_id, (SELECT MAX(ta.completed_at) FROM test_attempt_answers taa
                JOIN test_attempts ta ON ta.id = taa.test_attempt_id
                WHERE taa.question_id = q.id AND ta.status = 'completed') AS last_seen", false)
            ->where('q.user_id', $userId)->whereIn('q.topic_id', $topicIds)
            ->get()->getResultArray();

        $pool = [];
        foreach ($rows as $r) {
            $pool[(int) $r['topic_id']][] = ['id' => (int) $r['id'], 'last_seen' => $r['last_seen']];
        }

        return $pool;
    }

    // Temas que tocan y no tienen preguntas para un test: se repasan leyendo y se puntúan a mano
    private function manualReviews(array $ctx): array
    {
        $excluded = ($ctx['day']['type'] ?? null) === 'nuevo' ? array_column($ctx['day']['topics'], 'topic_id') : [];
        $done     = [];
        foreach ($ctx['reviewed_today'] as $id => $r) {
            if (! $r['first'] && in_array('self', $r['sources'], true) && isset($ctx['topics'][$id])
                && ! in_array($id, $excluded, true) && ! in_array($id, $ctx['extra'], true) && ! $this->hasEnoughQuestions($ctx, $id)) {
                $done[] = $this->topicInfo($ctx['topics'][$id], $ctx) + ['studied' => true];
            }
        }
        $pending = [];
        foreach ($ctx['due'] as $id => $t) {
            if (! in_array($id, $excluded, true) && ! $this->hasEnoughQuestions($ctx, $id)) {
                $pending[] = $this->topicInfo($t, $ctx) + ['studied' => false];
            }
        }

        return [...$done, ...array_slice($pending, 0, max(0, $ctx['goal'] - count($done)))];
    }

    // Temas nuevos de hoy: los del calendario o, si no hay calendario, los siguientes del temario
    private function newTopics(int $userId, array $ctx): array
    {
        $day = $ctx['day'];
        if ($day !== null) {
            $chosen = [];
            foreach ($day['topics'] as $t) {
                if ($t['role'] === 'nuevo' && isset($ctx['topics'][$t['topic_id']])) {
                    $chosen[$t['topic_id']] = $t['studied'];
                }
            }
        } else {
            // Los vistos hoy por primera vez siguen en la lista; los repasos descuentan del objetivo diario
            $first   = array_filter($ctx['reviewed_today'], static fn ($r, $id) => $r['first'] && isset($ctx['topics'][$id]) && ! in_array($id, $ctx['extra'], true), ARRAY_FILTER_USE_BOTH);
            $reviews = count(array_filter($ctx['reviewed_today'], static fn ($r) => ! $r['first'])) + count($ctx['due']);
            $chosen  = array_map(static fn () => true, $first);
            foreach ($this->unseen($userId, $ctx) as $id) {
                if (count($chosen) >= max(1, $ctx['goal'] - $reviews)) {
                    break;
                }
                $chosen[$id] = false;
            }
        }

        $notes  = $this->withNotes($userId, array_keys($chosen));
        $result = [];
        foreach ($chosen as $id => $studied) {
            $result[] = $this->topicInfo($ctx['topics'][$id], $ctx) + ['studied' => $studied, 'has_notes' => isset($notes[$id])];
        }

        return $result;
    }

    // Temas sin estudiar: primero los de la prueba más cercana, después los más importantes y por nº
    private function unseen(int $userId, array $ctx): array
    {
        $deadlines = service('process')->topicDeadlines($userId);
        $unseen    = array_filter($ctx['topics'], static fn ($t) => $t['status'] === 'not_started' && empty($t['last_studied_at']));
        $key       = static fn ($t) => [$deadlines[(int) $t['topic_id']]['date'] ?? '9999-12-31', -(int) ($t['importance'] ?? 2), (int) $t['topic_number']];
        uasort($unseen, static fn ($a, $b) => $key($a) <=> $key($b));

        return array_values(array_diff(array_keys($unseen), $ctx['extra']));
    }

    // Temas que el usuario ha añadido a mano a su sesión de hoy
    private function extraTopics(int $userId, array $ctx, array $newTopics): array
    {
        $ids    = array_values(array_filter(array_diff($ctx['extra'], array_column($newTopics, 'topic_id')), static fn ($id) => isset($ctx['topics'][$id])));
        $notes  = $this->withNotes($userId, $ids);
        $result = [];
        foreach ($ids as $id) {
            $result[] = $this->topicInfo($ctx['topics'][$id], $ctx) + ['studied' => isset($ctx['reviewed_today'][$id]), 'has_notes' => isset($notes[$id])];
        }

        return $result;
    }

    // Test de los temas nuevos, o null si no tienen preguntas
    private function closing(int $userId, array $ctx, array $newTopics): ?array
    {
        $ids = array_column(array_filter($newTopics, static fn ($t) => $t['available_questions'] > 0), 'topic_id');
        if ($ids === []) {
            return null;
        }
        $open   = null;
        $tested = [];
        foreach ($this->attemptsToday($userId, $ctx['today'], ['topics']) as $a) {
            $topics = array_map('intval', array_filter(explode(',', (string) $a['topic_ids'])));
            if ($a['status'] === 'completed') {
                array_push($tested, ...$topics);
            } elseif ($open === null && $topics !== [] && array_diff($topics, $ids) === []) {
                $open = $a;
            }
        }
        $done      = array_diff($ids, $tested) === [];
        $available = array_sum(array_column($newTopics, 'available_questions'));

        return [
            'status'         => $done ? 'done' : ($open !== null ? 'in_progress' : 'pending'),
            'question_count' => $open !== null && ! $done
                ? (int) $open['question_count']
                : min($available, $ctx['day']['question_count'] ?? StudyPlanService::newTopicQuestions(count($newTopics))),
            'open_test_id'   => $open !== null && ! $done ? (int) $open['id'] : null,
        ];
    }

    // Fallos y blancos de los tests de hoy
    private function mistakes(int $userId, string $today): array
    {
        $tests = [];
        foreach ($this->attemptsToday($userId, $today, null) as $a) {
            $count = (int) $a['wrong_count'] + (int) $a['blank_count'];
            if ($a['status'] === 'completed' && $count > 0) {
                $tests[] = ['test_id' => (int) $a['id'], 'mode' => $a['mode'], 'count' => $count];
            }
        }

        return ['count' => array_sum(array_column($tests, 'count')), 'tests' => $tests];
    }

    // Tests empezados hoy (de unos modos), los más recientes primero, con los temas de sus preguntas
    private function attemptsToday(int $userId, string $today, ?array $modes): array
    {
        $query = db_connect()->table('test_attempts ta')
            ->select('ta.*, (SELECT GROUP_CONCAT(DISTINCT q.topic_id) FROM test_attempt_answers taa
                JOIN questions q ON q.id = taa.question_id WHERE taa.test_attempt_id = ta.id) AS topic_ids', false)
            ->where('ta.user_id', $userId)
            ->where('ta.created_at >=', $today . ' 00:00:00')->where('ta.created_at <=', $today . ' 23:59:59')
            ->orderBy('ta.id', 'DESC');
        if ($modes !== null) {
            $query->whereIn('ta.mode', $modes);
        }

        return $query->get()->getResultArray();
    }

    private function hasEnoughQuestions(array $ctx, int $topicId): bool
    {
        return ($ctx['question_counts'][$topicId] ?? 0) >= TestScoringService::MIN_QUESTIONS_PER_TOPIC;
    }

    private function withNotes(int $userId, array $topicIds): array
    {
        return $topicIds === [] ? [] : array_flip(array_map('intval', array_column(
            db_connect()->table('topic_notes')->select('topic_id')->where('user_id', $userId)->whereIn('topic_id', $topicIds)->get()->getResultArray(),
            'topic_id',
        )));
    }

    private function topicInfo(array $topic, array $ctx): array
    {
        $id  = (int) $topic['topic_id'];
        $due = isset($ctx['due'][$id]) ? substr((string) $topic['next_review_at'], 0, 10) : null;

        return [
            'topic_id'            => $id,
            'number'              => (int) $topic['topic_number'],
            'title'               => (string) $topic['title'],
            'block'               => $topic['category'],
            'days_overdue'        => $due === null ? 0 : (int) (new \DateTimeImmutable($due))->diff(new \DateTimeImmutable($ctx['today']))->days,
            'available_questions' => $ctx['question_counts'][$id] ?? 0,
        ];
    }
}
