<?php
declare(strict_types=1);
namespace Console\Schedule;

use Console\Shell\Scripts;
use InvalidArgumentException;
use Symfony\Component\Console\Input\StringInput;

/**
 * The tasks that a project runs on a schedule.  They are defined in 
 * app/Console/ScheduledTasks.php.
 */
final class Schedule {
    /**
     * The tasks in the order they were defined.
     * @var array<int, ScheduledTask>
     */
    private array $tasks = [];

    /**
     * Adds a task.
     *
     * @param ScheduledTask $task The task.
     * @return ScheduledTask The same task, so its options can be set.
     */
    private function add(ScheduledTask $task): ScheduledTask {
        return $this->tasks[] = $task;
    }

    /**
     * Schedules a console command.
     *
     * @param string $command The command as you would type it after 
     * `php console`.
     * @return ScheduledTask The task.  Set how often it runs next.
     * @throws InvalidArgumentException If the command is empty.
     */
    public function command(string $command): ScheduledTask {
        $arguments = (new StringInput($command))->getRawTokens();
        if($arguments === []) throw new InvalidArgumentException('Enter a command to schedule.');
        return $this->add(new ScheduledTask(
            "command {$command}", 
            fn() => [PHP_BINARY, 'console', '--no-interaction', ...$arguments]
        ));
    }

    /**
     * Schedules a job.  It is added to the queue, so a queue worker must be 
     * running.
     *
     * @param string $jobClass The class of the job.
     * @param array $data Data for the job.
     * @param string $queue The name of the queue.
     * @return ScheduledTask The task.  Set how often it runs next.
     */
    public function job(string $jobClass, array $data = [], string $queue = 'default'): ScheduledTask {
        $name = "job {$jobClass}" . ($data === [] ? '' : ' ' . json_encode($data)) 
            . ($queue === 'default' ? '' : " on {$queue}");
        return $this->add(new ScheduledTask($name, job: new ScheduledJob($jobClass, $data, $queue)));
    }

    /**
     * Schedules a script from the app/Scripts directory.
     *
     * @param string $scriptName The name of the script.
     * @param string|null $category The sub-directory of app/Scripts.
     * @param array $params Parameters for the script.
     * @return ScheduledTask The task.  Set how often it runs next.
     */
    public function script(string $scriptName, ?string $category = null, array $params = []): ScheduledTask {
        $name = 'script ' . ($category === null ? '' : "{$category}/") . implode(' ', [$scriptName, ...$params]);
        // Checked when it runs, so a missing script does not affect other tasks.
        return $this->add(new ScheduledTask($name, function() use ($scriptName, $category, $params) {
            $scriptPath = Scripts::find($scriptName, $category);
            return $scriptPath === null ? null : [$scriptPath, ...$params];
        }));
    }

    /**
     * Gets the tasks.
     *
     * @return array<int, ScheduledTask> The tasks in the order they were defined.
     */
    public function tasks(): array {
        return $this->tasks;
    }
}
