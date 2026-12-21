<?php

namespace App\Tests\Report;

use App\Entity\Report;
use App\Region;
use App\Repository\ReportRepository;
use App\Sync\Phase\ClosePhase;
use App\Sync\Phase\MaterializePhase;
use App\Sync\Run;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;

final class ServerTimezoneTest extends DatabaseTestCase
{
    private ReportWorld $world;
    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = new ReportWorld($this->entityManager);
        $this->timezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function timezones(): iterable
    {
        yield 'UTC' => ['UTC'];
        yield 'west of UTC' => ['America/New_York'];
        yield 'east of UTC' => ['Asia/Tokyo'];
    }

    #[DataProvider('timezones')]
    public function testMaterializeAndCloseKeepToUtcDays(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $planet = $this->world->planet('HOR-1', Region::Hortus);
        $this->world->base($planet, $this->world->company('c1'), '2026-12-01');
        $this->world->upload($planet, '2026-12-01 10:00', '2026-12-01');
        $this->world->logDay('2026-11-30', SyncStatus::Ok);
        $this->entityManager->persist(new Report(Region::Hortus, self::day('2026-11-01')));
        $this->world->flush();

        $this->drive('2026-12-01');

        $november = $this->hortus('2026-11-01');
        self::assertTrue($november->isLive());
        $figure = $november->figure('planets-in-region');
        self::assertNotNull($figure);
        self::assertSame('2026-11-30', $figure->getAsOf()['sites']);
        self::assertSame(0, $figure->getValue()['settled']);
        $figure = $this->hortus('2026-12-01')->figure('planets-in-region');
        self::assertNotNull($figure);
        self::assertSame('2026-12-01', $figure->getAsOf()['sites']);
        self::assertSame(1, $figure->getValue()['settled']);
        self::assertSame([], $figure->getFlags());

        $this->drive('2026-12-02');
        self::assertTrue($this->hortus('2026-11-01')->isLive());

        $this->drive('2026-12-03');
        $november = $this->hortus('2026-11-01');
        self::assertFalse($november->isLive());
        self::assertSame('2026-12-03', $november->getClosedOn()?->format('Y-m-d'));
        self::assertTrue($this->hortus('2026-12-01')->isLive());
    }

    /**
     * Logs the day as ok, then runs Materialize and Close for it, as a sync would.
     */
    private function drive(string $date): void
    {
        self::mockTime($date . ' 06:00:00 UTC');
        $this->world->logDay($date, SyncStatus::Ok);
        $this->world->flush();

        $run = new Run(self::day($date));
        self::service(MaterializePhase::class)->run($run);
        self::service(ClosePhase::class)->run($run);
    }

    private function hortus(string $month): Report
    {
        $this->entityManager->clear();
        $report = self::service(ReportRepository::class)->findOne(Region::Hortus, self::day($month));
        self::assertNotNull($report);

        return $report;
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
