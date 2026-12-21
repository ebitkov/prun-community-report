<?php

namespace App\Tests\FioExtension;

use App\FioExtension\PlanetIndex;
use App\FioExtension\PlanetIndexUnavailable;
use App\Region;
use App\Tests\Fake\Recordings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlanetIndexTest extends TestCase
{
    public function testTheIndexParsesFromItsTrimmedRecording(): void
    {
        self::assertSame(
            ['AJ-120a' => null, 'OT-580b' => Region::Moria, 'ZV-307c' => Region::Antares],
            PlanetIndex::parse(Recordings::read('planets_index.csv')),
        );
    }

    public function testTheColumnsAreFoundByName(): void
    {
        self::assertSame(
            ['OT-580b' => Region::Hubur],
            PlanetIndex::parse("region,planetName,planetNaturalId\r\nhubur,Montem,OT-580b\r\n"),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIndexes(): iterable
    {
        yield 'empty' => [''];
        yield 'no region column' => ["planetNaturalId,planetName\nOT-580b,Montem\n"];
        yield 'no planets' => ["planetNaturalId,region\n"];
        yield 'an unknown Region' => ["planetNaturalId,region\nOT-580b,nowhere\n"];
        yield 'a CX code instead of a slug' => ["planetNaturalId,region\nOT-580b,NC1\n"];
        yield 'no natural id' => ["planetNaturalId,region\n,moria\n"];
        yield 'an HTML error page' => ['<!DOCTYPE html><html><body>Not Found</body></html>'];
    }

    #[DataProvider('invalidIndexes')]
    public function testAnInvalidIndexIsRejected(string $csv): void
    {
        $this->expectException(PlanetIndexUnavailable::class);

        PlanetIndex::parse($csv);
    }
}
