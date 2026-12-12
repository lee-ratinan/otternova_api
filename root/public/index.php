<?php

use CodeIgniter\Boot;
use Config\Paths;

/*
 *---------------------------------------------------------------
 * CHECK PHP VERSION
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.2'; // If you update this, don't forget to update `spark`.
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    $message = sprintf(
        'Your PHP version must be %s or higher to run CodeIgniter. Current version: %s',
        $minPhpVersion,
        PHP_VERSION,
    );

    header('HTTP/1.1 503 Service Unavailable.', true, 503);
    echo $message;

    exit(1);
}

/*
 *---------------------------------------------------------------
 * SET THE CURRENT DIRECTORY
 *---------------------------------------------------------------
 */

// Path to the front controller (this file)
define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);

// Ensure the current directory is pointing to the front controller's directory
if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}

/*
 *---------------------------------------------------------------
 * BOOTSTRAP THE APPLICATION
 *---------------------------------------------------------------
 * This process sets up the path constants, loads and registers
 * our autoloader, along with Composer's, loads our constants
 * and fires up an environment-specific bootstrapping.
 */

// LOAD OUR PATHS CONFIG FILE
// This is the line that might need to be changed, depending on your folder structure.
require FCPATH . '../app/Config/Paths.php';
// ^^^ Change this line if you move your application folder

$paths = new Paths();

/*
 *---------------------------------------------------------------
 * LOAD HOST-SPECIFIC ENV OVERRIDES
 *---------------------------------------------------------------
 * For known hosts, environments/{name}/.env is loaded before the
 * root .env. DotEnv never overwrites a variable that is already
 * set, so values here win and the root .env fills in the rest.
 * Unknown hosts (e.g. localhost) use the root .env only.
 */
$hostEnvironments = [
    'api.otternova.com'      => 'production',
    'beta.api.otternova.com' => 'beta',
];
$requestHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
if (isset($hostEnvironments[$requestHost])) {
    $overrideDirectory = dirname(__DIR__) . '/environments/' . $hostEnvironments[$requestHost];
    require_once $paths->systemDirectory . '/Config/DotEnv.php';
    (new CodeIgniter\Config\DotEnv($overrideDirectory))->load();

    // Each environment keeps its own writable folder (cache, logs, session, uploads).
    $paths->writableDirectory = $overrideDirectory . '/writable';
    foreach (['cache', 'debugbar', 'logs', 'session', 'uploads'] as $writableFolder) {
        if (! is_dir($paths->writableDirectory . '/' . $writableFolder)) {
            mkdir($paths->writableDirectory . '/' . $writableFolder, 0775, true);
        }
    }
}
unset($hostEnvironments, $requestHost, $overrideDirectory, $writableFolder);

// LOAD THE FRAMEWORK BOOTSTRAP FILE
require $paths->systemDirectory . '/Boot.php';

exit(Boot::bootWeb($paths));
