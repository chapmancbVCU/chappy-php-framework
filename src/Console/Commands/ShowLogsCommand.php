<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Helpers\Log;
use Console\Shell\Shell;
use Symfony\Component\Console\Input\InputOption;

/**
 * Supports ability to show log file's contents.  A wrapper for the tail function.  
 * Use --number/-N option to set how many lines back to show.
 */
class ShowLogsCommand extends ConsoleCommand {
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('log:show')
            ->setDescription('Shows contents of a log file')
            ->setHelp('Run php console log:show to show log file\'s recent contents.')
            ->addOption('number', 'N', InputOption::VALUE_REQUIRED, 'number all output lines')
            ->addOption('wait', 'w', InputOption::VALUE_NONE, 'wait for continuous output');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        $logType = Log::showPrompt($this->question());
        
        $number = $this->getOption('number');
        if(!$number) $number = 10;

        $shell = Shell::make();
        
        if(PHP_OS_FAMILY === "Windows") {
            $params = "Get-Content $logType -Tail $number -Wait";
            $shell->shell(['powershell', '-NoProfile', '-Command']);
        } else {
            $params = ['tail', '-n', (string)$number, '-f', $logType];             
        }
           
        if($this->getOption('wait')) {
            $shell->forever();
        }

        $results = $shell->interactive()->path(Log::LOG_PATH)->run($params);
        if($results->successful()) {
            echo $results->output();
            return self::SUCCESS;
        }
        return self::FAILURE;
    }
}
