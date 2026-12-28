<?php
declare(strict_types=1);
namespace Core\Lib\Queue;

/**
 * Shows if the worker that reserved a job is still running.  
 *
 * The worker locks a file while it runs a job.  The operating system removes the 
 * lock when the worker stops for any reason, including SIGKILL and power loss.  
 * Processes started by the job share the lock, so a job is not started again 
 * until they have also stopped.
 */
final class JobLock {
    /** The job is running. */
    public const string RUNNING = 'running';
    /** The worker stopped before the job was finished. */
    public const string INTERRUPTED = 'interrupted';
    /** The job was reserved by a different server or copy of the project. */
    public const string OTHER_SERVER = 'other server';
    /** There is no lock, so it's not known if the job is running. */
    public const string UNKNOWN = 'unknown';

    private const string DIRECTORY = CHAPPY_BASE_PATH . DS . 'storage' . DS . 'cache' . DS . 'queue';

    /**
     * Creates a JobLock.  Use the create or claim functions instead.
     *
     * @param string|null $name The name of the lock, or null if it could not be 
     * created.
     * @param resource|null $handle The locked file.
     */
    private function __construct(public readonly ?string $name, private $handle) {}

    /**
     * Takes the lock of a worker that stopped.
     *
     * @param array|null $reservedBy Information from the details function.
     * @return self|null The lock, or null unless the job was interrupted.
     */
    public static function claim(?array $reservedBy): ?self {
        if(($reservedBy['server'] ?? null) !== self::server()) return null;

        $name = $reservedBy['lock'] ?? null;
        if(!is_string($name) || !preg_match('/^[a-f0-9]{32}$/D', $name)) return null;

        $handle = @fopen(self::path($name), 'r');
        if(!$handle) return null;
        if(!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return null;
        }
        return new self($name, $handle);
    }

    /**
     * Creates a new lock.
     *
     * @return self The lock.  Its name is null if the file could not be created.
     */
    public static function create(): self {
        if(!is_dir(self::DIRECTORY)) @mkdir(self::DIRECTORY, 0775, true);

        $name = bin2hex(random_bytes(16));
        // Without the e flag, processes started by the job share the lock.
        $handle = @fopen(self::path($name), 'x');
        if($handle && flock($handle, LOCK_EX | LOCK_NB)) return new self($name, $handle);

        console_warning('Unable to create a file in ' . self::DIRECTORY 
            . '.  Jobs will not start again if the worker is killed.');
        return new self(null, null);
    }

    /**
     * Information about the lock to save with the job.
     *
     * @return array{server: string, lock: string|null}
     */
    public function details(): array {
        return ['server' => self::server(), 'lock' => $this->name];
    }

    /**
     * The full path of the file for a lock.
     *
     * @param string $name The name of the lock.
     * @return string The full path.
     */
    private static function path(string $name): string {
        return self::DIRECTORY . DS . $name . '.lock';
    }

    /**
     * Removes the lock.
     *
     * @return void
     */
    public function release(): void {
        if($this->name === null || !is_resource($this->handle)) return;
        @unlink(self::path($this->name));
        fclose($this->handle);
    }

    /**
     * Identifies this copy of the project on this server.  Locks can't be checked 
     * from any other.
     *
     * @return string The name of the server and path of the project.
     */
    private static function server(): string {
        return gethostname() . ':' . CHAPPY_BASE_PATH;
    }

    /**
     * Determines if a reserved job is running.
     *
     * @param array|null $reservedBy Information from the details function.
     * @return string One of the constants in this class.
     */
    public static function status(?array $reservedBy): string {
        if(!isset($reservedBy['server'], $reservedBy['lock'])) return self::UNKNOWN;
        if($reservedBy['server'] !== self::server()) return self::OTHER_SERVER;

        $lock = self::claim($reservedBy);
        if($lock) {
            fclose($lock->handle);
            return self::INTERRUPTED;
        }
        return is_file(self::path($reservedBy['lock'])) ? self::RUNNING : self::UNKNOWN;
    }
}
