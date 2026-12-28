<?php
declare(strict_types=1);
namespace Core\Lib\Testing;

/**
 * Shares information between tests and every class that uses the JsonResponse 
 * trait.  Static properties of a trait can't be used for this, because each class 
 * that uses the trait has its own copy.
 */
final class JsonTesting {
    /** When true, JSON responses do not send headers or exit. */
    public static bool $enabled = false;

    /** The JSON request, or null to read the actual request. */
    public static ?string $body = null;

    /** The status code of the last JSON response. */
    public static int $status = 200;

    /**
     * Restores the default values.
     *
     * @return void
     */
    public static function reset(): void {
        self::$enabled = false;
        self::$body = null;
        self::$status = 200;
    }
}
