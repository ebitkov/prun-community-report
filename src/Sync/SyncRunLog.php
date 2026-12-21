<?php

namespace App\Sync;

use App\Entity\SyncRun;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The sync-run log: one entry per UTC day and dataset, telling "gone" apart from "not observed".
 */
final readonly class SyncRunLog
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function isOk(DateTimeImmutable $date): bool
    {
        return SyncStatus::Ok === $this->statusOf($date);
    }

    public function statusOf(DateTimeImmutable $date): ?SyncStatus
    {
        return $this->find($date)?->getStatus();
    }

    /**
     * Logs a run, merging it into its day's entry if the day already has one.
     */
    public function save(Run $run): void
    {
        $ranAt = $this->clock->now();
        $entry = $this->find($run->date);

        if (null === $entry) {
            $entry = new SyncRun($run->date, $run->status(), $ranAt);
            $this->entityManager->persist($entry);
        } else {
            $entry->rerun($run->status(), $ranAt);
        }

        foreach ($run->datasets() as $name => $result) {
            $entry->recordDataset($name, $result->status, $result->message);
        }

        $this->entityManager->flush();
    }

    private function find(DateTimeImmutable $date): ?SyncRun
    {
        return $this->entityManager->getRepository(SyncRun::class)->findOneBy(['date' => $date]);
    }
}
