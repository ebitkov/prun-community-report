<?php

namespace App\Tests\Report\Figure;

use App\Region;
use App\Report\CogcSpan;
use App\Report\Figure\CogcPrograms;
use App\Report\ReportInput;
use App\Report\Shape;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class CogcProgramsTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new CogcPrograms();

        self::assertSame('cogc-programs', $figure->key());
        self::assertSame(Shape::WeeklySeries, $figure->shape());
        self::assertSame(['cogc'], $figure->sources());
    }

    public function testTheWeeksStartOnTheFirstAndStepAWeek(): void
    {
        $utc = new DateTimeZone('UTC');

        self::assertSame(
            ['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29'],
            CogcPrograms::weekDays(new DateTimeImmutable('2026-12-01', $utc)),
        );
        self::assertSame(
            ['2027-02-01', '2027-02-08', '2027-02-15', '2027-02-22'],
            CogcPrograms::weekDays(new DateTimeImmutable('2027-02-01', $utc)),
        );
    }

    public function testEachWeekCountsThePlanetsRunningEachProgram(): void
    {
        $result = (new CogcPrograms())->compute($this->input([1, 2, 3], [
            $this->period(1, '2026-11-28 10:00', '2026-12-05 10:00', 'ADVERTISING_CHEMISTRY'),
            $this->period(1, '2026-12-05 10:00', '2026-12-12 10:00', 'ADVERTISING_METALLURGY'),
            $this->period(2, '2026-11-30 18:00', '2026-12-07 18:00', 'ADVERTISING_CHEMISTRY'),
            $this->period(3, '2026-12-03 00:00', '2026-12-10 00:00', 'WORKFORCE_PIONEERS'),
        ]));

        self::assertSame(['2026-12-01', '2026-12-08', '2026-12-15', '2026-12-22', '2026-12-29'], $result->value['days']);
        self::assertSame([
            '2026-12-01' => ['ADVERTISING_CHEMISTRY' => 2],
            '2026-12-08' => ['ADVERTISING_METALLURGY' => 1, 'WORKFORCE_PIONEERS' => 1],
            '2026-12-15' => [],
        ], $result->value['counts']);
        self::assertEquals(['cogc' => new DateTimeImmutable('2026-12-20', new DateTimeZone('UTC'))], $result->asOf);
    }

    public function testAPeriodEndingAtTheInstantDoesNotCount(): void
    {
        $result = (new CogcPrograms())->compute($this->input([1], [
            $this->period(1, '2026-11-24 00:00', '2026-12-01 00:00', 'ADVERTISING_CHEMISTRY'),
            $this->period(1, '2026-12-01 00:00', '2026-12-08 00:00', 'ADVERTISING_AGRICULTURE'),
        ]));

        self::assertSame(['ADVERTISING_AGRICULTURE' => 1], $result->value['counts']['2026-12-01']);
        self::assertSame([], $result->value['counts']['2026-12-08']);
    }

    public function testOverlappingPeriodsCountAPlanetOnce(): void
    {
        $result = (new CogcPrograms())->compute($this->input([1], [
            $this->period(1, '2026-11-28 00:00', '2026-12-05 00:00', 'ADVERTISING_CHEMISTRY'),
            $this->period(1, '2026-11-29 00:00', '2026-12-06 00:00', 'ADVERTISING_METALLURGY'),
        ]));

        self::assertSame(['ADVERTISING_METALLURGY' => 1], $result->value['counts']['2026-12-01']);
    }

    public function testPlanetsOutsideTheRegionDoNotCount(): void
    {
        $result = (new CogcPrograms())->compute($this->input([1], [
            $this->period(2, '2026-11-28 00:00', '2026-12-05 00:00', 'ADVERTISING_CHEMISTRY'),
        ]));

        self::assertSame([], $result->value['counts']['2026-12-01']);
    }

    public function testWeeksAfterTheLatestObservedDayAreLeftOut(): void
    {
        $result = (new CogcPrograms())->compute($this->input([1], [], [
            '2026-12-08' => ['cogc' => SyncStatus::Ok],
            '2026-12-15' => ['cogc' => SyncStatus::Failed],
        ]));

        self::assertSame(['2026-12-01', '2026-12-08'], array_keys($result->value['counts']));
        self::assertEquals(['cogc' => new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'))], $result->asOf);
    }

    public function testWithoutAnyCogcSyncNothingIsCounted(): void
    {
        $result = (new CogcPrograms())->compute($this->input([1], [
            $this->period(1, '2026-11-28 00:00', '2026-12-05 00:00', 'ADVERTISING_CHEMISTRY'),
        ], []));

        self::assertSame([], $result->value['counts']);
        self::assertSame([], $result->asOf);
    }

    public function testTheSameInputGivesTheSameResult(): void
    {
        $periods = [
            $this->period(1, '2026-11-28 00:00', '2026-12-05 00:00', 'ADVERTISING_CHEMISTRY'),
            $this->period(2, '2026-11-28 00:00', '2026-12-05 00:00', 'ADVERTISING_AGRICULTURE'),
        ];

        self::assertEquals(
            (new CogcPrograms())->compute($this->input([1, 2], $periods)),
            (new CogcPrograms())->compute($this->input([1, 2], array_reverse($periods))),
        );
    }

    /**
     * @param list<int>                                $planets
     * @param list<CogcSpan>                           $periods
     * @param array<string, array<string, SyncStatus>> $days
     */
    private function input(array $planets, array $periods, array $days = ['2026-12-20' => ['cogc' => SyncStatus::Ok]]): ReportInput
    {
        return new ReportInput(
            Region::Hortus,
            new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-12-20', new DateTimeZone('UTC')),
            $planets,
            [],
            [],
            $days,
            [],
            $periods,
        );
    }

    private function period(int $planet, string $start, string $end, string $program): CogcSpan
    {
        $utc = new DateTimeZone('UTC');

        return new CogcSpan($planet, new DateTimeImmutable($start, $utc), new DateTimeImmutable($end, $utc), $program);
    }
}
