<?php

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

if (!defined('PUBLIC_ROOT')) {
    define('PUBLIC_ROOT', APP_ROOT . '/public');
}

if (!defined('STORAGE_ROOT')) {
    define('STORAGE_ROOT', APP_ROOT . '/storage');
}

if (!defined('UPLOAD_ROOT')) {
    define('UPLOAD_ROOT', STORAGE_ROOT . '/uploads/requests');
}

if (!defined('LOG_ROOT')) {
    define('LOG_ROOT', STORAGE_ROOT . '/logs');
}

// Register lightweight PSR-4 autoloader for CampusFix\* without requiring vendor/ at runtime
if (!defined('CAMPUSFIX_AUTOLOADER_REGISTERED')) {
    define('CAMPUSFIX_AUTOLOADER_REGISTERED', true);
    spl_autoload_register(static function (string $class): void {
        $prefix = 'CampusFix\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relativeClass = substr($class, strlen($prefix));
        $file = APP_ROOT . '/src/' . str_replace('\\', '/', $relativeClass) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

// Load local .env file without overriding real environment variables (e.g., Docker Compose)
$envFile = APP_ROOT . '/.env';
if (is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $separatorPos = strpos($trimmed, '=');
            if ($separatorPos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $separatorPos));
            $value = trim(substr($trimmed, $separatorPos + 1));

            if ($key === '' || getenv($key) !== false) {
                continue;
            }

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}

if (!defined('ALLOW_PUBLIC_REGISTRATION')) {
    $allowPublicRegistrationRaw = getenv('ALLOW_PUBLIC_REGISTRATION');
    $allowPublicRegistration = $allowPublicRegistrationRaw !== false
        ? filter_var($allowPublicRegistrationRaw, FILTER_VALIDATE_BOOLEAN)
        : false;
    define('ALLOW_PUBLIC_REGISTRATION', $allowPublicRegistration);
}

if (!defined('DAILY_REQUEST_LIMIT')) {
    $dailyRequestLimitRaw = getenv('DAILY_REQUEST_LIMIT');
    $dailyRequestLimit = (
        $dailyRequestLimitRaw !== false
        && is_numeric($dailyRequestLimitRaw)
        && (int) $dailyRequestLimitRaw > 0
    )
        ? (int) $dailyRequestLimitRaw
        : 5;
    define('DAILY_REQUEST_LIMIT', $dailyRequestLimit);
}

// Start hardened session before any output
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
    );

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Ensure CSRF token exists before views or POST handlers execute
if (PHP_SAPI !== 'cli' && empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Derive BASE_URL dynamically from the current script path (works in Docker, php -S, and XAMPP)
if (!defined('BASE_URL')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePath = $scriptName !== '' ? rtrim(dirname($scriptName), '/\\') : '';
    $basePath = $basePath === '.' ? '' : $basePath;

    foreach (['/admin', '/maintenance', '/auth', '/user', '/actions'] as $routeDirectory) {
        if (str_ends_with($basePath, $routeDirectory)) {
            $basePath = substr($basePath, 0, -strlen($routeDirectory));
            break;
        }
    }

    define('BASE_URL', rtrim($basePath, '/'));
}

// Register a safe global exception handler in web mode (never leak stack traces/SQL to browsers)
if (PHP_SAPI !== 'cli' && !defined('CAMPUSFIX_EXCEPTION_HANDLER_REGISTERED')) {
    define('CAMPUSFIX_EXCEPTION_HANDLER_REGISTERED', true);
    set_exception_handler(static function (\Throwable $e): void {
        \CampusFix\Helpers\Logger::exception($e, 'uncaught_exception');

        $acceptHeader = isset($_SERVER['HTTP_ACCEPT']) && is_string($_SERVER['HTTP_ACCEPT'])
            ? $_SERVER['HTTP_ACCEPT']
            : '';
        $requestedWith = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && is_string($_SERVER['HTTP_X_REQUESTED_WITH'])
            ? $_SERVER['HTTP_X_REQUESTED_WITH']
            : '';
        $wantsJson = str_contains(strtolower($acceptHeader), 'application/json')
            || strtolower($requestedWith) === 'xmlhttprequest';

        if (!headers_sent()) {
            http_response_code(500);
            if ($wantsJson) {
                header('Content-Type: application/json; charset=UTF-8');
                header('Cache-Control: no-store');
            } else {
                header('Content-Type: text/html; charset=UTF-8');
            }
        }

        if ($wantsJson) {
            echo json_encode([
                'ok' => false,
                'error' => 'An unexpected server error occurred. Please try again later.',
            ], JSON_UNESCAPED_SLASHES);
        } else {
            echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
                . '<title>500 Internal Server Error - CampusFix</title></head>'
                . '<body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center;">'
                . '<h1>Something went wrong</h1>'
                . '<p>An unexpected error occurred while processing your request. Please try again later.</p>'
                . '</body></html>';
        }

        exit(1);
    });
}
