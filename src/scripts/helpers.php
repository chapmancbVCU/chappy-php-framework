<?php

use Core\Router;
use Core\Session;
use Core\Lib\Utilities\Arr;
use Core\Lib\Utilities\Html;
use Core\Lib\Utilities\Env;
use Core\Lib\Utilities\Config;
use Core\Lib\Utilities\DateTime;
use Symfony\Component\VarDumper\VarDumper;

if (!function_exists('asset')) {
    /**
     * Retrieves publicly available asset. 
     *
     * @param string $path Path to the asset.
     * @param bool $local If true use APP_DOMAIN instead of S3_BUCKET.
     * @return string The full path.
     */
    function asset(string $path, bool $local = false): string {
        $safePath = htmlentities($path);
        if($local) {
            return rtrim(Env::get('APP_DOMAIN', '/'), '/') . '/' . ltrim($safePath, '/');    
        }
        return rtrim(Env::get('S3_BUCKET', '/'), '/') . '/' . ltrim($safePath, '/');
    }
}

if(!function_exists('cl')) {
    /**
     * Prints to console using JavaScript.
     * 
     * @param mixed $vars The information we want to print to console.
     * @return void
     */
    function cl(mixed ...$vars): void {
        $json_outputs = Arr::map($vars, fn($vars) => json_encode($vars, JSON_HEX_TAG));
        $js_code = 'console.log(' . implode(', ', $json_outputs) . ');';
        echo '<script>' . $js_code . '</script>';
    }
}

if(!function_exists('config')) {
    /**
     * Get a configuration value.
     *
     * @param string $key Dot notation key
     * @param mixed $default Default value if key not found
     * @return mixed
     */
    function config($key, $default = null)
    {
        return Config::get($key, $default);
    }
}

if(!function_exists('dd')) {
    /**
     * Performs var_dump of parameter and kills the page.
     * 
     * @param mixed ...$var Contains the data we wan to print to the page.
     * @return void
     */
    function dd(mixed ...$vars): void {
        foreach ($vars as $var) {
        VarDumper::dump($var);
        }
        die(1); // Terminate the script
    }
}


if(!function_exists('dump')) {
      /**
     * Dumps content but continues execution.
     *
     * @param mixed ...$var Contains the data we wan to print to the page.
     * @return void
     */
    function dump(mixed ...$vars): void {
        foreach ($vars as $var) {
        VarDumper::dump($var);
        }
    }
}

if(!function_exists('e')) {
    /**
     * Escape a string for safe HTML output.
     *
     * This function converts special characters to HTML entities to prevent
     * cross-site scripting (XSS) vulnerabilities when rendering user-provided
     * content inside HTML templates.
     *
     * Equivalent to Laravel's `e()` function and wraps `htmlspecialchars()` using UTF-8 encoding.
     *
     * @param string|null $value The string to be escaped. Non-string values will be cast to string.
     * @param bool $doubleEncode Set to false for text that may have already been 
     * encoded, such as text saved using the get function of the Input class.
     * @return string The escaped string safe for HTML output.
     */
    function e($value, bool $doubleEncode = true): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8', $doubleEncode);
    }
}

if(!function_exists('safeHtml')) {
    /**
     * Prepares text that contains HTML, such as text from TinyMCE, so it is safe 
     * to display.  Formatting is kept and anything that could run code is removed.
     *
     * @param string|null $html The HTML to display.
     * @return string HTML that is safe to display.
     */
    function safeHtml(?string $html): string {
        return Html::clean($html);
    }
}

if(!function_exists('env')) {
    /**
     * Get an environment variable.
     *
     * @param string $key The key to retrieve
     * @param mixed $default Default value if key is not found
     * @return mixed
     */
    function env(string $key, mixed $default = null)
    {
        return Env::get($key, $default);
    }
}

if(!function_exists('flashMessage')) {
    /**
     * Adds a session alert message.
     *
     * @param string $type Can be info, success, warning, danger, primary, 
     * secondary, light, or dark.
     * @param string $message The message you want to display in the alert.
     * @return void
     */
    function flashMessage(string $type, string $message): void {
        Session::addMessage($type, $message);
    }
}

