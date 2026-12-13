<?php
$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

/** Human-readable size, or a dash when the driver doesn't report one. */
$size = function (?int $bytes): string {
    if ($bytes === null) return '—';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = $bytes > 0 ? min((int)floor(log($bytes, 1024)), count($units) - 1) : 0;
    return round($bytes / (1024 ** $i), 1) . ' ' . $units[$i];
};
?>
<?php $this->setSiteTitle("Database"); ?>
<?php $this->start('body'); ?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= route('admindashboard') ?>">Admin</a></li>
        <li class="breadcrumb-item active" aria-current="page">Database</li>
    </ol>
</nav>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="mb-0">Database</h1>
    <div class="d-flex gap-2 align-items-center">
        <span class="badge text-bg-secondary"><?= $e($this->driver) ?></span>
        <span class="badge text-bg-success"><i class="fa fa-lock"></i> Read-only</span>
        <a href="<?= route('dbinspector.migrations') ?>" class="btn btn-outline-primary btn-sm">
            <i class="fa fa-list"></i> Migrations
        </a>
    </div>
</div>

<?php if ($this->tables): ?>
    <table class="table table-striped table-bordered table-hover table-sm">
        <thead>
            <tr>
                <th>Table</th>
                <th class="text-end" title="Engine estimate, not an exact count">~Rows</th>
                <th class="text-end">Size</th>
                <?php if ($this->driver === 'mysql'): ?><th>Engine</th><?php endif; ?>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->tables as $table): ?>
                <tr>
                    <td><code><?= $e($table->name) ?></code></td>
                    <td class="text-end">
                        <?= $table->estimatedRows === null ? '—' : number_format($table->estimatedRows) ?>
                    </td>
                    <td class="text-end"><?= $size($table->sizeBytes) ?></td>
                    <?php if ($this->driver === 'mysql'): ?><td><?= $e($table->engine ?? '') ?></td><?php endif; ?>
                    <td class="text-end text-nowrap">
                        <a href="<?= route('dbinspector.table', [$table->name]) ?>" class="btn btn-primary btn-sm">
                            <i class="fa fa-sitemap"></i> Schema
                        </a>
                        <a href="<?= route('dbinspector.rows', [$table->name]) ?>" class="btn btn-info btn-sm">
                            <i class="fa fa-table"></i> Rows
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <h3 class="text-center">No tables to show.</h3>
<?php endif; ?>
<?php $this->end(); ?>
