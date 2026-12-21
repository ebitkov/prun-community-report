<?php

namespace App\Tests\Sync;

use App\Entity\SyncRun;
use App\Sync\Run;
use App\Sync\SyncRunLog;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use DateTimeImmutable;

final class SyncRunLogTest extends DatabaseTestCase
{
    public function testARerunOnTheSameDayMergesIntoThatDay(): void
    {
        $log = self::service(SyncRunLog::class);
        $day = new DateTimeImmutable('2026-12-21');

        self::mockTime('2026-12-21 05:00:00 UTC');
        $first = new Run($day);
        $first->record('materials', SyncStatus::Ok);
        $first->record('sites', SyncStatus::Failed, 'timeout');
        $log->save($first);

        self::mockTime('2026-12-21 05:15:00 UTC');
        $rerun = new Run($day);
        $rerun->record('materials', SyncStatus::Ok);
        $rerun->record('sites', SyncStatus::Ok);
        $log->save($rerun);

        $this->entityManager->clear();
        $entries = $this->entityManager->getRepository(SyncRun::class)->findAll();
        self::assertCount(1, $entries);

        $entry = $entries[0];
        self::assertSame('2026-12-21', $entry->getDate()->format('Y-m-d'));
        self::assertSame(SyncStatus::Ok, $entry->getStatus());
        self::assertSame('2026-12-21 05:15:00', $entry->getRanAt()->format('Y-m-d H:i:s'));

        $datasets = [];
        foreach ($entry->getDatasets() as $dataset) {
            $datasets[$dataset->getName()] = [$dataset->getStatus(), $dataset->getMessage()];
        }
        ksort($datasets);
        self::assertSame(
            ['materials' => [SyncStatus::Ok, null], 'sites' => [SyncStatus::Ok, null]],
            $datasets,
        );
    }

    public function testEachDayHasItsOwnEntry(): void
    {
        $log = self::service(SyncRunLog::class);

        self::mockTime('2026-12-21 05:00:00 UTC');
        $log->save(new Run(new DateTimeImmutable('2026-12-21')));
        self::mockTime('2026-12-22 05:00:00 UTC');
        $log->save(new Run(new DateTimeImmutable('2026-12-22')));

        self::assertCount(2, $this->entityManager->getRepository(SyncRun::class)->findAll());
    }

    public function testADayIsOkOnlyOnceAnOkRunIsLogged(): void
    {
        $log = self::service(SyncRunLog::class);
        $day = new DateTimeImmutable('2026-12-21');
        self::mockTime('2026-12-21 05:00:00 UTC');

        self::assertFalse($log->isOk($day));

        $degraded = new Run($day);
        $degraded->record('sites', SyncStatus::Degraded);
        $log->save($degraded);
        self::assertFalse($log->isOk($day));

        $log->save(new Run($day));
        self::assertTrue($log->isOk($day));
    }

    public function testStatusOf(): void
    {
        $log = self::service(SyncRunLog::class);
        $day = new DateTimeImmutable('2026-12-21');

        self::assertNull($log->statusOf($day));

        self::mockTime('2026-12-21 05:00:00 UTC');
        $run = new Run($day);
        $run->record('sites', SyncStatus::Degraded);
        $log->save($run);

        self::assertSame(SyncStatus::Degraded, $log->statusOf($day));
    }
}
