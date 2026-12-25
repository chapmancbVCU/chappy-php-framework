<?php
declare(strict_types=1);
namespace Console\Shell;

use Console\Console;
use Console\Helpers\Tools;

/**
 * Supports command related to running scripts.
 */
class Scripts extends Console {
    public const SCRIPTS_PATH = ROOT.DS.'app'.DS.'Scripts'.DS;

    /**
     * Appends category to script path.
     *
     * @param string $scriptPath The script path passed by reference,
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`.
     * @return void
     */
    private static function appendCategory(string &$scriptPath, ?string $category = null): void {
        if($category) {
            $scriptPath .= $category . DS;
        }
    }

    /**
     * Generates a new script.
     *
     * @param string $scriptName The name of the new script file.
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function makeScript(string $scriptName, ?string $category = null): int {
        $scriptPath = self::SCRIPTS_PATH;
        self::appendCategory($scriptPath, $category);
        Tools::pathExists($scriptPath);
        $scriptPath .= $scriptName;
        return Tools::writeFile($scriptPath, '', 'Script');
    }
}