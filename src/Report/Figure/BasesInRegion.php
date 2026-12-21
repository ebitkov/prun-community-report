<?php

namespace App\Report\Figure;

use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use App\Report\SnapshotHistory;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * How many Sites in the Region a Company claims, each day of the month. Ghost plots count.
 */
#[AsTaggedItem(priority: 300)]
final class BasesInRegion implements Figure
{
    public function key(): string
    {
        return 'bases-in-region';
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
        return 'Bases';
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
        return (new SnapshotHistory($input))->series(static fn (array $bases): int => count($bases));
    }
}