if (!function_exists('now')) {
    /**
     * Get the current time as a formatted string using Carbon.
     *
     * This function supports optional user-specific overrides for timezone,
     * format, and locale. If not provided, it defaults to the application's
     * configured environment values.
     *
     * @param string|null $timezone The timezone to use (e.g., 'Europe/Berlin').
     *                              Falls back to env('TIME_ZONE') if null.
     * @param string|null $format   The format string (e.g., 'H:i' or 'g:i A').
     *                              Falls back to DateTime::FORMAT_12_HOUR if null.
     * @param string|null $locale   The locale code (e.g., 'en', 'fr').
     *                              Falls back to env('LOCALE') if null.
     *
     * @return string The current time formatted based on the provided or default settings.
     *
     * @see DateTime::formatTime() for formatting logic.
     */
    function now(?string $timezone = null, ?string $format = null, ?string $locale = null): string {
        return DateTime::now($timezone, $format, $locale);
    }
}

if (!function_exists('profileImg')) {
    /**
     * Retrieves publicly available profile image. 
     *
     * @param string $path Path to the profile image.
     * @return string The full path.
     */
    function profileImg(string $path): string {
        $safePath = htmlentities($path);
        return rtrim(Env::get('PROFILE_IMAGE_DIRECTORY', '/'), '/') . '/' . ltrim($safePath, '/');
    }
}

if(!function_exists('redirect')) {
    /**
     * Performs redirect operations.
     * 
     * @param string $location The view where we will redirect the user.
     * @param array $params The parameters for the action.
     * @return void
     */
    function redirect(string $location, array $params = []): void {
        Router::redirect($location, $params);
    }
}

if(!function_exists('route')) {
    /**
     * Route function for views that supports dot notation and array of parameters.
     *
     * @param string $path The controller name concatenated with the action 
     * name using dot notation.
     * @param array $params The parameters for the action.
     * @return string $url The URL.
     */
    function route(string $path, array $params = []): string {
        $safePath = htmlentities($path);
        $parts = explode('.', $safePath, 2);
        $controller = $parts[0];
        $action = $parts[1] ?? 'index';

        $domain = Env::get('APP_DOMAIN') ?? '';
        $domain = rtrim($domain, '/');

        $url = $domain . '/' . trim($controller, '/') . '/' . trim($action, '/');

        if (!empty($params)) {
            $url .= '/' . implode('/', array_map('urlencode', $params));
        }

        return $url;
    }
}

if (!function_exists('vite')) {
    /**
     * Generate the URL for a Vite-built asset.
     *
     * In dev (APP_ENV=local/dev + Vite running), it falls back to the dev server.
     * In production, it always uses the manifest under public/build/.
     *
     * @param string $asset Path to the asset (e.g. 'resources/js/app.jsx', 'resources/css/app.css').
     * @return string The URL to the asset.
     */
    function vite(string $asset): string
    {
        // Base project root, same as index.php
        $base = defined('CHAPPY_BASE_PATH')
            ? CHAPPY_BASE_PATH
            : dirname(__DIR__, 1);

        // Vite 6 writes manifest under .vite/ by default
        $candidates = [
            $base . '/public/build/manifest.json',
            $base . '/public/build/.vite/manifest.json',
        ];

        $manifest = null;
        foreach ($candidates as $path) {
            if (is_file($path)) {
                $json = file_get_contents($path);
                $data = json_decode($json ?: '[]', true);
                if (is_array($data)) {
                    $manifest = $data;
                    break;
                }
            }
        }

        $publicBase = rtrim(env('APP_DOMAIN', '/'), '/'); // e.g. '/', 'http://localhost:8000'
        $devServer  = \Core\Lib\React\Vite::devServerUrl();

        // If manifest exists and has this asset key — always use it
        if (is_array($manifest) && isset($manifest[$asset]['file'])) {
            $file = $manifest[$asset]['file'];
            return $publicBase . '/public/build/' . ltrim($file, '/');
        }

        // In dev-like envs with the dev server running, fall back to it
        if (\Core\Lib\React\Vite::isDev()) {
            return rtrim($devServer, '/') . '/' . ltrim($asset, '/');
        }

        // In production with no manifest entry, fail "quietly"
        // rather than leaking localhost:5173
        return '';
    }
}
