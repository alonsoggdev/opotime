<?php

declare(strict_types=1);

namespace App\Libraries\StudyPlan;

// Reparto del repaso mixto del día: un solo test con los temas que tocan (los más atrasados primero) y las
// preguntas falladas que vuelven según su repetición espaciada. Es puro: no toca la base de datos.
class DailyReview
{
    // Preguntas por tema: con 5 se distingue bien un tema que se recuerda de uno que no
    public const QUESTIONS_PER_TOPIC     = 5;
    public const MAX_QUESTIONS_PER_TOPIC = 10;
    // De cada tema, como mucho estas falladas anteriores: si no, la nota saldría siempre baja. En los temas que no
    // tocan hoy también es el tope, para no llegar al mínimo de preguntas que movería su próximo repaso.
    public const MAX_FAILED_PER_TOPIC = 2;
    // Parte del test que se reserva a falladas de otros temas
    public const FAILED_SHARE = 0.2;

    public const DEFAULT_QUESTIONS = 25;
    // Con muchos temas atrasados (p. ej. al volver de vacaciones) y sin tiempo indicado, repaso algo más largo
    public const CATCH_UP_QUESTIONS = 40;
    public const CATCH_UP_FROM      = 10;
    // El día ya tiene su propio test (repaso semanal, simulacro…)
    public const TEST_DAY_QUESTIONS = 15;
    public const MAX_QUESTIONS      = 60;

    // Minutos por pregunta contando la revisión de los fallos
    public const MINUTES_PER_QUESTION = 1.2;
    // Parte del tiempo de un día de temas nuevos o de caso práctico que se dedica a repasar
    public const REVIEW_SHARE = 0.3;

    // Preguntas del repaso mixto. $minutes: tiempo disponible hoy (null = no indicado); $dayTestQuestions: las
    // del test del propio día en el calendario (null en los días de temas nuevos, 0 si la tarea del día no es un test); $dueTopics: temas que tocan
    public static function budget(?int $minutes, ?int $dayTestQuestions, int $dueTopics): int
    {
        if ($minutes === null) {
            if ($dueTopics > self::CATCH_UP_FROM) {
                return $dayTestQuestions === null ? self::CATCH_UP_QUESTIONS : self::DEFAULT_QUESTIONS;
            }

            return $dayTestQuestions === null ? self::DEFAULT_QUESTIONS : self::TEST_DAY_QUESTIONS;
        }

        // Un caso práctico no tiene preguntas, pero también necesita su tiempo: se reparte como un día de tema nuevo
        $questions = $dayTestQuestions === null || $dayTestQuestions === 0
            ? max(10, $minutes * self::REVIEW_SHARE / self::MINUTES_PER_QUESTION)
            : max(0, $minutes / self::MINUTES_PER_QUESTION - $dayTestQuestions);

        return min(self::MAX_QUESTIONS, intdiv((int) $questions, 5) * 5);
    }

    // En los días de repaso semanal o de bloque, el repaso mixto es corto: el tiempo es para releer los apuntes de los
    // temas del día. $dayQuestions: las de los tests de cada tema más las del que los mezcla.
    public static function reviewDayBudget(?int $minutes, int $dayQuestions): int
    {
        if ($minutes === null) {
            return self::TEST_DAY_QUESTIONS;
        }
        $free = max(0, $minutes - self::minutes($dayQuestions));

        return min(self::TEST_DAY_QUESTIONS, intdiv((int) ($free * self::REVIEW_SHARE / self::MINUTES_PER_QUESTION), 5) * 5);
    }

    public static function minutes(int $questions): int
    {
        return (int) ceil($questions * self::MINUTES_PER_QUESTION);
    }

    /**
     * @param list<int>                                               $topics por orden de prioridad
     * @param array<int, list<array{id:int, last_seen:?string}>>      $pool   preguntas de cada tema
     * @param array<int, ?int>                                        $failed falladas que tocan ya (question_id => topic_id), por prioridad
     * @return array{questions: array<int, list<int>>, failed: int, deferred: list<int>} preguntas por tema (0 = falladas sueltas)
     */
    public static function compose(array $topics, array $pool, array $failed, int $budget): array
    {
        if ($budget <= 0) {
            return ['questions' => [], 'failed' => 0, 'deferred' => $topics];
        }
        $reserved = min(count($failed), (int) floor($budget * self::FAILED_SHARE));
        $selected = array_slice($topics, 0, max(1, intdiv($budget - $reserved, self::QUESTIONS_PER_TOPIC)));

        $picked = [];
        $rest   = [];
        foreach ($selected as $topic) {
            $questions = $pool[$topic] ?? [];
            // Las que hace más que no salen, primero (antes que nada las que no han salido nunca); a igualdad, al azar
            shuffle($questions);
            usort($questions, static fn ($a, $b) => ($a['last_seen'] ?? '') <=> ($b['last_seen'] ?? ''));
            $ids    = array_map(static fn ($q) => (int) $q['id'], $questions);
            $due    = array_slice(array_values(array_intersect(array_keys($failed), $ids)), 0, self::MAX_FAILED_PER_TOPIC);
            $others = array_values(array_filter($ids, static fn ($id) => ! array_key_exists($id, $failed)));

            $picked[$topic] = [...$due, ...array_splice($others, 0, self::QUESTIONS_PER_TOPIC - count($due))];
            // Tema con pocas preguntas sin fallar: se completa con sus falladas
            if (count($picked[$topic]) < self::QUESTIONS_PER_TOPIC) {
                $more           = array_values(array_diff($ids, $picked[$topic]));
                $picked[$topic] = [...$picked[$topic], ...array_slice($more, 0, self::QUESTIONS_PER_TOPIC - count($picked[$topic]))];
            }
            $rest[$topic] = $others;
        }
        $left = $budget - array_sum(array_map('count', $picked));

        // Falladas de otros temas; las de los temas elegidos esperan para no falsear su nota
        $loose    = [];
        $perTopic = [];
        foreach ($failed as $id => $topic) {
            if ($topic !== null) {
                $perTopic[$topic] = ($perTopic[$topic] ?? 0) + 1;
                if (in_array($topic, $selected, true) || $perTopic[$topic] > self::MAX_FAILED_PER_TOPIC) {
                    continue;
                }
            }
            $loose[] = $id;
        }
        if ($left > 0 && $loose !== []) {
            $picked[0] = array_slice($loose, 0, $left);
            $left     -= count($picked[0]);
        }

        // Si aún cabe, más preguntas de los temas elegidos
        while ($left > 0) {
            $added = false;
            foreach ($selected as $topic) {
                if ($left > 0 && $rest[$topic] !== [] && count($picked[$topic]) < self::MAX_QUESTIONS_PER_TOPIC) {
                    $picked[$topic][] = array_shift($rest[$topic]);
                    $added            = true;
                    $left--;
                }
            }
            if (! $added) {
                break;
            }
        }

        $all = $picked === [] ? [] : array_merge(...array_values($picked));

        return [
            'questions' => $picked,
            'failed'    => count(array_filter($all, static fn ($id) => array_key_exists($id, $failed))),
            'deferred'  => array_values(array_slice($topics, count($selected))),
        ];
    }
}
