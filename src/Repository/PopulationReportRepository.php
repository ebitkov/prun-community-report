<?php

namespace App\Repository;

use App\Entity\PopulationReport;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PopulationReport>
 */
class PopulationReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PopulationReport::class);
    }

    public function isEmpty(): bool
    {
        return null === $this->createQueryBuilder('report')
            ->select('report.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return array<string, PopulationReport> the stored reports timestamped at or after the moment, by key()
     */
    public function findReportedFrom(DateTimeImmutable $from): array
    {
        /** @var list<PopulationReport> $reports */
        $reports = $this->createQueryBuilder('report')
            ->addSelect('planet')
            ->join('report.planet', 'planet')
            ->where('report.reportedAt >= :from')
            ->setParameter('from', $from, 'datetime_immutable')
            ->getQuery()
            ->getResult();

        $byKey = [];
        foreach ($reports as $report) {
            $byKey[self::key((int) $report->getPlanet()->getId(), $report->getSimulationPeriod())] = $report;
        }

        return $byKey;
    }

    /**
     * @param list<int> $planetIds
     *
     * @return list<PopulationReport> the reports of those planets timestamped from `from` (inclusive) to `to`
     *                                (exclusive), oldest first
     */
    public function findReportedBetween(array $planetIds, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ([] === $planetIds) {
            return [];
        }

        /** @var list<PopulationReport> */
        return $this->createQueryBuilder('report')
            ->addSelect('planet')
            ->join('report.planet', 'planet')
            ->where('report.planet IN (:planets)')
            ->andWhere('report.reportedAt >= :from')
            ->andWhere('report.reportedAt < :to')
            ->setParameter('planets', $planetIds)
            ->setParameter('from', $from, 'datetime_immutable')
            ->setParameter('to', $to, 'datetime_immutable')
            ->orderBy('report.reportedAt')
            ->addOrderBy('report.id')
            ->getQuery()
            ->getResult();
    }

    public static function key(int $planetId, int $simulationPeriod): string
    {
        return $planetId . '#' . $simulationPeriod;
    }
}
