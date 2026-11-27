<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Model;

/**
 * A row of scheduled_job_run.
 */
final class ScheduledJobRun
{
    public const string STATUS_RUNNING = 'running';
    public const string STATUS_SUCCEEDED = 'succeeded';
    public const string STATUS_FAILED = 'failed';
    public const string STATUS_TIMED_OUT = 'timed_out';

    public function __construct(
        private readonly int $id,
        private readonly string $jobName,
        private readonly \DateTimeImmutable $scheduledFor,
        private readonly \DateTimeImmutable $dateStarted,
        private readonly string $status,
        private readonly ?\DateTimeImmutable $dateFinished = null,
        private readonly ?int $exitCode = null,
        private readonly ?string $output = null,
        private readonly ?string $error = null,
        private readonly ?string $host = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $date = fn(mixed $value): ?\DateTimeImmutable => $value === null ? null : new \DateTimeImmutable((string)$value);
        return new self(
            (int)$row['id'],
            (string)$row['job_name'],
            new \DateTimeImmutable((string)$row['scheduled_for']),
            new \DateTimeImmutable((string)$row['date_started']),
            (string)$row['status'],
            $date($row['date_finished'] ?? null),
            isset($row['exit_code']) ? (int)$row['exit_code'] : null,
            isset($row['output']) ? (string)$row['output'] : null,
            isset($row['error']) ? (string)$row['error'] : null,
            isset($row['host']) ? (string)$row['host'] : null,
        );
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getJobName(): string
    {
        return $this->jobName;
    }

    public function getScheduledFor(): \DateTimeImmutable
    {
        return $this->scheduledFor;
    }

    public function getDateStarted(): \DateTimeImmutable
    {
        return $this->dateStarted;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getDateFinished(): ?\DateTimeImmutable
    {
        return $this->dateFinished;
    }

    public function getExitCode(): ?int
    {
        return $this->exitCode;
    }

    public function getOutput(): ?string
    {
        return $this->output;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getHost(): ?string
    {
        return $this->host;
    }
}
