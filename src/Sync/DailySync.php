<?php

namespace App\Sync;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Runs the sync at most once successfully per UTC day, under the sync lock.
 */
final readonly class DailySync
{
    /** The lock that wraps a sync; a deploy takes it too, so it never migrates under a running sync. */
    public const string LOCK = 'app-sync';

    /** Not earlier, so yesterday's CXPC candle is complete. */
    private const int FIRST_HOUR_UTC = 1;

    public function __construct(
        private SyncRunner $runner,
        private SyncRunLog $log,
        private LockFactory $lockFactory,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Runs every phase unless it is before 01:00 UTC, today's run is already ok, or another sync holds the lock.
     *
     * @return Run|null the run, or null when there was none
     */
    public function runIfDue(): ?Run
    {
        $now = $this->nowUtc();
        if ((int) $now->format('G') < self::FIRST_HOUR_UTC) {
            return null;
        }

        $lock = $this->lockFactory->createLock(self::LOCK, null);
        if (!$lock->acquire()) {
            return null;
        }

        try {
            $today = $now->setTime(0, 0);
            if ($this->log->isOk($today)) {
                return null;
            }

            $run = new Run($today);
            $this->runner->run($run);
            // Again after the sync-run-log phase, for the phases that ran after it.
            $this->log->save($run);

            return $run;
        } finally {
            $lock->release();
        }
    }

    /**
     * Runs one phase for debugging, whatever the time and today's log, and without writing the sync-run log.
     *
     * @return Run|null the run, or null when another sync holds the lock
     */
    public function runPhase(Phase $phase): ?Run
    {
        $lock = $this->lockFactory->createLock(self::LOCK, null);
        if (!$lock->acquire()) {
            return null;
        }

        try {
            $run = new Run($this->nowUtc()->setTime(0, 0), logged: false);
            $this->runner->run($run, $phase);

            return $run;
        } finally {
            $lock->release();
        }
    }

    private function nowUtc(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
    }
}
