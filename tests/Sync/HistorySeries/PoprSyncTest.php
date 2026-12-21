<?php

namespace App\Tests\Sync\HistorySeries;

use App\Entity\Planet;
use App\Entity\PopulationReport;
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
 * The recording holds six weekly reports of Montem (OT-580b, periods 297–302, 11 November to 16 December 2026, at
 * 04:20:46 UTC) and six of Hephaestus (ZV-307c, periods 275–280, 12 November to 17 December 2026, at 05:44:11 UTC).
 */
final class PoprSyncTest extends DatabaseTestCase
{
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

    public function testPoprParsesFromTheTrimmedRecording(): void
    {
        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Ok, $run->datasets()['popr']->status);
        self::assertSame([
            'OT-580b #297 2026-11-11 04:20:46', 'OT-580b #298 2026-11-18 04:20:46', 'OT-580b #299 2026-11-25 04:20:46',
            'OT-580b #300 2026-12-02 04:20:46', 'OT-580b #301 2026-12-09 04:20:46', 'OT-580b #302 2026-12-16 04:20:46',
            'ZV-307c #275 2026-11-12 05:44:11', 'ZV-307c #276 2026-11-19 05:44:11', 'ZV-307c #277 2026-11-26 05:44:11',
            'ZV-307c #278 2026-12-03 05:44:11', 'ZV-307c #279 2026-12-10 05:44:11', 'ZV-307c #280 2026-12-17 05:44:11',
        ], $this->reports());

