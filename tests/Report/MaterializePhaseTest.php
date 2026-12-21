<?php

namespace App\Tests\Report;

use App\Entity\Report;
use App\Region;
use App\Report\FigureResult;
use App\Repository\ReportRepository;
use App\Sync\Phase\MaterializePhase;
use App\Sync\Run;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;

final class MaterializePhaseTest extends DatabaseTestCase
{
    private ReportWorld $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new ReportWorld($this->entityManager);
    }

    public function testAFailedDayMaterializesNothing(): void
    {
        $this->world->logDay('2026-12-21', SyncStatus::Failed);
        $this->world->flush();

        $this->materialize(new Run(self::day('2026-12-21')));

        self::assertCount(0, $this->entityManager->getRepository(Report::class)->findAll());
    }

    public function testAnOkDayCreatesAndFillsTheMonthsReports(): void
    {
        $this->world->logDay('2026-12-21', SyncStatus::Ok);
        $this->world->flush();

        $this->materialize(new Run(self::day('2026-12-21')));

        $reports = $this->entityManager->getRepository(Report::class)->findAll();
        self::assertCount(count(Region::cases()), $reports);
        foreach ($reports as $report) {
            self::assertSame('2026-12-01', $report->getMonth()->format('Y-m-d'));
            self::assertNotNull($report->figure('planets-in-region'));
        }
    }

    public function testADegradedDayMaterializes(): void
    {
        $this->world->logDay('2026-12-21', SyncStatus::Degraded);
        $this->world->flush();

        $this->materialize(new Run(self::day('2026-12-21')));

        self::assertCount(count(Region::cases()), $this->entityManager->getRepository(Report::class)->findAll());
    }

    public function testADebugRunAfterAFailedDayMaterializesNothing(): void
    {
        $this->world->logDay('2026-12-21', SyncStatus::Failed);
        $this->world->flush();

        $this->materialize(new Run(self::day('2026-12-21'), logged: false));

        self::assertCount(0, $this->entityManager->getRepository(Report::class)->findAll());
    }

    public function testOnTheFirstBothMonthsAreMaterialized(): void
    {
        $planet = $this->world->planet('HOR-1', Region::Hortus);
        $company = $this->world->company('c1');
        $this->world->base($planet, $company, '2026-12-01');
        $this->world->logDay('2026-11-30', SyncStatus::Ok);
        $this->world->logDay('2026-12-01', SyncStatus::Ok);
        $this->entityManager->persist(new Report(Region::Hortus, self::day('2026-11-01')));
        $this->world->flush();

        $this->materialize(new Run(self::day('2026-12-01')));

        $repository = self::service(ReportRepository::class);
        $november = $repository->findOne(Region::Hortus, self::day('2026-11-01'));
        $december = $repository->findOne(Region::Hortus, self::day('2026-12-01'));
        self::assertNotNull($november);
        self::assertNotNull($december);

        $figure = $november->figure('planets-in-region');
        self::assertNotNull($figure);
        self::assertSame('2026-11-30', $figure->getAsOf()['sites']);
        self::assertSame(0, $figure->getValue()['settled']);

        $figure = $december->figure('planets-in-region');
        self::assertNotNull($figure);
        self::assertSame('2026-12-01', $figure->getAsOf()['sites']);
        self::assertSame(1, $figure->getValue()['settled']);
    }

    public function testARegionCorrectionRestatesTheLiveMonthOnly(): void
    {
        $planet = $this->world->planet('HOR-1', Region::Hortus);
        $company = $this->world->company('c1');
        $this->world->base($planet, $company, '2026-11-01');
        $this->world->logDay('2026-11-30', SyncStatus::Ok);
        $this->world->logDay('2026-12-21', SyncStatus::Ok);
        $this->world->flush();

        $november = new Report(Region::Hortus, self::day('2026-11-01'));
        $november->record(
            'planets-in-region',
            new FigureResult(['settled' => 1, 'unsettled' => 0], ['sites' => self::day('2026-11-30')]),
            self::day('2026-11-30'),
        );
        $november->close(self::day('2026-12-03'));
        $this->entityManager->persist($november);

        $planet->setRegion(Region::Antares);
        $this->world->flush();

        $this->materialize(new Run(self::day('2026-12-21')));

        $repository = self::service(ReportRepository::class);
        $hortus = $repository->findOne(Region::Hortus, self::day('2026-12-01'))?->figure('planets-in-region');
        $antares = $repository->findOne(Region::Antares, self::day('2026-12-01'))?->figure('planets-in-region');
        self::assertSame(0, $hortus?->getValue()['settled']);
        self::assertSame(1, $antares?->getValue()['settled']);
        $this->entityManager->clear();
        $november = $repository->findOne(Region::Hortus, self::day('2026-11-01'));
        self::assertNotNull($november);
        self::assertFalse($november->isLive());
        self::assertSame(1, $november->figure('planets-in-region')?->getValue()['settled']);
    }

    public function testDeterminism(): void
    {
        $planet = $this->world->planet('HOR-1', Region::Hortus);
        $this->world->base($planet, $this->world->company('c1'), '2026-12-01');
        $this->world->upload($planet, '2026-12-20 10:00', '2026-12-20');
        $this->world->logDay('2026-12-21', SyncStatus::Ok);
        $this->world->flush();

        self::mockTime('2026-12-21 06:00:00 UTC');
        $this->materialize(new Run(self::day('2026-12-21')));
        $first = $this->snapshot();

        self::mockTime('2026-12-21 07:00:00 UTC');
        $this->materialize(new Run(self::day('2026-12-21')));

        self::assertSame($first, $this->snapshot());
    }

    /**
     * @return array<string, array{value: array<string, mixed>, asOf: array<string, string>, flags: list<mixed>}>
     */
    private function snapshot(): array
    {
        $this->entityManager->clear();
        $snapshot = [];
        foreach ($this->entityManager->getRepository(Report::class)->findAll() as $report) {
            foreach ($report->getFigures() as $figure) {
                $snapshot[$report->getRegion()->value . '/' . $figure->getFigure()] = [
                    'value' => $figure->getValue(),
                    'asOf' => $figure->getAsOf(),
                    'flags' => $figure->getFlags(),
                ];
            }
        }

        return $snapshot;
    }

    private function materialize(Run $run): void
    {
        self::service(MaterializePhase::class)->run($run);
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
