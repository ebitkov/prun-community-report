<?php

namespace App\Report;

use App\Entity\Planet;
use App\Entity\SyncRun;
use App\Region;
use App\Repository\BaseIntervalRepository;
use App\Repository\CogcPeriodRepository;
use App\Repository\Planet\SitesUploadRepository;
use App\Repository\PopulationReportRepository;
use App\Repository\ReportRepository;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reads from the database exactly what a Report's Figures need, as the in-memory ReportInput.
 */
final readonly class ReportInputLoader
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BaseIntervalRepository $baseIntervals,
        private SitesUploadRepository $sitesUploads,
        private CogcPeriodRepository $cogcPeriods,
        private ReportRepository $reports,
        private PopulationReportRepository $populationReports,
    ) {
    }

    public function load(Region $region, DateTimeImmutable $month, DateTimeImmutable $referenceDate): ReportInput
    {
        $environments = $this->environments($region);
        $planets = array_keys($environments);

        $windowStart = ReportInput::windowStart($month);
        $bases = [];
        foreach ($this->baseIntervals->findOverlapping($planets, $windowStart, $referenceDate) as $interval) {
            $bases[] = new BaseSpan(
                (int) $interval->getPlanet()->getId(),
                (int) $interval->getCompany()->getId(),
                $interval->isGhost(),
                $interval->getFirstSeenOn(),
                $interval->getLastSeenOn(),
                $interval->getClosedOn(),
            );
        }

        return new ReportInput(
            $region,
            $month,
            $referenceDate,
            $planets,
            $bases,
            $this->sitesUploads->latestUploadByPlanet($planets, $referenceDate),
            $this->days($windowStart, $referenceDate),
            $environments,
            $this->cogcSpans($planets, $month, $referenceDate),
            $this->uploads($planets, $windowStart, $referenceDate),
            $this->sitesUploads->launchDay(),
            $this->closedMonths($region),
            $this->poprReadings($planets, $month, $referenceDate),
        );
    }

    /**
     * @param list<int> $planets
     *
     * @return list<PoprReading> the reports a month's weeks may read, up to the end of the reference date
     */
    private function poprReadings(array $planets, DateTimeImmutable $month, DateTimeImmutable $referenceDate): array
    {
        $to = (new DateTimeImmutable($referenceDate->format('Y-m-d'), new DateTimeZone('UTC')))->modify('+1 day');

        $readings = [];
        foreach ($this->populationReports->findReportedBetween($planets, PoprWeeks::earliestCarried($month), $to) as $report) {
            $readings[] = new PoprReading(
                (int) $report->getPlanet()->getId(),
                $report->getReportedAt(),
                $report->getPopulation(),
                $report->getUnemploymentRate(),
                $report->getOpenJobs(),
            );
        }

        return $readings;
    }

    /**
     * @param list<int> $planets
     *
     * @return list<PlanetUpload>
     */
    private function uploads(array $planets, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $utc = new DateTimeZone('UTC');

        return array_map(
            static fn (array $row): PlanetUpload => new PlanetUpload(
                $row['planet'],
                new DateTimeImmutable($row['uploadedOn'], $utc),
                new DateTimeImmutable($row['observedOn'], $utc),
            ),
            $this->sitesUploads->findForDays($planets, $from, $to),
        );
    }

    /**
     * @return array<string, DateTimeImmutable> the day each of the Region's Closed Reports closed, by Y-m
     */
    private function closedMonths(Region $region): array
    {
        $closed = [];
        foreach ($this->reports->findByRegion($region) as $report) {
            $closedOn = $report->getClosedOn();
            if (!$report->isLive() && null !== $closedOn) {
                $closed[$report->getMonth()->format('Y-m')] = new DateTimeImmutable($closedOn->format('Y-m-d'), new DateTimeZone('UTC'));
            }
        }

        return $closed;
    }

    /**
     * @return array<int, PlanetEnvironment> the Region's planets by id, in id order
     */
    private function environments(Region $region): array
    {
        /** @var list<array{id: int, hasSurface: bool, temperature: float, gravity: float, pressure: float, fertility: float}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('planet.id', 'planet.hasSurface', 'planet.temperature', 'planet.gravity', 'planet.pressure', 'planet.fertility')
            ->from(Planet::class, 'planet')
            ->where('planet.region = :region')
            ->setParameter('region', $region)
            ->orderBy('planet.id')
            ->getQuery()
            ->getArrayResult();

        $environments = [];
        foreach ($rows as $row) {
            $environments[(int) $row['id']] = new PlanetEnvironment(
                (int) $row['id'],
                (bool) $row['hasSurface'],
                (float) $row['temperature'],
                (float) $row['gravity'],
                (float) $row['pressure'],
                (float) $row['fertility'],
            );
        }

        return $environments;
    }

    /**
     * @param list<int> $planets
     *
     * @return list<CogcSpan> the periods that overlap the month up to the end of the reference date
     */
    private function cogcSpans(array $planets, DateTimeImmutable $month, DateTimeImmutable $referenceDate): array
    {
        $utc = new DateTimeZone('UTC');
        $from = new DateTimeImmutable($month->format('Y-m-d'), $utc);
        $to = (new DateTimeImmutable($referenceDate->format('Y-m-d'), $utc))->modify('+1 day');

        $spans = [];
        foreach ($this->cogcPeriods->findOverlapping($planets, $from, $to) as $period) {
            $spans[] = new CogcSpan(
                (int) $period->getPlanet()->getId(),
                $period->getStartsAt(),
                $period->getEndsAt(),
                $period->getProgram(),
            );
        }

        return $spans;
    }

    /**
     * @return array<string, array<string, SyncStatus>> each logged day's dataset statuses, by Y-m-d
     */
    private function days(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $days = [];
        /** @var list<SyncRun> $runs */
        $runs = $this->entityManager->createQueryBuilder()
            ->select('run', 'dataset')
            ->from(SyncRun::class, 'run')
            ->leftJoin('run.datasets', 'dataset')
            ->where('run.date >= :from')
            ->andWhere('run.date <= :to')
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('to', $to, 'date_immutable')
            ->orderBy('run.date')
            ->getQuery()
            ->getResult();
        foreach ($runs as $run) {
            $datasets = [];
            foreach ($run->getDatasets() as $dataset) {
                $datasets[$dataset->getName()] = $dataset->getStatus();
            }
            $days[$run->getDate()->format('Y-m-d')] = $datasets;
        }

        return $days;
    }
}
