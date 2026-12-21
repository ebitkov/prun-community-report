<?php

namespace App\Sync;

use DateTimeImmutable;

/**
 * One run of app:sync while it is going on: the UTC day it belongs to and how each dataset fared.
 */
final class Run
{
    /** @var array<string, DatasetResult> */
    private array $datasets = [];

    /**
     * @param DateTimeImmutable $date the UTC day of the run, taken when it starts
     * @param bool $logged false for a debugging run of one phase, which leaves the sync-run log alone
     */
    public function __construct(
        public readonly DateTimeImmutable $date,
        public readonly bool $logged = true,
    ) {
    }

    public function record(string $dataset, SyncStatus $status, ?string $message = null): void
    {
        $this->datasets[$dataset] = new DatasetResult($status, $message);
    }

    /**
     * @return array<string, DatasetResult>
     */
    public function datasets(): array
    {
        return $this->datasets;
    }

    /**
     * The worst status of the datasets; ok when there are none.
     */
    public function status(): SyncStatus
    {
        $status = SyncStatus::Ok;
        foreach ($this->datasets as $dataset) {
            $status = $status->worse($dataset->status);
        }

        return $status;
    }
}
