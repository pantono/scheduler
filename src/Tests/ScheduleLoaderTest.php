<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Tests;

use Pantono\Config\Config;
use Pantono\Scheduler\Exception\InvalidScheduleConfig;
use Pantono\Scheduler\ScheduleLoader;
use PHPUnit\Framework\TestCase;

class ScheduleLoaderTest extends TestCase
{
    /** @var list<string> */
    private array $dirs = [];

    protected function tearDown(): void
    {
        foreach ($this->dirs as $dir) {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
    }

    public function testJobsFromEveryPathAreMergedWithTheApplicationWinningKeyByKey(): void
    {
        $module = $this->dir(['schedule.yml' => <<<YML
prune:
  expression: '15 3 * * *'
  command: 'schedule:prune'
  arguments: ['--days=30']
billing:
  expression: '@daily'
  command: 'subscriptions:process'
YML]);
        $app = $this->dir(['schedule.yml' => <<<YML
prune:
  enabled: false
billing:
  expression: '0 6 * * *'
counts:
  expression: '0 * * * *'
  command: 'products:update-counts'
  timeout: 600
  without_overlapping: false
  description: Hourly counts
YML]);

        $jobs = $this->loader([$module, $app])->getJobs();
        $byName = [];
        foreach ($jobs as $job) {
            $byName[$job->getName()] = $job;
        }

        self::assertFalse($byName['prune']->isEnabled(), 'The app switched it off with just enabled: false');
        self::assertSame(['--days=30'], $byName['prune']->getArguments(), 'The rest of the module entry is kept');
        self::assertSame('0 6 * * *', $byName['billing']->getExpression()->getExpression(), 'The app moved it');
        self::assertSame('subscriptions:process', $byName['billing']->getCommand());
        self::assertSame(600, $byName['counts']->getTimeout());
        self::assertFalse($byName['counts']->isWithoutOverlapping());
        self::assertSame('Hourly counts', $byName['counts']->getDescription());
    }

    public function testABareDisableOfAnUnknownJobIsIgnored(): void
    {
        $app = $this->dir(['schedule.yml' => "not_installed:\n  enabled: false\n"]);
        self::assertSame([], $this->loader([$app])->getJobs());
    }

    public function testEnvironmentFileOverridesThePlainOne(): void
    {
        if (!defined('APPLICATION_ENV')) {
            define('APPLICATION_ENV', 'testing');
        }
        $app = $this->dir([
            'schedule.yml' => "counts:\n  expression: '0 * * * *'\n  command: 'products:update-counts'\n",
            'schedule.' . APPLICATION_ENV . '.yml' => "counts:\n  enabled: false\n",
        ]);
        self::assertFalse($this->loader([$app])->getJobs()[0]->isEnabled());
    }

    public function testABadExpressionNamesTheJob(): void
    {
        $app = $this->dir(['schedule.yml' => "counts:\n  expression: '61 * * * *'\n  command: 'x'\n"]);
        $this->expectException(InvalidScheduleConfig::class);
        $this->expectExceptionMessage('Job "counts"');
        $this->loader([$app])->getJobs();
    }

    public function testAJobWithoutACommandIsRefused(): void
    {
        $app = $this->dir(['schedule.yml' => "counts:\n  expression: '0 * * * *'\n"]);
        $this->expectException(InvalidScheduleConfig::class);
        $this->loader([$app])->getJobs();
    }

    /**
     * @param list<string> $paths
     */
    private function loader(array $paths): ScheduleLoader
    {
        return new ScheduleLoader($this->createStub(Config::class), $paths);
    }

    /**
     * @param array<string, string> $files
     */
    private function dir(array $files): string
    {
        $dir = sys_get_temp_dir() . '/pantono-scheduler-' . bin2hex(random_bytes(4));
        mkdir($dir);
        foreach ($files as $name => $content) {
            file_put_contents($dir . '/' . $name, $content);
        }
        $this->dirs[] = $dir;
        return $dir;
    }
}
