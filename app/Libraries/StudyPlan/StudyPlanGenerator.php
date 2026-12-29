<?php

declare(strict_types=1);

namespace App\Libraries\StudyPlan;

// Generador del calendario de estudio. Es puro (no toca la base de datos): recibe el temario, el progreso
// y los días que no se pueden tocar (pasados, editados a mano) y devuelve los días a generar.
//
// Fase "temario": los días 'nuevo' del patrón semanal reparten los temas pendientes por orden, N por día
// según el ritmo de su bloque (sin mezclar bloques en un día). Los días 'repaso' repasan los temas vistos
// desde el repaso anterior, o hacen un simulacro del bloque si se ha terminado uno.
// Fase "consolidación" (al agotarse los temas): repaso rotatorio por bloques, repaso de fallos, caso
// práctico y simulacros parciales de tamaño creciente. Taper: los últimos días antes del examen, solo
// repaso ligero y descanso.
class StudyPlanGenerator
{
    public const DEFAULT_SETTINGS = [
        // ISO-8601: 1 = lunes … 7 = domingo → nuevo | repaso | descanso
        'weekly_pattern'         => ['1' => 'nuevo', '2' => 'nuevo', '3' => 'nuevo', '4' => 'nuevo', '5' => 'nuevo', '6' => 'repaso', '7' => 'descanso'],
        // Días antes del examen sin contenido nuevo (el último, descanso)
        'taper_days'             => 3,
        // Tamaño de los simulacros parciales de la fase final (sim_max null = preguntas del examen real o 100)
        'sim_min'                => 40,
        'sim_max'                => null,
        'national_holidays'      => true,
        'case_practice_per_week' => 1,
        // true: todos los temas cuentan como nuevos aunque ya se hubieran estudiado antes del plan
        'start_from_scratch'     => false,
        // Parte de los días de estudio que se intenta reservar para la fase final
        'consolidation_share'    => 0.2,
    ];

    public const PATTERN_TYPES = ['nuevo', 'repaso', 'descanso'];

    // Temas nuevos por día según lo cómodo que se siente el opositor con el bloque
    public const COMFORT_PACE = ['comodo' => 2, 'normal' => 1, 'dificil' => 1];

    // Con ritmo automático, el % de aciertos en tests del bloque decide si es cómodo o difícil
    public const AUTO_COMFORT_HIGH = 75;
    public const AUTO_COMFORT_LOW  = 50;

    public const MAX_AUTO_PACE = 2;

    // Un repaso de bloque lleva como mucho estos temas, para que el test tenga al menos 3 preguntas de cada uno
    // (el mínimo que actualiza su repaso). Los bloques grandes se reparten en varios días.
    public const MAX_REVIEW_TOPICS      = 10;
    public const MIN_QUESTIONS_PER_TOPIC = 3;

    // Tipos de día que cuentan como repaso: vacían la lista de temas pendientes de repasar
    private const REVIEW_TYPES = ['repaso', 'simulacro_bloque', 'repaso_bloque', 'simulacro_parcial', 'repaso_fallos'];

