<?php
declare(strict_types=1);
namespace Console\Shell;

use Console\ConsoleLogger;
use Core\Lib\Logging\Logger;

/**
 * A facade class that creates a fresh Process instance.
 */
class Shell {
    /**
     * Set an environmental variable for the command.
     *
     * @param array $env A single element array containing the environmental variable.
     * @return ShellProcess
     */
    public static function env(array $env): ShellProcess {
        return (new ShellProcess())->env($env);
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
     * Generates console output using the Console Logger.
     *
     * @param ShellResult $result The result of execution of the command.
     * @return void
     */
    public static function output(ShellResult $result, string $level = Logger::INFO): void {
        if($result->successful()) {
            ConsoleLogger::log($result->output(), $level);
        } else {
            console_error($result->errorOutput());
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
     * Wrapper for specifying a custom shell executable and its execution flags for running the command.
     *
     * When set, the command is passed directly to the specified shell binary instead of
     * the operating system's default shell (/bin/sh on Unix or cmd.exe on Windows).
     *
     * @param  array<int,string>  $shellWrapper  The shell binary and arguments 
     * (e.g., ['bash', '-c'] or ['powershell', '-NoProfile', '-Command']).
     * @return ShellProcess
     */
    public static function shell(array $shellWrapper): ShellProcess {
        return (new ShellProcess())->shell($shellWrapper);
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