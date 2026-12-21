<?php

namespace App\Report\Figure;

use App\Report\BaseSpan;
use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\Flag;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use App\Report\SnapshotHistory;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * The Companies whose first Base in the Region appeared, and those whose last one disappeared, each day.
 *
 * A Company is gained on the first day it holds a Base in the Region after a day it held none, and lost on the first
 * day it holds none after a day it held one. So a Base moved within the Region on the same day (one interval closes
 * the day another of the same Company starts) is neither, and a restart under a new Company is a loss plus a gain.
 *
 * A change is dated by the upload that revealed it; when the planet's previous upload is more than a day older, the
 * change carries the span since then (from). A change dated in a Closed month and revealed after that month closed
 * goes to the 1st of the Report that was the earliest Live one on the day it was revealed, with its span.
 */
#[AsTaggedItem(priority: 100)]
final class PlayersGainedLost implements Figure
{
    public function key(): string
    {
        return 'players-gained-lost';
    }

    public function section(): Section
    {
        return Section::Players;
    }

    public function shape(): Shape
    {
        return Shape::DailySeries;
    }

    public function unit(): string
    {
        return 'players';
    }

    public function sources(): array
    {
        return [SnapshotHistory::SOURCE];
    }

    public function methodologyParameters(): array
    {
        return [];
    }

    public function compute(ReportInput $input): FigureResult
    {
        $history = new SnapshotHistory($input);
        $since = $history->since();
        $monthStart = $history->monthStart();
        $reference = $history->reference();
        // A change needs the day before it: the Bases are read from the window start on.
        $earliest = max($since ?? $reference, ReportInput::windowStart($input->month)->format('Y-m-d'));

        $points = [];
        foreach ($history->reachedDays() as $day) {
            if ($day > $since) {
                $points[$day] = ['gained' => 0, 'lost' => 0, 'observed' => $history->isObserved($day), 'from' => null];
            }
        }

        $carried = 0;
        foreach ($history->basesByCompany() as $bases) {
            foreach ($this->changes($bases, $history) as [$day, $gained, $from, $revealedOn]) {
                if ($day <= $earliest || $day > $reference) {
                    continue;
                }
                if ($day < $monthStart) {
                    if (!$this->carriedHere($day, $revealedOn, $input)) {
                        continue;
                    }
                    ++$carried;
                    $from ??= $day;
                    $day = $monthStart;
                }
                if (!isset($points[$day])) {
                    continue;
                }

                ++$points[$day][$gained ? 'gained' : 'lost'];
                if (null !== $from && (null === $points[$day]['from'] || $from < $points[$day]['from'])) {
                    $points[$day]['from'] = $from;
                }
            }
        }

        return new FigureResult(
            ['days' => $history->monthDays(), 'reference' => $reference, 'points' => $points],
            $history->asOf(),
            $carried > 0 ? [new Flag('carried', ['count' => $carried])] : [],
        );
    }

    /**
     * @param list<BaseSpan> $bases one Company's Bases in the Region
     *
     * @return list<array{string, bool, ?string, string}> each change: its day, whether it is a gain, the first day of
     *                                                     its span (null for none), and the day it was revealed
     */
    private function changes(array $bases, SnapshotHistory $history): array
    {
        $days = [];
        foreach ($bases as $base) {
            $days[$base->firstSeenOn->format('Y-m-d')] = true;
            if (null !== $base->closedOn) {
                $days[$base->closedOn->format('Y-m-d')] = true;
            }
        }
        ksort($days);

        $changes = [];
        foreach (array_keys($days) as $day) {
            $day = (string) $day;
            $after = self::holdsOn($bases, $day);
            if (self::holdsOn($bases, SnapshotHistory::addDays($day, -1)) === $after) {
                continue;
            }

            // The Bases whose start (for a gain) or close (for a loss) reveals the change.
            $revealing = array_filter(
                $bases,
                static fn (BaseSpan $base): bool => $after
                    ? $base->firstSeenOn->format('Y-m-d') === $day
                    : $base->closedOn?->format('Y-m-d') === $day,
            );

            // A gain could have happened right after the earliest previous upload; a loss only after the latest,
            // since the Company still held a Base on each of them.
            $from = null;
            $revealedOn = $day;
            foreach ($revealing as $base) {
                $previous = $history->previousUpload($base->planetId, $day);
                $start = null === $previous ? $day : SnapshotHistory::addDays($previous->uploadedOn->format('Y-m-d'), 1);
                $from = null === $from ? $start : ($after ? min($from, $start) : max($from, $start));
                $revealedOn = max($revealedOn, $history->uploadOn($base->planetId, $day)?->observedOn->format('Y-m-d') ?? $day);
            }

            $changes[] = [$day, $after, null !== $from && $from < $day ? $from : null, $revealedOn];
        }

        return $changes;
    }

    /**
     * @param list<BaseSpan> $bases
     */
    private static function holdsOn(array $bases, string $day): bool
    {
        $date = SnapshotHistory::date($day);
        foreach ($bases as $base) {
            if ($base->validOn($date)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a change dated before this Report's month belongs to it: its month had closed before the change was
     * revealed, and no Report between them was still open on that day.
     */
    private function carriedHere(string $day, string $revealedOn, ReportInput $input): bool
    {
        $month = substr($day, 0, 7);
        $closedOn = $input->closedMonths[$month] ?? null;
        if (null === $closedOn || $revealedOn <= $closedOn->format('Y-m-d')) {
            return false;
        }

        $here = $input->month->format('Y-m');
        foreach ($input->closedMonths as $between => $closed) {
            if ($between > $month && $between < $here && $closed->format('Y-m-d') >= $revealedOn) {
                return false;
            }
        }

        return true;
    }
}
