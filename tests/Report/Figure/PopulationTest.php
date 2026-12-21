<?php

namespace App\Tests\Report\Figure;

use App\Report\Figure\Population;
use App\Report\Flag;
use App\Report\Section;
use App\Report\Shape;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PopulationTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new Population();

        self::assertSame('population', $figure->key());
        self::assertSame(Section::Demography, $figure->section());
        self::assertSame(Shape::WeeklySeries, $figure->shape());
        self::assertSame(['popr'], $figure->sources());
        self::assertSame(['weeks' => 4, 'week_days' => 7, 'carry_forward_weeks' => 4], $figure->methodologyParameters());
    }

    public function testEachWeekSumsThePopulationPerTierAndInTotal(): void
    {
        $result = (new Population())->compute(Popr::input([1, 2], [
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 100, 'settler' => 20]),
            Popr::reading(2, '2026-12-05 10:00', ['pioneer' => 50, 'scientist' => 3]),
            Popr::reading(1, '2026-12-09 10:00', ['pioneer' => 110, 'settler' => 25]),
            Popr::reading(2, '2026-12-12 10:00', ['pioneer' => 40, 'scientist' => 4]),
        ]));

        self::assertSame(['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22'], $result->value['days']);
        self::assertSame([
            '2026-12-01' => [
                'tiers' => ['pioneer' => 150, 'settler' => 20, 'technician' => 0, 'engineer' => 0, 'scientist' => 3],
                'total' => 173,
                'planets' => 2,
                'carried' => 0,
            ],
            '2026-12-08' => [
                'tiers' => ['pioneer' => 150, 'settler' => 25, 'technician' => 0, 'engineer' => 0, 'scientist' => 4],
                'total' => 179,
                'planets' => 2,
                'carried' => 0,
            ],
        ], $result->value['weeks']);
        self::assertEquals(['popr' => new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC'))], $result->asOf);
        self::assertSame([], $result->flags);
    }

    public function testAWeekWithCarriedForwardPlanetsIsFlagged(): void
    {
        $result = (new Population())->compute(Popr::input([1, 2], [
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 100]),
            Popr::reading(2, '2026-12-05 10:00', ['pioneer' => 50]),
            Popr::reading(1, '2026-12-09 10:00', ['pioneer' => 110]),
        ]));

        self::assertSame(160, $result->value['weeks']['2026-12-08']['total']);
        self::assertSame(1, $result->value['weeks']['2026-12-08']['carried']);
        self::assertEquals([new Flag('carried_forward', ['week' => '8 December', 'count' => 1])], $result->flags);
    }

    public function testWithoutAnyPoprSyncNoWeekIsCounted(): void
    {
        $result = (new Population())->compute(Popr::input([1], [Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 100])], []));

        self::assertSame([], $result->value['weeks']);
        self::assertSame([], $result->asOf);
    }

    public function testTheSameInputGivesTheSameResult(): void
    {
        $readings = [
            Popr::reading(1, '2026-12-02 10:00', ['pioneer' => 100]),
            Popr::reading(2, '2026-12-02 10:00', ['pioneer' => 50]),
            Popr::reading(1, '2026-12-03 10:00', ['pioneer' => 70]),
        ];

        self::assertEquals(
            (new Population())->compute(Popr::input([1, 2], $readings)),
            (new Population())->compute(Popr::input([1, 2], array_reverse($readings))),
        );
    }
}
