<?php
declare(strict_types=1);
namespace Console\Shell;

use Closure;
use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * A command that was started with ShellProcess::start and may still be running.
 * The command is stopped if this object is discarded or PHP exits, so keep it 
 * in a variable for as long as the command is needed.
 */
final class RunningShell {
    /** The final result, or null while the command is running. */
    private ?ShellResult $result = null;

    /**
     * Constructor
     *
     * @param SymfonyProcess $process The process that was started.
     * @param string $command Command as it should be displayed.
     * @param array<int,string> $redacted Values to mask in messages.
     * @param int $startedAt When command was started from hrtime(true).
     */
    public function __construct(
        private readonly SymfonyProcess $process,
        private readonly string $command,
        private readonly array $redacted,
        private readonly int $startedAt
    ) {}

    /**
     * Stops the command if it is still running when this object is discarded.
     */
    public function __destruct() {
        if($this->result === null) $this->process->stop(0);
    }

    /**
     * All text written to STDERR so far.  This is the raw output and is not 
     * masked.
     *
     * @return string The error output.
     */
    public function errorOutput(): string {
        return $this->process->getErrorOutput();
    }

    /**
     * Stores the final result.
     *
     * @param ProcessTimedOutException|ProcessSignaledException|null $interruption 
     * Reason the process was cut short, or null if it ran to completion.
     * @param bool $stopped True if command was stopped with the stop function.
     * @return ShellResult The final result.
     */
    private function finish(
        ProcessTimedOutException|ProcessSignaledException|null $interruption = null,
        bool $stopped = false
    ): ShellResult {
        $duration = (hrtime(true) - $this->startedAt) / 1e9;
        return $this->result = new ShellResult(
            $this->process, 
            $this->command, 
            $this->redacted, 
            $interruption, 
            $duration, 
            $stopped
        );
    }

    /**
     * Text written to STDERR since the last time this function was called.
     *
     * @return string The new error output.
     */
    public function latestErrorOutput(): string {
        return $this->process->getIncrementalErrorOutput();
    }

    /**
     * Text written to STDOUT since the last time this function was called.
     *
     * @return string The new output.
     */
    public function latestOutput(): string {
        return $this->process->getIncrementalOutput();
    }

    /**
     * All text written to STDOUT so far.  This is the raw output and is not 
     * masked.
     *
     * @return string The output.
     */
    public function output(): string {
        return $this->process->getOutput();
    }

    /**
     * The process id of the command.
     *
     * @return int|null The id, or null if the command is not running.
     */
    public function pid(): ?int {
        return $this->process->getPid();
    }

    /**
     * Determines if the command is still running.  This is also when timeouts 
     * are enforced, so call it regularly.
     *
     * @return bool True if running, otherwise false.
     */
    public function running(): bool {
        if($this->result !== null) return false;

        try {
            // Reads new output first since it resets the idle timeout.
            $running = $this->process->isRunning();
            $this->process->checkTimeout();
        } catch(ProcessTimedOutException $e) {
            $this->finish($e);
            return false;
        }

        if(!$running) $this->wait();
        return $running;
    }

    /**
     * Stops the command.  It has no effect if the command already finished.
     *
     * @param float $gracePeriod Seconds to let the command exit on its own 
     * before it is forced to stop.
     * @return ShellResult The results of the command.
     */
    public function stop(float $gracePeriod = 10): ShellResult {
        if(!$this->running()) return $this->wait();

        $this->process->stop($gracePeriod);
        return $this->finish(stopped: true);
    }

    /**
     * Waits for the command to finish.  Commands that fail, time out, or are 
     * stopped return a failed result.
     *
     * @return ShellResult The results of the command.
     */
    public function wait(): ShellResult {
        if($this->result !== null) return $this->result;

        try {
            $this->process->wait();
        } catch(ProcessTimedOutException | ProcessSignaledException $e) {
            return $this->finish($e);
        }
        return $this->finish();
    }

    /**
     * Waits until the command is ready, such as when a server reports that it 
     * is listening.  The command keeps running.
     *
     * @param string|Closure $condition Regular expression to find in STDOUT or 
     * STDERR, or a closure that receives this object and returns true when ready.
     * @param float|null $seconds How long to wait, or null to wait until the 
     * command is finished.
     * @return bool True if the condition was met.  False if time ran out or the 
     * command finished first.
     * @throws InvalidArgumentException If the pattern is not valid.
     */
    public function waitUntil(string|Closure $condition, ?float $seconds = null): bool {
        if(is_string($condition)) {
            ShellPrompts::validatePattern($condition);
            $condition = fn() => preg_match($condition, $this->output()) === 1
                || preg_match($condition, $this->errorOutput()) === 1;
        }

        $start = hrtime(true);
        while(true) {
            // Check running first so output from a finished command is included.
            $running = $this->running();
            if($condition($this)) return true;
            if(!$running) return false;
            if($seconds !== null && (hrtime(true) - $start) / 1e9 >= $seconds) return false;
            usleep(20000);
        }
    }
}
