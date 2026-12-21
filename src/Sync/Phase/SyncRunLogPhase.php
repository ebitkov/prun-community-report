<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;
use App\Sync\SyncRunLog;

/**
 * Writes the run to the sync-run log, so the phases after it see how the day's datasets fared.
 */
final readonly class SyncRunLogPhase implements SyncPhase
{
    public function __construct(
        private SyncRunLog $log,
    ) {
    }

    public function phase(): Phase
    {
        return Phase::SyncRunLog;
    }

    public function run(Run $run): void
    {
        if ($run->logged) {
            $this->log->save($run);
        }
    }
}
