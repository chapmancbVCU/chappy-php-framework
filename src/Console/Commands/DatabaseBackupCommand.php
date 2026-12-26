<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Helpers\DatabaseBackup;
use Symfony\Component\Console\Input\InputOption;

/**
 * Creates a backup of the database.
 */
class DatabaseBackupCommand extends ConsoleCommand {
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('db:backup')
            ->setDescription('Creates a compressed backup of the database')
            ->setHelp('php console db:backup --path=<directory> --keep=<number>')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Directory for the backup')
            ->addOption('keep', null, InputOption::VALUE_REQUIRED, 'Number of backups to keep.  Older ones are deleted');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return DatabaseBackup::create($this->getOption('path'), $this->getOption('keep'));
    }
}
