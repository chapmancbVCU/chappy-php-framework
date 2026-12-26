<?php
declare(strict_types=1);
namespace Console\Shell;
use Closure;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Core\Lib\Logging\Logger;
use Console\ConsoleLogger;

class ShellProcess {
    /** Replaces redacted values in anything we log. */
    public const string MASK = '********';

    /** Shells where we know how to escape an array command. */
    private const array POSIX_SHELLS = ['sh', 'bash', 'dash', 'ksh', 'zsh'];

    protected ?string $cwd = null;
    protected array $env = [];
    protected array $expects = [];
    protected ?float $idleTimeout = null;
    protected mixed $input = null; 
    protected bool $interactive = false;
    protected bool $quiet = false;
    protected array $redacted = [];
    protected int $savePermissions = 0600;
    protected ?string $savePath = null;
    protected ?array $shellWrapper = null;
    protected ?float $timeout = 60.0;

    /**
     * Builds the environment for the command.  Symfony passes everything in 
     * $_ENV to the command, which includes values Dotenv loaded from .env.  We 
     * leave those out so secrets aren't shared and so a child, such as PHPUnit, 
     * can load its own settings from .env.testing.
     *
     * @return array Variables for the command.  A value of false removes it.
     */
    private function childEnv(): array {
        $fromDotenv = array_keys(array_diff_key($_ENV, getenv()));
        return $this->env + array_fill_keys($fromDotenv, false);
    }

    /**
     * Set environmental variables for the command.  Only the names are logged.  
     * Values from the .env file are not available to the command unless they are 
     * set here.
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

        return self::quote($command);
    }

    /**
     * Answers a prompt when it appears in the output.  Call it once for each 
     * prompt, including prompts that are repeated.  Each answer is only used 
     * once, and answers for prompts that never appear are ignored.  Requires 
     * Linux, and can't be used with input, interactive, or start.
     *
     * @param string $pattern Regular expression for the prompt.  Color codes are 
     * removed from output before it is checked.
     * @param string|Closure $answer The answer, or a closure that receives the text 
     * that matched and returns the answer.  Time spent in the closure does not 
     * count towards timeouts.
     * @param bool $secret True to mask the answer the same way as redact.
     * @return self
     * @throws InvalidArgumentException If the pattern is not valid.
     */
    public function expect(
        string $pattern, 
        #[\SensitiveParameter] string|Closure $answer, 
        bool $secret = false
    ): self {
        ShellPrompts::validatePattern($pattern);
        if($secret && is_string($answer)) $this->redact($answer);

        $this->expects[] = ['pattern' => $pattern, 'answer' => $answer, 'secret' => $secret];
        return $this;
    }

    /**
     * Allows command to run without a time limit.
     *
     * @return self
     */
    public function forever(): self {
        return $this->timeout(null);
    }

    /**
     * Sets how long the command can go without producing output before it is 
     * stopped.  Can't be used with interactive.
     *
     * @param float|null $seconds The idle timeout in seconds
     * @return self
     */
    public function idleTimeout(?float $seconds): self {
        $this->idleTimeout = $seconds;
        return $this;
    }

