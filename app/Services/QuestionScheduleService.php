<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\StudyPlan\StudyPlanGenerator as Dates;

// Repetición espaciada de las preguntas falladas. Al fallar (o dejar en blanco) una pregunta, vuelve a tocar
// a los 1, 3, 7 y 21 días, siempre que se vaya acertando; otro fallo la devuelve al principio. Tras acertarla
// en todos los plazos se da por aprendida y deja de programarse. Las que nunca se han fallado no entran.
class QuestionScheduleService
{
    // Días hasta el siguiente intento según los aciertos espaciados que lleva
    public const INTERVALS = [1, 3, 7, 21];

    /**
     * Siguiente estado de una pregunta tras responderla. Es pura.
     *
     * @param ?array{step:int, due_date:?string, lapses:int} $state null = nunca fallada
     * @return ?array{step:int, due_date:?string, lapses:int}
     */
    public static function advance(?array $state, string $result, string $date): ?array
    {
        if ($result !== 'correct') {
            return ['step' => 0, 'due_date' => Dates::addDays($date, self::INTERVALS[0]), 'lapses' => ($state['lapses'] ?? 0) + 1];
        }
        // Nunca fallada, ya aprendida o acertada antes de que tocara (no demuestra que se recuerde a ese plazo)
        if ($state === null || $state['due_date'] === null || $date < $state['due_date']) {
            return $state;
        }
        $step = $state['step'] + 1;

        return [
            'step'     => $step,
            'due_date' => isset(self::INTERVALS[$step]) ? Dates::addDays($date, self::INTERVALS[$step]) : null,
            'lapses'   => $state['lapses'],
        ];
    }

    // Registra las respuestas de un test corregido: [question_id => 'correct'|'wrong'|'blank']
    public function record(int $userId, array $results, string $date): void
    {
        if ($results === []) {
            return;
        }
        $states = [];
        foreach (db_connect()->table('question_schedules')->whereIn('question_id', array_keys($results))->get()->getResultArray() as $r) {
            $states[(int) $r['question_id']] = self::state($r);
        }
        $changed = [];
        foreach ($results as $id => $result) {
            $next = self::advance($states[$id] ?? null, $result, $date);
            if ($next !== null && $next !== ($states[$id] ?? null)) {
                $changed[$id] = $next;
            }
        }
        $this->save($userId, $changed);
    }

    // La respuesta correcta ha cambiado: lo aprendido ya no vale y la pregunta vuelve a tocar mañana desde el primer plazo.
    // Entra también la que se había acertado siempre (con la respuesta antigua). Si nunca ha salido en un test, no hay nada
    // que reiniciar y devuelve false.
    public function restart(int $userId, int $questionId, string $date): bool
    {
        $db    = db_connect();
        $state = $db->table('question_schedules')->where('question_id', $questionId)->get()->getRowArray();
        if ($state === null && $db->table('test_attempt_answers taa')
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->where('taa.question_id', $questionId)->where('ta.status', 'completed')->countAllResults() === 0) {
            return false;
        }
        $this->save($userId, [$questionId => [
            'step'     => 0,
            'due_date' => Dates::addDays($date, self::INTERVALS[0]),
            'lapses'   => (int) ($state['lapses'] ?? 0),
        ]]);

        return true;
    }

    // Vuelve a calcular el calendario de todas las preguntas a partir de los tests corregidos. Es idempotente.
    public function rebuildAll(): void
    {
        $db   = db_connect();
        $rows = $db->table('test_attempt_answers taa')
            ->select('q.user_id, taa.question_id, taa.result, DATE(ta.completed_at) AS d')
            ->join('test_attempts ta', 'ta.id = taa.test_attempt_id')
            ->join('questions q', 'q.id = taa.question_id')
            ->where('ta.status', 'completed')
            ->where('ta.completed_at IS NOT NULL', null, false)
            ->where('taa.result IS NOT NULL', null, false)
            ->orderBy('ta.completed_at')->orderBy('taa.id')
            ->get()->getResultArray();

        $states = [];
        foreach ($rows as $r) {
            $user = (int) $r['user_id'];
            $id   = (int) $r['question_id'];
            $states[$user][$id] = self::advance($states[$user][$id] ?? null, $r['result'], $r['d']);
        }

        $db->table('question_schedules')->where('id >', 0)->delete();
        foreach ($states as $user => $questions) {
            $this->save($user, array_filter($questions));
        }
    }

    // Preguntas falladas que toca repetir ya, las más atrasadas primero: [question_id => topic_id|null]
    public function due(int $userId, string $date): array
    {
        $rows = db_connect()->table('question_schedules qs')
            ->select('qs.question_id, q.topic_id')
            ->join('questions q', 'q.id = qs.question_id')
            ->where('qs.user_id', $userId)
            ->where('qs.due_date <=', $date)
            ->orderBy('qs.due_date')->orderBy('qs.lapses', 'DESC')->orderBy('qs.question_id')
            ->get()->getResultArray();

        $due = [];
        foreach ($rows as $r) {
            $due[(int) $r['question_id']] = $r['topic_id'] !== null ? (int) $r['topic_id'] : null;
        }

        return $due;
    }

    // Progreso de las preguntas falladas alguna vez: [question_id => [step, steps_total, due_date, lapses, learned]]
    public function progress(int $userId, array $questionIds): array
    {
        if ($questionIds === []) {
            return [];
        }
        $rows = db_connect()->table('question_schedules')->where('user_id', $userId)->whereIn('question_id', $questionIds)->get()->getResultArray();

        $progress = [];
        foreach ($rows as $r) {
            $progress[(int) $r['question_id']] = self::present($r);
        }

        return $progress;
    }

    // Aprendida: acertada en todos los plazos desde el último fallo
    public static function present(array $row): array
    {
        return [
            'step'        => (int) $row['step'],
            'steps_total' => count(self::INTERVALS),
            'due_date'    => $row['due_date'],
            'lapses'      => (int) $row['lapses'],
            'learned'     => $row['due_date'] === null,
        ];
    }

    private static function state(array $row): array
    {
        return ['step' => (int) $row['step'], 'due_date' => $row['due_date'], 'lapses' => (int) $row['lapses']];
    }

    // $states: [question_id => estado]
    private function save(int $userId, array $states): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (array_chunk($states, 500, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $id => $s) {
                $rows[] = [...$s, 'user_id' => $userId, 'question_id' => $id, 'updated_at' => $now];
            }
            db_connect()->table('question_schedules')->upsertBatch($rows);
        }
    }
}
