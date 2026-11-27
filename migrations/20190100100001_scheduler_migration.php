<?php

declare(strict_types=1);

use Pantono\Database\Migration\Base\BasePantonoMigration;

final class SchedulerMigration extends BasePantonoMigration
{
    public function change(): void
    {
// One row per job per scheduled minute. The unique index is what stops two ticks, or two
        // servers, running the same job for the same minute.
        $this->tablePrefix('scheduled_job_run')
            ->addColumn('job_name', 'string')
            ->addColumn('scheduled_for', 'datetime')
            ->addColumn('date_started', 'datetime')
            ->addColumn('date_finished', 'datetime', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 20])
            ->addColumn('exit_code', 'integer', ['null' => true])
            ->addColumn('output', 'text', ['null' => true])
            ->addColumn('error', 'text', ['null' => true])
            ->addColumn('host', 'string', ['null' => true])
            ->addIndex(['job_name', 'scheduled_for'], ['unique' => true])
            ->addIndex(['job_name', 'status'])
            ->addIndex(['date_started'])
            ->create();
    }
}
