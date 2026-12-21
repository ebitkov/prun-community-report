<?php

namespace App\Sites;

use DateTimeImmutable;

/**
 * One planet's Site list as of its latest upload to FIO.
 */
final readonly class PlanetSites
{
    /**
     * @param DateTimeImmutable|null $uploadedAt FIO's upload stamp in UTC, to the second; null when the list is
     *                                           empty, which leaves nothing to date it by
     * @param list<SiteSighting> $bases the Bases: player Sites only, no infrastructure
     */
    public function __construct(
        public ?DateTimeImmutable $uploadedAt,
        public array $bases,
    ) {
    }
}
