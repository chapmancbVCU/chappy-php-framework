<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

final readonly class ColumnInfo {
    public function __construct(
        public string $name,
        public string $type,          // Raw declared type, e.g. "varchar(150)"
        public bool $nullable,
        public ?string $default,
        public bool $primaryKey,
        public bool $autoIncrement = false,
    ) {}

    /**
     * Whether a LIKE search on this column makes sense. Used to build the
     * searchable list for SearchFilter so numeric/blob columns are skipped.
     */
    public function isTextual(): bool {
        return (bool)preg_match('/char|text|enum|set|json|clob/i', $this->type);
    }

    /**
     * Large payload columns are truncated in the row browser.
     */
    public function isLarge(): bool {
        return (bool)preg_match('/text|blob|json|binary/i', $this->type);
    }
}
