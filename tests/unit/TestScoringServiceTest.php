<?php

declare(strict_types=1);

use App\Services\TestScoringService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class TestScoringServiceTest extends CIUnitTestCase
{
    private TestScoringService $scoring;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scoring = new TestScoringService();
    }

    public function testSingleCorrectAnswer(): void
    {
        $this->assertSame('correct', $this->scoring->gradeQuestion([3], [3]));
        $this->assertSame('wrong', $this->scoring->gradeQuestion([3], [4]));
        $this->assertSame('blank', $this->scoring->gradeQuestion([3], []));
    }

    public function testMultipleCorrectRequiresExactSet(): void
    {
        $this->assertSame('correct', $this->scoring->gradeQuestion([1, 3], [3, 1]));
        $this->assertSame('wrong', $this->scoring->gradeQuestion([1, 3], [1]));
        $this->assertSame('wrong', $this->scoring->gradeQuestion([1, 3], [1, 2, 3]));
        $this->assertSame('correct', $this->scoring->gradeQuestion([1, 3], [1, 3, 3]));
    }

    public function testScoreAppliesPenalty(): void
    {
        // 70 aciertos, 30 fallos, penalización 1/3 → (70 - 10) / 100 × 10 = 6
        $this->assertSame(6.0, $this->scoring->score(70, 30, 100, 1 / 3));
        $this->assertSame(7.0, $this->scoring->score(70, 30, 100, 0.0));
        $this->assertSame(0.0, $this->scoring->score(1, 9, 10, 1.0));
        $this->assertSame(0.0, $this->scoring->score(0, 0, 0, 0.0));
    }

    public function testAccuracyToReviewScore(): void
    {
        $this->assertSame(10, $this->scoring->reviewScoreFromAccuracy(1.0));
        $this->assertSame(8, $this->scoring->reviewScoreFromAccuracy(0.8));
        $this->assertSame(8, $this->scoring->reviewScoreFromAccuracy(0.7));
        $this->assertSame(6, $this->scoring->reviewScoreFromAccuracy(0.69));
        $this->assertSame(6, $this->scoring->reviewScoreFromAccuracy(0.6));
        $this->assertSame(4, $this->scoring->reviewScoreFromAccuracy(0.5));
        $this->assertSame(2, $this->scoring->reviewScoreFromAccuracy(0.25));
        $this->assertSame(0, $this->scoring->reviewScoreFromAccuracy(0.0));
    }

    public function testGroupByTopicIgnoresUntagged(): void
    {
        $grouped = $this->scoring->groupByTopic([
            ['topic_id' => 5, 'result' => 'correct'],
            ['topic_id' => '5', 'result' => 'blank'],
            ['topic_id' => 7, 'result' => 'wrong'],
            ['topic_id' => null, 'result' => 'correct'],
        ]);

        $this->assertSame([
            5 => ['total' => 2, 'correct' => 1],
            7 => ['total' => 1, 'correct' => 0],
        ], $grouped);
    }
}
