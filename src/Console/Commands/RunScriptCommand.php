<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Shell\Scripts;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Runs a script.
 */
class RunScriptCommand extends ConsoleCommand {
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('script:run')
            ->setDescription('Runs a script')
            ->setHelp('php console script:run <script_name>')
            ->addArgument('script-name', InputArgument::OPTIONAL, 'Pass the name of the script to run')
            ->addOption('category', null, InputOption::VALUE_REQUIRED, 'The script\'s category')
            ->addOption('param', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Add additional parameters to Shell::run $args array');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        $scriptName = $this->getArgument('script-name');
        $message = "Enter name for the script to run.";
        $attributes = ['required', 'max:100'];
        if($scriptName) {
            Scripts::argOptionValidate($scriptName, $message, $this->question(), $attributes, true);
        } else {
            $scriptName = Scripts::prompt($message, $this->question(), $attributes, [], null, true);
        }
        $params = $this->getOption('param');
        $category = $this->getOption('category');
        return Scripts::runScript($scriptName, $category, $params);
    }
}
