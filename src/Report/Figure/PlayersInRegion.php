<?php

namespace App\Report\Figure;

use App\Report\BaseSpan;
use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use App\Report\SnapshotHistory;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * How many Companies hold at least one Base in the Region, each day of the month.
 */
#[AsTaggedItem(priority: 400)]
final class PlayersInRegion implements Figure
{
    public function key(): string
    {
        return 'players-in-region';
    }

    public function section(): Section
    {
        return Section::Players;
    }

    public function shape(): Shape
    {
        return Shape::DailySeries;
    }

    public function unit(): string
    {
        return 'players';
    }

    public function sources(): array
    {
        return [SnapshotHistory::SOURCE];
    }

    public function methodologyParameters(): array
    {
        return ['stale_sites_days' => PlanetsInRegion::STALE_SITES_DAYS];
    }

    public function compute(ReportInput $input): FigureResult
    {
        return (new SnapshotHistory($input))->series(
            static fn (array $bases): int => count(array_unique(array_map(static fn (BaseSpan $base): int => $base->companyId, $bases))),
        );
    }
}
