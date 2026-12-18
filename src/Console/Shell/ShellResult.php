<?php
declare(strict_types=1);
namespace Console\Shell;

use Symfony\Component\Process\Process as SymfonyProcess;

readonly class ShellResult
{
    public function __construct(
        protected SymfonyProcess $process
    ) {}

    public function successful(): bool {
        return $this->process->isSuccessful();
    }

    public function failed(): bool {
        return !$this->successful();
    }

    public function output(): string {
        return $this->process->getOutput();
    }

    public function errorOutput(): string {
        return $this->process->getErrorOutput();
    }

    public function exitCode(): ?int {
        return $this->process->getExitCode();
    }
}