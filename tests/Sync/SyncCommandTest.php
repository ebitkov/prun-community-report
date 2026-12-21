<?php

namespace App\Tests\Sync;

use App\Command\SyncCommand;
use App\Entity\Report;
use App\Entity\SyncRun;
use App\Region;
use App\Sync\DailySync;
use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncRunLog;
use App\Sync\SyncRunner;
use App\Sync\SyncStatus;
use App\Tests\DatabaseTestCase;
use App\Tests\Fake\FakeFio;
use App\Tests\Fake\Recordings;
use ArrayObject;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;

final class SyncCommandTest extends DatabaseTestCase
{
    /** @var ArrayObject<int, Phase> */
    private ArrayObject $journal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = new ArrayObject();
        Recordings::serveReferenceData(self::service(FakeFio::class));
        Recordings::serveSites(self::service(FakeFio::class));
        Recordings::servePopulationReports(self::service(FakeFio::class));
    }

    public function testASuccessfulRunPrintsNothingAndLogsTheDayAsOk(): void
    {
        self::mockTime('2026-12-21 01:00:00 UTC');

        $tester = $this->appSync();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
        self::assertSame(['2026-12-21' => SyncStatus::Ok], $this->loggedDays());
        $reports = $this->entityManager->getRepository(Report::class)->findAll();
        self::assertCount(count(Region::cases()), $reports);
        foreach ($reports as $report) {
            self::assertTrue($report->isLive());
            self::assertSame('2026-12-01', $report->getMonth()->format('Y-m-d'));
        }
    }

    public function testNoRunBefore0100Utc(): void
    {
        self::mockTime('2026-12-21 00:59:59 UTC');

        $tester = $this->appSync();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame([], $this->loggedDays());
    }

    public function testASkipOnceTheDayIsOk(): void
    {
        self::mockTime('2026-12-21 01:00:00 UTC');
        self::service(SyncRunLog::class)->save(new Run(new DateTimeImmutable('2026-12-21')));

        self::mockTime('2026-12-21 05:00:00 UTC');
        $tester = $this->appSync();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame('2026-12-21 01:00:00', $this->entry('2026-12-21')->getRanAt()->format('Y-m-d H:i:s'));
    }

    #[DataProvider('unsuccessfulStatuses')]
    public function testARetryAfterAnUnsuccessfulRun(SyncStatus $status): void
    {
        self::mockTime('2026-12-21 01:00:00 UTC');
        $earlier = new Run(new DateTimeImmutable('2026-12-21'));
        $earlier->record('sites', $status);
        self::service(SyncRunLog::class)->save($earlier);

        self::mockTime('2026-12-21 01:15:00 UTC');
        $tester = $this->appSync();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $entry = $this->entry('2026-12-21');
        self::assertSame(SyncStatus::Ok, $entry->getStatus());
        self::assertSame('2026-12-21 01:15:00', $entry->getRanAt()->format('Y-m-d H:i:s'));
    }

    /**
     * @return iterable<string, array{SyncStatus}>
     */
    public static function unsuccessfulStatuses(): iterable
    {
        yield 'failed' => [SyncStatus::Failed];
        yield 'degraded' => [SyncStatus::Degraded];
    }

    public function testASecondProcessStopsQuietlyAtTheLock(): void
    {
        self::mockTime('2026-12-21 05:00:00 UTC');
        $lock = self::service(LockFactory::class)->createLock(DailySync::LOCK);
        self::assertTrue($lock->acquire());

        try {
            $tester = $this->appSync();
        } finally {
            $lock->release();
        }

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertSame('', $tester->getErrorOutput());
        self::assertSame([], $this->loggedDays());
    }

    public function testTheRunHoldsTheLockWhileThePhasesRun(): void
    {
        self::mockTime('2026-12-21 05:00:00 UTC');
        $lockHeld = null;

        $this->appSync(actions: [
            Phase::ReferenceData->value => static function () use (&$lockHeld) {
                $probe = self::service(LockFactory::class)->createLock(DailySync::LOCK);
                $lockHeld = !$probe->acquire();
            },
        ]);

        self::assertTrue($lockHeld);
    }

    public function testARunAt2359UtcLandsOnThatDayEvenIfItEndsAfterMidnight(): void
    {
        $clock = self::mockTime('2026-12-21 23:59:00 UTC');
        self::assertInstanceOf(MockClock::class, $clock);

        $this->appSync(actions: [
            Phase::Snapshots->value => static fn () => $clock->sleep(120),
        ]);

        self::assertSame(['2026-12-21' => SyncStatus::Ok], $this->loggedDays());
    }

    public function testTheDayIsTheUtcDayWhateverTheServerTimezone(): void
    {
        // 00:59 in Berlin is 23:59 UTC on the day before.
        Clock::set(new MockClock('2026-12-22 00:59:00', 'Europe/Berlin'));
        $this->appSync();

        // 01:01 in Berlin is 00:01 UTC: too early for the next day's run.
        Clock::set(new MockClock('2026-12-22 01:01:00', 'Europe/Berlin'));
        $this->appSync();

        self::assertSame(['2026-12-21' => SyncStatus::Ok], $this->loggedDays());
    }

    public function testAFailedRunPrintsErrorsAndIsRetried(): void
    {
        self::mockTime('2026-12-21 05:00:00 UTC');

        $tester = $this->appSync(actions: [
            Phase::HistorySeries->value => static fn () => throw new RuntimeException('FIO is down'),
        ]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('history-series', $tester->getErrorOutput());
        self::assertStringContainsString('FIO is down', $tester->getErrorOutput());
        self::assertSame(['2026-12-21' => SyncStatus::Failed], $this->loggedDays());
    }

    public function testADegradedRunPrintsErrors(): void
    {
        self::mockTime('2026-12-21 05:00:00 UTC');

        $tester = $this->appSync(actions: [
            Phase::Snapshots->value => static fn (Run $run) => $run->record('sites', SyncStatus::Degraded, '3 planets not observed'),
        ]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('sites', $tester->getErrorOutput());
        self::assertStringContainsString('3 planets not observed', $tester->getErrorOutput());
        self::assertSame(['2026-12-21' => SyncStatus::Degraded], $this->loggedDays());
    }

    public function testASinglePhaseRunsForDebuggingWithoutGatingOrLog(): void
    {
        self::mockTime('2026-12-21 00:30:00 UTC');

        $tester = $this->appSync(['--phase' => 'history-series'], actions: []);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame([Phase::HistorySeries], $this->journal->getArrayCopy());
        self::assertSame([], $this->loggedDays());
    }

    public function testAnUnknownPhaseIsRefused(): void
    {
        $tester = $this->appSync(['--phase' => 'nope'], actions: []);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('reference-data', $tester->getErrorOutput());
        self::assertSame([], $this->journal->getArrayCopy());
    }

    /**
     * Runs app:sync: the registered command, or, given actions, one whose phases record into the journal and do
     * those actions (keyed by phase value).
     *
     * @param array<string, string> $input
     * @param array<string, Closure(Run): mixed>|null $actions
     */
    private function appSync(array $input = [], ?array $actions = null): CommandTester
    {
        if (null === $actions) {
            $command = (new Application(self::$kernel))->find('app:sync');
        } else {
            $phases = array_map(
                fn (Phase $phase) => new RecordingPhase($phase, $this->journal, $actions[$phase->value] ?? null),
                Phase::cases(),
            );
            $command = new SyncCommand(new DailySync(
                new SyncRunner($phases),
                self::service(SyncRunLog::class),
                self::service(LockFactory::class),
                self::service(ClockInterface::class),
            ));
        }

        $tester = new CommandTester($command);
        $tester->execute($input, ['capture_stderr_separately' => true]);

        return $tester;
    }

    /**
     * @return array<string, SyncStatus>
     */
    private function loggedDays(): array
    {
        $this->entityManager->clear();

        $days = [];
        foreach ($this->entityManager->getRepository(SyncRun::class)->findAll() as $entry) {
            $days[$entry->getDate()->format('Y-m-d')] = $entry->getStatus();
        }

        return $days;
    }

    private function entry(string $date): SyncRun
    {
        $this->entityManager->clear();
        $entry = $this->entityManager->getRepository(SyncRun::class)->findOneBy(['date' => new DateTimeImmutable($date)]);
        self::assertNotNull($entry);

        return $entry;
    }
}
