<?php

namespace App\Sync\ReferenceData;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Loads every stored entity of a class keyed by its FIO id, so a sync finds each in memory instead of querying.
 */
final readonly class StoredByFioId
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class an entity with a fioId field
     *
     * @return array<string, T>
     */
    public function load(string $class): array
    {
        /** @var array<string, T> */
        return $this->entityManager->createQueryBuilder()
            ->select('e')
            ->from($class, 'e', 'e.fioId')
            ->getQuery()
            ->getResult();
    }
}
