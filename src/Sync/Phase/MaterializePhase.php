<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;

/**
 * The materialization of every Live Report's Figures. Empty until its slice fills it.
 */
final readonly class MaterializePhase implements SyncPhase
{
    public function phase(): Phase
    {
        return Phase::Materialize;
    }

    public function run(Run $run): void
    {
    }
}
