<?php

namespace App\Tests\Report\Figure;

use App\Region;
use App\Report\Figure\EnvironmentDistribution;
use App\Report\PlanetEnvironment;
use App\Report\ReportInput;
use App\Report\Shape;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class EnvironmentDistributionTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new EnvironmentDistribution();

        self::assertSame('environment-distribution', $figure->key());
        self::assertSame(Shape::MonthEnd, $figure->shape());
        self::assertSame(['planets'], $figure->sources());
    }

    public function testEveryPlanetLandsInOneBucketPerDimension(): void
    {
        $result = (new EnvironmentDistribution())->compute($this->input([
            $this->planet(1, surface: true, temperature: -30, gravity: 0.2, pressure: 0.1, fertility: -1),
            $this->planet(2, surface: true, temperature: 20, gravity: 1, pressure: 1, fertility: 0),
            $this->planet(3, surface: false, temperature: 80, gravity: 3, pressure: 3, fertility: 0.5),
            $this->planet(4, surface: true, temperature: 20, gravity: 1, pressure: 1, fertility: -0.9),
        ]));

        self::assertSame([
            'surface' => ['rocky' => 3, 'gaseous' => 1],
            'temperature' => ['low' => 1, 'normal' => 2, 'high' => 1],
            'gravity' => ['low' => 1, 'normal' => 2, 'high' => 1],
            'pressure' => ['low' => 1, 'normal' => 2, 'high' => 1],
            'fertility' => ['infertile' => 1, 'low' => 1, 'normal' => 1, 'high' => 1],
        ], $result->value);
    }

    public function testTheThresholdsThemselvesAreNormal(): void
    {
        $result = (new EnvironmentDistribution())->compute($this->input([
            $this->planet(1, temperature: EnvironmentDistribution::TEMPERATURE_LOW, gravity: EnvironmentDistribution::GRAVITY_LOW, pressure: EnvironmentDistribution::PRESSURE_LOW),
            $this->planet(2, temperature: EnvironmentDistribution::TEMPERATURE_HIGH, gravity: EnvironmentDistribution::GRAVITY_HIGH, pressure: EnvironmentDistribution::PRESSURE_HIGH),
        ]));

        self::assertSame(['low' => 0, 'normal' => 2, 'high' => 0], $result->value['temperature']);
        self::assertSame(['low' => 0, 'normal' => 2, 'high' => 0], $result->value['gravity']);
        self::assertSame(['low' => 0, 'normal' => 2, 'high' => 0], $result->value['pressure']);
    }

    public function testAsOfIsTheLatestDayThePlanetsSynced(): void
    {
        $result = (new EnvironmentDistribution())->compute($this->input([$this->planet(1)], [
            '2026-12-18' => ['planets' => SyncStatus::Ok],
            '2026-12-19' => ['planets' => SyncStatus::Degraded],
            '2026-12-20' => ['planets' => SyncStatus::Failed],
        ]));

        self::assertEquals(['planets' => new DateTimeImmutable('2026-12-19', new DateTimeZone('UTC'))], $result->asOf);
        self::assertSame([], $result->flags);
    }

    public function testWithoutAnyPlanetsSyncAsOfIsEmpty(): void
    {
        $result = (new EnvironmentDistribution())->compute($this->input([$this->planet(1)], []));

        self::assertSame([], $result->asOf);
        self::assertSame(1, $result->value['surface']['rocky']);
    }

    public function testNoPlanets(): void
    {
        $result = (new EnvironmentDistribution())->compute($this->input([]));

        self::assertSame(['rocky' => 0, 'gaseous' => 0], $result->value['surface']);
    }

    /**
     * @param list<PlanetEnvironment>                  $planets
     * @param array<string, array<string, SyncStatus>> $days
     */
    private function input(array $planets, array $days = ['2026-12-20' => ['planets' => SyncStatus::Ok]]): ReportInput
    {
        $environments = [];
        foreach ($planets as $planet) {
            $environments[$planet->planetId] = $planet;
        }

        return new ReportInput(
            Region::Hortus,
            new DateTimeImmutable('2026-12-01', new DateTimeZone('UTC')),
            new DateTimeImmutable('2026-12-20', new DateTimeZone('UTC')),
            array_keys($environments),
            [],
            [],
            $days,
            $environments,
        );
    }

    private function planet(int $id, bool $surface = true, float $temperature = 20, float $gravity = 1, float $pressure = 1, float $fertility = -1): PlanetEnvironment
    {
        return new PlanetEnvironment($id, $surface, $temperature, $gravity, $pressure, $fertility);
    }
}
