<?php

declare(strict_types=1);

namespace App\Services;

// Implementación del algoritmo SuperMemo SM-2.
//
// Las notas de la app van de 0 a 10 en pasos de medio punto. El SM-2 original puntúa de 0 a 5,
// así que internamente se usa la mitad de la nota (6/10 equivale al 3 del SM-2: el mínimo de recuerdo exitoso).
class SM2Service
{
    public const MAX_SCORE  = 10.0;
    public const PASS_SCORE = 6.0;
    public const SCORE_STEP = 0.5;

    // Multiplicador del intervalo según la importancia del tema (1 = baja, 2 = media, 3 = alta).
    // Los temas importantes se repasan más a menudo; los poco importantes se espacian más.
    // Sin importancia indicada (null) se comporta como el SM-2 estándar.
    public const IMPORTANCE_FACTORS = [
        1 => 1.2,
        2 => 1.0,
        3 => 0.8,
    ];

    // Valida una nota 0–10 en pasos de medio punto. Devuelve null si está vacía o no es válida.
    public static function parseScore(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $score = (float) $value;
        if ($score < 0 || $score > self::MAX_SCORE || fmod($score / self::SCORE_STEP, 1.0) !== 0.0) {
            return null;
        }

        return $score;
    }

    // $score: nota de 0 a 10 (medios puntos)
    public function calculate(float $easeFactor, int $intervalDays, float $score, int $studyCount, ?int $importance = null): array
    {
        // Nuevo ease factor según la fórmula SM-2 (calidad 0–5), mínimo 1.3
        $quality = $score / 2;
        $newEF   = $easeFactor + 0.1 - (5 - $quality) * (0.08 + (5 - $quality) * 0.02);
        $newEF   = (float) max(1.3, round($newEF, 2));

        if ($score >= self::PASS_SCORE) {
            // Recall exitoso — avanzar intervalo
            $newInterval = match (true) {
                $studyCount === 0 => 1,
                $studyCount === 1 => 6,
                default           => max(1, (int) round($intervalDays * $newEF)),
            };
            // El primer intervalo (1 día) no se toca: solo se ajustan los siguientes.
            // Un acierto siempre alarga el intervalo, aunque el factor lo reduzca.
            $factor = $this->importanceFactor($importance);
            if ($studyCount > 0 && $factor !== 1.0) {
                $adjusted    = (int) round($newInterval * $factor);
                $newInterval = $studyCount === 1 ? max(2, $adjusted) : max($intervalDays + 1, $adjusted);
            }
            $newStudyCount = $studyCount + 1;
        } else {
            // Recall fallido — reiniciar intervalo, no incrementar contador
            $newInterval   = 1;
            $newStudyCount = $studyCount;
        }

        return [
            'new_ease_factor'   => $newEF,
            'new_interval_days' => $newInterval,
            'new_study_count'   => $newStudyCount,
        ];
    }

    // Días hasta el próximo repaso: el intervalo del SM-2, salvo que sobrepase la fecha de la próxima
    // prueba del tema; entonces se repasa el día antes. Con la prueba a 1 día o menos no se toca.
    public function daysUntilReview(int $intervalDays, ?string $deadline, ?string $today = null): int
    {
        $intervalDays = max(1, $intervalDays);
        if ($deadline === null) {
            return $intervalDays;
        }

        $daysToDeadline = (int) round((strtotime($deadline) - strtotime($today ?? date('Y-m-d'))) / 86400);

        return $daysToDeadline >= 2 && $intervalDays >= $daysToDeadline ? $daysToDeadline - 1 : $intervalDays;
    }

    public function importanceFactor(?int $importance): float
    {
        return self::IMPORTANCE_FACTORS[$importance] ?? 1.0;
    }
}
