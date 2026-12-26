<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\RequestService;

requireReporter();

$listUrl = BASE_URL . '/user/my_requests.php';

if (!Security::isPost()) {
    Security::safeRedirect($listUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$userId = (int) ($_SESSION['user_id'] ?? 0);
$id = Validator::positiveInt($_POST['id'] ?? null);

if ($id === null) {
    $_SESSION['flash_error'] = 'Invalid request ID.';
    Security::safeRedirect($listUrl);
}

$viewUrl = BASE_URL . '/user/request_view.php?id=' . $id;
$categoryId = Validator::positiveInt($_POST['category_id'] ?? null);
$location = isset($_POST['location']) && is_string($_POST['location']) ? $_POST['location'] : '';
$problemTitle = isset($_POST['problem_title']) && is_string($_POST['problem_title']) ? $_POST['problem_title'] : '';
$description = isset($_POST['description']) && is_string($_POST['description']) ? $_POST['description'] : '';
$priority = isset($_POST['priority']) && is_string($_POST['priority']) && trim($_POST['priority']) !== ''
    ? trim($_POST['priority'])
    : 'Medium';

if ($categoryId === null) {
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = 'Please select a valid maintenance category.';
    Security::safeRedirect($viewUrl);
}

try {
    $requestService = new RequestService($pdo);
    $res = $requestService->updatePendingByReporter(
        $id,
        $userId,
        $categoryId,
        $location,
        $problemTitle,
        $description,
        $priority
    );

    if ($res['ok']) {
        Security::clearOldInput();
        $_SESSION['flash_success'] = 'Request updated successfully.';
    } else {
        Security::flashOldInput($_POST);
        $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update request.');
    }

    Security::safeRedirect($viewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/update_request');
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = 'An unexpected error occurred while updating your request.';
    Security::safeRedirect($viewUrl);
}
