<?php

namespace App\Tests\Report;

use App\Report\Figure\PlanetsInRegion;
use App\Report\Figures;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class FiguresTest extends KernelTestCase
{
    public function testPlanetsInRegionIsRegistered(): void
    {
        $figures = self::getContainer()->get(Figures::class);

        $this->assertInstanceOf(PlanetsInRegion::class, $figures->get('planets-in-region'));
        $this->assertSame(['planets', 'demography', 'players'], array_keys($figures->bySection()));
    }

    public function testThePlanetsSectionInReportOrder(): void
    {
        $figures = self::getContainer()->get(Figures::class);

        $this->assertSame(
            ['planets-in-region', 'environment-distribution', 'cogc-programs'],
            array_map(static fn ($figure) => $figure->key(), $figures->bySection()['planets']),
        );
    }

    public function testTheDemographySectionInReportOrder(): void
    {
        $figures = self::getContainer()->get(Figures::class);

        $this->assertSame(
            ['population', 'populous-planets', 'unemployment-open-jobs'],
            array_map(static fn ($figure) => $figure->key(), $figures->bySection()['demography']),
        );
    }

    public function testThePlayersSectionInReportOrder(): void
    {
        $figures = self::getContainer()->get(Figures::class);

        $this->assertSame(
            ['players-in-region', 'bases-in-region', 'bases-per-player', 'players-gained-lost'],
            array_map(static fn ($figure) => $figure->key(), $figures->bySection()['players']),
        );
    }
}
