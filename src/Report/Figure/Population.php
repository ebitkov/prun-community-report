<?php

namespace App\Report\Figure;

use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\PoprWeeks;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use App\Tier;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * The Region's population per tier and in total, each week of the month, from the planets' POPR (see PoprWeeks).
 */
#[AsTaggedItem(priority: 300)]
final class Population implements Figure
{
    public function key(): string
    {
        return 'population';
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
        return 'people';
    }

    public function sources(): array
    {
        return [PoprWeeks::SOURCE];
    }

    public function methodologyParameters(): array
    {
        return self::weekParameters();
    }

    public function compute(ReportInput $input): FigureResult
    {
        $weeks = [];
        $flags = [];
        foreach (PoprWeeks::of($input) as $day => $week) {
            $tiers = array_fill_keys(Tier::values(), 0);
            foreach ($week->readings as $reading) {
                foreach ($tiers as $tier => $sum) {
                    $tiers[$tier] = $sum + ($reading->population[$tier] ?? 0);
                }
            }
            $weeks[$day] = [
                'tiers' => $tiers,
                'total' => array_sum($tiers),
                'planets' => count($week->readings),
                'carried' => $week->carried,
            ];
            $flag = $week->carriedFlag(self::weekLabel($day));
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

    /**
     * @return array<string, int> the week rules, for the methodology notes of the weekly Demography Figures
     */
    public static function weekParameters(): array
    {
        return [
            'weeks' => PoprWeeks::WEEKS,
            'week_days' => PoprWeeks::WEEK_DAYS,
            'carry_forward_weeks' => PoprWeeks::CARRY_FORWARD_WEEKS,
        ];
    }

    /**
     * A week's first day as a flag reads it, e.g. 8 December.
     */
    public static function weekLabel(string $day): string
    {
        return (new DateTimeImmutable($day, new DateTimeZone('UTC')))->format('j F');
    }
}
