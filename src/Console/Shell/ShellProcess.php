<?php
declare(strict_types=1);
namespace Console\Shell;
use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Core\Lib\Logging\Logger;
use Console\ConsoleLogger;
use Symfony\Component\Console\Command\Command;

class ShellProcess {
    /** Replaces redacted values in anything we log. */
    public const string MASK = '********';

    /** Shells where we know how to escape an array command. */
    private const array POSIX_SHELLS = ['sh', 'bash', 'dash', 'ksh', 'zsh'];

    protected ?string $cwd = null;
    protected array $env = [];
    protected mixed $input = null; 
    protected array $redacted = [];
    protected ?array $shellWrapper = null;
    protected ?float $timeout = 60.0;

    /**
     * Set environmental variables for the command.  Only the names are logged.
     *
     * @param array $env Associative array of environmental variables.
     * @return self
     */
    public function env(array $env): self {
        $this->env = array_merge($this->env, $env);
        return $this;
    }

    /**
     * Escapes an array command so it can be passed as a single string to the 
     * shell set with the shell function.
     *
     * @param array $command The command as an array.
     * @return string The escaped command.
     * @throws InvalidArgumentException If we can't escape for the shell.
     */
    private function escapeForShell(array $command): string {
        $names = array_map(
            fn(string $part) => preg_replace('/\.exe$/', '', strtolower(basename(str_replace('\\', '/', $part)))),
            $this->shellWrapper
        );

        if(array_intersect($names, self::POSIX_SHELLS) === []) {
            throw new InvalidArgumentException(
                "Array commands can only be escaped for these shells: " . implode(', ', self::POSIX_SHELLS) 
                . ". Use a string command with '" . implode(' ', $this->shellWrapper) . "'."
            );
        }

        // Not escapeshellarg() because on Windows it doesn't use POSIX quoting.
        return implode(' ', array_map(
            fn(mixed $arg) => "'" . str_replace("'", "'\\''", (string)$arg) . "'",
            $command
        ));
    }

    /**
     * Set the standard input (STDIN) to be passed to the process when it runs.
     *
     * Accepts a raw string, a stream resource, a Traversable yielding strings,
     * or null for no input.
     *
     * @param  resource|string|int|float|bool|\Traversable<mixed,string>|null  $input
     * @return self
     */
    public function input(mixed $input): self {
        $this->input = $input;
        return $this;
    }

    /**
     * Returns new instance of this class.
     *
     * @return self
     */
    public static function make(): self {
        return new self();
    }

    /**
     * Specify a custom shell executable and its execution flags for running the command.
     *
     * When set, the command is passed directly to the specified shell binary instead of
     * the operating system's default shell (/bin/sh on Unix or cmd.exe on Windows).
     * Array commands are escaped for sh, bash, dash, ksh, and zsh.  Other shells 
     * only accept string commands.
     *
     * @param  array<int,string>  $shellWrapper  The shell binary and arguments 
     * (e.g., ['bash', '-c'] or ['powershell', '-NoProfile', '-Command']).
     * @return self
     */
    public function shell(array $shellWrapper): self {
        $this->shellWrapper = $shellWrapper;
        return $this;
    }

    /**
     * Represents $result->successful() result as Command class constants 
     * Command::SUCCESS and Command::FAILURE.
     *
     * @param ShellResult $result The result of execution of the command.
     * @return int Command::SUCCESS if true, otherwise Command::FAILURE.
     */
    public static function status(ShellResult $result): int {
        return $result->successful() ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Formats command for display with redacted values masked.
     *
     * @param array|string $command The command as a string or as an array
     * @return string The command to display.
     */
    private function displayCommand(array|string $command): string {
        if(is_string($command)) return $this->mask($command);

        // Mask before encoding since json_encode changes quotes and slashes.
        $masked = array_map(fn(mixed $arg) => $this->mask((string)$arg), $command);
        return (string)json_encode($masked, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Reports command inputs to the console.
     *
     * @param array|string $command The command as a string or as an array
     * @return void
     */
    private function logArgs(array|string $command, string $level = Logger::INFO): void {
        $output = "Command: " . $this->displayCommand($command);

        if($this->cwd) {
            $output .= "\n   Run path: " . $this->cwd;
        }

        if(sizeof($this->env) > 0) {
            $output .= "\n   Env: " . implode(', ', array_keys($this->env));
        }

        $output .= "\n   Timeout: " . ($this->timeout ?? 'none');
        ConsoleLogger::log($this->mask($output), $level);
    }

    /**
     * Masks redacted values found in a string.
     *
     * @param string $text The text to mask.
     * @return string The text with redacted values replaced.
     */
    private function mask(string $text): string {
        return str_replace($this->redacted, self::MASK, $text);
    }

    /**
     * Set current working directory for command
     *
     * @param string $cwd The path to the current working directory
     * @return self
     */
    public function path(string $cwd): self {
        $this->cwd = $cwd;
        return $this;
    }

    /**
     * Mask values, such as passwords and tokens, wherever they appear in 
     * logged commands, Shell::output, and exception messages.  The command 
     * itself and the raw output from ShellResult are not changed.
     *
     * @param string ...$values The values to mask.
     * @return self
     */
    public function redact(#[\SensitiveParameter] string ...$values): self {
        $values = array_filter($values, fn(string $value) => $value !== '');
        $this->redacted = array_values(array_unique([...$this->redacted, ...array_values($values)]));

        // Longest first so a value containing another is fully masked.
        usort($this->redacted, fn(string $a, string $b) => strlen($b) <=> strlen($a));
        return $this;
    }

    /**
     * Accepts either an array (safe, escaped) or a string (runs via shell).
     * 
     * Commands that fail, time out, or are stopped by a signal return a failed 
     * result.  Use ShellResult::throw or ShellResult::throwIf for exceptions.  
     * Mistakes such as a path that does not exist still throw here.
     * 
     * @param array|string $command The command as a string or as an array
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return ShellResult The results of the command.
     */
    public function run(array|string $command, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        if($shouldLog) $this->logArgs($command);

        $display = $this->displayCommand($command);
        if ($this->shellWrapper !== null) {
            $commandString = is_array($command) ? $this->escapeForShell($command) : $command;
            $command = [...$this->shellWrapper, $commandString];
        }

        $process = is_array($command)
            ? new SymfonyProcess($command, $this->cwd, $this->env, $this->input, $this->timeout)
            : SymfonyProcess::fromShellCommandline($command, $this->cwd, $this->env, $this->input, $this->timeout);

        $interruption = null;
        try {
            $process->run($outputCallback);
        } catch(ProcessTimedOutException | ProcessSignaledException $e) {
            $interruption = $e;
        }

        return new ShellResult($process, $display, $this->redacted, $interruption);
    }

    /**
     * Sets timeout in seconds.
     *
     * @param float|null $seconds The timeout in seconds
     * @return self
     */
    public function timeout(?float $seconds): self {
        $this->timeout = $seconds;
        return $this;
    }
}