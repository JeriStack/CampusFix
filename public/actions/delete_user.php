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

if ($id === $actorId) {
    $_SESSION['flash_error'] = 'You cannot delete your own account.';
    Security::safeRedirect($userViewUrl);
}

try {
    $userService = new UserService($pdo);
    if ($userService->findById($id) === null) {
        $_SESSION['flash_error'] = 'User account not found.';
        Security::safeRedirect($usersListUrl);
    }

    $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    $_SESSION['flash_success'] = 'User account deleted successfully.';
    Security::safeRedirect($usersListUrl);
} catch (PDOException $e) {
    $sqlState = (string) $e->getCode();
    if ($sqlState === '23000') {
        $_SESSION['flash_error'] = 'Cannot delete user with existing maintenance history. Deactivate the account instead.';
        Security::safeRedirect($userViewUrl);
    }

    Logger::exception($e, 'actions/delete_user');
    $_SESSION['flash_error'] = 'Unable to delete user account right now.';
    Security::safeRedirect($userViewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/delete_user');
    $_SESSION['flash_error'] = 'An unexpected error occurred while deleting the user account.';
    Security::safeRedirect($userViewUrl);
}
