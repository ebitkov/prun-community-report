<?php

namespace App\Report\Figure;

use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\Flag;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * How many of the Region's planets are settled, as of the latest observed day of the sites data.
 */
#[AsTaggedItem(priority: 300)]
final class PlanetsInRegion implements Figure
{
    public const int STALE_SITES_DAYS = 30;

    public function key(): string
    {
        return 'planets-in-region';
    }

    public function section(): Section
    {
        return Section::Planets;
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
        return ['sites'];
    }

    public function methodologyParameters(): array
    {
        return ['stale_sites_days' => self::STALE_SITES_DAYS];
    }

    public function compute(ReportInput $input): FigureResult
    {
        $day = $input->latestObservedDay('sites');
        if ($day === null) {
            return new FigureResult(['settled' => 0, 'unsettled' => count($input->planets)], []);
        }

        $baseOn = [];
        foreach ($input->bases as $span) {
            if ($span->validOn($day)) {
                $baseOn[$span->planetId] = true;
            }
        }

        $settled = 0;
        $stale = 0;
        $threshold = $day->modify(sprintf('-%d days', self::STALE_SITES_DAYS))->format('Y-m-d');
        foreach ($input->planets as $planet) {
            if (!isset($baseOn[$planet])) {
                continue;
            }
            ++$settled;
            $upload = $input->lastUploadOn[$planet] ?? null;
            if ($upload === null || $upload->format('Y-m-d') < $threshold) {
                ++$stale;
            }
        }

        return new FigureResult(
            ['settled' => $settled, 'unsettled' => count($input->planets) - $settled],
            ['sites' => $day],
            $stale > 0 ? [new Flag('stale_sites', ['count' => $stale])] : [],
        );
    }
}
