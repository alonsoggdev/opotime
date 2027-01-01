<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\StudyPlan\StudyPlanGenerator as Generator;
use App\Models\ExamModel;
use App\Models\UserTopicModel;

// Calendario de estudio del proceso activo: lo crea, lo guarda, lo mantiene al día con el progreso real
// y lo sirve a la app (StudyPlanController) y al MCP con el mismo formato.
//
// El plan es dinámico: cada lectura comprueba si la fecha de la prueba ha cambiado en "Mi proceso" o si el
// opositor va más lento o más rápido de lo previsto, y en ese caso lo recalcula en silencio de hoy en adelante.
// Los días pasados y los editados a mano (is_locked) no se tocan.
class StudyPlanService
{
    public const TYPE_LABELS = [
        'nuevo'             => 'Temas nuevos',
        'repaso'            => 'Repaso semanal',
        'simulacro_bloque'  => 'Simulacro de bloque',
        'repaso_bloque'     => 'Repaso de bloque',
        'simulacro_parcial' => 'Simulacro parcial',
        'repaso_fallos'     => 'Repaso de fallos',
        'caso_practico'     => 'Caso práctico',
        'descanso'          => 'Descanso',
        'festivo'           => 'Festivo',
        'examen'            => 'Examen',
    ];

    // Días que repasan unos temas: cada uno con sus apuntes y su test, y al final el del día, que los mezcla
    public const TOPIC_REVIEW_TYPES = ['repaso', 'repaso_bloque'];

    // No se mezclan con nada. El resto de tipos se pueden juntar en un mismo día.
    public const REST_TYPES = ['descanso', 'festivo', 'examen'];

    // Tipos de estudio, por orden de prioridad: el primero de un día es el principal
    private const STUDY_TYPES = ['nuevo', 'repaso', 'repaso_bloque', 'simulacro_bloque', 'simulacro_parcial', 'repaso_fallos', 'caso_practico'];

    // Tipos que son de uno o varios bloques
    private const BLOCK_TYPES = ['repaso_bloque', 'simulacro_bloque'];

    // Repasos que cuentan como estudio de un tema. Un test solo cuenta si es del tema nuevo de ese día (ver context)
    private const STUDY_SOURCES = ['self', 'academia'];

    private const DEFAULT_QUESTIONS = ['repaso' => 20, 'simulacro_bloque' => 50, 'repaso_bloque' => 30, 'simulacro_parcial' => 60, 'repaso_fallos' => 30];

    // Ritmo real: semanas que se miran, temas previstos para poder valorarlo y retraso del fin del temario que se tolera
    private const PACE_WINDOW_DAYS = 28;
    private const PACE_MIN_TOPICS  = 5;
    private const PACE_MARGIN_DAYS = 14;

    private ?string $today = null;

    // Para los tests: fija el día de "hoy"
    public function setToday(?string $date): void
    {
        $this->today = $date;
    }

    public function today(): string
    {
        return $this->today ?? date('Y-m-d');
    }

    // ── Lectura ───────────────────────────────────────────────────────────────

    // Plan del proceso activo (tras sincronizarlo) con su resumen, o null si aún no hay plan
    public function state(int $userId): array
    {
        $plan   = $this->sync($userId);
        $target = $this->targetExam($userId);

        return [
            'today'       => $this->today(),
            'target_exam' => $target,
            'plan'        => $plan !== null ? $this->formatPlan($userId, $plan) : null,
        ];
    }

    // Días de un rango (máx. ~1 año), con el estado y el detalle de cada uno
    public function calendar(int $userId, string $from, string $to): array|string
    {
        if (! self::validDate($from) || ! self::validDate($to) || $from > $to) {
            return 'Rango de fechas no válido (usa YYYY-MM-DD)';
        }
        if (Generator::addDays($from, 400) < $to) {
            return 'El rango no puede pasar de un año';
        }
        $plan = $this->sync($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }

        return [
            'today' => $this->today(),
            'plan'  => $this->formatPlan($userId, $plan),
            'days'  => $this->formatDays($userId, $plan, $from, $to),
        ];
    }

    public function day(int $userId, string $date): array|string
    {
        if (! self::validDate($date)) {
            return 'Fecha no válida (usa YYYY-MM-DD)';
        }
        $plan = $this->sync($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $days = $this->formatDays($userId, $plan, $date, $date);
        if ($days === []) {
            return $date < $plan['start_date']
                ? "El plan empieza el {$plan['start_date']}."
                : "No hay nada planificado el {$date} (el examen es el {$plan['exam_date']}).";
        }

        return $days[0];
    }

    // ── Creación y ajustes ─────────────────────────────────────────────────────

    // Crea el plan del proceso activo. $opts: start_date? (por defecto mañana), start_from_scratch?, settings?
    public function create(int $userId, array $opts = []): array|string
    {
        $process = service('process')->activeProcess($userId);
        if ($process === null) {
            return 'No tienes un proceso de oposición activo. Configúralo en Mi proceso.';
        }
        if ($this->plan($userId) !== null) {
            return 'Ya tienes un calendario de estudio.';
        }
        $start = (string) ($opts['start_date'] ?? Generator::addDays($this->today(), 1));
        if (! self::validDate($start)) {
            return 'Fecha de inicio no válida (usa YYYY-MM-DD)';
        }

        $settings = Generator::settings([
            ...(array) ($opts['settings'] ?? []),
            ...(array_key_exists('start_from_scratch', $opts) ? ['start_from_scratch' => (bool) $opts['start_from_scratch']] : []),
        ]);
        $now = date('Y-m-d H:i:s');
        db_connect()->table('study_plans')->insert([
            'user_id'    => $userId,
            'process_id' => (int) $process['id'],
            'start_date' => $start,
            'settings'   => json_encode($settings),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $result = $this->regenerate($userId, 'Calendario creado');

        return is_string($result) ? $result : $this->state($userId);
    }

    // Cambia la fecha de inicio y los ajustes (patrón semanal, taper, simulacros, festivos…) y regenera
    public function updateSettings(int $userId, array $data): array|string
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $fields = [];
        if (isset($data['start_date'])) {
            if (! self::validDate((string) $data['start_date'])) {
                return 'Fecha de inicio no válida (usa YYYY-MM-DD)';
            }
            $fields['start_date'] = (string) $data['start_date'];
        }
        $settings = (array) ($data['settings'] ?? []);
        if (isset($settings['weekly_pattern'])
            && array_filter((array) $settings['weekly_pattern'], static fn ($v) => ! in_array($v, Generator::PATTERN_TYPES, true)) !== []) {
            return 'El patrón semanal solo admite nuevo, repaso o descanso';
        }
        $merged = Generator::settings([...json_decode((string) $plan['settings'], true) ?: [], ...$settings]);
        if (! in_array('nuevo', $merged['weekly_pattern'], true)) {
            return 'El patrón semanal necesita al menos un día de temas nuevos';
        }
        $fields['settings'] = json_encode($merged);

        $this->updatePlan((int) $plan['id'], $fields);
        $result = $this->regenerate($userId, 'Ajustes del calendario cambiados');

        return is_string($result) ? $result : $this->state($userId);
    }

    // Ritmo de un bloque: comfort (auto | comodo | normal | dificil) y/o temas por día fijos (1-3, null = según comfort)
    public function setBlockPace(int $userId, int $blockId, ?string $comfort, mixed $topicsPerDay, bool $hasTopicsPerDay): array|string
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $block = $this->scopeBlocks($userId)[$blockId] ?? null;
        if ($block === null) {
            return 'Ese bloque no está en tu temario. Consulta list_topics.';
        }
        if ($comfort !== null && ! in_array($comfort, ['auto', 'comodo', 'normal', 'dificil'], true)) {
            return 'comfort debe ser auto, comodo, normal o dificil';
        }
        $tpd = $topicsPerDay === null || $topicsPerDay === '' ? null : (int) $topicsPerDay;
        if ($tpd !== null && ($tpd < 1 || $tpd > 3)) {
            return 'topics_per_day debe estar entre 1 y 3';
        }

        $db       = db_connect();
        $existing = $db->table('study_plan_block_paces')->where(['user_id' => $userId, 'category_id' => $blockId])->get()->getRowArray();
        $now      = date('Y-m-d H:i:s');
        $row      = [
            'comfort'        => $comfort ?? ($existing['comfort'] ?? 'auto'),
            'topics_per_day' => $hasTopicsPerDay ? $tpd : ($existing['topics_per_day'] ?? null),
            'updated_at'     => $now,
        ];
        // Elegir cómo se siente con el bloque vuelve a dejar el ritmo en manos del plan
        if ($comfort !== null && ! $hasTopicsPerDay) {
            $row['topics_per_day'] = null;
        }
        if ($existing !== null) {
            $db->table('study_plan_block_paces')->where('id', $existing['id'])->update($row);
        } else {
            $db->table('study_plan_block_paces')->insert([...$row, 'user_id' => $userId, 'category_id' => $blockId, 'created_at' => $now]);
        }

        $label  = $row['topics_per_day'] !== null ? "{$row['topics_per_day']} tema(s)/día" : $row['comfort'];
        $result = $this->regenerate($userId, "Ritmo del bloque {$block}: {$label}");

        return is_string($result) ? $result : $this->state($userId);
    }

    // Festivo personal o descanso forzado en una fecha (o de date a until, para un viaje)
    public function addException(int $userId, string $date, ?string $until, string $type, ?string $reason): array|string
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $until ??= $date;
        if (! self::validDate($date) || ! self::validDate($until) || $until < $date) {
            return 'Fechas no válidas (usa YYYY-MM-DD)';
        }
        if ($date < $this->today()) {
            return 'Solo se pueden añadir excepciones de hoy en adelante';
        }
        if (Generator::addDays($date, 60) < $until) {
            return 'Como mucho 60 días seguidos';
        }
        if (! in_array($type, ['festivo', 'descanso'], true)) {
            return 'type debe ser festivo o descanso';
        }
        if ($plan['exam_date'] !== null && $until >= $plan['exam_date']) {
            return "El examen es el {$plan['exam_date']}: la excepción tiene que ser antes.";
        }

        $db     = db_connect();
        $reason = $reason !== null ? mb_substr(trim($reason), 0, 255) : null;
        for ($d = $date; $d <= $until; $d = Generator::addDays($d, 1)) {
            $db->table('study_plan_exceptions')->where(['user_id' => $userId, 'date' => $d])->delete();
            $db->table('study_plan_exceptions')->insert([
                'user_id' => $userId, 'date' => $d, 'type' => $type, 'reason' => $reason ?: null, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            // La excepción manda sobre un día editado a mano
            $db->table('study_plan_days')->where(['plan_id' => $plan['id'], 'date' => $d])->delete();
        }

        $what   = $type === 'festivo' ? 'Festivo' : 'Descanso';
        $result = $this->regenerate($userId, $what . ($date === $until ? " el {$date}" : " del {$date} al {$until}") . ($reason ? ": {$reason}" : ''));

        return is_string($result) ? $result : [
            'added'  => ['from' => $date, 'until' => $until, 'type' => $type, 'reason' => $reason],
            'plan'   => $this->formatPlan($userId, $this->plan($userId)),
        ];
    }

    public function removeException(int $userId, string $date, ?string $until = null): array|string
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $until ??= $date;
        $deleted = db_connect()->table('study_plan_exceptions')
            ->where('user_id', $userId)->where('date >=', $date)->where('date <=', $until)->delete();
        $count = db_connect()->affectedRows();
        if (! $deleted || $count === 0) {
            return 'No hay excepciones en esas fechas';
        }
        $result = $this->regenerate($userId, 'Excepción quitada');

        return is_string($result) ? $result : ['removed' => $count, 'plan' => $this->formatPlan($userId, $this->plan($userId))];
    }

    public function exceptions(int $userId): array
    {
        return array_map(static fn ($e) => ['date' => $e['date'], 'type' => $e['type'], 'reason' => $e['reason']], db_connect()->table('study_plan_exceptions')
            ->where('user_id', $userId)->where('date >=', $this->today())->orderBy('date')->get()->getResultArray());
    }

    public function delete(int $userId): bool
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return false;
        }
        db_connect()->table('study_plans')->where('id', $plan['id'])->delete();

