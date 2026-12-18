<?php
declare(strict_types=1);
namespace Console\Shell;

readonly class ShellResult {
    public function __construct(
        public int $exitCode,
        public string $output,
        public string $errorOutput
    ) {}

    public function success(): bool {
        return $this->exitCode === 0;
    }

    public function fail(): bool {
        return !$this->success();
    }
}