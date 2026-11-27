<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Tests;

use Pantono\Config\Config;
use Pantono\Database\Adapter\Db;
use Pantono\Scheduler\Event\PostScheduledJobRunEvent;
use Pantono\Scheduler\Event\PreScheduledJobRunEvent;
use Pantono\Scheduler\Event\ScheduledJobFailedEvent;
use Pantono\Scheduler\Model\JobResult;
use Pantono\Scheduler\Model\ScheduledJob;
use Pantono\Scheduler\Model\ScheduledJobRun;
use Pantono\Scheduler\Model\TickResult;
use Pantono\Scheduler\Repository\SchedulerRepository;
use Pantono\Scheduler\Runner\JobRunnerInterface;
use Pantono\Scheduler\ScheduleLoader;
use Pantono\Scheduler\Scheduler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

class SchedulerTest extends TestCase
{
    private Db $db;
    private SchedulerRepository $repository;
    private EventDispatcher $dispatcher;
    /** @var list<string> */
    private array $ran = [];
    /** @var array<string, JobResult> */
    private array $results = [];
    private string $dir;

    protected function setUp(): void
    {
        $this->db = TestDatabase::create();
        $this->repository = new SchedulerRepository($this->db);
        $this->dispatcher = new EventDispatcher();
        $this->dir = sys_get_temp_dir() . '/pantono-scheduler-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/schedule.yml', <<<YML
every_minute:
  expression: '* * * * *'
  command: 'app:every-minute'
hourly:
  expression: '0 * * * *'
  command: 'app:hourly'
  arguments: ['--quiet']
switched_off:
  expression: '* * * * *'
  command: 'app:off'
  enabled: false
YML);
    }

    protected function tearDown(): void
    {
        unlink($this->dir . '/schedule.yml');
        rmdir($this->dir);
    }

    public function testOnlyDueEnabledJobsRun(): void
    {
        $result = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 13:01:20'));

        self::assertSame(['every_minute' => TickResult::RAN], $result->getOutcomes());
        self::assertSame(['every_minute'], $this->ran);

        $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:05'));
        self::assertSame(['every_minute', 'every_minute', 'hourly'], $this->ran);
    }

    public function testTwoTicksInTheSameMinuteRunEachJobOnce(): void
    {
        $first = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:01'));
        // A second cron run, a second server or a retry in the same minute.
        $second = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:40'));

        self::assertSame(['every_minute' => TickResult::RAN, 'hourly' => TickResult::RAN], $first->getOutcomes());
        self::assertSame(['every_minute' => TickResult::ALREADY_CLAIMED, 'hourly' => TickResult::ALREADY_CLAIMED], $second->getOutcomes());
        self::assertSame(['every_minute', 'hourly'], $this->ran);
    }

    public function testAJobStillRunningFromAnEarlierMinuteIsNotStartedAgain(): void
    {
        $this->repository->claimRun('every_minute', new \DateTimeImmutable('2026-11-28 13:59:00'), new \DateTimeImmutable('2026-11-28 13:59:00'), 'other-server');

        $result = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:00'));

        self::assertSame(TickResult::STILL_RUNNING, $result->getOutcomes()['every_minute']);
        self::assertSame(['hourly'], $this->ran);
    }

    public function testARunOlderThanTheTimeoutNoLongerBlocks(): void
    {
        $this->repository->claimRun('every_minute', new \DateTimeImmutable('2026-11-28 12:00:00'), new \DateTimeImmutable('2026-11-28 12:00:00'), 'crashed');

        $result = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 13:30:00'));

        self::assertSame(TickResult::RAN, $result->getOutcomes()['every_minute']);
    }

    public function testRunsAreRecordedWithTheirOutcome(): void
    {
        $this->results['every_minute'] = new JobResult(0, 'done');
        $this->results['hourly'] = new JobResult(2, '', 'boom');

        $result = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:00'));

        self::assertTrue($result->hasFailures());
        $ok = $this->repository->getLastRun('every_minute');
        $failed = $this->repository->getLastRun('hourly');
        self::assertSame(ScheduledJobRun::STATUS_SUCCEEDED, $ok?->getStatus());
        self::assertSame('done', $ok->getOutput());
        self::assertNotNull($ok->getDateFinished());
        self::assertSame(ScheduledJobRun::STATUS_FAILED, $failed?->getStatus());
        self::assertSame(2, $failed->getExitCode());
        self::assertSame('boom', $failed->getError());
        self::assertSame('2026-11-28 14:00', $failed->getScheduledFor()->format('Y-m-d H:i'));
    }

    public function testATimedOutRunIsRecordedAsSuch(): void
    {
        $this->results['every_minute'] = new JobResult(124, '', '', true);

        $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 13:01:00'));

        self::assertSame(ScheduledJobRun::STATUS_TIMED_OUT, $this->repository->getLastRun('every_minute')?->getStatus());
    }

    public function testARunnerExceptionIsRecordedAsAFailureAndOtherJobsStillRun(): void
    {
        $runner = new class implements JobRunnerInterface {
            /** @var list<string> */
            public array $ran = [];

            public function run(ScheduledJob $job): JobResult
            {
                $this->ran[] = $job->getName();
                if ($job->getName() === 'every_minute') {
                    throw new \RuntimeException('could not start');
                }
                return new JobResult(0);
            }
        };

        $result = $this->scheduler($runner)->runDue(new \DateTimeImmutable('2026-11-28 14:00:00'));

        self::assertSame(['every_minute' => TickResult::FAILED, 'hourly' => TickResult::RAN], $result->getOutcomes());
        self::assertSame('could not start', $this->repository->getLastRun('every_minute')?->getError());
    }

    public function testEventsFireAndAListenerCanSkipAJob(): void
    {
        $events = [];
        $this->dispatcher->addListener(PreScheduledJobRunEvent::class, function (PreScheduledJobRunEvent $event) use (&$events) {
            $events[] = 'pre:' . $event->getJob()->getName();
            if ($event->getJob()->getName() === 'hourly') {
                $event->skip();
            }
        });
        $this->dispatcher->addListener(ScheduledJobFailedEvent::class, function (ScheduledJobFailedEvent $event) use (&$events) {
            $events[] = 'failed:' . $event->getJob()->getName();
        });
        $this->dispatcher->addListener(PostScheduledJobRunEvent::class, function (PostScheduledJobRunEvent $event) use (&$events) {
            $events[] = 'post:' . $event->getJob()->getName() . ':' . $event->getResult()->getExitCode();
        });
        $this->results['every_minute'] = new JobResult(1);

        $result = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:00'));

        self::assertSame(TickResult::SKIPPED, $result->getOutcomes()['hourly']);
        self::assertNull($this->repository->getLastRun('hourly'), 'A skipped job leaves no run behind');
        self::assertSame(['pre:every_minute', 'failed:every_minute', 'post:every_minute:1', 'pre:hourly'], $events);
    }

    public function testADryRunRecordsNothing(): void
    {
        $result = $this->scheduler()->runDue(new \DateTimeImmutable('2026-11-28 14:00:00'), null, true);

        self::assertSame(['every_minute' => TickResult::SKIPPED, 'hourly' => TickResult::SKIPPED], $result->getOutcomes());
        self::assertSame([], $this->ran);
        self::assertNull($this->repository->getLastRun('every_minute'));
    }

    public function testTickRunsAtMostOncePerMinuteForALongRunningProcess(): void
    {
        $scheduler = $this->scheduler();

        self::assertNotNull($scheduler->tick(new \DateTimeImmutable('2026-11-28 13:01:00')));
        self::assertNull($scheduler->tick(new \DateTimeImmutable('2026-11-28 13:01:59')));
        self::assertNotNull($scheduler->tick(new \DateTimeImmutable('2026-11-28 13:02:00')));
        self::assertSame(['every_minute', 'every_minute'], $this->ran);
    }

    public function testPruningKeepsRecentAndRunningRuns(): void
    {
        $old = $this->repository->claimRun('every_minute', new \DateTimeImmutable('2026-10-01 10:00'), new \DateTimeImmutable('2026-10-01 10:00'), null);
        self::assertNotNull($old);
        $this->repository->finishRun($old, ScheduledJobRun::STATUS_SUCCEEDED, 0, null, null, new \DateTimeImmutable('2026-10-01 10:01'));
        $this->repository->claimRun('every_minute', new \DateTimeImmutable('2026-10-01 10:05'), new \DateTimeImmutable('2026-10-01 10:05'), null);
        $this->repository->claimRun('hourly', new \DateTimeImmutable('2026-11-28 10:00'), new \DateTimeImmutable('2026-11-28 10:00'), null);

        self::assertSame(1, $this->scheduler()->pruneRuns(new \DateTimeImmutable('2026-11-01')));
        self::assertCount(1, $this->repository->getRunsForJob('every_minute'), 'The stuck running row is left for someone to look at');
        self::assertCount(1, $this->repository->getRunsForJob('hourly'));
    }

    private function scheduler(?JobRunnerInterface $runner = null): Scheduler
    {
        $runner ??= new class($this->ran, $this->results) implements JobRunnerInterface {
            /**
             * @param list<string> $ran
             * @param array<string, JobResult> $results
             */
            public function __construct(private array &$ran, private array &$results)
            {
            }

            public function run(ScheduledJob $job): JobResult
            {
                $this->ran[] = $job->getName();
                return $this->results[$job->getName()] ?? new JobResult(0);
            }
        };
        return new Scheduler(new ScheduleLoader($this->createStub(Config::class), [$this->dir]), $this->repository, $runner, $this->dispatcher);
    }
}
