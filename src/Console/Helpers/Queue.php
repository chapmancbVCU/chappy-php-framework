<?php
declare(strict_types=1);
namespace Console\Helpers;

use Console\Console;
use Console\Helpers\Stubs\QueueStubs;
use Core\Exceptions\FrameworkException;
use Core\Lib\Utilities\Arr;
use Core\Lib\Queue\JobLock;
use Core\Lib\Queue\QueueManager;
use Core\Models\Queue as QueueModel;
use Symfony\Component\Console\Command\Command;
use Throwable;

/**
 * Supports commands related to queues.
 */
class Queue extends Console {
    /**
     * Path to jobs classes.
     */
    private const JOBS_PATH = CHAPPY_BASE_PATH.DS.'app'.DS.'Jobs'.DS;

    /**
     * Id of the job being processed, or null when the worker is idle.
     */
    private static ?int $currentJobId = null;

    /**
     * Deletes a job
     *
     * @param array $job The job to be deleted.
     * @param QueueManager $queue The QueueManager instance.
     * @return void
     */
    private static function deleteJob(array $job, QueueManager $queue): void {
        if (Arr::exists($job, 'id') && $job['id']) {
            $queue->delete($job['id']);
        }
    }

    /**
     * Test if name of job class is valid.
     *
     * @param string $jobClass The name of class to test.
     * @return void
     * @throws FrameworkException
     */
    private static function isValidJob(string $jobClass): void {
        if (!$jobClass || !class_exists($jobClass)) {
            throw new FrameworkException("Invalid job class: " . ($jobClass ?? 'null'));
        }
    }

    /**
     * Determines number of iterations to run worker
     *
     * @param int $max $max The number of times to run worker.
     * @param bool $once Runs worker for one iteration if set to true.
     * @return int The number of iterations.
     */
    public static function iterations(?int $max = 0, bool $once = false): int {
        if($once) {
            return  1;
        } else if($max > 0) {
            return $max;
        } 
        return 1000;
    } 

    /**
     * Creates a new job class.
     *
     * @param string $jobName The name of the job class.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function makeJob(string $jobName): int {
        Tools::pathExists(self::JOBS_PATH);
        $fullPath = self::JOBS_PATH.$jobName.'.php';
        return Tools::writeFile(
            $fullPath,
            QueueStubs::jobTemplate($jobName),
            'Job'
        );
    }

    /**
     * Creates new queue migration.
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function queueMigration(): int {
        $fileName = "MDT".MigrationBuilder::fileNameTime()."CreateQueueTable";
        return Tools::writeFile(
            Migrate::MIGRATIONS_PATH.$fileName.'.php',
            QueueStubs::queueTemplate($fileName),
            'Queue migration'
        );
    }

    /**
     * Makes the current job available again when the worker is stopped before 
     * the job is finished.
     *
     * @return void
     */
    private static function releaseCurrentJob(): void {
        if(self::$currentJobId === null) return;
        QueueModel::releaseReservation(self::$currentJobId);
        console_notice("Unfinished job was returned to the queue.");
    }

    /**
     * Makes a reserved job available again.
     *
     * @param int $jobId The id of the job.
     * @param bool $force Releases the job when it's not known if it is running.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function releaseJob(int $jobId, bool $force = false): int {
        $job = QueueModel::findById($jobId);
        if(!$job || $job->reserved_at === null || $job->failed_at !== null) {
            console_warning("Job {$jobId} is not reserved.");
            return Command::FAILURE;
        }

        $status = JobLock::status($job->reservedBy());
        if($status === JobLock::RUNNING) {
            console_warning("Job {$jobId} is running.  Stop its worker first.");
            return Command::FAILURE;
        }
        if($status !== JobLock::INTERRUPTED && !$force) {
            console_warning("It's not known if job {$jobId} is running.  Make sure that it stopped, and then use --force.");
            return Command::FAILURE;
        }

        QueueModel::releaseReservation($jobId);
        console_info("Job {$jobId} is available again.");
        return Command::SUCCESS;
    }

    /**
     * Lists jobs that were started and have not finished.
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function reservedJobs(): int {
        $jobs = QueueModel::reserved();
        if($jobs === []) {
            console_info('There are no reserved jobs.');
            return Command::SUCCESS;
        }

        foreach($jobs as $job) {
            $class = json_decode($job->payload, true)['job'] ?? 'unknown job';
            $status = JobLock::status($job->reservedBy());
            $message = "{$job->id}: {$class} on {$job->queue}, started {$job->reserved_at} UTC ... {$status}";
            $status === JobLock::RUNNING ? console_info($message) : console_notice($message);
        }
        return Command::SUCCESS;
    }

    /**
     * Manages shutdown signals.
     *
     * @return void
     */
    private static function shutdownSignals(): void {
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function() {
            console_info("Worker shutting down..."); 
            self::releaseCurrentJob();
            exit; 
        });
        pcntl_signal(SIGINT, function() {
            console_notice("Worker interrupted..."); 
            self::releaseCurrentJob();
            exit; 
        });
    }

    /**
     * Worker for queue.
     *
     * @param string $queueName The name of the queue to run.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function worker(int $maxIterations, string $queueName = 'default'): int {
        $queue = new QueueManager();
        self::shutdownSignals();
        console_info("Worker started on queue: {$queueName}");
        
        for($i = 0; $i < $maxIterations; $i++) {
            $job = $queue->pop($queueName);
            if ($job) {
                self::$currentJobId = isset($job['id']) ? (int)$job['id'] : null;
                try {
                    console_info("Processing job: " . json_encode($job['payload']));
                    $payload = $job['payload'];
                    $jobClass = $payload['job'] ?? null;
                    $data = $payload['data'] ?? [];
                    self::isValidJob($jobClass);
                    $instance = new $jobClass($data);
                    $instance->handle();
                    self::deleteJob($job, $queue);

                } catch (Throwable $e) {
                    // One bad job should not stop the worker.
                    QueueModel::exceptionMessaging($e, $job);
                }
                if(self::$currentJobId !== null) QueueModel::unlock(self::$currentJobId);
                self::$currentJobId = null;
            }

            // wait 0.5s before polling again
            usleep(500000); 
        }

        return Command::SUCCESS;
    }
}