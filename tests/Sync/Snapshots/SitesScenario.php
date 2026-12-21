<?php

namespace App\Tests\Sync\Snapshots;

use App\Tests\Fake\FakeFio;

/**
 * Builds what FIO v2 answers about Sites, planet by planet: each planet's latest upload, or a failed request. The
 * site count lists every planet whose latest upload has player Sites.
 *
 * A Base is written `siteId => companyId`, or `siteId => [companyId, ghost]` for a ghost plot.
 */
final class SitesScenario
{
    public const string SITE_COUNT_URL = 'https://api.fnar.net/planet/sitecount';

    /** The planets of the reference-data recordings: Montem in Moria, Hephaestus in Antares, AJ-120a in none. */
    public const array PLANETS = [
        'OT-580b' => '7f1135f5d7792a058c8be66e7cbcb536',
        'ZV-307c' => '141a2d515f93ed71f844f71c877e4139',
        'AJ-120a' => '6280c234b38d673b1b87551cfe3cfa3b',
    ];

    /** @var array<string, string> FIO planet ids by natural id */
    private array $planets = self::PLANETS;

    /** @var array<string, int> player Sites by planet natural id */
    private array $counts = [];

    public function __construct(
        private readonly FakeFio $fakeFio,
    ) {
        $this->serveSiteCount();
    }

    /**
     * A planet beyond the recordings' three; the test stores it.
     */
    public function withPlanet(string $naturalId, string $fioId): self
    {
        $this->planets[$naturalId] = $fioId;

        return $this;
    }

    public function sitesUrl(string $naturalId): string
    {
        return 'https://api.fnar.net/planet/sites/' . $this->planets[$naturalId];
    }

    /**
     * The planet's latest upload, at a UTC time, with its Bases and one infrastructure Site.
     *
     * @param array<string, string|array{string, bool}> $bases
     */
    public function upload(string $naturalId, string $at, array $bases): self
    {
        $planetId = $this->planets[$naturalId];
        $timestamp = (new \DateTimeImmutable($at, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
        $rows = [[
            'PlanetSiteId' => md5('infrastructure' . $planetId),
            'PlanetId' => $planetId,
            'OwnerId' => $planetId,
            'OwnerName' => $naturalId,
            'OwnerCode' => $naturalId,
            'Type' => 'PLANETARY_PROJECT_WAREHOUSE',
            'PlotNumber' => 1,
            'Timestamp' => $timestamp,
            'GhostPlot' => false,
            'SiteId' => substr(md5('infrastructure' . $planetId), 0, 8),
        ]];

        foreach ($bases as $siteId => $base) {
            [$companyId, $ghost] = is_array($base) ? $base : [$base, false];
            $rows[] = [
                'PlanetSiteId' => $siteId,
                'PlanetId' => $planetId,
                'OwnerId' => $companyId,
                'OwnerName' => 'Company ' . $companyId,
                'OwnerCode' => strtoupper(substr($companyId, 0, 4)),
                'Type' => 'PLAYER_SITE',
                'PlotNumber' => $ghost ? -1 : count($rows) + 1,
                'Timestamp' => $timestamp,
                'GhostPlot' => $ghost,
                'SiteId' => substr($siteId, 0, 8),
            ];
        }

        return $this->serveSites($naturalId, (string) json_encode($rows), count($bases));
    }

    /**
     * The planet's Sites as FIO sends them, for shapes upload() can't write.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function rows(string $naturalId, array $rows): self
    {
        return $this->serveSites($naturalId, (string) json_encode($rows), count($rows));
    }

    /**
     * The planet's Sites request fails with an HTTP status; the planet stays in the site count.
     */
    public function fail(string $naturalId, int $status = 503): self
    {
        $this->fakeFio->respond($this->sitesUrl($naturalId), 'Service Unavailable', $status);
        $this->counts[$naturalId] ??= 1;
        $this->serveSiteCount();

        return $this;
    }

    public function failSiteCount(int $status = 503): self
    {
        $this->fakeFio->respond(self::SITE_COUNT_URL, '', $status);

        return $this;
    }

    private function serveSites(string $naturalId, string $body, int $count): self
    {
        $this->fakeFio->respond($this->sitesUrl($naturalId), $body);
        $this->counts[$naturalId] = $count;
        $this->serveSiteCount();

        return $this;
    }

    private function serveSiteCount(): void
    {
        $rows = [];
        foreach (array_filter($this->counts) as $naturalId => $count) {
            $rows[] = [
                'PlanetId' => $this->planets[$naturalId],
                'PlanetName' => $naturalId,
                'PlanetNaturalId' => $naturalId,
                'Count' => $count,
            ];
        }

        $this->fakeFio->respond(self::SITE_COUNT_URL, (string) json_encode($rows));
    }
}
