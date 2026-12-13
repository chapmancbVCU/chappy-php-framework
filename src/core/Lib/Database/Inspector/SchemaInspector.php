<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

/**
 * Read-only view of a database schema. One implementation per PDO driver.
 *
 * Implementations must never accept identifiers from user input directly:
 * callers resolve a requested table through hasTable() first, and only
 * names returned by tables()/columns() are ever interpolated into SQL.
 */
interface SchemaInspector {
    /**
     * The PDO driver this inspector speaks ('mysql', 'sqlite', ...).
     */
    public function driver(): string;

    /**
     * All base tables (no views) with estimated row counts and sizes.
     *
     * @return list<TableInfo>
     */
    public function tables(): array;

    /**
     * Exact-match lookup against the real table list. This is the
     * allow-list gate every controller action goes through.
     */
    public function hasTable(string $table): bool;

    /**
     * @return list<ColumnInfo> In ordinal order.
     */
    public function columns(string $table): array;

    /**
     * @return list<IndexInfo>
     */
    public function indexes(string $table): array;

    /**
     * Outgoing foreign keys (this table -> other tables).
     *
     * @return list<ForeignKey>
     */
    public function foreignKeys(string $table): array;

    /**
     * Quotes an identifier that has ALREADY been validated against the
     * schema. Defense in depth, not a substitute for the allow-list.
     */
    public function quoteIdentifier(string $name): string;
}
