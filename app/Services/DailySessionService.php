<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\StudyPlan\DailyReview;
use App\Models\UserPreferenceModel;
use App\Models\UserTopicModel;

// Sesión de estudio de hoy: une el repaso espaciado (SM-2), las preguntas falladas y el calendario en un solo plan.
//   1. Repaso mixto: un test con los temas que tocan, los más atrasados primero.
//   2. Lo del día: los temas (o el test que toque en el calendario). Si hay varios, cada uno acaba con su test.
//      En los repasos (semanal y de bloque), cada tema se relee y tiene su test, y al final va el del día, que los mezcla.
//      Un día puede tener temas nuevos y de repaso: entonces los mezcla todos el test de cierre.
//      Y puede juntar más cosas (simulacro o repaso de bloque, caso práctico…), cada una con su test (calendar.activities).
//   3. Cierre: test de todos los temas de hoy y revisión de los fallos.
// La nota de cada tema sale de sus tests; solo se la pone el opositor si no hay preguntas suficientes.
// La usan la pantalla Hoy, el email diario y el servidor MCP.
class DailySessionService
{
    private const DEFAULT_TOPICS_GOAL = 3;

    private const MAX_TOPICS = 15;

    // Preguntas del test de cada tema cuando hoy hay varios
    private const TOPIC_TEST_QUESTIONS = 10;

    // En un día de repaso con más temas que estos, el test de cada uno es más corto para dejar tiempo a los apuntes
    private const REVIEW_LONG_TESTS_MAX_TOPICS = 5;

    private const REVIEW_SHORT_TEST_QUESTIONS = 5;

    // Sesión libre: preguntas del test de cada tema y del final, que mezcla los estudiados a partes iguales
    private const FREE_TOPIC_QUESTIONS = 20;

    private const FREE_FINAL_PER_TOPIC = 10;

    private const FREE_FINAL_MAX = 30;

    // Nota de un tema marcado como estudiado sin test que lo mida: la de un repaso normal, ni flojo ni perfecto
    private const MARKED_SCORE = 8.0;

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

        ['new' => $newTopics, 'extra' => $extraTopics, 'review' => $reviewTopics, 'closing' => $closing] = $this->topicsOfToday($userId, $ctx);

        // Los hechos también cuentan: el tiempo de estudio no debe crecer al hacerlos
        $topicTests = array_filter(array_column([...$newTopics, ...$reviewTopics, ...$extraTopics], 'test'));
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
        $dayTestMinutes = $reviewTopics === [] || $ctx['day']['type'] === 'nuevo' ? 0 : DailyReview::minutes((int) ($ctx['day']['question_count'] ?? 0));
        $dayTestMinutes += DailyReview::minutes($this->extraQuestions($ctx));

