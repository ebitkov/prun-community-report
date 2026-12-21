<?php

namespace App\Repository;

use App\Entity\BaseInterval;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BaseInterval>
 */
class BaseIntervalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BaseInterval::class);
    }

    /**
     * @return list<BaseInterval> every open interval, with its planet and Company
     */
    public function findOpen(): array
    {
        /** @var list<BaseInterval> */
        return $this->createQueryBuilder('interval')
            ->addSelect('planet', 'company')
            ->join('interval.planet', 'planet')
            ->join('interval.company', 'company')
            ->where('interval.closedOn IS NULL')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $planetIds
     *
     * @return list<BaseInterval> the intervals on those planets that overlap the days from..to, oldest first
     */
    public function findOverlapping(array $planetIds, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ([] === $planetIds) {
            return [];
        }

        /** @var list<BaseInterval> */
        return $this->createQueryBuilder('interval')
            ->addSelect('planet', 'company')
            ->join('interval.planet', 'planet')
            ->join('interval.company', 'company')
            ->where('interval.planet IN (:planets)')
            ->andWhere('interval.firstSeenOn <= :to')
            ->andWhere('interval.closedOn IS NULL OR interval.closedOn > :from')
            ->setParameter('planets', $planetIds)
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('to', $to, 'date_immutable')
            ->orderBy('interval.id')
            ->getQuery()
            ->getResult();
    }
}
