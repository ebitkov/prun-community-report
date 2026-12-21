<?php

namespace App\Tests\Report;

use App\Entity\BaseInterval;
use App\Entity\CogcPeriod;
use App\Entity\Company;
use App\Entity\Planet;
use App\Entity\Planet\SitesUpload;
use App\Entity\PopulationReport;
use App\FIO\Resource\PopulationReport as FioPopulationReport;
use App\Entity\SyncRun;
use App\Entity\System;
use App\Region;
use App\Sync\SyncStatus;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Builds the planets, Bases, uploads and sync-run log a Report test needs, straight into the database.
 */
final class ReportWorld
{
    private ?System $system = null;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function planet(string $naturalId, ?Region $region): Planet
    {
        $this->system ??= $this->persist((new System())->setFioId('system')->setName('System')->setNaturalId('SYS'));

        return $this->persist((new Planet())
            ->setFioId(md5($naturalId))
            ->setNaturalId($naturalId)
            ->setSystem($this->system)
            ->setGravity(1)
            ->setPressure(1)
            ->setTemperature(20)
            ->setHasSurface(true)
            ->setFertility(-1)
            ->setRegion($region));
    }

    public function company(string $fioId): Company
    {
        return $this->persist((new Company())->setFioId($fioId)->setName('Company ' . $fioId)->setCode(null));
    }

    public function base(Planet $planet, Company $company, string $firstSeenOn, ?string $closedOn = null, bool $ghost = false): BaseInterval
    {
        $interval = new BaseInterval(md5($planet->getNaturalId() . $company->getFioId() . $firstSeenOn), $company, $planet, $ghost, self::day($firstSeenOn));
        if (null !== $closedOn) {
            $interval->close(self::day($closedOn));
        }

        return $this->persist($interval);
    }

    public function upload(Planet $planet, string $uploadedAt, string $observedOn): SitesUpload
    {
        return $this->persist(new SitesUpload($planet, new DateTimeImmutable($uploadedAt, new DateTimeZone('UTC')), self::day($observedOn)));
    }

    public function cogcPeriod(Planet $planet, string $startsAt, string $endsAt, string $program): CogcPeriod
    {
        $utc = new DateTimeZone('UTC');

        return $this->persist(new CogcPeriod($planet, new DateTimeImmutable($startsAt, $utc), new DateTimeImmutable($endsAt, $utc), $program));
    }

    /**
     * @param array<string, int>   $population       by tier; tiers left out have none
     * @param array<string, float> $unemploymentRate by tier
     */
    public function populationReport(Planet $planet, int $period, string $reportedAt, array $population, array $unemploymentRate = []): PopulationReport
    {
        $tiers = ['pioneer' => 0, 'settler' => 0, 'technician' => 0, 'engineer' => 0, 'scientist' => 0];
        $rates = array_map('floatval', $tiers);

        return $this->persist(new PopulationReport($planet, $period, new FioPopulationReport(
            (string) $planet->getNaturalId(),
            $period,
            new DateTimeImmutable($reportedAt, new DateTimeZone('UTC')),
            false,
            $population + $tiers,
            $tiers,
            $rates,
            $unemploymentRate + $rates,
            $rates,
            array_fill_keys(FioPopulationReport::NEEDS, 1.0),
        )));
    }

    /**
     * @param array<string, SyncStatus> $others the day's other datasets, by name
     */
    public function logDay(string $date, SyncStatus $sites, ?SyncStatus $overall = null, array $others = []): SyncRun
    {
        $run = new SyncRun(self::day($date), $overall ?? $sites, new DateTimeImmutable($date . ' 06:00', new DateTimeZone('UTC')));
        $run->recordDataset('sites', $sites, null);
        foreach ($others as $name => $status) {
            $run->recordDataset($name, $status, null);
        }

        return $this->persist($run);
    }

    public function flush(): void
    {
        $this->entityManager->flush();
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function persist(object $entity): object
    {
        $this->entityManager->persist($entity);

        return $entity;
    }
}
