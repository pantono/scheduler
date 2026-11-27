<?php

declare(strict_types=1);

namespace Pantono\Scheduler;

use Pantono\Config\Config;
use Pantono\Scheduler\Cron\CronExpression;
use Pantono\Scheduler\Exception\InvalidCronExpression;
use Pantono\Scheduler\Exception\InvalidScheduleConfig;
use Pantono\Scheduler\Model\ScheduledJob;
use Pantono\Utilities\ApplicationHelper;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads schedule.yml from every config path (each module's conf/ folder, then the application's), in
 * the same order as the rest of Pantono's config, so later files win (an env-specific schedule.<env>.yml
 * after the plain one in each folder). Unlike other config types, entries
 * are merged key by key, so an application can switch off a module's job with just `enabled: false`,
 * or move it with just a new `expression`.
 *
 * Entry format:
 *   job_name:
 *     expression: '0 * * * *'      # five-field cron, or @hourly, @daily, ...
 *     command: 'products:update-counts'
 *     arguments: ['--quiet']        # optional
 *     enabled: true                 # optional, default true
 *     timeout: 3600                 # optional, seconds, default 3600
 *     without_overlapping: true     # optional, default true
 *     description: '...'           # optional
 */
class ScheduleLoader
{
    public const string FILE_NAME = 'schedule';

    /** @var list<ScheduledJob>|null */
    private ?array $jobs = null;

    /**
     * @param list<string>|null $paths folders to read; defaults to the application's config paths
     */
    public function __construct(private readonly Config $config, private readonly ?array $paths = null)
    {
    }

    /**
     * @return list<ScheduledJob>
     */
    public function getJobs(): array
    {
        if ($this->jobs === null) {
            $jobs = [];
            foreach ($this->getEntries() as $name => $entry) {
                $job = $this->buildJob((string)$name, $entry);
                if ($job !== null) {
                    $jobs[] = $job;
                }
            }
            $this->jobs = $jobs;
        }
        return $this->jobs;
    }

    public function getJob(string $name): ?ScheduledJob
    {
        foreach ($this->getJobs() as $job) {
            if ($job->getName() === $name) {
                return $job;
            }
        }
        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getEntries(): array
    {
        $entries = [];
        try {
            $env = ApplicationHelper::getEnv();
        } catch (\RuntimeException) {
            $env = null;
        }
        foreach ($this->paths ?? $this->config->getPaths() as $path) {
            $files = [sprintf('%s/%s.yml', $path, self::FILE_NAME)];
            if ($env !== null) {
                $files[] = sprintf('%s/%s.%s.yml', $path, self::FILE_NAME, $env);
            }
            foreach ($files as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $data = Yaml::parseFile($file);
                if ($data === null) {
                    continue;
                }
                if (!is_array($data)) {
                    throw new InvalidScheduleConfig($file . ' must be a map of job names to jobs');
                }
                foreach ($data as $name => $entry) {
                    if (!is_array($entry)) {
                        throw new InvalidScheduleConfig(sprintf('Job "%s" in %s must be a map', $name, $file));
                    }
                    // ${VAR} in values is read from the environment, as in the rest of Pantono's config.
                    $entry = ApplicationHelper::interpolateEnv($entry);
                    $entries[(string)$name] = array_merge($entries[(string)$name] ?? [], is_array($entry) ? $entry : []);
                }
            }
        }
        return $entries;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function buildJob(string $name, array $entry): ?ScheduledJob
    {
        $enabled = (bool)($entry['enabled'] ?? true);
        $command = $entry['command'] ?? null;
        $expression = $entry['expression'] ?? null;
        if (!$enabled && (!is_string($command) || !is_string($expression))) {
            // A bare `enabled: false` switching off a job that isn't otherwise configured here.
            return null;
        }
        if (!is_string($command) || trim($command) === '') {
            throw new InvalidScheduleConfig(sprintf('Job "%s" needs a command', $name));
        }
        if (!is_string($expression)) {
            throw new InvalidScheduleConfig(sprintf('Job "%s" needs an expression', $name));
        }
        $arguments = $entry['arguments'] ?? [];
        if (!is_array($arguments)) {
            throw new InvalidScheduleConfig(sprintf('Job "%s" arguments must be a list', $name));
        }
        try {
            $cron = new CronExpression($expression);
        } catch (InvalidCronExpression $e) {
            throw new InvalidScheduleConfig(sprintf('Job "%s": %s', $name, $e->getMessage()), 0, $e);
        }
        $timeout = (int)($entry['timeout'] ?? 3600);
        if ($timeout < 1) {
            throw new InvalidScheduleConfig(sprintf('Job "%s" timeout must be at least 1 second', $name));
        }
        return new ScheduledJob(
            $name,
            $cron,
            trim($command),
            array_values(array_map('strval', $arguments)),
            $enabled,
            $timeout,
            (bool)($entry['without_overlapping'] ?? true),
            isset($entry['description']) ? (string)$entry['description'] : null,
        );
    }
}
