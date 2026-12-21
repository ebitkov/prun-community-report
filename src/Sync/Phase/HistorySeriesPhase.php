<?php

namespace App\Sync\Phase;

use App\Sync\HistorySeries\CogcSync;
use App\Sync\HistorySeries\PoprSync;
use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * The history series: append-only raw series of the sources that keep their own history. COGC and POPR so far; CXPC
 * joins them with its Figures. Each dataset succeeds or fails on its own.
 */
final readonly class HistorySeriesPhase implements SyncPhase
{
    public function __construct(
        private CogcSync $cogc,
        private PoprSync $popr,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function phase(): Phase
    {
        return Phase::HistorySeries;
    }

    public function run(Run $run): void
    {
        foreach ([$this->cogc, $this->popr] as $dataset) {
            try {
                $result = $dataset->sync($run->date);
                $run->record($dataset->name(), $result->status, $result->message);
            } catch (Throwable $exception) {
                // Drop what the dataset left half-done, so nothing flushes it later.
                $this->entityManager->clear();
                $run->record($dataset->name(), SyncStatus::Failed, $exception->getMessage());
            }
        }
    }
}
