<?php

declare(strict_types=1);

use App\Services\SM2HistoryService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SM2HistoryServiceTest extends CIUnitTestCase
{
    private SM2HistoryService $history;

    protected function setUp(): void
    {
        parent::setUp();
        $this->history = new SM2HistoryService();
    }

    public function testEmptyHistoryLeavesTopicNotStarted(): void
    {
        $final = $this->history->replay([], null)['final'];

        $this->assertSame('not_started', $final['status']);
        $this->assertSame(0, $final['study_count']);
        $this->assertSame(2.5, $final['ease_factor']);
        $this->assertSame(1, $final['interval_days']);
    }

    public function testReplayChainsReviewsLikeTheLiveFlow(): void
    {
        // 4 → EF 2.5, intervalo 1 · 4 → EF 2.5, intervalo 6 · 4 → EF 2.5, intervalo 15
        $result = $this->history->replay([
            ['score' => 4, 'source' => 'test'],
            ['score' => 4, 'source' => 'test'],
            ['score' => 4, 'source' => 'self'],
        ], null);

        $this->assertSame([1, 6, 15], array_column($result['steps'], 'new_interval_days'));
        $this->assertSame(2.5, $result['final']['ease_factor']);
        $this->assertSame(3, $result['final']['study_count']);
        $this->assertSame('in_progress', $result['final']['status']);
    }

    public function testFailedReviewResetsIntervalWithoutCounting(): void
    {
        $final = $this->history->replay([
            ['score' => 5, 'source' => 'self'],
            ['score' => 5, 'source' => 'self'],
            ['score' => 2, 'source' => 'test'],
        ], null)['final'];

        $this->assertSame(1, $final['interval_days']);
        $this->assertSame(2, $final['study_count']);
    }

    public function testAcademiaHalvesIntervalAndCannotMaster(): void
    {
        $result = $this->history->replay([
            ['score' => 5, 'source' => 'self'],
            ['score' => 5, 'source' => 'self'],
            ['score' => 5, 'source' => 'self'],
            ['score' => 5, 'source' => 'academia'],
        ], null);

        // Tras 3 repasos con 5: intervalo 17 (6 × 2.8). Academia: round(17 × 2.9) / 2 = 25
        $this->assertSame(17, $result['steps'][2]['new_interval_days']);
        $this->assertSame(25, $result['final']['interval_days']);
        $this->assertSame('in_progress', $result['final']['status']);
    }

    public function testLongIntervalMastersTopic(): void
    {
        $final = $this->history->replay(array_fill(0, 4, ['score' => 5, 'source' => 'self']), null)['final'];

        $this->assertGreaterThanOrEqual(21, $final['interval_days']);
        $this->assertSame('mastered', $final['status']);
    }
}
