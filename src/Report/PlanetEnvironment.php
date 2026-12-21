<?php

namespace App\Report;

/**
 * A planet's environment as FIO describes it: the values the Environment distribution sorts into buckets.
 */
final readonly class PlanetEnvironment
{
    /** FIO's fertility of a planet where nothing grows. */
    public const float INFERTILE = -1.0;

    public function __construct(
        public int $planetId,
        public bool $surface,
        public float $temperature,
        public float $gravity,
        public float $pressure,
        public float $fertility,
    ) {
    }

    public function isFertile(): bool
    {
        return self::INFERTILE !== $this->fertility;
    }

    /**
     * The growth factor a farm gets from the planet's fertility, as the game computes it: 1 + fertility × 10/33.
     */
    public function growthFactor(): float
    {
        return 1 + $this->fertility * (10 / 33);
    }
}
