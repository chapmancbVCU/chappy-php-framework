<?php
namespace Core\Models;
use Core\DB;
use Core\Model;
use Core\Exceptions\FrameworkException;
use Core\Lib\Utilities\Config;
use Core\Lib\Utilities\DateTime;
use Core\Lib\Queue\JobLock;
use Core\Lib\Queue\QueueableJobInterface;
use Core\Traits\HasTimestamps;
use PDO;
use Throwable;

/**
 * Implements features of the Queue class.
 */
class Queue extends Model {
    use HasTimestamps;
    
    /**
     * Name of the table.
     * @var string
     */
    protected static string $_table = 'queue';

    /**
     * Number of attempts.
     * @var int
     */
    public int $attempts;

    /** 
     * Available at. 
     * @var string
     */
    public string $available_at;

    /**
     * Columns converted when the model is serialized with toArray() or json_encode().
     * @var array<string, string>
     */
    protected array $casts = [
        'available_at' => 'datetime',
        'created_at' => 'datetime',
        'reserved_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /** 
     * Exceptions 
     * @var string
     */
    public ?string $exception = null;

    /** 
     * Failed at. 
     * @var string
     */
    public ?string $failed_at = null;

    /**
     * ID for item in queue.
     *
     * @var int
     */
    public int $id;

    /**
     * Name of queue.
     *
     * @var string
     */
    public $queue;

    /** 
     * Reserved at. 
     * @var string
     */
    public ?string $reserved_at = null;

    /** 
     * Payload 
     * @var string
     */
    public string $payload;

    /**
     * Locks for the jobs that were reserved by this process, with the id of the 
     * job as the key.
     * @var array<int, JobLock>
     */
    private static array $locks = [];

    /**
     * Calculate delay when performing retry for a job.
     *
     * @param self $job The job to perform.
     * @param array|null $payload Data related job.
     * @return int The calculated delay.
     */
    private static function calcRetryDelay(self $job, ?array $payload): int {
        $jobClass = $payload['job'] ?? null;

        if(self::isQueueableClass($jobClass)) {
            $jobData = $payload['data'] ?? [];
            $jobInstance = new $jobClass($jobData);
            $backoff = $jobInstance->backoff();
            return self::resolveBackoffDelay($backoff, $job);
            
        }
        return 10;
    }

    /**
     * Implements beforeSave.
     *
     * @return void
     */
    public function beforeSave(): void {
        $this->timeStamps();
    }

    /**
     * Handles tasks related to exceptions and retry of jobs.
     *
     * @param Throwable $e The exception.
     * @param array $queueJob The array of jobs
     * @return void
     */
    public static function exceptionMessaging(Throwable $e, array $queueJob): void {
        console_warning("Job failed: " . $e->getMessage());
        $payload = $queueJob['payload'] ?? [];
        $job = self::findJob($queueJob);

        if($job) {
            $job->exception = $e->getMessage() . "\n" . $e->getTraceAsString();
            self::updateAttempts($job);
            $retry = $job->attempts < self::maxAttempts($payload);

            if(!$retry) {
                $job->failed_at = self::failedAt();
            } else {
                $delay = self::calcRetryDelay($job, $payload);
                $job->available_at = self::setAvailableAt($delay, $job);
            }

            $job->save();
            if($retry) self::releaseReservation($job->id);
        }
    }

    /**
     * Logs message indicating job permanently failed and returns current timestamp.
     *
     * @return string Current timestamp.
     */
    private static function failedAt(): string {
        console_warning('Job permanently failed and marked as failed.');
        return DateTime::timeStamps();
    }
    
    /**
     * Find first with lock
     *
     * @param string $queueName The name of the queue.
     * @return self|null The queue.
     */
    private static function findFirstWithLock(string $queueName): ?self {
        $job =  self::findFirst([
            'conditions' => 'queue = ? AND reserved_at IS NULL AND failed_at IS NULL AND available_at <= ?',
            'bind'       => [$queueName, DateTime::timeStamps()],
            'order'      => 'id',
            'limit'      => 1,
            'lock'       => true
        ]);
        return $job ?: null;
    }

    /**
     * Returns record for job based on id found in associative array.
     *
     * @param array $queueJob An array containing information about a job.
     * @return self|null The record if it exists or null.
     */
    private static function findJob(array $queueJob): ?self {
        // Jobs from Redis do not have an id.
        return isset($queueJob['id']) 
            ? self::findById($queueJob['id']) 
            : null;
    }

    /**
     * Returns record for job based on queue name.
     *
     * @param string $name The name of the queue we want to check if it exists.
     * @return object|bool A record in the queue table that is part of a 
     * particular queue.
     */
    public static function findQueueByName(string $name): object|bool {
        return static::findFirst(['conditions' => "queue = ?", 'bind' => [$name]]);
    }

    /**
     * Test if job as exceeded limit for maximum allowed attempts.
     *
     * @param DB $db Instance of DB class.
     * @param self $job Queue model.
     * @return bool True if exceeded maximum allowed attempts, otherwise false.
     */
    private static function hasExceededMaxAttempts(DB $db, self $job): bool {
        $payload = json_decode($job->payload, true);
        $maxAttempts = $payload['max_attempts'] ?? Config::get('queue.max_attempts', 3);

        if($job->attempts >= $maxAttempts) {
            static::updateWhere(
                ['failed_at' => DateTime::timeStamps()],
                ['conditions'=> 'id = ?', 'bind' => [$job->id]]
            );
            $db->commit();
            return true;
        }
        return false;
    }

    /**
     * Checks if class exists and that it implements the QueueableJobInterface.
     *
     * @param mixed $jobClass The name of the job class.
     * @return bool True if class exists and implements correct interface.  
     * Otherwise, we return false.
     */
    private static function isQueueableClass(mixed $jobClass): bool {
        return $jobClass && class_exists($jobClass) && is_subclass_of($jobClass, QueueableJobInterface::class);
    }

    /**
     * Returns maximum allowable attempts.
     *
     * @param array $payload Information stored in payload array.
     * @return int The maximum number of allowable attempts.
     */
    private static function maxAttempts(array $payload): int {
        return $payload['max_attempts'] ?? Config::get('queue.max_attempts', 3);
    }
    
    /**
     * Makes jobs available again when the worker that was running them was killed 
     * or the server lost power.  These do not count as an attempt since the job 
     * did not fail.  A job that is interrupted too many times is marked as failed 
     * because it may be the reason that the worker stops.
     *
     * @param string $queueName The name of the queue.
     * @return int The number of jobs that are available again.
     */
    public static function recoverInterrupted(string $queueName): int {
        $recovered = 0;
        foreach(self::reserved($queueName) as $job) {
            $lock = JobLock::claim($job->reservedBy());
            if(!$lock) continue;

            $payload = json_decode($job->payload, true);
            $interruptions = ($payload['interruptions'] ?? 0) + 1;
            $payload['interruptions'] = $interruptions;
            $fields = ['reserved_at' => null, 'payload' => json_encode($payload)];

            $failed = $interruptions > (int)Config::get('queue.max_interruptions', 3);
            if($failed) {
                $fields = [
                    'payload' => $fields['payload'],
                    'failed_at' => DateTime::timeStamps(),
                    'exception' => "The worker stopped {$interruptions} times while running this job."
                ];
            }

            // The payload contains the name of the lock, so nothing is changed if 
            // the job was finished since it was read.
            $changed = static::updateWhere($fields, [
                'conditions' => 'id = ? AND payload = ? AND reserved_at IS NOT NULL AND failed_at IS NULL',
                'bind' => [$job->id, $job->payload]
            ]);
            $lock->release();
            if($changed === 0) continue;

            if($failed) {
                console_warning("Job {$job->id} was marked as failed because the worker stopped {$interruptions} times while running it.");
            } else {
                console_notice("Job {$job->id} was interrupted and is available again.");
                $recovered++;
            }
        }
        return $recovered;
    }

    /**
     * Clears reserved_at field so the job can be picked up again.  Model::save 
     * skips null values, so the field is updated directly.
     *
     * @param int $jobId The id of the job.
     * @return void
     */
    public static function releaseReservation(int $jobId): void {
        static::updateWhere(
            ['reserved_at' => null],
            ['conditions' => 'id = ?', 'bind' => [$jobId]]
        );
        self::unlock($jobId);
    }

    /**
     * Finds jobs that were started and have not finished or failed.
     *
     * @param string|null $queueName The name of the queue, or null for all queues.
     * @return array<int, self> The jobs.
     */
    public static function reserved(?string $queueName = null): array {
        $params = ['conditions' => 'reserved_at IS NOT NULL AND failed_at IS NULL', 'order' => 'id'];
        if($queueName !== null) {
            $params['conditions'] .= ' AND queue = ?';
            $params['bind'] = [$queueName];
        }
        return static::find($params) ?: [];
    }

    /**
     * Information about the worker that reserved the job.
     *
     * @return array|null The information, or null if there is none.
     */
    public function reservedBy(): ?array {
        $payload = json_decode($this->payload, true);
        $reservedBy = is_array($payload) ? $payload['reserved_by'] ?? null : null;
        return is_array($reservedBy) ? $reservedBy : null;
    }

    /**
     * Updates reserved_at field and locks the job so that other workers can tell 
     * if this one stops.
     *
     * @param DB $db Instance of DB class.
     * @param self $job Queue model.
     * @return self This instance of Queue model passed as parameter.
     */
    private static function reservedAt(DB $db, self $job): self {
        $fields = ['reserved_at' => DateTime::timeStamps()];
        $payload = json_decode($job->payload, true);
        if(is_array($payload)) {
            self::$locks[$job->id] = JobLock::create();
            $payload['reserved_by'] = self::$locks[$job->id]->details();
            $fields['payload'] = json_encode($payload);
        }
        static::updateWhere($fields, ['conditions' => 'id = ?', 'bind' => [$job->id]]);

        $db->commit();
        return $job;
    }
    
    /**
     * Attempts to atomically reserve the next available job from the queue.
     *
     * This method wraps the operation in a database transaction and uses
     * a SELECT ... FOR UPDATE query (when supported) to safely fetch the
     * next unreserved job in the specified queue. Once a job is found,
     * it immediately updates the `reserved_at` timestamp to mark it as
     * reserved and prevent other workers from picking it up.
     *
     * Usage example:
     * ```php
     * $job = Queue::reserveNext('default');
     * if ($job) {
     *     // Process the job...
     * }
     * ```
     *
     * @param string $queueName The name of the queue to pull from (e.g. "default").
     *
     * @return static|null Returns an instance of the job model with the job data
     *                     if a job was reserved, or `null` if no available job
     *                     was found at this time.
     *
     * @throws FrameworkException If there is a database error during selection or update,
     *                    the transaction is rolled back and the exception is rethrown.
     */
    public static function reserveNext(string $queueName): ?self {
        $db = static::getDb();

        try {
            $db->beginTransaction();
            if($db->getPDO()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                // SQLite does not support FOR UPDATE.  An update locks the database, 
                // even when it changes nothing, so other workers wait.
                static::updateWhere(['attempts' => 0], ['conditions' => '1 = 0']);
            }
            $job = self::findFirstWithLock($queueName);
            
            if($job) {
                if(self::hasExceededMaxAttempts($db, $job)) {
                    return null;
                }
                return self::reservedAt($db, $job);
            }

            $db->commit();
        } catch (FrameworkException $e) {
            $db->rollBack();
            if(!empty($job)) self::unlock($job->id);
            throw $e;
        }
        return null;
    }

    /**
     * Resolves backoff delay.
     *
     * @param mixed $backoff Time to backoff.
     * @param self $job The queue to backoff.
     * @return int The delay.
     */
    private static function resolveBackoffDelay(mixed $backoff, self $job): int {
        if(is_array($backoff)) {
            return $backoff[$job->attempts - 1] ?? end($backoff);
        } else if (is_int($backoff)) {
            return $backoff;
        }
        return 10;
    }

    /**
     * Sets when job is available.
     *
     * @param integer $delay The delay.
     * @param self $job The job in the queue.
     * @return void
     */
    private static function setAvailableAt(int $delay, self $job) {
        console_warning("Job will be retried. Attempt: {$job->attempts}");
        return DateTime::nowPlusSeconds($delay);
    }

    /**
     * Removes the lock for a job that was reserved by this process.
     *
     * @param int $jobId The id of the job.
     * @return void
     */
    public static function unlock(int $jobId): void {
        if(!isset(self::$locks[$jobId])) return;
        self::$locks[$jobId]->release();
        unset(self::$locks[$jobId]);
    }

    /**
     * Updates information about attempts.
     *
     * @param QueueModel $job The job whose attempts we want to update.
     * @return void
     */
    private static function updateAttempts(self $job): void {
        $job->attempts += 1;
        $decoded = json_decode($job->payload, true);
        $decoded['attempts'] = $job->attempts;
        $job->payload = json_encode($decoded);
    }
}
