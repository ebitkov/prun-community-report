<?php

namespace App\Tests\Report\Figure;

use App\Report\Figure\BasesPerPlayer;
use App\Report\Section;
use App\Report\Shape;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class BasesPerPlayerTest extends TestCase
{
    public function testDefinition(): void
    {
        $figure = new BasesPerPlayer();

        self::assertSame('bases-per-player', $figure->key());
        self::assertSame(Section::Players, $figure->section());
        self::assertSame(Shape::MonthEnd, $figure->shape());
        self::assertSame('players', $figure->unit());
        self::assertSame(['sites'], $figure->sources());
    }

    public function testTheDistributionAtTheLatestObservedDay(): void
    {
        $result = (new BasesPerPlayer())->compute((new Snapshots())
            ->base(1, 10, '2026-11-01')
            ->base(2, 10, '2026-11-01')
            ->base(3, 10, '2026-11-01', null, true)
            ->base(1, 11, '2026-11-01')
            ->base(2, 12, '2026-11-01')
            ->base(3, 13, '2026-11-01', '2026-12-18')
            ->base(3, 14, '2026-12-19')
            ->observedMonth('2026-12-19', '2026-12-20')
            ->input());

        self::assertSame([
            'distribution' => [['bases' => 1, 'players' => 2], ['bases' => 3, 'players' => 1]],
            'players' => 3,
            'bases' => 5,
        ], $result->value);
        self::assertEquals(['sites' => new DateTimeImmutable('2026-12-18', new DateTimeZone('UTC'))], $result->asOf);
    }

    public function testNoSitesData(): void
    {
        $result = (new BasesPerPlayer())->compute((new Snapshots())
            ->base(1, 10, '2026-11-01')
            ->day('2026-12-20', SyncStatus::Failed)
            ->input());

        self::assertSame(['distribution' => [], 'players' => 0, 'bases' => 0], $result->value);
        self::assertSame([], $result->asOf);
    }
}
