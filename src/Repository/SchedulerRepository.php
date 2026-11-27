<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Repository;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Pantono\Database\Repository\DefaultRepository;
use Pantono\Scheduler\Model\ScheduledJobRun;

class SchedulerRepository extends DefaultRepository
{
    private const string FORMAT = 'Y-m-d H:i:s';

    /**
     * Records that this job is starting for this minute. Returns null when a run for the same job and
     * minute already exists, i.e. another tick or another server got there first.
     */
    public function claimRun(string $jobName, \DateTimeImmutable $scheduledFor, \DateTimeImmutable $now, ?string $host): ?int
    {
        try {
            return $this->insert($this->pt('scheduled_job_run'), [
                'job_name' => $jobName,
                'scheduled_for' => $scheduledFor->format(self::FORMAT),
                'date_started' => $now->format(self::FORMAT),
                'status' => ScheduledJobRun::STATUS_RUNNING,
                'host' => $host,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function finishRun(int $runId, string $status, ?int $exitCode, ?string $output, ?string $error, \DateTimeImmutable $now): void
    {
        $this->getDb()->update($this->pt('scheduled_job_run'), [
            'status' => $status,
            'exit_code' => $exitCode,
            'output' => $output,
            'error' => $error,
            'date_finished' => $now->format(self::FORMAT),
        ], ['id' => $runId]);
    }

    /**
     * Whether a run of this job started after $since and has not finished. Runs older than that are
     * treated as dead (the process was killed), so they no longer block new ones.
     */
    public function hasRunningRun(string $jobName, \DateTimeImmutable $since): bool
    {
        $select = $this->getDb()->select('id')->from($this->pt('scheduled_job_run'))
            ->andWhere('job_name = :job_name')
            ->andWhere('status = :running')
            ->andWhere('date_started > :since')
            ->setParameter('job_name', $jobName)
            ->setParameter('running', ScheduledJobRun::STATUS_RUNNING)
            ->setParameter('since', $since->format(self::FORMAT))
            ->setMaxResults(1);
        return $this->getDb()->fetchRow($select) !== null;
    }

    public function getLastRun(string $jobName): ?ScheduledJobRun
    {
        $select = $this->getDb()->select('*')->from($this->pt('scheduled_job_run'))
            ->andWhere('job_name = :job_name')
            ->setParameter('job_name', $jobName)
            ->orderBy('scheduled_for', 'DESC')
            ->setMaxResults(1);
        $row = $this->getDb()->fetchRow($select);
        return $row ? ScheduledJobRun::fromRow($row) : null;
    }

    /**
     * @return list<ScheduledJobRun>
     */
    public function getRunsForJob(string $jobName, int $limit = 50): array
    {
        $select = $this->getDb()->select('*')->from($this->pt('scheduled_job_run'))
            ->andWhere('job_name = :job_name')
            ->setParameter('job_name', $jobName)
            ->orderBy('scheduled_for', 'DESC')
            ->setMaxResults($limit);
        return array_values(array_map(fn(array $row) => ScheduledJobRun::fromRow($row), $this->getDb()->fetchAll($select)));
    }

    public function pruneRunsBefore(\DateTimeImmutable $before): int
    {
        $qb = $this->getDb()->createQueryBuilder()->delete($this->pt('scheduled_job_run'))
            ->andWhere('date_started < :before')
            ->andWhere('status <> :running')
            ->setParameter('before', $before->format(self::FORMAT))
            ->setParameter('running', ScheduledJobRun::STATUS_RUNNING);
        return (int)$qb->executeStatement();
    }
}
