<?php

namespace App\Sites;

/**
 * Where Sites come from. FIO v2 is the only source today; a fallback would be another implementation.
 */
interface SitesFetcher
{
    /**
     * @return list<string> the FIO ids of the planets that have player Sites
     *
     * @throws SitesShapeChanged when the answer isn't the shape it should be
     * @throws \Throwable when the request fails
     */
    public function planetsWithSites(): array;

    /**
     * @throws SiteRequestFailed when the request fails: a timeout, a 429, a 5xx or another error status
     * @throws SitesShapeChanged when the answer isn't the shape it should be
     */
    public function planetSites(string $planetFioId): PlanetSites;
}
