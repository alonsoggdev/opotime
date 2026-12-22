<?php

declare(strict_types=1);

use App\Libraries\StudyPlan\StudyPlanGenerator;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class StudyPlanGeneratorTest extends CIUnitTestCase
{
    // Temario de prueba: bloques con N temas, ids consecutivos desde 1
    private function topics(array $blocks): array
    {
        $topics = [];
        $id     = 0;
        foreach ($blocks as $blockId => $count) {
            for ($i = 0; $i < $count; $i++) {
                $id++;
                $topics[] = ['topic_id' => $id, 'block_id' => $blockId, 'block' => "Bloque {$blockId}", 'number' => $id, 'title' => "Tema {$id}"];
            }
        }

        return $topics;
    }

    private function generate(array $blocks, string $exam, array $extra = []): array
    {
        $topics = $this->topics($blocks);

        return (new StudyPlanGenerator())->generate([
            'plan_start'          => '2027-01-11',
            'fill_from'           => '2027-01-11',
            'exam_date'           => $exam,
            'settings'            => [],
            'exam_question_count' => 100,
            'topics'              => $topics,
            'pending_ids'         => array_column($topics, 'topic_id'),
            'fixed_days'          => [],
            'exceptions'          => [],
            'paces'               => [],
            'accuracy'            => [],
            ...$extra,
        ]);
    }

    private function newTopicIds(array $days): array
    {
        $ids = [];
        foreach ($days as $d) {
            if ($d['type'] === 'nuevo') {
                array_push($ids, ...$d['topic_ids']);
            }
        }

        return $ids;
    }

    public function testEaster(): void
    {
        $this->assertSame('2027-03-28', StudyPlanGenerator::easter(2027));
        $this->assertSame('2026-04-05', StudyPlanGenerator::easter(2026));
        $this->assertArrayHasKey('2027-03-26', StudyPlanGenerator::nationalHolidays(2027));   // Viernes Santo
        $this->assertArrayHasKey('2027-12-25', StudyPlanGenerator::nationalHolidays(2027));
    }

    public function testRelaxedPlanUsesOneTopicPerDayInOrder(): void
    {
        $result = $this->generate([1 => 10, 2 => 10], '2027-06-14');
        $days   = $result['days'];

        $this->assertSame(range(1, 20), $this->newTopicIds($days));
        $this->assertSame([], $result['unscheduled']);
        $this->assertSame([1], $days['2027-01-11']['topic_ids']);
        $this->assertSame('repaso', $days['2027-01-16']['type']);         // sábado: repaso de la semana
        $this->assertSame([1, 2, 3, 4, 5], $days['2027-01-16']['topic_ids']);
        $this->assertSame('descanso', $days['2027-01-17']['type']);       // domingo
        $this->assertSame('examen', $days['2027-06-14']['type']);
        $this->assertSame('descanso', $days['2027-06-13']['type']);

        // Al acabar el bloque 1 (tema 10, viernes 22), el sábado es simulacro del bloque
        $this->assertSame('simulacro_bloque', $days['2027-01-23']['type']);
        $this->assertSame([1], $days['2027-01-23']['block_ids']);
    }

    public function testFinalPhaseHasGrowingPartialsAndWeeklyCase(): void
    {
        $days = $this->generate([1 => 10, 2 => 10], '2027-06-14')['days'];

        $partials = array_values(array_filter($days, static fn ($d) => $d['type'] === 'simulacro_parcial'));
        $this->assertGreaterThan(2, count($partials));
        $sizes = array_column($partials, 'question_count');
        $this->assertSame(40, $sizes[0]);
        $this->assertSame(100, end($sizes));
        $sorted = $sizes;
        sort($sorted);
        $this->assertSame($sorted, $sizes);

        // Un caso práctico por semana completa de la fase final
        $weeks = [];
        foreach ($days as $date => $d) {
            if ($d['phase'] === 'consolidacion' && $d['type'] === 'caso_practico') {
                $weeks[StudyPlanGenerator::weekKey($date)] = ($weeks[StudyPlanGenerator::weekKey($date)] ?? 0) + 1;
            }
        }
        $this->assertNotEmpty($weeks);
        $this->assertSame([1], array_values(array_unique($weeks)));
    }

    public function testBlockReviewsCoverEveryTopicWithEnoughQuestions(): void
    {
        // Un bloque de 25 temas se reparte en 3 repasos; el de 8 cabe en uno
        $days    = $this->generate([1 => 25, 2 => 8], '2027-10-14')['days'];
        $reviews = array_values(array_filter($days, static fn ($d) => $d['type'] === 'repaso_bloque'));
        $this->assertGreaterThanOrEqual(4, count($reviews));

        foreach ($reviews as $d) {
            $this->assertLessThanOrEqual(StudyPlanGenerator::MAX_REVIEW_TOPICS, count($d['topic_ids']));
            $this->assertGreaterThanOrEqual(3 * count($d['topic_ids']), $d['question_count']);
        }
        // La primera vuelta pasa por todos los temas
        $seen = array_merge(...array_column(array_slice($reviews, 0, 4), 'topic_ids'));
        sort($seen);
        $this->assertSame(range(1, 33), $seen);
    }

    public function testTightPlanSpeedsUpBlocksButNeverDifficultOnes(): void
    {
        // 60 temas en ~7 semanas: a 1 por día no cabe con la reserva final
        $result = $this->generate([1 => 30, 2 => 30], '2027-03-01', [
            'paces' => [1 => ['comfort' => 'dificil', 'topics_per_day' => null]],
        ]);

        $this->assertSame(1, $result['paces'][1]['topics_per_day']);
        $this->assertSame(2, $result['paces'][2]['topics_per_day']);
        // Ningún día mezcla bloques ni pasa del ritmo
        foreach ($result['days'] as $d) {
            if ($d['type'] === 'nuevo') {
                $this->assertLessThanOrEqual(2, count($d['topic_ids']));
            }
        }
    }

    public function testImpossiblePlanReportsUnscheduledTopics(): void
    {
        $result = $this->generate([1 => 40], '2027-01-25');

        $this->assertNotSame([], $result['unscheduled']);
        $this->assertSame(40, count($result['unscheduled']) + count($this->newTopicIds($result['days'])));
    }

    public function testFixedDaysAndExceptionsAreRespected(): void
    {
        $result = $this->generate([1 => 10], '2027-04-12', [
            'pending_ids' => range(2, 10),
            'fixed_days'  => ['2027-01-13' => ['type' => 'nuevo', 'topic_ids' => [1], 'block_ids' => []]],
            'exceptions'  => ['2027-01-12' => 'festivo'],
        ]);
        $days = $result['days'];

        $this->assertArrayNotHasKey('2027-01-13', $days);   // los días fijos no se devuelven
        $this->assertSame('festivo', $days['2027-01-12']['type']);
        $this->assertSame([2], $days['2027-01-11']['topic_ids']);
        $this->assertSame(range(2, 10), $this->newTopicIds($days));
        // El repaso del sábado incluye el tema del día fijo
        $this->assertContains(1, $days['2027-01-16']['topic_ids']);
    }

    public function testSettingsAreNormalized(): void
    {
        $s = StudyPlanGenerator::settings(['weekly_pattern' => ['6' => 'nuevo', '7' => 'otro'], 'unknown' => 1]);

        $this->assertSame('nuevo', $s['weekly_pattern']['6']);
        $this->assertSame('descanso', $s['weekly_pattern']['7']);
        $this->assertSame('nuevo', $s['weekly_pattern']['1']);
        $this->assertArrayNotHasKey('unknown', $s);
    }
}
