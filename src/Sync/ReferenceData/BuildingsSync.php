<?php

namespace App\Sync\ReferenceData;

use App\Entity\Building;
use App\Entity\Expertise;
use App\Entity\Material;
use App\FIO\Client;
use App\Sync\DatasetResult;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

/**
 * Buildings with their expertise, construction costs and recipes, from FIO's `/building/allbuildings`. Runs after
 * the materials they refer to. Construction costs and recipes are stored once and not updated afterwards.
 */
final readonly class BuildingsSync implements ReferenceDataset
{
    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private StoredByFioId $stored,
    ) {
    }

    public function name(): string
    {
        return 'buildings';
    }

    public function sync(): DatasetResult
    {
        $buildings = $this->stored->load(Building::class);
        $materials = [];
        foreach ($this->entityManager->getRepository(Material::class)->findAll() as $material) {
            $materials[(string) $material->getTicker()] = $material;
        }
        $expertises = [];
        foreach ($this->entityManager->getRepository(Expertise::class)->findAll() as $expertise) {
            $expertises[(string) $expertise->getName()] = $expertise;
        }
        $recipes = [];
        foreach ($this->entityManager->getRepository(Building\Recipe::class)->findAll() as $recipe) {
            $recipes[(string) $recipe->getStandardName()] = $recipe;
        }

        $material = static fn (string $ticker): Material => $materials[$ticker]
            ?? throw new RuntimeException(sprintf('The material %s is not stored.', $ticker));

        foreach ($this->fio->getBuildings() as $fioBuilding) {
            $building = $buildings[$fioBuilding->BuildingId] ??= new Building();
            $building
                ->setFioId((string) $fioBuilding->BuildingId)
                ->setName((string) $fioBuilding->Name)
                ->setTicker((string) $fioBuilding->Ticker)
                ->setAreaCost((int) $fioBuilding->AreaCost)
                ->setRequiredPioneers((int) $fioBuilding->Pioneers)
                ->setRequiredSettlers((int) $fioBuilding->Settlers)
                ->setRequiredTechnicians((int) $fioBuilding->Technicians)
                ->setRequiredEngineers((int) $fioBuilding->Engineers)
                ->setRequiredScientists((int) $fioBuilding->Scientists);

            if (null !== $fioBuilding->Expertise) {
                $expertise = $expertises[$fioBuilding->Expertise] ??= (new Expertise())->setName($fioBuilding->Expertise);
                $building->setExpertise($expertise);
                $this->entityManager->persist($expertise);
            }

            if ($building->getConstructionCosts()->isEmpty()) {
                foreach ($fioBuilding->BuildingCosts as $fioCost) {
                    $cost = (new Building\Cost())
                        ->setAmount($fioCost['Amount'])
                        ->setMaterial($material($fioCost['CommodityTicker']));
                    $building->addConstructionCost($cost);
                    $this->entityManager->persist($cost);
                }
            }

            foreach ($fioBuilding->Recipes as $fioRecipe) {
                if (isset($recipes[$fioRecipe['StandardRecipeName']])) {
                    continue;
                }

                $recipe = (new Building\Recipe())
                    ->setName($fioRecipe['RecipeName'])
                    ->setStandardName($fioRecipe['StandardRecipeName'])
                    ->setDurationMs($fioRecipe['DurationMs']);
                foreach ($fioRecipe['Inputs'] as $fioInput) {
                    $recipe->addInput((new Building\Recipe\Ingredient())
                        ->setMaterial($material($fioInput['CommodityTicker']))
                        ->setAmount($fioInput['Amount']));
                }
                foreach ($fioRecipe['Outputs'] as $fioOutput) {
                    $recipe->addOutput((new Building\Recipe\Ingredient())
                        ->setMaterial($material($fioOutput['CommodityTicker']))
                        ->setAmount($fioOutput['Amount']));
                }
                $building->addRecipe($recipe);
                $recipes[$fioRecipe['StandardRecipeName']] = $recipe;
                $this->entityManager->persist($recipe);
            }

            $this->entityManager->persist($building);
        }

        $this->entityManager->flush();

        return new DatasetResult(SyncStatus::Ok);
    }
}
