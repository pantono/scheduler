<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Model;

/**
 * What one schedule:run tick did with each due job.
 */
final class TickResult
{
    public const string RAN = 'ran';
    public const string FAILED = 'failed';
    public const string ALREADY_CLAIMED = 'already_claimed';
    public const string STILL_RUNNING = 'still_running';
    public const string SKIPPED = 'skipped';

    /** @var array<string, string> job name => outcome */
    private array $outcomes = [];

    public function add(string $jobName, string $outcome): void
    {
        $this->outcomes[$jobName] = $outcome;
    }

    /**
     * @return array<string, string>
     */
    public function getOutcomes(): array
    {
        return $this->outcomes;
    }

    public function hasFailures(): bool
    {
        return in_array(self::FAILED, $this->outcomes, true);
    }
}