    /**
     * @param array $input {
     *   plan_start: Y-m-d, fill_from: Y-m-d (primer día que se puede generar), exam_date: Y-m-d,
     *   settings: array, exam_question_count: ?int,
     *   topics: list<{topic_id:int, block_id:?int, block:?string, number:int, title:string}> (temario, por orden),
     *   pending_ids: list<int> (temas por ver que no están en días fijos),
     *   fixed_days: array<date, {type:string, topic_ids:list<int>, block_ids:list<int>}> (no se tocan),
     *   exceptions: array<date, 'festivo'|'descanso'>,
     *   forced_slots: array<date, 'nuevo'|'repaso'> (días cambiados a mano cuyo contenido decide el plan),
     *   forced_kept: array<date, {review_ids:list<int>, block_ids:list<int>}> (lo que además se repasa en esos días),
     *   paces: array<block_id, {comfort:string, topics_per_day:?int}>,
     *   accuracy: array<block_id, int> (% de aciertos en tests, solo bloques con datos suficientes),
     * }
     * @return array{days: array<string, array>, paces: array<int, array>, unscheduled: list<int>, warnings: list<string>}
     */
    public function generate(array $input): array
    {
        $settings = self::settings($input['settings'] ?? []);
        $start    = (string) $input['plan_start'];
        $fillFrom = max($start, (string) $input['fill_from']);
        $examDate = (string) $input['exam_date'];
        $fixed    = $input['fixed_days'] ?? [];
        $warnings = [];

        // Bloques del temario, en el orden en que aparecen
        $topicsById  = [];
        $blockTopics = [];
        $blockNames  = [];
        foreach ($input['topics'] as $t) {
            $key                 = (int) ($t['block_id'] ?? 0);
            $topicsById[(int) $t['topic_id']] = $t + ['block_key' => $key];
            $blockTopics[$key][] = (int) $t['topic_id'];
            $blockNames[$key]    = $t['block'] ?? null;
        }

        $pending = array_values(array_filter(
            array_map('intval', $input['pending_ids'] ?? []),
            static fn (int $id) => isset($topicsById[$id]),
        ));

        // ── 1. Hueco de cada fecha (sin contenido aún) ────────────────────────
        $slots = [];
        if ($examDate >= $fillFrom) {
            $taperFrom = self::addDays($examDate, -max(0, (int) $settings['taper_days']));
            for ($d = $fillFrom; $d <= $examDate; $d = self::addDays($d, 1)) {
                if (isset($fixed[$d])) {
                    continue;
                }
                $slots[$d] = $d !== $examDate && isset($input['forced_slots'][$d])
                    ? $input['forced_slots'][$d]
                    : $this->slotFor($d, $examDate, $taperFrom, $settings, $input['exceptions'] ?? []);
            }
        } else {
            $warnings[] = 'La fecha del examen ya ha pasado: no hay días que planificar.';
        }

        $newSlots = array_keys(array_filter($slots, static fn ($s) => $s === 'nuevo'));

        // ── 2. Ritmo de cada bloque y ajuste para que quepa el temario ─────────
        $pendingByBlock = [];
        foreach ($pending as $id) {
            $pendingByBlock[$topicsById[$id]['block_key']][] = $id;
        }
        $paces = $this->paces($blockTopics, $blockNames, $topicsById, $pendingByBlock, $input['paces'] ?? [], $input['accuracy'] ?? [], count($newSlots), (float) $settings['consolidation_share']);

        // ── 3. Temas nuevos en los huecos 'nuevo', por orden y sin mezclar bloques ──
        $days  = [];
        $queue = $pending;
        foreach ($newSlots as $date) {
            if ($queue === []) {
                break;
            }
            $block = $topicsById[$queue[0]]['block_key'];
            $take  = [];
            while ($queue !== [] && count($take) < $paces[$block]['topics_per_day'] && $topicsById[$queue[0]]['block_key'] === $block) {
                $take[] = array_shift($queue);
            }
            $days[$date] = ['type' => 'nuevo', 'phase' => 'temario', 'topic_ids' => $take, 'block_ids' => [$block ?: null]];
        }
        $unscheduled = $queue;
        if ($unscheduled !== []) {
            $warnings[] = sprintf('No caben %d temas antes del examen ni subiendo el ritmo: revisa el patrón semanal o los descansos.', count($unscheduled));
        }

        // Último día de temas nuevos (de los generados o de los fijos) y último día de cada bloque
        $lastNewDate   = null;
        $blockLastDate = [];
        $allNew        = [];
        foreach ($fixed as $date => $f) {
            if ($f['type'] === 'nuevo' && $f['topic_ids'] !== []) {
                $allNew[$date] = $f['topic_ids'];
            }
        }
        foreach ($days as $date => $day) {
            $allNew[$date] = $day['topic_ids'];
        }
        ksort($allNew);
        foreach ($allNew as $date => $ids) {
            $lastNewDate = $date;
            foreach ($ids as $id) {
                if (isset($topicsById[$id])) {
                    $blockLastDate[$topicsById[$id]['block_key']] = $date;
                }
            }
        }
        // Un bloque solo "se completa" en el plan si todos sus temas pendientes se ven dentro del plan
        foreach ($unscheduled as $id) {
            unset($blockLastDate[$topicsById[$id]['block_key']]);
        }

        // ── 4. Repasos, simulacros, consolidación y taper, recorriendo el calendario en orden ──
        $allDates = array_unique([...array_keys($fixed), ...array_keys($slots)]);
        sort($allDates);

        $buffer      = [];  // temas nuevos vistos desde el último repaso
        $completed   = [];  // bloques terminados desde el último repaso
        $blockOrder  = array_values(array_filter(array_keys($blockTopics), static fn ($k) => $k !== 0));
        if ($blockOrder === [] && isset($blockTopics[0])) {
            $blockOrder = [0];
        }
        $rotation    = 0;
        $reviewParts = $this->reviewParts($blockOrder, $blockTopics);
        $weekSlots   = $this->consolidationWeekSlots($slots, $lastNewDate, (int) $settings['case_practice_per_week']);
        $weekIndex   = [];

        foreach ($allDates as $date) {
            // Días fijos: solo actualizan el estado de los repasos
            if (isset($fixed[$date])) {
                $f = $fixed[$date];
                if ($f['type'] === 'nuevo') {
                    $buffer = array_values(array_diff($buffer, $f['review_ids'] ?? [], $this->topicsOf($f['block_ids'], $blockTopics)));
                    array_push($buffer, ...$f['topic_ids']);
                } elseif (in_array($f['type'], self::REVIEW_TYPES, true)) {
                    $buffer = [];
                    $completed = array_values(array_diff($completed, $f['block_ids']));
                }
                $this->markCompleted($date, $blockLastDate, $completed);
                if ($f['type'] === 'nuevo') {
                    // Ese mismo día ya hay un simulacro o repaso de esos bloques
                    $completed = array_values(array_diff($completed, $f['block_ids']));
                }
                continue;
            }

            $slot    = $slots[$date];
            $inFinal = $lastNewDate === null || $date > $lastNewDate;

            if (isset($days[$date])) {
                $kept   = $input['forced_kept'][$date] ?? ['review_ids' => [], 'block_ids' => []];
                $buffer = array_values(array_diff($buffer, $kept['review_ids'], $this->topicsOf($kept['block_ids'], $blockTopics)));
                array_push($buffer, ...$days[$date]['topic_ids']);
                $this->markCompleted($date, $blockLastDate, $completed);
                $completed = array_values(array_diff($completed, $kept['block_ids']));
                continue;
            }

            $this->markCompleted($date, $blockLastDate, $completed);

            if (in_array($slot, ['examen', 'festivo', 'descanso'], true)) {
                $days[$date] = ['type' => $slot, 'phase' => $this->phase($date, $lastNewDate, $examDate, $settings), 'topic_ids' => [], 'block_ids' => []];
                continue;
            }

            if ($slot === 'taper') {
                $days[$date] = ['type' => 'repaso', 'phase' => 'taper', 'topic_ids' => [], 'block_ids' => [], 'question_count' => 20];
                continue;
            }

            // Hueco de repaso con temas recientes sin repasar (también el primero de la fase final)
            if ($slot === 'repaso' && ($completed !== [] || $buffer !== [])) {
                $phase = 'temario';
                if ($completed !== []) {
                    $ids = array_merge(...array_map(static fn ($b) => $blockTopics[$b] ?? [], $completed));
                    $days[$date] = [
                        'type' => 'simulacro_bloque', 'phase' => $phase, 'topic_ids' => $ids, 'block_ids' => $completed,
                        'question_count' => max(self::clamp(5 * count($ids), 30, 100), min(200, self::MIN_QUESTIONS_PER_TOPIC * count($ids))),
                    ];
                    // Los temas recientes de otros bloques se repasan en el siguiente repaso
                    $buffer    = array_values(array_diff($buffer, $ids));
                    $completed = [];
                } else {
                    $days[$date] = [
                        'type' => 'repaso', 'phase' => $phase, 'topic_ids' => $buffer, 'block_ids' => [],
                        'question_count' => self::clamp(5 * count($buffer), 10, 50),
                    ];
                    $buffer = [];
                }
                continue;
            }

            if (! $inFinal) {
                // Hueco 'nuevo' sin temas (solo pasa si el resto está en días fijos) o repaso sin nada que repasar
                $days[$date] = ['type' => 'repaso_fallos', 'phase' => 'temario', 'topic_ids' => [], 'block_ids' => [], 'question_count' => 30];
                continue;
            }

            // Fase final
            if ($slot === 'repaso') {
                $days[$date] = ['type' => 'simulacro_parcial', 'phase' => 'consolidacion', 'topic_ids' => [], 'block_ids' => []];
                continue;
            }

            $week = self::weekKey($date);
            $i    = $weekIndex[$week] = ($weekIndex[$week] ?? -1) + 1;
            $type = $weekSlots[$week][$i] ?? 'repaso_bloque';
            if ($type === 'repaso_bloque' && $reviewParts !== []) {
                [$block, $ids] = $reviewParts[$rotation++ % count($reviewParts)];
                $days[$date] = [
                    'type' => 'repaso_bloque', 'phase' => 'consolidacion', 'topic_ids' => $ids,
                    'block_ids' => [$block ?: null], 'question_count' => max(20, self::MIN_QUESTIONS_PER_TOPIC * count($ids)),
                ];
            } elseif ($type === 'caso_practico') {
                $days[$date] = ['type' => 'caso_practico', 'phase' => 'consolidacion', 'topic_ids' => [], 'block_ids' => []];
            } else {
                $days[$date] = ['type' => 'repaso_fallos', 'phase' => 'consolidacion', 'topic_ids' => [], 'block_ids' => [], 'question_count' => 30];
            }
        }

        // Simulacros parciales de tamaño creciente hasta el examen
        $simMax   = (int) ($settings['sim_max'] ?: ($input['exam_question_count'] ?? 0) ?: 100);
        $simMin   = min((int) $settings['sim_min'], $simMax);
        $partials = array_keys(array_filter($days, static fn ($d) => $d['type'] === 'simulacro_parcial'));
        $n        = count($partials);
        foreach ($partials as $i => $date) {
            $size = $n > 1 ? $simMin + ($simMax - $simMin) * $i / ($n - 1) : $simMin;
            $days[$date]['question_count'] = max(5, (int) (round($size / 5) * 5));
        }

        ksort($days);
        foreach ($days as &$day) {
            $day['block_ids'] = array_values(array_filter($day['block_ids'], static fn ($b) => $b !== null && $b !== 0));
            $day += ['question_count' => null];
        }
        unset($day);

        return ['days' => $days, 'paces' => $paces, 'unscheduled' => $unscheduled, 'warnings' => $warnings];
    }

