<?php

declare(strict_types=1);

namespace Pantono\Scheduler;

use Pantono\Scheduler\Event\PostScheduledJobRunEvent;
use Pantono\Scheduler\Event\PreScheduledJobRunEvent;
use Pantono\Scheduler\Event\ScheduledJobFailedEvent;
use Pantono\Scheduler\Model\JobResult;
use Pantono\Scheduler\Model\ScheduledJob;
use Pantono\Scheduler\Model\ScheduledJobRun;
use Pantono\Scheduler\Model\TickResult;
use Pantono\Scheduler\Repository\SchedulerRepository;
use Pantono\Scheduler\Runner\JobRunnerInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Runs the jobs from schedule.yml that are due in the current minute.
 *
 * Call runDue() once a minute: from cron (`* * * * * php bin/console schedule:run`), or from a
 * long-running process such as a queue worker through tick(). Each job is claimed in
 * scheduled_job_run for its minute before it runs, so extra ticks, overlapping cron runs or several
 * servers never run a job twice for the same minute.
 */
class Scheduler
{
    private ?string $lastTickMinute = null;

    public function __construct(
        private readonly ScheduleLoader $loader,
        private readonly SchedulerRepository $repository,
        private readonly JobRunnerInterface $runner,
        private readonly EventDispatcher $dispatcher,
    ) {
    }

    /**
     * @return list<ScheduledJob>
     */
    public function getJobs(): array
    {
        return $this->loader->getJobs();
    }

    /**
     * @return list<ScheduledJob>
     */
    public function getDueJobs(\DateTimeInterface $now): array
    {
        return array_values(array_filter($this->getJobs(), fn(ScheduledJob $job) => $job->isDue($now)));
    }

    public function runDue(?\DateTimeImmutable $now = null, ?OutputInterface $output = null, bool $dryRun = false): TickResult
    {
        $now = $now ?? new \DateTimeImmutable();
        $minute = $now->setTime((int)$now->format('G'), (int)$now->format('i'));
        $result = new TickResult();
        foreach ($this->getDueJobs($minute) as $job) {
            $result->add($job->getName(), $this->runJob($job, $minute, $output, $dryRun));
        }
        return $result;
    }

    /**
     * For long-running processes (e.g. a queue worker loop): runs the due jobs at most once per minute
     * per process and returns null otherwise. Claims still stop other processes running them again.
     */
    public function tick(?\DateTimeImmutable $now = null, ?OutputInterface $output = null): ?TickResult
    {
        $now = $now ?? new \DateTimeImmutable();
        $minute = $now->format('Y-m-d H:i');
        if ($minute === $this->lastTickMinute) {
            return null;
        }
        $this->lastTickMinute = $minute;
        return $this->runDue($now, $output);
    }

    public function getLastRun(ScheduledJob $job): ?ScheduledJobRun
    {
        return $this->repository->getLastRun($job->getName());
    }

    public function pruneRuns(\DateTimeImmutable $before): int
    {
        return $this->repository->pruneRunsBefore($before);
    }

    private function runJob(ScheduledJob $job, \DateTimeImmutable $minute, ?OutputInterface $output, bool $dryRun): string
    {
        if ($dryRun) {
            $output?->writeln(sprintf('<info>%s</info> is due (dry run, not started)', $job->getName()));
            return TickResult::SKIPPED;
        }
        $pre = new PreScheduledJobRunEvent($job, $minute);
        $this->dispatcher->dispatch($pre);
        if ($pre->isSkipped()) {
            $output?->writeln(sprintf('%s skipped by a listener', $job->getName()));
            return TickResult::SKIPPED;
        }
        if ($job->isWithoutOverlapping() && $this->repository->hasRunningRun($job->getName(), $minute->modify(sprintf('-%d seconds', $job->getTimeout())))) {
            $output?->writeln(sprintf('%s is still running from an earlier minute; not started again', $job->getName()));
            return TickResult::STILL_RUNNING;
        }
        $runId = $this->repository->claimRun($job->getName(), $minute, new \DateTimeImmutable(), gethostname() ?: null);
        if ($runId === null) {
            $output?->writeln(sprintf('%s already ran for %s', $job->getName(), $minute->format('Y-m-d H:i')));
            return TickResult::ALREADY_CLAIMED;
        }
        $output?->writeln(sprintf('Running <info>%s</info> (%s)', $job->getName(), $job->getCommand()));
        try {
            $jobResult = $this->runner->run($job);
        } catch (\Throwable $e) {
            $jobResult = new JobResult(1, '', $e->getMessage());
        }
        $status = match (true) {
            $jobResult->isTimedOut() => ScheduledJobRun::STATUS_TIMED_OUT,
            $jobResult->isSuccessful() => ScheduledJobRun::STATUS_SUCCEEDED,
            default => ScheduledJobRun::STATUS_FAILED,
        };
        $this->repository->finishRun(
            $runId,
            $status,
            $jobResult->getExitCode(),
            $jobResult->getOutput() !== '' ? $jobResult->getOutput() : null,
            $jobResult->getErrorOutput() !== '' ? $jobResult->getErrorOutput() : null,
            new \DateTimeImmutable()
        );
        if (!$jobResult->isSuccessful()) {
            $output?->writeln(sprintf('<error>%s %s</error> %s', $job->getName(), $status, $jobResult->getErrorOutput()));
            $this->dispatcher->dispatch(new ScheduledJobFailedEvent($job, $minute, $jobResult, $runId));
        }
        $this->dispatcher->dispatch(new PostScheduledJobRunEvent($job, $minute, $jobResult, $runId));
        return $jobResult->isSuccessful() ? TickResult::RAN : TickResult::FAILED;
    }
}
