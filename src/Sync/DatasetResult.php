<?php

namespace App\Sync;

final readonly class DatasetResult
{
    public function __construct(
        public SyncStatus $status,
        public ?string $message = null,
    ) {
    }
}
