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
$newRole = isset($_POST['role']) && is_string($_POST['role']) ? trim($_POST['role']) : '';

try {
    $userService = new UserService($pdo);
    $res = $userService->updateRole($id, $actorId, $newRole);

    if ($res['ok']) {
        $_SESSION['flash_success'] = 'User role updated successfully.';
    } else {
        $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update user role.');
    }

    Security::safeRedirect($userViewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/update_user_role');
    $_SESSION['flash_error'] = 'An unexpected error occurred while updating the user role.';
    Security::safeRedirect($userViewUrl);
}
