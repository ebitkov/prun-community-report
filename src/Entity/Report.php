<?php

namespace App\Entity;

use App\Region;
use App\Repository\ReportRepository;
use App\Report\FigureResult;
use App\Report\ReportClosed;
use App\Report\ReportStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * The monthly Report of one Region: live until the 3rd of the following month, then closed and frozen.
 */
#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\UniqueConstraint(fields: ['region', 'month'])]
class Report
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** The first day of the month the Report covers (UTC). */
    #[ORM\Column(type: 'date_immutable')]
    private DateTimeImmutable $month;

    #[ORM\Column(enumType: ReportStatus::class)]
    private ReportStatus $status = ReportStatus::Live;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?DateTimeImmutable $closedOn = null;

    /** @var Collection<int, ReportFigure> */
    #[ORM\OneToMany(targetEntity: ReportFigure::class, mappedBy: 'report', cascade: ['persist'])]
    private Collection $figures;

    public function __construct(
        #[ORM\Column(enumType: Region::class)]
        private Region $region,
        DateTimeImmutable $month,
    ) {
        $this->month = new DateTimeImmutable($month->format('Y-m-01'), new DateTimeZone('UTC'));
        $this->figures = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRegion(): Region
    {
        return $this->region;
    }

    public function getMonth(): DateTimeImmutable
    {
        return $this->month;
    }

    public function getStatus(): ReportStatus
    {
        return $this->status;
    }

    public function isLive(): bool
    {
        return ReportStatus::Live === $this->status;
    }

    public function getClosedOn(): ?DateTimeImmutable
    {
        return $this->closedOn;
    }

    /**
     * The last day of the month the Report covers.
     */
    public function lastDay(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->month->format('Y-m-t'), new DateTimeZone('UTC'));
    }

    /**
     * The day the Report closes: the 3rd of the following month.
     */
    public function closesOn(): DateTimeImmutable
    {
        return $this->month->modify('first day of next month')->modify('+2 days');
    }

    /**
     * Stores a Figure's result, replacing its earlier one.
     *
     * @throws ReportClosed
     */
    public function record(string $figure, FigureResult $result, DateTimeImmutable $computedAt): void
    {
        $this->assertLive();

        $existing = $this->figure($figure);
        if (null !== $existing) {
            $existing->overwrite($result, $computedAt);

            return;
        }

        $this->figures->add(new ReportFigure($this, $figure, $result, $computedAt));
    }

    /**
     * @throws ReportClosed
     */
    public function close(DateTimeImmutable $on): void
    {
        $this->assertLive();

        $this->status = ReportStatus::Closed;
        $this->closedOn = $on;
    }

    public function figure(string $key): ?ReportFigure
    {
        foreach ($this->figures as $figure) {
            if ($figure->getFigure() === $key) {
                return $figure;
            }
        }

        return null;
    }

    /**
     * @return list<ReportFigure>
     */
    public function getFigures(): array
    {
        return array_values($this->figures->toArray());
    }

    private function assertLive(): void
    {
        if (!$this->isLive()) {
            throw new ReportClosed(sprintf('The %s Report for %s is closed.', $this->region->label(), $this->month->format('Y-m')));
        }
    }
}
