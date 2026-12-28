<?php
declare(strict_types=1);
namespace Console\Schedule;

use Core\Lib\Queue\QueueableJobInterface;
use Core\Lib\Queue\QueueManager;
use Core\Lib\Utilities\Config;
use Core\Models\Queue;
use InvalidArgumentException;
use LogicException;

/**
 * Adds a job to the queue for a scheduled task.
 */
final class ScheduledJob {
    /**
     * Creates a ScheduledJob.
     *
     * @param string $jobClass The class of the job.
     * @param array $data Data for the job.
     * @param string $queue The name of the queue.
     * @throws InvalidArgumentException If the class is not a job.
     */
    public function __construct(private string $jobClass, private array $data, private string $queue) {
        if(!is_subclass_of($jobClass, QueueableJobInterface::class)) {
            throw new InvalidArgumentException("{$jobClass} does not exist or is not a job.");
        }
    }

    /**
     * Adds the job to the queue.
     *
     * @return void
     */
    public function dispatch(): void {
        $job = new $this->jobClass($this->data);
        (new QueueManager())->push($job->toPayload(), $this->queue);
    }

    /**
     * Determines if the same job is waiting or running.
     *
     * @return bool True if it has not finished, otherwise false.
     * @throws LogicException If the queue does not use the database.
     */
    public function isPending(): bool {
        if(Config::get('queue.driver') !== 'database') {
            throw new LogicException('Jobs can only use withoutOverlapping() with the database queue driver.');
        }

        $jobs = Queue::find([
            'conditions' => 'queue = ? AND failed_at IS NULL',
            'bind' => [$this->queue]
        ]);
        foreach($jobs ?: [] as $job) {
            $payload = json_decode($job->payload, true);
            if(($payload['job'] ?? null) === $this->jobClass && ($payload['data'] ?? []) == $this->data) return true;
        }
        return false;
    }
}
