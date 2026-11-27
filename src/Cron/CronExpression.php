<?php

declare(strict_types=1);

namespace Pantono\Scheduler\Cron;

use Pantono\Scheduler\Exception\InvalidCronExpression;

/**
 * A standard five-field cron expression: minute, hour, day of month, month, day of week.
 *
 * Each field takes `*`, a number, a range (`1-5`), a step (`*\/15`, `0-30/10`) or a comma list of those.
 * Day of week is 0-7 (0 and 7 are Sunday). Months and days also accept names (`jan`, `mon`). The usual
 * macros work too: `@yearly`, `@annually`, `@monthly`, `@weekly`, `@daily`, `@midnight`, `@hourly`.
 * As in cron, when both day of month and day of week are restricted, a day matching either is due.
 */
final class CronExpression
{
    private const array MACROS = [
        '@yearly' => '0 0 1 1 *',
        '@annually' => '0 0 1 1 *',
        '@monthly' => '0 0 1 * *',
        '@weekly' => '0 0 * * 0',
        '@daily' => '0 0 * * *',
        '@midnight' => '0 0 * * *',
        '@hourly' => '0 * * * *',
    ];
    private const array MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    private const array DAYS = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

    /** @var array<int, true> */
    private array $minutes;
    /** @var array<int, true> */
    private array $hours;
    /** @var array<int, true> */
    private array $daysOfMonth;
    /** @var array<int, true> */
    private array $months;
    /** @var array<int, true> */
    private array $daysOfWeek;
    private bool $dayOfMonthRestricted;
    private bool $dayOfWeekRestricted;

    public function __construct(private readonly string $expression)
    {
        $normalised = self::MACROS[strtolower(trim($expression))] ?? trim($expression);
        $fields = preg_split('/\s+/', $normalised) ?: [];
        if (count($fields) !== 5) {
            throw new InvalidCronExpression(sprintf('"%s" must have five fields: minute hour day-of-month month day-of-week', $expression));
        }
        $this->minutes = $this->parseField($fields[0], 0, 59, []);
        $this->hours = $this->parseField($fields[1], 0, 23, []);
        $this->daysOfMonth = $this->parseField($fields[2], 1, 31, []);
        $this->months = $this->parseField($fields[3], 1, 12, self::MONTHS);
        $daysOfWeek = $this->parseField($fields[4], 0, 7, self::DAYS);
        if (isset($daysOfWeek[7])) {
            $daysOfWeek[0] = true;
            unset($daysOfWeek[7]);
        }
        $this->daysOfWeek = $daysOfWeek;
        $this->dayOfMonthRestricted = $fields[2] !== '*';
        $this->dayOfWeekRestricted = $fields[4] !== '*';
    }

    public function getExpression(): string
    {
        return $this->expression;
    }

    /**
     * Whether the job is due in the minute that $date falls in (seconds are ignored).
     */
    public function isDue(\DateTimeInterface $date): bool
    {
        $minute = (int)$date->format('i');
        $hour = (int)$date->format('G');
        $month = (int)$date->format('n');
        if (!isset($this->minutes[$minute], $this->hours[$hour], $this->months[$month])) {
            return false;
        }
        return $this->dayMatches($date);
    }

    /**
     * The first minute strictly after $from in which the job is due.
     */
    public function getNextRunDate(\DateTimeInterface $from): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromInterface($from);
        $date = $date->setTime((int)$date->format('G'), (int)$date->format('i'))->modify('+1 minute');
        // Four years covers every expression that can ever match (29 February on a given weekday aside).
        $limit = $date->modify('+4 years');
        while ($date < $limit) {
            if (!isset($this->months[(int)$date->format('n')])) {
                $date = $date->modify('first day of next month')->setTime(0, 0);
                continue;
            }
            if (!$this->dayMatches($date)) {
                $date = $date->modify('+1 day')->setTime(0, 0);
                continue;
            }
            if (!isset($this->hours[(int)$date->format('G')])) {
                $date = $date->modify('+1 hour');
                $date = $date->setTime((int)$date->format('G'), 0);
                continue;
            }
            if (isset($this->minutes[(int)$date->format('i')])) {
                return $date;
            }
            $date = $date->modify('+1 minute');
        }
        throw new InvalidCronExpression(sprintf('"%s" never runs', $this->expression));
    }

    private function dayMatches(\DateTimeInterface $date): bool
    {
        $dayOfMonth = isset($this->daysOfMonth[(int)$date->format('j')]);
        $dayOfWeek = isset($this->daysOfWeek[(int)$date->format('w')]);
        if ($this->dayOfMonthRestricted && $this->dayOfWeekRestricted) {
            return $dayOfMonth || $dayOfWeek;
        }
        return $dayOfMonth && $dayOfWeek;
    }

    /**
     * @param array<string, int> $names
     * @return array<int, true>
     */
    private function parseField(string $field, int $min, int $max, array $names): array
    {
        $values = [];
        foreach (explode(',', strtolower($field)) as $part) {
            if ($part === '') {
                throw new InvalidCronExpression(sprintf('"%s" has an empty list item', $this->expression));
            }
            $step = 1;
            if (str_contains($part, '/')) {
                [$part, $stepText] = explode('/', $part, 2);
                if (!ctype_digit($stepText) || (int)$stepText < 1) {
                    throw new InvalidCronExpression(sprintf('"%s" has an invalid step "%s"', $this->expression, $stepText));
                }
                $step = (int)$stepText;
            }
            if ($part === '*') {
                [$start, $end] = [$min, $max];
            } elseif (str_contains($part, '-')) {
                [$startText, $endText] = explode('-', $part, 2);
                $start = $this->parseValue($startText, $min, $max, $names);
                $end = $this->parseValue($endText, $min, $max, $names);
                if ($start > $end) {
                    throw new InvalidCronExpression(sprintf('"%s" has a backwards range "%s"', $this->expression, $part));
                }
            } else {
                $start = $this->parseValue($part, $min, $max, $names);
                // "5/10" means from 5 to the end in steps of 10, as in Vixie cron.
                $end = $step > 1 ? $max : $start;
            }
            for ($value = $start; $value <= $end; $value += $step) {
                $values[$value] = true;
            }
        }
        return $values;
    }

    /**
     * @param array<string, int> $names
     */
    private function parseValue(string $text, int $min, int $max, array $names): int
    {
        if (isset($names[$text])) {
            return $names[$text];
        }
        if (!ctype_digit($text) || (int)$text < $min || (int)$text > $max) {
            throw new InvalidCronExpression(sprintf('"%s" has "%s", which must be %d to %d', $this->expression, $text, $min, $max));
        }
        return (int)$text;
    }
}
