<?php
declare(strict_types=1);
namespace Console\Shell;

use RuntimeException;

/**
 * Thrown by ShellResult::throw() and ShellResult::throwIf() when a command 
 * was not successful.  The message has any redacted values masked.
 */
class ShellException extends RuntimeException {
    /**
     * Constructor
     *
     * @param ShellResult $result The result of the unsuccessful command.
     */
    public function __construct(public readonly ShellResult $result) {
        parent::__construct(
            "Command: " . $result->command() . "\n" . $result->failureMessage(),
            $result->exitCode() ?? 1
        );
    }
}
