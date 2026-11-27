<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Event;

use Pantono\Scheduler\Model\ScheduledJob;
use Symfony\Contracts\EventDispatcher\Event;

abstract class AbstractScheduledJobEvent extends Event
{
    public function __construct(private readonly ScheduledJob $job, private readonly \DateTimeImmutable $scheduledFor)
    {
    }

    public function getJob(): ScheduledJob
    {
        return $this->job;
    }

    public function getScheduledFor(): \DateTimeImmutable
    {
        return $this->scheduledFor;
    }
}
