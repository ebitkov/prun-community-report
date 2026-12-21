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
        return $this->firstSeenOn <= $day && ($this->closedOn === null || $this->closedOn > $day);
    }
}
