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

    // Facilidad mínima y nota a partir de la cual la facilidad deja de bajar
    public const MIN_EASE_FACTOR   = 1.3;
    public const MAX_EASE_FACTOR   = 2.5;
    // Tope del intervalo: ningún tema se aleja más de este nº de días, por muy bien que vaya
    public const MAX_INTERVAL_DAYS = 60;
    public const EASE_NEUTRAL_SCORE = 5.0;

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

    // Cambio de la facilidad según la nota (0–10).
    // - Por debajo de 5 baja, más cuanto peor sea la nota.
    // - Desde 5 nunca baja: sube muy poco con notas justas y cada vez más con notas altas (curva exponencial:
    //   +0,01 con un 5, +0,03 con un 7, +0,04 con un 8 y +0,10 con un 10).
    // Así un 6 o un 7, que son notas aceptables, ya no hunden la facilidad del tema.
    public function easeDelta(float $score): float
    {
        if ($score >= self::EASE_NEUTRAL_SCORE) {
            return 0.01 * (1.6 ** ($score - self::EASE_NEUTRAL_SCORE));
        }

        $gap = self::EASE_NEUTRAL_SCORE - $score;

        return -(0.08 * $gap + 0.01 * $gap ** 2);
    }

    // Cuánto puede crecer el intervalo con esta nota (multiplicador): 1,3 con un 6 … 2,5 con un 10.
    // La facilidad ya no baja con notas de 5 o más, así que sin esto un 6 o un 7 multiplicaría el intervalo
    // por ~2,5 en cada repaso (cientos de días en pocos repasos). El crecimiento sigue la nota del repaso.
    public function growthFactor(float $score): float
    {
        return min(self::MAX_EASE_FACTOR, 1.3 + ($score - self::PASS_SCORE) * 0.3);
    }

    // $score: nota de 0 a 10 (medios puntos)
    public function calculate(float $easeFactor, int $intervalDays, float $score, int $studyCount, ?int $importance = null): array
    {
        $newEF = (float) min(
            self::MAX_EASE_FACTOR,
            max(self::MIN_EASE_FACTOR, round($easeFactor + $this->easeDelta($score), 2)),
        );

        if ($score >= self::PASS_SCORE) {
            // Recall exitoso — avanzar intervalo
            $newInterval = match (true) {
                $studyCount === 0 => 1,
                $studyCount === 1 => 6,
                // Un acierto siempre alarga el intervalo al menos un día: con la facilidad baja, el redondeo
                // de intervalo × facilidad podía dejarlo en 1 día para siempre.
                default           => max($intervalDays + 1, (int) round($intervalDays * min($newEF, $this->growthFactor($score)))),
            };
            // El primer intervalo (1 día) no se toca: solo se ajustan los siguientes.
            // Un acierto siempre alarga el intervalo, aunque el factor lo reduzca.
            $factor = $this->importanceFactor($importance);
            if ($studyCount > 0 && $factor !== 1.0) {
                $adjusted    = (int) round($newInterval * $factor);
                $newInterval = $studyCount === 1 ? max(2, $adjusted) : max($intervalDays + 1, $adjusted);
            }
            $newInterval   = min($newInterval, self::MAX_INTERVAL_DAYS);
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
