<?php

namespace App\Tests\Report;

use App\Entity\Report;
use App\Region;
use App\Report\Staleness;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StalenessTest extends TestCase
{
    /**
     * @param array<string, string> $asOf
     */
    #[DataProvider('cases')]
    public function testIsStale(bool $expected, string $month, bool $closed, array $asOf, string $today): void
    {
        $report = new Report(Region::Hortus, new DateTimeImmutable($month));
        if ($closed) {
            $report->close($report->closesOn());
        }

        self::assertSame($expected, Staleness::isStale($report, $asOf, new DateTimeImmutable($today)));
    }

    /**
     * @return iterable<string, array{bool, string, bool, array<string, string>, string}>
     */
    public static function cases(): iterable
    {
        yield 'live, exactly 7 days old' => [false, '2026-12-01', false, ['sites' => '2026-12-14'], '2026-12-21'];
        yield 'live, 8 days old' => [true, '2026-12-01', false, ['sites' => '2026-12-13'], '2026-12-21'];
        yield 'closed, 7 days before month end' => [false, '2026-11-01', true, ['sites' => '2026-11-23'], '2027-06-01'];
        yield 'closed, 8 days before month end' => [true, '2026-11-01', true, ['sites' => '2026-11-22'], '2027-06-01'];
        yield 'live past month measured at its end' => [false, '2026-11-01', false, ['sites' => '2026-11-30'], '2026-12-15'];
        yield 'no source data' => [true, '2026-12-01', false, [], '2026-12-21'];
        yield 'one stale source among fresh ones' => [true, '2026-12-01', false, ['sites' => '2026-12-21', 'other' => '2026-12-01'], '2026-12-21'];
        yield 'time of day is ignored' => [false, '2026-12-01', false, ['sites' => '2026-12-14'], '2026-12-21 23:59'];
    }
}
