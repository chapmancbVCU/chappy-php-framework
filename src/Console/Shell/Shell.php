<?php
declare(strict_types=1);
namespace Console\Shell;
use Symfony\Component\Process\Process as SymfonyProcess;

class Shell {
    protected ?string $cwd = null;
    protected array $env = [];
    protected ?float $timeout = 60.0;
    protected mixed $input = null;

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
        $process = is_array($command)
            ? new SymfonyProcess($command, $this->cwd, $this->env, $this->input, $this->timeout)
            : SymfonyProcess::fromShellCommandline($command, $this->cwd, $this->env, $this->input, $this->timeout);

        $process->run($outputCallback);

        return new ShellResult($process);
    }
}