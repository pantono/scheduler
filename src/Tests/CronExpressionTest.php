<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Tests;

use Pantono\Scheduler\Cron\CronExpression;
use Pantono\Scheduler\Exception\InvalidCronExpression;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CronExpressionTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function dueCases(): array
    {
        return [
            'every minute' => ['* * * * *', '2026-11-28 13:47:31', true],
            'on the hour, at the hour' => ['0 * * * *', '2026-11-28 13:00:59', true],
            'on the hour, not at :01' => ['0 * * * *', '2026-11-28 13:01:00', false],
            'every 15 minutes at :45' => ['*/15 * * * *', '2026-11-28 13:45:00', true],
            'every 15 minutes not at :46' => ['*/15 * * * *', '2026-11-28 13:46:00', false],
            'range with step' => ['0-30/10 9-17 * * *', '2026-11-28 17:20:00', true],
            'range with step outside hours' => ['0-30/10 9-17 * * *', '2026-11-28 18:20:00', false],
            'list' => ['5,35 * * * *', '2026-11-28 10:35:00', true],
            'weekday names (Saturday)' => ['0 9 * * mon-fri', '2026-11-28 09:00:00', false],
            'weekday names (Friday)' => ['0 9 * * mon-fri', '2026-11-27 09:00:00', true],
            'Sunday as 7' => ['0 0 * * 7', '2026-11-29 00:00:00', true],
            'month names' => ['0 0 1 dec *', '2026-12-01 00:00:00', true],
            'daily macro' => ['@daily', '2026-11-28 00:00:00', true],
            'hourly macro' => ['@hourly', '2026-11-28 05:00:00', true],
            'day of month or day of week when both set (dom)' => ['0 0 1 * mon', '2026-12-01 00:00:00', true],
            'day of month or day of week when both set (dow)' => ['0 0 1 * mon', '2026-11-30 00:00:00', true],
            'day of month or day of week when both set (neither)' => ['0 0 1 * mon', '2026-11-28 00:00:00', false],
            'start with step to the end' => ['5/20 * * * *', '2026-11-28 10:45:00', true],
        ];
    }

    #[DataProvider('dueCases')]
    public function testIsDue(string $expression, string $date, bool $due): void
    {
        self::assertSame($due, (new CronExpression($expression))->isDue(new \DateTimeImmutable($date)));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function nextRunCases(): array
    {
        return [
            'next minute' => ['* * * * *', '2026-11-28 13:47:31', '2026-11-28 13:48'],
            'next hour' => ['0 * * * *', '2026-11-28 13:00:00', '2026-11-28 14:00'],
            'next day' => ['30 2 * * *', '2026-11-28 03:00:00', '2026-11-29 02:30'],
            'next month' => ['0 0 1 * *', '2026-11-28 13:00:00', '2026-12-01 00:00'],
            'next weekday' => ['0 9 * * mon-fri', '2026-11-28 10:00:00', '2026-11-30 09:00'],
            'leap day' => ['0 0 29 2 *', '2026-03-01 00:00:00', '2028-02-29 00:00'],
        ];
    }

    #[DataProvider('nextRunCases')]
    public function testNextRunDate(string $expression, string $from, string $expected): void
    {
        self::assertSame($expected, (new CronExpression($expression))->getNextRunDate(new \DateTimeImmutable($from))->format('Y-m-d H:i'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCases(): array
    {
        return [
            'too few fields' => ['* * * *'],
            'minute out of range' => ['60 * * * *'],
            'hour out of range' => ['0 24 * * *'],
            'zero step' => ['*/0 * * * *'],
            'backwards range' => ['0 5-1 * * *'],
            'unknown name' => ['0 0 * * funday'],
            'empty list item' => ['1,,2 * * * *'],
        ];
    }

    #[DataProvider('invalidCases')]
    public function testInvalidExpressionsAreRefused(string $expression): void
    {
        $this->expectException(InvalidCronExpression::class);
        new CronExpression($expression);
    }

    public function testAnExpressionThatNeverRunsSaysSo(): void
    {
        $this->expectException(InvalidCronExpression::class);
        (new CronExpression('0 0 31 2 *'))->getNextRunDate(new \DateTimeImmutable('2026-01-01'));
    }
}
