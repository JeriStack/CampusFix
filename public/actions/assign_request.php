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
$rawAssigned = isset($_POST['assigned_to']) && is_string($_POST['assigned_to'])
    ? trim($_POST['assigned_to'])
    : '';

if ($rawAssigned === '' || $rawAssigned === '0') {
    $assigneeId = null;
} elseif ($rawAssigned === 'self') {
    $assigneeId = $userId;
} else {
    $assigneeId = Validator::positiveInt($rawAssigned);
    if ($assigneeId === null) {
        $_SESSION['flash_error'] = 'Invalid assignee selected.';
        Security::safeRedirect($viewUrl);
    }
}

try {
    $requestService = new RequestService($pdo);

    if ($role === 'maintenance') {
        if ($assigneeId !== null && $assigneeId !== $userId) {
            $_SESSION['flash_error'] = 'Maintenance staff may only claim requests for themselves or release their own assignments.';
            Security::safeRedirect($viewUrl);
        }

        if ($assigneeId === null) {
            $existing = $requestService->findById($id);
            if ($existing === null) {
                $_SESSION['flash_error'] = 'Maintenance request not found.';
                Security::safeRedirect($viewUrl);
            }

            $currentAssignee = isset($existing['assigned_to'])
                ? (int) $existing['assigned_to']
                : null;

            if ($currentAssignee !== null && $currentAssignee !== $userId) {
                $_SESSION['flash_error'] = 'You can only unassign requests currently assigned to you.';
                Security::safeRedirect($viewUrl);
            }
        }
    }

    $res = $requestService->assignTo($id, $userId, $role, $assigneeId);

    if ($res['ok']) {
        $_SESSION['flash_success'] = $assigneeId === null
            ? 'Request unassigned successfully.'
            : 'Request assignment updated successfully.';
    } else {
        $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update request assignment.');
    }

    Security::safeRedirect($viewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/assign_request');
    $_SESSION['flash_error'] = 'An unexpected error occurred while updating the assignment.';
    Security::safeRedirect($viewUrl);
}
