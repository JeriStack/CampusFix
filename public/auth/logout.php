<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

use CampusFix\Helpers\Security;
use CampusFix\Services\AuthService;

if (!Security::isPost()) {
    $_SESSION['flash_error'] = 'Invalid logout request. Please use the Logout button.';
    $fallback = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
        ? Security::roleDashboardPath($_SESSION['user_role'])
        : BASE_URL . '/index.php';
    $referer = isset($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])
        ? $_SERVER['HTTP_REFERER']
        : $fallback;

    Security::safeRedirect($referer, $fallback);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
    ? $_POST['csrf_token']
    : null;

Security::verifyCsrfToken($csrfToken, BASE_URL . '/index.php');

$authService = new AuthService($pdo);
$authService->logout();

Security::safeRedirect(BASE_URL . '/index.php');
