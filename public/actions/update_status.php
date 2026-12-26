<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\RequestService;

requireAdmin();

$userId = (int) ($_SESSION['user_id'] ?? 0);
$role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) ? $_SESSION['user_role'] : '';
$listUrl = $role === 'maintenance'
    ? BASE_URL . '/maintenance/requests.php'
    : BASE_URL . '/admin/requests.php';
$viewBase = $role === 'maintenance'
    ? BASE_URL . '/maintenance/request_view.php?id='
    : BASE_URL . '/admin/request_view.php?id=';

if (!Security::isPost()) {
    Security::safeRedirect($listUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$id = Validator::positiveInt($_POST['id'] ?? null);
if ($id === null) {
    $_SESSION['flash_error'] = 'Invalid request ID.';
    Security::safeRedirect($listUrl);
}

$viewUrl = $viewBase . $id;
$status = isset($_POST['status']) && is_string($_POST['status']) ? trim($_POST['status']) : '';
$notes = isset($_POST['notes']) && is_string($_POST['notes']) ? trim($_POST['notes']) : '';
$isInternal = !empty($_POST['is_internal']);

try {
    $requestService = new RequestService($pdo);
    $res = $requestService->updateStatus($id, $userId, $status, $notes, $isInternal);

    if ($res['ok']) {
        $_SESSION['flash_success'] = 'Request status updated successfully.';
    } else {
        $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update request status.');
    }

    Security::safeRedirect($viewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/update_status');
    $_SESSION['flash_error'] = 'An unexpected error occurred while updating the request status.';
    Security::safeRedirect($viewUrl);
}
