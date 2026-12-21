<?php

namespace App\Sync\HistorySeries;

use App\Entity\CogcPeriod;
use App\Entity\Planet;
use App\FIO\Client;
use App\Repository\CogcPeriodRepository;
use App\Sync\DatasetResult;
use App\Sync\ReferenceData\Listing;
use App\Sync\ReferenceData\StoredByFioId;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The raw COGC series: every planet's program periods from FIO's COGC program log (`COGCPrograms` on
 * `/planet/allplanets/full`), upserted by planet and period start.
 *
 * When no period is stored yet, it loads every period FIO holds (the launch backfill). After that it upserts only the
 * periods that started in the last RECENT_DAYS days, which is where FIO's corrections land.
 */
final readonly class CogcSync
{
    public const int RECENT_DAYS = 28;

    public function __construct(
        private Client $fio,
        private EntityManagerInterface $entityManager,
        private CogcPeriodRepository $periods,
        private StoredByFioId $stored,
    ) {
    }

    public function name(): string
    {
        return 'cogc';
    }

    /**
     * @param DateTimeImmutable $runDate the UTC day of the run
     */
    public function sync(DateTimeImmutable $runDate): DatasetResult
    {
        $backfill = $this->periods->isEmpty();
        $from = $backfill ? null : $runDate->setTime(0, 0)->modify(sprintf('-%d days', self::RECENT_DAYS));

        $planets = $this->stored->load(Planet::class);
        $stored = $this->periods->findStartingFrom($from);
        $unknown = [];
        $written = 0;

        foreach ($this->fio->getPlanets() as $fioPlanet) {
            if ([] === $fioPlanet->COGCPrograms) {
                continue;
            }
            $planet = $planets[(string) $fioPlanet->PlanetId] ?? null;
            if (null === $planet) {
                $unknown[] = (string) $fioPlanet->PlanetNaturalId;
                continue;
            }

            foreach ($fioPlanet->COGCPrograms as $program) {
                $type = $program['ProgramType'];
                if (null === $type || '' === $type) {
                    // A period nobody voted a program for: nothing runs.
                    continue;
                }
                $startsAt = self::instant($program['StartEpochMs']);
                if (null !== $from && $startsAt < $from) {
                    continue;
                }
                $endsAt = self::instant($program['EndEpochMs']);

                $key = CogcPeriodRepository::key((int) $planet->getId(), $startsAt);
                if (isset($stored[$key])) {
                    $stored[$key]->correct($endsAt, $type);
                } else {
                    $stored[$key] = new CogcPeriod($planet, $startsAt, $endsAt, $type);
                    $this->entityManager->persist($stored[$key]);
                }
                ++$written;
            }
        }

        $this->entityManager->flush();

        $message = sprintf('%s %d COGC periods.', $backfill ? 'Backfilled' : 'Upserted', $written);
        if ([] !== $unknown) {
            return new DatasetResult(SyncStatus::Degraded, sprintf(
                '%s Skipped %d planets that are not stored: %s',
                $message,
                count($unknown),
                Listing::of($unknown),
            ));
        }

        return new DatasetResult(SyncStatus::Ok, $message);
    }

    /**
     * FIO's epoch milliseconds as a UTC instant, to the second: the database keeps no more.
     */
    private static function instant(int $epochMs): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . intdiv($epochMs, 1000)))->setTimezone(new DateTimeZone('UTC'));
    }
}
