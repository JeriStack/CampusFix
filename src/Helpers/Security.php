<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

final class Security
{
    public static function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function csrfToken(): string
    {
        if (isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token']) && $_SESSION['csrf_token'] !== '') {
            return $_SESSION['csrf_token'];
        }

        return self::rotateCsrfToken();
    }

    public static function rotateCsrfToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;

        return $token;
    }

    public static function verifyCsrfToken(?string $token, ?string $fallbackRedirect = null): void
    {
        $sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token'])
            ? $_SESSION['csrf_token']
            : '';

        if ($sessionToken !== '' && is_string($token) && hash_equals($sessionToken, $token)) {
            return;
        }

        $_SESSION['flash_error'] = 'Invalid CSRF token. Please try again.';

        $defaultFallback = self::baseUrl() . '/index.php';
        $fallback = ($fallbackRedirect !== null && $fallbackRedirect !== '')
            ? $fallbackRedirect
            : $defaultFallback;

        $referer = isset($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])
            ? trim($_SERVER['HTTP_REFERER'])
            : '';

        $target = $referer !== '' ? $referer : $fallback;
        self::safeRedirect($target, $fallback);
    }

    public static function isSafeRedirect(string $target): bool
    {
        return self::extractSafePath($target) !== null;
    }

    public static function resolveSafeRedirect(string $target, string $fallback = '/index.php'): string
    {
        $safeTarget = self::extractSafePath($target);
        if ($safeTarget !== null) {
            return $safeTarget;
        }

        $safeFallback = self::extractSafePath($fallback);
        if ($safeFallback !== null) {
            $baseUrl = self::baseUrl();
            if (
                $baseUrl !== ''
                && $fallback === '/index.php'
                && !str_starts_with($safeFallback, $baseUrl . '/')
                && $safeFallback !== $baseUrl
            ) {
                return $baseUrl . $safeFallback;
            }

            return $safeFallback;
        }

        return self::baseUrl() . '/index.php';
    }

    public static function safeRedirect(string $target, string $fallback = '/index.php'): never
    {
        $safeUrl = self::resolveSafeRedirect($target, $fallback);
        header('Location: ' . $safeUrl);
        exit();
    }

    public static function isPost(): bool
    {
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
            ? $_SERVER['REQUEST_METHOD']
            : 'GET';

        return strtoupper($method) === 'POST';
    }

    public static function roleDashboardPath(string $role): string
    {
        $baseUrl = self::baseUrl();

        return match ($role) {
            'admin' => $baseUrl . '/admin/dashboard.php',
            'maintenance' => $baseUrl . '/maintenance/dashboard.php',
            default => $baseUrl . '/user/dashboard.php',
        };
    }

    private const SENSITIVE_INPUT_PATTERN = '/password|csrf|token/i';

    public static function clientIp(): string
    {
        $remoteAddr = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? trim($_SERVER['REMOTE_ADDR'])
            : '';

        if ($remoteAddr === '' || filter_var($remoteAddr, FILTER_VALIDATE_IP) === false) {
            return '0.0.0.0';
        }

        // Only inspect X-Forwarded-For when REMOTE_ADDR is explicitly listed in TRUSTED_PROXIES.
        $trustedProxiesRaw = getenv('TRUSTED_PROXIES');
        if ($trustedProxiesRaw !== false && trim($trustedProxiesRaw) !== '') {
            $trustedProxies = array_values(array_filter(
                array_map('trim', explode(',', $trustedProxiesRaw)),
                static fn (string $ip): bool => $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false
            ));

            if (in_array($remoteAddr, $trustedProxies, true)) {
                $forwardedFor = isset($_SERVER['HTTP_X_FORWARDED_FOR']) && is_string($_SERVER['HTTP_X_FORWARDED_FOR'])
                    ? trim($_SERVER['HTTP_X_FORWARDED_FOR'])
                    : '';

                if ($forwardedFor !== '') {
                    $hops = array_reverse(array_map('trim', explode(',', $forwardedFor)));
                    foreach ($hops as $hop) {
                        if ($hop !== '' && filter_var($hop, FILTER_VALIDATE_IP) !== false && !in_array($hop, $trustedProxies, true)) {
                            return $hop;
                        }
                    }
                }
            }
        }

        return $remoteAddr;
    }

    /**
     * Store non-sensitive scalar form values in session flash storage so forms can repopulate after validation errors.
     *
     * @param array<int|string, mixed> $input
     */
    public static function flashOldInput(array $input): void
    {
        $sanitized = [];

        foreach ($input as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }

            if (preg_match(self::SENSITIVE_INPUT_PATTERN, $key) === 1) {
                continue;
            }

            if (is_string($value)) {
                $sanitized[$key] = $value;
            } elseif (is_int($value) || is_float($value)) {
                $sanitized[$key] = (string) $value;
            }
        }

        $_SESSION['flash_old'] = $sanitized;
    }

    public static function old(string $key, string $default = ''): string
    {
        if ($key === '' || preg_match(self::SENSITIVE_INPUT_PATTERN, $key) === 1) {
            return $default;
        }

        if (
            isset($_SESSION['flash_old'])
            && is_array($_SESSION['flash_old'])
            && isset($_SESSION['flash_old'][$key])
            && is_string($_SESSION['flash_old'][$key])
        ) {
            return $_SESSION['flash_old'][$key];
        }

        return $default;
    }

    public static function clearOldInput(): void
    {
        unset($_SESSION['flash_old']);
    }

    /**
     * Sanitize a filename for safe inclusion inside a Content-Disposition HTTP header.
     */
    public static function sanitizeHeaderFilename(string $fileName, string $fallback = 'attachment'): string
    {
        $normalized = str_replace('\\', '/', $fileName);
        $base = basename($normalized);
        // Explicitly strip CR, LF, NUL, other control chars, quotes, backslashes, and slashes
        $stripped = preg_replace('/[\x00-\x1F\x7F"\'\\\\\/]/', '', $base) ?? '';
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $stripped) ?? '';
        $safe = ltrim($safe, '.');

        if (strlen($safe) > 180) {
            $safe = substr($safe, 0, 180);
        }

        return $safe !== '' ? $safe : $fallback;
    }

    private static function baseUrl(): string
    {
        return defined('BASE_URL') ? rtrim((string) constant('BASE_URL'), '/') : '';
    }

    private static function extractSafePath(string $target): ?string
    {
        $trimmed = trim($target);
        if ($trimmed === '') {
            return null;
        }

        // Reject control characters (header injection) and backslashes (browser normalization to //)
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $trimmed) === 1) {
            return null;
        }

        // Reject protocol-relative URLs (//evil.com, ///evil.com)
        if (str_starts_with($trimmed, '//')) {
            return null;
        }

        // Root-relative local path
        if (str_starts_with($trimmed, '/')) {
            $parsed = parse_url($trimmed);
            if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host']) || isset($parsed['user'])) {
                return null;
            }

            $path = $parsed['path'] ?? '/';
            if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
                return null;
            }

            $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
            $fragment = isset($parsed['fragment']) && $parsed['fragment'] !== '' ? '#' . $parsed['fragment'] : '';

            return $path . $query . $fragment;
        }

        // Full URL: allow ONLY same-origin http/https matching current HTTP_HOST
        $parsed = parse_url($trimmed);
        if ($parsed === false) {
            return null;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = (string) ($parsed['host'] ?? '');
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '' || isset($parsed['user'])) {
            return null;
        }

        $currentHostHeader = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])
            ? trim($_SERVER['HTTP_HOST'])
            : '';
        if ($currentHostHeader === '') {
            return null;
        }

        $currentParsed = parse_url('http://' . $currentHostHeader);
        if ($currentParsed === false || !isset($currentParsed['host'])) {
            return null;
        }

        $currentHost = (string) $currentParsed['host'];
        $currentPort = $currentParsed['port'] ?? null;
        $targetPort = $parsed['port'] ?? null;

        if (strcasecmp($host, $currentHost) !== 0) {
            return null;
        }

        if ($currentPort !== $targetPort) {
            return null;
        }

        $path = (string) ($parsed['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }

        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';
        $fragment = isset($parsed['fragment']) && $parsed['fragment'] !== '' ? '#' . $parsed['fragment'] : '';

        return $path . $query . $fragment;
    }
}