        return [
            'date'          => $today,
            'rest'          => $ctx['rest'],
            'calendar'      => $ctx['day'],
            'minutes'       => [
                'available'  => $ctx['minutes'],
                'source'     => $ctx['minutes_source'],
                'review'     => $reviewMinutes,
                'closing'    => $closingMinutes,
                // Para leer: los temas nuevos o, en un día de repaso, los apuntes de los que se repasan
                'new_topics' => $ctx['minutes'] !== null && ($newTopics !== [] || $reviewTopics !== [] || in_array('caso_practico', $ctx['day']['types'] ?? [], true))
                    ? max(0, $ctx['minutes'] - $reviewMinutes - $closingMinutes - $dayTestMinutes - array_sum(array_column($topicTests, 'minutes')))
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
            // Temas del repaso semanal o de bloque: apuntes y test de cada uno, antes del test del día
            'review_topics'  => $reviewTopics,
            'extra_topics'   => $extraTopics,
            'closing'        => $closing,
            'mistakes'       => $this->mistakes($userId, $ctx),
            'done'           => ! $ctx['rest']
                && in_array($status, ['done', 'none'], true)
                && array_filter($manual, static fn ($t) => ! $t['studied']) === []
                && array_filter([...$newTopics, ...$reviewTopics], static fn ($t) => ! $t['studied']) === []
                && array_filter($topicTests, static fn ($t) => $t['status'] !== 'done') === []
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

    // Test de cierre de los temas de hoy, o el que está sin terminar
    public function createClosingTest(int $userId): array|string
    {
        return $this->closingTest($userId, $this->context($userId));
    }

    // Test de un tema de hoy, para hacerlo al terminar de estudiarlo. Si es el único, es el de cierre.
    public function createTopicTest(int $userId, int $topicId): array|string
    {
        $ctx    = $this->context($userId);
        $today  = $this->topicsOfToday($userId, $ctx);
        $topics = array_column([...$today['new'], ...$today['review'], ...$today['extra']], null, 'topic_id');
        $topic  = $topics[$topicId] ?? null;
        if ($topic === null) {
            return 'Ese tema no está en la sesión de hoy';
        }
        if ($topic['self_rated']) {
            return 'Ese tema no tiene preguntas suficientes para un test';
        }
        if ($topic['test'] === null) {
            // En un día de repaso, el único tema con preguntas tiene ya el test del día
            return $ctx['day'] !== null && $ctx['day']['type'] !== 'nuevo' && in_array($topicId, array_column($today['review'], 'topic_id'), true)
                ? service('studyPlan')->createDayTest($userId, $ctx['today'])
                : $this->closingTest($userId, $ctx);
        }
        if ($topic['test']['open_test_id'] !== null) {
            return ['test_id' => $topic['test']['open_test_id'], 'question_count' => $topic['test']['question_count'], 'reused' => true];
        }

        return $this->createTopicsTest($userId, $ctx['today'], [$topicId], $topic['test']['question_count']);
    }

    /**
     * Test de la sesión libre: con un tema, el que se hace al terminar de estudiarlo; con varios, el final.
     *
     * @param list<int> $topicIds
     */
    public function createFreeTest(int $userId, array $topicIds): array|string
    {
        $pool = $this->questionPool($userId, array_values(array_unique(array_map('intval', $topicIds))));
        if ($pool === []) {
            return 'Esos temas no tienen preguntas en tu banco';
        }
        $perTopic = count($pool) === 1 ? self::FREE_TOPIC_QUESTIONS : self::FREE_FINAL_PER_TOPIC;
        // Contando solo las que tiene cada tema, ninguno pasa de su tope para suplir a otro
        $count = array_sum(array_map(static fn ($questions) => min($perTopic, count($questions)), $pool));

        return $this->createTopicsTest($userId, $this->today(), array_keys($pool), min(self::FREE_FINAL_MAX, $count));
    }

    private function closingTest(int $userId, array $ctx): array|string
    {
        $closing = $this->topicsOfToday($userId, $ctx)['closing'];
        if ($closing === null) {
            return 'Los temas de hoy no tienen preguntas en tu banco';
        }
        if ($closing['open_test_id'] !== null) {
            return ['test_id' => $closing['open_test_id'], 'question_count' => $closing['question_count'], 'reused' => true];
        }
        $test = $this->createTopicsTest($userId, $ctx['today'], $closing['topic_ids'], $closing['question_count']);
        if (($ctx['day']['type'] ?? null) === 'nuevo') {
            service('studyPlan')->linkTest($userId, $ctx['today'], $test['test_id']);
        }

        return $test;
    }

    // Temas del paso 2, cada uno con su test, y el test de cierre
    private function topicsOfToday(int $userId, array $ctx): array
    {
        $new     = $this->newTopics($userId, $ctx);
        $review  = $this->reviewTopics($userId, $ctx);
        $extra   = $this->extraTopics($userId, $ctx, [...$new, ...$review]);
        // En un día con temas nuevos y de repaso, el cierre los mezcla todos; en uno solo de repaso, eso lo hace el test del día
        $closing = $this->closing($ctx, [...$new, ...(($ctx['day']['type'] ?? null) === 'nuevo' ? $review : [])], $extra);
        $several = count($closing['topic_ids'] ?? []) > 1;

        return ['new' => $this->withTests($ctx, $new, $several), 'review' => $review, 'extra' => $this->withTests($ctx, $extra, $several), 'closing' => $closing];
    }

    /**
     * Cambia los temas de la sesión de hoy (los del paso 2) por estos, en este orden. Los que nunca se han estudiado
     * son temas nuevos: con calendario se cambian en él, que pasa a otro día los que se quiten. El resto se añaden
     * a mano. Los ya estudiados hoy no se pueden quitar.
     *
     * @param list<int> $topicIds
     */
    public function setTopics(int $userId, array $topicIds): array|string
    {
        $ids = array_values(array_unique(array_map('intval', $topicIds)));
        if (count($ids) > self::MAX_TOPICS) {
            return 'Como mucho ' . self::MAX_TOPICS . ' temas al día';
        }
        $ctx     = $this->context($userId);
        $unknown = array_diff($ids, array_keys($ctx['topics']));
        if ($unknown !== []) {
            return 'Hay temas que no están en tu temario';
        }
        $current = $this->newTopics($userId, $ctx);
        $studied = array_filter([...$current, ...$this->extraTopics($userId, $ctx, [...$current, ...$this->reviewTopics($userId, $ctx)])], static fn ($t) => $t['studied']);
        $ids     = array_values(array_unique([...array_column($studied, 'topic_id'), ...$ids]));

        $currentIds = array_column($current, 'topic_id');
        $day        = $ctx['day'];
        $reviews    = $day === null ? [] : array_filter($day['topics'], static fn ($t) => $t['role'] === 'repaso');
        // A un día de repaso de unos temas también se le pueden sumar temas nuevos
        $takesNew   = $day === null || $day['type'] === 'nuevo' || (in_array($day['type'], StudyPlanService::TOPIC_REVIEW_TYPES, true) && $reviews !== []);
        $new        = ! $takesNew ? [] : array_values(array_filter(
            $ids,
            static fn ($id) => in_array($id, $currentIds, true)
                || ($ctx['topics'][$id]['status'] === 'not_started' && empty($ctx['topics'][$id]['last_studied_at'])),
        ));

        if ($new !== $currentIds) {
            if ($day !== null) {
                // Sin temas, el día queda saltado: si no, el calendario lo volvería a llenar
                $result = service('studyPlan')->updateDay($userId, $ctx['today'], ['new_topic_ids' => $new, 'status' => $new === [] && $reviews === [] && StudyPlanService::extraActivities($day) === [] ? 'skipped' : 'auto']);
                if (is_string($result)) {
                    return $result;
                }
            } else {
                $this->savePreference($userId, 'daily_new_topics', $ctx['today'], $new, $ctx['fixed']);
            }
        }
        $this->savePreference($userId, 'daily_extra_topics', $ctx['today'], array_values(array_diff($ids, $new)));

        return $this->state($userId);
    }

    /**
     * Da unos temas por estudiados o repasados en la sesión de un día (hoy o anterior), como si se hubiera hecho el test
     * suelto de cada uno. No da por hecho el test de cierre cuando el día tiene varios temas.
     * Si ese día el tema no tiene ya nota (de test o puesta a mano), se registra un repaso: con los aciertos que tuvo en
     * $testId o, sin test, con MARKED_SCORE. Se guarda como autoevaluación para que mande la nota de un test posterior.
     *
     * @param list<int> $topicIds
     */
    public function markStudied(int $userId, string $date, array $topicIds, ?int $testId = null): array|string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return 'Fecha no válida (usa YYYY-MM-DD)';
        }
        if ($date > $this->today()) {
            return 'No se pueden marcar temas de un día que aún no ha llegado';
        }
        $ids = array_values(array_unique(array_map('intval', $topicIds)));
        if ($ids === []) {
            return 'Indica al menos un tema (topic_ids)';
        }
        $scope   = $this->scope($userId);
        $unknown = array_diff($ids, array_keys($scope));
        if ($unknown !== []) {
            return 'Estos temas no están en su temario: ' . implode(', ', $unknown) . '. Consulta list_topics.';
        }

        $db      = db_connect();
        $results = [];
        if ($testId !== null) {
            $test = $db->table('test_attempts')->where(['id' => $testId, 'user_id' => $userId])->get()->getRowArray();
            if ($test === null) {
                return 'Ese test no existe. Consulta list_tests.';
            }
            if ($test['status'] !== 'completed') {
                return 'Ese test aún no está corregido';
            }
            $testDate = substr((string) $test['completed_at'], 0, 10);
            if ($testDate !== $date) {
                return "Ese test se hizo el {$testDate}, no el {$date}";
            }
            $rows = $db->table('test_attempt_answers taa')
                ->select("COALESCE(taa.past_topic_id, q.topic_id) AS topic_id, COUNT(*) AS total, SUM(taa.result = 'correct') AS correct", false)
                ->join('questions q', 'q.id = taa.question_id')
                ->where('taa.test_attempt_id', $testId)
                ->groupBy('COALESCE(taa.past_topic_id, q.topic_id)', false)
                ->get()->getResultArray();
            $results = array_column($rows, null, 'topic_id');
            $missing = array_filter($ids, static fn ($id) => ! isset($results[$id]));
            if ($missing !== []) {
                return 'Ese test no tiene preguntas de estos temas: ' . implode(', ', $missing);
            }
        }

        $graded = array_flip(array_map('intval', array_column(
            $db->table('topic_reviews')->select('topic_id')->where('user_id', $userId)->whereIn('topic_id', $ids)
                ->whereIn('source', ['test', 'self'])
                ->where('reviewed_at >=', $date . ' 00:00:00')->where('reviewed_at <=', $date . ' 23:59:59')
                ->get()->getResultArray(),
            'topic_id',
        )));
        $now    = date('Y-m-d H:i:s');
        $marked = [];
        $db->transStart();
        foreach ($ids as $id) {
            $db->query(
                'INSERT INTO topic_study_marks (user_id, topic_id, date, test_attempt_id, created_at) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE test_attempt_id = COALESCE(VALUES(test_attempt_id), test_attempt_id)',
                [$userId, $id, $date, $testId, $now],
            );
            $score = null;
            if (! isset($graded[$id])) {
                $score = isset($results[$id])
                    ? (float) service('testScoring')->reviewScoreFromAccuracy((int) $results[$id]['correct'] / (int) $results[$id]['total'])
                    : self::MARKED_SCORE;
                $db->table('topic_reviews')->insert([
                    'user_id' => $userId, 'topic_id' => $id, 'reviewed_at' => $date . substr($now, 10), 'performance_score' => $score,
                    // El intervalo y la facilidad los pone el recálculo, que respeta los repasos posteriores a esa fecha
                    'source' => 'self', 'new_interval_days' => 1, 'new_ease_factor' => 2.5, 'created_at' => $now,
                ]);
                (new SM2HistoryService())->recalculateTopic($userId, $id);
            }
            $marked[] = [
                'topic_id' => $id, 'number' => (int) $scope[$id]['topic_number'], 'title' => (string) $scope[$id]['title'],
                // null: ese día ya tenía nota y se conserva
                'review_score' => $score,
            ];
        }
        $db->transComplete();
        if ($db->transStatus() === false) {
            return 'No se pudieron marcar los temas. Inténtalo de nuevo.';
        }

        $day    = service('studyPlan')->day($userId, $date);
        $day    = is_array($day) ? $day : null;
        $result = ['date' => $date, 'test_id' => $testId, 'marked' => $marked, 'calendar_status' => $day['status'] ?? null];
        if ($date === $this->today()) {
            $state     = $this->state($userId);
            $inSession = array_column([...$state['new_topics'], ...$state['review_topics'], ...$state['extra_topics']], 'topic_id');
            $result   += ['session_done' => $state['done'], 'closing_status' => $state['closing']['status'] ?? null];
        } else {
            $inSession = array_column($day['topics'] ?? [], 'topic_id');
        }

        // Cuentan para su progreso, pero no eran de la sesión de ese día
        return $result + ['not_in_session' => array_values(array_diff($ids, $inSession))];
    }

