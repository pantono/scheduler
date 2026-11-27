<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Runner;

use Pantono\Scheduler\Model\JobResult;
use Pantono\Scheduler\Model\ScheduledJob;

interface JobRunnerInterface
{
    public function run(ScheduledJob $job): JobResult;
}
