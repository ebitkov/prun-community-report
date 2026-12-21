<?php

namespace App\Entity;

use App\Repository\CogcPeriodRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/**
 * One program period of a planet's Chamber of Global Commerce, as FIO's COGC program log lists it: the raw COGC
 * series. Keyed by planet and the period's start, and upserted, so a correction from FIO overwrites the row.
 */
#[ORM\Entity(repositoryClass: CogcPeriodRepository::class)]
#[ORM\UniqueConstraint(fields: ['planet', 'startsAt'])]
#[ORM\Index(fields: ['startsAt'])]
class CogcPeriod
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Planet $planet,
        /** The period's start, in UTC. */
        #[ORM\Column(type: 'datetime_immutable')]
        private DateTimeImmutable $startsAt,
        /** The period's end, in UTC: the moment the next period may start. */
        #[ORM\Column(type: 'datetime_immutable')]
        private DateTimeImmutable $endsAt,
        /** FIO's program type, e.g. ADVERTISING_CHEMISTRY. */
        #[ORM\Column(length: 64)]
        private string $program,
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

    public function getStartsAt(): DateTimeImmutable
    {
        return self::utc($this->startsAt);
    }

    public function getEndsAt(): DateTimeImmutable
    {
        return self::utc($this->endsAt);
    }

    public function getProgram(): string
    {
        return $this->program;
    }

    /**
     * Takes FIO's current reading of the period.
     */
    public function correct(DateTimeImmutable $endsAt, string $program): void
    {
        $this->endsAt = $endsAt;
        $this->program = $program;
    }

    /**
     * The column holds the UTC wall-clock time, which Doctrine reads back in the server's timezone: read it as UTC.
     */
    private static function utc(DateTimeImmutable $instant): DateTimeImmutable
    {
        return new DateTimeImmutable($instant->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));
    }
}
