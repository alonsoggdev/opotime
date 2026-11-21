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

    // Facilidad mínima y máxima, y tope del intervalo (ningún tema se aleja más de MAX_INTERVAL_DAYS días)
    public const MIN_EASE_FACTOR   = 1.3;
    public const MAX_EASE_FACTOR   = 2.5;
    public const MAX_INTERVAL_DAYS = 60;

    // Facilidad a la que tiende un tema según la nota (interpolación lineal entre puntos): [nota, facilidad]
    private const EASE_TARGETS = [[0, 1.3], [5, 1.3], [6, 1.6], [7, 2.0], [8, 2.3], [10, 2.5]];
    // Cuánto se acerca la facilidad a su objetivo en cada repaso (más rápido al suspender)
    private const EASE_RATE_PASS = 0.25;
    private const EASE_RATE_FAIL = 0.4;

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

    // Facilidad a la que tiende el tema con esta nota: 1,3 hasta un 5, 1,6 con un 6, 2,0 con un 7, 2,3 con un 8
    // y 2,5 con un 10.
    public function easeTarget(float $score): float
    {
        $points = self::EASE_TARGETS;
        foreach ($points as $i => [$x1, $y1]) {
            if ($score <= $x1 || $i === count($points) - 1) {
                if ($i === 0) {
                    return $y1;
                }
                [$x0, $y0] = $points[$i - 1];

                return $y0 + ($y1 - $y0) * min(1.0, ($score - $x0) / ($x1 - $x0));
            }
        }

        return self::MAX_EASE_FACTOR;
    }

    // Nueva facilidad: se mueve poco a poco hacia el objetivo de la nota, así refleja el nivel medio del tema.
    // Un acierto justo no la hunde de golpe (como en el SM-2 original) ni la deja siempre en el máximo.
    public function nextEase(float $easeFactor, float $score): float
    {
        $rate  = $score >= self::PASS_SCORE - 1 ? self::EASE_RATE_PASS : self::EASE_RATE_FAIL;
        $value = $easeFactor + $rate * ($this->easeTarget($score) - $easeFactor);

        return (float) min(self::MAX_EASE_FACTOR, max(self::MIN_EASE_FACTOR, round($value, 2)));
    }

    // Días enteros entre el último estudio y hoy; null si el tema nunca se ha estudiado
    public function elapsedDays(?string $lastStudiedAt, string $today): ?int
    {
        if ($lastStudiedAt === null || $lastStudiedAt === '') {
            return null;
        }

        return max(0, (int) round((strtotime(substr($today, 0, 10)) - strtotime(substr($lastStudiedAt, 0, 10))) / 86400));
    }

    // Cuánto puede crecer el intervalo con esta nota (multiplicador): 1,3 con un 6 … 2,5 con un 10.
    // La facilidad ya no baja con notas de 5 o más, así que sin esto un 6 o un 7 multiplicaría el intervalo
    // por ~2,5 en cada repaso (cientos de días en pocos repasos). El crecimiento sigue la nota del repaso.
    public function growthFactor(float $score): float
    {
        return min(self::MAX_EASE_FACTOR, 1.3 + ($score - self::PASS_SCORE) * 0.3);
    }

    // $score: nota de 0 a 10 (medios puntos).
    // $elapsedDays: días reales desde el repaso anterior. Si se repasa antes de que toque, el intervalo solo puede
    // crecer en proporción a ese tiempo: acertar al día siguiente no demuestra que se recuerde dentro de un mes.
    // null = se repasó a su tiempo.
    public function calculate(float $easeFactor, int $intervalDays, float $score, int $studyCount, ?int $importance = null, ?int $elapsedDays = null): array
    {
        $newEF = $this->nextEase($easeFactor, $score);
        // Repaso hecho antes de tiempo (el intervalo programado aún no había pasado)
        $early = $elapsedDays !== null && $elapsedDays < $intervalDays;

        if ($score >= self::PASS_SCORE) {
            // Recall exitoso — avanzar intervalo
            $newInterval = match (true) {
                $studyCount === 0 => 1,
                $studyCount === 1 => 6,
                // Un acierto siempre alarga el intervalo al menos un día: con la facilidad baja, el redondeo
                // de intervalo × facilidad podía dejarlo en 1 día para siempre.
                default           => $this->grownInterval($intervalDays, $newEF, $score, $elapsedDays),
            };
            // El primer intervalo (1 día) no se toca: solo se ajustan los siguientes.
            // Un acierto siempre alarga el intervalo, aunque el factor lo reduzca.
            $factor = $this->importanceFactor($importance);
            if ($studyCount > 0 && $factor !== 1.0) {
                $adjusted    = (int) round($newInterval * $factor);
                $newInterval = $studyCount === 1 ? max(2, $adjusted) : max($intervalDays + ($early ? 0 : 1), $adjusted);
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

    // Intervalo tras un acierto (a partir del tercer repaso). A tiempo: crece al menos un día. Antes de tiempo:
    // crece según los días realmente pasados y nunca baja del intervalo actual.
    private function grownInterval(int $intervalDays, float $newEF, float $score, ?int $elapsedDays): int
    {
        $multiplier = min($newEF, $this->growthFactor($score));

        if ($elapsedDays === null || $elapsedDays >= $intervalDays) {
            return max($intervalDays + 1, (int) round($intervalDays * $multiplier));
        }

        return max($intervalDays, (int) round(max(1, $elapsedDays) * $multiplier));
    }

    public function importanceFactor(?int $importance): float
    {
        return self::IMPORTANCE_FACTORS[$importance] ?? 1.0;
    }
}
