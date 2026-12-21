<?php

namespace App\Repository\Planet;

use App\Entity\Planet;
use App\Entity\Planet\SitesUpload;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SitesUpload>
 */
class SitesUploadRepository extends ServiceEntityRepository
{
    /** A planet whose Site list is older than this is stale. */
    public const int STALE_AFTER_DAYS = 30;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SitesUpload::class);
    }

    /**
     * Whether the planet's Site list was stale on a day: its latest upload by then is more than 30 days older. A
     * planet with no upload by then has no Bases, so it is not stale.
     */
    public function isStale(Planet $planet, DateTimeImmutable $day): bool
    {
        $day = new DateTimeImmutable($day->format('Y-m-d'), new DateTimeZone('UTC'));

        /** @var string|null $latest */
        $latest = $this->createQueryBuilder('upload')
            ->select('MAX(upload.uploadedAt)')
            ->where('upload.planet = :planet')
            ->andWhere('upload.uploadedAt < :end')
            ->setParameter('planet', $planet)
            ->setParameter('end', $day->modify('+1 day'))
            ->getQuery()
            ->getSingleScalarResult();

        if (null === $latest) {
            return false;
        }

        $uploadedOn = new DateTimeImmutable(substr($latest, 0, 10), new DateTimeZone('UTC'));

        return $uploadedOn->diff($day)->days > self::STALE_AFTER_DAYS;
    }

    /**
     * @return array<int, DateTimeImmutable> each planet's latest upload stamp, by planet id
     */
    public function latestByPlanet(): array
    {
        $latest = [];
        /** @var list<array{planet: int, uploadedAt: string}> $rows */
        $rows = $this->createQueryBuilder('upload')
            ->select('IDENTITY(upload.planet) AS planet', 'MAX(upload.uploadedAt) AS uploadedAt')
            ->groupBy('upload.planet')
            ->getQuery()
            ->getArrayResult();
        foreach ($rows as $row) {
            $latest[(int) $row['planet']] = new DateTimeImmutable($row['uploadedAt'], new DateTimeZone('UTC'));
        }

        return $latest;
    }

    /**
     * @param list<int> $planetIds
     *
     * @return array<int, DateTimeImmutable> by planet id, the UTC day of its latest upload stamp among the uploads
     *                                       first seen on or before the day
     */
    public function latestUploadByPlanet(array $planetIds, DateTimeImmutable $observedBy): array
    {
        if ([] === $planetIds) {
            return [];
        }

        $latest = [];
        /** @var list<array{planet: int, uploadedAt: string}> $rows */
        $rows = $this->createQueryBuilder('upload')
            ->select('IDENTITY(upload.planet) AS planet', 'MAX(upload.uploadedAt) AS uploadedAt')
            ->where('upload.planet IN (:planets)')
            ->andWhere('upload.observedOn <= :observedBy')
            ->setParameter('planets', $planetIds)
            ->setParameter('observedBy', $observedBy, 'date_immutable')
            ->groupBy('upload.planet')
            ->getQuery()
            ->getArrayResult();
        foreach ($rows as $row) {
            $latest[(int) $row['planet']] = new DateTimeImmutable(substr($row['uploadedAt'], 0, 10), new DateTimeZone('UTC'));
        }

        return $latest;
    }

    /**
     * @param list<int> $planetIds
     *
     * @return list<array{planet: int, uploadedOn: string, observedOn: string}> the uploads of those planets stamped
     *         on the days from..to, plus each planet's latest one stamped before from, as UTC days (Y-m-d), by planet
     *         then stamp
     */
    public function findForDays(array $planetIds, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ([] === $planetIds) {
            return [];
        }

        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($from->format('Y-m-d'), $utc);
        $end = (new DateTimeImmutable($to->format('Y-m-d'), $utc))->modify('+1 day');

        $latestBefore = $this->getEntityManager()->createQueryBuilder()
            ->select('MAX(earlier.uploadedAt)')
            ->from(SitesUpload::class, 'earlier')
            ->where('earlier.planet = upload.planet')
            ->andWhere('earlier.uploadedAt < :start');

        /** @var list<array{planet: int|string, uploadedAt: string, observedOn: string}> $rows */
        $rows = $this->createQueryBuilder('upload')
            ->select('IDENTITY(upload.planet) AS planet', 'upload.uploadedAt', 'upload.observedOn')
            ->where('upload.planet IN (:planets)')
            ->andWhere('(upload.uploadedAt >= :start AND upload.uploadedAt < :end) OR upload.uploadedAt = (' . $latestBefore->getDQL() . ')')
            ->setParameter('planets', $planetIds)
            ->setParameter('start', $start, 'datetime_immutable')
            ->setParameter('end', $end, 'datetime_immutable')
            ->orderBy('planet')
            ->addOrderBy('upload.uploadedAt')
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn (array $row): array => [
            'planet' => (int) $row['planet'],
            'uploadedOn' => substr($row['uploadedAt'], 0, 10),
            'observedOn' => substr($row['observedOn'], 0, 10),
        ], $rows);
    }

    /**
     * The UTC day the sync first saw any upload: the first day of Snapshot history. Null before the first.
     */
    public function launchDay(): ?DateTimeImmutable
    {
        /** @var string|null $first */
        $first = $this->createQueryBuilder('upload')
            ->select('MIN(upload.observedOn)')
            ->getQuery()
            ->getSingleScalarResult();

        return null === $first ? null : new DateTimeImmutable($first, new DateTimeZone('UTC'));
    }
}
