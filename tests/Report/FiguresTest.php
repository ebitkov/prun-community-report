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
        $this->assertSame(['planets'], array_keys($figures->bySection()));
    }
}
