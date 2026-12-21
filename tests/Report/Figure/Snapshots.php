<?php

namespace App\Tests\Report\Figure;

use App\Region;
use App\Report\BaseSpan;
use App\Report\PlanetUpload;
use App\Report\ReportInput;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds the in-memory input of a Snapshot Figure: Bases, uploads and the sites days of the sync-run log.
 */
final class Snapshots
{
    /** @var list<BaseSpan> */
    private array $bases = [];
    /** @var list<PlanetUpload> */
    private array $uploads = [];
    /** @var array<string, array<string, SyncStatus>> */
    private array $days = [];
    /** @var array<string, DateTimeImmutable> */
    private array $closedMonths = [];

    /**
     * @param list<int> $planets
     */
    public function __construct(
        private readonly string $month = '2026-12-01',
        private readonly string $reference = '2026-12-20',
        private readonly ?string $since = '2026-10-01',
        private readonly array $planets = [1, 2, 3],
        private readonly Region $region = Region::Hortus,
    ) {
    }

    public function base(int $planet, int $company, string $firstSeenOn, ?string $closedOn = null, bool $ghost = false, ?string $lastSeenOn = null): self
    {
        $this->bases[] = new BaseSpan(
            $planet,
            $company,
            $ghost,
            self::date($firstSeenOn),
            self::date($lastSeenOn ?? $firstSeenOn),
            null === $closedOn ? null : self::date($closedOn),
        );

        return $this;
    }

    public function upload(int $planet, string $uploadedOn, ?string $observedOn = null): self
    {
        $this->uploads[] = new PlanetUpload($planet, self::date($uploadedOn), self::date($observedOn ?? $uploadedOn));

        return $this;
    }

    /**
     * Every day from the 1st to the reference date synced sites ok, except those given as failed.
     */
    public function observedMonth(string ...$failed): self
    {
        for ($day = self::date($this->month); $day <= self::date($this->reference); $day = $day->modify('+1 day')) {
            $this->days[$day->format('Y-m-d')] = ['sites' => SyncStatus::Ok];
        }
        foreach ($failed as $day) {
            $this->days[$day] = ['sites' => SyncStatus::Failed];
        }
        ksort($this->days);

        return $this;
    }

    public function day(string $day, SyncStatus $sites): self
    {
        $this->days[$day] = ['sites' => $sites];
        ksort($this->days);

        return $this;
    }

    public function closed(string $month, string $closedOn): self
    {
        $this->closedMonths[$month] = self::date($closedOn);

        return $this;
    }

    public function input(): ReportInput
    {
        $lastUploadOn = [];
        foreach ($this->uploads as $upload) {
            $lastUploadOn[$upload->planetId] = max($lastUploadOn[$upload->planetId] ?? $upload->uploadedOn, $upload->uploadedOn);
        }

        return new ReportInput(
            $this->region,
            self::date($this->month),
            self::date($this->reference),
            $this->planets,
            $this->bases,
            $lastUploadOn,
            $this->days,
            uploads: $this->uploads,
            snapshotsSince: null === $this->since ? null : self::date($this->since),
            closedMonths: $this->closedMonths,
        );
    }

    private static function date(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }
}
