<?php

namespace App\Report\Figure;

use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\PoprWeeks;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use App\Tier;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * The Region's unemployment rate and open jobs per tier, each week of the month, from the planets' POPR (see
 * PoprWeeks).
 *
 * A tier's Region rate is the planets' rates weighted by the tier's population on each planet, so it is the share of
 * the Region's workers of that tier without a job; the total weighs every tier the same way. A tier nobody in the
 * Region belongs to has no rate.
 */
#[AsTaggedItem(priority: 100)]
final class UnemploymentOpenJobs implements Figure
{
    /** Decimal places a rate is stored with. */
    private const int RATE_PRECISION = 6;

    public function key(): string
    {
        return 'unemployment-open-jobs';
    }

    public function section(): Section
    {
        return Section::Demography;
    }

    public function shape(): Shape
    {
        return Shape::WeeklySeries;
    }

    public function unit(): string
    {
        return 'unemployment rate, open jobs';
    }

    public function sources(): array
    {
        return [PoprWeeks::SOURCE];
    }

    public function methodologyParameters(): array
    {
        return Population::weekParameters();
    }

    public function compute(ReportInput $input): FigureResult
    {
        $weeks = [];
        $flags = [];
        foreach (PoprWeeks::of($input) as $day => $week) {
            $people = array_fill_keys(Tier::values(), 0);
            $unemployed = array_fill_keys(Tier::values(), 0.0);
            $openJobs = array_fill_keys(Tier::values(), 0.0);
            foreach ($week->readings as $reading) {
                foreach (Tier::values() as $tier) {
                    $population = $reading->population[$tier] ?? 0;
                    $people[$tier] += $population;
                    $unemployed[$tier] += $population * ($reading->unemploymentRate[$tier] ?? 0.0);
                    $openJobs[$tier] += $reading->openJobs[$tier] ?? 0.0;
                }
            }

            $weeks[$day] = [
                'unemployment' => array_map(
                    static fn (string $tier): ?float => self::rate($unemployed[$tier], $people[$tier]),
                    array_combine(Tier::values(), Tier::values()),
                ),
                'total' => self::rate(array_sum($unemployed), array_sum($people)),
                'open_jobs' => array_map(static fn (float $jobs): int => (int) round($jobs), $openJobs),
                'carried' => $week->carried,
            ];
            $flag = $week->carriedFlag(Population::weekLabel($day));
            if (null !== $flag) {
                $flags[] = $flag;
            }
        }

        $observed = $input->latestObservedDay(PoprWeeks::SOURCE);

        return new FigureResult(
            ['days' => PoprWeeks::weekDays($input->month), 'weeks' => $weeks],
            null === $observed ? [] : [PoprWeeks::SOURCE => $observed],
            $flags,
        );
    }

    private static function rate(float $unemployed, int $people): ?float
    {
        return 0 === $people ? null : round($unemployed / $people, self::RATE_PRECISION);
    }
}
