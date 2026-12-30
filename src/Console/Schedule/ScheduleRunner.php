<?php
declare(strict_types=1);
namespace Console\Schedule;

use Console\Helpers\Tools;
use Console\Shell\RunningShell;
use Console\Shell\Shell;
use Console\Shell\ShellResult;
use Core\Lib\Utilities\DateFactory;
use Core\Lib\Utilities\DateTime;
use DateTimeInterface;
use LogicException;
use Symfony\Component\Console\Command\Command;
use Throwable;

/**
 * Supports commands related to the schedule.
 */
final class ScheduleRunner {
    /** The class that defines the tasks of a project. */
    private const string TASKS_CLASS = 'App\\Console\\ScheduledTasks';
    private const string TASKS_PATH = CHAPPY_BASE_PATH . DS . 'app' . DS . 'Console' . DS;

    /** Contains locks and information about the last time each task ran. */
    private const string DIRECTORY = CHAPPY_BASE_PATH . DS . 'storage' . DS . 'cache' . DS . 'schedule' . DS;

    /**
     * Tasks that are running.
     * @var array<int,array> {task: ScheduledTask, shell: RunningShell, group: int|null, killAt: float|null, lock: resource|null}>
     */
    private array $running = [];

    /** 
     * Runs a command in its own group, so everything it starts can be stopped.  
     * The first argument is the full path of the program.
     */
    private const string NEW_GROUP = 'posix_setsid(); pcntl_exec($argv[1], array_slice($argv, 2)); exit(127);';

    /** Seconds that a task has to stop on its own after its time limit. */
    private const int GRACE_PERIOD = 5;

    /** False when any task fails. */
    private bool $successful = true;

    /**
     * Gets the tasks for the project.
     *
     * @return array<int,ScheduledTask>|null The tasks, or null if they can't be 
     * used.
     */
    private static function tasks(): ?array {
        $class = self::TASKS_CLASS;
        if(!class_exists($class)) {
            console_error('There is no schedule.  Run: php console make:schedule');
            return null;
        }

        try {
            $schedule = new Schedule();
            $class::define($schedule);
            foreach($schedule->tasks() as $task) {
                if($task->expression() === null) {
                    throw new LogicException("Set how often to run: {$task->name}");
                }
            }
        } catch(Throwable $e) {
            console_error("There is a problem with the schedule: {$e->getMessage()}");
            return null;
        }
        return $schedule->tasks();
    }

    /**
     * Records the result of a task.
     *
     * @param ScheduledTask $task The task.
     * @param bool $successful True if the task was successful.
     * @return void
     */
    private function finish(ScheduledTask $task, bool $successful): void {
        if(!$successful) $this->successful = false;
        @file_put_contents(self::DIRECTORY . $task->key() . '.json', json_encode([
            'successful' => $successful,
            'finished_at' => DateTime::timeStamps()
        ]));
    }

    /**
     * Stops everything that was started by a task that reached its time limit.  
     * Call this until it returns true.
     *
     * @param int $i The index of the task in the running array.
     * @return bool True if everything has stopped, otherwise false.
     */
    private function hasStopped(int $i): bool {
        ['group' => $group, 'killAt' => $killAt] = $this->running[$i];
        // Signal 0 only checks if the group exists.
        if($group === null || !posix_kill(-$group, 0)) return true;

        if($killAt === null) {
            posix_kill(-$group, SIGTERM);
            $this->running[$i]['killAt'] = microtime(true) + self::GRACE_PERIOD;
        } elseif(microtime(true) >= $killAt) {
            posix_kill(-$group, SIGKILL);
        }
        return false;
    }

    /**
     * Lists the tasks and when they run.
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function list(): int {
        $tasks = self::tasks();
        if($tasks === null) return Command::FAILURE;
        if($tasks === []) {
            console_info('There are no scheduled tasks.');
            return Command::SUCCESS;
        }

        $now = DateFactory::now();
        foreach($tasks as $i => $task) {
            $last = json_decode((string)@file_get_contents(self::DIRECTORY . $task->key() . '.json'), true);
            $message = ($i + 1) . ": {$task->name}"
                . "\n   Schedule: {$task->expression()}"
                . "\n   Next: " . $task->next($now)->format('D, M j g:i A T')
                . "\n   Last: " . (is_array($last) 
                    ? ($last['successful'] ? 'successful ' : 'failed ') . DateTime::timeAgo($last['finished_at'])
                    : 'never');
            is_array($last) && !$last['successful'] ? console_warning($message) : console_info($message);
        }

        $lastRun = @filemtime(self::DIRECTORY . 'last-run');
        if($lastRun === false || time() - $lastRun > 120) {
            console_warning('The schedule is not running.  Add schedule:run to cron so that it runs every minute.');
        }
        return Command::SUCCESS;
    }

    /**
     * Locks a task so that it can't overlap.  The operating system removes the 
     * lock if this process stops for any reason.
     *
     * @param ScheduledTask $task The task.
     * @return resource|false|null The lock, false if the task is already running, 
     * or null if the lock could not be created.
     */
    private static function lock(ScheduledTask $task): mixed {
        // The e flag prevents other tasks from sharing the lock.
        $handle = @fopen(self::DIRECTORY . $task->key() . '.lock', 'ce');
        if(!$handle) return null;
        if(flock($handle, LOCK_EX | LOCK_NB)) return $handle;
        fclose($handle);
        return false;
    }

