<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Schedule\ScheduleRunner;

/**
 * Generates the class that defines scheduled tasks.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/schedule">here</a>.
 */
class MakeScheduleCommand extends ConsoleCommand
{
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('make:schedule')
            ->setDescription('Generates the class that defines scheduled tasks')
            ->setHelp('php console make:schedule');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return ScheduleRunner::make();
    }
}
