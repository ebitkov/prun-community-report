<?php

namespace App\Sync\HistorySeries;

use App\Entity\Planet;
use App\Entity\PopulationReport;
use App\FIO\Client;
use App\Repository\PopulationReportRepository;
use App\Sync\DatasetResult;
use App\Sync\ReferenceData\Listing;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * The raw POPR series: every planet's weekly population reports from FIO's `/csv/infrastructure/allreports`,
 * upserted by planet and simulation period.
 *
 * When no report is stored yet, it loads every report FIO holds (the launch backfill), in batches. After that it
 * upserts only the reports timestamped in the last RECENT_DAYS days, which is where FIO's corrections land.
 */
final readonly class PoprSync
{
    public const int RECENT_DAYS = 28;

    /** Reports written between two flushes of the backfill, which holds the whole history. */
    private const int BATCH = 1000;

    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private PopulationReportRepository $reports,
    ) {
    }

    public function name(): string
    {
        return 'popr';
    }

    /**
     * @param DateTimeImmutable $runDate the UTC day of the run
     */
    public function sync(DateTimeImmutable $runDate): DatasetResult
    {
        $backfill = $this->reports->isEmpty();
        $from = $backfill ? null : $runDate->setTime(0, 0)->modify(sprintf('-%d days', self::RECENT_DAYS));

        $planets = $this->planetIds();
        $stored = null === $from ? [] : $this->reports->findReportedFrom($from);
        $unknown = [];

        // The backfill writes in batches, all or nothing: a partial history would end the backfill for good.
        $connection = $this->entityManager->getConnection();
        if ($backfill) {
            $connection->beginTransaction();
        }
        try {
            $written = $this->write($backfill, $from, $planets, $stored, $unknown);
            if ($backfill) {
                $connection->commit();
            }
        } catch (Throwable $exception) {
            if ($backfill && $connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }

        $message = sprintf('%s %d population reports.', $backfill ? 'Backfilled' : 'Upserted', $written);
        if ([] !== $unknown) {
            $unknown = array_map('strval', array_keys($unknown));
            sort($unknown);

            return new DatasetResult(SyncStatus::Degraded, sprintf(
                '%s Skipped the reports of %d planets that are not stored: %s',
                $message,
                count($unknown),
                Listing::of($unknown),
            ));
        }

        return new DatasetResult(SyncStatus::Ok, $message);
    }

    /**
     * @param array<string, int>              $planets the stored planets' ids, by natural id
     * @param array<string, PopulationReport> $stored  the stored reports the upsert may correct, by key
     * @param array<string, true>             $unknown filled with the natural ids of planets that are not stored
     *
     * @return int how many reports were written
     */
    private function write(bool $backfill, ?DateTimeImmutable $from, array $planets, array $stored, array &$unknown): int
    {
        /** @var array<string, true> $backfilled */
        $backfilled = [];
        $written = 0;

        foreach ($this->fio->getPopulationReports() as $fioReport) {
            if (null !== $from && $fioReport->reportedAt < $from) {
                continue;
            }
            $planetId = $planets[$fioReport->planetNaturalId] ?? null;
            if (null === $planetId) {
                $unknown[$fioReport->planetNaturalId] = true;
                continue;
            }

            $key = PopulationReportRepository::key($planetId, $fioReport->simulationPeriod);
            if (isset($stored[$key])) {
                $stored[$key]->correct($fioReport);
            } elseif (isset($backfilled[$key])) {
                // FIO listed the report twice; the backfill keeps the first and holds no row to correct.
                continue;
            } else {
                $report = new PopulationReport(
                    $this->entityManager->getReference(Planet::class, $planetId),
                    $fioReport->simulationPeriod,
                    $fioReport,
                );
                $this->entityManager->persist($report);
                if ($backfill) {
                    // The backfill clears what it flushed, so it keeps only the keys in memory.
                    $backfilled[$key] = true;
                } else {
                    $stored[$key] = $report;
                }
            }
            ++$written;

            if ($backfill && 0 === $written % self::BATCH) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }
        }

        $this->entityManager->flush();
        if ($backfill) {
            $this->entityManager->clear();
        }

        return $written;
    }

    /**
     * @return array<string, int> the stored planets' ids, by natural id
     */
    private function planetIds(): array
    {
        /** @var list<array{id: int, naturalId: string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('planet.id', 'planet.naturalId')
            ->from(Planet::class, 'planet')
            ->getQuery()
            ->getArrayResult();

        $ids = [];
        foreach ($rows as $row) {
            $ids[$row['naturalId']] = (int) $row['id'];
        }

        return $ids;
    }
}
