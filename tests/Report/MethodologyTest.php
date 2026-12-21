<?php

namespace App\Tests\Report;

use App\Report\Figure\PlanetsInRegion;
use App\Report\Figures;
use App\Report\Staleness;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class MethodologyTest extends KernelTestCase
{
    public function testEveryFigureHasWhatSourceAndGaps(): void
    {
        $figures = self::getContainer()->get(Figures::class);
        $translator = self::getContainer()->get(TranslatorInterface::class);

        foreach ($figures->all() as $figure) {
            foreach (['what', 'source', 'gaps'] as $field) {
                $id = $figure->key().'.'.$field;
                $text = $translator->trans($id, $figure->methodologyParameters() + ['max_age_days' => Staleness::MAX_AGE_DAYS], 'methodology');

                $this->assertNotSame('', $text, $id);
                $this->assertNotSame($id, $text, sprintf('The Figure "%s" has no methodology text for "%s".', $figure->key(), $field));
            }
        }
    }

    public function testThresholdsComeFromTheConstants(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $parameters = ['stale_sites_days' => PlanetsInRegion::STALE_SITES_DAYS, 'max_age_days' => Staleness::MAX_AGE_DAYS];

        $this->assertStringContainsString(
            (string) PlanetsInRegion::STALE_SITES_DAYS,
            $translator->trans('planets-in-region.caveats', $parameters, 'methodology'),
        );
        $this->assertStringContainsString(
            (string) Staleness::MAX_AGE_DAYS,
            $translator->trans('planets-in-region.gaps', $parameters, 'methodology'),
        );

        $yaml = (string) file_get_contents(self::getContainer()->getParameter('kernel.project_dir').'/translations/methodology+intl-icu.en.yaml');
        $this->assertSame(0, preg_match('/\b(30|7)\b/', $yaml), 'Thresholds must be ICU parameters, not literals.');
    }
}
