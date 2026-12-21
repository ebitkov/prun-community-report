<?php

namespace App\Report;

use App\Entity\Report;
use DateTimeImmutable;

/**
 * Whether a month-end value rests on source data too old to trust, judged at render time.
 */
final class Staleness
{
    public const int MAX_AGE_DAYS = 7;

    /**
     * Stale when no source data exists, or any source day is more than MAX_AGE_DAYS before the Report's reference
     * day: the earlier of today and the month's last day.
     *
     * @param array<string, string> $asOf the UTC day (Y-m-d) of the data used, by source
     */
    public static function isStale(Report $report, array $asOf, DateTimeImmutable $today): bool
    {
        if ([] === $asOf) {
            return true;
        }

        $reference = $today->setTime(0, 0);
        $lastDay = $report->lastDay();
        if ($lastDay->format('Y-m-d') < $reference->format('Y-m-d')) {
            $reference = $lastDay;
        }
        $oldest = $reference->modify(sprintf('-%d days', self::MAX_AGE_DAYS))->format('Y-m-d');

        foreach ($asOf as $day) {
            if ($day < $oldest) {
                return true;
            }
        }

        return false;
    }
}
