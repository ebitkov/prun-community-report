<?php

namespace App\Repository;

use App\Entity\BaseInterval;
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
}
