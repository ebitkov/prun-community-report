<?php

namespace App\Entity;

use App\Entity\SyncRun\Dataset;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * The sync-run log entry for one UTC day: the status of the day's latest run and of each dataset. A rerun on the
 * same day merges into it.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(fields: ['date'])]
class SyncRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: SyncStatus::class)]
    private SyncStatus $status;

    #[ORM\Column]
    private DateTimeImmutable $ranAt;

    /** @var Collection<int, Dataset> */
    #[ORM\OneToMany(targetEntity: Dataset::class, mappedBy: 'syncRun', cascade: ['persist'], orphanRemoval: true)]
    private Collection $datasets;

    public function __construct(
        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $date,
        SyncStatus $status,
        DateTimeImmutable $ranAt,
    ) {
        $this->status = $status;
        $this->ranAt = $ranAt;
        $this->datasets = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): DateTimeImmutable
    {
        return $this->date;
    }

    public function getStatus(): SyncStatus
    {
        return $this->status;
    }

    public function getRanAt(): DateTimeImmutable
    {
        return $this->ranAt;
    }

    /**
     * @return Collection<int, Dataset>
     */
    public function getDatasets(): Collection
    {
        return $this->datasets;
    }

    /**
     * Records a later run on the same day: its status becomes the day's. Its datasets go through recordDataset().
     */
    public function rerun(SyncStatus $status, DateTimeImmutable $ranAt): void
    {
        $this->status = $status;
        $this->ranAt = $ranAt;
    }

    /**
     * Records how a dataset fared, replacing an earlier entry of the same name.
     */
    public function recordDataset(string $name, SyncStatus $status, ?string $message): void
    {
        foreach ($this->datasets as $dataset) {
            if ($dataset->getName() === $name) {
                $dataset->update($status, $message);

                return;
            }
        }

        $this->datasets->add(new Dataset($this, $name, $status, $message));
    }
}
