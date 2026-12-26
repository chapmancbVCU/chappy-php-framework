<?php
declare(strict_types=1);
namespace Console\Shell;

use Closure;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Answers the prompts of a command.  Used by ShellProcess::expect.
 *
 * @internal
 */
final class ShellPrompts {
    /** Amount of unanswered output, in bytes, to search for a prompt. */
    private const int BUFFER_SIZE = 16384;

    /** Color, cursor, and window title codes, which would get in the way of a match. */
    private const string TERMINAL_CODES = '/\e\[[0-?]*[ -\/]*[@-~]|\e\][^\a\e]*(?:\a|\e\\\\)|\e[78=>]/';

    /** Output received since the last answer. */
    private string $buffer = '';

    /** Sends answers to the command. */
    private readonly InputStream $input;

    /** True when the idle timeout is off until the command responds to an answer. */
    private bool $idlePaused = false;

    /**
     * Constructor
     *
     * @param array<int,array> $rules {pattern: string, answer: string|Closure, secret: bool}>
     * Prompts to answer.  Each one is used once.
     */
    public function __construct(private array $rules) {
        $this->input = new InputStream();
    }

    /**
     * Answers the next prompt if it has been received.
     *
     * @param SymfonyProcess $process The command that is running.
     * @param float|null $idleTimeout The idle timeout in seconds.
     * @param callable $redact Receives answers that should be masked.
     * @return void
     */
    private function answer(SymfonyProcess $process, ?float $idleTimeout, callable $redact): void {
        $text = $this->text();
        $found = null;
        foreach($this->rules as $index => $rule) {
            if(preg_match($rule['pattern'], $text, $match, PREG_OFFSET_CAPTURE) !== 1) continue;

            // Use the prompt that was shown first, not the rule added first.
            [$prompt, $offset] = $match[0];
            if($found === null || $offset < $found['offset']) {
                $found = ['index' => $index, 'offset' => $offset, 'prompt' => $prompt];
            }
        }
        if($found === null) return;

        $rule = $this->rules[$found['index']];
        unset($this->rules[$found['index']]);
        $this->buffer = substr($text, $found['offset'] + strlen($found['prompt']));

        $answer = $rule['answer'];
        if($answer instanceof Closure) {
            $start = hrtime(true);
            $answer = (string)$answer($found['prompt']);

            // The closure may wait for a person, so don't count that time.
            $timeout = $process->getTimeout();
            if($timeout !== null) $process->setTimeout($timeout + (hrtime(true) - $start) / 1e9);
            if($idleTimeout !== null) {
                $process->setIdleTimeout(null);
                $this->idlePaused = true;
            }
        }

        if($rule['secret']) $redact($answer);
        $this->input->write($answer . "\n");
    }

    /**
     * Wraps a command so it has its own terminal.  Programs such as ssh and sudo 
     * read passwords from the terminal instead of STDIN.  Echo is turned off so 
     * that answers don't become part of the output.
     *
     * PHP leaks its side of the terminal to the command, which would keep the 
     * terminal open and the command running after PHP is stopped.  Bash closes 
     * it because sh may not support file descriptors above 9.
     *
     * @param array|string $commandLine The command.
     * @return array The command to execute.
     * @throws RuntimeException If the system can't provide a terminal.
     */
    public static function commandLine(array|string $commandLine): array {
        if(!self::isSupported()) {
            throw new RuntimeException(
                "The expect function requires Linux with bash, setsid, and pseudo-terminals."
            );
        }

        $closeInherited = 'for fd in /proc/self/fd/*; do fd=${fd##*/}; '
            . '[ "$fd" -gt 2 ] && eval "exec $fd>&-"; done; exec "$@"';

        if(is_string($commandLine)) $commandLine = ['sh', '-c', $commandLine];
        return [
            'bash', '-c', $closeInherited, 'bash',
            'setsid', '-c', '-w', 
            'sh', '-c', 'stty -echo -onlcr cols 200 rows 50 && exec "$@"', 'sh', 
            ...array_map(strval(...), array_values($commandLine))
        ];
    }

    /**
     * Determines if the system can provide a terminal for a command.
     *
     * @return bool True if supported, otherwise false.
     */
    private static function isSupported(): bool {
        $finder = new ExecutableFinder();
        return is_dir('/proc/self/fd')
            && $finder->find('bash') !== null
            && $finder->find('setsid') !== null
            && SymfonyProcess::isPtySupported();
    }

    /**
     * Runs a command and answers its prompts until it is finished.
     *
     * @param SymfonyProcess $process The command, which has not been started.
     * @param float|null $idleTimeout The idle timeout in seconds.
     * @param callable|null $outputCallback Callback function
     * @param callable $redact Receives answers that should be masked.
     * @return void
     * @throws ProcessTimedOutException If the command takes too long.
     */
    public function run(
        SymfonyProcess $process, 
        ?float $idleTimeout, 
        ?callable $outputCallback, 
        callable $redact
    ): void {
        $process->setPty(true);
        $process->setInput($this->input);
        $process->start(function(string $type, string $text) use ($process, $idleTimeout, $outputCallback): void {
            $this->buffer = substr($this->buffer . $text, -self::BUFFER_SIZE);
            if($this->idlePaused) {
                $process->setIdleTimeout($idleTimeout);
                $this->idlePaused = false;
            }
            if($outputCallback !== null) $outputCallback($type, $text);
        });

        while($process->isRunning()) {
            $buffer = $this->buffer;
            try {
                $process->checkTimeout();
            } catch(ProcessTimedOutException $e) {
                // Leave out anything the command wrote while it was being stopped.
                $this->buffer = $buffer;
                throw $e;
            }
            $this->answer($process, $idleTimeout, $redact);
            usleep(10000);
        }
        $this->input->close();
        $process->wait();
    }

    /**
     * Output received since the last answer without terminal codes.
     *
     * @return string The output.
     */
    private function text(): string {
        return (string)preg_replace(self::TERMINAL_CODES, '', $this->buffer);
    }

    /**
     * The text a command stopped on, which is likely a prompt that has no answer.
     *
     * @return string|null The text, or null if the last line is complete.
     */
    public function unanswered(): ?string {
        $text = $this->text();
        $line = trim(substr($text, (int)strrpos("\n" . $text, "\n")));
        return $line === '' ? null : $line;
    }

    /**
     * Makes sure that a pattern is a regular expression.
     *
     * @param string $pattern The pattern.
     * @return void
     * @throws InvalidArgumentException If the pattern is not valid.
     */
    public static function validatePattern(string $pattern): void {
        if(@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException(
                "'{$pattern}' is not a valid regular expression.  Include delimiters, such as /Password:/."
            );
        }
    }
}
