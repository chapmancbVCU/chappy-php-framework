<?php
declare(strict_types=1);
namespace Console\Shell;

/**
 * Describes a command that was run while Shell::fake was active.
 */
readonly class ShellCall {
    /**
     * Constructor
     *
     * @param string $command The command as text.  Arrays are joined with spaces, 
     * and commands for the pipe function are joined with ' | '.
     * @param array|string $rawCommand The command exactly as it was provided.
     * @param string $display The command with redacted values masked.
     * @param string|null $path The working directory.
     * @param array $env Variables set with the env function.
     * @param mixed $input The standard input.
     * @param float|null $timeout The timeout in seconds.
     * @param float|null $idleTimeout The idle timeout in seconds.
     * @param bool $interactive True if command uses the current terminal.
     * @param array|null $shell The custom shell and its arguments.
     * @param bool $started True if the start function was used instead of run.
     * @param array<int,array> $expects {pattern: string, answer: string|\Closure, secret: bool}> 
     * Prompts and answers set with the expect function.
     * @param string|null $savePath The file set with the saveTo function.
     */
    public function __construct(
        public string $command,
        public array|string $rawCommand,
        public string $display,
        public ?string $path = null,
        public array $env = [],
        public mixed $input = null,
        public ?float $timeout = null,
        public ?float $idleTimeout = null,
        public bool $interactive = false,
        public ?array $shell = null,
        public bool $started = false,
        public array $expects = [],
        public ?string $savePath = null
    ) {}

    /**
     * Determines if the command matches a pattern.
     *
     * @param string $pattern The command, where * matches any text.
     * @return bool True if the entire command matches, otherwise false.
     */
    public function matches(string $pattern): bool {
        $regex = str_replace('\*', '.*', preg_quote($pattern, '/'));
        return preg_match('/\A' . $regex . '\z/s', $this->command) === 1;
    }
}
