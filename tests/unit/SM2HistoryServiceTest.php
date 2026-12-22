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
        // 8/10: intervalos 1 · 6 · 6 × 1,9 = 11 (la facilidad no pasa de 2,5)
        $result = $this->history->replay([
            ['score' => 8, 'source' => 'test'],
            ['score' => 8, 'source' => 'test'],
            ['score' => 8, 'source' => 'self'],
        ], null);

        $this->assertSame([1, 6, 11], array_column($result['steps'], 'new_interval_days'));
        // La facilidad tiende a la de un 8 (2,3) en vez de quedarse en el máximo
        $this->assertGreaterThan(2.3, $result['final']['ease_factor']);
        $this->assertLessThan(2.5, $result['final']['ease_factor']);
        $this->assertSame(3, $result['final']['study_count']);
        $this->assertSame('in_progress', $result['final']['status']);
    }

    public function testTestAndSelfReviewsOfTheSameDayCountAsOneWithTheTestScore(): void
    {
        // Test (nota 6) y autoevaluación (nota 8) el mismo día: un solo avance, con la nota del test
        $merged = $this->history->replay([
            ['score' => 6, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 8, 'source' => 'self', 'date' => '2026-11-21'],
        ], null);
        $single = $this->history->replay([['score' => 6, 'source' => 'test']], null);

        $this->assertSame($single['final'], $merged['final']);
        $this->assertSame(1, $merged['final']['study_count']);
        // Cada repaso conserva su nota pero guarda el resultado fusionado
        $this->assertSame([6.0, 8.0], array_column($merged['steps'], 'score'));
        $this->assertSame($merged['steps'][0]['new_interval_days'], $merged['steps'][1]['new_interval_days']);
        $this->assertSame($merged['steps'][0]['new_ease_factor'], $merged['steps'][1]['new_ease_factor']);
    }

    public function testDailyReviewsDoNotInflateTheInterval(): void
    {
        // Diez días seguidos aprobando: el tema no puede acabar a meses vista
        $reviews = [];
        foreach (range(1, 10) as $day) {
            $reviews[] = ['score' => 7, 'source' => $day % 2 ? 'test' : 'self', 'date' => sprintf('2026-11-%02d', $day)];
        }
        $result = $this->history->replay($reviews, null);

        $this->assertSame([1, 6, 6, 6, 6, 6, 6, 6, 6, 6], array_column($result['steps'], 'new_interval_days'));
        $this->assertSame(10, $result['final']['study_count']);
        $this->assertSame('in_progress', $result['final']['status']);

        // Los mismos repasos espaciados (cada vez a su tiempo) sí avanzan
        $spaced = $this->history->replay([
            ['score' => 7, 'source' => 'test', 'date' => '2026-11-01'],
            ['score' => 7, 'source' => 'test', 'date' => '2026-11-02'],
            ['score' => 7, 'source' => 'test', 'date' => '2026-11-08'],
            ['score' => 7, 'source' => 'test', 'date' => '2026-11-18'],
        ], null);
        $this->assertSame([1, 6, 10, 16], array_column($spaced['steps'], 'new_interval_days'));
    }

    public function testSelfAssessmentCannotRescueAFailedTest(): void
    {
        $reviews = [
            ['score' => 4, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 9, 'source' => 'self', 'date' => '2026-11-21'],
        ];
        $testFirst = $this->history->replay($reviews, null)['final'];
        $selfFirst = $this->history->replay(array_reverse($reviews), null)['final'];

        $this->assertSame($testFirst, $selfFirst);
        $this->assertSame(0, $testFirst['study_count']);

        // Con varios tests el mismo día cuenta el mejor; sin test, la autoevaluación
        $this->assertSame(1, $this->history->replay([
            ['score' => 4, 'source' => 'test', 'date' => '2026-11-21'],
            ['score' => 8, 'source' => 'test', 'date' => '2026-11-21'],
        ], null)['final']['study_count']);
        $this->assertSame(1, $this->history->replay([['score' => 9, 'source' => 'self', 'date' => '2026-11-21']], null)['final']['study_count']);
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

        // Tras 3 repasos con 10/10: intervalo 15 (6 × 2.5). Academia: round(15 × 2.5) / 2 = 19
        $this->assertSame(15, $result['steps'][2]['new_interval_days']);
        $this->assertSame(19, $result['final']['interval_days']);
        $this->assertSame('in_progress', $result['final']['status']);
    }

    public function testLongIntervalMastersTopic(): void
    {
        $final = $this->history->replay(array_fill(0, 4, ['score' => 10, 'source' => 'self']), null)['final'];

        $this->assertGreaterThanOrEqual(21, $final['interval_days']);
        $this->assertSame('mastered', $final['status']);
    }
}
