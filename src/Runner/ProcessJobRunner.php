<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Runner;

use Pantono\Config\Config;
use Pantono\Scheduler\Model\JobResult;
use Pantono\Scheduler\Model\ScheduledJob;
use Pantono\Utilities\ApplicationHelper;

/**
 * Runs each job's console command in its own PHP process, so one job's memory use, fatal error or
 * leftover state can't affect the next. The console script defaults to bin/console under the
 * application root; set scheduler.console in config.yml to change it.
 */
class ProcessJobRunner implements JobRunnerInterface
{
    private const int MAX_CAPTURED_BYTES = 65536;

    public function __construct(private readonly Config $config)
    {
    }

    public function run(ScheduledJob $job): JobResult
    {
        $command = array_merge([PHP_BINARY, $this->getConsolePath(), $job->getCommand()], $job->getArguments(), ['--no-interaction']);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ApplicationHelper::getApplicationRoot());
        if (!is_resource($process)) {
            return new JobResult(1, '', 'Could not start ' . $job->getCommand());
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = $errorOutput = '';
        $deadline = microtime(true) + $job->getTimeout();
        $timedOut = false;
        $exitCode = null;
        while (true) {
            $output .= (string)stream_get_contents($pipes[1]);
            $errorOutput .= (string)stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = $status['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($process, 15);
                usleep(500000);
                if (proc_get_status($process)['running']) {
                    proc_terminate($process, 9);
                }
                break;
            }
            usleep(100000);
        }
        $output .= (string)stream_get_contents($pipes[1]);
        $errorOutput .= (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $closed = proc_close($process);
        if ($exitCode === null || $exitCode === -1) {
            $exitCode = $closed;
        }

        return new JobResult($timedOut ? 124 : $exitCode, $this->trim($output), $this->trim($errorOutput), $timedOut);
    }

    private function getConsolePath(): string
    {
        $configured = $this->config->getApplicationConfig()->getValue('scheduler.console');
        $path = is_string($configured) && $configured !== '' ? $configured : 'bin/console';
        return str_starts_with($path, '/') ? $path : ApplicationHelper::getApplicationRoot() . '/' . $path;
    }

    /** Keeps the last 64 KB, which is where an error usually is. */
    private function trim(string $text): string
    {
        return strlen($text) > self::MAX_CAPTURED_BYTES ? '…' . substr($text, -self::MAX_CAPTURED_BYTES) : $text;
    }
}
