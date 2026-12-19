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
    public static function output(ShellResult $result, string $level = Logger::INFO): void {
        if($result->successful()) {
            ConsoleLogger::log($result->output(), $level);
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
     * Reports command inputs to the console.
     *
     * @param array|string $command
     * @return void
     */
    private function logArgs(array|string $command, string $level = Logger::INFO): void {
        $output = "Command: " ;
        if(is_array($command)) {
            $output .= json_encode($command);
        } else {
            $output .= $command;
        }
        
        if($this->cwd) {
            $output .= "\n   Run path: " . $this->cwd;
        }

        if(sizeof($this->env) > 0) {
            $output .= "\n   Env: " . json_encode($this->env);
        }

        $output .= "\n   Timeout: " . $this->timeout;
        ConsoleLogger::log($output, $level);
    }

    /**
     * Accepts either an array (safe, escaped) or a string (runs via shell).
     */
    public function run(array|string $command, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult
    {
        if($shouldLog) $this->logArgs($command);

        $process = is_array($command)
            ? new SymfonyProcess($command, $this->cwd, $this->env, $this->input, $this->timeout)
            : SymfonyProcess::fromShellCommandline($command, $this->cwd, $this->env, $this->input, $this->timeout);

        $process->run($outputCallback);
        return new ShellResult($process);
    }
}