<?php

namespace App\Sync\Snapshots;

use App\Entity\BaseInterval;
use App\Entity\Company;
use App\Entity\Planet;
use App\Entity\Planet\SitesUpload;
use App\Sites\PlanetSites;
use App\Sites\SiteSighting;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * What one sync's observed uploads do to the Base intervals, gathered before any is written so the drop guard can
 * refuse them all.
 */
final class IntervalChanges
{
    /** @var list<array{BaseInterval, DateTimeImmutable}> */
    private array $seen = [];

    /** @var list<array{BaseInterval, DateTimeImmutable}> */
    private array $closed = [];

    /** @var list<array{Planet, SiteSighting, DateTimeImmutable}> */
    private array $started = [];

    /** @var array<string, SiteSighting> the latest sighting of each listed Company, by its FIO id */
    private array $companies = [];

    /** @var list<SitesUpload> */
    private array $uploads = [];

    /**
     * An observed upload of a planet, dated to a UTC day.
     *
     * @param list<BaseInterval> $open the planet's open intervals
     * @param SitesUpload $upload the upload, to store with the changes
     */
    public function observe(Planet $planet, PlanetSites $sites, DateTimeImmutable $day, array $open, SitesUpload $upload): void
    {
        $this->uploads[] = $upload;
        $unseen = $open;
        foreach ($sites->bases as $base) {
            $this->companies[$base->companyFioId] = $base;
            foreach ($unseen as $key => $interval) {
                if ($interval->matches($base->siteId, $base->companyFioId, $base->ghost)) {
                    $this->seen[] = [$interval, $day];
                    unset($unseen[$key]);
                    continue 2;
                }
            }
            $this->started[] = [$planet, $base, $day];
        }

        foreach ($unseen as $interval) {
            $this->closed[] = [$interval, $day];
        }
    }

    /**
     * @return array<string, int> how many open intervals would close, by Region label
     */
    public function closedByRegion(): array
    {
        $closed = [];
        foreach ($this->closed as [$interval]) {
            $region = $interval->getPlanet()->getRegion()?->label() ?? '';
            $closed[$region] = ($closed[$region] ?? 0) + 1;
        }

        return $closed;
    }

    /**
     * Applies the changes: the intervals, every listed Company with its current name and code, and the uploads.
     */
    public function apply(EntityManagerInterface $entityManager): void
    {
        foreach ($this->seen as [$interval, $day]) {
            $interval->seenOn($day);
        }
        foreach ($this->closed as [$interval, $day]) {
            $interval->close($day);
        }

        $companies = [];
        foreach ($entityManager->getRepository(Company::class)->findAll() as $company) {
            $companies[(string) $company->getFioId()] = $company;
        }
        foreach ($this->companies as $fioId => $sighting) {
            $company = $companies[$fioId] ??= (new Company())->setFioId($fioId);
            $company->setName($sighting->companyName)->setCode($sighting->companyCode);
            $entityManager->persist($company);
        }

        foreach ($this->started as [$planet, $base, $day]) {
            $entityManager->persist(new BaseInterval($base->siteId, $companies[$base->companyFioId], $planet, $base->ghost, $day));
        }

        foreach ($this->uploads as $upload) {
            $entityManager->persist($upload);
        }
    }
}
