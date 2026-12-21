<?php

namespace App\Sync;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One phase of app:sync. It records how each of its datasets fared on the run.
 */
#[AutoconfigureTag]
interface SyncPhase
{
    public function phase(): Phase;

    public function run(Run $run): void;
}