    /**
     * Connects command directly to the current terminal.  Output appears live 
     * with colors, the user can respond to prompts, and Ctrl+C reaches the 
     * command.  Output is not captured, so ShellResult::output is empty.
     *
     * @return self
     */
    public function interactive(): self {
        $this->interactive = true;
        return $this;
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
     * Starts a command without waiting for it to finish.  The command is stopped 
     * if the returned object is discarded or PHP exits.
     * 
     * @param array|string $command The command as a string or as an array.  Use 
     * an array for commands you plan to stop, since only the shell that runs a 
     * string command is stopped.
     * @param callable|null $outputCallback Callback function.  It is called while 
     * functions of the returned object are used.
     * @return RunningShell The command that is running.
     * @throws LogicException If interactive is used with an output callback or 
     * idle timeout, since both need to read the output.  Also if expect is used.
     */
    public function start(array|string $command, ?callable $outputCallback = null): RunningShell {
        if($this->expects !== []) {
            throw new LogicException("The expect function can only be used with run.");
        }
        if($this->savePath !== null) {
            throw new LogicException("The saveTo function can only be used with run and pipe.");
        }

        [$commandLine, $display] = $this->prepare($command, $outputCallback, true);

        $fake = ShellFake::active();
        if($fake !== null) {
            return $fake->start($this->toCall($command, $display, true), $this->redacted, $outputCallback);
        }

        $process = $this->createProcess($commandLine);
        $startedAt = hrtime(true);
        $process->start($outputCallback);
        return new RunningShell($process, $display, $this->redacted, $startedAt);
    }

    /**
     * Represents $result->successful() result as Command class constants 
     * Command::SUCCESS and Command::FAILURE.  Same as $result->status().
     *
     * @param ShellResult $result The result of execution of the command.
     * @return int Command::SUCCESS if true, otherwise Command::FAILURE.
     */
    public static function status(ShellResult $result): int {
        return $result->status();
    }

    /**
     * Creates the process with the options that were set.
     *
     * @param array|string $commandLine The command from the prepare function.
     * @return SymfonyProcess The process, which has not been started.
     */
    private function createProcess(array|string $commandLine): SymfonyProcess {
        $process = is_array($commandLine)
            ? new SymfonyProcess($commandLine, $this->cwd, $this->childEnv(), $this->input, $this->timeout)
            : SymfonyProcess::fromShellCommandline($commandLine, $this->cwd, $this->childEnv(), $this->input, $this->timeout);

        $process->setIdleTimeout($this->idleTimeout);
        if($this->interactive) $process->inheritStdio();
        return $process;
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
        if($this->idleTimeout !== null) {
            $output .= "\n   Idle timeout: " . $this->idleTimeout;
        }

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
     * Performs tasks that are the same for run and start.
     *
     * @param array|string $command The command as a string or as an array
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return array {array|string,string} The command to execute, and the command 
     * to display.
     * @throws LogicException If options can't be used together.
     */
    private function prepare(array|string $command, ?callable $outputCallback, bool $shouldLog): array {
        if($this->interactive && ($outputCallback !== null || $this->idleTimeout !== null)) {
            throw new LogicException("An interactive command can't have an output callback or idle timeout.");
        }

        if($this->expects !== [] && ($this->interactive || $this->input !== null)) {
            throw new LogicException("The expect function can't be used with input or interactive.");
        }

        if($shouldLog && !$this->quiet) $this->logArgs($command);

        $display = $this->displayCommand($command);
        if($this->shellWrapper !== null) {
            $commandString = is_array($command) ? $this->escapeForShell($command) : $command;
            $command = [...$this->shellWrapper, $commandString];
        }
        return [$command, $display];
    }

    /**
     * Sends the output of each command to the next one.  The result is only 
     * successful if every command is successful.  Its output is from the last 
     * command, its error output is from all of them, and its exit code is from the 
     * last command that failed.
     * 
     * @param array<int,array<int,mixed>> $commands The commands, each as an array.
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return ShellResult The results of the commands.
     * @throws InvalidArgumentException If there are no commands or one is not an 
     * array.
     * @throws LogicException If shell, expect, or interactive is used.
     */
    public function pipe(array $commands, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        foreach($commands as $command) {
            if(!is_array($command) || $command === []) {
                throw new InvalidArgumentException("Each command for the pipe function must be an array.");
            }
        }
        if($commands === []) {
            throw new InvalidArgumentException("The pipe function requires at least one command.");
        }
        return $this->runPipeline(array_values($commands), $outputCallback, $shouldLog);
    }

    /**
     * Turns off logging of command information.
     *
     * @return self
     */
    public function quiet(): self {
        $this->quiet = true;
        return $this;
    }

    /**
     * Quotes a command for POSIX shells.
     *
     * @internal
     * @param array $command The command as an array.
     * @return string The quoted command.
     */
    public static function quote(array $command): string {
        // Not escapeshellarg() because on Windows it doesn't use POSIX quoting.
        return implode(' ', array_map(
            fn(mixed $arg) => "'" . str_replace("'", "'\\''", (string)$arg) . "'",
            $command
        ));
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
     * @throws LogicException If interactive is used with an output callback or 
     * idle timeout, since both need to read the output.  Also if expect is used 
     * with input or interactive.
     */
    public function run(array|string $command, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        if($this->savePath !== null) return $this->runPipeline([$command], $outputCallback, $shouldLog);

        [$commandLine, $display] = $this->prepare($command, $outputCallback, $shouldLog);

        $fake = ShellFake::active();
        if($fake !== null) {
            return $fake->handle($this->toCall($command, $display), $this->redacted, $outputCallback);
        }

        $prompts = $this->expects === [] ? null : new ShellPrompts($this->expects);
        if($prompts !== null) $commandLine = ShellPrompts::commandLine($commandLine);

        $process = $this->createProcess($commandLine);
        $interruption = null;
        $start = hrtime(true);
        try {
            if($prompts === null) {
                $process->run($outputCallback);
            } else {
                $prompts->run($process, $this->idleTimeout, $outputCallback, $this->redact(...));
            }
        } catch(ProcessTimedOutException | ProcessSignaledException $e) {
            $interruption = $e;
        }

        $duration = (hrtime(true) - $start) / 1e9;
        $unanswered = $interruption instanceof ProcessTimedOutException ? $prompts?->unanswered() : null;
        return new ShellResult(
            $process, 
            $display, 
            $this->redacted, 
            $interruption, 
            $duration, 
            unansweredPrompt: $unanswered
        );
    }

    /**
     * Runs commands that are connected or have their output saved.
     *
     * @param array<int,array|string> $commands The commands.
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return ShellResult The results of the commands.
     * @throws LogicException If shell, expect, or interactive is used.
     */
    private function runPipeline(array $commands, ?callable $outputCallback, bool $shouldLog): ShellResult {
        if($this->shellWrapper !== null || $this->expects !== [] || $this->interactive) {
            throw new LogicException("The pipe and saveTo functions can't be used with shell, expect, or interactive.");
        }

        $display = implode(' | ', array_map($this->displayCommand(...), $commands));
        if($shouldLog && !$this->quiet) $this->logArgs($display);

        $path = $this->savePath;
        if($path !== null && !preg_match('/^(\/|[a-z]:)/i', $path)) {
            $path = ($this->cwd ?? getcwd()) . DIRECTORY_SEPARATOR . $path;
        }

        $fake = ShellFake::active();
        if($fake !== null) {
            $command = implode(' | ', array_map(
                fn(array|string $command) => is_array($command) ? implode(' ', $command) : $command, 
                $commands
            ));
            $call = $this->toCall($command, $display, false, count($commands) === 1 ? $commands[0] : $commands, $path);
            return $fake->handle($call, $this->redacted, $outputCallback);
        }

        $pipeline = new ShellPipeline($commands, $path, $this->savePermissions);
        try {
            $process = $this->createProcess($pipeline->commandLine());
            $interruption = null;
            $start = hrtime(true);
            try {
                $process->run($outputCallback);
            } catch(ProcessTimedOutException | ProcessSignaledException $e) {
                $interruption = $e;
            }

            $duration = (hrtime(true) - $start) / 1e9;
            $result = new ShellResult(
                $process, 
                $display, 
                $this->redacted, 
                $interruption, 
                $duration, 
                failures: count($commands) > 1 ? $pipeline->failures() : []
            );
            if($result->successful()) $pipeline->save();
            return $result;
        } finally {
            $pipeline->cleanUp();
        }
    }

    /**
     * Saves output to a file instead of capturing it.  This works for output of 
     * any size since it is never loaded into PHP.  The file is only created or 
     * replaced if the command is successful.  Can't be used with start, shell, 
     * expect, or interactive.
     *
     * @param string $path The file.  Its directory must exist.  A relative path is 
     * based on the working directory of the command.
     * @param int $permissions The permissions for the file.  By default, only the 
     * user that ran the command can read it.
     * @return self
     */
    public function saveTo(string $path, int $permissions = 0600): self {
        $this->savePath = $path;
        $this->savePermissions = $permissions;
        return $this;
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

    /**
     * Describes the command for Shell::fake.
     *
     * @param array|string $command The command as a string or as an array
     * @param string $display The command with redacted values masked.
     * @param bool $started True if the start function was used.
     * @param array|string|null $rawCommand The command as it was provided, if it 
     * is different.
     * @param string|null $savePath The file for the output.
     * @return ShellCall The description of the command.
     */
    private function toCall(
        array|string $command, 
        string $display, 
        bool $started = false, 
        array|string|null $rawCommand = null, 
        ?string $savePath = null
    ): ShellCall {
        return new ShellCall(
            is_array($command) ? implode(' ', $command) : $command,
            $rawCommand ?? $command,
            $display,
            $this->cwd,
            $this->env,
            $this->input,
            $this->timeout,
            $this->idleTimeout,
            $this->interactive,
            $this->shellWrapper,
            $started,
            $this->expects,
            $savePath
        );
    }
}