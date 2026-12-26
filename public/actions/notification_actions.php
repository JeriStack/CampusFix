<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\NotificationService;

$defaultReturn = BASE_URL . '/notifications.php';

if (!Security::isPost()) {
    Security::safeRedirect($defaultReturn);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$userId = (int) ($_SESSION['user_id'] ?? 0);
$action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';
$returnTo = isset($_POST['return_to']) && is_string($_POST['return_to']) ? $_POST['return_to'] : '';

try {
    $notificationService = new NotificationService($pdo);

    if ($action === 'mark_read') {
        $id = Validator::positiveInt($_POST['id'] ?? null);
        if ($id === null) {
            $_SESSION['flash_error'] = 'Invalid notification ID.';
        } elseif ($notificationService->markRead($id, $userId)) {
            $_SESSION['flash_success'] = 'Notification marked as read.';
        } else {
            $_SESSION['flash_error'] = 'Notification not found or access denied.';
        }
    } elseif ($action === 'mark_all_read') {
        $markedCount = $notificationService->markAllRead($userId);
        $_SESSION['flash_success'] = $markedCount > 0
            ? "Marked {$markedCount} notification(s) as read."
            : 'All notifications are already read.';
    } else {
        $_SESSION['flash_error'] = 'Invalid notification action.';
    }
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/notification_actions');
    $_SESSION['flash_error'] = 'Unable to update notifications right now.';
}

Security::safeRedirect($returnTo, $defaultReturn);
