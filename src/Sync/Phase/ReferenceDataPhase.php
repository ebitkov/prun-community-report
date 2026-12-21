<?php

namespace App\Sync\Phase;

use App\Sync\Phase;
use App\Sync\ReferenceData\BuildingsSync;
use App\Sync\ReferenceData\MaterialsSync;
use App\Sync\ReferenceData\PlanetsSync;
use App\Sync\ReferenceData\ReferenceDataset;
use App\Sync\ReferenceData\RegionsSync;
use App\Sync\ReferenceData\SystemsSync;
use App\Sync\ReferenceData\WorkforceNeedsSync;
use App\Sync\Run;
use App\Sync\SyncPhase;
use App\Sync\SyncStatus;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/**
 * The reference data: materials, systems, planets, buildings and workforce needs from FIO's bulk endpoints, then
 * each planet's Region from fio-extension. A dataset that fails doesn't stop the ones after it, which go on with
 * what is stored.
 */
final readonly class ReferenceDataPhase implements SyncPhase
{
    /** @var list<ReferenceDataset> in the order they run: each after the datasets it refers to */
    private array $datasets;

    public function __construct(
        MaterialsSync $materials,
        SystemsSync $systems,
        PlanetsSync $planets,
        BuildingsSync $buildings,
        WorkforceNeedsSync $workforceNeeds,
        RegionsSync $regions,
        private EntityManagerInterface $entityManager,
    ) {
        $this->datasets = [$materials, $systems, $planets, $buildings, $workforceNeeds, $regions];
    }

    public function phase(): Phase
    {
        return Phase::ReferenceData;
    }

    public function run(Run $run): void
    {
        foreach ($this->datasets as $dataset) {
            try {
                $result = $dataset->sync();
                $run->record($dataset->name(), $result->status, $result->message);
            } catch (Throwable $exception) {
                // Drop what the dataset left half-done, so the next one doesn't flush it.
                $this->entityManager->clear();
                $run->record($dataset->name(), SyncStatus::Failed, $exception->getMessage());
            }
        }
    }
}
