<?php

namespace App\Tests\Report;

use App\Region;
use App\Report\ReportInput;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class ReportInputTest extends TestCase
{
    public function testLatestObservedDayIgnoresFailedAndLaterDays(): void
    {
        $input = new ReportInput(Region::Hortus, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-20'), [], [], [], [
            '2026-12-17' => ['sites' => SyncStatus::Ok],
            '2026-12-18' => ['sites' => SyncStatus::Degraded],
            '2026-12-19' => ['sites' => SyncStatus::Failed],
            '2026-12-21' => ['sites' => SyncStatus::Ok],
            '2026-12-20' => ['users' => SyncStatus::Ok],
        ]);

        $this->assertEquals(new DateTimeImmutable('2026-12-18', new DateTimeZone('UTC')), $input->latestObservedDay('sites'));
        $this->assertNull($input->latestObservedDay('markets'));
    }
}
