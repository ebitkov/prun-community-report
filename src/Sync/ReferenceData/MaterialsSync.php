<?php

namespace App\Sync\ReferenceData;

use App\Entity\Material;
use App\Entity\Material\Category;
use App\FIO\Client;
use App\Sync\DatasetResult;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Materials and their categories, from FIO's `/material/allmaterials`.
 */
final readonly class MaterialsSync implements ReferenceDataset
{
    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private StoredByFioId $stored,
    ) {
    }

    public function name(): string
    {
        return 'materials';
    }

    public function sync(): DatasetResult
    {
        $materials = $this->stored->load(Material::class);
        $categories = $this->stored->load(Category::class);

        foreach ($this->fio->getMaterials() as $fioMaterial) {
            $category = $categories[$fioMaterial->CategoryId] ??= new Category();
            $category->setFioId($fioMaterial->CategoryId);
            $category->setName($fioMaterial->CategoryName);
            $this->entityManager->persist($category);

            $material = $materials[$fioMaterial->MaterialId] ??= new Material();
            $material->setFioId($fioMaterial->MaterialId);
            $material->setName($fioMaterial->Name);
            $material->setTicker($fioMaterial->Ticker);
            $material->setMass($fioMaterial->Weight);
            $material->setVolume($fioMaterial->Volume);
            $material->setCategory($category);
            $this->entityManager->persist($material);
        }

        $this->entityManager->flush();

        return new DatasetResult(SyncStatus::Ok);
    }
}
