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
        // 8/10 sube la facilidad un poco: EF 2.54 (intervalo 1) · 2.58 (6) · 2.62 (16)
        $result = $this->history->replay([
            ['score' => 8, 'source' => 'test'],
            ['score' => 8, 'source' => 'test'],
            ['score' => 8, 'source' => 'self'],
        ], null);

        $this->assertSame([1, 6, 16], array_column($result['steps'], 'new_interval_days'));
        $this->assertSame(2.62, $result['final']['ease_factor']);
        $this->assertSame(3, $result['final']['study_count']);
        $this->assertSame('in_progress', $result['final']['status']);
    }

    public function testTestAndSelfReviewsOfTheSameDayCountAsOneWithTheBestScore(): void
    {
        // Test (nota 6) y autoevaluación (nota 8) el mismo día: un solo avance, con la nota 8
        $merged = $this->history->replay([
            ['score' => 6, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 8, 'source' => 'self', 'date' => '2026-11-21'],
        ], null);
        $single = $this->history->replay([['score' => 8, 'source' => 'self']], null);

        $this->assertSame($single['final'], $merged['final']);
        $this->assertSame(1, $merged['final']['study_count']);
        // Cada repaso conserva su nota pero guarda el resultado fusionado
        $this->assertSame([6.0, 8.0], array_column($merged['steps'], 'score'));
        $this->assertSame($merged['steps'][0]['new_interval_days'], $merged['steps'][1]['new_interval_days']);
        $this->assertSame($merged['steps'][0]['new_ease_factor'], $merged['steps'][1]['new_ease_factor']);
    }

    public function testBestScoreWinsRegardlessOfOrder(): void
    {
        $lowFirst  = $this->history->replay([
            ['score' => 4, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 8, 'source' => 'self', 'date' => '2026-11-21'],
        ], null)['final'];
        $highFirst = $this->history->replay([
            ['score' => 8, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 4, 'source' => 'self', 'date' => '2026-11-21'],
        ], null)['final'];

        $this->assertSame($lowFirst, $highFirst);
        $this->assertSame(1, $lowFirst['study_count']);
    }

    public function testReviewsOnDifferentDaysOrSourcesAreNotMerged(): void
    {
        $days = $this->history->replay([
            ['score' => 8, 'source' => 'test', 'date' => '2026-11-20'],
            ['score' => 8, 'source' => 'self', 'date' => '2026-11-21'],
        ], null)['final'];
        $academia = $this->history->replay([
            ['score' => 8, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 8, 'source' => 'academia', 'date' => '2026-11-21'],
        ], null)['final'];

        $this->assertSame(2, $days['study_count']);
        $this->assertSame(2, $academia['study_count']);
    }

    public function testFailedReviewResetsIntervalWithoutCounting(): void
    {
        $final = $this->history->replay([
            ['score' => 10, 'source' => 'self'],
            ['score' => 10, 'source' => 'self'],
            ['score' => 4, 'source' => 'test'],
        ], null)['final'];

        $this->assertSame(1, $final['interval_days']);
        $this->assertSame(2, $final['study_count']);
    }

    public function testAcademiaHalvesIntervalAndCannotMaster(): void
    {
        $result = $this->history->replay([
            ['score' => 10, 'source' => 'self'],
            ['score' => 10, 'source' => 'self'],
            ['score' => 10, 'source' => 'self'],
            ['score' => 10, 'source' => 'academia'],
        ], null);

        // Tras 3 repasos con 10/10: intervalo 17 (6 × 2.8). Academia: round(17 × 2.9) / 2 = 25
        $this->assertSame(17, $result['steps'][2]['new_interval_days']);
        $this->assertSame(25, $result['final']['interval_days']);
        $this->assertSame('in_progress', $result['final']['status']);
    }

    public function testLongIntervalMastersTopic(): void
    {
        $final = $this->history->replay(array_fill(0, 4, ['score' => 10, 'source' => 'self']), null)['final'];

        $this->assertGreaterThanOrEqual(21, $final['interval_days']);
        $this->assertSame('mastered', $final['status']);
    }
}
