<?php

namespace App\Sync\ReferenceData;

use App\Entity\Material;
use App\Entity\Workforce;
use App\FIO\Client;
use App\Sync\DatasetResult;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;

/**
 * What each workforce consumes, from FIO's `/global/workforceneeds`. Runs after the materials it refers to; each
 * sync replaces a workforce's needs.
 */
final readonly class WorkforceNeedsSync implements ReferenceDataset
{
    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private StoredByFioId $stored,
    ) {
    }

    public function name(): string
    {
        return 'workforce-needs';
    }

    public function sync(): DatasetResult
    {
        $materials = $this->stored->load(Material::class);
        $workforces = [];
        foreach ($this->entityManager->getRepository(Workforce::class)->findAll() as $workforce) {
            $workforces[(string) $workforce->getType()] = $workforce;
        }

        foreach ($this->fio->getWorkforceNeeds() as $fioWorkforce) {
            $workforce = $workforces[$fioWorkforce->WorkforceType] ??= (new Workforce())
                ->setType((string) $fioWorkforce->WorkforceType);

            foreach ($workforce->getNeeds()->toArray() as $need) {
                $workforce->removeNeed($need);
                $this->entityManager->remove($need);
            }

            foreach ($fioWorkforce->Needs as $fioNeed) {
                $material = $materials[$fioNeed['MaterialId']]
                    ?? throw new RuntimeException(sprintf('The material %s is not stored.', $fioNeed['MaterialTicker']));
                $workforce->addNeed((new Workforce\Need())
                    ->setMaterial($material)
                    ->setAmount($fioNeed['Amount']));
            }

            $this->entityManager->persist($workforce);
        }

        $this->entityManager->flush();

        return new DatasetResult(SyncStatus::Ok);
    }
}
