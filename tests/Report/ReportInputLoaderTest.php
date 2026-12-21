<?php

namespace App\Tests\Report;

use App\Entity\Planet;
use App\Entity\Report;
use App\Region;
use App\Report\BaseSpan;
use App\Report\CogcSpan;
use App\Report\PlanetEnvironment;
use App\Report\PoprReading;
use App\Report\PlanetUpload;
use App\Report\ReportInput;
use App\Report\ReportInputLoader;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;

final class ReportInputLoaderTest extends DatabaseTestCase
{
    private ReportWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new ReportWorld($this->entityManager);
    }

    public function testOnlyPlanetsCurrentlyInTheRegion(): void
    {
        $hortus = $this->world->planet('HO-001a', Region::Hortus);
        $this->world->planet('AN-001a', Region::Antares);
        $this->world->planet('NO-001a', null);
        $this->world->flush();

        self::assertSame([$hortus->getId()], $this->load()->planets);

        $this->entityManager->find(Planet::class, $hortus->getId())?->setRegion(Region::Antares);
        $this->world->flush();
        $this->entityManager->clear();

        self::assertSame([], $this->load()->planets);
    }

    public function testBasesOverlappingTheMonth(): void
    {
        $planet = $this->world->planet('HO-001a', Region::Hortus);
        $company = $this->world->company('c1');
        $other = $this->world->planet('AN-001a', Region::Antares);
        $this->world->base($planet, $company, '2026-09-01', '2026-10-30');
        $this->world->base($planet, $company, '2026-10-02', '2026-12-01');
        $open = $this->world->base($planet, $company, '2026-12-10', null, true);
        $this->world->base($planet, $company, '2027-01-02');
        $this->world->base($other, $company, '2026-12-05');
        $this->world->flush();

        $bases = $this->load()->bases;

        self::assertCount(2, $bases);
        self::assertEquals(
            new BaseSpan($planet->getId(), $company->getId(), false, new DateTimeImmutable('2026-10-02'), new DateTimeImmutable('2026-10-02'), new DateTimeImmutable('2026-12-01')),
            $bases[0],
        );
        self::assertEquals(
            new BaseSpan($planet->getId(), $company->getId(), true, new DateTimeImmutable('2026-12-10'), new DateTimeImmutable('2026-12-10'), null),
            $bases[1],
        );
        self::assertNotNull($open->getId());
    }

    public function testBasesClosedBeforeTheMonthStayWhenNoDecemberDayWasObserved(): void
    {
        $planet = $this->world->planet('HO-001a', Region::Hortus);
        $company = $this->world->company('c1');
        $this->world->logDay('2026-11-28', SyncStatus::Ok);
        $this->world->base($planet, $company, '2026-11-01', '2026-11-30');
        $this->world->flush();

        $input = $this->load();

        self::assertCount(1, $input->bases);
        self::assertTrue($input->bases[0]->validOn($input->latestObservedDay('sites')));
    }

    public function testLastUploadUsesFiosStamp(): void
    {
        $planet = $this->world->planet('HO-001a', Region::Hortus);
        $this->world->upload($planet, '2026-10-01 08:00', '2026-12-01');
        $this->world->flush();

        $lastUploadOn = $this->load()->lastUploadOn;

        self::assertEquals([$planet->getId() => new DateTimeImmutable('2026-10-01', new DateTimeZone('UTC'))], $lastUploadOn);
    }

    public function testUploadsObservedAfterTheReferenceAreIgnored(): void
    {
        $planet = $this->world->planet('HO-001a', Region::Hortus);
        $this->world->upload($planet, '2026-12-05 08:00', '2026-12-05');
        $this->world->upload($planet, '2027-01-03 08:00', '2027-01-03');
        $this->world->flush();

        self::assertEquals([$planet->getId() => new DateTimeImmutable('2026-12-05', new DateTimeZone('UTC'))], $this->load()->lastUploadOn);
    }

    public function testDaysHoldTheDatasetStatusesUpToTheReference(): void
    {
        $this->world->logDay('2026-12-19', SyncStatus::Ok);
        $this->world->logDay('2026-12-20', SyncStatus::Failed);
        $this->world->logDay('2026-12-22', SyncStatus::Ok);
        $this->world->flush();

        $days = $this->load(new DateTimeImmutable('2026-12-21'))->days;

        self::assertSame([
            '2026-12-19' => ['sites' => SyncStatus::Ok],
            '2026-12-20' => ['sites' => SyncStatus::Failed],
        ], $days);
    }

    public function testEnvironmentsOfTheRegionsPlanets(): void
    {
        $planet = $this->world->planet('HO-001a', Region::Hortus)
            ->setHasSurface(false)->setTemperature(-40.5)->setGravity(0.2)->setPressure(3)->setFertility(0.25);
        $this->world->planet('AN-001a', Region::Antares);
        $this->world->flush();

        self::assertEquals(
            [$planet->getId() => new PlanetEnvironment((int) $planet->getId(), false, -40.5, 0.2, 3.0, 0.25)],
            $this->load()->environments,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function timezones(): iterable
    {
        yield 'UTC' => ['UTC'];
        yield 'west of UTC' => ['America/New_York'];
        yield 'east of UTC' => ['Asia/Tokyo'];
    }

    #[DataProvider('timezones')]
    public function testCogcPeriodsOverlappingTheMonthUpToTheReference(string $timezone): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set($timezone);
        try {
            $planet = $this->world->planet('HO-001a', Region::Hortus);
            $other = $this->world->planet('AN-001a', Region::Antares);
            $this->world->cogcPeriod($planet, '2026-11-17 12:00', '2026-11-24 12:00', 'ADVERTISING_CHEMISTRY');
            $this->world->cogcPeriod($planet, '2026-11-24 12:00', '2026-12-01 12:00', 'ADVERTISING_METALLURGY');
            $this->world->cogcPeriod($planet, '2026-12-21 12:00', '2026-12-28 12:00', 'ADVERTISING_METALLURGY');
            $this->world->cogcPeriod($planet, '2026-12-22 00:00', '2026-12-29 00:00', 'ADVERTISING_AGRICULTURE');
            $this->world->cogcPeriod($other, '2026-12-01 00:00', '2026-12-08 00:00', 'ADVERTISING_CHEMISTRY');
            $this->world->flush();

            $periods = $this->load(new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC')))->cogcPeriods;

            $utc = new DateTimeZone('UTC');
            self::assertEquals([
                new CogcSpan((int) $planet->getId(), new DateTimeImmutable('2026-11-24 12:00', $utc), new DateTimeImmutable('2026-12-01 12:00', $utc), 'ADVERTISING_METALLURGY'),
                new CogcSpan((int) $planet->getId(), new DateTimeImmutable('2026-12-21 12:00', $utc), new DateTimeImmutable('2026-12-28 12:00', $utc), 'ADVERTISING_METALLURGY'),
            ], $periods);
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testUploadsFromTheWindowWithEachPlanetsLatestBefore(): void
    {
        $planet = $this->world->planet('HO-001a', Region::Hortus);
        $quiet = $this->world->planet('HO-002a', Region::Hortus);
        $other = $this->world->planet('AN-001a', Region::Antares);
        $this->world->upload($planet, '2026-09-15 08:00', '2026-09-15');
        $this->world->upload($planet, '2026-10-20 23:00', '2026-10-21');
        $this->world->upload($planet, '2026-11-05 08:00', '2026-11-05');
        $this->world->upload($planet, '2026-12-22 08:00', '2026-12-22');
        $this->world->upload($quiet, '2026-08-01 08:00', '2026-09-15');
        $this->world->upload($other, '2026-12-01 08:00', '2026-12-01');
        $this->world->flush();

        $uploads = $this->load(new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC')))->uploads;

        $utc = new DateTimeZone('UTC');
        self::assertEquals([
            new PlanetUpload((int) $planet->getId(), new DateTimeImmutable('2026-10-20', $utc), new DateTimeImmutable('2026-10-21', $utc)),
            new PlanetUpload((int) $planet->getId(), new DateTimeImmutable('2026-11-05', $utc), new DateTimeImmutable('2026-11-05', $utc)),
            new PlanetUpload((int) $quiet->getId(), new DateTimeImmutable('2026-08-01', $utc), new DateTimeImmutable('2026-09-15', $utc)),
        ], $uploads);
    }

    public function testSnapshotsSinceTheFirstObservedUpload(): void
    {
        self::assertNull($this->load()->snapshotsSince);

        $planet = $this->world->planet('HO-001a', Region::Hortus);
        $this->world->upload($planet, '2026-08-01 08:00', '2026-09-15');
        $this->world->upload($planet, '2026-09-20 08:00', '2026-09-20');
        $this->world->flush();

        self::assertEquals(new DateTimeImmutable('2026-09-15', new DateTimeZone('UTC')), $this->load()->snapshotsSince);
    }

    public function testClosedMonthsOfTheRegion(): void
    {
        $utc = new DateTimeZone('UTC');
        $october = new Report(Region::Hortus, new DateTimeImmutable('2026-10-01', $utc));
        $october->close(new DateTimeImmutable('2026-11-03', $utc));
        $elsewhere = new Report(Region::Antares, new DateTimeImmutable('2026-10-01', $utc));
        $elsewhere->close(new DateTimeImmutable('2026-11-04', $utc));
        $this->entityManager->persist($october);
        $this->entityManager->persist($elsewhere);
        $this->entityManager->persist(new Report(Region::Hortus, new DateTimeImmutable('2026-11-01', $utc)));
        $this->world->flush();

        self::assertEquals(['2026-10' => new DateTimeImmutable('2026-11-03', $utc)], $this->load()->closedMonths);
    }

    #[DataProvider('timezones')]
    public function testPoprReadingsFromFourWeeksBeforeTheMonthUpToTheReference(string $timezone): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set($timezone);
        try {
            $planet = $this->world->planet('HO-001a', Region::Hortus);
            $other = $this->world->planet('AN-001a', Region::Antares);
            $this->world->populationReport($planet, 1, '2026-11-02 23:59:59', ['pioneer' => 1]);
            $this->world->populationReport($planet, 2, '2026-11-03 00:00:00', ['pioneer' => 2], ['pioneer' => 0.25]);
            $this->world->populationReport($planet, 3, '2026-12-21 23:59:59', ['pioneer' => 3]);
            $this->world->populationReport($planet, 4, '2026-12-22 00:00:00', ['pioneer' => 4]);
            $this->world->populationReport($other, 1, '2026-12-05 00:00:00', ['pioneer' => 5]);
            $this->world->flush();

            $readings = $this->load(new DateTimeImmutable('2026-12-21', new DateTimeZone('UTC')))->poprReadings;

            $utc = new DateTimeZone('UTC');
            $none = ['pioneer' => 0.0, 'settler' => 0.0, 'technician' => 0.0, 'engineer' => 0.0, 'scientist' => 0.0];
            self::assertEquals([
                new PoprReading((int) $planet->getId(), new DateTimeImmutable('2026-11-03 00:00:00', $utc), ['pioneer' => 2, 'settler' => 0, 'technician' => 0, 'engineer' => 0, 'scientist' => 0], ['pioneer' => 0.25] + $none, $none),
                new PoprReading((int) $planet->getId(), new DateTimeImmutable('2026-12-21 23:59:59', $utc), ['pioneer' => 3, 'settler' => 0, 'technician' => 0, 'engineer' => 0, 'scientist' => 0], $none, $none),
            ], $readings);
        } finally {
            date_default_timezone_set($original);
        }
    }

    private function load(?DateTimeImmutable $reference = null): ReportInput
    {
        $this->entityManager->clear();

        return self::service(ReportInputLoader::class)->load(
            Region::Hortus,
            new DateTimeImmutable('2026-12-01'),
            $reference ?? new DateTimeImmutable('2026-12-31'),
        );
    }
}