        return true;
    }

    // Cambia la fecha de la prueba objetivo en "Mi proceso" (de ahí sale siempre la fecha del plan) y regenera
    public function setExamDate(int $userId, string $date): ?string
    {
        if (! self::validDate($date) || $date <= $this->today()) {
            return 'La fecha del examen tiene que ser posterior a hoy (YYYY-MM-DD)';
        }
        $target = $this->targetExam($userId);
        $examId = $target['exam_id'] ?? null;
        if ($examId === null) {
            $process = service('process')->activeProcess($userId);
            $exams   = $process !== null ? (new ExamModel())->findForProcess((int) $process['id']) : [];
            $pending = array_values(array_filter($exams, static fn ($e) => $e['status'] === 'pending'));
            $examId  = isset($pending[0]) ? (int) $pending[0]['id'] : null;
        }
        if ($examId === null) {
            return 'No tienes ninguna prueba pendiente en Mi proceso. Añádela en la app.';
        }
        (new ExamModel())->update($examId, ['exam_date' => $date, 'updated_at' => date('Y-m-d H:i:s')]);

        return null;
    }

    // ── Edición de días ───────────────────────────────────────────────────────

    /**
     * Un día puede juntar varios tipos (menos descanso, festivo y examen, que van solos). Con temas nuevos, el principal es
     * 'nuevo'; cada tema lleva su papel (role: nuevo o repaso).
     *
     * Cambios en un día. Los que cambian su contenido (types (la lista entera de tipos), type (solo ese), blocks y
     * question_counts ({tipo: [bloques]} y {tipo: nº} de los que lo admiten), topic_ids (la lista entera, en orden), new_topic_ids (la lista
     * entera de los nuevos), add_topic_ids (nuevos o de repaso según el día y si ya se han visto), add_new_topic_ids,
     * add_review_topic_ids, remove_topic_ids, move_topic_ids +
     * move_to, question_count (el del tipo principal)) lo dejan bloqueado: la regeneración lo respeta. status, checklist y note no.
     * reset: true quita la edición manual y deja que el plan vuelva a decidir el día.
     */
    public function updateDay(int $userId, string $date, array $changes): array|string
    {
        if (! self::validDate($date)) {
            return 'Fecha no válida (usa YYYY-MM-DD)';
        }
        $plan = $this->sync($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $db  = db_connect();
        $day = $this->loadDays((int) $plan['id'], $date, $date)[$date] ?? null;
        if ($day === null) {
            return "No hay ningún día planificado el {$date}.";
        }
        $scope   = $this->scopeTopics($userId);
        $now     = date('Y-m-d H:i:s');
        $fields  = [];
        $reasons = [];
        $structural = array_intersect(array_keys($changes), ['type', 'types', 'blocks', 'question_counts', 'topic_ids', 'new_topic_ids', 'add_topic_ids', 'add_new_topic_ids', 'add_review_topic_ids', 'remove_topic_ids', 'move_topic_ids', 'move_to', 'question_count']) !== [];

        if ($structural && $date < $this->today()) {
            return 'Los días pasados no se pueden reorganizar; solo marcarlos como hechos o no.';
        }
        if ($structural && $day['type'] === 'examen') {
            return 'El día del examen sale de Mi proceso: cambia allí la fecha.';
        }

        if (array_key_exists('status', $changes)) {
            $status = (string) $changes['status'];
            if (! in_array($status, ['done', 'pending', 'skipped', 'auto'], true)) {
                return 'status debe ser done, pending, skipped o auto';
            }
            $fields['manual_status'] = $status === 'auto' ? null : $status;
        }
        if (isset($changes['checklist']) && is_array($changes['checklist'])) {
            $state = $day['checklist'];
            foreach ($changes['checklist'] as $key => $value) {
                $state[(string) $key] = (bool) $value;
            }
            $fields['checklist_state'] = json_encode($state);
        }
        if (array_key_exists('note', $changes)) {
            $note           = trim((string) $changes['note']);
            $fields['note'] = $note === '' ? null : mb_substr($note, 0, 500);
        }

        if (! empty($changes['reset'])) {
            $fields['is_locked'] = 0;
            $db->table('study_plan_days')->where('id', $day['id'])->update([...$fields, 'updated_at' => $now]);
            $this->regenerate($userId, "Día {$date} devuelto al plan automático");

            return $this->day($userId, $date);
        }

        [$parts, $topics] = $this->splitDay($day);
        $before           = $topics;
        $moveTo           = $changes['move_to'] ?? null;
        $explicit         = isset($changes['types']) || isset($changes['type']);

        if ($explicit) {
            $types = array_values(array_unique(array_map('strval', (array) ($changes['types'] ?? [$changes['type']]))));
            $valid = array_values(array_diff(array_keys(self::TYPE_LABELS), ['examen']));
            if ($types === [] || array_diff($types, $valid) !== []) {
                return 'Tipo no válido: ' . implode(', ', $valid);
            }
            if (count($types) > 1 && array_intersect($types, self::REST_TYPES) !== []) {
                return 'Un día de descanso o festivo no se puede mezclar con otros tipos.';
            }
            if (array_diff($types, array_keys($parts)) !== [] || array_diff(array_keys($parts), $types) !== []) {
                // Un tipo de bloque recién puesto es del bloque del día; si no lo hay, del primero del temario
                $blocks = array_merge(...array_column($parts, 'block_ids'), ...[array_map(static fn ($t) => $scope[$t['topic_id']]['block_id'] ?? null, $topics)]);
                $blocks = array_slice(array_values(array_unique(array_filter([...$blocks, ...array_keys($this->scopeBlocks($userId))]))), 0, 1);
                $added  = array_diff($types, array_keys($parts));
                $old    = $parts;
                $parts  = [];
                foreach ($types as $t) {
                    $parts[$t] = $old[$t] ?? self::newPart(self::DEFAULT_QUESTIONS[$t] ?? null, in_array($t, self::BLOCK_TYPES, true) ? $blocks : []);
                }
                // Los temas nuevos se quedan solo si sigue habiendo temas nuevos; los de repaso, si hay algún repaso
                $keep   = array_filter(['nuevo' => isset($parts['nuevo']), 'repaso' => array_intersect(self::TOPIC_REVIEW_TYPES, $types) !== []]);
                $topics = array_values(array_filter($topics, static fn ($t) => isset($keep[$t['role']])));
                // Repaso semanal junto a otras cosas: lo visto desde el último repaso. Si va solo, lo decide el plan.
                if (in_array('repaso', $added, true) && count($types) > 1 && self::withRole($topics, 'repaso') === []) {
                    foreach (array_diff($this->recentTopics((int) $plan['id'], $date), self::withRole($topics, 'nuevo')) as $id) {
                        if (isset($scope[$id])) {
                            $topics[] = ['topic_id' => $id, 'role' => 'repaso'];
                        }
                    }
                }
                $reasons[] = 'tipo ' . implode(' + ', array_map(static fn ($t) => self::TYPE_LABELS[$t], $types));
            }
        }
        $rest = array_intersect(array_keys($parts), self::REST_TYPES) !== [];
        $role = isset($parts['nuevo']) ? 'nuevo' : 'repaso';

        foreach ((array) ($changes['blocks'] ?? []) as $t => $ids) {
            if (! in_array($t, self::BLOCK_TYPES, true) || ! isset($parts[$t])) {
                return 'blocks solo admite repaso_bloque y simulacro_bloque, y el día tiene que ser de ese tipo.';
            }
            $ids = array_values(array_unique(array_map('intval', (array) $ids)));
            if ($ids === [] || array_diff($ids, array_keys($this->scopeBlocks($userId))) !== []) {
                return 'Ese bloque no está en tu temario. Consulta list_topics.';
            }
            // Los temas que se repasaban del bloque anterior ya no tocan
            if ($t === 'repaso_bloque') {
                $gone   = array_diff($parts[$t]['block_ids'], $ids);
                $topics = array_values(array_filter($topics, static fn ($x) => $x['role'] === 'nuevo' || ! in_array($scope[$x['topic_id']]['block_id'] ?? null, $gone, true)));
            }
            $parts[$t] = [...$parts[$t], 'block_ids' => $ids, 'topic_ids' => [], 'test_attempt_id' => null];
        }

        // Los temas de un simulacro de bloque son los del propio simulacro
        if (isset($changes['topic_ids'], $parts['simulacro_bloque']) && array_intersect(['nuevo', ...self::TOPIC_REVIEW_TYPES], array_keys($parts)) === []) {
            $ids = array_values(array_unique(array_map('intval', (array) $changes['topic_ids'])));
            foreach (array_diff($ids, array_keys($scope)) as $id) {
                return "El tema {$id} no está en tu temario. Consulta list_topics.";
            }
            $parts['simulacro_bloque'] = [...$parts['simulacro_bloque'], 'block_ids' => [], 'topic_ids' => $ids];
            unset($changes['topic_ids']);
        }

        if (isset($changes['topic_ids'])) {
            $topics = array_values(array_filter($topics, static fn ($t) => $t['role'] !== $role));
        }
        if (isset($changes['new_topic_ids'])) {
            $topics = array_values(array_filter($topics, static fn ($t) => $t['role'] !== 'nuevo'));
        }
        foreach ((array) ($changes['remove_topic_ids'] ?? []) as $id) {
            $topics = array_values(array_filter($topics, static fn ($t) => $t['topic_id'] !== (int) $id));
        }
        // Un tema ya visto otro día se añade como repaso a un día de temas nuevos, y uno sin empezar, como nuevo a los demás
        $covered = isset($changes['add_topic_ids']) ? $this->context($userId, $plan, Generator::settings(json_decode((string) $plan['settings'], true) ?: []))['covered'] : [];
        $infer   = fn (int $id): string => match (true) {
            isset($parts['nuevo']) => isset($covered[$id]) && $covered[$id] !== $this->today() ? 'repaso' : 'nuevo',
            ! $explicit && ($scope[$id]['status'] ?? null) === 'not_started' => 'nuevo',
            default => $role,
        };
        $added = [
            ...array_map(static fn ($id) => [(int) $id, $role], array_values((array) ($changes['topic_ids'] ?? []))),
            ...array_map(static fn ($id) => [(int) $id, 'nuevo'], array_values((array) ($changes['new_topic_ids'] ?? []))),
            ...array_map(static fn ($id) => [(int) $id, $infer((int) $id)], array_values((array) ($changes['add_topic_ids'] ?? []))),
            ...array_map(static fn ($id) => [(int) $id, 'nuevo'], array_values((array) ($changes['add_new_topic_ids'] ?? []))),
            ...array_map(static fn ($id) => [(int) $id, 'repaso'], array_values((array) ($changes['add_review_topic_ids'] ?? []))),
        ];
        foreach ($added as [$id, $as]) {
            if (! isset($scope[$id])) {
                return "El tema {$id} no está en tu temario. Consulta list_topics.";
            }
            if ($rest) {
                return 'No se pueden poner temas en un día de descanso: cambia antes su tipo.';
            }
            // Si ya estaba, cambia de papel
            $topics   = array_values(array_filter($topics, static fn ($t) => $t['topic_id'] !== $id));
            $topics[] = ['topic_id' => $id, 'role' => $as];
        }

        // Mover temas a otro día: conservan su papel y el de destino, todo lo que tuviera. Queda bloqueado.
        $target = null;
        if ($moveTo !== null) {
            $moveTo = (string) $moveTo;
            if (! self::validDate($moveTo) || $moveTo < $this->today() || $moveTo === $date) {
                return 'move_to tiene que ser una fecha de hoy en adelante (YYYY-MM-DD)';
            }
            $target = $this->loadDays((int) $plan['id'], $moveTo, $moveTo)[$moveTo] ?? null;
            if ($target === null || $target['type'] === 'examen') {
                return "No se pueden mover temas al {$moveTo}.";
            }
            $ids = isset($changes['move_topic_ids'])
                ? array_map('intval', (array) $changes['move_topic_ids'])
                : self::withRole($topics, 'nuevo');
            $moving = array_values(array_filter($topics, static fn ($t) => in_array($t['topic_id'], $ids, true)));
            if ($moving === []) {
                return 'Ese día no tiene esos temas.';
            }
            $topics = array_values(array_filter($topics, static fn ($t) => ! in_array($t['topic_id'], $ids, true)));

            [$targetParts, $targetTopics] = $this->splitDay($target);
            $targetTopics = [...array_values(array_filter($targetTopics, static fn ($t) => ! in_array($t['topic_id'], $ids, true))), ...$moving];
            $targetParts  = self::fitParts(array_diff_key($targetParts, array_flip(self::REST_TYPES)), $targetTopics);
            $reasons[]    = count($moving) . " tema(s) movidos al {$moveTo}";
        }

        if ($structural) {
            $parts = self::fitParts($parts, $topics);
            if (! $explicit) {
                // Al quitar los últimos temas nuevos o de repaso, el día se queda con el resto. Si solo se han movido a otro
                // día y no queda ninguno, los repone el plan.
                $lost = static fn (string $r): bool => self::withRole($before, $r) !== [] && self::withRole($topics, $r) === [];
                if ($lost('nuevo') && count($parts) > 1 && ($moveTo === null || self::withRole($topics, 'repaso') !== [])) {
                    unset($parts['nuevo']);
                }
                if ($lost('repaso') && count($parts) > 1) {
                    unset($parts['repaso']);
                }
            }
            if (isset($parts['nuevo']) && count($parts) > 1 && $explicit && self::withRole($topics, 'nuevo') === []
                && $this->context($userId, $plan, Generator::settings(json_decode((string) $plan['settings'], true) ?: []))['uncovered'] === []) {
                return 'No te quedan temas por ver: añade el que quieras estudiar con «Como nuevo».';
            }
            foreach ((array) ($changes['question_counts'] ?? []) as $t => $n) {
                if (! isset($parts[$t])) {
                    return "El día no tiene nada de tipo {$t}.";
                }
                $parts[$t]['question_count'] = max(5, min(200, (int) $n));
            }
            [$row, $dayTopics] = self::composeDay($parts, $topics);
            if (isset($changes['question_count'])) {
                $row['question_count'] = max(5, min(200, (int) $changes['question_count']));
            }
            // Mover temas a otro día deja este en manos del plan (si no se ha cambiado nada más)
            $row['is_locked'] = $moveTo !== null && array_diff(array_keys($changes), ['move_to', 'move_topic_ids']) === [] ? (int) $day['is_locked'] : 1;
            $fields           = [...$fields, ...$row];

            if ($target !== null) {
                [$row, $moved] = self::composeDay($targetParts, $targetTopics);
                $db->table('study_plan_days')->where('id', $target['id'])->update([...$row, 'is_locked' => 1, 'updated_at' => $now]);
                $this->saveDayTopics($target['id'], $moved);
            }
            $this->saveDayTopics($day['id'], $dayTopics);
        }
        if ($fields !== []) {
            $db->table('study_plan_days')->where('id', $day['id'])->update([...$fields, 'updated_at' => $now]);
        }
        if ($structural) {
            $this->regenerate($userId, "Cambio manual del {$date}" . ($reasons !== [] ? ': ' . implode(', ', $reasons) : ''));
        }

        return $this->day($userId, $date);
    }

    // ── Días con varios tipos ─────────────────────────────────────────────────

    // Lo propio de un tipo dentro de un día. topic_ids: solo en los simulacros de bloque de unos temas sueltos
    private static function newPart(?int $questions = null, array $blockIds = []): array
    {
        return ['block_ids' => $blockIds, 'topic_ids' => [], 'question_count' => $questions, 'test_attempt_id' => null];
    }

    /**
     * Separa un día guardado en sus tipos y los temas que se estudian o se repasan en él.
     *
     * @return array{0: array<string, array>, 1: list<array{topic_id:int, role:string}>}
     */
    private function splitDay(array $day): array
    {
        $topics = $day['topics'];
        $parts  = [$day['type'] => [
            'block_ids' => $day['block_ids'], 'topic_ids' => [], 'question_count' => $day['question_count'], 'test_attempt_id' => $day['test_attempt_id'],
        ]];
        if ($day['type'] === 'simulacro_bloque') {
            $parts['simulacro_bloque']['topic_ids'] = array_column($topics, 'topic_id');
            $topics = [];
        }
        foreach ($day['extras'] as $extra) {
            $parts[$extra['type']] = array_diff_key($extra, ['type' => true]);
        }

        return [self::fitParts($parts, $topics), $topics];
    }

    // Añade los tipos que piden los temas: con alguno nuevo, 'nuevo'; con alguno de repaso, un repaso
    private static function fitParts(array $parts, array $topics): array
    {
        if (self::withRole($topics, 'nuevo') !== []) {
            $parts['nuevo'] ??= self::newPart();
        }
        if (self::withRole($topics, 'repaso') !== [] && array_intersect(self::TOPIC_REVIEW_TYPES, array_keys($parts)) === []) {
            $parts['repaso'] = self::newPart();
        }

        return $parts;
    }

    // Lo contrario de splitDay: columnas del día (sin is_locked) y sus temas
    private static function composeDay(array $parts, array $topics): array
    {
        uksort($parts, static fn ($a, $b) => array_search($a, self::STUDY_TYPES, true) <=> array_search($b, self::STUDY_TYPES, true));
        $type    = (string) array_key_first($parts);
        $main    = $parts[$type];
        $reviews = self::withRole($topics, 'repaso');
        unset($parts[$type]);
        if ($type === 'nuevo' && $reviews !== []) {
            // Se sabe por sus temas
            unset($parts['repaso']);
        }
        if ($type === 'simulacro_bloque') {
            $topics = array_map(static fn ($id) => ['topic_id' => $id, 'role' => 'repaso'], $main['topic_ids']);
        }
        $extras = [];
        foreach ($parts as $t => $part) {
            $extras[] = ['type' => $t] + $part;
        }

        return [[
            'type'            => $type,
            // Los de los temas nuevos salen de ellos
            'block_ids'       => $type !== 'nuevo' && $main['block_ids'] !== [] ? json_encode($main['block_ids']) : null,
            'question_count'  => $main['question_count'] ?? ($type === 'repaso' && $reviews !== [] ? max(10, min(50, 5 * count($reviews))) : null),
            'test_attempt_id' => $main['test_attempt_id'],
            'extras'          => $extras !== [] ? json_encode($extras) : null,
        ], $topics];
    }

    // Temas nuevos vistos antes de una fecha y desde el último repaso (los últimos, si son muchos)
    private function recentTopics(int $planId, string $date): array
    {
        $ids = [];
        foreach (array_reverse($this->loadDays($planId, null, Generator::addDays($date, -1))) as $d) {
            [$parts, $topics] = $this->splitDay($d);
            $ids = [...self::withRole($topics, 'nuevo'), ...$ids];
            if (array_intersect(['repaso', 'repaso_bloque', 'simulacro_bloque'], array_keys($parts)) !== [] || count($ids) >= Generator::MAX_REVIEW_TOPICS) {
                break;
            }
        }

        return array_slice(array_values(array_unique($ids)), -Generator::MAX_REVIEW_TOPICS);
    }

    // Si el test de una actividad extra ya lo cubre el que mezcla los temas del día: sus temas de repaso se ven uno a uno
    private static function coveredByTopics(array $extra, array $topics): bool
    {
        $reviews = array_filter($topics, static fn ($t) => $t['role'] === 'repaso');

        return match ($extra['type']) {
            'repaso'        => $reviews !== [],
            'repaso_bloque' => $extra['block_ids'] === [] ? $reviews !== [] : array_filter($reviews, static fn ($t) => in_array($t['block_id'], $extra['block_ids'], true)) !== [],
            default         => false,
        };
    }

    // Lo que hay que hacer un día (con formato de la API) además de sus temas nuevos o de su tipo principal
    public static function extraActivities(?array $day): array
    {
        return array_values(array_filter($day['activities'] ?? [], static fn ($a) => $a['type'] !== $day['type']));
    }

    // Tests de las actividades extra de un día (no cuentan como el de los temas)
    private static function extraTestIds(array $extras): array
    {
        return array_values(array_filter(array_column($extras, 'test_attempt_id')));
    }

    // Temas de un día con ese papel
    private static function withRole(array $topics, string $role): array
    {
        return array_values(array_map(static fn ($t) => $t['topic_id'], array_filter($topics, static fn ($t) => $t['role'] === $role)));
    }

    // Crea en la app el test que toca ese día y lo enlaza al día. $type: el de cuál de sus actividades (por defecto, la
    // principal o la primera que tenga test)
    public function createDayTest(int $userId, string $date, ?string $type = null): array|string
    {
        $day = $this->day($userId, $date);
        if (is_string($day)) {
            return $day;
        }
        $withTest = array_filter($day['activities'], static fn ($a) => $a['test'] !== null && ($type === null || $a['type'] === $type));
        $activity = reset($withTest);
        if ($activity === false) {
            return 'Ese día no tiene test.';
        }
        $test = $activity['test'];
        // Si ya hay un test del día sin terminar, se reutiliza
        if ($test['test_attempt_id'] !== null) {
            $attempt = db_connect()->table('test_attempts')->where(['id' => $test['test_attempt_id'], 'user_id' => $userId])->get()->getRowArray();
            if ($attempt !== null && $attempt['status'] !== 'completed') {
                return [
                    'test_id'        => (int) $attempt['id'],
                    'question_count' => (int) ($attempt['question_count'] ?? 0),
                    'reused'         => true,
                    'app_url'        => $test['test_url'],
                ];
            }
        }
        $params = $test['params'];
        $mixes  = $activity['type'] === $day['type'] && in_array($day['type'], ['nuevo', ...self::TOPIC_REVIEW_TYPES], true);
        if ($mixes && self::withRole($day['topics'], 'repaso') !== [] && count($params['topic_ids']) > 1) {
            // Viene después del test de cada tema: mejor preguntas que no acaben de salir
            $created = service('dailySession')->createTopicsTest($userId, $this->today(), $params['topic_ids'], $params['question_count']);
            $result  = is_string($created) ? $created : $created + ['app_url' => service('oauth')->frontendUrl() . '/tests?open=' . $created['test_id']];
        } else {
            $result = service('tests')->createPractice($userId, $params);
        }
        if (is_string($result)) {
            return $result;
        }
        $this->linkTest($userId, $date, $result['test_id'], $activity['type']);

        return $result;
    }

    // Guarda qué test es el de ese día del calendario (el de una de sus actividades; por defecto, la principal)
    public function linkTest(int $userId, string $date, int $testId, ?string $type = null): void
    {
        $plan = $this->plan($userId);
        $day  = $plan === null ? null : ($this->loadDays((int) $plan['id'], $date, $date)[$date] ?? null);
        if ($day === null) {
            return;
        }
        $fields = ['test_attempt_id' => $testId];
        if ($type !== null && $type !== $day['type']) {
            $fields = ['extras' => json_encode(array_map(
                static fn ($e) => $e['type'] === $type ? ['test_attempt_id' => $testId] + $e : $e,
                $day['extras'],
            ))];
        }
        db_connect()->table('study_plan_days')->where('id', $day['id'])->update([...$fields, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    // ── Sincronización y regeneración ─────────────────────────────────────────

    // Plan del proceso activo, recalculado en silencio si la fecha del examen ha cambiado o si el progreso
    // real no cuadra con lo planificado (temas atrasados o adelantados)
    public function sync(int $userId): ?array
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return null;
        }
        $reason = $this->driftReason($userId, $plan);
        if ($reason !== null) {
            $this->regenerate($userId, $reason);
            $plan = $this->plan($userId);
        }

        return $plan;
    }

    // Recalcula de hoy en adelante (o de mañana, si hoy ya se ha empezado). No toca el pasado ni los días editados.
    public function regenerate(int $userId, string $reason): array|string
    {
        $plan = $this->plan($userId);
        if ($plan === null) {
            return $this->noPlanMessage($userId);
        }
        $target = $this->targetExam($userId);
        if ($target === null) {
            $this->updatePlan((int) $plan['id'], ['exam_id' => null, 'exam_date' => null, 'last_reason' => 'Falta la fecha de la prueba en Mi proceso']);

            return 'Para generar el calendario, pon la fecha de la prueba en Mi proceso.';
        }

        $db       = db_connect();
        $today    = $this->today();
        $settings = Generator::settings(json_decode((string) $plan['settings'], true) ?: []);
        $ctx      = $this->context($userId, $plan, $settings);
        $days     = $this->loadDays((int) $plan['id']);

        $todayStarted = isset($days[$today]) && $this->dayStarted($days[$today], $ctx['covered']);
        $fillFrom     = $todayStarted ? Generator::addDays($today, 1) : $today;

        // Días fijos: los anteriores a fillFrom y los editados a mano (hasta el examen). Un día cambiado a mano
        // a "nuevo" o "repaso" sin temas solo fija el tipo: el contenido lo pone el plan. Si además tiene otras
        // cosas (repasos, simulacro…), se conservan y el plan solo pone los temas nuevos.
        $fixed  = [];
        $forced = [];
        $kept   = [];
        $taken  = [];
        foreach ($days as $date => $d) {
            if ($date < $plan['start_date'] || $date > $target['exam_date']) {
                continue;
            }
            $extraBlocks = array_merge(...array_column($d['extras'], 'block_ids'));
            if ($date >= $fillFrom && $d['is_locked'] && ($d['type'] === 'nuevo'
                ? self::withRole($d['topics'], 'nuevo') === []
                : $d['type'] === 'repaso' && $d['topics'] === [] && $d['extras'] === [])) {
                $forced[$date] = $d['type'];
                $kept[$date]   = ['review_ids' => self::withRole($d['topics'], 'repaso'), 'block_ids' => $extraBlocks];
                continue;
            }
            if ($date < $fillFrom || $d['is_locked']) {
                $fixed[$date] = [
                    'type'      => $d['type'],
                    'topic_ids' => self::withRole($d['topics'], 'nuevo'),
                    // Temas repasados en un día que también tiene nuevos
                    'review_ids' => $d['type'] === 'nuevo' ? self::withRole($d['topics'], 'repaso') : [],
                    'block_ids' => $d['type'] === 'nuevo' ? $extraBlocks : [...$d['block_ids'], ...$extraBlocks],
                ];
                if ($date >= $today) {
                    array_push($taken, ...$fixed[$date]['topic_ids']);
                }
            }
        }

        $pending = array_values(array_diff($ctx['uncovered'], $taken));
        $exceptions = [];
        foreach ($db->table('study_plan_exceptions')->where('user_id', $userId)->where('date >=', $fillFrom)->get()->getResultArray() as $e) {
            $exceptions[$e['date']] = $e['type'];
        }
        $paces = [];
        foreach ($db->table('study_plan_block_paces')->where('user_id', $userId)->get()->getResultArray() as $p) {
            $paces[(int) $p['category_id']] = ['comfort' => $p['comfort'], 'topics_per_day' => $p['topics_per_day'] !== null ? (int) $p['topics_per_day'] : null];
        }
        $accuracy = [];
        foreach (service('studyInsights')->weakBlocks($userId, 100, 20) as $b) {
            $accuracy[$b['category_id']] = (int) $b['accuracy'];
        }

        $result = (new Generator())->generate([
            'plan_start'          => $plan['start_date'],
            'fill_from'           => $fillFrom,
            'exam_date'           => $target['exam_date'],
            'settings'            => $settings,
            'exam_question_count' => $target['test_question_count'],
            'topics'              => array_values($ctx['topics']),
            'pending_ids'         => $pending,
            'fixed_days'          => $fixed,
            'exceptions'          => $exceptions,
            'forced_slots'        => $forced,
            'forced_kept'         => $kept,
            'paces'               => $paces,
            'accuracy'            => $accuracy,
        ]);

        $now = date('Y-m-d H:i:s');
        $db->transStart();
        $db->table('study_plan_days')->where('plan_id', $plan['id'])->where('date >=', $fillFrom)->where('is_locked', 0)->delete();
        if ($forced !== []) {
            $db->table('study_plan_days')->where('plan_id', $plan['id'])->whereIn('date', array_keys($forced))->delete();
        }
        $db->table('study_plan_days')->where('plan_id', $plan['id'])->where('date >=', $today)->where('date >', $target['exam_date'])->delete();
        $db->table('study_plan_days')->where('plan_id', $plan['id'])->where('date >=', $today)->where('date <', $plan['start_date'])->delete();

        $rows      = [];
        $dayTopics = [];
        foreach ($result['days'] as $date => $d) {
            $role             = $d['type'] === 'nuevo' ? 'nuevo' : 'repaso';
            $dayTopics[$date] = array_map(static fn ($id) => ['topic_id' => $id, 'role' => $role], array_values($d['topic_ids']));
            $content          = [
                'type'           => $d['type'],
                'block_ids'      => $d['block_ids'] !== [] ? json_encode($d['block_ids']) : null,
                'question_count' => $d['question_count'],
                'extras'         => null,
            ];
            // Lo que el día ya tenía además de los temas nuevos que pone el plan (si es que quedan)
            if (isset($forced[$date]) && ($days[$date]['extras'] !== [] || $days[$date]['topics'] !== [])) {
                [$parts, $own] = $this->splitDay($days[$date]);
                if ($d['type'] === 'nuevo') {
                    $dayTopics[$date] = [...$dayTopics[$date], ...array_values(array_filter($own, static fn ($t) => ! in_array($t['topic_id'], $d['topic_ids'], true)))];
                } else {
                    unset($parts['nuevo']);
                    $dayTopics[$date] = $own;
                }
                [$content, $dayTopics[$date]] = self::composeDay($parts, $dayTopics[$date]);
                unset($content['test_attempt_id']);
            }
            $rows[] = [
                'plan_id'        => $plan['id'],
                'date'           => $date,
                ...$content,
                'phase'          => $d['phase'],
                'note'           => isset($forced[$date]) ? $days[$date]['note'] : null,
                'is_locked'      => isset($forced[$date]) ? 1 : 0,
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }
        if ($rows !== []) {
            $db->table('study_plan_days')->insertBatch($rows);
            $ids = [];
            foreach ($db->table('study_plan_days')->select('id, date')->where('plan_id', $plan['id'])->whereIn('date', array_keys($result['days']))->get()->getResultArray() as $r) {
                $ids[$r['date']] = (int) $r['id'];
            }
            $topicRows = [];
            foreach ($dayTopics as $date => $topics) {
                foreach ($topics as $pos => $t) {
                    $topicRows[] = ['day_id' => $ids[$date], 'topic_id' => $t['topic_id'], 'role' => $t['role'], 'position' => $pos];
                }
            }
            foreach (array_chunk($topicRows, 500) as $chunk) {
                $db->table('study_plan_day_topics')->insertBatch($chunk);
            }
        }

        $this->updatePlan((int) $plan['id'], [
            'exam_id'             => $target['exam_id'],
            'exam_date'           => $target['exam_date'],
            'unscheduled'         => json_encode($result['unscheduled']),
            'paces'               => json_encode(array_values($result['paces'])),
            'last_regenerated_at' => $now,
            'last_reason'         => mb_substr($reason, 0, 255),
        ]);
        $db->transComplete();

        return ['regenerated_from' => $fillFrom, 'reason' => $reason, 'warnings' => $result['warnings']];
    }

    // Motivo para recalcular el plan, o null si está al día
    private function driftReason(int $userId, array $plan): ?string
    {
        $target = $this->targetExam($userId);
        if ($target === null) {
            return $plan['exam_date'] !== null ? 'Falta la fecha de la prueba en Mi proceso' : null;
        }
        if ($plan['exam_date'] !== $target['exam_date'] || (int) $plan['exam_id'] !== $target['exam_id']) {
            return $plan['exam_date'] === null
                ? 'Fecha del examen añadida en Mi proceso'
                : "La fecha del examen ha cambiado en Mi proceso ({$target['exam_date']})";
        }
        $today = $this->today();
        if ($today > $plan['exam_date']) {
            return null;
        }

        $settings = Generator::settings(json_decode((string) $plan['settings'], true) ?: []);
        $ctx      = $this->context($userId, $plan, $settings);
        $days     = $this->loadDays((int) $plan['id'], $today);
        if ($days === []) {
            return 'Calendario ampliado hasta el examen';
        }
        $todayStarted = isset($days[$today]) && $this->dayStarted($days[$today], $ctx['covered']);

        $scheduled = json_decode((string) $plan['unscheduled'], true) ?: [];
        $ahead     = [];
        foreach ($days as $date => $d) {
            foreach ($d['topics'] as $t) {
                if ($t['role'] !== 'nuevo') {
                    continue;
                }
                $scheduled[] = $t['topic_id'];
                // Tema ya estudiado en un día futuro que el plan puede mover
                $movable = ! $d['is_locked'] && ($date > $today || ($date === $today && ! $todayStarted));
                if ($movable && isset($ctx['covered'][$t['topic_id']])) {
                    $ahead[] = $t['topic_id'];
                }
            }
        }
        $behind = array_diff($ctx['uncovered'], $scheduled);

        // Calendarios de antes: los repasos de bloque metían todos los temas del bloque en un solo test corto
        foreach ($days as $date => $d) {
            if ($date > $today && $d['type'] === 'repaso_bloque' && ! $d['is_locked'] && count($d['topics']) > Generator::MAX_REVIEW_TOPICS) {
                return 'Repasos de bloque repartidos en varios días';
            }
        }

        if ($behind !== []) {
            return sprintf('Vas con retraso: %d tema(s) reprogramados', count($behind));
        }
        if ($ahead !== []) {
            return sprintf('Vas adelantado: %d tema(s) ya estudiados', count(array_unique($ahead)));
        }

        return null;
    }

    // Hoy ya se ha empezado: no se regenera hasta mañana
    private function dayStarted(array $day, array $covered): bool
    {
        if ($day['manual_status'] !== null || $day['test_attempt_id'] !== null || self::extraTestIds($day['extras']) !== [] || in_array(true, $day['checklist'], true)) {
            return true;
        }
        foreach ($day['topics'] as $t) {
            if (($covered[$t['topic_id']] ?? null) === $day['date']) {
                return true;
            }
        }

        return false;
    }

    // ── Datos ─────────────────────────────────────────────────────────────────

    public function plan(int $userId): ?array
    {
        $process = service('process')->activeProcess($userId);
        if ($process === null) {
            return null;
        }
        $row = db_connect()->table('study_plans')->where('process_id', $process['id'])->get()->getRowArray();

        return $row ?: null;
    }

    // Prueba de la que sale la fecha del plan: la pendiente con fecha (de hoy en adelante) más cercana del
    // proceso activo; a igual fecha, la eliminatoria
    public function targetExam(int $userId): ?array
    {
        $process = service('process')->activeProcess($userId);
        if ($process === null) {
            return null;
        }
        $exams = (new ExamModel())->findForProcess((int) $process['id']);
        $best  = null;
        foreach ($exams as $e) {
            if ($e['status'] !== 'pending' || empty($e['exam_date']) || $e['exam_date'] < $this->today()) {
                continue;
            }
            if ($best === null || $e['exam_date'] < $best['exam_date']
                || ($e['exam_date'] === $best['exam_date'] && (int) $e['is_eliminatory'] > (int) $best['is_eliminatory'])) {
                $best = $e;
            }
        }
        if ($best === null) {
            return null;
        }
        $testExam = in_array($best['type'], ProcessService::TEST_TYPES, true)
            ? $best
            : service('process')->defaultExam($userId, ProcessService::TEST_TYPES);

        return [
            'exam_id'             => (int) $best['id'],
            'name'                => $best['name'],
            'exam_date'           => $best['exam_date'],
            'test_question_count' => isset($testExam['test_question_count']) ? ((int) $testExam['test_question_count'] ?: null) : null,
        ];
    }

    // Temario del plan (temas activos del usuario que siguen entrando en alguna prueba pendiente), por número
    private function scopeTopics(int $userId): array
    {
        $retired = array_flip(service('process')->retiredTopicIds($userId));
        $topics  = [];
        foreach ((new UserTopicModel())->findForUser($userId) as $t) {
            $id = (int) $t['topic_id'];
            if (isset($retired[$id])) {
                continue;
            }
            $topics[$id] = [
                'topic_id' => $id,
                'block_id' => $t['category_id'] !== null ? (int) $t['category_id'] : null,
                'block'    => $t['category'],
                'number'   => (int) $t['topic_number'],
                'title'    => (string) $t['title'],
                'status'   => $t['status'],
            ];
        }
        uasort($topics, static fn ($a, $b) => [$a['number'], $a['topic_id']] <=> [$b['number'], $b['topic_id']]);

        return $topics;
    }

    private function scopeBlocks(int $userId): array
    {
        $blocks = [];
        foreach ($this->scopeTopics($userId) as $t) {
            if ($t['block_id'] !== null) {
                $blocks[$t['block_id']] = $t['block'];
            }
        }

        return $blocks;
    }

    // Temario, temas ya estudiados (topic_id => fecha del primer estudio desde el inicio del plan, o 'antes')
    // y temas pendientes, en orden
    private function context(int $userId, array $plan, array $settings): array
    {
        $topics  = $this->scopeTopics($userId);
        // Empezando de cero cuenta lo estudiado desde que se creó el plan (aunque empiece mañana)
        $since   = $settings['start_from_scratch'] ? min($plan['start_date'] . ' 00:00:00', (string) $plan['created_at']) : '1970-01-01 00:00:00';
        $covered = [];
        if ($topics !== []) {
            $rows = db_connect()->table('topic_reviews')
                ->select('topic_id, MIN(DATE(reviewed_at)) AS first_date')
                ->where('user_id', $userId)
                ->whereIn('source', self::STUDY_SOURCES)
                ->where('reviewed_at >=', $since)
                ->whereIn('topic_id', array_keys($topics))
                ->groupBy('topic_id')
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $covered[(int) $r['topic_id']] = $r['first_date'];
            }
            // Hacer el test del tema nuevo el día que toca también es estudiarlo
            $rows = db_connect()->table('topic_reviews tr')
                ->select('tr.topic_id, MIN(d.date) AS first_date')
                ->join('study_plan_day_topics dt', "dt.topic_id = tr.topic_id AND dt.role = 'nuevo'")
                ->join('study_plan_days d', 'd.id = dt.day_id AND d.date = DATE(tr.reviewed_at)')
                ->where('d.plan_id', $plan['id'])
                ->where('d.type', 'nuevo')
                ->where('tr.user_id', $userId)
                ->where('tr.source', 'test')
                ->groupBy('tr.topic_id')
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $id = (int) $r['topic_id'];
                if (isset($topics[$id])) {
                    $covered[$id] = min($covered[$id] ?? $r['first_date'], $r['first_date']);
                }
            }
        }
        // Sin empezar de cero, lo ya estudiado antes del plan tampoco se repite como nuevo
        if (! $settings['start_from_scratch']) {
            foreach ($topics as $id => $t) {
                if ($t['status'] !== 'not_started' && ! isset($covered[$id])) {
                    $covered[$id] = 'antes';
                }
            }
        }
        $uncovered = array_values(array_filter(array_keys($topics), static fn ($id) => ! isset($covered[$id])));

        return ['topics' => $topics, 'covered' => $covered, 'uncovered' => $uncovered];
    }

    // Días guardados (desde $from) con sus temas → [date => día]
    private function loadDays(int $planId, ?string $from = null, ?string $to = null): array
    {
        $db = db_connect();
        $q  = $db->table('study_plan_days')->where('plan_id', $planId);
        if ($from !== null) {
            $q->where('date >=', $from);
        }
        if ($to !== null) {
            $q->where('date <=', $to);
        }
        $rows = $q->orderBy('date')->get()->getResultArray();
        if ($rows === []) {
            return [];
        }
        $topics = [];
        foreach ($db->table('study_plan_day_topics')->whereIn('day_id', array_column($rows, 'id'))->orderBy('position')->get()->getResultArray() as $t) {
            $topics[(int) $t['day_id']][] = ['topic_id' => (int) $t['topic_id'], 'role' => $t['role']];
        }
        $days = [];
        foreach ($rows as $r) {
            $days[$r['date']] = [
                'id'              => (int) $r['id'],
                'date'            => $r['date'],
                'type'            => $r['type'],
                'phase'           => $r['phase'],
                'block_ids'       => array_map('intval', json_decode((string) $r['block_ids'], true) ?: []),
                'question_count'  => $r['question_count'] !== null ? (int) $r['question_count'] : null,
                'extras'          => json_decode((string) $r['extras'], true) ?: [],
                'manual_status'   => $r['manual_status'],
                'is_locked'       => (bool) $r['is_locked'],
                'checklist'       => json_decode((string) $r['checklist_state'], true) ?: [],
                'test_attempt_id' => $r['test_attempt_id'] !== null ? (int) $r['test_attempt_id'] : null,
                'note'            => $r['note'],
                'topics'          => $topics[(int) $r['id']] ?? [],
            ];
        }

        return $days;
    }

    private function saveDayTopics(int $dayId, array $topics): void
    {
        $db = db_connect();
        $db->table('study_plan_day_topics')->where('day_id', $dayId)->delete();
        $seen = [];
        $rows = [];
        foreach ($topics as $t) {
            if (isset($seen[$t['topic_id']])) {
                continue;
            }
            $seen[$t['topic_id']] = true;
            $rows[] = ['day_id' => $dayId, 'topic_id' => $t['topic_id'], 'role' => $t['role'], 'position' => count($rows)];
        }
        if ($rows !== []) {
            $db->table('study_plan_day_topics')->insertBatch($rows);
        }
    }

    private function updatePlan(int $planId, array $fields): void
    {
        db_connect()->table('study_plans')->where('id', $planId)->update([...$fields, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    // ── Formato ───────────────────────────────────────────────────────────────

    private function formatPlan(int $userId, array $plan): array
    {
        $settings = Generator::settings(json_decode((string) $plan['settings'], true) ?: []);
        $ctx      = $this->context($userId, $plan, $settings);
        $days     = $this->loadDays((int) $plan['id']);
        $today    = $this->today();
        $target   = $this->targetExam($userId);

        $expected   = [];
        $studyTotal = 0;
        $studyPast  = 0;
        $temarioEnd = null;
        foreach ($days as $date => $d) {
            if ($d['type'] === 'nuevo' && $d['topics'] !== []) {
                $temarioEnd = $date;
                if ($date < $today) {
                    foreach (self::withRole($d['topics'], 'nuevo') as $id) {
                        $expected[$id] = true;
                    }
                }
            }
            if (! in_array($d['type'], self::REST_TYPES, true)) {
                $studyTotal++;
                $studyPast += $date < $today ? 1 : 0;
            }
        }
        $statuses = $this->statuses($userId, $plan, $days, $ctx, $plan['start_date'], Generator::addDays($today, -1));
        $studyDone = count(array_filter($statuses, static fn ($s) => $s['status'] === 'done'));

        $coveredInScope = count($ctx['covered']);
        $unscheduled    = json_decode((string) $plan['unscheduled'], true) ?: [];
        $warnings       = [];
        if ($target === null) {
            $warnings[] = 'Pon la fecha de la prueba en Mi proceso para generar el calendario.';
        }
        if ($unscheduled !== []) {
            $warnings[] = sprintf('%d tema(s) no caben antes del examen: añade días de estudio o sube el ritmo de algún bloque.', count($unscheduled));
        }
        $pace = $this->pace($days, $ctx, $today, $plan['exam_date']);
        if ($pace['status'] === 'behind') {
            $warnings[] = sprintf(
                'A tu ritmo real (completas el %d %% de los temas nuevos previstos) te quedarían %d temas sin ver el día del examen.',
                $pace['compliance'],
                $pace['topics_left_at_exam'],
            );
        } elseif ($pace['status'] === 'tight') {
            $warnings[] = sprintf(
                'A tu ritmo real (completas el %d %% de los temas nuevos previstos) acabarías el temario el %s, con menos tiempo para la fase final.',
                $pace['compliance'],
                (new \DateTimeImmutable($pace['projected_end_date']))->format('d/m/Y'),
            );
        }
        $coveredSincePlan = count(array_filter($ctx['covered'], static fn ($d) => $d !== 'antes' && $d < $today));

        return [
            'id'                  => (int) $plan['id'],
            'start_date'          => $plan['start_date'],
            'exam_date'           => $plan['exam_date'],
            'exam'                => $target,
            'settings'            => $settings,
            'last_regenerated_at' => $plan['last_regenerated_at'],
            'last_reason'         => $plan['last_reason'],
            'paces'               => json_decode((string) $plan['paces'], true) ?: [],
            'exceptions'          => $this->exceptions($userId),
            'summary'             => [
                'topics_total'        => count($ctx['topics']),
                'topics_covered'      => $coveredInScope,
                'topics_pending'      => count($ctx['uncovered']),
                'topics_unscheduled'  => count($unscheduled),
                // Temas que el plan esperaba vistos antes de hoy y los que se han visto (positivo = adelantado)
                'expected_by_today'   => count($expected),
                'covered_by_today'    => $coveredSincePlan,
                'delta'               => $coveredSincePlan - count($expected),
                'study_days_total'    => $studyTotal,
                'study_days_past'     => $studyPast,
                'study_days_done'     => $studyDone,
                'temario_end_date'    => $temarioEnd,
                'days_to_exam'        => $plan['exam_date'] !== null ? (int) (new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($plan['exam_date']))->format('%r%a') : null,
            ],
            'pace'                => $pace,
            'warnings'            => $warnings,
        ];
    }

    // Ritmo real frente al previsto: qué parte de los temas nuevos planificados en las últimas semanas se ha visto
    // de verdad (un tema reprogramado varias veces cuenta cada vez) y cuándo se acabaría el temario siguiendo así.
    // status: unknown (aún hay pocos datos) | ok | tight (cabe, pero se come la fase final) | behind (no cabe)
    private function pace(array $days, array $ctx, string $today, ?string $examDate): array
    {
        $from    = Generator::addDays($today, -self::PACE_WINDOW_DAYS);
        $planned = 0;
        $future  = [];
        foreach ($days as $date => $d) {
            $new = $d['type'] === 'nuevo' ? count(self::withRole($d['topics'], 'nuevo')) : 0;
            if ($date < $today) {
                $planned += $date >= $from ? $new : 0;
            } elseif (! in_array($d['type'], self::REST_TYPES, true) && $d['phase'] !== 'taper') {
                $future[$date] = $new;
            }
        }
        $studied = count(array_filter($ctx['covered'], static fn ($d) => $d >= $from && $d < $today));
        $result  = ['status' => 'unknown', 'planned' => $planned, 'studied' => $studied, 'compliance' => null, 'projected_end_date' => null, 'topics_left_at_exam' => null];
        if ($planned < self::PACE_MIN_TOPICS || $examDate === null) {
            return $result;
        }

        $ratio    = min(1.0, $studied / $planned);
        $pending  = (float) count($ctx['uncovered']);
        $newDays  = array_filter($future);
        $planEnd  = array_key_last($newDays);
        // Al acabarse los días de temas nuevos previstos, los que falten irían ocupando la fase final a ese mismo ritmo
        $average  = $newDays === [] ? 1.0 : array_sum($newDays) / count($newDays);
        $end      = $pending > 0 ? null : $today;
        foreach ($future as $date => $new) {
            if ($pending <= 0) {
                break;
            }
            $pending -= ($planEnd === null || $date > $planEnd ? $average : $new) * $ratio;
            if ($pending < 0.5) {
                $pending = 0.0;
                $end     = $date;
            }
        }
        $result['compliance']          = (int) round($ratio * 100);
        $result['projected_end_date']  = $end;
        $result['topics_left_at_exam'] = (int) ceil($pending);
        $result['status']              = match (true) {
            $end === null                                                                     => 'behind',
            $planEnd !== null && $end > Generator::addDays($planEnd, self::PACE_MARGIN_DAYS) => 'tight',
            default                                                                           => 'ok',
        };

        return $result;
    }

    // Días de un rango listos para la API y el MCP
    private function formatDays(int $userId, array $plan, string $from, string $to): array
    {
        $settings = Generator::settings(json_decode((string) $plan['settings'], true) ?: []);
        $ctx      = $this->context($userId, $plan, $settings);
        $days     = $this->loadDays((int) $plan['id'], $from, $to);
        $statuses = $this->statuses($userId, $plan, $days, $ctx, $from, $to);
        $holidays = [];
        foreach (range((int) substr($from, 0, 4), (int) substr($to, 0, 4)) as $year) {
            $holidays += Generator::nationalHolidays($year);
        }
        $exceptions = [];
        foreach (db_connect()->table('study_plan_exceptions')->where('user_id', $userId)->where('date >=', $from)->where('date <=', $to)->get()->getResultArray() as $e) {
            $exceptions[$e['date']] = $e['reason'] ?: ($e['type'] === 'festivo' ? 'Festivo personal' : 'Descanso');
        }
        $examQuestions = $this->targetExam($userId)['test_question_count'] ?? null;
        $frontend      = service('oauth')->frontendUrl();
        $weekdays      = ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
        $blockNames    = $this->scopeBlocks($userId);

        $result = [];
        foreach ($days as $date => $d) {
            $topics = [];
            foreach ($d['topics'] as $t) {
                $info = $ctx['topics'][$t['topic_id']] ?? null;
                if ($info === null) {
                    continue;
                }
                $topics[] = [
                    'topic_id' => $t['topic_id'],
                    'number'   => $info['number'],
                    'title'    => $info['title'],
                    'block_id' => $info['block_id'],
                    'block'    => $info['block'],
                    'role'     => $t['role'],
                    'studied'  => isset($ctx['covered'][$t['topic_id']]),
                ];
            }
            $blockIds = $d['block_ids'];
            if ($blockIds === [] && $d['type'] === 'nuevo') {
                $blockIds = array_values(array_unique(array_filter(array_map(static fn ($t) => $t['block_id'], $topics))));
            }
            $status   = $statuses[$date] ?? ['status' => 'upcoming', 'source' => 'auto', 'tested' => false, 'done' => []];
            $toBlocks = static fn (array $ids): array => array_map(static fn ($id) => ['block_id' => $id, 'name' => $blockNames[$id] ?? null], $ids);
            $withLink = static fn (?array $test, ?int $id): ?array => $test === null ? null : [
                ...$test,
                'test_attempt_id' => $id,
                'test_url'        => $id !== null ? $frontend . '/tests?open=' . $id : null,
            ];
            $test     = $withLink($this->testFor($d, $topics, $examQuestions), $d['test_attempt_id']);
            [$parts]  = $this->splitDay($d);
            $types    = array_keys($parts);
            usort($types, static fn ($a, $b) => array_search($a, self::STUDY_TYPES, true) <=> array_search($b, self::STUDY_TYPES, true));
            $mainLabel = $d['phase'] === 'taper' && $d['type'] === 'repaso' ? 'Repaso ligero' : self::TYPE_LABELS[$d['type']];
            // Lo que hay que hacer: el tipo principal y los demás, cada uno con su test
            $activities = in_array($d['type'], self::REST_TYPES, true) ? [] : [[
                'type' => $d['type'], 'label' => $mainLabel, 'blocks' => $toBlocks($blockIds),
                'question_count' => $d['question_count'] ?? ($test['params']['question_count'] ?? null),
                'done' => $status['done'][$d['type']] ?? false, 'test' => $test,
            ]];
            // Lo que se sabe por la actividad se marca solo; lo marcado a mano manda
            $studied  = $topics !== [] && array_filter($topics, static fn ($t) => ! $t['studied']) === [];
            $checked  = $d['checklist'] + array_filter([
                'estudiado' => $studied,
                'test'      => $status['tested'],
                'simulacro' => $status['tested'],
                'registrar' => $status['tested'],
            ]);

            $checklist = array_map(
                static fn ($item) => ['type' => $d['type'], ...$item, 'done' => (bool) ($checked[$item['key']] ?? false)],
                $this->checklist($d, $topics),
            );
            foreach ($d['extras'] as $extra) {
                $part = [...$d, ...$extra];
                $own  = array_values(array_filter(array_map(static fn ($id) => $ctx['topics'][$id] ?? null, $extra['topic_ids'])));
                // Con temas de repaso en el día, el repaso se hace tema a tema y lo cierra el test que los mezcla
                $covered   = self::coveredByTopics($extra, $topics);
                $extraTest = $covered ? null : $withLink($this->testFor($part, $own, $examQuestions), $extra['test_attempt_id']);
                $done      = $status['done'][$extra['type']] ?? false;

                $activities[] = [
                    'type' => $extra['type'], 'label' => self::TYPE_LABELS[$extra['type']], 'blocks' => $toBlocks($extra['block_ids']),
                    'question_count' => $extraTest === null ? null : $extraTest['params']['question_count'], 'done' => $done, 'test' => $extraTest,
                ];
                foreach ($covered ? [] : $this->checklist($part, $own) as $item) {
                    $key         = $extra['type'] . ':' . $item['key'];
                    $checklist[] = ['type' => $extra['type'], ...$item, 'key' => $key, 'done' => (bool) ($d['checklist'][$key] ?? ($done && in_array($item['key'], ['test', 'simulacro', 'registrar'], true)))];
                }
            }

            $result[] = [
                'date'           => $date,
                'weekday'        => $weekdays[(int) (new \DateTimeImmutable($date))->format('N')],
                // Tipo principal y todos los del día (types), que se pueden mezclar
                'type'           => $d['type'],
                'types'          => $types,
                'label'          => implode(' + ', match (true) {
                    count($types) === 1                                     => [$mainLabel],
                    array_slice($types, 0, 2) === ['nuevo', 'repaso'] => ['Temas nuevos y repaso', ...array_map(static fn ($t) => self::TYPE_LABELS[$t], array_slice($types, 2))],
                    default                                                 => array_map(static fn ($t) => self::TYPE_LABELS[$t], $types),
                }),
                'phase'          => $d['phase'],
                'is_today'       => $date === $this->today(),
                'is_locked'      => $d['is_locked'],
                'status'         => $status['status'],
                'status_source'  => $status['source'],
                'holiday'        => $exceptions[$date] ?? (in_array($d['type'], ['festivo', 'descanso'], true) ? ($holidays[$date] ?? null) : null),
                'topics'         => $topics,
                'blocks'         => $toBlocks($blockIds),
                'activities'     => $activities,
                'question_count' => $d['question_count'] ?? ($test['params']['question_count'] ?? null),
                'checklist'      => $checklist,
                'test'           => $test,
                'note'           => $d['note'],
                'app_url'        => $frontend . '/calendario?date=' . $date,
            ];
        }

        return $result;
    }

    // Estado de cada día: el marcado a mano o el que se deduce de lo que se ha hecho de verdad ese día
    private function statuses(int $userId, array $plan, array $days, array $ctx, string $from, string $to): array
    {
        if ($days === []) {
            return [];
        }
        $db    = db_connect();
        $today = $this->today();

        // Tests corregidos en el rango, con los temas de sus preguntas
        $tests = [];
        $rows  = $db->query(
            "SELECT ta.id, ta.mode, DATE(ta.completed_at) AS d, GROUP_CONCAT(DISTINCT COALESCE(taa.past_topic_id, q.topic_id)) AS topic_ids
             FROM test_attempts ta
             JOIN test_attempt_answers taa ON taa.test_attempt_id = ta.id
             JOIN questions q ON q.id = taa.question_id
             WHERE ta.user_id = ? AND ta.status = 'completed' AND ta.completed_at >= ? AND ta.completed_at <= ?
             GROUP BY ta.id, ta.mode, DATE(ta.completed_at)",
            [$userId, $from . ' 00:00:00', $to . ' 23:59:59'],
        )->getResultArray();
        foreach ($rows as $r) {
            $tests[$r['d']][] = ['id' => (int) $r['id'], 'mode' => $r['mode'], 'topic_ids' => array_map('intval', array_filter(explode(',', (string) $r['topic_ids'])))];
        }
        $linked = array_values(array_filter(array_merge(...array_values(array_map(static fn ($d) => [$d['test_attempt_id'], ...self::extraTestIds($d['extras'])], $days)))));
        // Los enlazados ya corregidos (aunque fuera otro día), con sus temas
        $linkedDone = $linked === [] ? [] : array_map(
            static fn ($ids) => array_map('intval', array_filter(explode(',', (string) $ids))),
            array_column($db->table('test_attempts ta')
                ->select('ta.id, GROUP_CONCAT(DISTINCT COALESCE(taa.past_topic_id, q.topic_id)) AS topic_ids', false)
                ->join('test_attempt_answers taa', 'taa.test_attempt_id = ta.id', 'left')
                ->join('questions q', 'q.id = taa.question_id', 'left')
                ->whereIn('ta.id', $linked)->where('ta.status', 'completed')->groupBy('ta.id')->get()->getResultArray(), 'topic_ids', 'id'),
        );
        $withQuestions = array_flip(array_map('intval', array_column(
            $db->table('questions')->distinct()->select('topic_id')->where('user_id', $userId)->where('topic_id IS NOT NULL', null, false)->get()->getResultArray(),
            'topic_id',
        )));
        $marks = $this->studyMarks($userId, $from, $to);
        $practice = array_flip(array_column($db->query(
            "SELECT DISTINCT DATE(practiced_at) AS d FROM practice_sessions WHERE user_id = ? AND kind = 'caso_practico' AND practiced_at >= ? AND practiced_at <= ?",
            [$userId, $from . ' 00:00:00', $to . ' 23:59:59'],
        )->getResultArray(), 'd'));

        $result = [];
        foreach ($days as $date => $d) {
            if (in_array($d['type'], self::REST_TYPES, true)) {
                $result[$date] = ['status' => $d['type'] === 'examen' ? 'exam' : 'rest', 'source' => 'auto', 'tested' => false, 'done' => []];
                continue;
            }
            $topicIds = array_map(static fn ($t) => $t['topic_id'], $d['topics']);
            // Los tests de las demás actividades no son el de los temas
            $extraIds = self::extraTestIds($d['extras']);
            $own      = array_values(array_filter($tests[$date] ?? [], static fn ($t) => ! in_array($t['id'], $extraIds, true)));
            // Los que pueden salir en el test que mezcla los del día
            $quiz = array_values(array_filter($topicIds, static fn ($id) => isset($ctx['topics'][$id], $withQuestions[$id])));
            $linkedTopics = $linkedDone[$d['test_attempt_id'] ?? 0] ?? null;
            // Test (o práctica) del día ya hecho
            $tested = match (true) {
                $d['type'] === 'caso_practico' => isset($practice[$date]),
                // Tiene que llevar todos los temas, también el enlazado: el día puede haber cambiado después de hacerlo
                $topicIds !== [] && in_array($d['type'], ['nuevo', ...self::TOPIC_REVIEW_TYPES], true) => $quiz !== [] && (
                    ($linkedTopics !== null && array_diff($quiz, $linkedTopics) === [])
                    // Con un solo tema, el test del día es el suyo, que se puede haber dado por hecho
                    || (count($quiz) === 1 && isset($marks[$date][$quiz[0]]))
                    || $this->testMatches($d, $quiz, $own)
                ),
                default => $linkedTopics !== null || $this->testMatches($d, $topicIds, $own),
            };
            // Si además repasa otros temas, hace falta el test que los mezcla
            $done = $d['type'] === 'nuevo'
                ? $topicIds !== [] && array_diff($topicIds, array_keys($ctx['covered'])) === [] && ($tested || self::withRole($d['topics'], 'repaso') === [])
                : $tested;
            $parts = [$d['type'] => $done];
            foreach ($d['extras'] as $extra) {
                $topics = array_map(static fn ($t) => $t + ['block_id' => $ctx['topics'][$t['topic_id']]['block_id'] ?? null], $d['topics']);
                $parts[$extra['type']] = match (true) {
                    self::coveredByTopics($extra, $topics)     => $done,
                    $extra['type'] === 'caso_practico'         => isset($practice[$date]),
                    isset($linkedDone[$extra['test_attempt_id'] ?? 0]) => true,
                    // De un bloque solo vale su propio test: el de los temas del día puede ser del mismo bloque
                    in_array($extra['type'], ['simulacro_parcial', 'repaso_fallos'], true) => $this->testMatches($extra, [], $own),
                    default                                    => false,
                };
            }
            if ($d['manual_status'] !== null) {
                $byHand        = in_array($d['manual_status'], ['done', 'skipped'], true);
                $result[$date] = [
                    'status' => $d['manual_status'], 'source' => 'manual', 'tested' => $tested,
                    'done'   => $byHand ? array_map(static fn () => true, $parts) : $parts,
                ];
                continue;
            }
            $done          = ! in_array(false, $parts, true);
            $result[$date] = [
                'done'   => $parts,
                'status' => $done ? 'done' : ($date < $today ? 'missed' : ($date === $today ? 'pending' : 'upcoming')),
                'source' => 'auto',
                'tested' => $tested,
            ];
        }

        return $result;
    }

    // Temas dados por estudiados sin su test suelto (DailySessionService::markStudied): [fecha => [topic_id => true]]
    public function studyMarks(int $userId, string $from, string $to): array
    {
        $marks = [];
        foreach (db_connect()->table('topic_study_marks')->where('user_id', $userId)->where('date >=', $from)->where('date <=', $to)->get()->getResultArray() as $m) {
            $marks[$m['date']][(int) $m['topic_id']] = true;
        }

        return $marks;
    }

    // Preguntas del test de los temas nuevos de un día
    public static function newTopicQuestions(int $topics): int
    {
        return max(10, min(30, 10 * $topics));
    }

    private function testMatches(array $day, array $topicIds, array $tests): bool
    {
        foreach ($tests as $t) {
            // El repaso mixto de Hoy es aparte del test del día, y los de preguntas elegidas son parciales
            if (in_array($t['mode'], ['daily', TestService::MODE_CUSTOM], true)) {
                continue;
            }
            $ok = match ($day['type']) {
                'simulacro_parcial' => in_array($t['mode'], ['full', 'exam'], true),
                'repaso_fallos'     => in_array($t['mode'], ['failed', 'review'], true),
                // El test del día mezcla sus temas: tiene que llevarlos todos
                'nuevo', 'repaso', 'repaso_bloque' => ($topicIds !== [] || $day['type'] !== 'nuevo') && array_diff($topicIds, $t['topic_ids']) === [],
                default             => $topicIds === [] || array_intersect($topicIds, $t['topic_ids']) !== [],
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    // Test que toca ese día: parámetros para TestService::createPractice y para create_practice_test del MCP
    private function testFor(array $day, array $topics, ?int $examQuestions): ?array
    {
        $topicIds = array_map(static fn ($t) => $t['topic_id'], $topics);
        $count    = $day['question_count'];
        $params   = match ($day['type']) {
            'nuevo'             => $topicIds === [] ? null : ['mode' => 'topics', 'topic_ids' => $topicIds, 'question_count' => self::newTopicQuestions(count($topicIds)), 'balanced' => true],
            'repaso'            => $topicIds === []
                ? ['mode' => 'review', 'question_count' => $count ?? 20]
                : ['mode' => 'topics', 'topic_ids' => $topicIds, 'question_count' => $count ?? 20, 'balanced' => true],
            // El repaso de bloque es de unos temas del bloque; el simulacro, del bloque entero
            'repaso_bloque', 'simulacro_bloque' => $day['block_ids'] !== [] && ($day['type'] === 'simulacro_bloque' || $topicIds === [])
                ? ['mode' => 'topics', 'block_ids' => $day['block_ids'], 'question_count' => $count ?? 30, 'balanced' => true]
                : ($topicIds === [] ? null : ['mode' => 'topics', 'topic_ids' => $topicIds, 'question_count' => $count ?? 30, 'balanced' => true]),
            'simulacro_parcial' => ['mode' => 'full', 'question_count' => $count ?? ($examQuestions ?: 60)],
            'repaso_fallos'     => ['mode' => 'failed', 'question_count' => $count ?? 30, 'include_learning' => true],
            default             => null,
        };
        if ($params === null) {
            return null;
        }
        $params += ['topic_ids' => [], 'block_ids' => []];
        // Al menos una pregunta por tema: el test solo completa el día si los lleva todos
        $params['question_count'] = max($params['question_count'], count($params['topic_ids']));

        return [
            'params'                    => $params,
            // Argumentos equivalentes para la herramienta create_practice_test del MCP
            'create_practice_test_args' => array_filter([
                'topic_ids'      => $params['topic_ids'] ?: null,
                'block_ids'      => $params['block_ids'] ?: null,
                'question_count' => $params['question_count'],
                'only_failed'    => in_array($params['mode'], ['failed', 'review'], true) ? true : null,
                'balanced'       => ($params['balanced'] ?? false) ? true : null,
            ], static fn ($v) => $v !== null),
        ];
    }

    // Sub-tareas del día
    private function checklist(array $day, array $topics): array
    {
        $mixed = $day['type'] === 'nuevo' && self::withRole($topics, 'repaso') !== [];
        $n     = $mixed ? count(self::withRole($topics, 'nuevo')) : count($topics);
        $temas = $n === 1 ? 'del tema' : 'de los temas';

        return match ($day['type']) {
            'nuevo' => [
                ['key' => 'lectura', 'label' => "Lectura del resumen {$temas}"],
                ['key' => 'esquema', 'label' => 'Esquema propio'],
                ['key' => 'datos', 'label' => 'Memorizar los datos duros (artículos, plazos, cifras, fechas)'],
                ['key' => 'estudiado', 'label' => 'Tema estudiado (se marca solo al puntuarlo o hacer su test)'],
                ...($mixed ? [['key' => 'repaso', 'label' => 'Releer los apuntes de cada tema de repaso y hacer su test']] : []),
                ['key' => 'test', 'label' => $mixed ? 'Test final con todos los temas del día' : "Test {$temas} en OpoTime"],
            ],
            'repaso' => $day['phase'] === 'taper'
                ? [
                    ['key' => 'esquemas', 'label' => 'Repaso ligero de esquemas y datos clave'],
                    ['key' => 'test', 'label' => 'Test corto de repaso (sin agobios)'],
                    ['key' => 'logistica', 'label' => 'Preparar documentación y logística del examen'],
                ]
                : [
                    ['key' => 'esquemas', 'label' => 'Releer los apuntes de cada tema y hacer su test'],
                    ['key' => 'test', 'label' => 'Test final con todos los temas de la semana'],
                    ['key' => 'fallos', 'label' => 'Revisar los fallos y pasarlos a los apuntes'],
                ],
            'simulacro_bloque' => [
                ['key' => 'simulacro', 'label' => 'Simulacro del bloque en condiciones de examen'],
                ['key' => 'correccion', 'label' => 'Revisar cada fallo y su explicación'],
                ['key' => 'apuntes', 'label' => 'Llevar los fallos a los apuntes y anotar los temas flojos'],
            ],
            'repaso_bloque' => [
                ['key' => 'esquemas', 'label' => $topics === [] ? 'Releer los apuntes del bloque' : 'Releer los apuntes de cada tema y hacer su test'],
                ['key' => 'test', 'label' => $topics === [] ? 'Test de repaso del bloque' : 'Test final con todos los temas del repaso'],
                ['key' => 'fallos', 'label' => 'Repasar los fallos del bloque'],
            ],
            'simulacro_parcial' => [
                ['key' => 'simulacro', 'label' => 'Simulacro mixto con el tiempo del examen'],
                ['key' => 'correccion', 'label' => 'Corregir y revisar cada fallo'],
                ['key' => 'flojos', 'label' => 'Anotar los temas flojos para los próximos repasos'],
            ],
            'repaso_fallos' => [
                ['key' => 'test', 'label' => 'Test de las preguntas falladas'],
                ['key' => 'explicaciones', 'label' => 'Leer la explicación de cada fallo'],
                ['key' => 'apuntes', 'label' => 'Pasar a los apuntes lo que se sigue fallando'],
            ],
            'caso_practico' => [
                ['key' => 'resolver', 'label' => 'Resolver un supuesto práctico con tiempo'],
                ['key' => 'comparar', 'label' => 'Comparar con la solución o los criterios de corrección'],
                ['key' => 'registrar', 'label' => 'Registrar la práctica en OpoTime'],
            ],
            'examen' => [
                ['key' => 'documentacion', 'label' => 'DNI, citación y material permitido'],
                ['key' => 'llegada', 'label' => 'Llegar con tiempo'],
            ],
            default => [],
        };
    }

    private function noPlanMessage(int $userId): string
    {
        return service('process')->activeProcess($userId) === null
            ? 'No tienes un proceso de oposición activo.'
            : 'Todavía no hay calendario de estudio. Créalo desde la página Calendario de la app.';
    }

    private static function validDate(string $date): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $d !== false && $d->format('Y-m-d') === $date;
    }
}
