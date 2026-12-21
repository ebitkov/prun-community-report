<?php

namespace App\Report;

use DateTimeImmutable;

/**
 * The stretch of days a company's Base on a planet was seen, until it closed.
 */
final readonly class BaseSpan
{
    public function __construct(
        public int $planetId,
        public int $companyId,
        public bool $ghost,
        public DateTimeImmutable $firstSeenOn,
        public DateTimeImmutable $lastSeenOn,
        public ?DateTimeImmutable $closedOn,
    ) {
    }

    public function validOn(DateTimeImmutable $day): bool
    {
        $day = $day->format('Y-m-d');

        return $this->firstSeenOn->format('Y-m-d') <= $day
            && ($this->closedOn === null || $this->closedOn->format('Y-m-d') > $day);
    }
}
