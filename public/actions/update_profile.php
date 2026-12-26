<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Services\UserService;

$profileUrl = BASE_URL . '/profile.php';

if (!Security::isPost()) {
    Security::safeRedirect($profileUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$userId = (int) ($_SESSION['user_id'] ?? 0);
$action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

try {
    $userService = new UserService($pdo);

    if ($action === 'update_name') {
        $fullName = isset($_POST['full_name']) && is_string($_POST['full_name']) ? $_POST['full_name'] : '';
        $res = $userService->updateProfile($userId, $fullName);

        if ($res['ok']) {
            $_SESSION['full_name'] = (string) ($res['full_name'] ?? trim($fullName));
            Security::clearOldInput();
            $_SESSION['flash_success'] = 'Profile display name updated successfully.';
        } else {
            Security::flashOldInput($_POST);
            $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update display name.');
        }
    } elseif ($action === 'change_password') {
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password'])
            ? $_POST['current_password']
            : '';
        $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password'])
            ? $_POST['new_password']
            : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
            ? $_POST['confirm_password']
            : '';

        $res = $userService->changePassword($userId, $currentPassword, $newPassword, $confirmPassword);

        if ($res['ok']) {
            Security::clearOldInput();
            $_SESSION['flash_success'] = 'Password updated successfully.';
        } else {
            $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update password.');
        }
    } else {
        $_SESSION['flash_error'] = 'Invalid profile action.';
    }
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/update_profile');
    $_SESSION['flash_error'] = 'An unexpected error occurred while updating your profile.';
}

Security::safeRedirect($profileUrl);