    // Ajustes con los valores por defecto para los que falten, normalizados
    public static function settings(array $settings): array
    {
        $s = array_replace(self::DEFAULT_SETTINGS, array_intersect_key($settings, self::DEFAULT_SETTINGS));

        $pattern = [];
        foreach (range(1, 7) as $wd) {
            $value          = (string) (($s['weekly_pattern'] ?? [])[(string) $wd] ?? ($s['weekly_pattern'] ?? [])[$wd] ?? self::DEFAULT_SETTINGS['weekly_pattern'][(string) $wd]);
            $pattern[(string) $wd] = in_array($value, self::PATTERN_TYPES, true) ? $value : 'descanso';
        }
        $s['weekly_pattern']         = $pattern;
        $s['taper_days']             = self::clamp((int) $s['taper_days'], 0, 14);
        $s['sim_min']                = self::clamp((int) $s['sim_min'], 5, 200);
        $s['sim_max']                = $s['sim_max'] === null || $s['sim_max'] === '' ? null : self::clamp((int) $s['sim_max'], 5, 200);
        $s['national_holidays']      = (bool) $s['national_holidays'];
        $s['case_practice_per_week'] = self::clamp((int) $s['case_practice_per_week'], 0, 3);
        $s['start_from_scratch']     = (bool) $s['start_from_scratch'];
        $s['consolidation_share']    = max(0.0, min(0.5, (float) $s['consolidation_share']));

        return $s;
    }

