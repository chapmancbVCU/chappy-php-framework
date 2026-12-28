<?php $this->setSiteTitle($this->user->username . " Details"); ?>
<?php $this->start('body'); ?>
<h1 class="text-center">Details for <?= e($this->user->username, false) ?></h1>

<div class="align-items-center justify-content-center mx-auto my-3 w-50">
    <a href="<?=route('admindashboard.index')?>" class="btn btn-sm btn-secondary mb-3">Back</a>
    <?php if($this->profileImage != null):?>
        <img src="<?=profileImg($this->profileImage->url)?>"
            class="img-thumbnail mx-auto my-5 d-block w-50 rounded border border-primary shadow-lg">
        </img>
    <?php endif; ?>
</div>
<div class="row align-items-center justify-content-center mx-auto my-3 w-50">
    <div class="col">
        <table class="table table-striped table-bordered table-hover bg-light my-5 col-md-12">
            <tbody>
                <tr>
                    <th class="text-center">First Name</th>
                    <td class="text-center"><?= e($this->user->fname, false) ?></td>
                </tr>
                <tr>
                    <th class="text-center">Last Name</th>
                    <td class="text-center"><?= e($this->user->lname, false) ?></td>
                </tr>
                <tr>
                    <th class="text-center">E-mail</th>
                    <td class="text-center"><?= e($this->user->email, false) ?></td>
                </tr>
                <tr>
                    <th class="text-center">Status</th>
                    <td class="text-center"><?= ($this->user->inactive == 0) ? 'Active' : 'Inactive'?></td>
                </tr>
                <tr>
                    <th class="text-center">ACL</th>
                    <td class="text-center"><?= e($this->user->acl, false) ?></td>
                </tr>
                <tr>
                    <th class="text-center">Login Attempts</th>
                    <td class="text-center"><?=$this->user->login_attempts?></td>
                </tr>
                <tr>
                    <th class="text-center">Password Reset</th>
                    <td class="text-center"><?=($this->user->reset_password == 0) ? 'Off' : 'On'?></td>
                </tr>
                <tr>
                    <th class="text-center">Created</th>
                    <td class="text-center"><?= $this->user->date('created_at')->diffForHumans() ?></td>
                </tr>
                <tr>
                    <th class="text-center">Last Update</th>
                    <td class="text-center"><?= $this->user->date('updated_at')->diffForHumans() ?></td>
                </tr>
                <?php if($this->user->description): ?>
                    <tr>
                        <th class="text-center" colspan="2">Description</th>
                    </tr>
                    <tr>
                        <td class="p-4" colspan="2"><?=safeHtml($this->user->description);?></td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <td class="text-center" colspan="2">No description</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    
    <div class="col col-md-4 mb-5">
        <a href="<?=route('admindashboard.edit', [$this->user->id]) ?>" class="btn btn-info btn-sm mb-2 w-100 text-left">
            <i class="fa fa-edit"></i> Edit User Profile
        </a>
        <a href="<?=route('admindashboard.setResetPassword', [$this->user->id])?>" class="btn btn-warning btn-sm my-2 w-100 text-left">
            <i class="fa fa-key"></i> Reset Password
        </a>
        <a href="<?=route('admindashboard.setStatus', [$this->user->id])?>" class="btn btn-primary btn-sm mb-5 mt-2 w-100 text-left">
            <i class="fa fa-unlock"></i> Set Account Status
        </a>
        <form method="POST"
            action="<?=route('admindashboard.delete', [$this->user->id])?>"
            onsubmit="return confirm(<?= e(json_encode('Are you sure you want to delete the following user? ' . html_entity_decode($this->user->username, ENT_QUOTES))) ?>)">
            <?= csrf() ?>
            <button type="submit" class="btn btn-danger btn-sm mt-5 w-100 text-left">
                <i class="fa fa-trash"></i> Delete
            </button>
        </form>
    </div>
</div>

<div class="widget-container">
    <?= $this->renderWidgets('dashboard.details', $this->widgets) ?>
</div>
<?php $this->end(); ?>