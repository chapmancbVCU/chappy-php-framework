<?php
declare(strict_types=1);
namespace Core;

use Core\Lib\Utilities\Env;
use ErrorException;
use Throwable;
use Whoops\Handler\Handler;
use Whoops\Handler\PrettyPageHandler;
use Whoops\Run;

/**
 * Performs error handling for application.  Details about errors are only 
 * displayed when DEBUG is enabled.  Otherwise, they are logged and the user is 
 * presented with a generic page.
 */
class ErrorHandler {
    /** Errors that end the request without throwing an exception. */
    private const array FATAL_ERRORS = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

    /** Names of request and system values that should never be displayed. */
    private const string SENSITIVE_NAMES = '/pass|pwd|secret|token|key|dsn|auth|cookie|credential/i';

    /**
     * Determines if details about errors can be displayed.  Anything other than 
     * an explicit value such as true, 1, on, or yes is treated as disabled.
     *
     * @return bool True if DEBUG is enabled, otherwise false.
     */
    public static function debugEnabled(): bool {
        return filter_var(Env::get('DEBUG', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Creates the generic response shown when DEBUG is not enabled.
     *
     * @param bool $json True for a JSON response, otherwise HTML is used.
     * @return string The contents of the response.
     */
    public static function errorPage(bool $json = false): string {
        if($json) {
            return '{"success":false,"message":"Server error","errors":[]}';
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Something went wrong</title>
            <style>
                body { font-family: system-ui, sans-serif; margin: 20vh auto 0; max-width: 32rem; padding: 0 1rem; text-align: center; }
            </style>
        </head>
        <body>
            <h1>Something went wrong</h1>
            <p>We were unable to complete your request.  Please try again later.</p>
        </body>
        </html>
        HTML;
    }

    /**
     * Logs an exception and sends the generic response.
     *
     * @param Throwable $exception The exception that was not caught.
     * @return void
     */
    private static function handleException(Throwable $exception): void {
        // User still needs a response if there is an issue with logging.
        try {
            self::logException($exception);
        } catch(Throwable) {
            error_log((string)$exception);
        }
        self::sendErrorPage();
    }

    /**
     * Performs global exception handling, global error handling, and 
     * initializes whoops when DEBUG is enabled.
     *
     * @return void
     */
    public static function initialize(): void {
        if (self::debugEnabled()) {
            self::registerWhoops();
            return;
        }

        ini_set('display_errors', '0');

        // Global Exception Handler
        set_exception_handler(self::handleException(...));

        // Global Error Handler
        set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
            // Not reported or suppressed with the @ operator.
            if (!(error_reporting() & $severity)) return false;

            if ($severity === E_USER_ERROR) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            warning("PHP Error: [$severity] $message | File: $file | Line: $line");
            return true;
        });

        // Shutdown Handler for Fatal Errors
        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error === null || !in_array($error['type'], self::FATAL_ERRORS, true)) return;

            self::handleException(new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']));
        });
    }

    /**
     * Writes details about an exception that was not caught to the log.
     *
     * @param Throwable $exception The exception.
     * @return void
     */
    private static function logException(Throwable $exception): void {
        error("Uncaught Exception: {$exception->getMessage()} | File: {$exception->getFile()} | Line: {$exception->getLine()}");
    }

    /**
     * Creates the handler for the whoops page with sensitive values masked.
     *
     * @return PrettyPageHandler The handler.
     */
    public static function prettyPageHandler(): PrettyPageHandler {
        $handler = new PrettyPageHandler();

        // Dotenv adds values from .env to both $_ENV and $_SERVER.
        foreach(array_keys($_ENV) as $name) {
            $handler->hideSuperglobalKey('_ENV', (string)$name);
            $handler->hideSuperglobalKey('_SERVER', (string)$name);
        }

        $requestValues = ['_SERVER' => $_SERVER, '_POST' => $_POST, '_GET' => $_GET, '_COOKIE' => $_COOKIE];
        foreach($requestValues as $global => $values) {
            foreach(array_keys($values) as $name) {
                if($global === '_COOKIE' || preg_match(self::SENSITIVE_NAMES, (string)$name) === 1) {
                    $handler->hideSuperglobalKey($global, (string)$name);
                }
            }
        }
        return $handler;
    }

    /**
     * Registers whoops to display details about errors.
     *
     * @return void
     */
    private static function registerWhoops(): void {
        $whoops = new Run();
        $whoops->pushHandler(self::prettyPageHandler());

        // Handlers run in reverse order, so this logs before page is displayed.
        $whoops->pushHandler(function(Throwable $exception): int {
            self::logException($exception);
            return Handler::DONE;
        });
        $whoops->register();
    }

    /**
     * Discards any partial output and sends the generic response.
     *
     * @return void
     */
    private static function sendErrorPage(): void {
        while(ob_get_level() > 0 && ob_end_clean());

        $json = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if(!headers_sent()) {
            http_response_code(500);
            header('Content-Type: ' . ($json ? 'application/json' : 'text/html') . '; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo self::errorPage($json);
    }
}
