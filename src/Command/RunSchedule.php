<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Command;

use Pantono\Scheduler\Scheduler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Run every minute, e.g. from cron: `* * * * * cd /app && php bin/console schedule:run >> cache/schedule.log 2>&1`
 */
class RunSchedule extends Command
{
    public function __construct(private readonly Scheduler $scheduler)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('schedule:run')
            ->setDescription('Run the scheduled jobs that are due this minute')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List the due jobs without running them');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->scheduler->runDue(null, $output, (bool)$input->getOption('dry-run'));
        if ($result->getOutcomes() === []) {
            $output->writeln('No jobs due', OutputInterface::VERBOSITY_VERBOSE);
        }
        return $result->hasFailures() ? Command::FAILURE : Command::SUCCESS;
    }
}
