<?php

namespace App\Tests\Report;

use App\Report\PoprWeeks;
use App\Sync\SyncStatus;
use App\Tests\Report\Figure\Popr;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PoprWeeksTest extends TestCase
{
    public function testAMonthHasFourWeeksAndTheLastRunsToItsEnd(): void
    {
        $utc = new DateTimeZone('UTC');

        self::assertSame(['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22'], PoprWeeks::weekDays(new DateTimeImmutable('2026-12-01', $utc)));
        self::assertSame(['2027-02-01', '2027-02-08', '2027-02-15', '2027-02-22'], PoprWeeks::weekDays(new DateTimeImmutable('2027-02-01', $utc)));
    }

    public function testAReportBelongsToTheWeekOfItsOwnTimestamp(): void
    {
        $weeks = PoprWeeks::of(Popr::input([1], [
            Popr::reading(1, '2026-12-07 23:59:59', ['pioneer' => 1]),
            Popr::reading(1, '2026-12-08 00:00:00', ['pioneer' => 2]),
        ], ['2026-12-31' => ['popr' => SyncStatus::Ok]], '2026-12-31'));

        self::assertSame(1, $weeks['2026-12-01']->readings[1]->population['pioneer']);
        self::assertSame(2, $weeks['2026-12-08']->readings[1]->population['pioneer']);
    }

    public function testTheLastReportOfAWeekCounts(): void
    {
        // The last week runs 22 to 31 December, long enough for two reports.
        $weeks = PoprWeeks::of(Popr::input([1], [
            Popr::reading(1, '2026-12-30 10:00', ['pioneer' => 2]),
            Popr::reading(1, '2026-12-23 10:00', ['pioneer' => 1]),
        ], ['2026-12-31' => ['popr' => SyncStatus::Ok]], '2026-12-31'));

        self::assertSame(2, $weeks['2026-12-22']->readings[1]->population['pioneer']);
        self::assertSame(0, $weeks['2026-12-22']->carried);
    }

    public function testAReportOfTheNextMonthDoesNotCount(): void
    {
        $weeks = PoprWeeks::of(Popr::input([1], [
            Popr::reading(1, '2026-12-25 10:00', ['pioneer' => 1]),
            Popr::reading(1, '2027-01-01 10:00', ['pioneer' => 2]),
        ], ['2026-12-31' => ['popr' => SyncStatus::Ok]], '2026-12-31'));

        self::assertSame(1, $weeks['2026-12-22']->readings[1]->population['pioneer']);
    }

    public function testAMissingReportIsCarriedForwardForUpToFourWeeksThenThePlanetDropsOut(): void
    {
        // Planet 1 last reports on 10 November; planet 2 reports every week.
        $readings = [Popr::reading(1, '2026-11-10 12:00', ['pioneer' => 50])];
        foreach (['2026-11-10', '2026-11-17', '2026-11-24', '2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22'] as $day) {
            $readings[] = Popr::reading(2, $day . ' 12:00', ['pioneer' => 10]);
        }
        $readings[] = Popr::reading(1, '2026-12-23 12:00', ['pioneer' => 60]);

        $weeks = PoprWeeks::of(Popr::input([1, 2], $readings, ['2026-12-31' => ['popr' => SyncStatus::Ok]], '2026-12-31'));

        // Week of 1 December: 10 November is 3 weeks back; of 8 December: exactly 4 weeks back.
        self::assertSame([1, 2], array_keys($weeks['2026-12-01']->readings));
        self::assertSame(1, $weeks['2026-12-01']->carried);
        self::assertSame(50, $weeks['2026-12-08']->readings[1]->population['pioneer']);
        self::assertSame(1, $weeks['2026-12-08']->carried);
        // Week of 15 December: more than 4 weeks back, so planet 1 drops out.
        self::assertSame([2], array_keys($weeks['2026-12-15']->readings));
        self::assertSame(0, $weeks['2026-12-15']->carried);
        // It is back once it reports again.
        self::assertSame(60, $weeks['2026-12-22']->readings[1]->population['pioneer']);
        self::assertSame(0, $weeks['2026-12-22']->carried);
    }

    public function testAWeekCountsOnceTheReportsHaveSyncedAfterItEnds(): void
    {
        $readings = [Popr::reading(1, '2026-12-02 12:00', ['pioneer' => 1])];

        self::assertSame(['2026-12-01'], array_keys(PoprWeeks::of(Popr::input([1], $readings, ['2026-12-14' => ['popr' => SyncStatus::Ok]], '2026-12-14'))));
        self::assertSame(['2026-12-01', '2026-12-08'], array_keys(PoprWeeks::of(Popr::input([1], $readings, ['2026-12-15' => ['popr' => SyncStatus::Degraded]], '2026-12-15'))));
        self::assertSame(['2026-12-01'], array_keys(PoprWeeks::of(Popr::input([1], $readings, [
            '2026-12-08' => ['popr' => SyncStatus::Ok],
            '2026-12-15' => ['popr' => SyncStatus::Failed],
        ], '2026-12-15'))));
    }

    public function testTheLastWeekCountsFromTheMonthsLastDay(): void
    {
        $readings = [Popr::reading(1, '2026-12-23 12:00', ['pioneer' => 1])];

        self::assertArrayNotHasKey('2026-12-22', PoprWeeks::of(Popr::input([1], $readings, ['2026-12-30' => ['popr' => SyncStatus::Ok]], '2026-12-30')));
        self::assertArrayHasKey('2026-12-22', PoprWeeks::of(Popr::input([1], $readings, ['2026-12-31' => ['popr' => SyncStatus::Ok]], '2026-12-31')));
    }

    public function testWithoutAnyPoprSyncNoWeekCounts(): void
    {
        self::assertSame([], PoprWeeks::of(Popr::input([1], [Popr::reading(1, '2026-12-02 12:00', ['pioneer' => 1])], [])));
    }

    public function testPlanetsOutsideTheRegionDoNotCount(): void
    {
        $weeks = PoprWeeks::of(Popr::input([1], [Popr::reading(2, '2026-12-02 12:00', ['pioneer' => 1])]));

        self::assertSame([], $weeks['2026-12-01']->readings);
    }

    public function testTheCarriedForwardReportsMayComeFromTheMonthBefore(): void
    {
        self::assertEquals(
            new DateTimeImmutable('2026-11-03', new DateTimeZone('UTC')),
            PoprWeeks::earliestCarried(new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC'))),
        );
    }
}
