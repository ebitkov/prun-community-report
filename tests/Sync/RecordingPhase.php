<?php

namespace App\Tests\Sync;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncPhase;
use Closure;

/**
 * A phase for tests: it notes in a shared journal that it ran, then does whatever the test asks.
 */
final class RecordingPhase implements SyncPhase
{
    /**
     * @param \ArrayObject<int, Phase> $journal
     * @param (Closure(Run): void)|null $action
     */
    public function __construct(
        private readonly Phase $phase,
        private readonly \ArrayObject $journal,
        private readonly ?Closure $action = null,
    ) {
    }

    public function phase(): Phase
    {
        return $this->phase;
    }

    public function run(Run $run): void
    {
        $this->journal->append($this->phase);

        if (null !== $this->action) {
            ($this->action)($run);
        }
    }
}
