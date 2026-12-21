<?php

namespace App\Tests\Twig;

use App\Entity\BaseInterval;
use App\Sync\Phase\ReferenceDataPhase;
use App\Sync\Phase\SnapshotsPhase;
use App\Sync\Run;
use App\Tests\DatabaseTestCase;
use App\Tests\Fake\FakeFio;
use App\Tests\Fake\Recordings;
use App\Tests\Sync\Snapshots\SitesScenario;
use DateTimeImmutable;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class PlanetsChartTest extends DatabaseTestCase
{
    use InteractsWithLiveComponents;

    public function testAPlanetWithAnOpenBaseIsColonized(): void
    {
        $fakeFio = self::service(FakeFio::class);
        Recordings::serveReferenceData($fakeFio);
        Recordings::serveSites($fakeFio);
        $this->sync('2026-12-21');

        self::assertSame([1, 0], $this->colonization('moria'));
        self::assertSame([1, 0], $this->colonization('antares'));
        self::assertSame([0, 0], $this->colonization('hubur'));
    }

    public function testAPlanetWhoseBasesAllClosedIsNotColonized(): void
    {
        $fakeFio = self::service(FakeFio::class);
        Recordings::serveReferenceData($fakeFio);
        (new SitesScenario($fakeFio))->upload('OT-580b', '2026-12-21 08:00', ['s1' => 'c1', 's2' => 'c2']);
        $this->sync('2026-12-21');
        foreach ($this->entityManager->getRepository(BaseInterval::class)->findAll() as $interval) {
            $interval->close(new DateTimeImmutable('2026-12-22'));
        }
        $this->entityManager->flush();

        self::assertSame([0, 1], $this->colonization('moria'));
    }

    private function sync(string $date): void
    {
        $run = new Run(new DateTimeImmutable($date), logged: false);
        self::service(ReferenceDataPhase::class)->run($run);
        self::service(SnapshotsPhase::class)->run($run);
        $this->entityManager->clear();
    }

    /**
     * @return array{int, int} colonized and uncolonized planets
     */
    private function colonization(string $region): array
    {
        $component = $this->createLiveComponent('chart:planets', ['region' => $region]);
        $chart = $component->component()->getColonizationChart();

        /** @var array{int, int} */
        return array_map('intval', $chart->getData()['datasets'][0]['data']);
    }
}
