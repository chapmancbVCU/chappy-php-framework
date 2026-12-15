<?php
declare(strict_types=1);
namespace Core\Services;

use Core\Lib\Database\Inspector\ColumnInfo;
use Core\Lib\Database\Inspector\SchemaInspector;
use Core\Lib\Database\Inspector\SchemaInspectorFactory;
use Core\Lib\Pagination\Pagination;
use Core\Lib\Pagination\SearchFilter;
use Core\Lib\Utilities\Config;
use Core\Lib\Utilities\Env;
use PDO;
use ReflectionClass;

/**
 * Read-only database inspection for the admin dashboard.
 *
 * Every public method that takes a table name expects one that already came
 * back from resolveTable(). Controllers must call resolveTable() first and
 * 404 on null; nothing from the request is interpolated into SQL otherwise.
 */
final class DatabaseInspectorService {
    public const MASK = '••••••';

    private static ?SchemaInspector $inspector = null;

    /** @var array<string, class-string>|null table => model class */
    private static ?array $modelMap = null;

    /* ---------------------------------------------------------------------
     * Gate
     * ------------------------------------------------------------------- */

    /**
     * Off unless enabled, and off in production unless explicitly allowed.
     */
    public static function isEnabled(): bool {
        if (!filter_var(Config::get('db_inspector.enabled', false), FILTER_VALIDATE_BOOL)) {
            return false;
        }
        $env = Env::get('APP_ENV') ?? 'production';
        return $env !== 'production'
            || filter_var(Config::get('db_inspector.allow_in_production', false), FILTER_VALIDATE_BOOL);
    }

    public static function inspector(): SchemaInspector {
        return self::$inspector ??= SchemaInspectorFactory::make();
    }

    /* ---------------------------------------------------------------------
     * Allow-listing
     * ------------------------------------------------------------------- */

    /**
     * Returns the canonical table name if it exists and isn't excluded,
     * otherwise null. This is THE gate for any table name from the URL.
     */
    public static function resolveTable(string $requested): ?string {
        if (!self::inspector()->hasTable($requested) || self::isExcluded($requested)) {
            return null;
        }
        return $requested;
    }

    /**
     * Table list for the index page, minus excluded tables.
     *
     * @return list<\Core\Lib\Database\Inspector\TableInfo>
     */
    public static function tables(): array {
        return array_values(array_filter(
            self::inspector()->tables(),
            fn($t) => !self::isExcluded($t->name),
        ));
    }

    private static function isExcluded(string $table): bool {
        foreach ((array)Config::get('db_inspector.excluded_tables', []) as $pattern) {
            if (fnmatch($pattern, $table)) {
                return true;
            }
        }
        return false;
    }

    /* ---------------------------------------------------------------------
     * Masking
     * ------------------------------------------------------------------- */

    /**
     * Columns whose values must never be shown, searched, or sorted on.
     * Sources, unioned:
     *   1. Global name patterns from config (password, *token*, ...)
     *   2. Per-table entries from config
     *   3. The table's model: `hidden` constant, or anything not in `visible`
     *
     * Masked columns are also excluded from search and sort, because a LIKE
     * or ORDER BY on a hash lets someone recover it a character at a time.
     *
     * @param list<ColumnInfo> $columns
     * @return list<string>
     */
    public static function maskedColumns(string $table, array $columns): array {
        $names = array_map(fn(ColumnInfo $c) => $c->name, $columns);
        $masked = [];

        foreach ((array)Config::get('db_inspector.masked_columns', []) as $pattern) {
            foreach ($names as $n) {
                if (fnmatch($pattern, $n, FNM_CASEFOLD)) $masked[] = $n;
            }
        }
        foreach ((array)Config::get("db_inspector.masked_by_table.{$table}", []) as $n) {
            $masked[] = $n;
        }
        if ($model = self::modelFor($table)) {
            if (defined("{$model}::visible")) {
                $masked = [...$masked, ...array_diff($names, $model::visible)];
            } elseif (defined("{$model}::hidden")) {
                $masked = [...$masked, ...$model::hidden];
            }
        }
        return array_values(array_unique(array_intersect($masked, $names)));
    }

    /* ---------------------------------------------------------------------
     * Row browser
     * ------------------------------------------------------------------- */

    /**
     * Builds the search/sort definition from the live schema. SearchFilter
     * already treats searchable/sortable lists as allow-lists, so feeding it
     * real, unmasked column names is what keeps ?sort= and ?q= safe.
     *
     * @param list<ColumnInfo> $columns
     * @param list<string> $masked
     */
    public static function rowFilter(object $request, array $columns, array $masked): SearchFilter {
        $visible = array_filter($columns, fn(ColumnInfo $c) => !in_array($c->name, $masked, true));
        $textual = array_filter($visible, fn(ColumnInfo $c) => $c->isTextual());
        $pk = array_values(array_filter($visible, fn(ColumnInfo $c) => $c->primaryKey))[0] ?? null;

        return SearchFilter::fromRequest($request)
            ->searchable(array_map(fn($c) => $c->name, array_values($textual)))
            ->sortable(array_map(fn($c) => $c->name, array_values($visible)), $pk?->name ?? '', 'desc');
    }

