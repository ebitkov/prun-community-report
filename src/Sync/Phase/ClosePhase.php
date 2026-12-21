<?php

namespace App\Sync\Phase;

use App\Repository\ReportRepository;
use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;
use App\Sync\SyncRunLog;
use App\Sync\SyncStatus;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Freezes each past month's Live Reports on the first fully ok sync on or after the 3rd of the following month.
 */
final readonly class ClosePhase implements SyncPhase
{
    public function __construct(
        private SyncRunLog $log,
        private ReportRepository $reports,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function phase(): Phase
    {
        return Phase::Close;
    }

    public function run(Run $run): void
    {
        if (SyncStatus::Ok !== $this->log->statusOf($run->date) || SyncStatus::Ok !== $run->status()) {
            return;
        }

        // Calendar days compare as Y-m-d strings: hydrated dates carry the server's timezone, the run date UTC.
        $today = $run->date->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0);
        $thisMonth = $today->format('Y-m');

        foreach ($this->reports->findLive() as $report) {
            if ($report->getMonth()->format('Y-m') < $thisMonth
                && $today->format('Y-m-d') >= $report->closesOn()->format('Y-m-d')) {
                $report->close($today);
            }
        }
        $this->entityManager->flush();
    }
}
