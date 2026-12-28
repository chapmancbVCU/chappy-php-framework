<?php
declare(strict_types=1);
namespace Console\Shell;

use Console\ConsoleLogger;
use Closure;
use Core\Lib\Logging\Logger;
use LogicException;

/**
 * A facade class that creates a fresh Process instance.
 */
class Shell {
    /**
     * Retrieves the active fake for use by assertions.
     *
     * @return ShellFake The active fake.
     * @throws LogicException If commands are not being faked.
     */
    private static function activeFake(): ShellFake {
        return ShellFake::active() 
            ?? throw new LogicException('Call Shell::fake before using Shell assertions.');
    }

    /**
     * Asserts that no commands were run.  Requires Shell::fake.
     *
     * @return void
     */
    public static function assertNothingRan(): void {
        self::activeFake()->assertNothingRan();
    }

    /**
     * Asserts that a command was not run.  Requires Shell::fake.
     *
     * @param string|Closure $expected The command, where * matches any text, or a 
     * closure that receives a ShellCall and returns true for a match.
     * @return void
     */
    public static function assertNotRan(string|Closure $expected): void {
        self::activeFake()->assertNotRan($expected);
    }

    /**
     * Asserts that a command was run at least once.  Requires Shell::fake.
     *
     * @param string|Closure $expected The command, where * matches any text, or a 
     * closure that receives a ShellCall and returns true for a match.
     * @return void
     */
    public static function assertRan(string|Closure $expected): void {
        self::activeFake()->assertRan($expected);
    }

    /**
     * Asserts how many times a command was run.  Requires Shell::fake.
     *
     * @param string|Closure $expected The command, where * matches any text, or a 
     * closure that receives a ShellCall and returns true for a match.
     * @param int $times The expected number of times.
     * @return void
     */
    public static function assertRanTimes(string|Closure $expected, int $times): void {
        self::activeFake()->assertRanTimes($expected, $times);
    }

    /**
     * Set environmental variables for the command.  Only the names are logged.  
     * Values from the .env file are not available to the command unless they are 
     * set here.
     *
     * @param array $env Associative array of environmental variables.
     * @return ShellProcess
     */
    public static function env(array $env): ShellProcess {
        return (new ShellProcess())->env($env);
    }

    /**
     * Answers a prompt when it appears in the output.  Call it once for each 
     * prompt.  Requires Linux, and can't be used with input, interactive, or start.
     *
     * @param string $pattern Regular expression for the prompt.
     * @param string|Closure $answer The answer, or a closure that receives the text 
     * that matched and returns the answer.
     * @param bool $secret True to mask the answer the same way as redact.
     * @return ShellProcess
     */
    public static function expect(
        string $pattern, 
        #[\SensitiveParameter] string|Closure $answer, 
        bool $secret = false
    ): ShellProcess {
        return (new ShellProcess())->expect($pattern, $answer, $secret);
    }

    /**
     * Replaces real commands with canned responses for tests.  A command that 
     * does not match any pattern throws an exception and is not run.  Use 
     * Shell::restore when finished.
     *
     * @param array<string,ShellResponse|string|int|Closure> $responses Responses 
     * keyed by command, where * matches any text.  The first match is used.  A 
     * string is the output, an integer is the exit code, and a closure receives 
     * a ShellCall and returns any of the other types.
     * @return void
     */
    public static function fake(array $responses = []): void {
        ShellFake::activate($responses);
    }

    /**
     * Allows command to run without a time limit.
     *
     * @return ShellProcess
     */
    public static function forever(): ShellProcess {
        return (new ShellProcess())->forever();
    }

    /**
     * Sets how long the command can go without producing output before it is 
     * stopped.  Can't be used with interactive.
     *
     * @param float|null $seconds The idle timeout in seconds
     * @return ShellProcess
     */
    public static function idleTimeout(?float $seconds): ShellProcess {
        return (new ShellProcess())->idleTimeout($seconds);
    }

    /**
     * Begin building a process with standard input (STDIN) pre-configured.
     *
     * @param  resource|string|int|float|bool|\Traversable<mixed, string>|null  $input
     * @return ShellProcess
     */
    public static function input(mixed $input): ShellProcess {
        return (new ShellProcess())->input($input);
    }

    /**
     * Connects command directly to the current terminal.  Output appears live 
     * and is not captured.
     *
     * @return ShellProcess
     */
    public static function interactive(): ShellProcess {
        return (new ShellProcess())->interactive();
    }

    /**
     * Returns a new instance of ShellProcess.
     *
     * @return ShellProcess
     */
    public static function make(): ShellProcess {
        return ShellProcess::make();
    }

    /**
     * Shows the output of a command in the console.  Failures include the reason 
     * along with anything written to STDOUT and STDERR.
     *
     * Without a level, output is always shown, even when the LOGGING setting 
     * would filter it out.  When a level is provided successful output is 
     * filtered based on the LOGGING setting.
     *
     * @param ShellResult $result The result of execution of the command.
     * @param string|null $level The severity level for successful output.
     * @return void
     */
    public static function output(ShellResult $result, ?string $level = null): void {
        if($result->failed()) {
            $message = $result->failureMessage(null);
            if(Logger::shouldLog(Logger::ERROR)) {
                console_error($message);
            } else {
                fwrite(STDERR, $message . PHP_EOL);
            }
            return;
        }

        foreach([$result->output(), $result->errorOutput()] as $text) {
            $text = $result->mask(rtrim($text));
            if($text === '') continue;

            if($level !== null || Logger::shouldLog(Logger::INFO)) {
                ConsoleLogger::log($text, $level ?? Logger::INFO);
            } else {
                fwrite(STDOUT, $text . PHP_EOL);
            }
        }
    }

