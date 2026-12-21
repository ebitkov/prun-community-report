<?php

namespace App\Tests\Report;

use App\Entity\Planet;
use App\Region;
use App\Report\BaseSpan;
use App\Report\ReportInput;
use App\Report\ReportInputLoader;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;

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
