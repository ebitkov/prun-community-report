<?php

namespace App\Tests\Report\Figure;

use App\Report\Figure\PlayersInRegion;
use App\Report\Flag;
use App\Report\Section;
use App\Report\Shape;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PlayersInRegionTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new PlayersInRegion();

        self::assertSame('players-in-region', $figure->key());
        self::assertSame(Section::Players, $figure->section());
        self::assertSame(Shape::DailySeries, $figure->shape());
        self::assertSame('players', $figure->unit());
        self::assertSame(['sites'], $figure->sources());
        self::assertSame(['stale_sites_days' => 30], $figure->methodologyParameters());
    }

    public function testCompaniesWithAtLeastOneBaseEachDay(): void
    {
        $result = (new PlayersInRegion())->compute((new Snapshots())
            ->base(1, 10, '2026-11-01')
            ->base(2, 10, '2026-11-01')
            ->base(1, 11, '2026-12-05', '2026-12-10')
            ->upload(1, '2026-12-19')->upload(2, '2026-12-19')
            ->observedMonth()
            ->input());

        $points = $result->value['points'];
        self::assertSame(1, $points['2026-12-04']['value']);
        self::assertSame(2, $points['2026-12-05']['value']);
        self::assertSame(2, $points['2026-12-09']['value']);
        self::assertSame(1, $points['2026-12-10']['value']);
        self::assertSame(1, $points['2026-12-20']['value']);
        self::assertEquals(['sites' => new DateTimeImmutable('2026-12-20', new DateTimeZone('UTC'))], $result->asOf);
    }

    public function testEveryDayOfTheMonthIsListedButOnlyReachedDaysHavePoints(): void
    {
        $result = (new PlayersInRegion())->compute((new Snapshots())->base(1, 10, '2026-11-01')->observedMonth()->input());

        self::assertCount(31, $result->value['days']);
        self::assertSame('2026-12-01', $result->value['days'][0]);
        self::assertSame('2026-12-31', $result->value['days'][30]);
        self::assertSame('2026-12-20', $result->value['reference']);
        self::assertCount(20, $result->value['points']);
        self::assertArrayNotHasKey('2026-12-21', $result->value['points']);
    }

    public function testANotObservedDayShowsTheBridgedValue(): void
    {
        $result = (new PlayersInRegion())->compute((new Snapshots())
            ->base(1, 10, '2026-11-01')
            ->base(2, 11, '2026-12-05')
            ->upload(1, '2026-11-25')->upload(2, '2026-12-05')
            ->observedMonth('2026-12-05', '2026-12-06')
            ->day('2026-12-07', SyncStatus::Degraded)
            ->input());

        $points = $result->value['points'];
        self::assertTrue($points['2026-12-04']['observed']);
        self::assertSame(['value' => 2, 'observed' => false, 'stale_share' => 0.0], $points['2026-12-05']);
        self::assertFalse($points['2026-12-06']['observed']);
        self::assertTrue($points['2026-12-07']['observed']);
    }

    public function testNoPointsBeforeSnapshotHistoryStarts(): void
    {
        $result = (new PlayersInRegion())->compute((new Snapshots(since: '2026-12-10'))
            ->base(1, 10, '2026-12-10')
            ->upload(1, '2026-12-19')
            ->observedMonth()
            ->input());

        self::assertArrayNotHasKey('2026-12-09', $result->value['points']);
        self::assertSame(1, $result->value['points']['2026-12-10']['value']);
    }

    public function testNoSnapshotHistoryAtAll(): void
    {
        $result = (new PlayersInRegion())->compute((new Snapshots(since: null))->input());

        self::assertSame([], $result->value['points']);
        self::assertSame([], $result->asOf);
        self::assertSame([], $result->flags);
    }

    public function testEachPointCarriesTheShareOfBasesOnStalePlanets(): void
    {
        $result = (new PlayersInRegion())->compute((new Snapshots())
            ->base(1, 10, '2026-10-01')
            ->base(2, 10, '2026-10-01')
            ->base(3, 11, '2026-10-01')
            ->upload(1, '2026-11-09')
            ->upload(2, '2026-12-01')
            ->observedMonth()
            ->input());

        $points = $result->value['points'];
        // Planet 1's upload is 30 days old on 9 December, stale from the 10th; planet 3 never uploaded.
        self::assertSame(round(1 / 3, 4), $points['2026-12-09']['stale_share']);
        self::assertSame(round(2 / 3, 4), $points['2026-12-10']['stale_share']);
        self::assertEquals([new Flag('stale_sites', ['days' => 20, 'max_percent' => 67])], $result->flags);
    }
}
