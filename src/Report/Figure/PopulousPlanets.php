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
 * How many of the Region's planets have more than MIN_POPULATION people of each tier, by each planet's last POPR
 * timestamped in the month. A planet that has not reported in the month is not counted.
 */
#[AsTaggedItem(priority: 200)]
final class PopulousPlanets implements Figure
{
    public const int MIN_POPULATION = 100;

    public function key(): string
    {
        return 'populous-planets';
    }

    public function section(): Section
    {
        return Section::Demography;
    }

    public function shape(): Shape
    {
        return Shape::MonthEnd;
    }

    public function unit(): string
    {
        return 'planets';
    }

    public function sources(): array
    {
        return [PoprWeeks::SOURCE];
    }

    public function methodologyParameters(): array
    {
        return ['min_population' => self::MIN_POPULATION];
    }

    public function compute(ReportInput $input): FigureResult
    {
        $monthStart = new DateTimeImmutable($input->month->format('Y-m-01'), new DateTimeZone('UTC'));
        $monthEnd = $monthStart->modify('first day of next month');
        $planets = array_flip($input->planets);

        $latest = [];
        foreach ($input->poprReadings as $reading) {
            if (!isset($planets[$reading->planetId]) || $reading->reportedAt < $monthStart || $reading->reportedAt >= $monthEnd) {
                continue;
            }
            $current = $latest[$reading->planetId] ?? null;
            if (null === $current || $reading->reportedAt > $current->reportedAt) {
                $latest[$reading->planetId] = $reading;
            }
        }

        $tiers = array_fill_keys(Tier::values(), 0);
        foreach ($latest as $reading) {
            foreach ($tiers as $tier => $count) {
                if (($reading->population[$tier] ?? 0) > self::MIN_POPULATION) {
                    $tiers[$tier] = $count + 1;
                }
            }
        }

        $observed = $input->latestObservedDay(PoprWeeks::SOURCE);

        return new FigureResult(
            ['tiers' => $tiers, 'reporting' => count($latest)],
            null === $observed ? [] : [PoprWeeks::SOURCE => $observed],
        );
    }
}
