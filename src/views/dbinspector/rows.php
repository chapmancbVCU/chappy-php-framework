<?php
use Core\Services\DatabaseInspectorService;

$e = fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');

/** Sortable header for unmasked columns; masked ones get a lock and no link. */
$header = function ($col) use ($e): string {
    if (in_array($col->name, $this->masked, true)) {
        return $e($col->name) . ' <i class="fa fa-lock text-warning" title="Masked"></i>';
    }
    $arrow = '';
    if ($this->filter->sortColumn() === $col->name) {
        $arrow = $this->filter->sortDirection() === 'asc' ? ' &#9650;' : ' &#9660;';
    }
    return '<a href="' . $e($this->filter->sortUrl($col->name)) . '" class="text-reset text-decoration-none">'
        . $e($col->name) . $arrow . '</a>';
};

/** Cell value: mask, NULL badge, or escaped text. */
$cell = function ($col, $value) use ($e): string {
    if (in_array($col->name, $this->masked, true)) {
        return '<span class="text-muted">' . $e(DatabaseInspectorService::MASK) . '</span>';
    }
    if ($value === null) return '<span class="badge text-bg-light text-muted">NULL</span>';
    return $e($value);
};

$searchable = array_filter(
    $this->columns,
    fn($c) => $c->isTextual() && !in_array($c->name, $this->masked, true),
);
$searchHint = implode(', ', array_map(fn($c) => $c->name, $searchable));
?>
<?php $this->setSiteTitle("Rows: " . $this->table); ?>
<?php $this->start('body'); ?>
<nav aria-label="breadcrumb">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= route('admindashboard') ?>">Admin</a></li>
        <li class="breadcrumb-item"><a href="<?= route('dbinspector') ?>">Database</a></li>
        <li class="breadcrumb-item">
            <a href="<?= route('dbinspector.table', [$this->table]) ?>"><?= $e($this->table) ?></a>
        </li>
        <li class="breadcrumb-item active" aria-current="page">Rows</li>
    </ol>
</nav>

<h1 class="mb-3"><code><?= $e($this->table) ?></code></h1>

<?php if ($searchable): ?>
    <form method="get" class="row g-2 mb-3 align-items-end">
        <div class="col-md-8">
            <label for="q" class="form-label">Search</label>
            <input type="search" id="q" name="q" class="form-control"
                   placeholder="<?= $e($searchHint) ?>" value="<?= $e($this->filter->term()) ?>">
        </div>
        <?php // Keep the current sort when a new search is submitted. ?>
        <?php if (isset($this->filter->query()['sort'])): ?>
            <input type="hidden" name="sort" value="<?= $e($this->filter->sortColumn()) ?>">
            <input type="hidden" name="dir" value="<?= $e($this->filter->sortDirection()) ?>">
        <?php endif; ?>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">
                <i class="fa fa-search"></i> Search
            </button>
            <?php if ($this->filter->isActive()): ?>
                <a href="?" class="btn btn-outline-secondary flex-fill">Clear</a>
            <?php endif; ?>
        </div>
    </form>
<?php endif; ?>

<?= $this->pagination->paginationSummary('rows') ?>

<div class="table-responsive">
    <table class="table table-striped table-bordered table-hover table-sm small">
        <thead>
            <tr>
                <?php foreach ($this->columns as $col): ?>
                    <th class="text-nowrap"><?= $header($col) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($this->rows as $row): ?>
                <tr>
                    <?php foreach ($this->columns as $col): ?>
                        <td><?= $cell($col, $row[$col->name]) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($this->rows)): ?>
                <tr>
                    <td colspan="<?= count($this->columns) ?>" class="text-center text-muted py-4">
                        <?= $this->filter->isActive() ? 'No rows match your search.' : 'This table is empty.' ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<?= $this->pagination->render() ?>
<?php $this->end(); ?>
