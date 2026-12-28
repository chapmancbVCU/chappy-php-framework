<?php use Core\Models\EmailAttachments; ?>
<?php $this->setSiteTitle("Details for " . $this->attachment->attachment_name); ?>

<!-- Head content between these two function calls.  Remove if not needed. -->
<?php $this->start('head'); ?>

<?php $this->end(); ?>


<!-- Body content between these two function calls. -->
<?php $this->start('body'); ?>
<div class="row align-items-center justify-content-center">
    <div class="col-md-6 bg-light p-3">
        <a href="<?=route('admindashboard.attachments')?>" class="btn btn-sm btn-secondary">Back</a>
        <h2 class="text-center"><?= e($this->attachment->attachment_name, false) ?></h2>
        <div class="row">
            <div class="col-md-6">
                <p><strong>Created at: </strong><?= $this->attachment->date('created_at')->diffForHumans() ?></p>
                <p><strong>Updated at: </strong><?= $this->attachment->date('updated_at')->diffForHumans() ?></p>
                <p><strong>Size: </strong><?= EmailAttachments::formatBytes($this->attachment->size) ?></p>
                <p><strong>MIME Type: </strong><?= e($this->attachment->mime_type, false) ?></p>
                <p><strong>Uploader: </strong><?= e($this->uploader->username, false) ?></p>
                <p><strong>Description: </strong><?= safeHtml($this->attachment->description) ?></p>
                <p><strong>Preview: </strong><a href="<?= route('admindashboard.preview', [$this->attachment->id]) ?>" target="_blank"><?= e($this->attachment->attachment_name, false) ?></a></p>
            </div>
        </div>
    </div>
</div>

<div class="widget-container">
    <?= $this->renderWidgets('dashboard.attachments', $this->widgets) ?>
</div>

<?php $this->end(); ?>
