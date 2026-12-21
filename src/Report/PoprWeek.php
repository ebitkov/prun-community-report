<?php

namespace App\Report;

/**
 * One week of the Region's POPR: each planet's report for the week, or its last earlier one carried forward.
 */
final readonly class PoprWeek
{
    /**
     * @param array<int, PoprReading> $readings by planet id
     * @param int                     $carried  how many of the readings are carried forward from an earlier week
     */
    public function __construct(
        public array $readings,
        public int $carried,
    ) {
    }

    /**
     * The flag of a week that includes carried-forward planets, null for one that has none.
     *
     * @param string $week the week's first day, as it reads in the flag (e.g. 8 December)
     */
    public function carriedFlag(string $week): ?Flag
    {
        if (0 === $this->carried) {
            return null;
        }

        return new Flag('carried_forward', ['week' => $week, 'count' => $this->carried]);
    }
}
