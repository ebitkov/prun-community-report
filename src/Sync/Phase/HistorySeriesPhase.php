<?php

namespace App\Sync\Phase;

use App\Sync\HistorySeries\CogcSync;
use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * The history series: append-only raw series of the sources that keep their own history. COGC so far; POPR and
 * CXPC join it with their Figures.
 */
final readonly class HistorySeriesPhase implements SyncPhase
{
    public function __construct(
        private CogcSync $cogc,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function phase(): Phase
    {
        return Phase::HistorySeries;
    }

    public function run(Run $run): void
    {
        try {
            $result = $this->cogc->sync($run->date);
            $run->record($this->cogc->name(), $result->status, $result->message);
        } catch (Throwable $exception) {
            // Drop what the dataset left half-done, so nothing flushes it later.
            $this->entityManager->clear();
            $run->record($this->cogc->name(), SyncStatus::Failed, $exception->getMessage());
        }
    }
}
