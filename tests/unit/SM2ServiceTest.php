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
        // 6 × 2.6 = 15.6 → 16
        $this->assertSame(16, $this->sm2->calculate(2.5, 6, 10, 2)['new_interval_days']);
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
        // Tercero: 16 × 0.8 = 12.8 → 13 (alta), 16 × 1.2 = 19.2 → 19 (baja)
        $this->assertSame(13, $this->sm2->calculate(2.5, 6, 10, 2, 3)['new_interval_days']);
        $this->assertSame(19, $this->sm2->calculate(2.5, 6, 10, 2, 1)['new_interval_days']);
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
        // Los medios puntos se notan en la facilidad: 7 deja el EF por debajo de 7,5
        $this->assertLessThan(
            $this->sm2->calculate(2.5, 6, 7.5, 2)['new_ease_factor'],
            $this->sm2->calculate(2.5, 6, 7.0, 2)['new_ease_factor'],
        );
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
