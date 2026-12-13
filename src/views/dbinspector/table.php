<?php
$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

/** Link to another table's schema page, or plain text if it's excluded. */
$tableLink = function (string $name) use ($e): string {
    return in_array($name, $this->tableNames, true)
        ? '<a href="' . route('dbinspector.table', [$name]) . '"><code>' . $e($name) . '</code></a>'
        : '<code>' . $e($name) . '</code>';
};

$fkByColumn = [];
foreach ($this->foreignKeys as $fk) {
    $fkByColumn[$fk->column] = $fk;
}
?>
<?php $this->setSiteTitle("Table: " . $this->table); ?>
<?php $this->start('body'); ?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= route('admindashboard') ?>">Admin</a></li>
        <li class="breadcrumb-item"><a href="<?= route('dbinspector') ?>">Database</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= $e($this->table) ?></li>
    </ol>
</nav>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="mb-0"><code><?= $e($this->table) ?></code></h1>
    <a href="<?= route('dbinspector.rows', [$this->table]) ?>" class="btn btn-info btn-sm">
        <i class="fa fa-table"></i> Browse rows
    </a>
</div>

<p class="text-muted">
    Model:
    <?php if ($this->model): ?>
        <code><?= $e($this->model) ?></code>
    <?php else: ?>
        <em>none found</em>
    <?php endif; ?>
</p>

<h4>Columns</h4>
<table class="table table-striped table-bordered table-sm">
    <thead>
        <tr>
            <th>Name</th>
            <th>Type</th>
            <th>Null</th>
            <th>Default</th>
            <th>Notes</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($this->columns as $col): ?>
            <tr>
                <td><code><?= $e($col->name) ?></code></td>
                <td><?= $e($col->type) ?></td>
                <td><?= $col->nullable ? 'Yes' : 'No' ?></td>
                <td>
                    <?php if ($col->default === null): ?>
                        <span class="text-muted">—</span>
                    <?php else: ?>
                        <code><?= $e($col->default) ?></code>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($col->primaryKey): ?><span class="badge text-bg-primary">PK</span><?php endif; ?>
                    <?php if ($col->autoIncrement): ?><span class="badge text-bg-secondary">auto</span><?php endif; ?>
                    <?php if (in_array($col->name, $this->masked, true)): ?>
                        <span class="badge text-bg-warning"><i class="fa fa-lock"></i> masked</span>
                    <?php endif; ?>
                    <?php if (isset($fkByColumn[$col->name])): $fk = $fkByColumn[$col->name]; ?>
                        <span class="badge text-bg-info">FK</span>
                        &rarr; <?= $tableLink($fk->referencedTable) ?>.<code><?= $e($fk->referencedColumn) ?></code>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<h4>Indexes</h4>
<?php if ($this->indexes): ?>
    <table class="table table-striped table-bordered table-sm">
        <thead>
            <tr><th>Name</th><th>Columns</th><th>Type</th></tr>
        </thead>
        <tbody>
            <?php foreach ($this->indexes as $idx): ?>
                <tr>
                    <td><code><?= $e($idx->name) ?></code></td>
                    <td><?= implode(', ', array_map(fn($c) => '<code>' . $e($c) . '</code>', $idx->columns)) ?></td>
                    <td><?= $idx->primary ? 'Primary' : ($idx->unique ? 'Unique' : 'Index') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No indexes.</p>
<?php endif; ?>

<h4>Foreign keys</h4>
<?php if ($this->foreignKeys): ?>
    <table class="table table-striped table-bordered table-sm">
        <thead>
            <tr><th>Column</th><th>References</th><th>On delete</th><th>On update</th></tr>
        </thead>
        <tbody>
            <?php foreach ($this->foreignKeys as $fk): ?>
                <tr>
                    <td><code><?= $e($fk->column) ?></code></td>
                    <td><?= $tableLink($fk->referencedTable) ?>.<code><?= $e($fk->referencedColumn) ?></code></td>
                    <td><?= $e($fk->onDelete ?? '—') ?></td>
                    <td><?= $e($fk->onUpdate ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <p class="text-muted">No foreign keys.</p>
<?php endif; ?>

<h4>Migrations</h4>
<?php if ($this->migrations): ?>
    <ul class="list-group mb-4">
        <?php foreach ($this->migrations as $m): ?>
            <li class="list-group-item d-flex justify-content-between">
                <code><?= $e($m['name']) ?></code>
                <?php if ($m['ran']): ?>
                    <span class="badge text-bg-success">batch <?= (int)$m['batch'] ?></span>
                <?php else: ?>
                    <span class="badge text-bg-warning">pending</span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <p class="text-muted">No migration files reference this table.</p>
<?php endif; ?>
<?php $this->end(); ?>
