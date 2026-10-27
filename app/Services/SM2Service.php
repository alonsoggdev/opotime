<?php

declare(strict_types=1);

namespace App\Services;

// Implementación del algoritmo SuperMemo SM-2.
// score: 0 (blackout) – 5 (perfecto)
class SM2Service
{
    // Multiplicador del intervalo según la importancia del tema (1 = baja, 2 = media, 3 = alta).
    // Los temas importantes se repasan más a menudo; los poco importantes se espacian más.
    // Sin importancia indicada (null) se comporta como el SM-2 estándar.
    public const IMPORTANCE_FACTORS = [
        1 => 1.2,
        2 => 1.0,
        3 => 0.8,
    ];

    public function calculate(float $easeFactor, int $intervalDays, int $score, int $studyCount, ?int $importance = null): array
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
