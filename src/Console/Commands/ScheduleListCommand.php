<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Schedule\ScheduleRunner;

/**
 * Lists scheduled tasks.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/schedule">here</a>.
 */
class ScheduleListCommand extends ConsoleCommand
{
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('schedule:list')
            ->setDescription('Lists scheduled tasks and when they run')
            ->setHelp('php console schedule:list');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return ScheduleRunner::list();
    }
}
