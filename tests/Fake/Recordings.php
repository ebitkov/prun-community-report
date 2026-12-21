<?php

namespace App\Tests\Fake;

/**
 * Trimmed recordings of the reference-data responses (tests/Fixtures/recordings), with anything that names a
 * user removed: three planets (Montem in Moria, Hephaestus in Antares, AJ-120a in no Region), their systems, two
 * buildings, two workforces and the materials they refer to.
 */
final class Recordings
{
    public const string PLANET_INDEX_URL = 'https://raw.githubusercontent.com/ebitkov/fio-extension/refs/heads/main/csv/planets/index.csv';

    private const array FIO = [
        'https://rest.fnar.net/material/allmaterials' => 'material_allmaterials.json',
        'https://rest.fnar.net/systemstars' => 'systemstars.json',
        'https://rest.fnar.net/planet/allplanets/full' => 'planet_allplanets_full.json',
        'https://rest.fnar.net/building/allbuildings' => 'building_allbuildings.json',
        'https://rest.fnar.net/global/workforceneeds' => 'global_workforceneeds.json',
    ];

    /**
     * Makes the fake answer every reference-data request from the recordings.
     */
    public static function serveReferenceData(FakeFio $fakeFio): void
    {
        foreach (self::FIO as $url => $file) {
            $fakeFio->respond($url, self::read($file));
        }
        $fakeFio->respond(self::PLANET_INDEX_URL, self::read('planets_index.csv'));
    }

    public static function read(string $file): string
    {
        $contents = file_get_contents(__DIR__ . '/../Fixtures/recordings/' . $file);
        if (false === $contents) {
            throw new \RuntimeException(sprintf('No recording %s.', $file));
        }

        return $contents;
    }
}
