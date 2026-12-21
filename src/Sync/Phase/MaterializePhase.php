<?php

namespace App\Sync\Phase;

use App\Entity\Report;
use App\Region;
use App\Repository\ReportRepository;
use App\Report\Materializer;
use App\Report\ReportInputLoader;
use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;
use App\Sync\SyncRunLog;
use App\Sync\SyncStatus;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Creates the month's Live Reports and recomputes every Figure of every Live Report, after a sync that did not fail.
 */
final readonly class MaterializePhase implements SyncPhase
{
    public function __construct(
        private SyncRunLog $log,
        private ReportRepository $reports,
        private ReportInputLoader $loader,
        private Materializer $materializer,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function phase(): Phase
    {
        return Phase::Materialize;
    }

    public function run(Run $run): void
    {
        $status = $this->log->statusOf($run->date);
        if (null === $status || SyncStatus::Failed === $status) {
            return;
        }

        $month = $run->date->setTimezone(new DateTimeZone('UTC'))->modify('first day of this month')->setTime(0, 0);
        foreach (Region::cases() as $region) {
            if (null === $this->reports->findOne($region, $month)) {
                $this->entityManager->persist(new Report($region, $month));
            }
        }
        $this->entityManager->flush();

        $computedAt = $this->clock->now();
        foreach ($this->reports->findLive() as $report) {
            $referenceDate = min($run->date, $report->lastDay());
            $input = $this->loader->load($report->getRegion(), $report->getMonth(), $referenceDate);
            foreach ($this->materializer->compute($input) as $key => $result) {
                $report->record($key, $result, $computedAt);
            }
        }
        $this->entityManager->flush();
    }
}
