<?php

namespace App\Tests\Report\Figure;

use App\Report\Figure\PopulousPlanets;
use App\Report\Section;
use App\Report\Shape;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PopulousPlanetsTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new PopulousPlanets();

        self::assertSame('populous-planets', $figure->key());
        self::assertSame(Section::Demography, $figure->section());
        self::assertSame(Shape::MonthEnd, $figure->shape());
        self::assertSame(['popr'], $figure->sources());
        self::assertSame(['min_population' => 100], $figure->methodologyParameters());
    }

    public function testPlanetsWithMoreThanAHundredPeoplePerTier(): void
    {
        $result = (new PopulousPlanets())->compute(Popr::input([1, 2, 3], [
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 101, 'settler' => 100]),
            Popr::reading(2, '2026-12-03 10:00', ['pioneer' => 5000, 'settler' => 300, 'scientist' => 101]),
            Popr::reading(3, '2026-12-04 10:00', ['pioneer' => 99]),
        ]));

        self::assertSame([
            'tiers' => ['pioneer' => 2, 'settler' => 1, 'technician' => 0, 'engineer' => 0, 'scientist' => 1],
            'reporting' => 3,
        ], $result->value);
        self::assertEquals(['popr' => new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC'))], $result->asOf);
    }

    public function testTheMonthEndValueIsTheLastReportTimestampedInTheMonth(): void
    {
        $result = (new PopulousPlanets())->compute(Popr::input([1, 2], [
            Popr::reading(1, '2026-12-09 10:00', ['pioneer' => 50]),
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 500]),
            Popr::reading(1, '2027-01-02 10:00', ['pioneer' => 500]),
            // Only a report of the month before: not counted.
            Popr::reading(2, '2026-11-30 23:59:59', ['pioneer' => 500]),
        ]));

        self::assertSame(0, $result->value['tiers']['pioneer']);
        self::assertSame(1, $result->value['reporting']);
    }

    public function testPlanetsOutsideTheRegionDoNotCount(): void
    {
        $result = (new PopulousPlanets())->compute(Popr::input([1], [Popr::reading(2, '2026-12-02 10:00', ['pioneer' => 500])]));

        self::assertSame(0, $result->value['reporting']);
    }

    public function testWithoutAnyPoprSyncTheValueHasNoDate(): void
    {
        $result = (new PopulousPlanets())->compute(Popr::input([1], [], []));

        self::assertSame([], $result->asOf);
    }
}
