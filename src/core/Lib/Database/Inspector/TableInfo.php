<?php
declare(strict_types=1);
namespace Core\Lib\Database\Inspector;

/**
 * Summary row for the table list.
 */
final readonly class TableInfo {
    /**
     * @param string $name Table name as stored in the schema.
     * @param int|null $estimatedRows Engine estimate (InnoDB stats); null when
     * the driver can't estimate cheaply. Never an exact COUNT(*).
     * @param int|null $sizeBytes Data + index size, when the driver knows it.
     * @param string|null $engine Storage engine (MySQL only).
     */
    public function __construct(
        public string $name,
        public ?int $estimatedRows = null,
        public ?int $sizeBytes = null,
        public ?string $engine = null,
    ) {}
}
