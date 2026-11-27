<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Command;

use Pantono\Scheduler\Scheduler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class PruneScheduleRuns extends Command
{
    public function __construct(private readonly Scheduler $scheduler)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('schedule:prune')
            ->setDescription('Delete finished scheduler runs older than a number of days')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Keep this many days of history', '30');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = max(1, (int)$input->getOption('days'));
        $deleted = $this->scheduler->pruneRuns(new \DateTimeImmutable(sprintf('-%d days', $days)));
        $output->writeln(sprintf('Deleted %d scheduler run(s) older than %d days', $deleted, $days));
        return Command::SUCCESS;
    }
}
