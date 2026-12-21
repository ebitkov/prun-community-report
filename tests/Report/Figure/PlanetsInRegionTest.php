<?php

namespace App\Tests\Report\Figure;

use App\Region;
use App\Report\BaseSpan;
use App\Report\Figure\PlanetsInRegion;
use App\Report\Flag;
use App\Report\ReportInput;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PlanetsInRegionTest extends TestCase
{
    public function testSettledAndUnsettledAtTheLatestObservedDay(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1, 2, 3],
            [$this->span(1, '2026-12-01')],
            ['2026-12-18' => $this->ok()],
        ));

        $this->assertSame(['settled' => 1, 'unsettled' => 2], $result->value);
        $this->assertEquals(['sites' => new DateTimeImmutable('2026-12-18', new DateTimeZone('UTC'))], $result->asOf);
    }

    public function testDegradedCountsAsObserved(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1],
            [$this->span(1, '2026-12-01')],
            ['2026-12-18' => $this->ok(), '2026-12-19' => ['sites' => SyncStatus::Degraded], '2026-12-20' => ['sites' => SyncStatus::Failed]],
        ));

        $this->assertEquals(new DateTimeImmutable('2026-12-19', new DateTimeZone('UTC')), $result->asOf['sites']);
    }

    public function testABaseClosedOnDIsNotSettled(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1],
            [$this->span(1, '2026-12-01', '2026-12-18')],
            ['2026-12-18' => $this->ok()],
        ));

        $this->assertSame(['settled' => 0, 'unsettled' => 1], $result->value);
    }

    public function testABaseFirstSeenAfterDIsNotSettled(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1],
            [$this->span(1, '2026-12-01')],
            ['2026-11-29' => $this->ok(), '2026-11-30' => $this->ok()],
            [],
            '2026-11-30',
            '2026-11-01',
        ));

        $this->assertSame(['settled' => 0, 'unsettled' => 1], $result->value);
    }

    public function testSeveralBasesOnOnePlanetCountOnce(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1, 2],
            [$this->span(1, '2026-12-01', null, 10), $this->span(1, '2026-12-02', null, 11)],
            ['2026-12-18' => $this->ok()],
        ));

        $this->assertSame(['settled' => 1, 'unsettled' => 1], $result->value);
    }

    public function testGhostBasesCount(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1],
            [$this->span(1, '2026-12-01', null, 10, true)],
            ['2026-12-18' => $this->ok()],
        ));

        $this->assertSame(['settled' => 1, 'unsettled' => 0], $result->value);
    }

    public function testNoObservedDayInTheMonthFallsBackToTheLatestBefore(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1],
            [$this->span(1, '2026-11-01')],
            ['2026-11-28' => $this->ok(), '2026-12-05' => ['sites' => SyncStatus::Failed]],
        ));

        $this->assertSame(['settled' => 1, 'unsettled' => 0], $result->value);
        $this->assertEquals(new DateTimeImmutable('2026-11-28', new DateTimeZone('UTC')), $result->asOf['sites']);
    }

    public function testNoSitesDataAtAll(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1, 2],
            [$this->span(1, '2026-12-01')],
            ['2026-12-18' => ['sites' => SyncStatus::Failed]],
        ));

        $this->assertSame(['settled' => 0, 'unsettled' => 2], $result->value);
        $this->assertSame([], $result->asOf);
    }

    public function testNoPlanets(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input([], [], ['2026-12-18' => $this->ok()]));

        $this->assertSame(['settled' => 0, 'unsettled' => 0], $result->value);
    }

    public function testStaleSitesFlag(): void
    {
        $figure = new PlanetsInRegion();
        $bases = [$this->span(1, '2026-12-01'), $this->span(2, '2026-12-01')];
        $days = ['2026-12-20' => $this->ok()];

        $result = $figure->compute($this->input([1, 2], $bases, $days, [
            1 => new DateTimeImmutable('2026-11-19'),
            2 => new DateTimeImmutable('2026-11-20'),
        ]));
        $this->assertEquals([new Flag('stale_sites', ['count' => 1])], $result->flags);

        $result = $figure->compute($this->input([1, 2], $bases, $days, [
            1 => new DateTimeImmutable('2026-12-19'),
            2 => new DateTimeImmutable('2026-11-20'),
        ]));
        $this->assertSame([], $result->flags);
    }

    public function testASettledPlanetWithoutAnUploadIsStale(): void
    {
        $result = (new PlanetsInRegion())->compute($this->input(
            [1],
            [$this->span(1, '2026-12-01')],
            ['2026-12-20' => $this->ok()],
        ));

        $this->assertEquals([new Flag('stale_sites', ['count' => 1])], $result->flags);
    }

    /**
     * @param list<int>                       $planets
     * @param list<BaseSpan>                  $bases
     * @param array<string, array<string, SyncStatus>> $days
     * @param array<int, DateTimeImmutable>   $uploads
     */
    private function input(array $planets, array $bases, array $days, array $uploads = [], string $reference = '2026-12-20', string $month = '2026-12-01'): ReportInput
    {
        return new ReportInput(
            Region::Hortus,
            new DateTimeImmutable($month),
            new DateTimeImmutable($reference),
            $planets,
            $bases,
            $uploads,
            $days,
        );
    }

    private function span(int $planet, string $first, ?string $closed = null, int $company = 10, bool $ghost = false): BaseSpan
    {
        return new BaseSpan(
            $planet,
            $company,
            $ghost,
            new DateTimeImmutable($first),
            new DateTimeImmutable($closed ?? $first),
            $closed === null ? null : new DateTimeImmutable($closed),
        );
    }

    /**
     * @return array<string, SyncStatus>
     */
    private function ok(): array
    {
        return ['sites' => SyncStatus::Ok];
    }
}
