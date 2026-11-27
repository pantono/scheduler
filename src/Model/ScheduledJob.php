<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Model;

use Pantono\Scheduler\Cron\CronExpression;

/**
 * One entry from schedule.yml: a console command and when to run it.
 */
final class ScheduledJob
{
    /**
     * @param list<string> $arguments passed to the command as they are, e.g. ['--days=30']
     * @param int $timeout seconds before the run is stopped and recorded as timed out
     * @param bool $withoutOverlapping skip a due run while the previous run of this job is still going
     */
    public function __construct(
        private readonly string $name,
        private readonly CronExpression $expression,
        private readonly string $command,
        private readonly array $arguments = [],
        private readonly bool $enabled = true,
        private readonly int $timeout = 3600,
        private readonly bool $withoutOverlapping = true,
        private readonly ?string $description = null,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getExpression(): CronExpression
    {
        return $this->expression;
    }

    public function getCommand(): string
    {
        return $this->command;
    }

    /**
     * @return list<string>
     */
    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    public function isWithoutOverlapping(): bool
    {
        return $this->withoutOverlapping;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function isDue(\DateTimeInterface $now): bool
    {
        return $this->enabled && $this->expression->isDue($now);
    }
}
