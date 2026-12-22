<?php
declare(strict_types=1);
namespace Console\Shell;

/**
 * The outcome a faked command should have.
 */
readonly class ShellResponse {
    /**
     * Constructor
     *
     * @param string $output Text for STDOUT.
     * @param string $errorOutput Text for STDERR.
     * @param int $exitCode The exit code.
     * @param bool $timedOut True if command should be reported as timed out.
     */
    public function __construct(
        public string $output = '',
        public string $errorOutput = '',
        public int $exitCode = 0,
        public bool $timedOut = false
    ) {}
}
