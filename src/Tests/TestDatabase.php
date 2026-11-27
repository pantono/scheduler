<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Tests;

use Pantono\Database\Adapter\Db;
use Phinx\Db\Adapter\SQLiteAdapter;
use Symfony\Component\Console\Output\NullOutput;

class TestDatabase
{
    public static function create(): Db
    {
        $db = new class('pdo-sqlite:///:memory:') extends Db {
            public function foreignKeyChecks(bool $enabled): void
            {
                $this->getDoctrineConnection()->executeStatement('PRAGMA foreign_keys = ' . ($enabled ? 'ON' : 'OFF'));
            }
        };
        require_once __DIR__ . '/../../migrations/20190100100001_scheduler_migration.php';
        $adapter = new SQLiteAdapter(['adapter' => 'sqlite', 'connection' => $db->getDoctrineConnection()->getNativeConnection()], null, new NullOutput());
        $migration = new \SchedulerMigration('test', 20190100100001);
        $migration->setAdapter($adapter);
        $migration->change();
        return $db;
    }
}
