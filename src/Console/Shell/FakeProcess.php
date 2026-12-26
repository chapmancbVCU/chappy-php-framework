<?php
declare(strict_types=1);
namespace Console\Shell;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Stands in for a real process so ShellResult and RunningShell work the same for 
 * faked commands.  It is never started.
 *
 * @internal
 */
final class FakeProcess extends SymfonyProcess {
    private bool $errorOutputRead = false;
    private bool $finished = false;
    private bool $outputRead = false;
    private int $runningChecks = 0;

    /**
     * Constructor
     *
     * @param ShellResponse $response The outcome to report.
     * @param ShellCall $call The command that was faked.
     */
    public function __construct(public readonly ShellResponse $response, private ShellCall $call) {
        parent::__construct([], null, null, null, $call->timeout);

        // Must be last since the parent checks if it is running during setup.
        $this->finished = false;
        $this->runningChecks = $response->runningChecks;
    }

    /** @inheritDoc */
    public function checkTimeout(): void {
        if($this->response->timedOut && $this->finished) {
            throw new ProcessTimedOutException($this, ProcessTimedOutException::TYPE_GENERAL);
        }
    }

    /** @inheritDoc */
    public function getCommandLine(): string {
        return $this->call->command;
    }

    /** @inheritDoc */
    public function getErrorOutput(): string {
        // An interactive command writes to the terminal, so nothing is captured.
        return $this->call->interactive ? '' : $this->response->errorOutput;
    }

    /** @inheritDoc */
    public function getExitCode(): int {
        return $this->response->exitCode;
    }

    /** @inheritDoc */
    public function getIncrementalErrorOutput(): string {
        $output = $this->errorOutputRead ? '' : $this->getErrorOutput();
        $this->errorOutputRead = true;
        return $output;
    }

    /** @inheritDoc */
    public function getIncrementalOutput(): string {
        $output = $this->outputRead ? '' : $this->getOutput();
        $this->outputRead = true;
        return $output;
    }

    /** @inheritDoc */
    public function getOutput(): string {
        $isCaptured = !$this->call->interactive && $this->call->savePath === null;
        return $isCaptured ? $this->response->output : '';
    }

    /** @inheritDoc */
    public function getPid(): ?int {
        // There is no process, and a made up id could belong to a real one.
        return null;
    }

    /** @inheritDoc */
    public function isRunning(): bool {
        if(!$this->finished && $this->runningChecks > 0) {
            $this->runningChecks--;
            return true;
        }

        $this->finished = true;
        return false;
    }

    /** @inheritDoc */
    public function isSuccessful(): bool {
        return $this->response->exitCode === 0;
    }

    /** @inheritDoc */
    public function stop(float $timeout = 10, ?int $signal = null): int {
        $this->finished = true;
        return $this->response->exitCode;
    }

    /** @inheritDoc */
    public function wait(?callable $callback = null): int {
        $this->finished = true;
        $this->checkTimeout();
        return $this->response->exitCode;
    }
}
