<?php
declare(strict_types=1);
namespace Console\Shell;
use Symfony\Component\Process\Process as SymfonyProcess;
use Core\Lib\Logging\Logger;
use Console\ConsoleLogger;
use Symfony\Component\Console\Command\Command;

class ShellProcess {
    protected ?string $cwd = null;
    protected array $env = [];
    protected mixed $input = null; 
    protected ?array $shellWrapper = null;
    protected ?float $timeout = 60.0;

    /**
     * Set an environmental variable for the command.
     *
     * @param array $env A single element array containing the environmental variable.
     * @return self
     */
    public function env(array $env): self {
        $this->env = array_merge($this->env, $env);
        return $this;
    }

    /**
     * Set the standard input (STDIN) to be passed to the process when it runs.
     *
     * Accepts a raw string, a stream resource, a Traversable yielding strings,
     * or null for no input.
     *
     * @param  resource|string|int|float|bool|\Traversable<mixed,string>|null  $input
     * @return self
     */
    public function input(mixed $input): self {
        $this->input = $input;
        return $this;
    }

    /**
     * Returns new instance of this class.
     *
     * @return self
     */
    public static function make(): self {
        return new self();
    }

    /**
     * Specify a custom shell executable and its execution flags for running the command.
     *
     * When set, the command is passed directly to the specified shell binary instead of
     * the operating system's default shell (/bin/sh on Unix or cmd.exe on Windows).
     *
     * @param  array<int,string>  $shellWrapper  The shell binary and arguments 
     * (e.g., ['bash', '-c'] or ['powershell', '-NoProfile', '-Command']).
     * @return self
     */
    public function shell(array $shellWrapper): self {
        $this->shellWrapper = $shellWrapper;
        return $this;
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
     * @param array|string $command The command as a string or as an array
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
     * Set current working directory for command
     *
     * @param string $cwd The path to the current working directory
     * @return self
     */
    public function path(string $cwd): self {
        $this->cwd = $cwd;
        return $this;
    }

    /**
     * Accepts either an array (safe, escaped) or a string (runs via shell).
     * 
     * @param array|string $command The command as a string or as an array
     * @param callable|null $outputCallback Callback function
     * @param bool $shouldLog Flag that determines if command information is logged
     * @return ShellResult The results of the command.
     */
    public function run(array|string $command, ?callable $outputCallback = null, bool $shouldLog = true): ShellResult {
        if($shouldLog) $this->logArgs($command);

        if ($this->shellWrapper !== null) {
            $commandString = is_array($command) ? implode(' ', $command) : $command;
            $command = [...$this->shellWrapper, $commandString];
        }

        $process = is_array($command)
            ? new SymfonyProcess($command, $this->cwd, $this->env, $this->input, $this->timeout)
            : SymfonyProcess::fromShellCommandline($command, $this->cwd, $this->env, $this->input, $this->timeout);

        $process->run($outputCallback);
        return new ShellResult($process);
    }

    /**
     * Sets timeout in seconds.
     *
     * @param float|null $seconds The timeout in seconds
     * @return self
     */
    public function timeout(?float $seconds): self
    {
        $this->timeout = $seconds;
        return $this;
    }
}