    // Festivos nacionales de España (fijos + Viernes Santo) de un año → [Y-m-d => nombre]
    public static function nationalHolidays(int $year): array
    {
        $fixed = [
            '01-01' => 'Año Nuevo', '01-06' => 'Epifanía del Señor', '05-01' => 'Fiesta del Trabajo',
            '08-15' => 'Asunción de la Virgen', '10-12' => 'Fiesta Nacional de España', '11-01' => 'Todos los Santos',
            '12-06' => 'Día de la Constitución', '12-08' => 'Inmaculada Concepción', '12-25' => 'Navidad',
        ];
        $days = [];
        foreach ($fixed as $md => $name) {
            $days["{$year}-{$md}"] = $name;
        }
        $days[self::addDays(self::easter($year), -2)] = 'Viernes Santo';
        ksort($days);

        return $days;
    }

    // Domingo de Pascua (algoritmo anónimo gregoriano), sin depender de la extensión calendar
    public static function easter(int $year): string
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day   = (($h + $l - 7 * $m + 114) % 31) + 1;

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    public static function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    public static function weekKey(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('o-W');
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    // Qué toca en una fecha antes de repartir el contenido
    private function slotFor(string $date, string $examDate, string $taperFrom, array $settings, array $exceptions): string
    {
        if ($date === $examDate) {
            return 'examen';
        }
        if (isset($exceptions[$date])) {
            return $exceptions[$date] === 'festivo' ? 'festivo' : 'descanso';
        }
        if ($settings['national_holidays'] && isset(self::nationalHolidays((int) substr($date, 0, 4))[$date])) {
            return 'festivo';
        }
        $pattern = $settings['weekly_pattern'][(new \DateTimeImmutable($date))->format('N')];
        if ($date >= $taperFrom && $settings['taper_days'] > 0) {
            // El día antes del examen y los de descanso del patrón, descanso; el resto, repaso ligero
            return $date === self::addDays($examDate, -1) || $pattern === 'descanso' ? 'descanso' : 'taper';
        }

        return $pattern;
    }

    private function phase(string $date, ?string $lastNewDate, string $examDate, array $settings): string
    {
        if ($settings['taper_days'] > 0 && $date >= self::addDays($examDate, -$settings['taper_days'])) {
            return 'taper';
        }

        return $lastNewDate !== null && $date <= $lastNewDate ? 'temario' : 'consolidacion';
    }

    // Bloques partidos en repasos de tamaño parecido, alternando bloques: [[bloque, temas], ...]
    private function reviewParts(array $blockOrder, array $blockTopics): array
    {
        $queues = [];
        foreach ($blockOrder as $block) {
            $ids = $blockTopics[$block] ?? [];
            if ($ids !== []) {
                $queues[$block] = array_chunk($ids, (int) ceil(count($ids) / ceil(count($ids) / self::MAX_REVIEW_TOPICS)));
            }
        }
        $parts = [];
        while ($queues !== []) {
            foreach (array_keys($queues) as $block) {
                $parts[] = [$block, array_shift($queues[$block])];
                if ($queues[$block] === []) {
                    unset($queues[$block]);
                }
            }
        }

        return $parts;
    }

    // Temas de unos bloques
    private function topicsOf(array $blocks, array $blockTopics): array
    {
        return array_merge(...array_map(static fn ($b) => $blockTopics[$b] ?? [], $blocks));
    }

    private function markCompleted(string $date, array $blockLastDate, array &$completed): void
    {
        foreach ($blockLastDate as $block => $last) {
            if ($last === $date && ! in_array($block, $completed, true)) {
                $completed[] = $block;
            }
        }
    }

    // Tipo de cada hueco 'nuevo' de la fase final, por semana: repaso por bloques, un repaso de fallos y
    // los casos prácticos de la semana (aunque la semana tenga pocos días de estudio)
    private function consolidationWeekSlots(array $slots, ?string $lastNewDate, int $cases): array
    {
        $perWeek = [];
        foreach ($slots as $date => $slot) {
            if ($slot === 'nuevo' && ($lastNewDate === null || $date > $lastNewDate)) {
                $perWeek[self::weekKey($date)] = ($perWeek[self::weekKey($date)] ?? 0) + 1;
            }
        }

        $result = [];
        foreach ($perWeek as $week => $n) {
            $types = array_slice(['repaso_bloque', 'repaso_fallos', 'repaso_bloque', 'caso_practico', 'repaso_bloque', 'caso_practico', 'repaso_bloque'], 0, $n);
            // Casos prácticos: los que pida el ajuste, colocados al final de la semana si no han entrado
            $have = count(array_keys($types, 'caso_practico', true));
            for ($i = count($types) - 1; $have < $cases && $i >= 1; $i--) {
                if ($types[$i] !== 'caso_practico') {
                    $types[$i] = 'caso_practico';
                    $have++;
                }
            }
            for ($i = count($types) - 1; $have > $cases && $i >= 0; $i--) {
                if ($types[$i] === 'caso_practico') {
                    $types[$i] = 'repaso_bloque';
                    $have--;
                }
            }
            $result[$week] = $types;
        }

        return $result;
    }

    // Ritmo de cada bloque: el fijado a mano, el de su "comodidad" o, en automático, el que dicen sus tests.
    // Si con ese ritmo el temario no cabe dejando la reserva de la fase final, se sube a 2 temas/día
    // primero en los bloques automáticos y más ligeros (epígrafes más cortos), nunca en los marcados "se me da mal".
    private function paces(array $blockTopics, array $blockNames, array $topicsById, array $pendingByBlock, array $userPaces, array $accuracy, int $slots, float $share): array
    {
        $paces = [];
        foreach ($blockTopics as $block => $ids) {
            $user    = $userPaces[$block] ?? [];
            $comfort = (string) ($user['comfort'] ?? 'auto');
            $manual  = isset($user['topics_per_day']) && $user['topics_per_day'] !== null ? self::clamp((int) $user['topics_per_day'], 1, 3) : null;
            $effective = $comfort;
            $source    = 'usuario';
            if ($comfort === 'auto' || ! isset(self::COMFORT_PACE[$comfort])) {
                $comfort = 'auto';
                $acc     = $accuracy[$block] ?? null;
                $effective = $acc === null ? 'normal' : ($acc >= self::AUTO_COMFORT_HIGH ? 'comodo' : ($acc < self::AUTO_COMFORT_LOW ? 'dificil' : 'normal'));
                $source    = $acc === null ? 'auto' : 'tests';
            }
            $titleLength = array_sum(array_map(static fn ($id) => mb_strlen((string) $topicsById[$id]['title']), $ids)) / max(1, count($ids));
            $paces[$block] = [
                'block_id'       => $block ?: null,
                'block'          => $blockNames[$block] ?? null,
                'comfort'        => $comfort,
                'effective_comfort' => $effective,
                'topics_per_day' => $manual ?? self::COMFORT_PACE[$effective],
                'manual_pace'    => $manual,
                'source'         => $manual !== null ? 'manual' : $source,
                'accuracy'       => $accuracy[$block] ?? null,
                'pending'        => count($pendingByBlock[$block] ?? []),
                'total'          => count($ids),
                'adjusted'       => false,
                'title_length'   => $titleLength,
            ];
        }

        $needed = static function (array $paces) use ($pendingByBlock): int {
            $n = 0;
            foreach ($pendingByBlock as $block => $ids) {
                $n += (int) ceil(count($ids) / max(1, $paces[$block]['topics_per_day']));
            }

            return $n;
        };

        // Orden en el que se sube el ritmo: automáticos antes que los "normal" del usuario; los difíciles
        // de los tests al final; dentro, los de epígrafes más cortos (más ligeros) primero
        $rank = static fn (array $p) => match (true) {
            $p['comfort'] === 'auto' && $p['effective_comfort'] !== 'dificil' => 0,
            $p['comfort'] === 'normal'                                       => 1,
            $p['comfort'] === 'auto'                                         => 2,
            default                                                          => 9,
        };
        $candidates = array_keys(array_filter($paces, static fn ($p) => $p['manual_pace'] === null
            && $p['topics_per_day'] < self::MAX_AUTO_PACE && $p['comfort'] !== 'dificil' && $p['pending'] > 0));
        usort($candidates, static fn ($a, $b) => [$rank($paces[$a]), $paces[$a]['title_length']] <=> [$rank($paces[$b]), $paces[$b]['title_length']]);

        foreach ([(int) floor($slots * (1 - $share)), $slots] as $capacity) {
            foreach ($candidates as $block) {
                if ($needed($paces) <= $capacity) {
                    break 2;
                }
                if ($paces[$block]['topics_per_day'] < self::MAX_AUTO_PACE) {
                    $paces[$block]['topics_per_day'] = self::MAX_AUTO_PACE;
                    $paces[$block]['adjusted']       = true;
                }
            }
        }

        foreach ($paces as &$p) {
            unset($p['title_length']);
        }

        return $paces;
    }
}
