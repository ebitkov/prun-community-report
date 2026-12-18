<?php

namespace App\Prototype;

/**
 * PROTOTYPE (throwaway, branch prototype/report-page): fake Figures for the 1.0 Report page layout prototype.
 * The numbers are random but seeded per Region and month, so a reload shows the same page.
 */
final class ReportPagePrototypeData
{
    public const SECTIONS = [
        'planets' => 'Planets',
        'demography' => 'Demography',
        'players' => 'Players',
        'markets' => 'Markets',
    ];

    private const FIGURES = [
        ['planets', 'planets-in-region', 'Planets in Region', 'month-end', 'planets', 'Settled planets (at least one Base) and unsettled planets in the Region.'],
        ['planets', 'environment', 'Environment distribution', 'month-end', 'planets', 'Surface, temperature, gravity, pressure and fertility of the Region\'s planets, from FIO planet data.'],
        ['planets', 'cogc-programs', 'COGC programs', 'weekly', 'planets', 'Number of planets running each COGC program, from FIO\'s COGC program log. One point per program week.'],
        ['demography', 'population', 'Population', 'weekly', 'workers', 'Population per tier and in total, from FIO\'s weekly population reports (POPR).'],
        ['demography', 'populous-planets', 'Populous planets', 'month-end', 'planets', 'Planets with more than 100 population, per tier, from the month\'s last population report.'],
        ['demography', 'unemployment', 'Unemployment and open jobs', 'weekly', '%', 'Per tier; the Region rate is weighted by each planet\'s population.'],
        ['demography', 'workforce-costs', 'Workforce costs', 'daily', 'ICA/day', 'Daily cost per worker per tier, from our own ingested CXPC prices and FIO workforce needs. A missing price is skipped, not counted as 0, and the day is flagged.'],
        ['players', 'players', 'Players in Region', 'daily', 'players', 'Companies with at least one Base in the Region, from our daily Snapshots.'],
        ['players', 'bases', 'Bases in Region', 'daily', 'bases', 'Sites claimed by a Company, from our daily Snapshots.'],
        ['players', 'bases-per-player', 'Bases per player', 'month-end', 'players', 'Distribution of Bases per Company in the Region.'],
        ['players', 'players-gained-lost', 'Players gained and lost', 'daily', 'players', 'Companies whose first Base in the Region appeared, or whose last one disappeared. A Base moved within the Region on the same day is neither.'],
        ['markets', 'traded-value', 'Traded value', 'daily', 'ICA', 'Daily sum of volume × price over all materials on the Region\'s CX, from CXPC candles.'],
        ['markets', 'top-materials', 'Top 10 materials', 'month-end', 'ICA', 'By traded value month to date, with price change from the first to the last daily close.'],
        ['markets', 'consumable-prices', 'Consumable prices', 'daily', 'ICA', 'Daily prices of the workforce consumables on the Region\'s CX, from CXPC candles.'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function build(string $region, int $year, int $month, ?string $stateOverride): array
    {
        mt_srand(crc32($region . $year . $month));

        $daysInMonth = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $today = new \DateTimeImmutable('today');
        $isCurrentMonth = (int) $today->format('Y') === $year && (int) $today->format('n') === $month;
        $first = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $isPreviousMonthNotYetClosed = $first->modify('+1 month')->format('Y-m') === $today->format('Y-m')
            && (int) $today->format('j') < 3;

        $state = $stateOverride ?? (($isCurrentMonth || $isPreviousMonthNotYetClosed) ? 'live' : 'closed');
        $daysWithData = $state === 'live' ? ($isCurrentMonth ? (int) $today->format('j') : $daysInMonth) : $daysInMonth;
        if ($state === 'live' && !$isCurrentMonth && !$isPreviousMonthNotYetClosed) {
            $daysWithData = 18; // forced "live" on a past month: pretend we're on day 18
        }

        $figures = [];
        foreach (self::FIGURES as [$section, $key, $title, $shape, $unit, $method]) {
            $count = match ($shape) {
                'daily' => $daysWithData,
                'weekly' => intdiv($daysWithData + 6, 7),
                default => 0,
            };
            $points = [];
            $v = mt_rand(200, 900);
            for ($i = 0; $i < $count; $i++) {
                $v = max(10, $v + mt_rand(-40, 45));
                $points[] = $v;
            }
            $distribution = [];
            if ($shape === 'month-end') {
                foreach (['1', '2', '3', '4', '5+'] as $label) {
                    $distribution[$label] = mt_rand(5, 120);
                }
            }
            $headline = $points ? end($points) : array_sum($distribution);
            $figures[$key] = [
                'section' => $section,
                'key' => $key,
                'title' => $title,
                'shape' => $shape,
                'unit' => $unit,
                'methodology' => $method,
                'points' => $points,
                'expected' => match ($shape) {
                    'daily' => $daysInMonth,
                    'weekly' => intdiv($daysInMonth + 6, 7),
                    default => 0,
                },
                'distribution' => $distribution,
                'headline' => $headline,
                'delta' => mt_rand(-150, 220) / 10,
            ];
        }

        return [
            'state' => $state,
            'asOf' => $state === 'live' ? sprintf('%04d-%02d-%02d', $year, $month, $daysWithData) : null,
            'closesOn' => $first->modify('+1 month')->modify('+2 days')->format('Y-m-d'),
            'closedOn' => $state === 'closed' ? $first->modify('+1 month')->modify('+2 days')->format('Y-m-d') : null,
            'daysInMonth' => $daysInMonth,
            'daysWithData' => $daysWithData,
            'sections' => self::SECTIONS,
            'figures' => $figures,
            'archive' => $this->archive($today),
        ];
    }

    /**
     * Months that would have a Report: launch (pretend 2026-09) up to now.
     *
     * @return list<array{year:int, month:int, state:string}>
     */
    private function archive(\DateTimeImmutable $today): array
    {
        $months = [];
        $m = new \DateTimeImmutable('2026-09-01');
        while ($m <= $today) {
            $isCurrent = $m->format('Y-m') === $today->format('Y-m');
            $isPrevOpen = $m->modify('+1 month')->format('Y-m') === $today->format('Y-m') && (int) $today->format('j') < 3;
            $months[] = [
                'year' => (int) $m->format('Y'),
                'month' => (int) $m->format('n'),
                'state' => ($isCurrent || $isPrevOpen) ? 'live' : 'closed',
            ];
            $m = $m->modify('+1 month');
        }

        return $months;
    }
}
