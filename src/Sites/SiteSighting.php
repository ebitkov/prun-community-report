<?php

namespace App\Sites;

/**
 * A Base as one upload lists it.
 */
final readonly class SiteSighting
{
    public function __construct(
        public string $siteId,
        public string $companyFioId,
        public string $companyName,
        /** Null for a new Company that has no code yet. */
        public ?string $companyCode,
        public bool $ghost,
    ) {
    }
}
