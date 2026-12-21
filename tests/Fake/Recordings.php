<?php

namespace App\Tests\Fake;

/**
 * Trimmed recordings of the reference-data responses (tests/Fixtures/recordings), with anything that names a
 * user removed. Reference data: three planets (Montem in Moria, Hephaestus in Antares, AJ-120a in no Region), their systems, two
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

    public const string POPULATION_REPORTS_URL = 'https://rest.fnar.net/csv/infrastructure/allreports';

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

    /**
     * Makes the fake answer FIO's population reports from the recording: six weekly reports each of Montem (OT-580b,
     * 11 November to 16 December 2026) and Hephaestus (ZV-307c, 12 November to 17 December 2026).
     */
    public static function servePopulationReports(FakeFio $fakeFio): void
    {
        $fakeFio->respond(self::POPULATION_REPORTS_URL, self::read('infrastructure_allreports.csv'));
    }

    /**
     * Makes the fake answer FIO v2's site count and the Sites of Montem and Hephaestus from the recordings. Each
     * planet has three Bases, an infrastructure Site and a ghost plot or a corporation's Site; Companies are renamed.
     */
    public static function serveSites(FakeFio $fakeFio): void
    {
        $fakeFio->respond('https://api.fnar.net/planet/sitecount', self::read('v2_planet_sitecount.json'));
        $fakeFio->respond('https://api.fnar.net/planet/sites/7f1135f5d7792a058c8be66e7cbcb536', self::read('v2_planet_sites_OT-580b.json'));
        $fakeFio->respond('https://api.fnar.net/planet/sites/141a2d515f93ed71f844f71c877e4139', self::read('v2_planet_sites_ZV-307c.json'));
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
