<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Event;

/**
 * Fired before a due job runs. Call skip() to leave it out of this tick; nothing is recorded.
 */
class PreScheduledJobRunEvent extends AbstractScheduledJobEvent
{
    private bool $skipped = false;

    public function skip(): void
    {
        $this->skipped = true;
    }

    public function isSkipped(): bool
    {
        return $this->skipped;
    }
}
