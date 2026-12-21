<?php

namespace App\Report;

/**
 * A data-quality note on a Figure: a translation key with the parameters its message needs.
 */
final readonly class Flag
{
    /**
     * @param array<string, int|string> $params
     */
    public function __construct(
        public string $key,
        public array $params = [],
    ) {
    }
}
