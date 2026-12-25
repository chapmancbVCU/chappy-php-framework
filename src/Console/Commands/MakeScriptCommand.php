<?php
declare(strict_types=1);
namespace Console\Commands;

use Console\ConsoleCommand;
use Console\Shell\Scripts;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Generates a new script.
 */
class MakeScriptCommand extends ConsoleCommand {
    /**
     * Configures the command.
     *
     * @return void
     */
    protected function configure(): void
    {
        $this->setName('make:script')
            ->setDescription('Generates a new script')
            ->setHelp('php console make:script <script_name>')
            ->addArgument('script-name', InputArgument::OPTIONAL, 'Pass the name of the new script')
            ->addOption('category', null, InputOption::VALUE_REQUIRED, 'The script\'s category');
    }

    /**
     * Executes the command
     *
     * @return int A value that indicates success, invalid, or failure.
     */
    protected function handle(): int
    {
        $scriptName = $this->getArgument('script-name');
        $message = "Enter name for the new script.";
        $attributes = ['required', 'max:100'];
        if($scriptName) {
            Scripts::argOptionValidate($scriptName, $message, $this->question(), $attributes, true);
        } else {
            $scriptName = Scripts::prompt($message, $this->question(), $attributes, [], null, true);
        }

        $category = $this->getOption('category');
        return Scripts::makeScript($scriptName, $category);
    }
}
