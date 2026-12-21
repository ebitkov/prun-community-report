<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;

/**
 * The closing of the months that are due. Empty until its slice fills it.
 */
final readonly class ClosePhase implements SyncPhase
{
    public function phase(): Phase
    {
        return Phase::Close;
    }

    public function run(Run $run): void
    {
    }
}
