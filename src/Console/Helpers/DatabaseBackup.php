<?php
declare(strict_types=1);
namespace Console\Helpers;

use Console\Shell\Shell;
use Console\Shell\ShellResult;
use PDO;
use PDOException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Supports backing up the database.
 */
class DatabaseBackup {
    /**
     * Default location for backups.
     */
    public const BACKUP_PATH = CHAPPY_BASE_PATH.DS.'storage'.DS.'app'.DS.'private'.DS.'backups'.DS;

    /**
     * Creates a compressed backup of the database.
     *
     * @param string|null $path The directory for the backup, or null to use the 
     * default location.
     * @param string|null $keep Number of backups to keep for this database, or 
     * null to keep all of them.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function create(?string $path = null, ?string $keep = null): int {
        if($keep !== null && (!ctype_digit($keep) || (int)$keep < 1)) {
            console_error('The --keep option must be a whole number that is at least 1.');
            return Command::INVALID;
        }

        // Read directly, the same way as the DB class.
        $config = require CHAPPY_BASE_PATH . DS . 'config' . DS . 'database.php';
        $database = $config['connections'][$config['default']] ?? null;
        $driver = $database['driver'] ?? null;
        if(!in_array($driver, ['mysql', 'sqlite'], true)) {
            console_error('Backups are only supported for MySQL, MariaDB, and SQLite.  Check DB_CONNECTION in your .env file.');
            return Command::FAILURE;
        }

        $path = $path === null ? self::BACKUP_PATH : rtrim($path, '/\\') . DS;
        if(!self::prepareDirectory($path)) {
            console_error("Backups can't be saved to {$path}.  Check that the directory exists and is writable.");
            return Command::FAILURE;
        }

        $isSqlite = $driver === 'sqlite';
        $name = $isSqlite ? pathinfo($database['database'], PATHINFO_FILENAME) : $database['database'];
        $name = preg_replace('/[^A-Za-z0-9-]+/', '_', (string)$name);

        // The random part keeps the name from being guessed if the web server 
        // allows files in this directory to be downloaded.
        $file = $path . $name . date('_Y-m-d_His_') . bin2hex(random_bytes(16)) 
            . ($isSqlite ? '.sqlite.gz' : '.sql.gz');

        $result = $isSqlite 
            ? self::sqlite($database['database'], $file) 
            : self::mysql($database, $config['default'], $file);

        if($result === null) return Command::FAILURE;
        if($result->failed()) {
            Shell::output($result);
            return Command::FAILURE;
        }

        console_info("Database backup created: {$file}");
        if($keep !== null) self::prune($path, $name, (int)$keep);
        return Command::SUCCESS;
    }

    /**
     * Formats a value for a MySQL option file.
     *
     * @param mixed $value The value.
     * @return string The quoted value.
     */
    private static function optionValue(mixed $value): string {
        return '"' . addcslashes((string)$value, "\\\"") . '"';
    }

    /**
     * Backs up a MySQL or MariaDB database.
     *
     * @param array $database The connection settings.
     * @param string $connection The name of the connection.
     * @param string $file The backup file.
     * @return ShellResult|null The result, or null if there is no program for 
     * creating the backup.
     */
    private static function mysql(array $database, string $connection, string $file): ?ShellResult {
        $programs = ['mysqldump', 'mariadb-dump'];
        if($connection === 'mariadb') $programs = array_reverse($programs);

        $finder = new ExecutableFinder();
        $program = $finder->find($programs[0]) ?? $finder->find($programs[1]);
        if($program === null) {
            console_error('Install mysqldump or mariadb-dump to back up this database.');
            return null;
        }

        // Command arguments are visible to every user on the server, so the 
        // credentials go in a file that only this user can read.
        $credentials = (string)tempnam(sys_get_temp_dir(), 'chappy_db');
        try {
            file_put_contents($credentials, implode("\n", [
                '[client]',
                'host=' . self::optionValue($database['host']),
                'port=' . self::optionValue($database['port']),
                'user=' . self::optionValue($database['username']),
                'password=' . self::optionValue($database['password']),
                ''
            ]));

            return Shell::quiet()->forever()->saveTo($file)->pipe([
                [
                    $program, 
                    "--defaults-extra-file={$credentials}", // Must be first
                    '--single-transaction',
                    '--routines',
                    '--no-tablespaces',
                    '--hex-blob',
                    '--default-character-set=' . ($database['charset'] ?? 'utf8mb4'),
                    '--',
                    $database['database']
                ],
                ['gzip']
            ]);
        } finally {
            unlink($credentials);
        }
    }

    /**
     * Creates the directory for backups if necessary.  Within the project, files 
     * that keep backups out of Git and block downloads from Apache are added.
     *
     * @param string $path The directory.
     * @return bool True if backups can be saved there, otherwise false.
     */
    private static function prepareDirectory(string $path): bool {
        if(!is_dir($path)) {
            // Only the last directory is private since others may be shared.
            $parent = dirname($path);
            if(!is_dir($parent) && !@mkdir($parent, 0755, true)) return false;
            if(!@mkdir($path, 0700)) return false;
        }
        if(!is_writable($path)) return false;

        // Only for the default location since others may have different files.
        if($path === self::BACKUP_PATH) {
            $files = ['.gitignore' => "*\n", '.htaccess' => "Require all denied\n"];
            foreach($files as $name => $contents) {
                if(!file_exists($path . $name)) file_put_contents($path . $name, $contents);
            }
        }
        return true;
    }

    /**
     * Deletes the oldest backups of a database.
     *
     * @param string $path The directory for backups.
     * @param string $name The name of the database as it appears in file names.
     * @param int $keep Number of backups to keep.
     * @return void
     */
    private static function prune(string $path, string $name, int $keep): void {
        $pattern = '/^' . preg_quote($name, '/') . '_\d{4}-\d\d-\d\d_\d{6}_[0-9a-f]{32}\.(sql|sqlite)\.gz$/';
        $backups = preg_grep($pattern, scandir($path) ?: []);

        // Names begin with the date, so the newest is first.
        rsort($backups);
        foreach(array_slice($backups, $keep) as $backup) {
            if(unlink($path . $backup)) console_info("Deleted old backup: {$backup}");
        }
    }

    /**
     * Backs up a SQLite database.
     *
     * @param string $database Path to the database.
     * @param string $file The backup file.
     * @return ShellResult|null The result, or null if the database can't be read.
     */
    private static function sqlite(string $database, string $file): ?ShellResult {
        if(!is_file($database)) {
            console_error("The database {$database} does not exist.");
            return null;
        }

        // A plain copy could be damaged if the application writes at that time.
        $copy = $file . '.copy';
        $umask = umask(0077);
        try {
            $pdo = new PDO("sqlite:{$database}");
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('VACUUM INTO ' . $pdo->quote($copy));
            return Shell::quiet()->forever()->saveTo($file)->run(['gzip', '-c', $copy]);
        } catch(PDOException $e) {
            console_error("The database could not be copied: {$e->getMessage()}");
            return null;
        } finally {
            umask($umask);
            if(file_exists($copy)) unlink($copy);
        }
    }
}
