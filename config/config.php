<?php

declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('CERT_CACHE_PATH', STORAGE_PATH . '/certificates');
define('TMP_PATH', STORAGE_PATH . '/tmp');
define('ASSETS_PATH', ROOT_PATH . '/assets');

// Parse .env file into $_ENV if present
$envFile = ROOT_PATH . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $val;
            }
        }
    }
}

$env = static function (string $key, string $default = ''): string {
    return (string) ($_ENV[$key] ?? getenv($key) ?: $default);
};

define('APP_NAME', $env('APP_NAME', 'GLAD Solar & CCTV Academy — Certificate Portal'));
define('APP_URL', rtrim($env('APP_URL', 'http://localhost'), '/'));
define('APP_DEBUG', filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN));

define('DB_HOST', $env('DB_HOST', '127.0.0.1'));
define('DB_PORT', $env('DB_PORT', '3306'));
define('DB_DATABASE', $env('DB_DATABASE', 'anaedocert'));
define('DB_USERNAME', $env('DB_USERNAME', 'root'));
define('DB_PASSWORD', $env('DB_PASSWORD', ''));

define('DURATION_PRESETS', [
    'two (2) weeks',
    'one (1) month',
    'two (2) months',
    'three (3) months',
    'four (4) months',
    'six (6) months',
    'one (1) year',
]);
