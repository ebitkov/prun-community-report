<?php

namespace App\Entity;

use App\Repository\BaseIntervalRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * One Base's validity interval: a Site claimed by one Company, from the first to the last upload that saw it. A
 * Company change or a ghost-plot flip starts a new interval. Its dates are the UTC dates of FIO's uploads.
 */
#[ORM\Entity(repositoryClass: BaseIntervalRepository::class)]
#[ORM\Index(fields: ['closedOn'])]
#[ORM\Index(fields: ['siteId'])]
class BaseInterval
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** The upload that last saw the Base; it stays put on days the planet is not observed. */
    #[ORM\Column(type: 'date_immutable')]
    private DateTimeImmutable $lastSeenOn;

    /** The upload that no longer saw the Base; null while the interval is open. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?DateTimeImmutable $closedOn = null;

    public function __construct(
        /** FIO's PlanetSiteId: the game's id of the Site. */
        #[ORM\Column(length: 32)]
        private string $siteId,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Company $company,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private Planet $planet,
        /** A ghost plot: a Base FIO lists without a Plot (plot number -1). */
        #[ORM\Column]
        private bool $ghost,
        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $firstSeenOn,
    ) {
        $this->lastSeenOn = $firstSeenOn;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSiteId(): string
    {
        return $this->siteId;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getPlanet(): Planet
    {
        return $this->planet;
    }

    public function isGhost(): bool
    {
        return $this->ghost;
    }

    public function getFirstSeenOn(): DateTimeImmutable
    {
        return $this->firstSeenOn;
    }

    public function getLastSeenOn(): DateTimeImmutable
    {
        return $this->lastSeenOn;
    }

    public function getClosedOn(): ?DateTimeImmutable
    {
        return $this->closedOn;
    }

    public function isOpen(): bool
    {
        return null === $this->closedOn;
    }

    /**
     * Whether a sighting is this interval's Base: the same Site, Company and ghost state.
     */
    public function matches(string $siteId, string $companyFioId, bool $ghost): bool
    {
        return $this->siteId === $siteId && $this->company->getFioId() === $companyFioId && $this->ghost === $ghost;
    }

    public function seenOn(DateTimeImmutable $date): void
    {
        if ($date > $this->lastSeenOn) {
            $this->lastSeenOn = $date;
        }
    }

    public function close(DateTimeImmutable $date): void
    {
        $this->closedOn = $date;
    }
}
