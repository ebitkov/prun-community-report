<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;

/**
 * The history series (POPR, CXPC and COGC). Empty until its slice fills it.
 */
final readonly class HistorySeriesPhase implements SyncPhase
{
    public function phase(): Phase
    {
        return Phase::HistorySeries;
    }

    public function run(Run $run): void
    {
    }
}
