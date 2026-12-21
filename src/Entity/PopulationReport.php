<?php

namespace App\Entity;

use App\FIO\Resource\PopulationReport as FioPopulationReport;
use App\Repository\PopulationReportRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/**
 * One weekly population report (POPR) of a planet, as FIO lists it: the raw POPR series. Keyed by planet and the
 * report's simulation period, and upserted, so a correction from FIO overwrites the row.
 *
 * The per-tier values are kept by tier (pioneer, settler, technician, engineer, scientist), and the need fulfillment
 * by need; every value FIO reports is kept, whether a Figure reads it or not.
 */
#[ORM\Entity(repositoryClass: PopulationReportRepository::class)]
#[ORM\UniqueConstraint(fields: ['planet', 'simulationPeriod'])]
#[ORM\Index(fields: ['reportedAt'])]
class PopulationReport
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** The report's time, in UTC. */
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $reportedAt;

    #[ORM\Column]
    private bool $explorersGrace;

    /** @var array<string, int> by tier */
    #[ORM\Column(type: 'json')]
    private array $population;

    /** @var array<string, int> by tier */
    #[ORM\Column(type: 'json')]
    private array $populationDifference;

    /** @var array<string, float> by tier */
    #[ORM\Column(type: 'json')]
    private array $averageHappiness;

    /** @var array<string, float> by tier, the share of the tier without a job */
    #[ORM\Column(type: 'json')]
    private array $unemploymentRate;

    /** @var array<string, float> by tier */
    #[ORM\Column(type: 'json')]
    private array $openJobs;

    /** @var array<string, float> by need */
    #[ORM\Column(type: 'json')]
    private array $needFulfillment;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Planet $planet,
        /** The game's number of the planet's report: 0 for its first, one more each week. */
        #[ORM\Column]
        private int $simulationPeriod,
        FioPopulationReport $report,
    ) {
        $this->correct($report);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPlanet(): Planet
    {
        return $this->planet;
    }

    public function getSimulationPeriod(): int
    {
        return $this->simulationPeriod;
    }

    public function getReportedAt(): DateTimeImmutable
    {
        // The column holds the UTC wall-clock time, which Doctrine reads back in the server's timezone: read it as UTC.
        return new DateTimeImmutable($this->reportedAt->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));
    }

    public function isExplorersGrace(): bool
    {
        return $this->explorersGrace;
    }

    /**
     * @return array<string, int> by tier
     */
    public function getPopulation(): array
    {
        return $this->population;
    }

    /**
     * @return array<string, int> by tier
     */
    public function getPopulationDifference(): array
    {
        return $this->populationDifference;
    }

    /**
     * @return array<string, float> by tier
     */
    public function getAverageHappiness(): array
    {
        return $this->averageHappiness;
    }

    /**
     * @return array<string, float> by tier
     */
    public function getUnemploymentRate(): array
    {
        return $this->unemploymentRate;
    }

    /**
     * @return array<string, float> by tier
     */
    public function getOpenJobs(): array
    {
        return $this->openJobs;
    }

    /**
     * @return array<string, float> by need
     */
    public function getNeedFulfillment(): array
    {
        return $this->needFulfillment;
    }

    /**
     * Takes FIO's current reading of the report.
     */
    public function correct(FioPopulationReport $report): void
    {
        // A new instant of the same time would still be written back, so keep the one held.
        if (!isset($this->reportedAt) || $this->getReportedAt() != $report->reportedAt) {
            $this->reportedAt = $report->reportedAt;
        }
        $this->explorersGrace = $report->explorersGrace;
        $this->population = $report->population;
        $this->populationDifference = $report->populationDifference;
        $this->averageHappiness = $report->averageHappiness;
        $this->unemploymentRate = $report->unemploymentRate;
        $this->openJobs = $report->openJobs;
        $this->needFulfillment = $report->needFulfillment;
    }
}