    /**
     * Creates the class that defines the tasks.
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function make(): int {
        Tools::pathExists(self::TASKS_PATH);
        return Tools::writeFile(self::TASKS_PATH . 'ScheduledTasks.php', self::template(), 'Schedule');
    }

    /**
     * Runs tasks at the same time, so a slow one does not delay the others, and 
     * waits for them to finish.
     *
     * @param string|null $number The number of a task from schedule:list to run 
     * now, or null to run the tasks that are due.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function run(?string $number = null): int {
        // The time is read first since starting tasks may take until the next minute.
        $now = DateFactory::now();
        $tasks = self::tasks();
        if($tasks === null) return Command::FAILURE;

        if(!is_dir(self::DIRECTORY)) @mkdir(self::DIRECTORY, 0775, true);
        if($number !== null) {
            if(!ctype_digit($number) || !isset($tasks[(int)$number - 1])) {
                console_error("There is no task {$number}.  Run: php console schedule:list");
                return Command::INVALID;
            }
            $due = [$tasks[(int)$number - 1]];
        } else {
            @touch(self::DIRECTORY . 'last-run');
            $due = array_filter($tasks, fn(ScheduledTask $task) => $task->isDue($now));
        }

        return (new self())->runTasks($due, $now);
    }

    /**
     * Runs tasks and waits for them to finish.
     *
     * @param array<int, ScheduledTask> $tasks The tasks.
     * @param DateTimeInterface $now The time that the schedule started.
     * @return int A value that indicates success, invalid, or failure.
     */
    private function runTasks(array $tasks, DateTimeInterface $now): int {
        $this->stopOnSignal();
        foreach($tasks as $task) {
            try {
                $task->job ? $this->dispatch($task) : $this->start($task);
            } catch(Throwable $e) {
                console_error("Scheduled task failed: {$task->name}\n   {$e->getMessage()}");
                $this->finish($task, false);
            }
        }

        while($this->running !== []) {
            foreach($this->running as $i => $current) {
                if($current['shell']->running()) continue;
                $result = $current['shell']->wait();
                // Other tasks are still checked while this one stops.
                if($result->timedOut() && !$this->hasStopped($i)) continue;
                unset($this->running[$i]);
                $this->report($current['task'], $result);
                if($current['lock']) fclose($current['lock']);
            }
            usleep(100000);
        }
        return $this->successful ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Adds a job to the queue.
     *
     * @param ScheduledTask $task The task.
     * @return void
     */
    private function dispatch(ScheduledTask $task): void {
        if(!$task->overlaps() && $task->job->isPending()) {
            console_notice("Scheduled task skipped since it has not finished: {$task->name}");
            return;
        }
        $task->job->dispatch();
        console_info("Scheduled task added to the queue: {$task->name}");
        $this->finish($task, true);
    }

    /**
     * Reports the result of a command or script.
     *
     * @param ScheduledTask $task The task.
     * @param ShellResult $result The result.
     * @return void
     */
    private function report(ScheduledTask $task, ShellResult $result): void {
        $this->finish($task, $result->successful());
        if($result->successful()) {
            console_info("Scheduled task finished in " . round($result->duration() ?? 0, 1) . " seconds: {$task->name}");
            return;
        }
        // Colors from the console make the log hard to read.
        $message = preg_replace('/\e\[[\d;]*m/', '', $result->failureMessage());
        console_error("Scheduled task failed: {$task->name}\n   {$message}");
    }

    /**
     * Starts a command or script.
     *
     * @param ScheduledTask $task The task.
     * @return void
     */
    private function start(ScheduledTask $task): void {
        $command = ($task->command)();
        if($command === null) {
            $this->finish($task, false);
            return;
        }

        $lock = null;
        if(!$task->overlaps()) {
            $lock = self::lock($task);
            if($lock === false) {
                console_notice("Scheduled task skipped since it has not finished: {$task->name}");
                return;
            }
            if($lock === null) {
                throw new LogicException('Unable to write to ' . self::DIRECTORY);
            }
        }

        $hasGroup = function_exists('pcntl_exec') && function_exists('posix_setsid');
        if($hasGroup) $command = [PHP_BINARY, '-r', self::NEW_GROUP, '--', ...$command];

        $shell = Shell::path(CHAPPY_BASE_PATH)->quiet()->timeout($task->timeLimit())->start($command);
        $this->running[] = [
            'task' => $task,
            'shell' => $shell,
            'group' => $hasGroup ? $shell->pid() : null,
            'killAt' => null,
            'lock' => $lock
        ];
    }

    /**
     * Stops running tasks when the schedule is stopped.
     *
     * @return void
     */
    private function stopOnSignal(): void {
        if(!function_exists('pcntl_async_signals')) return;
        pcntl_async_signals(true);
        foreach([SIGINT, SIGTERM] as $signal) {
            pcntl_signal($signal, function() use ($signal) {
                foreach($this->running as $current) {
                    if($current['group'] !== null) posix_kill(-$current['group'], SIGTERM);
                }
                exit(128 + $signal);
            });
        }
    }

    /**
     * Template for the class that defines the tasks.
     *
     * @return string The contents of the class.
     */
    private static function template(): string {
        return <<<'PHP'
<?php
namespace App\Console;

use Console\Schedule\Schedule;

/**
 * Defines the tasks that run on a schedule.
 */
class ScheduledTasks {
    /**
     * Adds tasks to the schedule.
     *
     * @param Schedule $schedule The schedule.
     * @return void
     */
    public static function define(Schedule $schedule): void {
        // $schedule->command('db:backup --keep=7')->dailyAt('03:30');
        // $schedule->script('cleanup')->weekly()->withoutOverlapping();
        // $schedule->job(SendReports::class)->cron('0 8 * * 1');
    }
}
PHP;
    }
}
