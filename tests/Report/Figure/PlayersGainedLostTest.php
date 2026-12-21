<?php

namespace App\Tests\Report\Figure;

use App\Region;
use App\Report\Figure\PlayersGainedLost;
use App\Report\FigureResult;
use App\Report\Flag;
use App\Report\Section;
use App\Report\Shape;
use PHPUnit\Framework\TestCase;

class PlayersGainedLostTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new PlayersGainedLost();

        self::assertSame('players-gained-lost', $figure->key());
        self::assertSame(Section::Players, $figure->section());
        self::assertSame(Shape::DailySeries, $figure->shape());
        self::assertSame('players', $figure->unit());
        self::assertSame(['sites'], $figure->sources());
    }

    public function testAFirstBaseIsAGainAndALastBaseGoneIsALoss(): void
    {
        $result = $this->compute((new Snapshots())
            ->base(1, 10, '2026-12-05')
            ->base(2, 11, '2026-11-01', '2026-12-08')
            ->upload(1, '2026-12-04')->upload(1, '2026-12-05')
            ->upload(2, '2026-12-07')->upload(2, '2026-12-08')
            ->observedMonth());

        self::assertSame(['gained' => 1, 'lost' => 0, 'observed' => true, 'from' => null], $result->value['points']['2026-12-05']);
        self::assertSame(['gained' => 0, 'lost' => 1, 'observed' => true, 'from' => null], $result->value['points']['2026-12-08']);
        self::assertSame([1, 1], $this->totals($result));
    }

    public function testLosingOneOfSeveralBasesIsNoLoss(): void
    {
        $result = $this->compute((new Snapshots())
            ->base(1, 10, '2026-11-01', '2026-12-10')
            ->base(2, 10, '2026-11-01')
            ->upload(1, '2026-12-09')->upload(1, '2026-12-10')
            ->observedMonth());

        self::assertSame([0, 0], $this->totals($result));
    }

    public function testAMoveWithinTheRegionOnTheSameDayIsNeitherAGainNorALoss(): void
    {
        $result = $this->compute((new Snapshots())
            ->base(1, 10, '2026-11-01', '2026-12-10')
            ->base(2, 10, '2026-12-10')
            ->upload(1, '2026-12-09')->upload(1, '2026-12-10')
            ->upload(2, '2026-12-09')->upload(2, '2026-12-10')
            ->observedMonth());

        self::assertSame(['gained' => 0, 'lost' => 0, 'observed' => true, 'from' => null], $result->value['points']['2026-12-10']);
        self::assertSame([0, 0], $this->totals($result));
    }

    public function testLeavingForAnotherRegionIsALossHereAndAGainThere(): void
    {
        $hortus = $this->compute((new Snapshots(planets: [1], region: Region::Hortus))
            ->base(1, 10, '2026-11-01', '2026-12-10')
            ->upload(1, '2026-12-09')->upload(1, '2026-12-10')
            ->observedMonth());
        $antares = $this->compute((new Snapshots(planets: [4], region: Region::Antares))
            ->base(4, 10, '2026-12-10')
            ->upload(4, '2026-12-09')->upload(4, '2026-12-10')
            ->observedMonth());

        self::assertSame(1, $hortus->value['points']['2026-12-10']['lost']);
        self::assertSame([0, 1], $this->totals($hortus));
        self::assertSame(1, $antares->value['points']['2026-12-10']['gained']);
        self::assertSame([1, 0], $this->totals($antares));
    }

    public function testARestartUnderANewCompanyIsALossPlusAGain(): void
    {
        $result = $this->compute((new Snapshots())
            ->base(1, 10, '2026-11-01', '2026-12-10')
            ->base(1, 11, '2026-12-10')
            ->upload(1, '2026-12-09')->upload(1, '2026-12-10')
            ->observedMonth());

        self::assertSame(['gained' => 1, 'lost' => 1, 'observed' => true, 'from' => null], $result->value['points']['2026-12-10']);
    }

    public function testAChangeAfterAGapIsCountedOnceOnTheFirstDayThatObservesItWithItsSpan(): void
    {
        $result = $this->compute((new Snapshots())
            ->base(1, 10, '2026-11-01', '2026-12-07')
            ->base(2, 11, '2026-12-07')
            ->upload(1, '2026-12-03')->upload(1, '2026-12-07')
            ->upload(2, '2026-12-03')->upload(2, '2026-12-07')
            ->observedMonth('2026-12-04', '2026-12-05', '2026-12-06'));

        $points = $result->value['points'];
        foreach (['2026-12-04', '2026-12-05', '2026-12-06'] as $day) {
            self::assertSame(['gained' => 0, 'lost' => 0, 'observed' => false, 'from' => null], $points[$day], $day);
        }
        self::assertSame(['gained' => 1, 'lost' => 1, 'observed' => true, 'from' => '2026-12-04'], $points['2026-12-07']);
        self::assertSame([1, 1], $this->totals($result));
    }

    public function testAChangeRevealedAfterACloseGoesToTheEarliestLiveReport(): void
    {
        $result = $this->compute((new Snapshots())
            ->closed('2026-11', '2026-12-03')
            // Revealed on 5 December, after November closed on the 3rd.
            ->base(1, 10, '2026-11-01', '2026-11-29')
            ->upload(1, '2026-11-20')->upload(1, '2026-11-29', '2026-12-05')
            // Revealed on 2 December: November's Report counted it before it closed.
            ->base(2, 11, '2026-11-01', '2026-11-28')
            ->upload(2, '2026-11-27')->upload(2, '2026-11-28', '2026-12-02')
            ->observedMonth());

        self::assertSame(['gained' => 0, 'lost' => 1, 'observed' => true, 'from' => '2026-11-21'], $result->value['points']['2026-12-01']);
        self::assertSame([0, 1], $this->totals($result));
        self::assertEquals([new Flag('carried', ['count' => 1])], $result->flags);
    }

    public function testAChangeInAPreviousMonthThatIsStillLiveStaysThere(): void
    {
        $result = $this->compute((new Snapshots(reference: '2026-12-02'))
            ->base(1, 10, '2026-11-01', '2026-11-29')
            ->upload(1, '2026-11-20')->upload(1, '2026-11-29', '2026-12-02')
            ->observedMonth());

        self::assertSame([0, 0], $this->totals($result));
        self::assertSame([], $result->flags);
    }

    public function testTheFirstDayOfSnapshotHistoryIsNoGain(): void
    {
        $result = $this->compute((new Snapshots(since: '2026-12-03'))
            ->base(1, 10, '2026-12-03')
            ->base(2, 11, '2026-12-05')
            ->upload(1, '2026-12-03')->upload(2, '2026-12-03')->upload(2, '2026-12-05')
            ->observedMonth());

        self::assertArrayNotHasKey('2026-12-03', $result->value['points']);
        self::assertSame(0, $result->value['points']['2026-12-04']['gained']);
        self::assertSame([1, 0], $this->totals($result));
    }

    private function compute(Snapshots $snapshots): FigureResult
    {
        return (new PlayersGainedLost())->compute($snapshots->input());
    }

    /**
     * @return array{int, int} the month's gains and losses
     */
    private function totals(FigureResult $result): array
    {
        $gained = 0;
        $lost = 0;
        foreach ($result->value['points'] as $point) {
            $gained += $point['gained'];
            $lost += $point['lost'];
        }

        return [$gained, $lost];
    }
}
