<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\RequestService;

$userId = (int) ($_SESSION['user_id'] ?? 0);
$role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) ? $_SESSION['user_role'] : '';

if (!Security::isPost()) {
    Security::safeRedirect(Security::roleDashboardPath($role));
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

if ($role === 'maintenance') {
    $_SESSION['flash_error'] = 'Access Denied: Maintenance staff are not permitted to delete requests.';
    Security::safeRedirect(BASE_URL . '/maintenance/requests.php');
}

$isReporter = in_array($role, ['student', 'teacher', 'staff'], true);
$isAdmin = ($role === 'admin');

if (!$isReporter && !$isAdmin) {
    $_SESSION['flash_error'] = 'Access Denied: You do not have permission to delete requests.';
    Security::safeRedirect(Security::roleDashboardPath($role));
}

$redirectUrl = $isAdmin
    ? BASE_URL . '/admin/requests.php'
    : BASE_URL . '/user/my_requests.php';

$id = Validator::positiveInt($_POST['id'] ?? null);
if ($id === null) {
    $_SESSION['flash_error'] = 'Invalid request ID.';
    Security::safeRedirect($redirectUrl);
}

try {
    $requestService = new RequestService($pdo);

    if ($isAdmin) {
        $res = $requestService->deleteByAdmin($id);
        $successMessage = 'Request deleted successfully.';
    } else {
        $res = $requestService->withdrawPendingByReporter($id, $userId);
        $successMessage = 'Request withdrawn successfully.';
    }

    if ($res['ok']) {
        $_SESSION['flash_success'] = $successMessage;
    } else {
        $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to delete request.');
    }

    Security::safeRedirect($redirectUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/delete_request');
    $_SESSION['flash_error'] = 'An unexpected error occurred while processing the deletion.';
    Security::safeRedirect($redirectUrl);
}
