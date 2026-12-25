<?php

require_once dirname(__DIR__, 2) . '/config/database.php';

// 1. Basic Authentication Guard
// If the user is not logged in, redirect them to the login page.
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/auth/login.php');
    exit();
}

// 2. Admin/Maintenance Guard Helper
// Checks if the logged-in user has admin or maintenance privileges
if (!function_exists('requireAdmin')) {
    function requireAdmin(): void
    {
        if (
            !isset($_SESSION['user_role']) ||
            ($_SESSION['user_role'] !== 'admin' && $_SESSION['user_role'] !== 'maintenance')
        ) {
            header('Location: ' . BASE_URL . '/user/dashboard.php');
            exit();
        }
    }
}

// 2b. Super Admin Guard Helper
// Checks if the logged-in user is strictly an 'admin'
if (!function_exists('requireSuperAdmin')) {
    function requireSuperAdmin(): void
    {
        if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
            $_SESSION['flash_error'] = 'Access Denied: Super Admin privileges required.';
            $fallback = (($_SESSION['user_role'] ?? '') === 'maintenance')
                ? BASE_URL . '/admin/dashboard.php'
                : BASE_URL . '/user/dashboard.php';
            header('Location: ' . $fallback);
            exit();
        }
    }
}

// 3. CSRF Protection
if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(string $token): void
    {
        if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            $_SESSION['flash_error'] = 'Invalid CSRF token. Please try again.';

            $redirect = BASE_URL . '/index.php';
            $referer = $_SERVER['HTTP_REFERER'] ?? '';
            if ($referer !== '') {
                $refererHost = parse_url($referer, PHP_URL_HOST);
                $currentHost = $_SERVER['HTTP_HOST'] ?? '';
                $currentHostWithoutPort = explode(':', $currentHost)[0];
                if ($refererHost !== null && strcasecmp($refererHost, $currentHostWithoutPort) === 0) {
                    $path = parse_url($referer, PHP_URL_PATH) ?: '/';
                    $query = parse_url($referer, PHP_URL_QUERY);
                    $redirect = $path . ($query ? '?' . $query : '');
                }
            }

            header('Location: ' . $redirect);
            exit();
        }
    }
}
