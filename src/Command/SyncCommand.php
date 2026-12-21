<?php

namespace App\Command;

use App\Sync\DailySync;
use App\Sync\Phase;
use App\Sync\SyncStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Cron runs this every 15 minutes. It prints nothing on success, so cron mail fires only when something breaks.
 */
#[AsCommand(
    name: 'app:sync',
    description: 'Syncs all data sources, once per UTC day from 01:00 UTC, and logs how each dataset fared.',
)]
final class SyncCommand extends Command
{
    public function __construct(
        private readonly DailySync $sync,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'phase',
            null,
            InputOption::VALUE_REQUIRED,
            'Run only this phase, for debugging: at any time and without writing the sync-run log. One of: '
            . implode(', ', $this->phaseNames()),
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $phaseName = $input->getOption('phase');
        if (null === $phaseName) {
            $run = $this->sync->runIfDue();
            if (null === $run) {
                return Command::SUCCESS;
            }
        } else {
            $phase = Phase::tryFrom($phaseName);
            if (null === $phase) {
                $errors->writeln(sprintf(
                    'Unknown phase "%s". Use one of: %s.',
                    $phaseName,
                    implode(', ', $this->phaseNames()),
                ));

                return Command::INVALID;
            }

            $run = $this->sync->runPhase($phase);
            if (null === $run) {
                $errors->writeln('Another sync is running.');

                return Command::FAILURE;
            }
        }

        if (SyncStatus::Ok === $run->status()) {
            return Command::SUCCESS;
        }

        $errors->writeln(sprintf('Sync of %s %s:', $run->date->format('Y-m-d'), $run->status()->value));
        foreach ($run->datasets() as $name => $result) {
            if (SyncStatus::Ok !== $result->status) {
                $errors->writeln(sprintf(
                    ' - %s: %s%s',
                    $name,
                    $result->status->value,
                    null === $result->message ? '' : ' (' . $result->message . ')',
                ));
            }
        }

        return Command::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function phaseNames(): array
    {
        return array_map(static fn (Phase $phase) => $phase->value, Phase::cases());
    }
}
