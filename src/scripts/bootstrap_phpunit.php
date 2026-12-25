<?php
use Core\Lib\Testing\TestDatabase;

define('DS', DIRECTORY_SEPARATOR);

// Define CHAPPY_ROOT and CHAPPY_BASE_PATH
if (!defined('CHAPPY_ROOT')) {
    define('CHAPPY_ROOT', realpath(dirname(__DIR__))); // chappy-php-framework/src
}
if (!defined('ROOT')) {
    define('ROOT', CHAPPY_ROOT);
}

$starterBase = getcwd(); // starter project root
$autoloadPath = $starterBase . '/vendor/autoload.php';

if (!file_exists($autoloadPath)) {
    echo "❌ Could not find vendor/autoload.php at: $autoloadPath\n";
    exit(1);
}

require_once $autoloadPath;

// Load .env.testing BEFORE anything else so tests never use the database in .env
TestDatabase::configure($starterBase);

define('CHAPPY_BASE_PATH', $starterBase);
define('PHPUNIT_RUNNING', true);

// Now load the main framework bootstrap
require_once __DIR__ . '/bootstrap.php';
