<?php

namespace App\Tests\Report;

use App\Entity\Company;
use App\Entity\Planet;
use App\Entity\Report;
use App\Region;
use App\Report\Figures;
use App\Report\Materializer;
use App\Report\ReportInputLoader;
use App\Report\ReportStatus;
use App\Repository\ReportRepository;
use App\Sync\Phase\ClosePhase;
use App\Sync\Phase\MaterializePhase;
use App\Sync\Run;
use App\Sync\SyncRunLog;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use App\Tests\Report\Fake\LateFigure;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

final class ClosePhaseTest extends DatabaseTestCase
{
    private ReportWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new ReportWorld($this->entityManager);
    }

    public function testClosesOnTheFirstOkRunOnOrAfterTheThird(): void
    {
        $this->liveReport('2026-11-01');
        $this->drive('2026-12-02', SyncStatus::Ok);
        self::assertTrue($this->november()->isLive());

        $this->drive('2026-12-03', SyncStatus::Ok);

        self::assertSame(ReportStatus::Closed, $this->november()->getStatus());
        self::assertSame('2026-12-03', $this->november()->getClosedOn()?->format('Y-m-d'));
    }

    public function testAFailedRunNeverCloses(): void
    {
        $this->liveReport('2026-11-01');

        $this->drive('2026-12-03', SyncStatus::Failed);

        self::assertTrue($this->november()->isLive());
    }

    public function testADegradedRunNeverCloses(): void
    {
        $this->liveReport('2026-11-01');

        $this->drive('2026-12-03', SyncStatus::Degraded);

        self::assertTrue($this->november()->isLive());
    }

    public function testARunWhoseMaterializeFailedDoesNotClose(): void
    {
        $this->liveReport('2026-11-01');
        $this->world->logDay('2026-12-03', SyncStatus::Ok);
        $this->world->flush();
        $run = new Run(self::day('2026-12-03'));
        $run->record('materialize', SyncStatus::Failed);

        $this->close($run);

        self::assertTrue($this->november()->isLive());
    }

    public function testAFailingStreakAcrossTheThirdClosesOnTheFirstOkRun(): void
    {
        $this->liveReport('2026-11-01');
        foreach (['2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05'] as $day) {
            $this->drive($day, SyncStatus::Failed);
        }
        self::assertTrue($this->november()->isLive());

        $this->drive('2026-12-06', SyncStatus::Ok);

        self::assertSame(ReportStatus::Closed, $this->november()->getStatus());
        self::assertSame('2026-12-06', $this->november()->getClosedOn()?->format('Y-m-d'));
    }

    public function testFebruaryClosesOnTheThirdOfMarch(): void
    {
        $this->liveReport('2027-02-01');

        $this->drive('2027-03-02', SyncStatus::Ok);
        self::assertTrue($this->hortus('2027-02-01')->isLive());

        $this->drive('2027-03-03', SyncStatus::Ok);
        self::assertSame(ReportStatus::Closed, $this->hortus('2027-02-01')->getStatus());
    }

    public function testDecemberClosesInJanuary(): void
    {
        $this->liveReport('2026-12-01');

        $this->drive('2027-01-03', SyncStatus::Ok);

        self::assertSame(ReportStatus::Closed, $this->hortus('2026-12-01')->getStatus());
        self::assertSame('2027-01-03', $this->hortus('2026-12-01')->getClosedOn()?->format('Y-m-d'));
    }

    public function testTheCurrentMonthNeverCloses(): void
    {
        $this->drive('2026-12-28', SyncStatus::Ok);

        $december = $this->hortus('2026-12-01');
        self::assertTrue($december->isLive());
        self::assertNotNull($december->figure('planets-in-region'));
    }

    public function testAClosedReportIgnoresLateData(): void
    {
        $planet = $this->world->planet('HOR-1', Region::Hortus);
        $company = $this->world->company('c1');
        $this->world->flush();
        $planetId = $planet->getId();
        $companyId = $company->getId();
        $this->drive('2026-11-30', SyncStatus::Ok);
        $this->drive('2026-12-03', SyncStatus::Ok);
        self::assertSame(0, $this->november()->figure('planets-in-region')?->getValue()['settled']);

        $planet = $this->entityManager->find(Planet::class, $planetId);
        $company = $this->entityManager->find(Company::class, $companyId);
        self::assertNotNull($planet);
        self::assertNotNull($company);
        $this->world->base($planet, $company, '2026-11-15');
        $this->world->flush();
        $this->drive('2026-12-10', SyncStatus::Ok);

        self::assertSame(ReportStatus::Closed, $this->november()->getStatus());
        self::assertSame(0, $this->november()->figure('planets-in-region')?->getValue()['settled']);
    }

    public function testAFigureAddedLaterIsNotAddedToAClosedReport(): void
    {
        $this->drive('2026-11-30', SyncStatus::Ok);
        $this->drive('2026-12-03', SyncStatus::Ok);
        self::assertSame(ReportStatus::Closed, $this->november()->getStatus());

        $materialize = new MaterializePhase(
            self::service(SyncRunLog::class),
            self::service(ReportRepository::class),
            self::service(ReportInputLoader::class),
            new Materializer(new Figures([self::service(Figures::class)->get('planets-in-region'), new LateFigure()])),
            $this->entityManager,
            self::service(ClockInterface::class),
        );
        $this->world->logDay('2026-12-10', SyncStatus::Ok);
        $this->world->flush();
        $materialize->run(new Run(self::day('2026-12-10')));

        self::assertNotNull($this->hortus('2026-12-01')->figure('late-figure'));
        self::assertNull($this->november()->figure('late-figure'));
        self::assertNotNull($this->november()->figure('planets-in-region'));
    }

    public function testARerunAfterTheCloseLeavesTheClosedReportAlone(): void
    {
        $this->drive('2026-11-30', SyncStatus::Ok);
        $this->drive('2026-12-03', SyncStatus::Ok);
        $before = $this->november()->figure('planets-in-region')?->getValue();

        $run = new Run(self::day('2026-12-03'));
        $this->materialize($run);
        $this->close($run);

        self::assertSame(ReportStatus::Closed, $this->november()->getStatus());
        self::assertSame('2026-12-03', $this->november()->getClosedOn()?->format('Y-m-d'));
        self::assertSame($before, $this->november()->figure('planets-in-region')?->getValue());
    }

    public function testADebugCloseRunAfterAFailedDayClosesNothing(): void
    {
        $this->liveReport('2026-11-01');
        $this->world->logDay('2026-12-03', SyncStatus::Failed);
        $this->world->flush();

        $this->close(new Run(self::day('2026-12-03'), logged: false));

        self::assertTrue($this->november()->isLive());
    }

    /**
     * Logs the day (once), then runs Materialize and Close for it, as a sync would.
     */
    private function drive(string $date, SyncStatus $status): void
    {
        self::mockTime($date . ' 06:00:00 UTC');
        $this->world->logDay($date, $status);
        $this->world->flush();

        $run = new Run(self::day($date));
        $this->materialize($run);
        $this->close($run);
    }

    private function liveReport(string $month): void
    {
        foreach (Region::cases() as $region) {
            $this->entityManager->persist(new Report($region, self::day($month)));
        }
        $this->world->flush();
    }

    private function materialize(Run $run): void
    {
        self::service(MaterializePhase::class)->run($run);
    }

    private function close(Run $run): void
    {
        self::service(ClosePhase::class)->run($run);
    }

    private function november(): Report
    {
        return $this->hortus('2026-11-01');
    }

    private function hortus(string $month): Report
    {
        $this->entityManager->clear();
        $report = self::service(ReportRepository::class)->findOne(Region::Hortus, self::day($month));
        self::assertNotNull($report);

        return $report;
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
