<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Event;

use Pantono\Scheduler\Model\JobResult;
use Pantono\Scheduler\Model\ScheduledJob;

/**
 * Fired after every run, whether it succeeded or not.
 */
class PostScheduledJobRunEvent extends AbstractScheduledJobEvent
{
    public function __construct(ScheduledJob $job, \DateTimeImmutable $scheduledFor, private readonly JobResult $result, private readonly int $runId)
    {
        parent::__construct($job, $scheduledFor);
    }

    public function getResult(): JobResult
    {
        return $this->result;
    }

    public function getRunId(): int
    {
        return $this->runId;
    }
}
