<?php

namespace App\Report;

use App\Entity\Planet;
use App\Entity\SyncRun;
use App\Region;
use App\Repository\BaseIntervalRepository;
use App\Repository\Planet\SitesUploadRepository;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads from the database exactly what a Report's Figures need, as the in-memory ReportInput.
 */
final readonly class ReportInputLoader
{
    /** How far before the month the sync log and the Bases are read: enough to find the latest observed day before it. */
    private const int DAYS_BEFORE_MONTH = 31;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private BaseIntervalRepository $baseIntervals,
        private SitesUploadRepository $sitesUploads,
    ) {
    }

    public function load(Region $region, DateTimeImmutable $month, DateTimeImmutable $referenceDate): ReportInput
    {
        $planets = $this->planetIds($region);

        $windowStart = self::windowStart($month);
        $bases = [];
        foreach ($this->baseIntervals->findOverlapping($planets, $windowStart, $referenceDate) as $interval) {
            $bases[] = new BaseSpan(
                (int) $interval->getPlanet()->getId(),
                (int) $interval->getCompany()->getId(),
                $interval->isGhost(),
                $interval->getFirstSeenOn(),
                $interval->getLastSeenOn(),
                $interval->getClosedOn(),
            );
        }

        return new ReportInput(
            $region,
            $month,
            $referenceDate,
            $planets,
            $bases,
            $this->sitesUploads->latestUploadByPlanet($planets, $referenceDate),
            $this->days($windowStart, $referenceDate),
        );
    }

    private static function windowStart(DateTimeImmutable $month): DateTimeImmutable
    {
        return $month->modify('-' . self::DAYS_BEFORE_MONTH . ' days');
    }

    /**
     * @return list<int>
     */
    private function planetIds(Region $region): array
    {
        /** @var list<array{id: int}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('planet.id')
            ->from(Planet::class, 'planet')
            ->where('planet.region = :region')
            ->setParameter('region', $region)
            ->orderBy('planet.id')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): int => $row['id'], $rows);
    }

    /**
     * @return array<string, array<string, SyncStatus>> each logged day's dataset statuses, by Y-m-d
     */
    private function days(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $utc = new DateTimeZone('UTC');
        $days = [];
        /** @var list<SyncRun> $runs */
        $runs = $this->entityManager->createQueryBuilder()
            ->select('run', 'dataset')
            ->from(SyncRun::class, 'run')
            ->leftJoin('run.datasets', 'dataset')
            ->where('run.date >= :from')
            ->andWhere('run.date <= :to')
            ->setParameter('from', $from->setTimezone($utc), 'date_immutable')
            ->setParameter('to', $to->setTimezone($utc), 'date_immutable')
            ->orderBy('run.date')
            ->getQuery()
            ->getResult();
        foreach ($runs as $run) {
            $datasets = [];
            foreach ($run->getDatasets() as $dataset) {
                $datasets[$dataset->getName()] = $dataset->getStatus();
            }
            $days[$run->getDate()->format('Y-m-d')] = $datasets;
        }

        return $days;
    }
}
