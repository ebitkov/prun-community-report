<?php

namespace App\Report;

use DateTimeImmutable;

/**
 * One program period of a planet's Chamber of Global Commerce: the program it runs from start to end, in UTC.
 */
final readonly class CogcSpan
{
    public function __construct(
        public int $planetId,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public string $program,
    ) {
    }

    public function runsAt(DateTimeImmutable $instant): bool
    {
        return $this->startsAt <= $instant && $instant < $this->endsAt;
    }
}