    /**
     * Set current working directory for command
     *
     * @param string $cwd The path to the current working directory
     * @return ShellProcess
     */
    public static function path(string $cwd): ShellProcess {
        return (new ShellProcess())->path($cwd);
    }
    
    /**
     * Sends the output of each command to the next one.  The result is only 
     * successful if every command is successful.
     * 
     * @param array<int,array<int,mixed>> $commands The commands, each as an array.
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return ShellResult The results of the commands.
     */
    public static function pipe(array $commands, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        return (new ShellProcess())->pipe($commands, $outputCallback, $shouldLog);
    }

    /**
     * Turns off logging of command information.
     *
     * @return ShellProcess
     */
    public static function quiet(): ShellProcess {
        return (new ShellProcess())->quiet();
    }

    /**
     * Mask values, such as passwords and tokens, wherever they appear in 
     * logged commands, Shell::output, and exception messages.
     *
     * @param string ...$values The values to mask.
     * @return ShellProcess
     */
    public static function redact(#[\SensitiveParameter] string ...$values): ShellProcess {
        return (new ShellProcess())->redact(...$values);
    }

    /**
     * Creates a response for Shell::fake.
     *
     * @param string $output Text for STDOUT.
     * @param string $errorOutput Text for STDERR.
     * @param int $exitCode The exit code.
     * @param bool $timedOut True if command should be reported as timed out.
     * @param int $runningChecks How many times RunningShell::running returns true 
     * before the command is finished.  Only used by the start function.
     * @return ShellResponse The response.
     */
    public static function response(
        string $output = '', 
        string $errorOutput = '', 
        int $exitCode = 0, 
        bool $timedOut = false,
        int $runningChecks = 0
    ): ShellResponse {
        return new ShellResponse($output, $errorOutput, $exitCode, $timedOut, $runningChecks);
    }

    /**
     * Stops faking commands so real commands are run again.
     *
     * @return void
     */
    public static function restore(): void {
        ShellFake::deactivate();
    }

    /**
     * Accepts either an array (safe, escaped) or a string (runs via shell).
     * 
     * @param array|string $command The command as a string or as an array
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return ShellResult The results of the command.
     */
    public static function run(array|string $command, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        return (new ShellProcess())->run($command, $outputCallback, $shouldLog);
    }

    /**
     * Saves output to a file instead of capturing it.  The file is only created 
     * or replaced if the command is successful.
     *
     * @param string $path The file.  Its directory must exist.
     * @param int $permissions The permissions for the file.
     * @return ShellProcess
     */
    public static function saveTo(string $path, int $permissions = 0600): ShellProcess {
        return (new ShellProcess())->saveTo($path, $permissions);
    }

    /**
     * Adds a flag to the array of arguments for the run function.  One character 
     * becomes a short flag (l becomes -l) and anything longer becomes a long flag 
     * (all becomes --all).  A value that already starts with a dash is not 
     * changed, so use that for combined flags such as -la.
     *
     * @param array $args The array of arguments for the run function.
     * @param string $value The flag to add.  An empty value is ignored.
     * @return array The arguments with the flag added to the end.
     */
    public static function setFlags(array $args, string $value): array {
        if($value === '') return $args;
        if(!str_starts_with($value, '-')) {
            $value = (strlen($value) === 1 ? '-' : '--') . $value;
        }
        return [...$args, $value];
    }

    /**
     * Wrapper for specifying a custom shell executable and its execution flags for running the command.
     *
     * When set, the command is passed directly to the specified shell binary instead of
     * the operating system's default shell (/bin/sh on Unix or cmd.exe on Windows).
     * Array commands are escaped for sh, bash, dash, ksh, and zsh.  Other shells 
     * only accept string commands.
     *
     * @param  array<int,string>  $shellWrapper  The shell binary and arguments 
     * (e.g., ['bash', '-c'] or ['powershell', '-NoProfile', '-Command']).
     * @return ShellProcess
     */
    public static function shell(array $shellWrapper): ShellProcess {
        return (new ShellProcess())->shell($shellWrapper);
    }

    /**
     * Starts a command without waiting for it to finish.  The command is stopped 
     * if the returned object is discarded or PHP exits.
     * 
     * @param array|string $command The command as a string or as an array.  Use 
     * an array for commands you plan to stop.
     * @param callable|null $outputCallback Callback function
     * @return RunningShell The command that is running.
     */
    public static function start(array|string $command, ?callable $outputCallback = null): RunningShell {
        return (new ShellProcess())->start($command, $outputCallback);
    }

    /**
     * Sets timeout in seconds.
     *
     * @param float|null $seconds The timeout in seconds
     * @return ShellProcess
     */
    public static function timeout(?float $seconds): ShellProcess {
        return (new ShellProcess())->timeout($seconds);
    }
}