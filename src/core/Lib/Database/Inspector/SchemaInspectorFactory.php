<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

use Core\DB;
use Core\Lib\Utilities\Config;
use PDO;
use RuntimeException;

/**
 * Builds the inspector for the configured connection.
 *
 * If config('db_inspector.connection') names a connection in
 * config/database.php (ideally a SELECT-only user), the inspector gets its
 * own PDO for it. Otherwise it falls back to the app's main connection.
 * Either way the inspector never sees a host/user typed into a form.
 */
final class SchemaInspectorFactory {
    public static function make(): SchemaInspector {
        $pdo = self::pdo();
        return match ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql'  => new MySqlSchemaInspector($pdo),
            'sqlite' => new SqliteSchemaInspector($pdo),
            default  => throw new RuntimeException('DB inspector: unsupported driver.'),
        };
    }

    /**
     * The PDO the inspector (and the row browser) should use.
     */
    public static function pdo(): PDO {
        static $pdo = null;
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $name = Config::get('db_inspector.connection');
        if (!$name) {
            return $pdo = DB::getInstance()->getPDO();
        }

        $config = require CHAPPY_BASE_PATH . DS . 'config' . DS . 'database.php';
        $c = $config['connections'][$name]
            ?? throw new RuntimeException("DB inspector: connection '{$name}' not found.");

        if ($c['driver'] === 'sqlite') {
            // Open read-only at the driver level; no write can succeed.
            $pdo = new PDO('sqlite:' . $c['database'], null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                \Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY,
            ]);
            return $pdo;
        }

        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset={$c['charset']}";
        $pdo = new PDO($dsn, $c['username'], $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // Belt and braces: even if the grant is wrong, this session can't write.
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
        $timeoutMs = (int)Config::get('db_inspector.timeout_ms', 2000);
        try {
            $pdo->exec("SET SESSION max_execution_time = {$timeoutMs}");               // MySQL 5.7.8+
        } catch (\PDOException) {
            $pdo->exec('SET SESSION max_statement_time = ' . max(1, intdiv($timeoutMs, 1000))); // MariaDB
        }
        return $pdo;
    }
}
