<?php

namespace App\Report;

use DateTimeImmutable;

/**
 * What a Closed Report could not observe: the days its sources were missing and the Figures that carry flags or a
 * stale mark.
 */
final readonly class DataGapsNote
{
    /**
     * @param list<DateTimeImmutable> $notObservedDays
     * @param list<string>            $flaggedFigures  Figure keys, in report order
     */
    public function __construct(
        public array $notObservedDays,
        public array $flaggedFigures,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->notObservedDays && [] === $this->flaggedFigures;
    }
}
