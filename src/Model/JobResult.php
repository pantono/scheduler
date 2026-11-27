<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Model;

/**
 * What a run of a job's command produced.
 */
final class JobResult
{
    public function __construct(
        private readonly int $exitCode,
        private readonly string $output = '',
        private readonly string $errorOutput = '',
        private readonly bool $timedOut = false,
    ) {
    }

    public function getExitCode(): int
    {
        return $this->exitCode;
    }

    public function getOutput(): string
    {
        return $this->output;
    }

    public function getErrorOutput(): string
    {
        return $this->errorOutput;
    }

    public function isTimedOut(): bool
    {
        return $this->timedOut;
    }

    public function isSuccessful(): bool
    {
        return !$this->timedOut && $this->exitCode === 0;
    }
}
