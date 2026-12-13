<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

use PDO;

/**
 * SQLite inspector. Uses the pragma table-valued functions
 * (pragma_table_info(?) etc., SQLite 3.16+) so the table name is a bound
 * parameter instead of being interpolated into a PRAGMA statement.
 */
final class SqliteSchemaInspector implements SchemaInspector {
    /** @var array<string, TableInfo>|null */
    private ?array $tables = null;

    public function __construct(private readonly PDO $pdo) {}

    public function driver(): string {
        return 'sqlite';
    }

    public function tables(): array {
        if ($this->tables === null) {
            $sql = "SELECT name FROM sqlite_master
                     WHERE type = 'table' AND name NOT LIKE 'sqlite_%'
                  ORDER BY name";
            $this->tables = [];
            foreach ($this->fetch($sql) as $row) {
                // SQLite has no cheap row estimate; the UI shows "—".
                $this->tables[$row['name']] = new TableInfo($row['name']);
            }
        }
        return array_values($this->tables);
    }

    public function hasTable(string $table): bool {
        $this->tables();
        return isset($this->tables[$table]);
    }

    public function columns(string $table): array {
        $rows = $this->fetch("SELECT * FROM pragma_table_info(?) ORDER BY cid", [$table]);
        $pkCount = count(array_filter($rows, fn($r) => (int)$r['pk'] > 0));
        return array_map(fn(array $r) => new ColumnInfo(
            $r['name'],
            (string)$r['type'],
            !(int)$r['notnull'] && !(int)$r['pk'],
            $r['dflt_value'],
            (int)$r['pk'] > 0,
            // A lone INTEGER PRIMARY KEY is a rowid alias, i.e. auto-increment.
            $pkCount === 1 && (int)$r['pk'] === 1 && strcasecmp((string)$r['type'], 'INTEGER') === 0,
        ), $rows);
    }

    public function indexes(string $table): array {
        $out = [];
        $hasPkIndex = false;
        foreach ($this->fetch("SELECT * FROM pragma_index_list(?)", [$table]) as $idx) {
            $cols = array_column(
                $this->fetch("SELECT name FROM pragma_index_info(?) ORDER BY seqno", [$idx['name']]),
                'name',
            );
            $primary = $idx['origin'] === 'pk';
            $hasPkIndex = $hasPkIndex || $primary;
            $out[] = new IndexInfo($idx['name'], $cols, (bool)$idx['unique'], $primary);
        }
        // INTEGER PRIMARY KEY tables have no entry in index_list; synthesize one.
        if (!$hasPkIndex) {
            $pk = array_map(fn($c) => $c->name, array_filter($this->columns($table), fn($c) => $c->primaryKey));
            if ($pk !== []) {
                array_unshift($out, new IndexInfo('PRIMARY', array_values($pk), true, true));
            }
        }
        return $out;
    }

    public function foreignKeys(string $table): array {
        return array_map(fn(array $r) => new ForeignKey(
            $r['from'], $r['table'], (string)$r['to'], $r['on_delete'], $r['on_update'],
        ), $this->fetch("SELECT * FROM pragma_foreign_key_list(?)", [$table]));
    }

    public function quoteIdentifier(string $name): string {
        return '"' . str_replace('"', '""', $name) . '"';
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
