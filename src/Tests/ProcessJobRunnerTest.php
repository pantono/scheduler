<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Tests;

use Pantono\Config\Config;
use Pantono\Config\File;
use Pantono\Scheduler\Cron\CronExpression;
use Pantono\Scheduler\Model\ScheduledJob;
use Pantono\Scheduler\Runner\ProcessJobRunner;
use PHPUnit\Framework\TestCase;

class ProcessJobRunnerTest extends TestCase
{
    private string $console;

    protected function setUp(): void
    {
        if (!defined('APPLICATION_PATH')) {
            define('APPLICATION_PATH', sys_get_temp_dir());
        }
        // Stands in for bin/console: echoes its arguments and exits with the code it is given.
        $this->console = sys_get_temp_dir() . '/pantono-scheduler-console-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($this->console, <<<'PHP'
<?php
$args = array_slice($argv, 1);
if (in_array('sleep', $args, true)) {
    sleep(5);
}
fwrite(STDOUT, implode(' ', $args));
fwrite(STDERR, 'to stderr');
exit(in_array('fail', $args, true) ? 3 : 0);
PHP);
    }

    protected function tearDown(): void
    {
        unlink($this->console);
    }

    public function testTheCommandRunsInItsOwnProcessWithItsArguments(): void
    {
        $result = $this->runner()->run($this->job('app:thing', ['--days=3']));

        self::assertTrue($result->isSuccessful());
        self::assertSame('app:thing --days=3 --no-interaction', $result->getOutput());
        self::assertSame('to stderr', $result->getErrorOutput());
    }

    public function testANonZeroExitIsAFailure(): void
    {
        $result = $this->runner()->run($this->job('fail'));

        self::assertFalse($result->isSuccessful());
        self::assertSame(3, $result->getExitCode());
    }

    public function testARunPastItsTimeoutIsStopped(): void
    {
        $started = microtime(true);
        $result = $this->runner()->run($this->job('sleep', [], 1));

        self::assertTrue($result->isTimedOut());
        self::assertLessThan(4, microtime(true) - $started);
    }

    private function runner(): ProcessJobRunner
    {
        $config = $this->createStub(Config::class);
        $config->method('getApplicationConfig')->willReturn(new File(['scheduler' => ['console' => $this->console]]));
        return new ProcessJobRunner($config);
    }

    /**
     * @param list<string> $arguments
     */
    private function job(string $command, array $arguments = [], int $timeout = 30): ScheduledJob
    {
        return new ScheduledJob('job', new CronExpression('* * * * *'), $command, $arguments, true, $timeout);
    }
}
