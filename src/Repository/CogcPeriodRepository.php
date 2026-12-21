<?php

namespace App\Repository;

use App\Entity\CogcPeriod;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CogcPeriod>
 */
class CogcPeriodRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CogcPeriod::class);
    }

    public function isEmpty(): bool
    {
        return null === $this->createQueryBuilder('period')
            ->select('period.id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return array<string, CogcPeriod> the stored periods that start at or after the moment, or every period
     *                                   when it is null, by key()
     */
    public function findStartingFrom(?DateTimeImmutable $from): array
    {
        $query = $this->createQueryBuilder('period')
            ->addSelect('planet')
            ->join('period.planet', 'planet');
        if (null !== $from) {
            $query->where('period.startsAt >= :from')->setParameter('from', $from, 'datetime_immutable');
        }
        /** @var list<CogcPeriod> $periods */
        $periods = $query->getQuery()->getResult();

        $byKey = [];
        foreach ($periods as $period) {
            $byKey[self::key((int) $period->getPlanet()->getId(), $period->getStartsAt())] = $period;
        }

        return $byKey;
    }

    /**
     * @param list<int> $planetIds
     *
     * @return list<CogcPeriod> the periods on those planets that overlap from..to, oldest first
     */
    public function findOverlapping(array $planetIds, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ([] === $planetIds) {
            return [];
        }

        /** @var list<CogcPeriod> */
        return $this->createQueryBuilder('period')
            ->addSelect('planet')
            ->join('period.planet', 'planet')
            ->where('period.planet IN (:planets)')
            ->andWhere('period.startsAt < :to')
            ->andWhere('period.endsAt > :from')
            ->setParameter('planets', $planetIds)
            ->setParameter('from', $from, 'datetime_immutable')
            ->setParameter('to', $to, 'datetime_immutable')
            ->orderBy('period.startsAt')
            ->addOrderBy('period.id')
            ->getQuery()
            ->getResult();
    }

    public static function key(int $planetId, DateTimeImmutable $startsAt): string
    {
        return $planetId . '@' . $startsAt->format('U');
    }
}
