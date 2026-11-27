<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Command;

use Pantono\Scheduler\Scheduler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class ListSchedule extends Command
{
    public function __construct(private readonly Scheduler $scheduler)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('schedule:list')->setDescription('List scheduled jobs with their next and last runs');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = new \DateTimeImmutable();
        $table = new Table($output);
        $table->setHeaders(['Job', 'When', 'Command', 'Enabled', 'Next run', 'Last run', 'Last status']);
        foreach ($this->scheduler->getJobs() as $job) {
            $last = $this->scheduler->getLastRun($job);
            $table->addRow([
                $job->getName(),
                $job->getExpression()->getExpression(),
                trim($job->getCommand() . ' ' . implode(' ', $job->getArguments())),
                $job->isEnabled() ? 'yes' : 'no',
                $job->isEnabled() ? $job->getExpression()->getNextRunDate($now)->format('Y-m-d H:i') : '-',
                $last?->getScheduledFor()->format('Y-m-d H:i') ?? '-',
                $last?->getStatus() ?? '-',
            ]);
        }
        $table->render();
        return Command::SUCCESS;
    }
}
