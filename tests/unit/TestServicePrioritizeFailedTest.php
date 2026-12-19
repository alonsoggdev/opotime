<?php

declare(strict_types=1);

use App\Services\TestService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class TestServicePrioritizeFailedTest extends CIUnitTestCase
{
    private TestService $tests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tests = new TestService();
    }

    // Preguntas 1..$failed con fallos (la 1 es la más fallada) y $general sin fallos
    private function rows(int $failed, int $general): array
    {
        $rows = [];
        for ($i = 1; $i <= $failed; $i++) {
            $rows[] = ['id' => $i, 'fail_count' => $failed - $i + 1];
        }
        for ($i = 1; $i <= $general; $i++) {
            $rows[] = ['id' => 1000 + $i, 'fail_count' => 0];
        }

        return $rows;
    }

    public function testMostFailedGoFirstAndTheRestIsGeneral(): void
    {
        // 10 preguntas: 60 % = 6 falladas (las 6 más falladas, ids 1..6) + 4 generales
        $ids = $this->tests->choosePrioritizingFailed($this->rows(20, 30), 10);

        $this->assertCount(10, $ids);
        $this->assertCount(10, array_unique($ids));
        $failed = array_filter($ids, static fn ($id) => $id < 1000);
        $this->assertCount(6, $failed);
        $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6], array_values($failed));
        $this->assertCount(4, array_filter($ids, static fn ($id) => $id >= 1000));
    }

    public function testFillsWithMoreFailedWhenThereAreNotEnoughGeneral(): void
    {
        // 8 falladas y 2 generales para 10: caben todas
        $ids = $this->tests->choosePrioritizingFailed($this->rows(8, 2), 10);

        $this->assertCount(10, $ids);
        $this->assertCount(8, array_filter($ids, static fn ($id) => $id < 1000));
    }

    public function testFillsWithGeneralWhenThereAreFewFailed(): void
    {
        $ids = $this->tests->choosePrioritizingFailed($this->rows(2, 40), 10);

        $this->assertCount(10, $ids);
        $this->assertCount(2, array_filter($ids, static fn ($id) => $id < 1000));
    }

    public function testNeverReturnsMoreThanAvailable(): void
    {
        $ids = $this->tests->choosePrioritizingFailed($this->rows(3, 4), 50);

        $this->assertCount(7, $ids);
        $this->assertCount(7, array_unique($ids));
    }

    public function testWithoutAnyFailuresItIsAPlainRandomSample(): void
    {
        $ids = $this->tests->choosePrioritizingFailed($this->rows(0, 30), 12);

        $this->assertCount(12, $ids);
    }
}
