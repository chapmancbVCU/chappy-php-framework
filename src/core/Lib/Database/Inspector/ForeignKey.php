<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

final readonly class ForeignKey {
    public function __construct(
        public string $column,
        public string $referencedTable,
        public string $referencedColumn,
        public ?string $onDelete = null,
        public ?string $onUpdate = null,
    ) {}
}
