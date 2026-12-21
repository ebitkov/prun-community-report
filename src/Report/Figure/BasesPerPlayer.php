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
 * How many Companies hold one, two, three or more Bases in the Region, as of the latest observed day of the sites
 * data.
 */
#[AsTaggedItem(priority: 200)]
final class BasesPerPlayer implements Figure
{
    public function key(): string
    {
        return 'bases-per-player';
    }

    public function section(): Section
    {
        return Section::Players;
    }

    public function shape(): Shape
    {
        return Shape::MonthEnd;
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
        $history = new SnapshotHistory($input);
        $asOf = $history->asOf();
        if ([] === $asOf) {
            return new FigureResult(['distribution' => [], 'players' => 0, 'bases' => 0], []);
        }

        $bases = $history->basesOn($asOf[SnapshotHistory::SOURCE]->format('Y-m-d'));
        $perCompany = [];
        foreach ($bases as $base) {
            $perCompany[$base->companyId] = ($perCompany[$base->companyId] ?? 0) + 1;
        }

        $players = array_count_values($perCompany);
        ksort($players);
        $distribution = [];
        foreach ($players as $count => $companies) {
            $distribution[] = ['bases' => $count, 'players' => $companies];
        }

        return new FigureResult(
            ['distribution' => $distribution, 'players' => count($perCompany), 'bases' => count($bases)],
            $asOf,
        );
    }
}
