<?php
declare(strict_types=1);
namespace Console\Shell;

use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Stands in for a finished process so ShellResult works the same for faked 
 * commands.  It is never started.
 *
 * @internal
 */
final class FakeProcess extends SymfonyProcess {
    /**
     * Constructor
     *
     * @param ShellResponse $response The outcome to report.
     * @param ShellCall $call The command that was faked.
     */
    public function __construct(private ShellResponse $response, private ShellCall $call) {
        parent::__construct([], null, null, null, $call->timeout);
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
    public function getOutput(): string {
        return $this->call->interactive ? '' : $this->response->output;
    }

    /** @inheritDoc */
    public function isSuccessful(): bool {
        return $this->response->exitCode === 0;
    }
}
