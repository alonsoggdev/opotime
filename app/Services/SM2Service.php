<?php

declare(strict_types=1);

namespace App\Services;

// Implementación del algoritmo SuperMemo SM-2.
// score: 0 (blackout) – 5 (perfecto)
class SM2Service
{
    public function calculate(float $easeFactor, int $intervalDays, int $score, int $studyCount): array
    {
        // Nuevo ease factor según la fórmula SM-2, mínimo 1.3
        $newEF = $easeFactor + 0.1 - (5 - $score) * (0.08 + (5 - $score) * 0.02);
        $newEF = (float) max(1.3, round($newEF, 2));

        if ($score >= 3) {
            // Recall exitoso — avanzar intervalo
            $newInterval = match (true) {
                $studyCount === 0 => 1,
                $studyCount === 1 => 6,
                default           => max(1, (int) round($intervalDays * $newEF)),
            };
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
}
