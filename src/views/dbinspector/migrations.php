<?php
$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

$pending = count(array_filter($this->migrations, fn($m) => !$m['ran']));
?>
<?php $this->setSiteTitle("Migrations"); ?>
<?php $this->start('body'); ?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= route('admindashboard') ?>">Admin</a></li>
        <li class="breadcrumb-item"><a href="<?= route('dbinspector') ?>">Database</a></li>
        <li class="breadcrumb-item active" aria-current="page">Migrations</li>
    </ol>
</nav>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="mb-0">Migrations</h1>
    <div>
        <span class="badge text-bg-success"><?= count($this->migrations) - $pending ?> ran</span>
        <span class="badge <?= $pending ? 'text-bg-warning' : 'text-bg-secondary' ?>"><?= $pending ?> pending</span>
    </div>
</div>

<?php if ($this->migrations): ?>
    <table class="table table-striped table-bordered table-hover table-sm">
        <thead>
            <tr>
                <th>Migration</th>
                <th>Status</th>
                <th>Tables</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->migrations as $m): ?>
                <tr class="<?= $m['ran'] ? '' : 'table-warning' ?>">
                    <td><code><?= $e($m['name']) ?></code></td>
                    <td class="text-nowrap">
                        <?= $m['ran'] ? 'Batch ' . (int)$m['batch'] : '<strong>Pending</strong>' ?>
                    </td>
                    <td>
                        <?php foreach ($m['tables'] as $t): ?>
                            <?php if (in_array($t, $this->tableNames, true)): ?>
                                <a href="<?= route('dbinspector.table', [$t]) ?>"><code><?= $e($t) ?></code></a>
                            <?php else: ?>
                                <code class="text-muted"><?= $e($t) ?></code>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p class="text-muted small">
        Run pending migrations from the CLI. This page is read-only.
    </p>
<?php else: ?>
    <h3 class="text-center">No migration files found.</h3>
<?php endif; ?>
<?php $this->end(); ?>
