<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Helpers\Queue;

/**
 * Lists jobs that were started and have not finished.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/queue#interrupted">here</a>.
 */
class QueueReservedCommand extends ConsoleCommand
{
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('queue:reserved')
            ->setDescription('Lists jobs that were started and have not finished')
            ->setHelp('php console queue:reserved');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return Queue::reservedJobs();
    }
}
