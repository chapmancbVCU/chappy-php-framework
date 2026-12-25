<?php
declare(strict_types=1);
namespace Console\Shell;

use Console\Console;
use Console\Helpers\Tools;
use Symfony\Component\Console\Command\Command;

/**
 * Supports the command related to running scripts.
 */
class Scripts extends Console {
    public const SCRIPTS_PATH = ROOT.DS.'app'.DS.'Scripts'.DS;

    /**
     * Appends category sub-directory to the script path.
     *
     * @param string $scriptPath The script path passed by reference,
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`.  The default value is null.
     * @return void
     */
    private static function appendCategory(string &$scriptPath, ?string $category = null): void {
        if($category) {
            $scriptPath .= $category . DS;
        }
    }

    /**
     * Generates a new script.  Use the optional `$category` parameter to specify 
     * a sub-directory.
     *
     * @param string $scriptName The name of the new script file.
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`.  The default value is null.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function makeScript(string $scriptName, ?string $category = null): int {
        $scriptPath = self::SCRIPTS_PATH;
        self::appendCategory($scriptPath, $category);
        Tools::pathExists($scriptPath);
        $scriptPath .= $scriptName;
        return Tools::writeFile($scriptPath, '', 'Script');
    }

    /**
     * Runs a script.  Use the optional `$category` parameter to specify 
     * a sub-directory.
     *
     * @param string $scriptName The name of the script file to run.
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`. The default value is null.
     * @param array $params An array of additional parameters for the script.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function runScript(string $scriptName, ?string $category = null, array $params = []): int {
        $scriptPath = self::SCRIPTS_PATH;
        self::appendCategory($scriptPath, $category);
        $scriptPath .= $scriptName;

        if(!file_exists($scriptPath)) {
            console_error("The script {$scriptName} does not exist");
            return Command::FAILURE;
        }

        $args = [$scriptPath];
        if(!empty($params)) $args = array_merge($args, $params);

        $results = Shell::interactive()->run($args);
        if($results->successful()) {
            echo $results->output();
            return Command::SUCCESS;
        }

        console_info("There was a failure running the script {scriptName}.");
        return Command::FAILURE;
    }
}