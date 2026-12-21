<?php

namespace App\Entity\SyncRun;

use App\Entity\SyncRun;
use App\Sync\SyncStatus;
use Doctrine\ORM\Mapping as ORM;

/**
 * How one dataset fared on a day's latest run that synced it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sync_run_dataset')]
#[ORM\UniqueConstraint(fields: ['syncRun', 'name'])]
class Dataset
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'datasets')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private SyncRun $syncRun,
        #[ORM\Column(length: 64)]
        private string $name,
        #[ORM\Column(enumType: SyncStatus::class)]
        private SyncStatus $status,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $message = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSyncRun(): SyncRun
    {
        return $this->syncRun;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getStatus(): SyncStatus
    {
        return $this->status;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function update(SyncStatus $status, ?string $message): void
    {
        $this->status = $status;
        $this->message = $message;
    }
}
