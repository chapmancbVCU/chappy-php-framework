<?php
declare(strict_types=1);
namespace Console\Shell;

use Closure;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * The outcome of a command.  Commands that time out or are stopped by a 
 * signal are reported as failed results.
 */
readonly class ShellResult
{
    /** Lines of STDOUT and STDERR to include in a failure message. */
    private const int MESSAGE_LINES = 20;

    /**
     * Constructor
     *
     * @param SymfonyProcess $process The process that was run.
     * @param string|null $command Command as it should be displayed.
     * @param array<int,string> $redacted Values to mask in messages.
     * @param ProcessTimedOutException|ProcessSignaledException|null $interruption 
     * Reason the process was cut short, or null if it ran to completion.
     * @param float|null $duration How long the command ran in seconds.
     * @param bool $stopped True if command was stopped with RunningShell::stop.
     * @param string|null $unansweredPrompt Text the command stopped on if it timed 
     * out while the expect function was used.
     * @param array<int,string> $failures Commands that failed when the pipe 
     * function was used.
     */
    public function __construct(
        protected SymfonyProcess $process,
        protected ?string $command = null,
        protected array $redacted = [],
        protected ProcessTimedOutException|ProcessSignaledException|null $interruption = null,
        protected ?float $duration = null,
        protected bool $stopped = false,
        protected ?string $unansweredPrompt = null,
        protected array $failures = []
    ) {}

    /**
     * The command that was run, with redacted values masked.
     *
     * @return string The command.
     */
    public function command(): string {
        return $this->mask($this->command ?? $this->process->getCommandLine());
    }

    /**
     * How long the command ran.
     *
     * @return float|null The time in seconds, or null if it was not measured.
     */
    public function duration(): ?float {
        return $this->duration;
    }

    /**
     * Output written to STDERR.  This is the raw output and is not masked.
     *
     * @return string The error output.
     */
    public function errorOutput(): string {
        return $this->process->getErrorOutput();
    }

    /**
     * The exit code of the command.  Use timedOut to detect a timeout since 
     * the exit code is not meaningful in that case.
     *
     * @return int|null The exit code, or null if it is not available.
     */
    public function exitCode(): ?int {
        return $this->process->getExitCode();
    }

    /**
     * Determines if the command failed, timed out, or was stopped by a signal.
     *
     * @return bool True if not successful, otherwise false.
     */
    public function failed(): bool {
        return !$this->successful();
    }

    /**
     * Prepares output for display.  Progress that a command redraws on the same 
     * line is reduced to its last update, as it would appear in a terminal.
     *
     * @param string $text The output.
     * @param int|null $maxLines Number of lines to keep from the end, or null 
     * to keep everything.
     * @return string The formatted output.
     */
    private function excerpt(string $text, ?int $maxLines): string {
        $lines = [];
        foreach(explode("\n", trim($text)) as $line) {
            $lines[] = array_slice(explode("\r", rtrim($line, "\r")), -1)[0];
        }

        $omitted = $maxLines === null ? 0 : count($lines) - $maxLines;
        if($omitted > 0) {
            $lines = array_slice($lines, $omitted);
            array_unshift($lines, "... {$omitted} earlier line(s) not shown");
        }
        return implode("\n", $lines);
    }

    /**
     * Describes why the command failed followed by the end of anything it wrote 
     * to STDOUT and STDERR.  Redacted values are masked.  Use output and 
     * errorOutput for the complete text.
     *
     * @param int|null $maxLines Number of lines to include from both STDOUT and 
     * STDERR, or null to include everything.
     * @return string The message, or an empty string if command was successful.
     */
    public function failureMessage(?int $maxLines = self::MESSAGE_LINES): string {
        if($this->successful()) return '';

        $reason = match(true) {
            $this->stopped => "Command was stopped",
            $this->interruption instanceof ProcessTimedOutException && $this->interruption->isIdleTimeout()
                => "Command was stopped after {$this->interruption->getExceededTimeout()} seconds without output",
            $this->interruption instanceof ProcessTimedOutException 
                => "Command timed out after {$this->interruption->getExceededTimeout()} seconds",
            $this->interruption instanceof ProcessSignaledException 
                => "Command was stopped by signal {$this->interruption->getSignal()}",
            default => "Command failed with exit code " . ($this->exitCode() ?? 'unknown')
        };

        if($this->unansweredPrompt !== null) {
            $reason .= "\nIt may be waiting for an answer to: {$this->unansweredPrompt}";
        }

        if($this->failures !== [] && $this->interruption === null) {
            $reason .= "\nFailed in pipe: " . implode(', ', $this->failures);
        }

        $parts = [
            $reason,
            $this->excerpt($this->output(), $maxLines),
            $this->excerpt($this->errorOutput(), $maxLines)
        ];
        return $this->mask(implode("\n", array_filter($parts, fn(string $part) => $part !== '')));
    }

    /**
     * Masks redacted values found in a string.
     *
     * @param string $text The text to mask.
     * @return string The text with redacted values replaced.
     */
    public function mask(string $text): string {
        return str_replace($this->redacted, ShellProcess::MASK, $text);
    }

    /**
     * Output written to STDOUT.  This is the raw output and is not masked.
     *
     * @return string The output.
     */
    public function output(): string {
        return $this->process->getOutput();
    }

    /**
     * Represents the result as a console command status.
     *
     * @return int Command::SUCCESS if successful, otherwise Command::FAILURE.
     */
    public function status(): int {
        return $this->successful() ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Determines if the command was stopped with RunningShell::stop before it 
     * was finished.
     *
     * @return bool True if command was stopped, otherwise false.
     */
    public function stopped(): bool {
        return $this->stopped;
    }

    /**
     * Determines if the command ran to completion with an exit code of 0.
     *
     * @return bool True if successful, otherwise false.
     */
    public function successful(): bool {
        // Check interruption too since exit code isn't reliable after a timeout.
        return !$this->stopped && $this->interruption === null && $this->process->isSuccessful();
    }

    /**
     * Throws an exception if the command was not successful.
     *
     * @return self This result, so calls can be chained.
     * @throws ShellException
     */
    public function throw(): self {
        if($this->failed()) throw new ShellException($this);
        return $this;
    }

    /**
     * Throws an exception if the command was not successful and the condition 
     * is true.  A successful command never throws.
     *
     * @param bool $condition Closure (ShellResult):  The condition, or a 
     * closure that receives this result and returns the condition.
     * @return self This result, so calls can be chained.
     * @throws ShellException
     */
    public function throwIf(bool|Closure $condition): self {
        if($this->successful()) return $this;
        if($condition instanceof Closure) $condition = $condition($this);
        return $condition ? $this->throw() : $this;
    }

    /**
     * Determines if the command was stopped because it exceeded its timeout or 
     * idle timeout.
     *
     * @return bool True if command timed out, otherwise false.
     */
    public function timedOut(): bool {
        return $this->interruption instanceof ProcessTimedOutException;
    }

    /**
     * The text a command stopped on when it timed out while the expect function 
     * was used.  This is likely a prompt that was not expected, or one that was 
     * asked again because the answer was rejected.
     *
     * @return string|null The text with redacted values masked, or null if there 
     * is none.
     */
    public function unansweredPrompt(): ?string {
        return $this->unansweredPrompt === null ? null : $this->mask($this->unansweredPrompt);
    }
}
