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
            $message = $result->failureMessage();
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
     * Sets timeout in seconds.
     *
     * @param float|null $seconds The timeout in seconds
     * @return ShellProcess
     */
    public static function timeout(?float $seconds): ShellProcess {
        return (new ShellProcess())->timeout($seconds);
    }
}