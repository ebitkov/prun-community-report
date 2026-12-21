<?php

namespace App\Report;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The weeks the Demography series are counted in, and each planet's POPR in them.
 *
 * A month has WEEKS weeks, starting at 00:00 UTC on the 1st and every WEEK_DAYS days after it; the last runs to the
 * month's end, so every report of the month falls in one week and none is split. A report belongs to the week, and so
 * the month, of its own timestamp; a planet's value for a week is its last report in it.
 *
 * A planet with no report in a week keeps its last earlier report for up to CARRY_FORWARD_WEEKS weeks, counted as
 * carried forward; after that it drops out until it reports again.
 *
 * A week is counted once the popr dataset has synced after it ends, so that every planet has had its chance to
 * report. The month's last week is counted from its last day: a Report is computed up to its last day, and the syncs
 * until it closes complete that week.
 */
final class PoprWeeks
{
    public const int WEEKS = 4;
    public const int WEEK_DAYS = 7;
    public const int CARRY_FORWARD_WEEKS = 4;

    public const string SOURCE = 'popr';

    /**
     * @return list<string> the first day of each of the month's weeks, as Y-m-d
     */
    public static function weekDays(DateTimeImmutable $month): array
    {
        $first = self::firstDay($month);

        $days = [];
        for ($week = 0; $week < self::WEEKS; ++$week) {
            $days[] = $first->modify(sprintf('+%d days', $week * self::WEEK_DAYS))->format('Y-m-d');
        }

        return $days;
    }

    /**
     * The earliest moment a report the month's weeks may carry forward can be from.
     */
    public static function earliestCarried(DateTimeImmutable $month): DateTimeImmutable
    {
        return self::firstDay($month)->modify(sprintf('-%d days', self::CARRY_FORWARD_WEEKS * self::WEEK_DAYS));
    }

    /**
     * @return array<string, PoprWeek> the counted weeks, by their first day (Y-m-d), oldest first
     */
    public static function of(ReportInput $input): array
    {
        $observed = $input->latestObservedDay(self::SOURCE)?->format('Y-m-d');
        if (null === $observed) {
            return [];
        }

        $utc = new DateTimeZone('UTC');
        $planets = array_flip($input->planets);
        $readings = array_values(array_filter(
            $input->poprReadings,
            static fn (PoprReading $reading): bool => isset($planets[$reading->planetId]),
        ));
        // Oldest first, so a later report replaces an earlier one; ties go by planet, to stay independent of order.
        usort($readings, static fn (PoprReading $a, PoprReading $b): int => [$a->reportedAt, $a->planetId] <=> [$b->reportedAt, $b->planetId]);

        $days = self::weekDays($input->month);
        $monthEnd = self::firstDay($input->month)->modify('first day of next month');
        $weeks = [];
        foreach ($days as $index => $day) {
            $start = new DateTimeImmutable($day, $utc);
            $end = isset($days[$index + 1]) ? new DateTimeImmutable($days[$index + 1], $utc) : $monthEnd;
            $lastDay = $end->modify('-1 day')->format('Y-m-d');
            $counted = $observed > $lastDay || ($end == $monthEnd && $observed === $lastDay);
            if (!$counted) {
                continue;
            }

            $weeks[$day] = self::week($readings, $start, $end);
        }

        return $weeks;
    }

    /**
     * @param list<PoprReading> $readings oldest first
     */
    private static function week(array $readings, DateTimeImmutable $start, DateTimeImmutable $end): PoprWeek
    {
        $carryFrom = $start->modify(sprintf('-%d days', self::CARRY_FORWARD_WEEKS * self::WEEK_DAYS));

        $reported = [];
        $earlier = [];
        foreach ($readings as $reading) {
            if ($reading->reportedAt >= $end) {
                break;
            }
            if ($reading->reportedAt >= $start) {
                $reported[$reading->planetId] = $reading;
            } elseif ($reading->reportedAt >= $carryFrom) {
                $earlier[$reading->planetId] = $reading;
            }
        }

        $carried = array_diff_key($earlier, $reported);
        $week = $reported + $carried;
        ksort($week);

        return new PoprWeek($week, count($carried));
    }

    private static function firstDay(DateTimeImmutable $month): DateTimeImmutable
    {
        return new DateTimeImmutable($month->format('Y-m-01'), new DateTimeZone('UTC'));
    }
}
