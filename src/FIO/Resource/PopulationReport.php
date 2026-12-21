<?php

namespace App\FIO\Resource;

use App\Tier;
use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * One row of FIO's population reports (`/csv/infrastructure/allreports`): a planet's weekly POPR.
 */
final readonly class PopulationReport
{
    public const array NEEDS = ['LifeSupport', 'Safety', 'Health', 'Comfort', 'Culture', 'Education'];

    /**
     * @param array<string, int>   $population           by tier
     * @param array<string, int>   $populationDifference by tier
     * @param array<string, float> $averageHappiness     by tier
     * @param array<string, float> $unemploymentRate     by tier
     * @param array<string, float> $openJobs             by tier
     * @param array<string, float> $needFulfillment      by need, as FIO names it (e.g. LifeSupport)
     */
    public function __construct(
        public string $planetNaturalId,
        public int $simulationPeriod,
        public DateTimeImmutable $reportedAt,
        public bool $explorersGrace,
        public array $population,
        public array $populationDifference,
        public array $averageHappiness,
        public array $unemploymentRate,
        public array $openJobs,
        public array $needFulfillment,
    ) {
    }

    /**
     * @param array<string, string> $row one CSV row, by column name
     *
     * @throws UnexpectedValueException when a column is missing or not a number
     */
    public static function fromCsv(array $row): self
    {
        $byTier = static function (string $prefix, callable $cast) use ($row): array {
            $values = [];
            foreach (Tier::cases() as $tier) {
                $values[$tier->value] = $cast(self::number($row, $prefix . ucfirst($tier->value)));
            }

            return $values;
        };
        $needs = [];
        foreach (self::NEEDS as $need) {
            $needs[$need] = (float) self::number($row, 'NeedFulfillment' . $need);
        }

        // Epoch milliseconds, kept to the second: the database keeps no more.
        $reportedAt = (new DateTimeImmutable('@' . intdiv((int) self::number($row, 'TimestampMs'), 1000)))
            ->setTimezone(new DateTimeZone('UTC'));

        return new self(
            self::column($row, 'PlanetNaturalId'),
            (int) self::number($row, 'SimulationPeriod'),
            $reportedAt,
            'true' === strtolower(self::column($row, 'ExplorersGraceEnabled')),
            $byTier('NextPopulation', static fn (string $v): int => (int) $v),
            $byTier('PopulationDifference', static fn (string $v): int => (int) $v),
            $byTier('AverageHappiness', static fn (string $v): float => (float) $v),
            $byTier('UnemploymentRate', static fn (string $v): float => (float) $v),
            $byTier('OpenJobs', static fn (string $v): float => (float) $v),
            $needs,
        );
    }

    /**
     * @param array<string, string> $row
     */
    private static function column(array $row, string $name): string
    {
        if (!isset($row[$name]) || '' === $row[$name]) {
            throw new UnexpectedValueException(sprintf('The population report has no %s.', $name));
        }

        return $row[$name];
    }

    /**
     * @param array<string, string> $row
     */
    private static function number(array $row, string $name): string
    {
        $value = self::column($row, $name);
        if (!is_numeric($value)) {
            throw new UnexpectedValueException(sprintf('The population report\'s %s is not a number: %s', $name, $value));
        }

        return $value;
    }
}
