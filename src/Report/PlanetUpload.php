<?php

namespace App\Report;

use DateTimeImmutable;

/**
 * One upload of a planet's Site list to FIO: the UTC day of FIO's stamp, and the UTC day our sync first saw it.
 */
final readonly class PlanetUpload
{
    public function __construct(
        public int $planetId,
        public DateTimeImmutable $uploadedOn,
        public DateTimeImmutable $observedOn,
    ) {
    }
}
