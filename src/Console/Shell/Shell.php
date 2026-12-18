<?php
declare(strict_types=1);
namespace Console\Shell;
use Symfony\Component\Process\Process as SymfonyProcess;
use Core\Lib\Logging\Logger;
use Console\ConsoleLogger;
use Symfony\Component\Console\Command\Command;

class Shell {
    protected ?string $cwd = null;
    protected array $env = [];
    protected ?float $timeout = 60.0;
    protected mixed $input = null;

    public static function make(): self {
        return new self();
    }

    public function path(string $cwd): self
    {
        $this->cwd = $cwd;
        return $this;
    }

    public function timeout(?float $seconds): self
    {
        $this->timeout = $seconds;
        return $this;
    }

    public function env(array $env): self
    {
        $this->env = array_merge($this->env, $env);
        return $this;
    }

    public function input(mixed $input): self
    {
        $this->input = $input;
        return $this;
    }

    /**
     * Generates console output using the Console Logger.
     *
     * @param ShellResult $result The result of execution of the command.
     * @return void
     */
    public static function output(ShellResult $result): void {
        if($result->successful()) {
            ConsoleLogger::log($result->output(), Logger::NOTICE, ConsoleLogger::BG_BLACK);
        } else {
            console_error($result->errorOutput());
        }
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
     * Accepts either an array (safe, escaped) or a string (runs via shell).
     */
    public function run(array|string $command, ?callable $outputCallback = null): ShellResult
    {
        $output = "Command: " . $command;
        ConsoleLogger::log($output, Logger::NOTICE, ConsoleLogger::BG_BLACK);

        if($this->cwd) {
            $cwdOutput = "Run path: " . $this->cwd;
            ConsoleLogger::log($cwdOutput, Logger::NOTICE, ConsoleLogger::BG_BLACK);
        }
        $process = is_array($command)
            ? new SymfonyProcess($command, $this->cwd, $this->env, $this->input, $this->timeout)
            : SymfonyProcess::fromShellCommandline($command, $this->cwd, $this->env, $this->input, $this->timeout);

        $process->run($outputCallback);
        return new ShellResult($process);
    }
}