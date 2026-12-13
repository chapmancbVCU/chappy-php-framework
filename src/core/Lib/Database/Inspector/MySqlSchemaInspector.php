<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

use PDO;

/**
 * MySQL / MariaDB inspector backed by information_schema. Every query is
 * scoped to DATABASE(), so it can only see the app's own schema.
 */
final class MySqlSchemaInspector implements SchemaInspector {
    /** @var array<string, TableInfo>|null Cached per request. */
    private ?array $tables = null;

    public function __construct(private readonly PDO $pdo) {}

    public function driver(): string {
        return 'mysql';
    }

    public function tables(): array {
        if ($this->tables === null) {
            $sql = "SELECT TABLE_NAME AS name, TABLE_ROWS AS est_rows,
                           DATA_LENGTH + INDEX_LENGTH AS size_bytes, ENGINE AS engine
                      FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
                  ORDER BY TABLE_NAME";
            $this->tables = [];
            foreach ($this->fetch($sql) as $row) {
                $this->tables[$row['name']] = new TableInfo(
                    $row['name'],
                    $row['est_rows'] !== null ? (int)$row['est_rows'] : null,
                    $row['size_bytes'] !== null ? (int)$row['size_bytes'] : null,
                    $row['engine'],
                );
            }
        }
        return array_values($this->tables);
    }

    public function hasTable(string $table): bool {
        $this->tables();
        return isset($this->tables[$table]);
    }

    public function columns(string $table): array {
        $sql = "SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable,
                       COLUMN_DEFAULT AS dflt, COLUMN_KEY AS col_key, EXTRA AS extra
                  FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
              ORDER BY ORDINAL_POSITION";
        return array_map(fn(array $r) => new ColumnInfo(
            $r['name'],
            $r['type'],
            $r['nullable'] === 'YES',
            $r['dflt'],
            $r['col_key'] === 'PRI',
            str_contains((string)$r['extra'], 'auto_increment'),
        ), $this->fetch($sql, [$table]));
    }

    public function indexes(string $table): array {
        $sql = "SELECT INDEX_NAME AS name, COLUMN_NAME AS col, NON_UNIQUE AS non_unique
                  FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
              ORDER BY INDEX_NAME, SEQ_IN_INDEX";
        $grouped = [];
        foreach ($this->fetch($sql, [$table]) as $r) {
            $grouped[$r['name']]['unique'] = !(int)$r['non_unique'];
            $grouped[$r['name']]['columns'][] = $r['col'];
        }
        $out = [];
        foreach ($grouped as $name => $g) {
            $out[] = new IndexInfo((string)$name, $g['columns'], $g['unique'], $name === 'PRIMARY');
        }
        return $out;
    }

    public function foreignKeys(string $table): array {
        $sql = "SELECT k.COLUMN_NAME AS col, k.REFERENCED_TABLE_NAME AS ref_table,
                       k.REFERENCED_COLUMN_NAME AS ref_col,
                       r.DELETE_RULE AS on_delete, r.UPDATE_RULE AS on_update
                  FROM information_schema.KEY_COLUMN_USAGE k
                  JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                    ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
                   AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
                 WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ?
                   AND k.REFERENCED_TABLE_NAME IS NOT NULL";
        return array_map(fn(array $r) => new ForeignKey(
            $r['col'], $r['ref_table'], $r['ref_col'], $r['on_delete'], $r['on_update'],
        ), $this->fetch($sql, [$table]));
    }

    public function quoteIdentifier(string $name): string {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetch(string $sql, array $bind = []): array {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bind);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
