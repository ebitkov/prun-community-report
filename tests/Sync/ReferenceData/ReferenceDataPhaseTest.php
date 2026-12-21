<?php

namespace App\Tests\Sync\ReferenceData;

use App\Entity\Building;
use App\Entity\Material;
use App\Entity\Planet;
use App\Entity\SyncRun;
use App\Entity\System;
use App\Entity\Workforce;
use App\Region;
use App\Sync\DailySync;
use App\Sync\DatasetResult;
use App\Sync\Phase\ReferenceDataPhase;
use App\Sync\Run;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use App\Tests\Fake\FakeFio;
use App\Tests\Fake\Recordings;
use DateTimeImmutable;

final class ReferenceDataPhaseTest extends DatabaseTestCase
{
    private FakeFio $fakeFio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFio = self::service(FakeFio::class);
        Recordings::serveReferenceData($this->fakeFio);
    }

    public function testReferenceDataParsesFromTheTrimmedRecordings(): void
    {
        $run = $this->runPhase();

        self::assertSame(
            [
                'materials' => SyncStatus::Ok,
                'systems' => SyncStatus::Ok,
                'planets' => SyncStatus::Ok,
                'buildings' => SyncStatus::Ok,
                'workforce-needs' => SyncStatus::Ok,
                'regions' => SyncStatus::Ok,
            ],
            array_map(static fn (DatasetResult $result) => $result->status, $run->datasets()),
        );

        self::assertCount(45, $this->all(Material::class));
        self::assertSame(['AJ-120', 'OT-580', 'ZV-307'], $this->naturalIds(System::class));

        $montem = $this->planet('OT-580b');
        self::assertSame('Montem', $montem->getName());
        self::assertSame('OT-580', $montem->getSystem()?->getNaturalId());
        self::assertTrue($montem->hasSurface());
        self::assertTrue($montem->hasChamberOfGlobalCommerce());
        self::assertNotEmpty($montem->getResources());

        $pp1 = $this->entityManager->getRepository(Building::class)->findOneBy(['ticker' => 'PP1']);
        self::assertNotNull($pp1);
        self::assertNotEmpty($pp1->getConstructionCosts());
        self::assertNotEmpty($pp1->getRecipes());

        $pioneers = $this->entityManager->getRepository(Workforce::class)->findOneBy(['type' => 'PIONEER']);
        self::assertNotNull($pioneers);
        self::assertNotEmpty($pioneers->getNeeds());
    }

    public function testAfterASyncEveryPlanetInTheIndexHasItsRegion(): void
    {
        $this->runPhase();

        self::assertSame(
            ['AJ-120a' => null, 'OT-580b' => Region::Moria, 'ZV-307c' => Region::Antares],
            $this->regions(),
        );
    }

    public function testASecondSyncUpdatesInPlace(): void
    {
        $this->runPhase();
        $counts = $this->counts();

        $run = $this->runPhase();

        self::assertSame(SyncStatus::Ok, $run->status());
        self::assertSame($counts, $this->counts());
    }

    public function testAPlanetMissingFromTheIndexHasNoRegion(): void
    {
        $this->serveIndex("planetNaturalId,region\nAJ-120a,\nOT-580b,moria\n");

        $run = $this->runPhase();

        self::assertNull($this->planet('ZV-307c')->getRegion());
        $regions = $run->datasets()['regions'];
        self::assertSame(SyncStatus::Ok, $regions->status);
        self::assertSame('1 planets are not in the planet index and have no Region: ZV-307c.', $regions->message);
    }

    public function testAPlanetThatDropsOutOfTheIndexLosesItsRegion(): void
    {
        $this->runPhase();
        $this->serveIndex("planetNaturalId,region\nAJ-120a,\nOT-580b,moria\n");

        $run = $this->runPhase();

        self::assertNull($this->planet('ZV-307c')->getRegion());
        self::assertSame(
            '1 planets are not in the planet index and have no Region: ZV-307c. 1 Regions changed: ZV-307c antares → none.',
            $run->datasets()['regions']->message,
        );
    }

    public function testAChangedRegionOverwritesTheStoredOneAndIsLogged(): void
    {
        $this->runPhase();
        $this->serveIndex("planetNaturalId,region\nAJ-120a,\nOT-580b,hubur\nZV-307c,antares\n");

        $run = $this->runPhase();

        self::assertSame(Region::Hubur, $this->planet('OT-580b')->getRegion());
        $regions = $run->datasets()['regions'];
        self::assertSame(SyncStatus::Ok, $regions->status);
        self::assertSame('1 Regions changed: OT-580b moria → hubur.', $regions->message);
    }

    public function testAnUnreachableFioExtensionDegradesTheRunAndKeepsTheStoredRegions(): void
    {
        $this->runPhase();
        $this->fakeFio->respond(Recordings::PLANET_INDEX_URL, '', 503);

        $run = $this->runPhase();

        self::assertSame(SyncStatus::Degraded, $run->datasets()['regions']->status);
        self::assertStringEndsWith('Kept the stored Regions.', (string) $run->datasets()['regions']->message);
        self::assertSame(
            ['AJ-120a' => null, 'OT-580b' => Region::Moria, 'ZV-307c' => Region::Antares],
            $this->regions(),
        );
    }

    public function testAnUnreachableFioExtensionFailsTheRunWhenNoRegionsAreStored(): void
    {
        $this->fakeFio->respond(Recordings::PLANET_INDEX_URL, '', 503);

        $run = $this->runPhase();

        self::assertSame(SyncStatus::Failed, $run->datasets()['regions']->status);
        self::assertStringEndsWith('No Regions are stored yet.', (string) $run->datasets()['regions']->message);
        self::assertSame(SyncStatus::Ok, $run->datasets()['planets']->status);
    }

    public function testAnInvalidIndexCountsAsUnreachable(): void
    {
        $this->runPhase();
        $this->serveIndex("planetNaturalId,region\nOT-580b,nowhere\n");

        $run = $this->runPhase();

        self::assertSame(SyncStatus::Degraded, $run->datasets()['regions']->status);
        self::assertSame(Region::Moria, $this->planet('OT-580b')->getRegion());
    }

    public function testAFailedDatasetDoesNotStopTheOnesAfterIt(): void
    {
        $this->fakeFio->respond('https://rest.fnar.net/building/allbuildings', '', 404);

        $run = $this->runPhase();

        self::assertSame(SyncStatus::Failed, $run->datasets()['buildings']->status);
        self::assertSame(SyncStatus::Ok, $run->datasets()['workforce-needs']->status);
        self::assertSame(SyncStatus::Ok, $run->datasets()['regions']->status);
    }

    public function testTheDegradedAndFailedCasesAreLoggedInTheSyncRunLog(): void
    {
        $this->fakeFio->respond(Recordings::PLANET_INDEX_URL, '', 503);
        self::mockTime('2026-12-21 01:00:00 UTC');
        self::service(DailySync::class)->runIfDue();

        self::assertSame(SyncStatus::Failed, $this->loggedRegions('2026-12-21'));

        Recordings::serveReferenceData($this->fakeFio);
        self::mockTime('2026-12-22 01:00:00 UTC');
        self::service(DailySync::class)->runIfDue();
        $this->fakeFio->respond(Recordings::PLANET_INDEX_URL, '', 503);
        self::mockTime('2026-12-23 01:00:00 UTC');
        self::service(DailySync::class)->runIfDue();

        self::assertSame(SyncStatus::Ok, $this->loggedRegions('2026-12-22'));
        self::assertSame(SyncStatus::Degraded, $this->loggedRegions('2026-12-23'));
    }

    private function runPhase(): Run
    {
        $run = new Run(new DateTimeImmutable('2026-12-21'), logged: false);
        self::service(ReferenceDataPhase::class)->run($run);
        $this->entityManager->clear();

        return $run;
    }

    private function serveIndex(string $csv): void
    {
        $this->fakeFio->respond(Recordings::PLANET_INDEX_URL, $csv);
    }

    private function planet(string $naturalId): Planet
    {
        $planet = $this->entityManager->getRepository(Planet::class)->findOneBy(['naturalId' => $naturalId]);
        self::assertNotNull($planet);

        return $planet;
    }

    /**
     * @return array<string, Region|null>
     */
    private function regions(): array
    {
        $regions = [];
        foreach ($this->entityManager->getRepository(Planet::class)->findBy([], ['naturalId' => 'ASC']) as $planet) {
            $regions[(string) $planet->getNaturalId()] = $planet->getRegion();
        }

        return $regions;
    }

    /**
     * @param class-string<System> $class
     *
     * @return list<string>
     */
    private function naturalIds(string $class): array
    {
        $ids = array_map(static fn (System $system) => (string) $system->getNaturalId(), $this->all($class));
        sort($ids);

        return $ids;
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];
        foreach ([Material::class, System::class, Planet::class, Planet\Resource::class, Building::class,
            Building\Cost::class, Building\Recipe::class, Building\Recipe\Ingredient::class, Workforce::class,
            Workforce\Need::class] as $class) {
            $counts[$class] = count($this->all($class));
        }

        return $counts;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function all(string $class): array
    {
        return $this->entityManager->getRepository($class)->findAll();
    }

    private function loggedRegions(string $date): ?SyncStatus
    {
        $this->entityManager->clear();
        $entry = $this->entityManager->getRepository(SyncRun::class)->findOneBy(['date' => new DateTimeImmutable($date)]);
        self::assertNotNull($entry);
        foreach ($entry->getDatasets() as $dataset) {
            if ('regions' === $dataset->getName()) {
                return $dataset->getStatus();
            }
        }

        return null;
    }
}
