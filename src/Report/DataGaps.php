<?php

namespace App\Report;

use App\Entity\Report;
use App\Entity\SyncRun;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Derives the Data gaps note of a Closed Report from the sync log and the Report's records.
 */
final readonly class DataGaps
{
    public function __construct(
        private Figures $figures,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return ?DataGapsNote null unless the Report is closed
     */
    public function for(Report $report, DateTimeImmutable $today): ?DataGapsNote
    {
        if ($report->isLive()) {
            return null;
        }

        return new DataGapsNote($this->notObservedDays($report), $this->flaggedFigures($report, $today));
    }

    /**
     * @return list<DateTimeImmutable>
     */
    private function notObservedDays(Report $report): array
    {
        // Only the Figures the Report holds: a Figure registered after the close must not change the note.
        $sources = [];
        foreach ($this->figures->all() as $figure) {
            if (null === $report->figure($figure->key())) {
                continue;
            }
            foreach ($figure->sources() as $source) {
                $sources[$source] = true;
            }
        }

        $firstDay = new DateTimeImmutable($report->getMonth()->format('Y-m-d'), new DateTimeZone('UTC'));
        $lastDay = $report->lastDay();
        /** @var list<SyncRun> $runs */
        $runs = $this->entityManager->createQueryBuilder()
            ->select('run', 'dataset')
            ->from(SyncRun::class, 'run')
            ->leftJoin('run.datasets', 'dataset')
            ->where('run.date >= :from')
            ->andWhere('run.date <= :to')
            ->setParameter('from', $firstDay, 'date_immutable')
            ->setParameter('to', $lastDay, 'date_immutable')
            ->getQuery()
            ->getResult();

        $observed = [];
        foreach ($runs as $run) {
            $statuses = [];
            foreach ($run->getDatasets() as $dataset) {
                $statuses[$dataset->getName()] = $dataset->getStatus();
            }
            foreach (array_keys($sources) as $source) {
                if (!isset($statuses[$source]) || SyncStatus::Failed === $statuses[$source]) {
                    continue 2;
                }
            }
            $observed[$run->getDate()->format('Y-m-d')] = true;
        }

        $missing = [];
        for ($day = $firstDay; $day <= $lastDay; $day = $day->modify('+1 day')) {
            if (!isset($observed[$day->format('Y-m-d')])) {
                $missing[] = $day;
            }
        }

        return $missing;
    }

    /**
     * @return list<string>
     */
    private function flaggedFigures(Report $report, DateTimeImmutable $today): array
    {
        $flagged = [];
        foreach ($this->figures->all() as $figure) {
            $record = $report->figure($figure->key());
            if (null === $record) {
                continue;
            }
            if ([] !== $record->getFlags()
                || (Shape::MonthEnd === $figure->shape() && Staleness::isStale($report, $record->getAsOf(), $today))) {
                $flagged[] = $figure->key();
            }
        }

        return $flagged;
    }
}
