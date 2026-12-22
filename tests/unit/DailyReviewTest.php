<?php

use App\Libraries\StudyPlan\DailyReview;
use App\Services\QuestionScheduleService;
use App\Services\TestService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Repaso mixto del día y repetición espaciada de las preguntas falladas.
 *
 * @internal
 */
final class DailyReviewTest extends CIUnitTestCase
{
    // Temas 1..$topics con $each preguntas: ids 101, 102… del tema 1, 201… del 2
    private function pool(int $topics, int $each): array
    {
        $pool = [];
        for ($t = 1; $t <= $topics; $t++) {
            for ($q = 1; $q <= $each; $q++) {
                $pool[$t][] = ['id' => $t * 100 + $q, 'last_seen' => null];
            }
        }

        return $pool;
    }

    public function testBudgetDependsOnTheTimeAndTheDay(): void
    {
        $this->assertSame(25, DailyReview::budget(null, null, 3));
        $this->assertSame(40, DailyReview::budget(null, null, 30));
        $this->assertSame(15, DailyReview::budget(null, 40, 3));
        // 120 min en un día de tema nuevo: el 30 % para repasar
        $this->assertSame(30, DailyReview::budget(120, null, 3));
        $this->assertSame(10, DailyReview::budget(20, null, 3));
        // 60 min y un test de 40 preguntas: queda para 10; con 100 preguntas, para nada
        $this->assertSame(10, DailyReview::budget(60, 40, 3));
        $this->assertSame(0, DailyReview::budget(60, 100, 3));
        $this->assertSame(60, DailyReview::budget(900, null, 3));
        // Caso práctico (sin preguntas): el repaso deja tiempo para hacerlo
        $this->assertSame(30, DailyReview::budget(120, 0, 3));
        $this->assertSame(15, DailyReview::budget(null, 0, 3));
    }

    public function testTakesTheMostOverdueTopicsAndDefersTheRest(): void
    {
        $result = DailyReview::compose(range(1, 8), $this->pool(8, 10), [], 25);

        $this->assertSame([1, 2, 3, 4, 5], array_keys($result['questions']));
        $this->assertSame([5, 5, 5, 5, 5], array_values(array_map('count', $result['questions'])));
        $this->assertSame([6, 7, 8], $result['deferred']);
    }

    public function testMixesFailedQuestionsWithoutDistortingTheTopics(): void
    {
        // 4 falladas del tema 1 (que toca), 4 del 9 (que no toca) y una sin tema
        $failed = [101 => 1, 102 => 1, 103 => 1, 104 => 1, 901 => 9, 902 => 9, 903 => 9, 904 => 9, 50 => null];
        $result = DailyReview::compose([1, 2], $this->pool(2, 20), $failed, 25);

        $this->assertCount(2, array_intersect($result['questions'][1], [101, 102, 103, 104]));
        $this->assertSame([901, 902, 50], $result['questions'][0]);
        $this->assertSame(5, $result['failed']);
        $all = array_merge(...array_values($result['questions']));
        $this->assertCount(count($all), array_unique($all));
        // Lo que sobra se completa con más preguntas de los temas, sin pasar de 10 por tema
        $this->assertSame([10, 10, 3], [count($result['questions'][1]), count($result['questions'][2]), count($result['questions'][0])]);
    }

    public function testNeverExceedsTheBudget(): void
    {
        $failed = [];
        for ($t = 1; $t <= 20; $t++) {
            for ($q = 1; $q <= 4; $q++) {
                $failed[$t * 100 + $q] = $t;
            }
        }
        foreach ([10, 15, 25, 40, 60] as $budget) {
            foreach ([0, 1, 3, 13] as $topics) {
                $result = DailyReview::compose($topics === 0 ? [] : range(1, $topics), $this->pool(max(1, $topics), 12), $failed, $budget);
                $total  = array_sum(array_map('count', $result['questions']));
                $this->assertLessThanOrEqual($budget, $total);
                if ($topics >= 3 || $budget <= 25) {
                    $this->assertSame($budget, $total);
                }
            }
        }
    }

    public function testPrefersQuestionsNotSeenRecentlyAndHandlesSmallTopics(): void
    {
        $pool = [1 => [
            ['id' => 1, 'last_seen' => '2026-12-20 10:00:00'], ['id' => 2, 'last_seen' => null], ['id' => 3, 'last_seen' => '2026-01-01 10:00:00'],
            ['id' => 4, 'last_seen' => null], ['id' => 5, 'last_seen' => null], ['id' => 6, 'last_seen' => null],
        ], 2 => [['id' => 21, 'last_seen' => null], ['id' => 22, 'last_seen' => null], ['id' => 23, 'last_seen' => null]]];
        $result = DailyReview::compose([1, 2], $pool, [21 => 2, 22 => 2, 23 => 2], 10);

        $this->assertSame([3, 1], array_slice($result['questions'][1], -2));
        // El tema 2 no cabe: solo aporta 2 falladas. Si es el que toca, entran sus 3 preguntas aunque se hayan fallado
        $this->assertSame([21, 22], $result['questions'][0]);
        $this->assertEqualsCanonicalizing([21, 22, 23], DailyReview::compose([2], $pool, [21 => 2, 22 => 2, 23 => 2], 10)['questions'][2]);
        $this->assertSame(['questions' => [], 'failed' => 0, 'deferred' => [1]], DailyReview::compose([1], $pool, [], 0));
        $this->assertSame([], DailyReview::compose([], [], [], 25)['questions']);
    }

    public function testFailedQuestionsComeBackAfter1And3And7And21Days(): void
    {
        $this->assertNull(QuestionScheduleService::advance(null, 'correct', '2026-12-01'));

        $state = QuestionScheduleService::advance(null, 'wrong', '2026-12-01');
        $dates = [];
        while ($state['due_date'] !== null) {
            $dates[] = $state['due_date'];
            $state   = QuestionScheduleService::advance($state, 'correct', $state['due_date']);
        }
        $this->assertSame(['2026-12-02', '2026-12-05', '2026-12-12', '2027-01-02'], $dates);
        $this->assertSame(1, $state['lapses']);

        // Ya aprendida: acertarla no la reprograma, fallarla sí
        $this->assertSame($state, QuestionScheduleService::advance($state, 'correct', '2027-02-01'));
        $this->assertSame(
            ['step' => 0, 'due_date' => '2027-02-02', 'lapses' => 2],
            QuestionScheduleService::advance($state, 'blank', '2027-02-01'),
        );
    }

    public function testAnsweringBeforeTheDueDateDoesNotAdvance(): void
    {
        $state = ['step' => 1, 'due_date' => '2026-12-05', 'lapses' => 1];

        $this->assertSame($state, QuestionScheduleService::advance($state, 'correct', '2026-12-03'));
        $this->assertSame(0, QuestionScheduleService::advance($state, 'wrong', '2026-12-03')['step']);
    }

    public function testBalancedTestsSpreadQuestionsAcrossTopics(): void
    {
        $rows = [];
        foreach ([1 => 50, 2 => 50, 3 => 2] as $topic => $n) {
            for ($i = 0; $i < $n; $i++) {
                $rows[] = ['id' => $topic * 100 + $i, 'topic_id' => $topic];
            }
        }
        $counts = array_count_values(array_map(static fn ($id) => intdiv($id, 100), (new TestService())->chooseBalanced($rows, 12)));
        ksort($counts);

        $this->assertSame([1 => 5, 2 => 5, 3 => 2], $counts);
        $this->assertCount(102, (new TestService())->chooseBalanced($rows, 200));
    }
}
