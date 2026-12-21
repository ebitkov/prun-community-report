<?php

namespace App\Entity\Planet;

use App\Entity\Planet;
use App\Repository\Planet\SitesUploadRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * An upload of a planet's Site list to FIO, as the sync first saw it. Each new upload stamp gets one; it is what
 * tells an observed planet from a not-observed one, and a stale planet from a fresh one.
 */
#[ORM\Entity(repositoryClass: SitesUploadRepository::class)]
#[ORM\UniqueConstraint(fields: ['planet', 'uploadedAt'])]
class SitesUpload
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Planet $planet,
        /** FIO's upload stamp, in UTC. */
        #[ORM\Column]
        private DateTimeImmutable $uploadedAt,
        /** The UTC day of the run that first saw this upload. */
        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $observedOn,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlanet(): Planet
    {
        return $this->planet;
    }

    public function getUploadedAt(): DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function getObservedOn(): DateTimeImmutable
    {
        return $this->observedOn;
    }
}
