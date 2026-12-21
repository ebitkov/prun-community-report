<?php

namespace App\Tests\Report\Figure;

use App\Report\Figure\UnemploymentOpenJobs;
use App\Report\Flag;
use App\Report\Section;
use App\Report\Shape;
use PHPUnit\Framework\TestCase;

class UnemploymentOpenJobsTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new UnemploymentOpenJobs();

        self::assertSame('unemployment-open-jobs', $figure->key());
        self::assertSame(Section::Demography, $figure->section());
        self::assertSame(Shape::WeeklySeries, $figure->shape());
        self::assertSame(['popr'], $figure->sources());
    }

    public function testTheRegionRateIsWeightedByPopulation(): void
    {
        $result = (new UnemploymentOpenJobs())->compute(Popr::input([1, 2], [
            // 900 pioneers at 10% and 100 at 50%: 140 of 1000 without a job.
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 900, 'settler' => 100], ['pioneer' => 0.1, 'settler' => 0.2], ['pioneer' => 12.4, 'settler' => 3]),
            Popr::reading(2, '2026-12-05 10:00', ['pioneer' => 100], ['pioneer' => 0.5], ['pioneer' => 0, 'technician' => 40]),
        ]));

        $week = $result->value['weeks']['2026-12-01'];
        self::assertSame(['pioneer' => 0.14, 'settler' => 0.2, 'technician' => null, 'engineer' => null, 'scientist' => null], $week['unemployment']);
        // 140 + 20 of 1100.
        self::assertSame(round(160 / 1100, 6), $week['total']);
        self::assertSame(['pioneer' => 12, 'settler' => 3, 'technician' => 40, 'engineer' => 0, 'scientist' => 0], $week['open_jobs']);
        self::assertSame(0, $week['carried']);
    }

    public function testAWeekWithCarriedForwardPlanetsIsFlagged(): void
    {
        $result = (new UnemploymentOpenJobs())->compute(Popr::input([1, 2], [
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 100], ['pioneer' => 0.1]),
            Popr::reading(2, '2026-12-05 10:00', ['pioneer' => 100], ['pioneer' => 0.3]),
            Popr::reading(1, '2026-12-09 10:00', ['pioneer' => 100], ['pioneer' => 0.1]),
        ]));

        self::assertSame(0.2, $result->value['weeks']['2026-12-08']['unemployment']['pioneer']);
        self::assertEquals([new Flag('carried_forward', ['week' => '8 December', 'count' => 1])], $result->flags);
    }

    public function testARegionWithoutReportsHasNoRate(): void
    {
        $result = (new UnemploymentOpenJobs())->compute(Popr::input([1], []));

        self::assertNull($result->value['weeks']['2026-12-01']['total']);
        self::assertSame(0, $result->value['weeks']['2026-12-01']['open_jobs']['pioneer']);
    }
}
