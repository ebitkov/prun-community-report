<?php

namespace App\Repository;

use App\Entity\Report;
use App\Region;
use App\Report\ReportStatus;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Report>
 */
class ReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    public function findOne(Region $region, DateTimeImmutable $month): ?Report
    {
        return $this->findOneBy(['region' => $region, 'month' => $month->modify('first day of this month')->setTime(0, 0)]);
    }

    /**
     * @return list<Report>
     */
    public function findLive(): array
    {
        return $this->findBy(['status' => ReportStatus::Live], ['region' => 'ASC', 'month' => 'ASC']);
    }

    /**
     * @return list<Report> the Region's Reports, oldest month first
     */
    public function findByRegion(Region $region): array
    {
        return $this->findBy(['region' => $region], ['month' => 'ASC']);
    }
}
