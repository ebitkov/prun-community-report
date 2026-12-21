<?php

namespace App\Report;

use App\Report\Figure\PlanetsInRegion;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;

/**
 * A Region's Bases day by day, as the Players Figures read them: which Bases are valid on a day, whether the sites
 * dataset observed that day, and which planets' Site lists were stale. Days are UTC days written Y-m-d.
 */
final readonly class SnapshotHistory
{
    public const string SOURCE = 'sites';

    /** @var array<int, list<PlanetUpload>> by planet id, oldest stamp first */
    private array $uploads;

    /** @var array<string, true> the days whose sites dataset synced ok or degraded */
    private array $observed;

    /** @var array<int, true> the Region's planets, by id */
    private array $planets;

    public function __construct(private ReportInput $input)
    {
        $uploads = [];
        foreach ($input->uploads as $upload) {
            $uploads[$upload->planetId][] = $upload;
        }
        foreach ($uploads as $planet => $list) {
            usort($list, static fn (PlanetUpload $a, PlanetUpload $b): int => [$a->uploadedOn, $a->observedOn] <=> [$b->uploadedOn, $b->observedOn]);
            $uploads[$planet] = $list;
        }
        $this->uploads = $uploads;

        $observed = [];
        foreach ($input->days as $day => $datasets) {
            $status = $datasets[self::SOURCE] ?? null;
            if (SyncStatus::Ok === $status || SyncStatus::Degraded === $status) {
                $observed[(string) $day] = true;
            }
        }
        $this->observed = $observed;
        $this->planets = array_fill_keys($input->planets, true);
    }

    public static function addDays(string $day, int $days): string
    {
        return self::date($day)->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    public static function date(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }

    public function monthStart(): string
    {
        return $this->input->month->format('Y-m-01');
    }

    public function reference(): string
    {
        return $this->input->referenceDate->format('Y-m-d');
    }

    /**
     * The first day of Snapshot history, or null before it.
     */
    public function since(): ?string
    {
        return $this->input->snapshotsSince?->format('Y-m-d');
    }

    /**
     * @return list<string> every day of the month
     */
    public function monthDays(): array
    {
        $month = $this->input->month->format('Y-m');
        $days = [];
        for ($day = self::date($this->monthStart()); $day->format('Y-m') === $month; $day = $day->modify('+1 day')) {
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }

    /**
     * @return list<string> the month's days from the start of Snapshot history up to the reference date
     */
    public function reachedDays(): array
    {
        $since = $this->since();
        if (null === $since) {
            return [];
        }
        $reference = $this->reference();

        return array_values(array_filter($this->monthDays(), static fn (string $day): bool => $day >= $since && $day <= $reference));
    }

    public function isObserved(string $day): bool
    {
        return isset($this->observed[$day]);
    }

    /**
     * @return list<BaseSpan> the Bases on the Region's planets valid on the day
     */
    public function basesOn(string $day): array
    {
        $date = self::date($day);

        return array_values(array_filter(
            $this->input->bases,
            fn (BaseSpan $base): bool => isset($this->planets[$base->planetId]) && $base->validOn($date),
        ));
    }

    /**
     * @return array<int, list<BaseSpan>> the Bases on the Region's planets, by Company id
     */
    public function basesByCompany(): array
    {
        $byCompany = [];
        foreach ($this->input->bases as $base) {
            if (isset($this->planets[$base->planetId])) {
                $byCompany[$base->companyId][] = $base;
            }
        }
        ksort($byCompany);

        return $byCompany;
    }

    /**
     * Whether the planet's Site list was stale on the day: its latest upload stamped by then, if any, is more than
     * STALE_SITES_DAYS days older.
     */
    public function isStale(int $planet, string $day): bool
    {
        $latest = null;
        foreach ($this->uploads[$planet] ?? [] as $upload) {
            if ($upload->uploadedOn->format('Y-m-d') <= $day) {
                $latest = $upload;
            }
        }

        return null === $latest
            || $latest->uploadedOn->format('Y-m-d') < self::addDays($day, -PlanetsInRegion::STALE_SITES_DAYS);
    }

    /**
     * @param list<BaseSpan> $bases
     *
     * @return float the share of the Bases on planets whose Site list was stale on the day, to four places
     */
    public function staleShare(array $bases, string $day): float
    {
        if ([] === $bases) {
            return 0.0;
        }

        $stale = 0;
        foreach ($bases as $base) {
            if ($this->isStale($base->planetId, $day)) {
                ++$stale;
            }
        }

        return round($stale / count($bases), 4);
    }

    /**
     * The planet's latest upload stamped before the day.
     */
    public function previousUpload(int $planet, string $day): ?PlanetUpload
    {
        $previous = null;
        foreach ($this->uploads[$planet] ?? [] as $upload) {
            if ($upload->uploadedOn->format('Y-m-d') < $day) {
                $previous = $upload;
            }
        }

        return $previous;
    }

    /**
     * The planet's first upload stamped on the day: the one that revealed that day's changes.
     */
    public function uploadOn(int $planet, string $day): ?PlanetUpload
    {
        $first = null;
        foreach ($this->uploads[$planet] ?? [] as $upload) {
            if ($upload->uploadedOn->format('Y-m-d') === $day && (null === $first || $upload->observedOn < $first->observedOn)) {
                $first = $upload;
            }
        }

        return $first;
    }

    /**
     * @return array<string, DateTimeImmutable> the latest observed day of the sites dataset, if any
     */
    public function asOf(): array
    {
        $day = $this->input->latestObservedDay(self::SOURCE);

        return null === $day ? [] : [self::SOURCE => $day];
    }

    /**
     * A daily series measured from each reached day's Bases, each point with whether the day was observed and the
     * share of its Bases on stale planets; flagged when any point has stale Bases.
     *
     * @param callable(list<BaseSpan>): int $measure
     */
    public function series(callable $measure): FigureResult
    {
        $points = [];
        $staleDays = 0;
        $maxShare = 0.0;
        foreach ($this->reachedDays() as $day) {
            $bases = $this->basesOn($day);
            $share = $this->staleShare($bases, $day);
            $points[$day] = ['value' => $measure($bases), 'observed' => $this->isObserved($day), 'stale_share' => $share];
            if ($share > 0) {
                ++$staleDays;
                $maxShare = max($maxShare, $share);
            }
        }

        return new FigureResult(
            ['days' => $this->monthDays(), 'reference' => $this->reference(), 'points' => $points],
            $this->asOf(),
            $staleDays > 0 ? [new Flag('stale_sites', ['days' => $staleDays, 'max_percent' => (int) round($maxShare * 100)])] : [],
        );
    }
}
