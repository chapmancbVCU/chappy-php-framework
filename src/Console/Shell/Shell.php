<?php
declare(strict_types=1);
namespace Console\Shell;
use Symfony\Component\Process\Process as SymfonyProcess;
use Core\Lib\Logging\Logger;
use Console\ConsoleLogger;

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

        $result = new ShellResult($process);
        ConsoleLogger::log($result->output(), Logger::NOTICE, ConsoleLogger::BG_BLACK);
        return $result;
    }
}