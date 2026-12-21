<?php

namespace App\Report;

use DateTimeImmutable;

/**
 * What computing one Figure yields: its value, the day of each source it was computed from, and its Flags.
 */
final readonly class FigureResult
{
    /**
     * @param array<string, mixed>              $value
     * @param array<string, DateTimeImmutable>  $asOf  the UTC day of the data used, by source
     * @param list<Flag>                        $flags
     */
    public function __construct(
        public array $value,
        public array $asOf,
        public array $flags = [],
    ) {
    }
}
