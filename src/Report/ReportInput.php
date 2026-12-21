<?php

namespace App\Report;

use App\Region;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Everything a Figure may read to compute its result for one Region and month.
 */
final readonly class ReportInput
{
    /**
     * @param list<int>                                   $planets      the planet ids of the Region
     * @param list<BaseSpan>                              $bases
     * @param array<int, DateTimeImmutable>               $lastUploadOn by planet id
     * @param array<string, array<string, SyncStatus>>    $days         Y-m-d => dataset => status, every logged day up to the reference date
     * @param array<int, PlanetEnvironment>               $environments by planet id, the Region's planets as stored today
     * @param list<CogcSpan>                              $cogcPeriods  the COGC program periods on the Region's planets that overlap the month
     */
    public function __construct(
        public Region $region,
        public DateTimeImmutable $month,
        public DateTimeImmutable $referenceDate,
        public array $planets,
        public array $bases,
        public array $lastUploadOn,
        public array $days,
        public array $environments = [],
        public array $cogcPeriods = [],
    ) {
    }

    /**
     * The latest day up to the reference date on which the dataset synced Ok or Degraded.
     */
    public function latestObservedDay(string $dataset): ?DateTimeImmutable
    {
        $latest = null;
        $limit = $this->referenceDate->format('Y-m-d');
        foreach ($this->days as $day => $datasets) {
            $status = $datasets[$dataset] ?? null;
            if ($day > $limit || ($status !== SyncStatus::Ok && $status !== SyncStatus::Degraded)) {
                continue;
            }
            if ($latest === null || $day > $latest) {
                $latest = (string) $day;
            }
        }

        return $latest === null ? null : new DateTimeImmutable($latest, new DateTimeZone('UTC'));
    }
}
