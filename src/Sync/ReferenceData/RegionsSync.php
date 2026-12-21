<?php

namespace App\Sync\ReferenceData;

use App\Entity\Planet;
use App\FioExtension\PlanetIndex;
use App\FioExtension\PlanetIndexUnavailable;
use App\Sync\DatasetResult;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Each stored planet's Region, from fio-extension's planet index. Runs after the planets.
 *
 * A planet the index doesn't list gets no Region. A changed Region overwrites the stored one: it is a correction,
 * not a move. Without the index the stored Regions stay and the dataset is degraded, or failed if none are stored.
 */
final readonly class RegionsSync implements ReferenceDataset
{
    public function __construct(
        private PlanetIndex $index,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
    }

    public function name(): string
    {
        return 'regions';
    }

    public function sync(): DatasetResult
    {
        try {
            $regions = $this->index->regions();
        } catch (PlanetIndexUnavailable $exception) {
            if ($this->hasStoredRegions()) {
                return new DatasetResult(
                    SyncStatus::Degraded,
                    $exception->getMessage() . ' Kept the stored Regions.',
                );
            }

            return new DatasetResult(
                SyncStatus::Failed,
                $exception->getMessage() . ' No Regions are stored yet.',
            );
        }

        $unlisted = [];
        $changed = [];
        foreach ($this->entityManager->getRepository(Planet::class)->findAll() as $planet) {
            $naturalId = (string) $planet->getNaturalId();
            if (!array_key_exists($naturalId, $regions)) {
                $unlisted[] = $naturalId;
            }

            $region = $regions[$naturalId] ?? null;
            $stored = $planet->getRegion();
            if (null !== $stored && $stored !== $region) {
                $changed[] = sprintf('%s %s → %s', $naturalId, $stored->value, $region->value ?? 'none');
            }

            $planet->setRegion($region);
        }

        $this->entityManager->flush();

        $notes = [];
        if ([] !== $unlisted) {
            $notes[] = sprintf('%d planets are not in the planet index and have no Region: %s', count($unlisted), Listing::of($unlisted));
            $this->logger->notice('Planets not in the planet index have no Region: {planets}', ['planets' => implode(', ', $unlisted)]);
        }
        if ([] !== $changed) {
            $notes[] = sprintf('%d Regions changed: %s', count($changed), Listing::of($changed));
            $this->logger->warning('Regions changed in the planet index: {changes}', ['changes' => implode(', ', $changed)]);
        }

        return new DatasetResult(SyncStatus::Ok, [] === $notes ? null : implode('. ', $notes) . '.');
    }

    private function hasStoredRegions(): bool
    {
        return null !== $this->entityManager->createQueryBuilder()
            ->select('planet.id')
            ->from(Planet::class, 'planet')
            ->where('planet.region IS NOT NULL')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
