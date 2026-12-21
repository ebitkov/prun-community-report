<?php

namespace App\Report;

use DateTimeImmutable;

/**
 * One planet's weekly population report (POPR), with what the Demography Figures read from it.
 */
final readonly class PoprReading
{
    /**
     * @param array<string, int>   $population       by tier
     * @param array<string, float> $unemploymentRate by tier, the share of the tier without a job
     * @param array<string, float> $openJobs         by tier
     */
    public function __construct(
        public int $planetId,
        public DateTimeImmutable $reportedAt,
        public array $population,
        public array $unemploymentRate,
        public array $openJobs,
    ) {
    }
}
