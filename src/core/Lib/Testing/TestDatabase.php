<?php
declare(strict_types=1);
namespace Core\Lib\Testing;

use Core\Exceptions\FrameworkRuntimeException;
use Core\Lib\Utilities\Env;
use Dotenv\Dotenv;

/**
 * Prevents tests from using the application's real database.
 */
final class TestDatabase {
    /** The name of an SQLite database that only exists while tests are running. */
    private const string IN_MEMORY = ':memory:';

    /** Describes an incomplete configuration, or null if there are no issues. */
    private static ?string $problem = null;

    /**
     * Stops a test before it can change the application's real database.  Has no 
     * effect when DB_REFRESH, DB_MIGRATE, and DB_SEED are all disabled.
     *
     * @param string $basePath The root of the project.
     * @return void
     * @throws FrameworkRuntimeException If the database is not safe to use.
     */
    public static function assertSafe(string $basePath): void {
        $changesDatabase = Env::get('DB_REFRESH', true) 
            || Env::get('DB_MIGRATE', true) 
            || Env::get('DB_SEED', true);
        if(!$changesDatabase) return;

        $problem = self::$problem;
        $envFile = $basePath . '/.env';
        if($problem === null && is_file($envFile)) {
            $app = Dotenv::parse((string)file_get_contents($envFile));
            $test = [
                'DB_CONNECTION' => Env::get('DB_CONNECTION', 'sqlite'),
                'DB_DATABASE' => Env::get('DB_DATABASE', self::IN_MEMORY),
                'DB_HOST' => Env::get('DB_HOST')
            ];
            if(self::isShared($test, $app, $basePath)) {
                $problem = "Tests are set to use '{$test['DB_DATABASE']}', which is the database in your .env file.";
            }
        }

        if($problem !== null) {
            throw new FrameworkRuntimeException(
                "Test was not run to protect your data.  {$problem}  Set DB_CONNECTION and DB_DATABASE to a "
                . "separate database in .env.testing or phpunit.xml."
            );
        }
    }

    /**
     * Loads .env.testing and makes sure database settings for tests never come 
     * from .env.  Uses an in-memory SQLite database when nothing is configured.
     * Call this before .env is loaded.
     *
     * @param string $basePath The root of the project.
     * @return void
     */
    public static function configure(string $basePath): void {
        self::$problem = null;

        $envFile = $basePath . '/.env.testing';
        if(is_file($envFile)) Env::load($envFile);

        $connection = (string)Env::get('DB_CONNECTION', '');
        $database = (string)Env::get('DB_DATABASE', '');

        if($connection === '' && ($database === '' || $database === self::IN_MEMORY)) {
            self::set('DB_CONNECTION', 'sqlite');
            self::set('DB_DATABASE', self::IN_MEMORY);
            if($database === '') {
                echo "No test database is configured.  Using an in-memory SQLite database.\n";
            }
        } else if($connection === 'sqlite' && $database === '') {
            self::set('DB_DATABASE', self::IN_MEMORY);
        } else if($connection === '') {
            self::$problem = "DB_DATABASE is set for tests but DB_CONNECTION is not.";
        } else if($database === '') {
            self::$problem = "DB_CONNECTION is set for tests but DB_DATABASE is not.";
        }
    }

    /**
     * Determines if tests and the application use the same database.
     *
     * @param array $test Database settings for tests.
     * @param array $app Database settings for the application.
     * @param string $basePath The root of the project, used for relative paths.
     * @return bool True if both use the same database, otherwise false.
     */
    public static function isShared(array $test, array $app, string $basePath = ''): bool {
        $testName = (string)($test['DB_DATABASE'] ?? '');
        $appName = (string)($app['DB_DATABASE'] ?? '');
        if($testName === '' || $testName === self::IN_MEMORY) return false;

        $testIsSqlite = ($test['DB_CONNECTION'] ?? '') === 'sqlite';
        $appIsSqlite = ($app['DB_CONNECTION'] ?? '') === 'sqlite';
        if($testIsSqlite !== $appIsSqlite) return false;

        if($testIsSqlite) {
            return self::sqlitePath($testName, $basePath) === self::sqlitePath($appName, $basePath);
        }

        return strcasecmp($testName, $appName) === 0 
            && self::host($test['DB_HOST'] ?? null) === self::host($app['DB_HOST'] ?? null);
    }

    /**
     * Normalizes a host name since localhost can be written several ways.
     *
     * @param mixed $host The name of the host.
     * @return string The normalized name.
     */
    private static function host(mixed $host): string {
        $host = strtolower(trim((string)$host));
        return in_array($host, ['', 'localhost', '::1'], true) ? '127.0.0.1' : $host;
    }

    /**
     * Sets an environment variable so .env will not replace it.
     *
     * @param string $key The name of the variable.
     * @param string $value The value.
     * @return void
     */
    private static function set(string $key, string $value): void {
        $_ENV[$key] = $value;
        putenv("{$key}={$value}");
    }

    /**
     * Gets the full path to an SQLite database.
     *
     * @param string $path The path from the configuration.
     * @param string $basePath The root of the project.
     * @return string The full path.
     */
    private static function sqlitePath(string $path, string $basePath): string {
        if(!str_starts_with($path, '/') && preg_match('/^[a-z]:/i', $path) !== 1) {
            $path = $basePath . '/' . $path;
        }
        return realpath($path) ?: $path;
    }
}
