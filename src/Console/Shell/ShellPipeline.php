<?php
declare(strict_types=1);
namespace Console\Shell;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Connects commands and saves their output to a file.  Bash moves the data, so 
 * it is never loaded into PHP.  Used by ShellProcess::pipe and 
 * ShellProcess::saveTo.
 *
 * @internal
 */
final class ShellPipeline {
    /**
     * Runs the commands from $1 in the background so they can be stopped as a 
     * group.  $2 is where to report the exit code of each command.  $3 is the 
     * file for output, which is optional.
     */
    private const string SCRIPT = <<<'BASH'
        set -m
        stop() { trap '' TERM INT HUP; exec 2>/dev/null; kill %1; wait; [ -n "$3" ] && rm -f -- "$3"; rm -f -- "$2"; exit 143; }
        trap 'stop "$@"' TERM INT HUP
        [ -n "$3" ] && exec 4>"$3" || exec 4>&1
        exec 3<&0
        { set +m; eval "$1"$'\n''codes=("${PIPESTATUS[@]}")' || exit; printf '%s ' "${codes[@]}" >"$2"
          for code in "${codes[@]}"; do [ "$code" -ne 0 ] && status=$code; done; exit "${status:-0}"; } <&3 >&4 3<&- 4>&- &
        exec 3<&- 4>&-
        wait $! 2>/dev/null
        BASH;

    /** Where bash reports the exit code of each command. */
    private string $statusFile;

    /** Holds the output until every command is successful. */
    private ?string $partFile = null;

    /**
     * Constructor
     *
     * @param array<int,array|string> $commands The commands.
     * @param string|null $path Absolute path to the file for the output, or null 
     * to capture it.
     * @param int $permissions The permissions for the file.
     * @throws InvalidArgumentException If the file can't be created.
     * @throws RuntimeException If bash is not available.
     */
    public function __construct(
        private readonly array $commands, 
        private readonly ?string $path, 
        private readonly int $permissions
    ) {
        if((new ExecutableFinder())->find('bash') === null) {
            throw new RuntimeException("The pipe and saveTo functions require bash.");
        }

        if($path !== null) {
            if(is_dir($path) || !is_dir(dirname($path)) || !is_writable(dirname($path))) {
                throw new InvalidArgumentException("Output can't be saved to '{$path}'.");
            }

            // Same directory as the final file so that renaming it is instant.
            $this->partFile = $path . '.' . bin2hex(random_bytes(6)) . '.part';
            touch($this->partFile);
            chmod($this->partFile, 0600);
        }
        $this->statusFile = (string)tempnam(sys_get_temp_dir(), 'chappy_pipe');
    }

    /**
     * The command that runs the pipeline.
     *
     * @return array<int,string> The command.
     */
    public function commandLine(): array {
        $parts = array_map(
            fn(array|string $command) => is_array($command) ? ShellProcess::quote($command) : "{ {$command}\n}", 
            $this->commands
        );
        return ['bash', '-c', self::SCRIPT, 'bash', implode(' | ', $parts), $this->statusFile, $this->partFile ?? ''];
    }

    /**
     * Removes temporary files.
     *
     * @return void
     */
    public function cleanUp(): void {
        foreach([$this->statusFile, $this->partFile] as $file) {
            if($file !== null && file_exists($file)) unlink($file);
        }
    }

    /**
     * Describes the commands that failed.
     *
     * @return array<int,string> Name and exit code for each command that failed.
     */
    public function failures(): array {
        $codes = array_filter(explode(' ', (string)@file_get_contents($this->statusFile)), 'strlen');
        if(count($codes) !== count($this->commands)) return [];

        $failures = [];
        foreach($codes as $index => $code) {
            $command = $this->commands[$index];
            if($code === '0' || !is_array($command)) continue;
            $failures[] = basename((string)reset($command)) . " (exit code {$code})";
        }
        return $failures;
    }

    /**
     * Moves the output to its final location, replacing any existing file.
     *
     * @return void
     * @throws RuntimeException If the file can't be moved.
     */
    public function save(): void {
        if($this->partFile === null) return;
        chmod($this->partFile, $this->permissions);
        if(!rename($this->partFile, (string)$this->path)) {
            throw new RuntimeException("Output could not be saved to '{$this->path}'.");
        }
    }
}
