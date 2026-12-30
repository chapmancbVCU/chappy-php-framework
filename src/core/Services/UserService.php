<?php
declare(strict_types=1);
namespace Core\Services;

use Core\Input;
use Core\Models\User;
use Core\Lib\Auth\Auth;
use Core\Models\ProfileImages;
use Core\Lib\FileSystem\Uploads;
use Core\Lib\Events\EventManager;
use Core\Lib\Events\AccountDeactivated;
use Core\Lib\Events\UserPasswordResetRequested;
use Core\Session;

/**
 * Provides functions for managing users.
 */
final class UserService {
    /**
     * Deletes user if they do not have the Admin ACL and unlinks profile images if $unlink
     * is set to true.  Appropriate messaging is displayed based on success or 
     * failure.
     *
     * @param int $id The id for user we want to delete.
     * @param bool $unlink Determines if profile images are deleted.
     * @return void
     */
    public static function deleteIfAllowed(int $id, bool $unlink = false): void {
        $user = Auth::userModel()::findById((int)$id);
        if($user && !$user->hasAcl('Admin')) {
            ProfileImages::deleteImages($id, $unlink);
            $user->delete();
            flashMessage(Session::SUCCESS, 'User has been deleted.');
        } else {
            flashMessage(Session::DANGER, 'Cannot delete Admin user!');
        }
    }

    /**
     * Deletes profile image
     *
     * @param Input $request The request for deleting image.
     * @return array JSON response array.
     */
    public static function deleteProfileImage(Input $request): array {
        $id = $request->get('image_id');
        $image = ProfileImages::findById((int)$id);
        if($image) {
            ProfileImages::deleteById($image->id);
            return ['success' => true, 'model_id' => $image->id];
        }
        return ['success' => false];
    }

    /**
     * Acts as safeguard to ensure incorrect user is not updated.
     *
     * @param User $user The user object to test.
     * @return void
     */
    public static function ensureAuthenticatedUser(User $user): void {
        $currentUser = AuthService::currentUser();

        if (!$user || !$currentUser || $user->id !== $currentUser->id) {
            flashMessage(Session::DANGER, 'You do not have permission to edit this user.');
            redirect('');
        }
    }

    /**
     * Uploads and sorts profile images.
     *
     * @param User $user The user whose profile images we want to manage.
     * @param Uploads|null $uploads The Uploads object or profile image upload.
     * @param string|null $sortedImages Order of sorted images.
     * @return void
     */
    public static function handleProfileImages(User $user, ?Uploads $uploads, ?string $sortedImages): void {
        if($uploads) {
            ProfileImages::uploadProfileImage($user->id, $uploads);
        }

        if($sortedImages) {
            ProfileImages::updateSortByUserId($user->id, json_decode($sortedImages));
        }
    }

    /**
     * Sends E-mail to user when account is deactivated as appropriate.
     *
     * @param User $user The user we will send E-mail to.
     * @param bool $shouldSendEmail Sends E-mail when true.
     * @return void
     */
    public static function sendWhenSetToInactive(User $user, bool $shouldSendEmail = false): void {
        if($shouldSendEmail) {
            EventManager::dispatcher()->dispatch(
                new AccountDeactivated($user)
            );
        }
    }

    /**
     * Sends E-mail to user when reset_password flag is set as appropriate.
     *
     * @param User $user The user we will send E-mail to.
     * @param bool $shouldSendEmail Sends E-mail when true.
     * @return void
     */
    public static function sendWhenSetToResetPW(User $user, bool $shouldSendEmail = false): void {
        if($shouldSendEmail) {
            EventManager::dispatcher()->dispatch(
                new UserPasswordResetRequested($user)
            );
        }
    }

    /**
     * Assist in toggling inactive field.  Returns boolean value to determine 
     * if E-mail should be sent.  To properly test if E-mail should be sent 
     * get value of $user->inactive before post.
     *
     * @param User $user The user whose status we want to set.
     * @param Input $request The request.
     * @param int|null $currentInactive Value of $user->inactive before post.
     * @return bool True if we want to send mail and otherwise false.
     */
    public static function toggleAccountStatus(User $user, Input $request, ?int $currentInactive = null): bool {
        $user->inactive = ($request->get('inactive') == 'on') ? 1 : 0;
        $user->login_attempts = ($user->inactive == 0) ? 0 : $user->login_attempts;

        return $currentInactive !== null && $currentInactive === 0 && $user->inactive === 1;
    }

    /**
     * Assist in toggling reset_password field.
     *
     * @param User $user The user whose status we want to set.
     * @param Input $request The request.
     * @param int|null $currentReset Value of $user->reset_password before post.
     * @return int 1 if reset_password is 'on', otherwise we return 0.
     */
    public static function toggleResetPassword(User $user, Input $request, ?int $currentReset = null): bool {
        $user->reset_password = ($request->get('reset_password') == 'on') ? 1 : 0;
        return $currentReset !== null && $currentReset === 0 && $user->reset_password === 1;
    }

    /**
     * Updates user's password
     *
     * @param User $user The user whose password we want to update.
     * @param Input $request The request.
     * @return bool True if password is updated, otherwise false.
     */
    public static function updatePassword(User $user, Input $request): User|bool {
        // Stop here: errors added outside runValidation() do not block save().
        if(!password_verify((string)$request->get('current_password'), (string)$user->password)) {
            $user->addErrorMessage('[current password] You entered your current password incorrectly.');
            return false;
        }

        $user->assign($request->get(), $user::passwordFields, $user::WHITELIST);
        $user->setChangePassword(true);
        $user->confirm = AuthService::confirm($request);

        if($user->save()) {
            $user->setChangePassword(false);
            return true;
        }
        return false;
    }
}