        $montem = $this->report('OT-580b', 302);
        self::assertSame(
            ['pioneer' => 200818, 'settler' => 124352, 'technician' => 35260, 'engineer' => 7118, 'scientist' => 337],
            $montem->getPopulation(),
        );
        self::assertSame(615, $montem->getPopulationDifference()['pioneer']);
        self::assertEqualsWithDelta(0.16984261572360992, $montem->getUnemploymentRate()['pioneer'], 1e-12);
        self::assertEqualsWithDelta(0.21348313987255096, $montem->getUnemploymentRate()['scientist'], 1e-12);
        self::assertSame(['pioneer' => 0.0, 'settler' => 0.0, 'technician' => 0.0, 'engineer' => 0.0, 'scientist' => 0.0], $montem->getOpenJobs());
        self::assertEqualsWithDelta(0.7203487157821655, $montem->getAverageHappiness()['pioneer'], 1e-12);
        self::assertSame(['LifeSupport', 'Safety', 'Health', 'Comfort', 'Culture', 'Education'], array_keys($montem->getNeedFulfillment()));
        self::assertFalse($montem->isExplorersGrace());
    }

    public function testAnEmptyDatabaseLoadsTheHistory(): void
    {
        $run = $this->day('2026-12-21');

        self::assertSame('Backfilled 12 population reports.', $run->datasets()['popr']->message);
    }

    public function testASecondRunDoesNotBackfillAgain(): void
    {
        $this->day('2026-12-21');
        // Take away every report but a recent one: only the recent ones come back.
        $this->entityManager->createQuery(sprintf(
            'DELETE FROM %s report WHERE report.simulationPeriod <> 302',
            PopulationReport::class,
        ))->execute();
        $this->entityManager->clear();

        $run = $this->day('2026-12-22');

        // From 24 November on: Montem 299–302 and Hephaestus 277–280.
        self::assertSame('Upserted 8 population reports.', $run->datasets()['popr']->message);
        self::assertSame([
            'OT-580b #299 2026-11-25 04:20:46', 'OT-580b #300 2026-12-02 04:20:46', 'OT-580b #301 2026-12-09 04:20:46',
            'OT-580b #302 2026-12-16 04:20:46',
            'ZV-307c #277 2026-11-26 05:44:11', 'ZV-307c #278 2026-12-03 05:44:11', 'ZV-307c #279 2026-12-10 05:44:11',
            'ZV-307c #280 2026-12-17 05:44:11',
        ], $this->reports());
    }

    public function testAnUpsertOverwritesACorrectedRow(): void
    {
        $this->day('2026-12-21');
        $this->serveReports(static function (array &$rows): void {
            foreach ($rows as &$row) {
                if ('OT-580b' === $row['PlanetNaturalId'] && '302' === $row['SimulationPeriod']) {
                    $row['NextPopulationPioneer'] = '200000';
                    $row['UnemploymentRatePioneer'] = '0.5';
                }
            }
        });

        $this->day('2026-12-22');

        $montem = $this->report('OT-580b', 302);
        self::assertSame(200000, $montem->getPopulation()['pioneer']);
        self::assertSame(0.5, $montem->getUnemploymentRate()['pioneer']);
        self::assertCount(12, $this->reports());
    }

    public function testRunningTheSameSyncTwiceChangesNothing(): void
    {
        $this->day('2026-12-21');
        $before = $this->rows();

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Ok, $run->status());
        self::assertSame($before, $this->rows());
    }

    public function testAPlanetThatIsNotStoredDegradesTheDataset(): void
    {
        $this->serveReports(static function (array &$rows): void {
            foreach ($rows as &$row) {
                if ('ZV-307c' === $row['PlanetNaturalId']) {
                    $row['PlanetNaturalId'] = 'XX-000a';
                }
            }
        });

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Degraded, $run->datasets()['popr']->status);
        self::assertSame(
            'Backfilled 6 population reports. Skipped the reports of 1 planets that are not stored: XX-000a',
            $run->datasets()['popr']->message,
        );
    }

    public function testARowWithAMissingValueFailsTheDatasetAndWritesNothing(): void
    {
        $this->serveReports(static function (array &$rows): void {
            $rows[3]['NextPopulationSettler'] = '';
        });

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Failed, $run->datasets()['popr']->status);
        self::assertSame('The population report has no NextPopulationSettler.', $run->datasets()['popr']->message);
        self::assertSame([], $this->reports());
    }

    public function testAnUnreachableFioFailsTheDatasetAndWritesNothing(): void
    {
        $this->fakeFio->respond(Recordings::POPULATION_REPORTS_URL, '', 503);

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Failed, $run->datasets()['popr']->status);
        self::assertSame(SyncStatus::Ok, $run->datasets()['cogc']->status);
        self::assertSame([], $this->reports());
    }

    public function testTheBackfillWritesInBatches(): void
    {
        $header = str_getcsv(self::lines()[0], escape: '');
        $row = str_getcsv(self::lines()[1], escape: '');
        $lines = [implode(',', $header)];
        for ($period = 0; $period < 2500; ++$period) {
            $row[3] = (string) $period;
            $lines[] = implode(',', $row);
        }
        $this->fakeFio->respond(Recordings::POPULATION_REPORTS_URL, implode("\r\n", $lines) . "\r\n");

        $run = $this->day('2026-12-21');

        self::assertSame('Backfilled 2500 population reports.', $run->datasets()['popr']->message);
        self::assertSame(2500, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM population_report'));
    }

    public function testABackfillThatFailsAfterABatchLeavesNothingAndRunsAgain(): void
    {
        $lines = self::lines();
        $row = str_getcsv($lines[1], escape: '');
        $csv = [$lines[0]];
        for ($period = 0; $period < 1500; ++$period) {
            $row[3] = (string) $period;
            $csv[] = implode(',', $row);
        }
        // Past the first batch: a row without its timestamp.
        $broken = $row;
        $broken[4] = '';
        $csv[] = implode(',', $broken);
        $this->fakeFio->respond(Recordings::POPULATION_REPORTS_URL, implode("\r\n", $csv) . "\r\n");

        $run = $this->day('2026-12-21');

        self::assertSame(SyncStatus::Failed, $run->datasets()['popr']->status);
        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM population_report'));

        Recordings::servePopulationReports($this->fakeFio);
        $run = $this->day('2026-12-22');

        self::assertSame('Backfilled 12 population reports.', $run->datasets()['popr']->message);
    }

    /**
     * @return list<string> the recording's lines, whatever line ending it was checked out with
     */
    private static function lines(): array
    {
        return array_values(array_filter((array) preg_split('/\r?\n/', Recordings::read('infrastructure_allreports.csv'))));
    }

    private function day(string $date): Run
    {
        $run = new Run(new DateTimeImmutable($date, new DateTimeZone('UTC')), logged: false);
        self::service(HistorySeriesPhase::class)->run($run);
        $this->entityManager->clear();

        return $run;
    }

    /**
     * @param callable(list<array<string, string>>&): void $change
     */
    private function serveReports(callable $change): void
    {
        $lines = self::lines();
        $header = str_getcsv(array_shift($lines), escape: '');
        $rows = array_map(static function (string $line) use ($header): array {
            /** @var array<string, string> */
            return array_combine($header, str_getcsv($line, escape: ''));
        }, $lines);

        $change($rows);

        $csv = implode(',', $header) . "\r\n";
        foreach ($rows as $row) {
            $csv .= implode(',', $row) . "\r\n";
        }
        $this->fakeFio->respond(Recordings::POPULATION_REPORTS_URL, $csv);
    }

    private function report(string $naturalId, int $period): PopulationReport
    {
        $planet = $this->entityManager->getRepository(Planet::class)->findOneBy(['naturalId' => $naturalId]);
        self::assertNotNull($planet);
        $report = $this->entityManager->getRepository(PopulationReport::class)->findOneBy(['planet' => $planet, 'simulationPeriod' => $period]);
        self::assertNotNull($report);

        return $report;
    }

    /**
     * @return list<string>
     */
    private function reports(): array
    {
        $reports = array_map(
            static fn (PopulationReport $r) => sprintf(
                '%s #%d %s',
                $r->getPlanet()->getNaturalId(),
                $r->getSimulationPeriod(),
                $r->getReportedAt()->format('Y-m-d H:i:s'),
            ),
            $this->entityManager->getRepository(PopulationReport::class)->findAll(),
        );
        sort($reports);

        return $reports;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        /** @var list<array<string, mixed>> */
        return $this->entityManager->getConnection()->fetchAllAssociative('SELECT * FROM population_report ORDER BY id');
    }
}
