<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Helpers\Queue;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Makes a reserved job available again.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/queue#interrupted">here</a>.
 */
class QueueReleaseCommand extends ConsoleCommand
{
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('queue:release')
            ->setDescription('Makes a reserved job available again')
            ->setHelp('php console queue:release <id> --force')
            ->addArgument('id', InputArgument::REQUIRED, 'Id of the job')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Release a job when it is not known if it is running');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return Queue::releaseJob((int)$this->getArgument('id'), $this->getOption('force'));
    }
}
