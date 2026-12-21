<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\Snapshots\SitesSync;
use App\Sync\SyncPhase;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * The Snapshots: Sites into Base intervals, with Companies as current state.
 */
final readonly class SnapshotsPhase implements SyncPhase
{
    public function __construct(
        private SitesSync $sites,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function phase(): Phase
    {
        return Phase::Snapshots;
    }

    public function run(Run $run): void
    {
        try {
            $result = $this->sites->sync($run->date);
            $run->record($this->sites->name(), $result->status, $result->message);
        } catch (Throwable $exception) {
            // Drop what the dataset left half-done, so nothing flushes it later.
            $this->entityManager->clear();
            $run->record($this->sites->name(), SyncStatus::Failed, $exception->getMessage());
        }
    }
}
