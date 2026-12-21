<?php

namespace App\Tests\Report;

use App\Entity\Report;
use App\Region;
use App\Report\DataGaps;
use App\Report\FigureResult;
use App\Report\Figures;
use App\Report\Flag;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use App\Tests\Report\Fake\LateFigure;
use DateTimeImmutable;
use DateTimeZone;

final class DataGapsTest extends DatabaseTestCase
{
    private ReportWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new ReportWorld($this->entityManager);
    }

    public function testALiveReportHasNoNote(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-11-01'));

        self::assertNull($this->gaps()->for($report, new DateTimeImmutable('2026-11-20')));
    }

    public function testNotObservedDaysAreMissingOrFailedSitesDays(): void
    {
        $this->logMonth(except: ['2026-11-04', '2026-11-05']);
        $this->world->logDay('2026-11-04', SyncStatus::Failed);
        $this->world->flush();

        $note = $this->gaps()->for($this->closedNovember(), new DateTimeImmutable('2026-12-10'));

        self::assertNotNull($note);
        self::assertEquals(
            [self::day('2026-11-04'), self::day('2026-11-05')],
            $note->notObservedDays,
        );
        self::assertFalse($note->isEmpty());
    }

    public function testADegradedSitesDayCountsAsObserved(): void
    {
        $this->logMonth(except: ['2026-11-04']);
        $this->world->logDay('2026-11-04', SyncStatus::Degraded);
        $this->world->flush();

        $note = $this->gaps()->for($this->closedNovember(), new DateTimeImmutable('2026-12-10'));

        self::assertNotNull($note);
        self::assertTrue($note->isEmpty());
    }

    public function testFlaggedFiguresAreListed(): void
    {
        $this->logMonth();
        $this->world->flush();
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-11-01'));
        $report->record(
            'planets-in-region',
            new FigureResult(['settled' => 2], ['sites' => new DateTimeImmutable('2026-11-30')], [new Flag('stale_sites', ['count' => 1])]),
            new DateTimeImmutable('2026-12-03'),
        );
        $report->close(new DateTimeImmutable('2026-12-03'));

        $note = $this->gaps()->for($report, new DateTimeImmutable('2026-12-10'));

        self::assertNotNull($note);
        self::assertSame(['planets-in-region'], $note->flaggedFigures);
        self::assertSame([], $note->notObservedDays);
    }

    public function testAStaleMonthEndFigureIsListed(): void
    {
        $this->logMonth();
        $this->world->flush();
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-11-01'));
        $report->record('planets-in-region', new FigureResult(['settled' => 2], ['sites' => new DateTimeImmutable('2026-11-10')]), new DateTimeImmutable('2026-12-03'));
        $report->close(new DateTimeImmutable('2026-12-03'));

        $note = $this->gaps()->for($report, new DateTimeImmutable('2026-12-10'));

        self::assertSame(['planets-in-region'], $note?->flaggedFigures);
    }

    public function testACleanMonthGivesAnEmptyNote(): void
    {
        $this->logMonth();
        $this->world->flush();
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-11-01'));
        $report->record('planets-in-region', new FigureResult(['settled' => 2], ['sites' => new DateTimeImmutable('2026-11-30')]), new DateTimeImmutable('2026-12-03'));
        $report->close(new DateTimeImmutable('2026-12-03'));

        $note = $this->gaps()->for($report, new DateTimeImmutable('2026-12-10'));

        self::assertNotNull($note);
        self::assertTrue($note->isEmpty());
    }

    public function testAFigureAddedLaterDoesNotChangeAClosedReportsNote(): void
    {
        $this->logMonth(except: ['2026-11-04']);
        $this->world->flush();
        $report = $this->closedNovember();
        $withLateFigure = new DataGaps(
            new Figures([self::service(Figures::class)->get('planets-in-region'), new LateFigure()]),
            $this->entityManager,
        );

        $before = $this->gaps()->for($report, self::day('2026-12-10'));
        $after = $withLateFigure->for($report, self::day('2026-12-10'));

        self::assertEquals([self::day('2026-11-04')], $before?->notObservedDays);
        self::assertEquals($before, $after);
    }

    private function gaps(): DataGaps
    {
        return self::service(DataGaps::class);
    }

    private function closedNovember(): Report
    {
        $report = new Report(Region::Hortus, self::day('2026-11-01'));
        $report->record('planets-in-region', new FigureResult(['settled' => 2], ['sites' => self::day('2026-11-30')]), self::day('2026-12-03'));
        $report->close(new DateTimeImmutable('2026-12-03'));

        return $report;
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }

    /**
     * @param list<string> $except
     */
    private function logMonth(array $except = []): void
    {
        for ($day = 1; $day <= 30; ++$day) {
            $date = sprintf('2026-11-%02d', $day);
            if (!in_array($date, $except, true)) {
                $this->world->logDay($date, SyncStatus::Ok);
            }
        }
    }
}
