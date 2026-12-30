<?php
declare(strict_types=1);
namespace Console\Helpers;

use Core\DB;
use Core\FormHelper;
use Core\Lib\Auth\Auth;
use Core\Lib\Utilities\DateTime;
use Core\Models\ACL;
use Core\Services\ACLService;
use Symfony\Component\Console\Command\Command;

/**
 * Supports the command that manages the ACLs of a user.
 */
final class UserAcl {
    /** Every user has these based on whether they are logged in. */
    private const array AUTOMATIC = ['Guest', 'LoggedIn'];

    /**
     * Finds the reason that an ACL can't be assigned.
     *
     * @param string $acl The name of the ACL.
     * @return string|null The reason, or null if it can be assigned.
     */
    private static function problem(string $acl): ?string {
        if(in_array($acl, self::AUTOMATIC, true)) return "{$acl} can't be assigned to a user.";

        $names = ACLService::aclNames();
        if(in_array($acl, $names, true)) return null;

        // The name must be the same as acl.json, including uppercase letters.
        foreach($names as $name) {
            if(strcasecmp($name, $acl) === 0) return "There is no ACL named {$acl}.  Did you mean {$name}?";
        }

        // A project can check for ACLs that are not in acl.json.
        $record = ACL::findFirst(['columns' => 'id, acl', 'conditions' => 'acl = ?', 'bind' => [$acl]]);
        return $record && $record->acl === $acl ? null : "Add {$acl} to app/acl.json first.";
    }

    /**
     * Adds and removes ACLs, or displays them when there are no changes.
     *
     * @param string $username The username.
     * @param array<int, string> $add The ACLs to add.
     * @param array<int, string> $remove The ACLs to remove.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function update(string $username, array $add = [], array $remove = []): int {
        $model = Auth::userModel();
        // Usernames from forms are encoded.
        $user = $model::findFirst([
            'conditions' => 'username = ? OR username = ?', 
            'bind' => [$username, FormHelper::sanitize($username)]
        ]);
        if(!$user) {
            console_error("There is no user named {$username}.");
            return Command::FAILURE;
        }

        // Users without any ACLs have one that is empty.
        $current = array_values(array_filter($user->getAcls(), fn($acl) => $acl !== ''));

        foreach($add as $acl) {
            $problem = self::problem($acl);
            if($problem !== null) {
                console_error($problem);
                return Command::INVALID;
            }
        }
        foreach($remove as $acl) {
            if(!in_array($acl, $current, true)) {
                console_error("{$username} does not have {$acl}.");
                return Command::INVALID;
            }
        }

        $acls = array_values(array_unique([...array_diff($current, $remove), ...$add]));
        if($acls !== $current) {
            foreach($add as $acl) ACLService::createIfMissing($acl);

            // Does not use save, since other fields may not pass validation.
            $model::updateWhere(
                ['acl' => json_encode($acls === [] ? [''] : $acls), 'updated_at' => DateTime::timeStamps()],
                ['conditions' => 'id = ?', 'bind' => [$user->id]]
            );
        }
        console_info("{$username}: " . ($acls === [] ? 'no ACLs' : implode(', ', $acls)));

        if(in_array('Admin', $remove, true) && !DB::getInstance()->valueExistsInColumn('users', 'acl', 'Admin')) {
            console_warning('There are no users with the Admin ACL.');
        }
        return Command::SUCCESS;
    }
}
