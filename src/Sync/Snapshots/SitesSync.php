<?php

namespace App\Sync\Snapshots;

use App\Entity\BaseInterval;
use App\Entity\Planet;
use App\Entity\Planet\SitesUpload;
use App\Repository\BaseIntervalRepository;
use App\Repository\Planet\SitesUploadRepository;
use App\Sites\PlanetSites;
use App\Sites\SiteRequestFailed;
use App\Sites\SitesFetcher;
use App\Sync\DatasetResult;
use App\Sync\ReferenceData\Listing;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Sites into Base intervals, for every Region planet that has player Sites or an open Base interval.
 *
 * A planet is observed only when its upload stamp moved since the last sync; then each Base it lists extends or
 * starts an interval and each open interval it no longer lists closes, all dated by the upload's UTC day, never
 * before launch. A planet whose stamp hasn't moved, or whose request failed, is not observed: it is left as it is.
 *
 * The dataset fails, writing nothing, when an answer has the wrong shape, more than 10% of the planet requests
 * fail, or the sync would close more than 20% of a Region's open Bases. Fewer failed requests degrade it.
 */
final readonly class SitesSync
{
    private const float MAX_FAILED_REQUESTS = 0.10;
    private const float MAX_CLOSED_SHARE = 0.20;
    /** Between two planet requests: a few requests per second. */
    private const float THROTTLE_SECONDS = 0.25;

    public function __construct(
        private SitesFetcher $fetcher,
        private EntityManagerInterface $entityManager,
        private BaseIntervalRepository $intervals,
        private SitesUploadRepository $uploads,
        private ClockInterface $clock,
    ) {
    }

    public function name(): string
    {
        return 'sites';
    }

    /**
     * @param DateTimeImmutable $runDate the UTC day of the run
     */
    public function sync(DateTimeImmutable $runDate): DatasetResult
    {
        $withSites = array_flip($this->fetcher->planetsWithSites());

        /** @var array<int, list<BaseInterval>> $open by planet id */
        $open = [];
        foreach ($this->intervals->findOpen() as $interval) {
            $open[(int) $interval->getPlanet()->getId()][] = $interval;
        }

        $planets = array_values(array_filter(
            $this->entityManager->getRepository(Planet::class)->findBy([], ['naturalId' => 'ASC']),
            static fn (Planet $planet) => null !== $planet->getRegion()
                && (isset($withSites[(string) $planet->getFioId()]) || isset($open[(int) $planet->getId()])),
        ));

        [$fetched, $failed] = $this->fetch($planets);

        if ([] !== $planets && count($failed) / count($planets) > self::MAX_FAILED_REQUESTS) {
            return new DatasetResult(SyncStatus::Failed, sprintf(
                '%d of %d planet requests failed, more than %d%%: %s. Wrote nothing.',
                count($failed),
                count($planets),
                self::MAX_FAILED_REQUESTS * 100,
                Listing::of($failed),
            ));
        }

        $latest = $this->uploads->latestByPlanet();
        $launch = $this->uploads->launchDay() ?? $runDate;
        $changes = new IntervalChanges();
        foreach ($fetched as [$planet, $sites]) {
            $previous = $latest[(int) $planet->getId()] ?? null;
            if (null === $sites->uploadedAt || (null !== $previous && $sites->uploadedAt <= $previous)) {
                continue;
            }

            $uploadedOn = new DateTimeImmutable($sites->uploadedAt->format('Y-m-d'), new DateTimeZone('UTC'));
            $changes->observe(
                $planet,
                $sites,
                max($uploadedOn, $launch),
                $open[(int) $planet->getId()] ?? [],
                new SitesUpload($planet, $sites->uploadedAt, $runDate),
            );
        }

        $tooManyClosed = $this->tooManyClosed($changes, $open);
        if ([] !== $tooManyClosed) {
            return new DatasetResult(SyncStatus::Failed, sprintf(
                'The sync would close more than %d%% of the open Bases in %s. Wrote nothing.',
                self::MAX_CLOSED_SHARE * 100,
                implode(', ', $tooManyClosed),
            ));
        }

        $changes->apply($this->entityManager);
        $this->entityManager->flush();

        if ([] !== $failed) {
            return new DatasetResult(SyncStatus::Degraded, sprintf(
                '%d of %d planet requests failed: %s.',
                count($failed),
                count($planets),
                Listing::of($failed),
            ));
        }

        return new DatasetResult(SyncStatus::Ok);
    }

    /**
     * @param list<Planet> $planets
     *
     * @return array{list<array{Planet, PlanetSites}>, list<string>} the planets' Sites, and the natural ids of
     *                                                               those whose request failed
     */
    private function fetch(array $planets): array
    {
        $fetched = [];
        $failed = [];
        foreach ($planets as $index => $planet) {
            if ($index > 0) {
                $this->clock->sleep(self::THROTTLE_SECONDS);
            }

            try {
                $fetched[] = [$planet, $this->fetcher->planetSites((string) $planet->getFioId())];
            } catch (SiteRequestFailed) {
                $failed[] = (string) $planet->getNaturalId();
            }
        }

        return [$fetched, $failed];
    }

    /**
     * @param array<int, list<BaseInterval>> $open
     *
     * @return list<string> the Regions where the changes would close more than 20% of the open Bases
     */
    private function tooManyClosed(IntervalChanges $changes, array $open): array
    {
        $openByRegion = [];
        foreach ($open as $intervals) {
            foreach ($intervals as $interval) {
                $region = $interval->getPlanet()->getRegion()?->label() ?? '';
                $openByRegion[$region] = ($openByRegion[$region] ?? 0) + 1;
            }
        }

        $regions = [];
        foreach ($changes->closedByRegion() as $region => $closed) {
            if ($closed / $openByRegion[$region] > self::MAX_CLOSED_SHARE) {
                $regions[] = sprintf('%s (%d of %d)', $region, $closed, $openByRegion[$region]);
            }
        }

        return $regions;
    }
}