    // Al empezar una sesión libre, los temas de hoy quedan fijados: lo que se estudie en ella cuenta para el progreso,
    // pero no se suma a la sesión de hoy ni la vuelve a dejar pendiente. Con calendario ya los fija el propio día.
    public function fixTopics(int $userId): void
    {
        $ctx = $this->context($userId);
        if ($ctx['day'] === null && ! $ctx['fixed']) {
            $this->savePreference($userId, 'daily_new_topics', $ctx['today'], array_column($this->newTopics($userId, $ctx), 'topic_id'), true);
        }
    }

    // $fixed: la lista está cerrada, sin sumarle los temas que se vean hoy por primera vez
    private function savePreference(int $userId, string $key, string $today, array $ids, bool $fixed = false): void
    {
        (new UserPreferenceModel())->upsert($userId, $key, (string) json_encode(['date' => $today, 'ids' => $ids] + ($fixed ? ['fixed' => true] : [])));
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
        // En los días solo de repaso ya sale el propio día
        foreach ($day !== null && $day['type'] === 'nuevo' ? $state['review_topics'] : [] as $t) {
            if (! $t['studied']) {
                $items[] = 'Repasar ' . $label($t);
            }
        }
        foreach ($day['activities'] ?? [] as $a) {
            // Un repaso sin test propio ya sale con sus temas
            if ($a['type'] !== 'nuevo' && ! $a['done'] && ($a['type'] === $day['type'] || $a['test'] !== null || $a['type'] === 'caso_practico')) {
                $items[] = $a['label'] . ($a['question_count'] ? ' (' . $a['question_count'] . ' preguntas)' : '');
            }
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
            'extra'          => $this->todayIds($prefs, 'daily_extra_topics', $today) ?? [],
            // Temas nuevos elegidos a mano, sin calendario (null: los propone la app)
            'chosen'         => $this->todayIds($prefs, 'daily_new_topics', $today),
            // Hoy ha empezado una sesión libre (ver fixTopics)
            'fixed'          => $this->isFixed($prefs, $today),
            'minutes'        => $minutes,
            'minutes_source' => $source,
            'question_counts' => $this->questionCounts($userId),
            'reviewed_today' => $this->reviewedToday($userId, $today),
            // Dados por estudiados sin su test suelto (ver markStudied): [topic_id => true]
            'marked'         => service('studyPlan')->studyMarks($userId, $today, $today)[$today] ?? [],
            // Tests por temas de hoy, sin el repaso mixto, los de preguntas elegidas (parciales) ni los de las demás actividades del día (un simulacro de bloque…)
            'tests'          => array_values(array_filter(
                $this->attemptsToday($userId, $today, ['topics']),
                static fn ($a) => ! in_array((int) $a['id'], array_map(static fn ($x) => $x['test']['test_attempt_id'] ?? null, StudyPlanService::extraActivities($day)), true),
            )),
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

    // Temas guardados en una preferencia que solo vale para hoy (null si es de otro día)
    private function todayIds(array $prefs, string $key, string $today): ?array
    {
        $value = json_decode((string) ($prefs[$key] ?? ''), true);

        return is_array($value) && ($value['date'] ?? null) === $today ? array_map('intval', (array) ($value['ids'] ?? [])) : null;
    }

    private function isFixed(array $prefs, string $today): bool
    {
        $value = json_decode((string) ($prefs['daily_new_topics'] ?? ''), true);

        return is_array($value) && ($value['date'] ?? null) === $today && ($value['fixed'] ?? false) === true;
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

    // Preguntas de los tests de las demás actividades del día
    private function extraQuestions(array $ctx): int
    {
        return (int) array_sum(array_column(StudyPlanService::extraActivities($ctx['day']), 'question_count'));
    }

    // ── Pasos ─────────────────────────────────────────────────────────────────

    // Reparto del repaso mixto. Fuera los temas que ya se trabajan hoy en el calendario.
    private function composeReview(int $userId, array $ctx): array
    {
        $day      = $ctx['day'];
        $type     = $day['type'] ?? null;
        $weekly   = $this->reviewTopics($userId, $ctx);
        $excluded = $day !== null && ($type === 'nuevo' || in_array($type, self::TOPIC_TEST_TYPES, true))
            ? array_column($day['topics'], 'topic_id')
            : [];
        // Los añadidos a mano tienen su propio test hoy
        array_push($excluded, ...array_filter($ctx['extra'], fn ($id) => $this->hasEnoughQuestions($ctx, $id)));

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
        $extra   = $this->extraQuestions($ctx);
        $budget  = match (true) {
            $type === 'examen' => 0,
            $weekly !== []     => DailyReview::reviewDayBudget(
                $ctx['minutes'],
                ($dayTest ?? (int) $day['question_count'] + self::TOPIC_TEST_QUESTIONS * count(array_filter($day['topics'], static fn ($t) => $t['role'] === 'nuevo')))
                    + array_sum(array_map(static fn ($t) => $t['test']['question_count'] ?? 0, $weekly)) + $extra,
            ),
            // Con más tests en el día queda menos tiempo para el repaso
            $extra > 0         => DailyReview::budget(
                $ctx['minutes'] === null ? null : max(0, $ctx['minutes'] - DailyReview::minutes($extra)),
                $ctx['minutes'] === null ? (int) $dayTest + $extra : $dayTest,
                count($topics),
            ),
            default            => DailyReview::budget($ctx['minutes'], $dayTest, count($topics)),
        };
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
        // Los del propio día se estudian en el paso 2
        $excluded = in_array($ctx['day']['type'] ?? null, ['nuevo', ...StudyPlanService::TOPIC_REVIEW_TYPES], true) ? array_column($ctx['day']['topics'], 'topic_id') : [];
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
            $first   = $ctx['fixed'] ? [] : array_filter($ctx['reviewed_today'], static fn ($r, $id) => $r['first'] && isset($ctx['topics'][$id]) && ! in_array($id, $ctx['extra'], true), ARRAY_FILTER_USE_BOTH);
            $reviews = count(array_filter($ctx['reviewed_today'], static fn ($r) => ! $r['first'])) + count($ctx['due']);
            // Los elegidos a mano mantienen su orden aunque ya estén estudiados
            $chosen  = array_map(static fn () => true, array_diff_key($first, array_flip($ctx['chosen'] ?? [])));
            foreach (array_intersect($ctx['chosen'] ?? [], array_keys($ctx['topics'])) as $id) {
                $chosen[$id] = isset($ctx['reviewed_today'][$id]);
            }
            foreach ($ctx['chosen'] === null ? $this->unseen($userId, $ctx) : [] as $id) {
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

    // Temas de repaso de hoy (el semanal, el de bloque o los que acompañan a temas nuevos), cada uno con su test si hay varios con preguntas. El test del día,
    // que los mezcla, no los da por repasados: antes hay que releerlos y hacer el suyo.
    private function reviewTopics(int $userId, array $ctx): array
    {
        $day = $ctx['day'];
        if ($day === null || ! in_array($day['type'], ['nuevo', ...StudyPlanService::TOPIC_REVIEW_TYPES], true)) {
            return [];
        }
        // Día marcado a mano como hecho o saltado: no queda nada que pedir
        if ($day['status_source'] === 'manual' && in_array($day['status'], ['done', 'skipped'], true)) {
            return [];
        }
        $inScope = array_filter($day['topics'], static fn ($t) => isset($ctx['topics'][$t['topic_id']]));
        $ids     = array_column(array_filter($inScope, static fn ($t) => $t['role'] === 'repaso'), 'topic_id');
        if ($ids === []) {
            return [];
        }
        $several = count(array_filter(array_column($inScope, 'topic_id'), fn ($id) => $this->hasEnoughQuestions($ctx, $id))) > 1;
        $count   = count($ids) > self::REVIEW_LONG_TESTS_MAX_TOPICS ? self::REVIEW_SHORT_TEST_QUESTIONS : self::TOPIC_TEST_QUESTIONS;
        $notes   = $this->withNotes($userId, $ids);
        $result  = [];
        foreach ($ids as $id) {
            $tested   = $several ? $this->hasOwnTest($ctx, $id) : $this->testedToday($ctx, $id);
            $result[] = $this->topicInfo($ctx['topics'][$id], $ctx) + [
                'studied'   => $tested || in_array('self', $ctx['reviewed_today'][$id]['sources'] ?? [], true),
                'has_notes' => isset($notes[$id]),
            ];
        }

        return $this->withTests($ctx, $result, $several, $count, true);
    }

    // Hoy se ha corregido un test solo de este tema, o se ha dado por hecho
    private function hasOwnTest(array $ctx, int $topicId): bool
    {
        return isset($ctx['marked'][$topicId]) || array_filter($ctx['tests'], static fn ($a) => $a['status'] === 'completed' && $a['topics'] === [$topicId]) !== [];
    }

    // Temas que el usuario ha añadido a mano a su sesión de hoy. $dayTopics: los que ya están por ser los del día
    private function extraTopics(int $userId, array $ctx, array $dayTopics): array
    {
        $ids    = array_values(array_filter(array_diff($ctx['extra'], array_column($dayTopics, 'topic_id')), static fn ($id) => isset($ctx['topics'][$id])));
        $notes  = $this->withNotes($userId, $ids);
        $result = [];
        foreach ($ids as $id) {
            $result[] = $this->topicInfo($ctx['topics'][$id], $ctx) + [
                // El repaso mixto no cuenta: se ha añadido para estudiarlo
                'studied'   => in_array('self', $ctx['reviewed_today'][$id]['sources'] ?? [], true) || $this->testedToday($ctx, $id),
                'has_notes' => isset($notes[$id]),
            ];
        }

        return $result;
    }

    // Test de cierre: con un solo tema es el de ese tema; con varios, uno que los mezcla todos (además del que tiene
    // cada uno al terminar de estudiarlo). null si no hay preguntas.
    private function closing(array $ctx, array $newTopics, array $extraTopics): ?array
    {
        $counted = array_filter([...$newTopics, ...$extraTopics], static fn ($t) => $t['available_questions'] > 0);
        $ids     = array_column($counted, 'topic_id');
        if ($ids === []) {
            return null;
        }
        $open = null;
        // El de un solo tema es su test suelto, que se puede haber dado por hecho
        $done = count($ids) === 1 && isset($ctx['marked'][$ids[0]]);
        foreach ($ctx['tests'] as $a) {
            if ($a['status'] === 'completed') {
                // Tiene que llevar todos los temas de hoy: si después se añade otro, hace falta un cierre nuevo
                $done = $done || array_diff($ids, $a['topics']) === [];
            } elseif ($open === null && array_diff($a['topics'], $ids) === [] && array_diff($ids, $a['topics']) === []) {
                // Solo vale si es de los temas de ahora: pueden haber cambiado desde que se empezó
                $open = $a;
            }
        }
        // Con temas añadidos a mano, el nº de preguntas del día del calendario ya no vale
        $wanted = $extraTopics === [] && ($ctx['day']['type'] ?? null) === 'nuevo' ? ($ctx['day']['question_count'] ?? null) : null;

        return [
            'status'         => $done ? 'done' : ($open !== null ? 'in_progress' : 'pending'),
            'question_count' => $open !== null && ! $done
                ? (int) $open['question_count']
                : min(array_sum(array_column($counted, 'available_questions')), max(count($ids), $wanted ?? StudyPlanService::newTopicQuestions(count($ids)))),
            'open_test_id'   => $open !== null && ! $done ? (int) $open['id'] : null,
            'topic_ids'      => $ids,
        ];
    }

    // Añade a cada tema su test, que se hace al terminar de estudiarlo. null si no le toca: no tiene preguntas
    // suficientes o es el único de hoy, que ya tiene el de cierre. $own: solo vale uno que sea de ese tema nada más
    private function withTests(array $ctx, array $topics, bool $several, int $questions = self::TOPIC_TEST_QUESTIONS, bool $own = false): array
    {
        return array_map(function (array $t) use ($ctx, $several, $questions, $own): array {
            if (! $several || $t['self_rated']) {
                return $t + ['test' => null];
            }
            $done = $own ? $this->hasOwnTest($ctx, $t['topic_id']) : $this->testedToday($ctx, $t['topic_id']);
            $open = $done ? null : (array_values(array_filter(
                $ctx['tests'],
                static fn ($a) => $a['status'] !== 'completed' && $a['topics'] === [$t['topic_id']],
            ))[0] ?? null);
            $count = $open !== null ? (int) $open['question_count'] : min($questions, $t['available_questions']);

            return $t + ['test' => [
                'status'         => $done ? 'done' : ($open !== null ? 'in_progress' : 'pending'),
                'question_count' => $count,
                'open_test_id'   => $open !== null ? (int) $open['id'] : null,
                'minutes'        => DailyReview::minutes($count),
            ]];
        }, $topics);
    }

    // Hoy se ha corregido un test que da nota a este tema (sin contar el repaso mixto)
    private function testedToday(array $ctx, int $topicId): bool
    {
        return isset($ctx['marked'][$topicId]) || (in_array('test', $ctx['reviewed_today'][$topicId]['sources'] ?? [], true)
            && array_filter($ctx['tests'], static fn ($a) => $a['status'] === 'completed' && in_array($topicId, $a['topics'], true)) !== []);
    }

    // Crea un test de esos temas a partes iguales. Primero las falladas que toca repetir y después las que hace más
    // que no salen, para que el cierre no repita las del test de cada tema mientras haya otras.
    public function createTopicsTest(int $userId, string $today, array $topicIds, int $count): array|string
    {
        $due    = service('questionSchedule')->due($userId, $today);
        $groups = $this->questionPool($userId, $topicIds);
        foreach ($groups as &$group) {
            shuffle($group);
            usort($group, static fn ($a, $b) => [! isset($due[$a['id']]), (string) $a['last_seen']] <=> [! isset($due[$b['id']]), (string) $b['last_seen']]);
        }
        unset($group);

        $ids = [];
        for ($i = 0; count($ids) < $count && array_filter($groups, static fn ($g) => isset($g[$i])) !== []; $i++) {
            foreach ($groups as $group) {
                if (isset($group[$i]) && count($ids) < $count) {
                    $ids[] = $group[$i]['id'];
                }
            }
        }
        if ($ids === []) {
            return 'Esos temas no tienen preguntas en tu banco';
        }
        shuffle($ids);
        $test = service('tests')->createFromQuestions($userId, 'topics', $ids)['test'];

        return ['test_id' => (int) $test['id'], 'question_count' => (int) $test['question_count'], 'reused' => false];
    }

    // Fallos y blancos de los tests de hoy
    private function mistakes(int $userId, array $ctx): array
    {
        $tests = [];
        foreach ($this->attemptsToday($userId, $ctx['today'], null) as $a) {
            $count = (int) $a['wrong_count'] + (int) $a['blank_count'];
            if ($a['status'] === 'completed' && $count > 0) {
                $tests[] = [
                    'test_id' => (int) $a['id'], 'mode' => $a['mode'], 'count' => $count,
                    // Si es de un solo tema, cuál
                    'topic_number' => count($a['topics']) === 1 && isset($ctx['topics'][$a['topics'][0]]) ? (int) $ctx['topics'][$a['topics'][0]]['topic_number'] : null,
                ];
            }
        }

        return ['count' => array_sum(array_column($tests, 'count')), 'tests' => $tests];
    }

    // Tests empezados hoy (de unos modos), los más recientes primero, con los temas de sus preguntas
    private function attemptsToday(int $userId, string $today, ?array $modes): array
    {
        $query = db_connect()->table('test_attempts ta')
            ->select('ta.*, (SELECT GROUP_CONCAT(DISTINCT COALESCE(taa.past_topic_id, q.topic_id)) FROM test_attempt_answers taa
                JOIN questions q ON q.id = taa.question_id WHERE taa.test_attempt_id = ta.id) AS topic_ids', false)
            ->where('ta.user_id', $userId)
            ->where('ta.created_at >=', $today . ' 00:00:00')->where('ta.created_at <=', $today . ' 23:59:59')
            ->orderBy('ta.id', 'DESC');
        if ($modes !== null) {
            $query->whereIn('ta.mode', $modes);
        }

        return array_map(
            static fn ($a) => ['topics' => array_map('intval', array_filter(explode(',', (string) $a['topic_ids'])))] + $a,
            $query->get()->getResultArray(),
        );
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
            // Sin preguntas suficientes para un test: la nota se la pone el opositor
            'self_rated'          => ! $this->hasEnoughQuestions($ctx, $id),
        ];
    }
}
