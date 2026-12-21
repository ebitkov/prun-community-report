<?php

namespace App\Tests\Sync\HistorySeries;

use App\Entity\CogcPeriod;
use App\Sync\Phase\HistorySeriesPhase;
use App\Sync\Phase\ReferenceDataPhase;
use App\Sync\Run;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use App\Tests\Fake\FakeFio;
use App\Tests\Fake\Recordings;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The recording holds two periods of Montem (OT-580b), from 9 and 23 December 2026, and two of Hephaestus
 * (ZV-307c), from 15 and 22 November 2026; AJ-120a has none.
 */
final class CogcSyncTest extends DatabaseTestCase
{
    private const string PLANETS_URL = 'https://rest.fnar.net/planet/allplanets/full';

    private FakeFio $fakeFio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeFio = self::service(FakeFio::class);
        Recordings::serveReferenceData($this->fakeFio);
        Recordings::servePopulationReports($this->fakeFio);
        self::service(ReferenceDataPhase::class)->run(new Run(new DateTimeImmutable('2026-12-20'), logged: false));
        $this->entityManager->clear();
    }

    public function testCogcParsesFromTheTrimmedRecording(): void
    {
        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Ok, $run->datasets()['cogc']->status);
        self::assertSame([
            'OT-580b 2026-12-09 18:29:36..2026-12-16 18:29:36 ADVERTISING_CHEMISTRY',
            'OT-580b 2026-12-23 18:29:36..2026-12-30 18:29:36 ADVERTISING_CHEMISTRY',
            'ZV-307c 2026-11-15 14:36:28..2026-11-22 14:36:28 ADVERTISING_MANUFACTURING',
            'ZV-307c 2026-11-22 14:36:28..2026-11-29 14:36:28 ADVERTISING_MANUFACTURING',
        ], $this->periods());
    }

    public function testAnEmptyDatabaseLoadsTheHistory(): void
    {
        $run = $this->day('2026-12-21');

        self::assertSame('Backfilled 4 COGC periods.', $run->datasets()['cogc']->message);
        self::assertCount(2, array_filter($this->periods(), static fn (string $p) => str_starts_with($p, 'ZV-307c')));
    }

    public function testASecondRunDoesNotBackfillAgain(): void
    {
        $this->day('2026-12-21');
        // Take away an old period and a recent one: only the recent one comes back.
        $this->entityManager->createQuery('DELETE FROM ' . CogcPeriod::class . ' period')->execute();
        $this->entityManager->persist(new CogcPeriod(
            $this->planet('OT-580b'),
            new DateTimeImmutable('2026-12-23 18:29:36', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-12-30 18:29:36', new DateTimeZone('UTC')),
            'ADVERTISING_CHEMISTRY',
        ));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $run = $this->day('2026-12-22');

        self::assertSame('Upserted 2 COGC periods.', $run->datasets()['cogc']->message);
        self::assertSame([
            'OT-580b 2026-12-09 18:29:36..2026-12-16 18:29:36 ADVERTISING_CHEMISTRY',
            'OT-580b 2026-12-23 18:29:36..2026-12-30 18:29:36 ADVERTISING_CHEMISTRY',
        ], $this->periods());
    }

    public function testAnUpsertOverwritesACorrectedRow(): void
    {
        $this->day('2026-12-21');
        $this->servePlanets(static function (array &$planets): void {
            foreach ($planets as &$planet) {
                if ('OT-580b' === $planet['PlanetNaturalId']) {
                    $planet['COGCPrograms'][0]['ProgramType'] = 'ADVERTISING_METALLURGY';
                    $planet['COGCPrograms'][0]['EndEpochMs'] += 3_600_000;
                }
            }
        });

        $this->day('2026-12-22');

        self::assertSame([
            'OT-580b 2026-12-09 18:29:36..2026-12-16 19:29:36 ADVERTISING_METALLURGY',
            'OT-580b 2026-12-23 18:29:36..2026-12-30 18:29:36 ADVERTISING_CHEMISTRY',
            'ZV-307c 2026-11-15 14:36:28..2026-11-22 14:36:28 ADVERTISING_MANUFACTURING',
            'ZV-307c 2026-11-22 14:36:28..2026-11-29 14:36:28 ADVERTISING_MANUFACTURING',
        ], $this->periods());
    }

    public function testRunningTheSameSyncTwiceChangesNothing(): void
    {
        $this->day('2026-12-21');
        $before = $this->rows();

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Ok, $run->status());
        self::assertSame($before, $this->rows());
    }

    public function testAPeriodWithoutProgramIsSkipped(): void
    {
        $this->servePlanets(static function (array &$planets): void {
            foreach ($planets as &$planet) {
                if ('OT-580b' === $planet['PlanetNaturalId']) {
                    $planet['COGCPrograms'][0]['ProgramType'] = null;
                }
            }
        });

        $this->day('2026-12-21');

        self::assertCount(1, array_filter($this->periods(), static fn (string $p) => str_starts_with($p, 'OT-580b')));
    }

    public function testAPlanetThatIsNotStoredDegradesTheDataset(): void
    {
        $this->servePlanets(static function (array &$planets): void {
            foreach ($planets as &$planet) {
                if ('ZV-307c' === $planet['PlanetNaturalId']) {
                    $planet['PlanetId'] = 'unknown';
                }
            }
        });

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Degraded, $run->datasets()['cogc']->status);
        self::assertSame('Backfilled 2 COGC periods. Skipped 1 planets that are not stored: ZV-307c', $run->datasets()['cogc']->message);
    }

    public function testAnUnreachableFioFailsTheDatasetAndWritesNothing(): void
    {
        $this->fakeFio->respond(self::PLANETS_URL, '', 503);

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Failed, $run->datasets()['cogc']->status);
        self::assertSame([], $this->periods());
    }

    private function day(string $date): Run
    {
        $run = new Run(new DateTimeImmutable($date, new DateTimeZone('UTC')), logged: false);
        self::service(HistorySeriesPhase::class)->run($run);
        $this->entityManager->clear();

        return $run;
    }

    /**
     * @param callable(list<array<string, mixed>>&): void $change
     */
    private function servePlanets(callable $change): void
    {
        /** @var list<array<string, mixed>> $planets */
        $planets = json_decode(Recordings::read('planet_allplanets_full.json'), true, flags: JSON_THROW_ON_ERROR);
        $change($planets);
        $this->fakeFio->respond(self::PLANETS_URL, json_encode($planets, JSON_THROW_ON_ERROR));
    }

    private function planet(string $naturalId): \App\Entity\Planet
    {
        $planet = $this->entityManager->getRepository(\App\Entity\Planet::class)->findOneBy(['naturalId' => $naturalId]);
        self::assertNotNull($planet);

        return $planet;
    }

    /**
     * @return list<string>
     */
    private function periods(): array
    {
        $periods = array_map(
            static fn (CogcPeriod $p) => sprintf(
                '%s %s..%s %s',
                $p->getPlanet()->getNaturalId(),
                $p->getStartsAt()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                $p->getEndsAt()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                $p->getProgram(),
            ),
            $this->entityManager->getRepository(CogcPeriod::class)->findAll(),
        );
        sort($periods);

        return $periods;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        /** @var list<array<string, mixed>> */
        return $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM cogc_period ORDER BY id');
    }
}
