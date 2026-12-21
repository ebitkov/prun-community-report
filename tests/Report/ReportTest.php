<?php

namespace App\Tests\Report;

use App\Entity\Report;
use App\Region;
use App\Report\FigureResult;
use App\Report\Flag;
use App\Report\ReportClosed;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReportTest extends TestCase
{
    public function testRecordStoresTheResult(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable('2026-12-21 10:00');

        $report->record(
            'planets-in-region',
            new FigureResult(['settled' => 2], ['sites' => new DateTimeImmutable('2026-12-20')], [new Flag('stale_sites', ['count' => 1])]),
            $at,
        );

        $figure = $report->figure('planets-in-region');
        self::assertNotNull($figure);
        self::assertSame(['settled' => 2], $figure->getValue());
        self::assertSame(['sites' => '2026-12-20'], $figure->getAsOf());
        self::assertSame([['key' => 'stale_sites', 'params' => ['count' => 1]]], $figure->getFlags());
        self::assertSame($at, $figure->getComputedAt());
    }

    public function testRecordOverwritesTheSameFigure(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable('2026-12-21');

        $report->record('f', new FigureResult(['n' => 1], []), $at);
        $report->record('f', new FigureResult(['n' => 2], []), $at);

        self::assertCount(1, $report->getFigures());
        self::assertSame(['n' => 2], $report->figure('f')?->getValue());
    }

    public function testAClosedReportRefusesRecord(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-12-01'));
        $at = new DateTimeImmutable('2027-01-03');
        $report->record('f', new FigureResult(['n' => 1], []), $at);
        $report->close($at);

        try {
            $report->record('f', new FigureResult(['n' => 2], []), $at);
            self::fail('Expected ReportClosed.');
        } catch (ReportClosed) {
        }

        self::assertSame(['n' => 1], $report->figure('f')?->getValue());
        self::assertCount(1, $report->getFigures());
    }

    public function testAClosedReportRefusesASecondClose(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-12-01'));
        $report->close(new DateTimeImmutable('2027-01-03'));

        $this->expectException(ReportClosed::class);
        $report->close(new DateTimeImmutable('2027-01-04'));
    }

    #[DataProvider('closingDays')]
    public function testClosesOnIsTheThirdOfTheFollowingMonth(string $month, string $closesOn): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable($month.'-01'));

        self::assertSame($closesOn, $report->closesOn()->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function closingDays(): iterable
    {
        yield 'year end' => ['2026-12', '2027-01-03'];
        yield 'february' => ['2027-02', '2027-03-03'];
        yield 'november' => ['2026-11', '2026-12-03'];
    }

    public function testLastDay(): void
    {
        self::assertSame('2027-02-28', (new Report(Region::Hortus, new DateTimeImmutable('2027-02-01')))->lastDay()->format('Y-m-d'));
        self::assertSame('2028-02-29', (new Report(Region::Hortus, new DateTimeImmutable('2028-02-01')))->lastDay()->format('Y-m-d'));
    }

    public function testTheMonthIsNormalisedToItsFirstDay(): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable('2026-12-21 13:00'));

        self::assertSame('2026-12-01 00:00:00', $report->getMonth()->format('Y-m-d H:i:s'));
    }
}
