<?php

namespace App\Sync\ReferenceData;

use App\Entity\Material;
use App\Entity\Planet;
use App\Entity\System;
use App\FIO\Client;
use App\FIO\Resource\Planet as FioPlanet;
use App\Sync\DatasetResult;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Planets with their environment, resources and infrastructure, from FIO's `/planet/allplanets/full`. Runs after
 * the systems and materials it refers to.
 */
final readonly class PlanetsSync implements ReferenceDataset
{
    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private StoredByFioId $stored,
    ) {
    }

    public function name(): string
    {
        return 'planets';
    }

    public function sync(): DatasetResult
    {
        $planets = $this->stored->load(Planet::class);
        $systems = $this->stored->load(System::class);
        $materials = $this->stored->load(Material::class);
        $withoutSystem = [];

        foreach ($this->fio->getPlanets() as $fioPlanet) {
            $system = $systems[$fioPlanet->SystemId] ?? null;
            if (null === $system) {
                $withoutSystem[] = (string) $fioPlanet->PlanetNaturalId;
                continue;
            }

            $planet = $planets[$fioPlanet->PlanetId] ??= new Planet();
            $planet
                ->setFioId((string) $fioPlanet->PlanetId)
                ->setNaturalId((string) $fioPlanet->PlanetNaturalId)
                ->setName($fioPlanet->PlanetName)
                ->setSystem($system)
                ->setGravity((float) $fioPlanet->Gravity)
                ->setTemperature((float) $fioPlanet->Temperature)
                ->setPressure((float) $fioPlanet->Pressure)
                ->setHasSurface((bool) $fioPlanet->Surface)
                ->setFertility((float) $fioPlanet->Fertility)
                ->setPlanetaryInfrastructure(self::infrastructure($fioPlanet));
            $this->syncResources($planet, $fioPlanet, $materials);

            $this->entityManager->persist($planet);
        }

        $this->entityManager->flush();

        if ([] !== $withoutSystem) {
            return new DatasetResult(SyncStatus::Degraded, sprintf(
                'Skipped %d planets in systems that are not stored: %s',
                count($withoutSystem),
                Listing::of($withoutSystem),
            ));
        }

        return new DatasetResult(SyncStatus::Ok);
    }

    /**
     * @param array<string, Material> $materials
     */
    private function syncResources(Planet $planet, FioPlanet $fioPlanet, array $materials): void
    {
        $stale = [];
        foreach ($planet->getResources() as $resource) {
            $stale[(string) $resource->getMaterial()?->getFioId()] = $resource;
        }

        foreach ($fioPlanet->Resources as $fioResource) {
            $material = $materials[$fioResource['MaterialId']] ?? null;
            if (null === $material) {
                throw new \RuntimeException(sprintf(
                    'Planet %s has the resource %s, which is not a stored material.',
                    $fioPlanet->PlanetNaturalId,
                    $fioResource['MaterialId'],
                ));
            }

            $resource = $stale[$fioResource['MaterialId']] ?? new Planet\Resource();
            unset($stale[$fioResource['MaterialId']]);

            $resource
                ->setMaterial($material)
                ->setType($fioResource['ResourceType'])
                ->setFactor($fioResource['Factor']);
            $planet->addResource($resource);
        }

        foreach ($stale as $resource) {
            $planet->removeResource($resource);
        }
    }

    /**
     * @return list<string>
     */
    private static function infrastructure(FioPlanet $fioPlanet): array
    {
        return array_keys(array_filter([
            Planet::INFRASTRUCTURE_ADMINISTRATION_CENTER => $fioPlanet->HasAdministrationCenter,
            Planet::INFRASTRUCTURE_WAREHOUSE => $fioPlanet->HasWarehouse,
            Planet::INFRASTRUCTURE_SHIPYARD => $fioPlanet->HasShipyard,
            Planet::INFRASTRUCTURE_LOCAL_MARKET => $fioPlanet->HasLocalMarket,
            Planet::INFRASTRUCTURE_CHAMBER_OF_GLOBAL_COMMERCE => $fioPlanet->HasChamberOfCommerce,
        ]));
    }
}
