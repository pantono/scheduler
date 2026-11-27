<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Event;

/**
 * Fired after a run that exited non-zero or timed out, before PostScheduledJobRunEvent. Listen to this
 * to email or alert someone.
 */
class ScheduledJobFailedEvent extends PostScheduledJobRunEvent
{
}
