<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Schedule\ScheduleRunner;
use Symfony\Component\Console\Input\InputOption;

/**
 * Runs the scheduled tasks that are due.
 * More information can be found <a href="https://chapmancbvcu.github.io/chappy-php-starter/schedule">here</a>.
 */
class ScheduleRunCommand extends ConsoleCommand
{
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('schedule:run')
            ->setDescription('Runs the scheduled tasks that are due')
            ->setHelp('php console schedule:run --task=<number>')
            ->addOption('task', null, InputOption::VALUE_REQUIRED, 'Number of a task from schedule:list to run now');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        return ScheduleRunner::run($this->getOption('task'));
    }
}
