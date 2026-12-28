<?php $this->setSiteTitle("Profile Details for ".$this->user->username); ?>
<?php $this->start('body'); ?>
<h1 class="text-center">Profile Details for <?= e($this->user->username, false) ?></h1>

<div class="col align-items-center justify-content-center mx-auto my-3 w-50">
    <?php if($this->profileImages != null):?>
        <img src="<?=profileImg($this->profileImages[0]->url)?>"
            class="img-thumbnail mx-auto my-5 d-block w-50 rounded border border-primary shadow-lg">
        </img>
    <?php endif; ?>
    <table class="table table-striped  table-bordered table-hover bg-light my-5">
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
                <th class="text-center">ACL</th>
                <td class="text-center"><?= e($this->user->acl, false) ?></td>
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
    <div class="mb-5 d-flex justify-content-around">
        <a href="<?=route('profile.edit')?>" class="btn btn-info btn-sm mx-2 mb-3">
            <i class="fa fa-edit"></i> Edit User Profile
        </a>
        <a href="<?=route('profile.updatePassword')?>" class="btn btn-danger btn-sm mx-2 mb-3">
            <i class="fa fa-key"></i> Update Password
        </a>
    </div>
    
</div>
<?php $this->end(); ?>