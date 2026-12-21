<?php

namespace App\Tests\Sync;

use App\Sync\Phase;
use App\Sync\Run;
use App\Sync\SyncRunner;
use App\Sync\SyncStatus;
use ArrayObject;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SyncRunnerTest extends TestCase
{
    /** @var ArrayObject<int, Phase> */
    private ArrayObject $journal;

    protected function setUp(): void
    {
        $this->journal = new ArrayObject();
    }

    public function testThePhasesRunInAFixedOrder(): void
    {
        $runner = $this->runner(array_reverse(Phase::cases()));

        $runner->run($this->newRun());

        self::assertSame(
            [Phase::ReferenceData, Phase::Snapshots, Phase::HistorySeries, Phase::SyncRunLog, Phase::Materialize, Phase::Close],
            $this->journal->getArrayCopy(),
        );
    }

    public function testASinglePhaseRunsOnItsOwn(): void
    {
        $runner = $this->runner(Phase::cases());

        $runner->run($this->newRun(), Phase::HistorySeries);

        self::assertSame([Phase::HistorySeries], $this->journal->getArrayCopy());
    }

    public function testAPhaseThatThrowsIsRecordedAsFailedAndTheLaterPhasesStillRun(): void
    {
        $runner = $this->runner(Phase::cases(), [
            Phase::Snapshots->value => static fn () => throw new RuntimeException('FIO is down'),
        ]);
        $run = $this->newRun();

        $runner->run($run);

        self::assertCount(6, $this->journal);
        self::assertSame(SyncStatus::Failed, $run->status());
        self::assertSame(SyncStatus::Failed, $run->datasets()['snapshots']->status);
        self::assertSame('FIO is down', $run->datasets()['snapshots']->message);
    }

    public function testARunWithoutDatasetsIsOk(): void
    {
        self::assertSame(SyncStatus::Ok, $this->newRun()->status());
    }

    public function testARunTakesTheWorstStatusOfItsDatasets(): void
    {
        $run = $this->newRun();
        $run->record('materials', SyncStatus::Ok);
        $run->record('sites', SyncStatus::Degraded, '3 planets not observed');
        self::assertSame(SyncStatus::Degraded, $run->status());

        $run->record('cxpc', SyncStatus::Failed);
        self::assertSame(SyncStatus::Failed, $run->status());
    }

    /**
     * @param list<Phase> $phases
     * @param array<string, Closure(Run): void> $actions keyed by Phase value
     */
    private function runner(array $phases, array $actions = []): SyncRunner
    {
        return new SyncRunner(array_map(
            fn (Phase $phase) => new RecordingPhase($phase, $this->journal, $actions[$phase->value] ?? null),
            $phases,
        ));
    }

    private function newRun(): Run
    {
        return new Run(new DateTimeImmutable('2026-12-21'));
    }
}
