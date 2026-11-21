<?php

declare(strict_types=1);

use App\Services\SM2Service;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SM2ServiceTest extends CIUnitTestCase
{
    private SM2Service $sm2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sm2 = new SM2Service();
    }

    public function testStandardIntervalsWithoutImportance(): void
    {
        $this->assertSame(1, $this->sm2->calculate(2.5, 0, 10, 0)['new_interval_days']);
        $this->assertSame(6, $this->sm2->calculate(2.5, 1, 10, 1)['new_interval_days']);
        // 6 × 2.5 = 15
        $this->assertSame(15, $this->sm2->calculate(2.5, 6, 10, 2)['new_interval_days']);
    }

    public function testMediumImportanceBehavesLikeStandard(): void
    {
        $this->assertSame(
            $this->sm2->calculate(2.5, 6, 8, 2),
            $this->sm2->calculate(2.5, 6, 8, 2, 2),
        );
    }

    public function testFirstIntervalIgnoresImportance(): void
    {
        $this->assertSame(1, $this->sm2->calculate(2.5, 0, 10, 0, 3)['new_interval_days']);
        $this->assertSame(1, $this->sm2->calculate(2.5, 0, 10, 0, 1)['new_interval_days']);
    }

    public function testImportanceScalesLaterIntervals(): void
    {
        // Segundo intervalo: 6 × 0.8 = 4.8 → 5 (alta), 6 × 1.2 = 7.2 → 7 (baja)
        $this->assertSame(5, $this->sm2->calculate(2.5, 1, 10, 1, 3)['new_interval_days']);
        $this->assertSame(7, $this->sm2->calculate(2.5, 1, 10, 1, 1)['new_interval_days']);
        // Tercero: 15 × 0.8 = 12 (alta), 15 × 1.2 = 18 (baja)
        $this->assertSame(12, $this->sm2->calculate(2.5, 6, 10, 2, 3)['new_interval_days']);
        $this->assertSame(18, $this->sm2->calculate(2.5, 6, 10, 2, 1)['new_interval_days']);
    }

    public function testHighImportanceStillGrowsInterval(): void
    {
        // Con el EF mínimo, 2 × 1.3 × 0.8 = 2.08 → 2 se quedaría igual: se fuerza a crecer
        $this->assertSame(3, $this->sm2->calculate(1.3, 2, 6, 3, 3)['new_interval_days']);
    }

    public function testFailedRecallResetsRegardlessOfImportance(): void
    {
        $this->assertSame(1, $this->sm2->calculate(2.5, 20, 2, 5, 1)['new_interval_days']);
        $this->assertSame(5, $this->sm2->calculate(2.5, 20, 2, 5, 1)['new_study_count']);
    }

    public function testScoresAreOutOfTenWithHalfPoints(): void
    {
        // 6/10 es el mínimo de recuerdo exitoso; por debajo se reinicia el intervalo
        $this->assertSame(6, $this->sm2->calculate(2.5, 1, 6.0, 1)['new_interval_days']);
        $this->assertSame(1, $this->sm2->calculate(2.5, 1, 5.5, 1)['new_interval_days']);
        $this->assertSame(1, $this->sm2->calculate(2.5, 1, 5.5, 1)['new_study_count']);
        // La facilidad se guarda con 2 decimales: notas separadas por un punto ya se distinguen (7 < 8)
        $this->assertLessThan(
            $this->sm2->calculate(2.0, 6, 8.0, 2)['new_ease_factor'],
            $this->sm2->calculate(2.0, 6, 7.0, 2)['new_ease_factor'],
        );
    }

    public function testIntervalGrowthFollowsTheScoreSoMediocreNotesDoNotRunAway(): void
    {
        // Regresión: sin que la facilidad baje, nueve repasos con un 7 llegaban a miles de días
        $ef = 2.5;
        $interval = 1;
        $count = 0;
        $seen = [];
        for ($i = 0; $i < 9; $i++) {
            $r = $this->sm2->calculate($ef, $interval, 7.0, $count);
            [$ef, $interval, $count] = [$r['new_ease_factor'], $r['new_interval_days'], $r['new_study_count']];
            $seen[] = $interval;
        }
        $this->assertSame([1, 6, 10, 16, 26, 42, 60, 60, 60], $seen);

        // Una nota justa crece mucho menos que una máxima
        $this->assertSame(8, $this->sm2->calculate(2.5, 6, 6.0, 2)['new_interval_days']);
        $this->assertSame(15, $this->sm2->calculate(2.5, 6, 10.0, 2)['new_interval_days']);
    }

    public function testIntervalAndEaseHaveCeilings(): void
    {
        $this->assertSame(SM2Service::MAX_INTERVAL_DAYS, $this->sm2->calculate(2.5, 59, 10, 5)['new_interval_days']);
        $this->assertSame(SM2Service::MAX_INTERVAL_DAYS, $this->sm2->calculate(2.5, 60, 10, 5)['new_interval_days']);
        $this->assertSame(SM2Service::MAX_EASE_FACTOR, $this->sm2->calculate(2.5, 6, 10, 2)['new_ease_factor']);
        // Una facilidad antigua por encima del tope se corrige al siguiente repaso
        $this->assertSame(2.5, $this->sm2->calculate(2.9, 6, 8, 2)['new_ease_factor']);
    }

    public function testEaseNeverDropsFromFiveUpAndGrowsExponentially(): void
    {
        $previous = 0.0;
        foreach ([5.0, 5.5, 6.0, 6.5, 7.0, 7.5, 8.0, 9.0, 10.0] as $score) {
            $delta = $this->sm2->easeDelta($score);
            $this->assertGreaterThan($previous, $delta, "El cambio de facilidad debe crecer con la nota ({$score})");
            $previous = $delta;
        }

        // Notas justas: casi nada. Nota máxima: como el SM-2 original (+0,1)
        $this->assertEqualsWithDelta(0.01, $this->sm2->easeDelta(5.0), 0.0001);
        $this->assertLessThan(0.03, $this->sm2->easeDelta(6.0));
        $this->assertEqualsWithDelta(0.10, $this->sm2->easeDelta(10.0), 0.01);

        // Un 6 y un 7 ya no bajan la facilidad
        $this->assertGreaterThanOrEqual(2.5, $this->sm2->calculate(2.5, 6, 6.0, 2)['new_ease_factor']);
        $this->assertGreaterThanOrEqual(2.5, $this->sm2->calculate(2.5, 6, 7.0, 2)['new_ease_factor']);
    }

    public function testEaseDropsBelowFiveAndHasAFloor(): void
    {
        $this->assertLessThan(2.5, $this->sm2->calculate(2.5, 6, 4.5, 2)['new_ease_factor']);
        $this->assertLessThan(
            $this->sm2->calculate(2.5, 6, 4.0, 2)['new_ease_factor'],
            $this->sm2->calculate(2.5, 6, 1.0, 2)['new_ease_factor'],
        );
        $this->assertSame(1.3, $this->sm2->calculate(1.3, 6, 0.0, 2)['new_ease_factor']);
    }

    public function testPassingNeverLeavesTheIntervalStuckAtOneDay(): void
    {
        // Con la facilidad mínima, 1 × 1,3 se redondeaba a 1: el tema tocaba cada día para siempre
        $this->assertSame(2, $this->sm2->calculate(1.3, 1, 6.0, 5)['new_interval_days']);

        $ef = 1.3;
        $interval = 1;
        $count = 5;
        $seen = [];
        for ($i = 0; $i < 6; $i++) {
            $r = $this->sm2->calculate($ef, $interval, 7.0, $count);
            $this->assertGreaterThan($interval, $r['new_interval_days']);
            [$ef, $interval, $count] = [$r['new_ease_factor'], $r['new_interval_days'], $r['new_study_count']];
            $seen[] = $interval;
        }
        $this->assertSame([2, 3, 4, 6, 9, 13], $seen);
    }

    public function testParseScoreAcceptsHalfPointsBetweenZeroAndTen(): void
    {
        $this->assertSame(0.0, SM2Service::parseScore(0));
        $this->assertSame(6.5, SM2Service::parseScore('6.5'));
        $this->assertSame(10.0, SM2Service::parseScore(10));
        $this->assertNull(SM2Service::parseScore(6.3));
        $this->assertNull(SM2Service::parseScore(10.5));
        $this->assertNull(SM2Service::parseScore(-0.5));
        $this->assertNull(SM2Service::parseScore(''));
        $this->assertNull(SM2Service::parseScore(null));
        $this->assertNull(SM2Service::parseScore('abc'));
    }

    public function testReviewKeepsIntervalWithoutDeadline(): void
    {
        $this->assertSame(16, $this->sm2->daysUntilReview(16, null, '2027-01-01'));
    }

    public function testReviewMovesToDayBeforeDeadline(): void
    {
        // Prueba en 10 días e intervalo de 16 → repaso a los 9 días (la víspera)
        $this->assertSame(9, $this->sm2->daysUntilReview(16, '2027-01-11', '2027-01-01'));
        // Intervalo que ya cae antes de la prueba: no cambia
        $this->assertSame(6, $this->sm2->daysUntilReview(6, '2027-01-11', '2027-01-01'));
    }

    public function testReviewUnchangedWhenDeadlineIsImminent(): void
    {
        // Prueba mañana (o hoy): no tiene sentido adelantar más
        $this->assertSame(5, $this->sm2->daysUntilReview(5, '2027-01-02', '2027-01-01'));
        $this->assertSame(5, $this->sm2->daysUntilReview(5, '2027-01-01', '2027-01-01'));
    }
}
