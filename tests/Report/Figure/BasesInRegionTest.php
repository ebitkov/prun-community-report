<?php

namespace App\Tests\Report\Figure;

use App\Report\Figure\BasesInRegion;
use App\Report\Flag;
use App\Report\Section;
use App\Report\Shape;
use PHPUnit\Framework\TestCase;

class BasesInRegionTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new BasesInRegion();

        self::assertSame('bases-in-region', $figure->key());
        self::assertSame(Section::Players, $figure->section());
        self::assertSame(Shape::DailySeries, $figure->shape());
        self::assertSame('Bases', $figure->unit());
        self::assertSame(['sites'], $figure->sources());
    }

    public function testSitesClaimedByACompanyEachDay(): void
    {
        $result = (new BasesInRegion())->compute((new Snapshots())
            ->base(1, 10, '2026-11-01')
            ->base(2, 10, '2026-11-01', '2026-12-08')
            ->base(3, 11, '2026-12-05', null, true)
            ->upload(1, '2026-11-25')->upload(2, '2026-11-25')->upload(2, '2026-12-08')->upload(3, '2026-12-05')
            ->observedMonth('2026-12-15')
            ->input());

        $points = $result->value['points'];
        self::assertSame(2, $points['2026-12-04']['value']);
        self::assertSame(3, $points['2026-12-05']['value']);
        self::assertSame(2, $points['2026-12-08']['value']);
        self::assertSame(['value' => 2, 'observed' => false, 'stale_share' => 0.0], $points['2026-12-15']);
        self::assertSame([], $result->flags);
    }

    public function testAGhostFlipOnTheSameDayCountsOnce(): void
    {
        $result = (new BasesInRegion())->compute((new Snapshots())
            ->base(1, 10, '2026-11-01', '2026-12-10')
            ->base(1, 10, '2026-12-10', null, true)
            ->upload(1, '2026-12-19')
            ->observedMonth()
            ->input());

        self::assertSame(1, $result->value['points']['2026-12-09']['value']);
        self::assertSame(1, $result->value['points']['2026-12-10']['value']);
    }

    public function testTheStaleShareIsFlagged(): void
    {
        $result = (new BasesInRegion())->compute((new Snapshots())
            ->base(1, 10, '2026-10-01')
            ->base(2, 11, '2026-10-01')
            ->upload(1, '2026-12-01')
            ->upload(2, '2026-11-15')
            ->observedMonth()
            ->input());

        self::assertSame(0.0, $result->value['points']['2026-12-15']['stale_share']);
        self::assertSame(0.5, $result->value['points']['2026-12-16']['stale_share']);
        self::assertEquals([new Flag('stale_sites', ['days' => 5, 'max_percent' => 50])], $result->flags);
    }
}
