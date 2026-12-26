<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\UserService;

requireSuperAdmin();

$usersListUrl = BASE_URL . '/admin/users.php';

if (!Security::isPost()) {
    Security::safeRedirect($usersListUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$id = Validator::positiveInt($_POST['id'] ?? null);
if ($id === null) {
    $_SESSION['flash_error'] = 'Invalid user ID.';
    Security::safeRedirect($usersListUrl);
}

$userViewUrl = BASE_URL . '/admin/user_view.php?id=' . $id;
$actorId = (int) ($_SESSION['user_id'] ?? 0);
$action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

try {
    $userService = new UserService($pdo);

    if ($action === 'set_status') {
        $status = isset($_POST['status']) && is_string($_POST['status']) ? trim($_POST['status']) : '';
        $res = $userService->setStatus($id, $actorId, $status);

        if ($res['ok']) {
            $_SESSION['flash_success'] = $status === 'active'
                ? 'User account reactivated successfully.'
                : 'User account deactivated successfully.';
        } else {
            $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update user account status.');
        }
    } else {
        $_SESSION['flash_error'] = 'Invalid user management action.';
    }

    Security::safeRedirect($userViewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/manage_user');
    $_SESSION['flash_error'] = 'An unexpected error occurred while updating the user account.';
    Security::safeRedirect($userViewUrl);
}
