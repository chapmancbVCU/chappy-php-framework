<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Helpers\UserAcl;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Displays, adds, and removes the ACLs of a user.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/access_control_levels#user-acl">here</a>.
 */
class UserAclCommand extends ConsoleCommand
{
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('user:acl')
            ->setDescription('Displays, adds, and removes the ACLs of a user')
            ->setHelp('php console user:acl <username> --add=<acl> --remove=<acl>')
            ->addArgument('username', InputArgument::REQUIRED, 'The username')
            ->addOption('add', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'ACL to add')
            ->addOption('remove', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'ACL to remove');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return UserAcl::update(
            $this->getArgument('username'), 
            $this->getOption('add'), 
            $this->getOption('remove')
        );
    }
}
