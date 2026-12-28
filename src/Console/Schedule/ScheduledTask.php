<?php
declare(strict_types=1);
namespace Console\Schedule;

use Closure;
use Cron\CronExpression;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * A command, script, or job that runs on a schedule.  Times use the TIME_ZONE 
 * setting.
 */
final class ScheduledTask {
    /** Default time limit in seconds. */
    private const int TIMEOUT = 3600;

    private ?CronExpression $cron = null;
    private bool $overlaps = true;
    private ?int $timeout = self::TIMEOUT;

    /**
     * Creates a ScheduledTask.  Use the functions of the Schedule class instead.
     *
     * @param string $name Describes the task.
     * @param Closure|null $command Returns the command to run as an array, or null 
     * if it can't be run.  Not used for jobs.
     * @param ScheduledJob|null $job The job, or null if this is a command.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?Closure $command = null,
        public readonly ?ScheduledJob $job = null
    ) {}

    /**
     * Sets when the task runs using the same format as cron.
     *
     * @param string $expression The minute, hour, day of the month, month, and day 
     * of the week.
     * @return self
     * @throws InvalidArgumentException If the expression is not valid.
     */
    public function cron(string $expression): self {
        $this->cron = new CronExpression($expression);
        return $this;
    }

    /**
     * Runs the task every day at midnight.
     *
     * @return self
     */
    public function daily(): self {
        return $this->dailyAt('00:00');
    }

    /**
     * Runs the task every day.
     *
     * @param string $time The time in 24 hour format, such as 17:30.
     * @return self
     * @throws InvalidArgumentException If the time is not valid.
     */
    public function dailyAt(string $time): self {
        return $this->cron(self::minuteAndHour($time) . ' * * *');
    }

    /**
     * Runs the task every minute.
     *
     * @return self
     */
    public function everyMinute(): self {
        return $this->cron('* * * * *');
    }

    /**
     * Runs the task every few minutes, starting at the beginning of each hour.
     *
     * @param int $minutes A number that divides evenly into an hour.
     * @return self
     * @throws InvalidArgumentException If the time between tasks would not be 
     * the same.
     */
    public function everyMinutes(int $minutes): self {
        if($minutes < 1 || $minutes > 30 || 60 % $minutes !== 0) {
            throw new InvalidArgumentException('Minutes must be 1, 2, 3, 4, 5, 6, 10, 12, 15, 20, or 30.');
        }
        return $this->cron("*/{$minutes} * * * *");
    }

    /**
     * The schedule in cron format.
     *
     * @return string|null The expression, or null if it is not set.
     */
    public function expression(): ?string {
        return $this->cron?->getExpression();
    }

    /**
     * Removes the time limit.
     *
     * @return self
     */
    public function forever(): self {
        $this->timeout = null;
        return $this;
    }

    /**
     * Runs the task every hour.
     *
     * @param int $minute The minute of the hour.
     * @return self
     * @throws InvalidArgumentException If the minute is not valid.
     */
    public function hourly(int $minute = 0): self {
        return $this->cron("{$minute} * * * *");
    }

    /**
     * Determines if the task should run.
     *
     * @param DateTimeInterface $time The current time.
     * @return bool True if it should run during this minute, otherwise false.
     */
    public function isDue(DateTimeInterface $time): bool {
        return $this->cron !== null && $this->cron->isDue($time, $time->getTimezone()->getName());
    }

    /**
     * Identifies the task in files.
     *
     * @return string A name that can be used for a file.
     */
    public function key(): string {
        return sha1($this->expression() . ' ' . $this->name);
    }

    /**
     * Converts time to cron format.
     *
     * @param string $time The time in 24 hour format.
     * @return string The minute and hour.
     * @throws InvalidArgumentException If the time is not valid.
     */
    private static function minuteAndHour(string $time): string {
        if(!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/D', $time, $parts)) {
            throw new InvalidArgumentException("{$time} is not a valid time.  Use 24 hour format, such as 17:30.");
        }
        return (int)$parts[2] . ' ' . (int)$parts[1];
    }

    /**
     * Runs the task on the same day each month.
     *
     * @param int $day The day of the month.  Use 28 or less to run every month.
     * @param string $time The time in 24 hour format.
     * @return self
     * @throws InvalidArgumentException If the day or time is not valid.
     */
    public function monthly(int $day = 1, string $time = '00:00'): self {
        return $this->cron(self::minuteAndHour($time) . " {$day} * *");
    }

    /**
     * Finds when the task runs next.
     *
     * @param DateTimeInterface $time The current time.
     * @return DateTimeInterface|null The next time, or null if it is not set.
     */
    public function next(DateTimeInterface $time): ?DateTimeInterface {
        return $this->cron?->getNextRunDate($time, 0, false, $time->getTimezone()->getName());
    }

    /**
     * Determines if the task can start while an earlier one is running.
     *
     * @return bool True if it can, otherwise false.
     */
    public function overlaps(): bool {
        return $this->overlaps;
    }

    /**
     * Sets how long the task can run before it is stopped.  The default is one 
     * hour.  For jobs, this has no effect.
     *
     * @param int $seconds The time limit in seconds.
     * @return self
     * @throws InvalidArgumentException If the time is less than 1.
     */
    public function timeout(int $seconds): self {
        if($seconds < 1) throw new InvalidArgumentException('The time limit must be at least 1 second.');
        $this->timeout = $seconds;
        return $this;
    }

    /**
     * The time limit.
     *
     * @return int|null The number of seconds, or null if there is no limit.
     */
    public function timeLimit(): ?int {
        return $this->timeout;
    }

    /**
     * Runs the task once a week.
     *
     * @param int $day The day of the week, where Sunday is 0 and Saturday is 6.
     * @param string $time The time in 24 hour format.
     * @return self
     * @throws InvalidArgumentException If the day or time is not valid.
     */
    public function weekly(int $day = 0, string $time = '00:00'): self {
        return $this->cron(self::minuteAndHour($time) . " * * {$day}");
    }

    /**
     * Skips the task when an earlier one is still running.
     *
     * @return self
     */
    public function withoutOverlapping(): self {
        $this->overlaps = false;
        return $this;
    }
}
