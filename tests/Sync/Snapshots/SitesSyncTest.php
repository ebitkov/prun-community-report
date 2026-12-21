<?php

namespace App\Tests\Sync\Snapshots;

use App\Entity\BaseInterval;
use App\Entity\Company;
use App\Entity\Planet;
use App\FIO\FioHttpClient;
use App\Region;
use App\Repository\Planet\SitesUploadRepository;
use App\Sync\Phase\ReferenceDataPhase;
use App\Sync\Phase\SnapshotsPhase;
use App\Sync\Run;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use App\Tests\Fake\FakeFio;
use App\Tests\Fake\Recordings;
use DateTimeImmutable;

final class SitesSyncTest extends DatabaseTestCase
{
    private FakeFio $fakeFio;
    private SitesScenario $fio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFio = self::service(FakeFio::class);
        Recordings::serveReferenceData($this->fakeFio);
        self::service(ReferenceDataPhase::class)->run(new Run(new DateTimeImmutable('2026-12-20'), logged: false));
        $this->entityManager->clear();
        $this->fio = new SitesScenario($this->fakeFio);
    }

    public function testSitesParseFromTheTrimmedRecordings(): void
    {
        Recordings::serveSites($this->fakeFio);

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        self::assertSame([
            'OT-580b 005e3a1e02998a25397c27bdf92993d2 0383817ff49c62e3a1d52f1e9e12fbbc 2026-12-21..2026-12-21 open',
            'OT-580b 0086f1f22637ecb498836c35147493b5 ecdaa720e92b714f48af758340a5da73 ghost 2026-12-21..2026-12-21 open',
            'OT-580b 021dd0372f44f32964750052520cf6f3 80f7eb6a82de23d7534ebeadeb02713e 2026-12-21..2026-12-21 open',
            'OT-580b 0454dfd522874077529c6d82a80f00c7 626d4779aa55cb2d6e6c69102389b3cd 2026-12-21..2026-12-21 open',
        ], array_values(array_filter($this->intervals(), static fn (string $i) => str_starts_with($i, 'OT-580b'))));
        self::assertCount(3, array_filter($this->intervals(), static fn (string $i) => str_starts_with($i, 'ZV-307c')));

        $company = $this->entityManager->getRepository(Company::class)->findOneBy(['fioId' => '0383817ff49c62e3a1d52f1e9e12fbbc']);
        self::assertNotNull($company);
        self::assertSame(['Company 1', 'CO1'], [$company->getName(), $company->getCode()]);
    }

    public function testOnlyRegionPlanetsWithPlayerSitesAreRequested(): void
    {
        Recordings::serveSites($this->fakeFio);

        $this->day('2026-12-21');

        self::assertSame(
            [SitesScenario::SITE_COUNT_URL, $this->fio->sitesUrl('OT-580b'), $this->fio->sitesUrl('ZV-307c')],
            $this->sitesRequests(),
        );
    }

    public function testEveryV2RequestIdentifiesTheApp(): void
    {
        Recordings::serveSites($this->fakeFio);

        $this->day('2026-12-21');

        $v2 = array_filter($this->fakeFio->requests(), static fn (array $r) => str_starts_with($r['url'], 'https://api.fnar.net/'));
        self::assertNotEmpty($v2);
        foreach ($v2 as $request) {
            /** @var list<string> $headers */
            $headers = $request['options']['headers'] ?? [];
            self::assertContains('User-Agent: ' . FioHttpClient::USER_AGENT, $headers);
        }
    }

    public function testAPlanetOutsideEveryRegionIsNotRequested(): void
    {
        $this->fio->upload('AJ-120a', '2026-12-21 08:00', ['s1' => 'c1']);

        $this->day('2026-12-21');

        self::assertSame([SitesScenario::SITE_COUNT_URL], $this->sitesRequests());
        self::assertSame([], $this->intervals());
    }

    public function testEachUploadThatStillSeesABaseExtendsItsInterval(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 08:00', ['s1' => 'c1']);
        $this->day('2026-12-22');

        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-22 open'], $this->intervals());
    }

    public function testDatesComeFromFiosUploadStampNotTheRunDate(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 23:59', ['s1' => 'c1', 's2' => 'c2']);
        $this->day('2026-12-24');

        self::assertSame([
            'OT-580b s1 c1 2026-12-21..2026-12-22 open',
            'OT-580b s2 c2 2026-12-22..2026-12-22 open',
        ], $this->intervals());
    }

    public function testAnUnchangedStampMeansTheDayIsNotObserved(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-21 open'], $this->intervals());
    }

    public function testAStampWithMicrosecondsIsUnchangedWhenFioSendsItAgain(): void
    {
        $this->fio->rows('OT-580b', [self::row('s1', 'c1', 'Company c1', 'C1', '2026-12-21T08:46:31.247495Z')]);
        $this->day('2026-12-21');
        $this->fio->rows('OT-580b', [self::row('s2', 'c2', 'Company c2', 'C2', '2026-12-21T08:46:31.247495Z')]);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-21 open'], $this->intervals());
    }

    public function testAnUnchangedStampClosesNothingEvenIfTheListDiffers(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1', 's2' => 'c2']);
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        self::assertSame([
            'OT-580b s1 c1 2026-12-21..2026-12-21 open',
            'OT-580b s2 c2 2026-12-21..2026-12-21 open',
        ], $this->intervals());
    }

    public function testAFailedDayIsBridged(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $this->fio->failSiteCount();
        $this->day('2026-12-22');
        $this->fio->upload('OT-580b', '2026-12-23 08:00', ['s1' => 'c1']);
        $this->day('2026-12-23');

        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-23 open'], $this->intervals());
    }

    public function testAFailedPlanetRequestIsBridgedAndClosesNothing(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1'])
            ->upload('ZV-307c', '2026-12-21 08:00', ['s2' => 'c2']);
        $this->day('2026-12-21');
        $this->fio->fail('OT-580b')->upload('ZV-307c', '2026-12-22 08:00', ['s2' => 'c2']);
        $this->addPlanets(Region::Antares, 10);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Degraded, $run->datasets()['sites']->status);
        self::assertContains('OT-580b s1 c1 2026-12-21..2026-12-21 open', $this->intervals());
        self::assertContains('ZV-307c s2 c2 2026-12-21..2026-12-22 open', $this->intervals());
    }

    public function testAnIntervalClosesWhenAMovedStampNoLongerSeesTheBase(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', array_fill_keys(['s1', 's2', 's3', 's4', 's5'], 'c1'));
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-23 08:00', array_fill_keys(['s1', 's2', 's3', 's4'], 'c1'));

        $run = $this->day('2026-12-24');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        self::assertContains('OT-580b s5 c1 2026-12-21..2026-12-21 closed 2026-12-23', $this->intervals());
        self::assertContains('OT-580b s1 c1 2026-12-21..2026-12-23 open', $this->intervals());
    }

    public function testAPlanetDroppedFromTheSiteCountIsStillRequestedForItsOpenBases(): void
    {
        $this->addPlanets(Region::Moria, 4);
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 08:00', []);

        $this->day('2026-12-22');

        self::assertContains($this->fio->sitesUrl('OT-580b'), $this->sitesRequests());
        self::assertContains('OT-580b s1 c1 2026-12-21..2026-12-21 closed 2026-12-22', $this->intervals());
    }

    public function testAPlanetWithNoSitesAtAllIsNotObserved(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $this->fio->rows('OT-580b', []);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-21 open'], $this->intervals());
    }

    public function testACompanyChangeStartsANewInterval(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', array_fill_keys(['s1', 's2', 's3', 's4', 's5'], 'c1'));
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 08:00', ['s1' => 'c2'] + array_fill_keys(['s2', 's3', 's4', 's5'], 'c1'));

        $this->day('2026-12-22');

        self::assertContains('OT-580b s1 c1 2026-12-21..2026-12-21 closed 2026-12-22', $this->intervals());
        self::assertContains('OT-580b s1 c2 2026-12-22..2026-12-22 open', $this->intervals());
    }

    public function testAGhostPlotFlipStartsANewInterval(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', array_fill_keys(['s1', 's2', 's3', 's4', 's5'], 'c1'));
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 08:00', ['s1' => ['c1', true]] + array_fill_keys(['s2', 's3', 's4', 's5'], 'c1'));

        $this->day('2026-12-22');

        self::assertContains('OT-580b s1 c1 2026-12-21..2026-12-21 closed 2026-12-22', $this->intervals());
        self::assertContains('OT-580b s1 c1 ghost 2026-12-22..2026-12-22 open', $this->intervals());
    }

    public function testCompanyNameAndCodeAreCurrentState(): void
    {
        $this->fio->rows('OT-580b', [self::row('s1', 'c1', 'Old Name', 'OLD', '2026-12-21T08:00:00Z')]);
        $this->day('2026-12-21');
        $this->fio->rows('OT-580b', [self::row('s1', 'c1', 'New Name', 'NEW', '2026-12-22T08:00:00Z')]);
        $this->day('2026-12-22');

        $companies = $this->entityManager->getRepository(Company::class)->findAll();
        self::assertCount(1, $companies);
        self::assertSame(['New Name', 'NEW'], [$companies[0]->getName(), $companies[0]->getCode()]);
        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-22 open'], $this->intervals());
    }

    public function testACompanyWithoutACodeIsStoredWithNone(): void
    {
        $this->fio->rows('OT-580b', [self::row('s1', 'c1', 'New Company', null, '2026-12-21T08:00:00Z')]);

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
        $company = $this->entityManager->getRepository(Company::class)->findOneBy(['fioId' => 'c1']);
        self::assertNotNull($company);
        self::assertNull($company->getCode());
    }

    public function testAnEmptyDatabaseCreatesNoSnapshotHistoryBeforeLaunch(): void
    {
        $this->fio->upload('OT-580b', '2026-09-01 08:00', ['s1' => 'c1']);

        $this->day('2026-12-21');

        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-21 open'], $this->intervals());
    }

    public function testAPlanetFirstRequestedAfterLaunchStartsNoEarlierThanLaunch(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $this->fio->upload('ZV-307c', '2026-11-01 08:00', ['s2' => 'c2']);

        $this->day('2026-12-25');

        self::assertContains('ZV-307c s2 c2 2026-12-21..2026-12-21 open', $this->intervals());
    }

    public function testAPlanetsSitesAreStaleAfter30Days(): void
    {
        $this->fio->upload('OT-580b', '2026-12-01 08:00', ['s1' => 'c1']);
        $this->day('2026-12-01');
        $montem = $this->planet('OT-580b');
        $uploads = self::service(SitesUploadRepository::class);

        self::assertFalse($uploads->isStale($montem, new DateTimeImmutable('2026-12-31')));
        self::assertTrue($uploads->isStale($montem, new DateTimeImmutable('2027-01-01')));
        self::assertFalse($uploads->isStale($this->planet('ZV-307c'), new DateTimeImmutable('2027-01-01')));
    }

    public function testStalenessIsJudgedByTheUploadKnownOnTheDay(): void
    {
        $this->fio->upload('OT-580b', '2026-11-01 08:00', ['s1' => 'c1']);
        $this->day('2026-11-01');
        $this->fio->upload('OT-580b', '2026-12-15 08:00', ['s1' => 'c1']);
        $this->day('2026-12-15');
        $montem = $this->planet('OT-580b');
        $uploads = self::service(SitesUploadRepository::class);

        self::assertTrue($uploads->isStale($montem, new DateTimeImmutable('2026-12-10')));
        self::assertFalse($uploads->isStale($montem, new DateTimeImmutable('2026-12-20')));
    }

    public function testAMissingRequiredFieldFailsTheDatasetAndWritesNothing(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1']);
        $this->day('2026-12-21');
        $row = self::row('s1', 'c1', 'Company c1', 'C1', '2026-12-22T08:00:00Z');
        unset($row['OwnerId']);
        $this->fio->upload('OT-580b', '2026-12-22 08:00', ['s1' => 'c1', 's2' => 'c2'])->rows('ZV-307c', [$row]);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Failed, $run->datasets()['sites']->status);
        self::assertStringContainsString('OwnerId', (string) $run->datasets()['sites']->message);
        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-21 open'], $this->intervals());
    }

    public function testARenamedSiteCountFieldFailsTheDataset(): void
    {
        $this->fakeFio->respond(SitesScenario::SITE_COUNT_URL, '[{"PlanetIdentifier":"x","Count":1}]');

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Failed, $run->datasets()['sites']->status);
        self::assertStringContainsString('PlanetId', (string) $run->datasets()['sites']->message);
    }

    public function testAnUnreachableSiteCountFailsTheDataset(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1'])->failSiteCount();

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Failed, $run->datasets()['sites']->status);
        self::assertSame([], $this->intervals());
    }

    public function testClosingMoreThan20PercentOfARegionsOpenBasesFailsTheDataset(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', array_fill_keys(['s1', 's2', 's3', 's4', 's5'], 'c1'))
            ->upload('ZV-307c', '2026-12-21 08:00', ['a1' => 'c2']);
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 08:00', array_fill_keys(['s1', 's2', 's3'], 'c1'))
            ->upload('ZV-307c', '2026-12-22 08:00', ['a1' => 'c2', 'a2' => 'c2']);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Failed, $run->datasets()['sites']->status);
        self::assertStringContainsString('Moria', (string) $run->datasets()['sites']->message);
        self::assertSame([
            'OT-580b s1 c1 2026-12-21..2026-12-21 open',
            'OT-580b s2 c1 2026-12-21..2026-12-21 open',
            'OT-580b s3 c1 2026-12-21..2026-12-21 open',
            'OT-580b s4 c1 2026-12-21..2026-12-21 open',
            'OT-580b s5 c1 2026-12-21..2026-12-21 open',
            'ZV-307c a1 c2 2026-12-21..2026-12-21 open',
        ], $this->intervals());
    }

    public function testClosing20PercentOfARegionsOpenBasesIsAllowed(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', array_fill_keys(['s1', 's2', 's3', 's4', 's5'], 'c1'));
        $this->day('2026-12-21');
        $this->fio->upload('OT-580b', '2026-12-22 08:00', array_fill_keys(['s1', 's2', 's3', 's4'], 'c1'));

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Ok, $run->datasets()['sites']->status);
    }

    public function testMoreThan10PercentFailedRequestsFailTheDatasetAndWriteNothing(): void
    {
        $this->fio->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1'])
            ->upload('ZV-307c', '2026-12-21 08:00', ['s2' => 'c2']);
        $this->day('2026-12-21');
        $this->fio->fail('OT-580b', 429)->upload('ZV-307c', '2026-12-22 08:00', ['s2' => 'c2']);

        $run = $this->day('2026-12-22');

        self::assertSame(SyncStatus::Failed, $run->datasets()['sites']->status);
        self::assertSame(['OT-580b s1 c1 2026-12-21..2026-12-21 open', 'ZV-307c s2 c2 2026-12-21..2026-12-21 open'], $this->intervals());
    }

    public function testUpTo10PercentFailedRequestsDegradeTheDataset(): void
    {
        $this->addPlanets(Region::Moria, 9);
        $this->fio->upload('ZV-307c', '2026-12-21 08:00', ['s2' => 'c2'])->fail('OT-580b', 500);

        $run = $this->day('2026-12-21');

        $sites = $run->datasets()['sites'];
        self::assertSame(SyncStatus::Degraded, $sites->status);
        self::assertSame('1 of 11 planet requests failed: OT-580b.', $sites->message);
        self::assertContains('ZV-307c s2 c2 2026-12-21..2026-12-21 open', $this->intervals());
    }

    public function testRequestsAreThrottled(): void
    {
        Recordings::serveSites($this->fakeFio);
        $clock = self::mockTime('2026-12-21 01:00:00 UTC');

        self::service(SnapshotsPhase::class)->run(new Run(new DateTimeImmutable('2026-12-21'), logged: false));

        self::assertGreaterThanOrEqual(
            new DateTimeImmutable('2026-12-21 01:00:00.25 UTC'),
            $clock->now(),
        );
    }

    private function day(string $date): Run
    {
        self::mockTime($date . ' 01:00:00 UTC');
        $run = new Run(new DateTimeImmutable($date), logged: false);
        self::service(SnapshotsPhase::class)->run($run);
        $this->entityManager->clear();

        return $run;
    }

    /**
     * Stores more planets in a Region, each with one Base in its latest upload.
     */
    private function addPlanets(Region $region, int $count): void
    {
        $system = $this->planet('OT-580b')->getSystem();
        for ($i = 1; $i <= $count; ++$i) {
            $naturalId = sprintf('OT-580x%d', $i);
            $fioId = md5($naturalId);
            $planet = (new Planet())
                ->setFioId($fioId)
                ->setNaturalId($naturalId)
                ->setSystem($system)
                ->setGravity(1)
                ->setPressure(1)
                ->setTemperature(20)
                ->setHasSurface(true)
                ->setFertility(-1)
                ->setRegion($region);
            $this->entityManager->persist($planet);
            $this->fio->withPlanet($naturalId, $fioId)->upload($naturalId, '2026-12-21 08:00', ['x' . $i => 'cx']);
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $siteId, string $companyId, string $name, ?string $code, string $timestamp): array
    {
        return [
            'PlanetSiteId' => $siteId,
            'PlanetId' => SitesScenario::PLANETS['OT-580b'],
            'OwnerId' => $companyId,
            'OwnerName' => $name,
            'OwnerCode' => $code,
            'Type' => 'PLAYER_SITE',
            'PlotNumber' => 1,
            'Timestamp' => $timestamp,
            'GhostPlot' => false,
            'SiteId' => $siteId,
        ];
    }

    private function planet(string $naturalId): Planet
    {
        $planet = $this->entityManager->getRepository(Planet::class)->findOneBy(['naturalId' => $naturalId]);
        self::assertNotNull($planet);

        return $planet;
    }

    /**
     * @return list<string>
     */
    private function sitesRequests(): array
    {
        return array_values(array_filter(
            array_map(static fn (array $request) => $request['url'], $this->fakeFio->requests()),
            static fn (string $url) => str_starts_with($url, 'https://api.fnar.net/'),
        ));
    }

    /**
     * Every Base interval as "planet siteId companyId [ghost] firstSeenOn..lastSeenOn open|closed closedOn", sorted.
     *
     * @return list<string>
     */
    private function intervals(): array
    {
        $intervals = array_map(static fn (BaseInterval $interval) => sprintf(
            '%s %s %s%s %s..%s %s',
            $interval->getPlanet()->getNaturalId(),
            $interval->getSiteId(),
            $interval->getCompany()->getFioId(),
            $interval->isGhost() ? ' ghost' : '',
            $interval->getFirstSeenOn()->format('Y-m-d'),
            $interval->getLastSeenOn()->format('Y-m-d'),
            null === $interval->getClosedOn() ? 'open' : 'closed ' . $interval->getClosedOn()->format('Y-m-d'),
        ), $this->entityManager->getRepository(BaseInterval::class)->findAll());
        sort($intervals);

        return $intervals;
    }
}
