<?php

namespace App\Tests\Report;

use App\Entity\Report;
use App\Region;
use App\Report\FigureResult;
use App\Report\Flag;
use App\Repository\ReportRepository;
use App\Tests\DatabaseTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class ReportRepositoryTest extends DatabaseTestCase
{
    public function testOneReportPerRegionAndMonth(): void
    {
        $this->entityManager->persist(new Report(Region::Hortus, new DateTimeImmutable('2026-12-01')));
        $this->entityManager->persist(new Report(Region::Hortus, new DateTimeImmutable('2026-12-15')));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testFindLiveAndByRegion(): void
    {
        $closed = new Report(Region::Hortus, new DateTimeImmutable('2026-11-01'));
        $closed->close(new DateTimeImmutable('2026-12-03'));
        $this->entityManager->persist(new Report(Region::Hortus, new DateTimeImmutable('2027-01-01')));
        $this->entityManager->persist($closed);
        $this->entityManager->persist(new Report(Region::Hortus, new DateTimeImmutable('2026-12-01')));
        $this->entityManager->persist(new Report(Region::Moria, new DateTimeImmutable('2026-12-01')));
        $this->entityManager->flush();

        $repository = $this->repository();

        self::assertSame(
            [['hortus', '2026-12'], ['hortus', '2027-01'], ['moria', '2026-12']],
            $this->keys($repository->findLive()),
        );
        self::assertSame(
            [['hortus', '2026-11'], ['hortus', '2026-12'], ['hortus', '2027-01']],
            $this->keys($repository->findByRegion(Region::Hortus)),
        );
        self::assertNotNull($repository->findOne(Region::Moria, new DateTimeImmutable('2026-12-21')));
        self::assertNull($repository->findOne(Region::Moria, new DateTimeImmutable('2026-11-01')));
    }

    public function testRecordsSurviveAReload(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-12-01'));
        $report->record(
            'planets-in-region',
            new FigureResult(['settled' => 2], ['sites' => new DateTimeImmutable('2026-12-20')], [new Flag('stale_sites', ['count' => 1])]),
            new DateTimeImmutable('2026-12-21 10:00'),
        );
        $this->entityManager->persist($report);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $figure = $this->repository()->findOne(Region::Hortus, new DateTimeImmutable('2026-12-01'))?->figure('planets-in-region');

        self::assertNotNull($figure);
        self::assertSame(['settled' => 2], $figure->getValue());
        self::assertSame(['sites' => '2026-12-20'], $figure->getAsOf());
        self::assertSame([['key' => 'stale_sites', 'params' => ['count' => 1]]], $figure->getFlags());
        self::assertSame('2026-12-21 10:00', $figure->getComputedAt()->format('Y-m-d H:i'));
    }

    private function repository(): ReportRepository
    {
        return self::service(ReportRepository::class);
    }

    /**
     * @param list<Report> $reports
     *
     * @return list<array{string, string}>
     */
    private function keys(array $reports): array
    {
        return array_map(static fn (Report $r): array => [$r->getRegion()->value, $r->getMonth()->format('Y-m')], $reports);
    }
}
