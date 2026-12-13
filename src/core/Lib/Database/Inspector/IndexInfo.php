<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

final readonly class IndexInfo {
    /**
     * @param list<string> $columns In index order.
     */
    public function __construct(
        public string $name,
        public array $columns,
        public bool $unique,
        public bool $primary,
    ) {}
}