    public static function totalRows(string $table, SearchFilter $filter): int {
        [$where, $bind] = self::whereClause($filter);
        $sql = 'SELECT COUNT(*) FROM ' . self::inspector()->quoteIdentifier($table) . $where;
        $stmt = SchemaInspectorFactory::pdo()->prepare($sql);
        $stmt->execute($bind);
        return (int)$stmt->fetchColumn();
    }

    /**
     * One page of rows. Masked columns are never SELECTed; the view gets
     * self::MASK in their place. Large text/blob values are truncated.
     *
     * @param list<ColumnInfo> $columns
     * @param list<string> $masked
     * @return list<array<string, mixed>>
     */
    public static function rows(
        string $table, array $columns, array $masked, SearchFilter $filter, Pagination $pagination,
    ): array {
        $q = self::inspector();
        $select = [];
        foreach ($columns as $c) {
            if (!in_array($c->name, $masked, true)) {
                $select[] = $q->quoteIdentifier($c->name);
            }
        }
        if ($select === []) {
            $select = ['1 AS _all_masked'];
        }

        [$where, $bind] = self::whereClause($filter);
        $params = $filter->findParams();
        $order = isset($params['order']) ? ' ORDER BY ' . $params['order'] : '';
        $limit = min($pagination->limit(), (int)Config::get('db_inspector.max_page_size', 100));

        $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $q->quoteIdentifier($table)
             . $where . $order
             . ' LIMIT ' . $limit . ' OFFSET ' . (int)$pagination->offset();   // ints, cast above

        $stmt = SchemaInspectorFactory::pdo()->prepare($sql);
        $stmt->execute($bind);

        $maxLen = (int)Config::get('db_inspector.truncate_at', 200);
        $large = array_map(fn($c) => $c->name, array_filter($columns, fn($c) => $c->isLarge()));

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $display = [];
            foreach ($columns as $c) {
                if (in_array($c->name, $masked, true)) {
                    $display[$c->name] = self::MASK;
                    continue;
                }
                $v = $row[$c->name];
                if (is_string($v) && in_array($c->name, $large, true) && mb_strlen($v) > $maxLen) {
                    $v = mb_substr($v, 0, $maxLen) . '…';
                }
                $display[$c->name] = $v;
            }
            $out[] = $display;
        }
        return $out;
    }

    /**
     * @return array {0: string, 1: list<mixed>}
     */
    private static function whereClause(SearchFilter $filter): array {
        $p = $filter->findParams();
        return isset($p['conditions'])
            ? [' WHERE ' . $p['conditions'], $p['bind'] ?? []]
            : ['', []];
    }

    /* ---------------------------------------------------------------------
     * Migrations
     * ------------------------------------------------------------------- */

    /**
     * Ran + pending migrations, plus the tables each one touches (parsed
     * from Schema::create/table/drop calls in the file).
     *
     * @return list <array{name: string, batch: int|null, ran: bool, tables: list<string>}>
     */
    public static function migrations(): array {
        $ran = [];
        if (self::inspector()->hasTable('migrations')) {
            $stmt = SchemaInspectorFactory::pdo()->query('SELECT migration, batch FROM migrations');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ran[$r['migration']] = (int)$r['batch'];
            }
        }

        $out = [];
        $files = glob(ROOT . DS . 'database' . DS . 'migrations' . DS . '*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file, '.php');
            preg_match_all(
                "/Schema::(?:create|table|dropIfExists|drop|rename)\(\s*['\"]([^'\"]+)['\"]/",
                (string)file_get_contents($file),
                $m,
            );
            $out[] = [
                'name'   => $name,
                'batch'  => $ran[$name] ?? null,
                'ran'    => isset($ran[$name]),
                'tables' => array_values(array_unique($m[1])),
            ];
        }
        return $out;
    }

    /**
     * Migrations that touch one table, for the schema page.
     *
     * @return list <array{name: string, batch: int|null, ran: bool, tables: list<string>}>
     */
    public static function migrationsFor(string $table): array {
        return array_values(array_filter(self::migrations(), fn($m) => in_array($table, $m['tables'], true)));
    }

    /* ---------------------------------------------------------------------
     * Model mapping
     * ------------------------------------------------------------------- */

    /**
     * The model class backed by $table, if any. Scans the namespaces in
     * config('db_inspector.model_paths') once per request and reads each
     * model's static $_table default via reflection (no instantiation).
     *
     * @return class-string|null
     */
    public static function modelFor(string $table): ?string {
        if (self::$modelMap === null) {
            self::$modelMap = [];
            foreach ((array)Config::get('db_inspector.model_paths', []) as $namespace => $dir) {
                foreach (glob(rtrim($dir, DS) . DS . '*.php') ?: [] as $file) {
                    $class = rtrim($namespace, '\\') . '\\' . basename($file, '.php');
                    if (!class_exists($class)) continue;
                    $ref = new ReflectionClass($class);
                    if ($ref->isAbstract() || !$ref->hasProperty('_table')) continue;
                    $t = $ref->getProperty('_table')->getDefaultValue();
                    // App models win over Core models for the same table.
                    if (is_string($t) && $t !== '' && !isset(self::$modelMap[$t])) {
                        self::$modelMap[$t] = $class;
                    }
                }
            }
        }
        return self::$modelMap[$table] ?? null;
    }
}
