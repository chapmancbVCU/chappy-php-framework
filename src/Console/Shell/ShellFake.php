<?php
declare(strict_types=1);
namespace Console\Shell;

use Closure;
use LogicException;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Replaces real commands with canned responses during tests.  Use it through 
 * Shell::fake and the assert functions of the Shell class.
 */
final class ShellFake {
    /** The active fake, or null when real commands are run. */
    private static ?self $active = null;

    /** 
     * Commands that were run.
     * @var array<int,ShellCall>
     */
    private array $calls = [];

    /**
     * Constructor
     *
     * @param array<string,ShellResponse|string|int|Closure> $responses Responses 
     * keyed by command pattern.
     */
    private function __construct(private array $responses) {}

    /**
     * Starts faking commands.  Any earlier fake and its recorded commands are 
     * discarded.
     *
     * @param array<string,ShellResponse|string|int|Closure> $responses Responses 
     * keyed by command pattern.
     * @return void
     */
    public static function activate(array $responses): void {
        self::$active = new self($responses);
    }

    /**
     * Retrieves the active fake.
     *
     * @return self|null The fake, or null when real commands are run.
     */
    public static function active(): ?self {
        return self::$active;
    }

    /**
     * Asserts that no commands were run.
     *
     * @return void
     */
    public function assertNothingRan(): void {
        Assert::assertCount(0, $this->calls, "Expected no commands to run.\n" . $this->describeCalls());
    }

    /**
     * Asserts that a command was not run.
     *
     * @param string|Closure $expected A pattern, or a closure that receives a 
     * ShellCall and returns true for a match.
     * @return void
     */
    public function assertNotRan(string|Closure $expected): void {
        $this->assertRanTimes($expected, 0);
    }

    /**
     * Asserts that a command was run at least once.
     *
     * @param string|Closure $expected A pattern, or a closure that receives a 
     * ShellCall and returns true for a match.
     * @return void
     */
    public function assertRan(string|Closure $expected): void {
        Assert::assertNotCount(
            0, 
            $this->matching($expected), 
            "Expected command was not run: " . $this->describe($expected) . "\n" . $this->describeCalls()
        );
    }

    /**
     * Asserts how many times a command was run.
     *
     * @param string|Closure $expected A pattern, or a closure that receives a 
     * ShellCall and returns true for a match.
     * @param int $times The expected number of times.
     * @return void
     */
    public function assertRanTimes(string|Closure $expected, int $times): void {
        $count = count($this->matching($expected));
        Assert::assertSame(
            $times, 
            $count,
            "Expected command to run {$times} time(s) but it ran {$count} time(s): " 
            . $this->describe($expected) . "\n" . $this->describeCalls()
        );
    }

    /**
     * Stops faking commands.
     *
     * @return void
     */
    public static function deactivate(): void {
        self::$active = null;
    }

    /**
     * Describes what an assertion was looking for.
     *
     * @param string|Closure $expected The pattern or closure.
     * @return string The description.
     */
    private function describe(string|Closure $expected): string {
        return is_string($expected) ? $expected : '(closure)';
    }

    /**
     * Lists commands that were run with redacted values masked.
     *
     * @return string The list of commands.
     */
    private function describeCalls(): string {
        if($this->calls === []) return 'No commands were run.';
        return "Commands that were run:\n  " 
            . implode("\n  ", array_map(fn(ShellCall $call) => $call->display, $this->calls));
    }

    /**
     * Records a command and returns the response for it.
     *
     * @param ShellCall $call The command.
     * @param array<int,string> $redacted Values to mask in messages.
     * @param callable|null $outputCallback Callback function
     * @return ShellResult The faked result.
     * @throws LogicException If no response matches the command.
     */
    public function handle(ShellCall $call, array $redacted, ?callable $outputCallback): ShellResult {
        $process = $this->record($call, $outputCallback);

        $interruption = $process->response->timedOut 
            ? new ProcessTimedOutException($process, ProcessTimedOutException::TYPE_GENERAL) 
            : null;
        $result = new ShellResult($process, $call->display, $redacted, $interruption, 0.0);
        if($call->savePath !== null && $result->successful()) {
            file_put_contents($call->savePath, $process->response->output);
        }
        return $result;
    }

    /**
     * Finds recorded commands that match.
     *
     * @param string|Closure $expected The pattern or closure.
     * @return array<int,ShellCall> The matching commands.
     */
    private function matching(string|Closure $expected): array {
        return array_values(array_filter(
            $this->calls,
            fn(ShellCall $call) => is_string($expected) ? $call->matches($expected) : (bool)$expected($call)
        ));
    }

    /**
     * Records a command and creates the process that stands in for it.
     *
     * @param ShellCall $call The command.
     * @param callable|null $outputCallback Callback function
     * @return FakeProcess The process.
     * @throws LogicException If no response matches the command.
     */
    private function record(ShellCall $call, ?callable $outputCallback): FakeProcess {
        $this->calls[] = $call;
        $response = $this->responseFor($call);

        if($outputCallback !== null) {
            if($response->output !== '') $outputCallback(SymfonyProcess::OUT, $response->output);
            if($response->errorOutput !== '') $outputCallback(SymfonyProcess::ERR, $response->errorOutput);
        }
        return new FakeProcess($response, $call);
    }

    /**
     * Finds the first response with a pattern that matches the command.
     *
     * @param ShellCall $call The command.
     * @return ShellResponse The response.
     * @throws LogicException If no response matches the command.
     */
    private function responseFor(ShellCall $call): ShellResponse {
        foreach($this->responses as $pattern => $response) {
            if(!$call->matches((string)$pattern)) continue;

            if($response instanceof Closure) $response = $response($call);
            return match(true) {
                $response instanceof ShellResponse => $response,
                is_string($response) => new ShellResponse($response),
                is_int($response) => new ShellResponse(exitCode: $response),
                default => throw new LogicException(
                    "The fake response for '{$pattern}' must be a ShellResponse, string, or integer."
                )
            };
        }

        throw new LogicException(
            "No fake response matches this command, so it was not run: {$call->display}\n"
            . "Add a pattern for it to Shell::fake."
        );
    }

    /**
     * Records a command that was started and returns a stand-in for it.
     *
     * @param ShellCall $call The command.
     * @param array<int,string> $redacted Values to mask in messages.
     * @param callable|null $outputCallback Callback function
     * @return RunningShell The faked command.
     * @throws LogicException If no response matches the command.
     */
    public function start(ShellCall $call, array $redacted, ?callable $outputCallback): RunningShell {
        return new RunningShell($this->record($call, $outputCallback), $call->display, $redacted, hrtime(true));
    }
}
