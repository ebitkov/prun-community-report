<?php

namespace App\Sync\ReferenceData;

use App\Entity\System;
use App\FIO\Client;
use App\Sync\DatasetResult;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Star systems, from FIO's `/systemstars`.
 */
final readonly class SystemsSync implements ReferenceDataset
{
    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private StoredByFioId $stored,
    ) {
    }

    public function name(): string
    {
        return 'systems';
    }

    public function sync(): DatasetResult
    {
        $systems = $this->stored->load(System::class);

        foreach ($this->fio->getSystemStars() as $fioSystem) {
            $system = $systems[$fioSystem->SystemId] ??= new System();
            $system->setFioId($fioSystem->SystemId);
            $system->setNaturalId($fioSystem->NaturalId);
            $system->setName($fioSystem->Name);
            $this->entityManager->persist($system);
        }

        $this->entityManager->flush();

        return new DatasetResult(SyncStatus::Ok);
    }
}
