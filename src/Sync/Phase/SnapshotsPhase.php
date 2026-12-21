<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;

/**
 * The Snapshots (Sites into Base intervals, Companies). Empty until its slice fills it.
 */
final readonly class SnapshotsPhase implements SyncPhase
{
    public function phase(): Phase
    {
        return Phase::Snapshots;
    }

    public function run(Run $run): void
    {
    }
}
