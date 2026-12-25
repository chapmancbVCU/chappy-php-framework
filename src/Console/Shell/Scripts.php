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
     * Generates a new script.
     *
     * @param string $scriptName The name of the new script file.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function makeScript(string $scriptName): int {
        Tools::pathExists(self::SCRIPTS_PATH);
        $scriptPath = self::SCRIPTS_PATH . $scriptName;
        return Tools::writeFile($scriptPath, '', 'Script');
    }
}