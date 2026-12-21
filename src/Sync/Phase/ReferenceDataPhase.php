<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;

/**
 * The reference data (materials, buildings, systems, planets and their Regions). Empty until its slice fills it.
 */
final readonly class ReferenceDataPhase implements SyncPhase
{
    public function phase(): Phase
    {
        return Phase::ReferenceData;
    }

    public function run(Run $run): void
    {
    }
}
