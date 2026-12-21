<?php

namespace App\Sync\ReferenceData;

use App\Sync\DatasetResult;

/**
 * One dataset of the reference-data phase. It stores what it synced and says how it fared; if it throws, the
 * phase records it as failed.
 */
interface ReferenceDataset
{
    /** The dataset's name in the sync-run log. */
    public function name(): string;

    public function sync(): DatasetResult;
}
