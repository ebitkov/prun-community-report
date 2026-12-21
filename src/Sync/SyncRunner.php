<?php

namespace App\Sync;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Throwable;

/**
 * Runs the phases in the order Phase lists them, whatever order they come in.
 */
final readonly class SyncRunner
{
    /** @var array<string, SyncPhase> */
    private array $phases;

    /**
     * @param iterable<SyncPhase> $phases
     */
    public function __construct(#[AutowireIterator(SyncPhase::class)] iterable $phases)
    {
        $byName = [];
        foreach ($phases as $phase) {
            $name = $phase->phase()->value;
            if (isset($byName[$name])) {
                throw new LogicException(sprintf('Two services implement the sync phase "%s".', $name));
            }
            $byName[$name] = $phase;
        }

        foreach (Phase::cases() as $phase) {
            if (!isset($byName[$phase->value])) {
                throw new LogicException(sprintf('No service implements the sync phase "%s".', $phase->value));
            }
        }

        $this->phases = $byName;
    }

    /**
     * Runs every phase, or only the one given. A phase that throws is recorded as a failed dataset named after
     * it, and the phases after it still run.
     */
    public function run(Run $run, ?Phase $only = null): void
    {
        foreach ($only ? [$only] : Phase::cases() as $phase) {
            try {
                $this->phases[$phase->value]->run($run);
            } catch (Throwable $exception) {
                $run->record($phase->value, SyncStatus::Failed, $exception->getMessage());
            }
        }
    }
}
