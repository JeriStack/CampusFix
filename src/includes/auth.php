<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

use CampusFix\Helpers\Security;
use CampusFix\Services\AuthService;

// 1. Live Session & Active Account Authentication Guard
if (!isset($_SESSION['user_id'])) {
    Security::safeRedirect(BASE_URL . '/auth/login.php');
}

$authService = new AuthService($pdo);
$authenticatedUser = $authService->validateActiveSession();

if ($authenticatedUser === null) {
    $authService->logout();
    Security::safeRedirect(BASE_URL . '/auth/login.php');
}

// 2. Reporter Guard Helper (student, teacher, staff)
if (!function_exists('requireReporter')) {
    function requireReporter(): void
    {
        $role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
            ? $_SESSION['user_role']
            : '';

        if (!in_array($role, ['student', 'teacher', 'staff'], true)) {
            $_SESSION['flash_error'] = 'Access Denied: Reporter account required.';
            Security::safeRedirect(Security::roleDashboardPath($role));
        }
    }
}

// 3. Maintenance Guard Helper (maintenance or admin)
if (!function_exists('requireMaintenance')) {
    function requireMaintenance(): void
    {
        $role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
            ? $_SESSION['user_role']
            : '';

        if ($role !== 'maintenance' && $role !== 'admin') {
            $_SESSION['flash_error'] = 'Access Denied: Maintenance privileges required.';
            Security::safeRedirect(Security::roleDashboardPath($role));
        }
    }
}

// 4. Admin/Maintenance Guard Helper (admin or maintenance)
if (!function_exists('requireAdmin')) {
    function requireAdmin(): void
    {
        $role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
            ? $_SESSION['user_role']
            : '';

        if ($role !== 'admin' && $role !== 'maintenance') {
            $_SESSION['flash_error'] = 'Access Denied: Administrative privileges required.';
            Security::safeRedirect(Security::roleDashboardPath($role));
        }
    }
}

// 5. Super Admin Guard Helper (strictly admin)
if (!function_exists('requireSuperAdmin')) {
    function requireSuperAdmin(): void
    {
        $role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
            ? $_SESSION['user_role']
            : '';

        if ($role !== 'admin') {
            $_SESSION['flash_error'] = 'Access Denied: Super Admin privileges required.';
            Security::safeRedirect(Security::roleDashboardPath($role));
        }
    }
}

// 6. CSRF Protection
if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $token): void
    {
        Security::verifyCsrfToken($token);
    }
}
