<?php
declare(strict_types=1);
namespace Console\Shell;

use Console\ConsoleLogger;
use Core\Lib\Logging\Logger;

class Shell {
    public static function run(array|string $command, ?callable $outputCallback = null): ShellResult
    {
        return (new Process())->run($command, $outputCallback);
    }

    public static function path(string $cwd): Process
    {
        return (new Process())->path($cwd);
    }

    public static function timeout(?float $seconds): Process
    {
        return (new Process())->timeout($seconds);
    }

    public static function env(array $env): Process
    {
        return (new Process())->env($env);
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
}