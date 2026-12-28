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
    public const SCRIPTS_PATH = CHAPPY_BASE_PATH.DS.'app'.DS.'Scripts'.DS;

    /** Starting content for new scripts based on file extension. */
    private const array TEMPLATES = [
        '' => "#!/usr/bin/env bash\nset -euo pipefail\n\n",
        'sh' => "#!/usr/bin/env bash\nset -euo pipefail\n\n",
        'php' => "#!/usr/bin/env php\n<?php\ndeclare(strict_types=1);\n\n",
        'py' => "#!/usr/bin/env python3\n\n"
    ];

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
     * Finds a script that is ready to run and reports any problem with it.
     *
     * @param string $scriptName The name of the script file.
     * @param string|null $category The sub-directory under `app/Scripts`.
     * @return string|null The full path, or null if it can't be run.
     */
    public static function find(string $scriptName, ?string $category = null): ?string {
        if(self::leavesScriptsPath($scriptName, $category)) return null;

        $scriptPath = self::SCRIPTS_PATH;
        self::appendCategory($scriptPath, $category);
        $scriptPath .= $scriptName;

        if(!is_file($scriptPath)) {
            console_error("The script {$scriptName} does not exist");
            return null;
        }

        if(!is_executable($scriptPath)) {
            console_error("The script {$scriptName} is not executable.  Run: chmod +x {$scriptPath}");
            return null;
        }
        return $scriptPath;
    }

    /**
     * Determines if a script name or category would leave the scripts directory.
     *
     * @param string $scriptName The name of the script file.
     * @param string|null $category The name of the category.
     * @return bool True if the path contains `..`, otherwise false.
     */
    private static function leavesScriptsPath(string $scriptName, ?string $category): bool {
        $parts = preg_split('#[/\\\\]#', $category . DS . $scriptName) ?: [];
        if(!in_array('..', $parts, true)) return false;

        console_error("Scripts must be in the app/Scripts directory.");
        return true;
    }

    /**
     * Generates a new script that is ready to run.  Use the optional `$category` parameter to specify 
     * a sub-directory.
     *
     * @param string $scriptName The name of the new script file.
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`.  The default value is null.
     * @return int A value that indicates success, invalid, or failure.
     */
    public static function makeScript(string $scriptName, ?string $category = null): int {
        if(self::leavesScriptsPath($scriptName, $category)) return Command::FAILURE;

        $scriptPath = self::SCRIPTS_PATH;
        self::appendCategory($scriptPath, $category);
        Tools::pathExists($scriptPath);
        $scriptPath .= $scriptName;

        $template = self::TEMPLATES[strtolower(pathinfo($scriptName, PATHINFO_EXTENSION))] ?? '';
        $status = Tools::writeFile($scriptPath, $template, 'Script');
        if($status === Command::SUCCESS) chmod($scriptPath, 0755);
        return $status;
    }

    /**
     * Runs a script without a time limit.  Use the optional `$category` parameter to specify 
     * a sub-directory.
     *
     * @param string $scriptName The name of the script file to run.
     * @param string|null $category The category option that points to sub-directory 
     * under `app/Scripts`. The default value is null.
     * @param array $params An array of additional parameters for the script.
     * @return int The exit code of the script, or Command::FAILURE if it could 
     * not be run.
     */
    public static function runScript(string $scriptName, ?string $category = null, array $params = []): int {
        $scriptPath = self::find($scriptName, $category);
        if($scriptPath === null) return Command::FAILURE;

        $result = Shell::interactive()->forever()->run([$scriptPath, ...$params]);
        if($result->successful()) return Command::SUCCESS;

        console_error("The script {$scriptName} failed with exit code {$result->exitCode()}.");
        return $result->exitCode() > 0 ? $result->exitCode() : Command::FAILURE;
    }
}
