<?php

namespace App\Tests\Report\Figure;

use App\Region;
use App\Report\PoprReading;
use App\Report\ReportInput;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds POPR readings and the ReportInput of December 2026 in Hortus for the Demography Figure tests.
 */
final class Popr
{
    /** The popr dataset synced on 21 December, after the month's third week. */
    public const array SYNCED = ['2026-12-21' => ['popr' => SyncStatus::Ok]];

    /**
     * @param list<int>                                $planets
     * @param list<PoprReading>                        $readings
     * @param array<string, array<string, SyncStatus>> $days
     */
    public static function input(array $planets, array $readings, array $days = self::SYNCED, string $reference = '2026-12-21'): ReportInput
    {
        $utc = new DateTimeZone('UTC');

        return new ReportInput(
            Region::Hortus,
            new DateTimeImmutable('2026-12-01', $utc),
            new DateTimeImmutable($reference, $utc),
            $planets,
            [],
            [],
            $days,
            poprReadings: $readings,
        );
    }

    /**
     * @param array<string, int>   $population       by tier; tiers left out have none
     * @param array<string, float> $unemploymentRate by tier
     * @param array<string, float> $openJobs         by tier
     */
    public static function reading(int $planet, string $reportedAt, array $population, array $unemploymentRate = [], array $openJobs = []): PoprReading
    {
        $tiers = ['pioneer' => 0, 'settler' => 0, 'technician' => 0, 'engineer' => 0, 'scientist' => 0];

        return new PoprReading(
            $planet,
            new DateTimeImmutable($reportedAt, new DateTimeZone('UTC')),
            $population + $tiers,
            $unemploymentRate + array_map('floatval', $tiers),
            $openJobs + array_map('floatval', $tiers),
        );
    }
}
