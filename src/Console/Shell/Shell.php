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
     * Undocumented function
     *
     * @param array $env
     * @return ShellProcess
     */
    public static function env(array $env): ShellProcess {
        return (new ShellProcess())->env($env);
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

    public static function path(string $cwd): ShellProcess {
        return (new ShellProcess())->path($cwd);
    }
    
    public static function run(array|string $command, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        return (new ShellProcess())->run($command, $outputCallback, $shouldLog);
    }

    public static function timeout(?float $seconds): ShellProcess {
        return (new ShellProcess())->timeout($seconds);
    }
}