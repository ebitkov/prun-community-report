<?php

namespace App\Report\Figure;

use App\Report\CogcSpan;
use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * How many of the Region's planets run each COGC program, once a week: at 00:00 UTC on the 1st of the month and
 * every WEEK_DAYS days after it.
 *
 * A week is counted only once the cogc dataset has synced on or after its day: before that, a period FIO had not
 * listed yet would be missing from the count. Later weeks of the month stay empty until then.
 */
#[AsTaggedItem(priority: 100)]
final class CogcPrograms implements Figure
{
    public const int WEEK_DAYS = 7;

    public function key(): string
    {
        return 'cogc-programs';
    }

    public function section(): Section
    {
        return Section::Planets;
    }

    public function shape(): Shape
    {
        return Shape::WeeklySeries;
    }

    public function unit(): string
    {
        return 'planets';
    }

    public function sources(): array
    {
        return ['cogc'];
    }

    public function methodologyParameters(): array
    {
        return ['week_days' => self::WEEK_DAYS];
    }

    public function compute(ReportInput $input): FigureResult
    {
        $observed = $input->latestObservedDay('cogc');
        $observedUntil = $observed?->format('Y-m-d');

        $planets = array_flip($input->planets);
        $days = self::weekDays($input->month);
        $counts = [];
        foreach ($days as $day) {
            if (null === $observedUntil || $day > $observedUntil) {
                continue;
            }
            $counts[$day] = $this->countAt(new DateTimeImmutable($day, new DateTimeZone('UTC')), $input->cogcPeriods, $planets);
        }

        return new FigureResult(
            ['days' => $days, 'counts' => $counts],
            null === $observed ? [] : ['cogc' => $observed],
        );
    }

    /**
     * @return list<string> the month's week days, as Y-m-d
     */
    public static function weekDays(DateTimeImmutable $month): array
    {
        $first = new DateTimeImmutable($month->format('Y-m-01'), new DateTimeZone('UTC'));
        $monthKey = $first->format('Y-m');

        $days = [];
        for ($day = $first; $day->format('Y-m') === $monthKey; $day = $day->modify(sprintf('+%d days', self::WEEK_DAYS))) {
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }

    /**
     * @param list<CogcSpan>    $periods
     * @param array<int, mixed> $planets the Region's planets, by id
     *
     * @return array<string, int> planets by program, sorted by program
     */
    private function countAt(DateTimeImmutable $instant, array $periods, array $planets): array
    {
        // One program per planet: should FIO ever list overlapping periods, the latest start wins.
        $running = [];
        foreach ($periods as $period) {
            if (!isset($planets[$period->planetId]) || !$period->runsAt($instant)) {
                continue;
            }
            $current = $running[$period->planetId] ?? null;
            if (null === $current || $period->startsAt > $current->startsAt) {
                $running[$period->planetId] = $period;
            }
        }

        $counts = [];
        foreach ($running as $period) {
            $counts[$period->program] = ($counts[$period->program] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }
}
