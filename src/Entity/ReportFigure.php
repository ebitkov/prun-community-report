<?php

namespace App\Entity;

use App\Report\FigureResult;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * One Figure of a Report as last computed: its value, the days of the sources behind it, and its Flags.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(fields: ['report', 'figure'])]
class ReportFigure
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $value;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $computedAt;

    /** @var array<string, string> the UTC day (Y-m-d) of the data used, by source */
    #[ORM\Column(type: 'json')]
    private array $asOf;

    /** @var list<array{key: string, params: array<string, int|string>}> */
    #[ORM\Column(type: 'json')]
    private array $flags;

    /**
     * @internal called only by Report::record()
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'figures')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Report $report,
        #[ORM\Column(length: 64)]
        private string $figure,
        FigureResult $result,
        DateTimeImmutable $computedAt,
    ) {
        $this->overwrite($result, $computedAt);
    }

    /**
     * @internal called only by Report::record()
     */
    public function overwrite(FigureResult $result, DateTimeImmutable $computedAt): void
    {
        $this->value = $result->value;
        $this->computedAt = $computedAt;
        $this->asOf = array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $result->asOf);
        $this->flags = array_map(
            static fn ($flag): array => ['key' => $flag->key, 'params' => $flag->params],
            $result->flags,
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReport(): Report
    {
        return $this->report;
    }

    public function getFigure(): string
    {
        return $this->figure;
    }

    /** @return array<string, mixed> */
    public function getValue(): array
    {
        return $this->value;
    }

    public function getComputedAt(): DateTimeImmutable
    {
        return $this->computedAt;
    }

    /** @return array<string, string> */
    public function getAsOf(): array
    {
        return $this->asOf;
    }

    /** @return list<array{key: string, params: array<string, int|string>}> */
    public function getFlags(): array
    {
        return $this->flags;
    }
}
