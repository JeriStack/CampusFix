<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\RequestService;

requireReporter();

$formUrl = BASE_URL . '/user/submit_request.php';

if (!Security::isPost()) {
    Security::safeRedirect($formUrl);
}

// Detect oversized multipart requests that exceed PHP post_max_size (8M) before CSRF check,
// because PHP discards both $_POST and $_FILES when post_max_size is exceeded.
$contentLength = isset($_SERVER['CONTENT_LENGTH']) && is_numeric($_SERVER['CONTENT_LENGTH'])
    ? (int) $_SERVER['CONTENT_LENGTH']
    : 0;
if ($contentLength > 0 && $_POST === [] && $_FILES === []) {
    $_SESSION['flash_error'] = 'Uploaded file exceeds maximum allowed size (5 MB).';
    Security::safeRedirect($formUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$userId = (int) ($_SESSION['user_id'] ?? 0);
$categoryId = Validator::positiveInt($_POST['category_id'] ?? null);
$location = isset($_POST['location']) && is_string($_POST['location']) ? $_POST['location'] : '';
$problemTitle = isset($_POST['problem_title']) && is_string($_POST['problem_title']) ? $_POST['problem_title'] : '';
$description = isset($_POST['description']) && is_string($_POST['description']) ? $_POST['description'] : '';
$priority = isset($_POST['priority']) && is_string($_POST['priority']) && trim($_POST['priority']) !== ''
    ? trim($_POST['priority'])
    : 'Medium';
$uploadedFile = isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : null;

if ($categoryId === null) {
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = 'Please select a valid maintenance category.';
    Security::safeRedirect($formUrl);
}

try {
    $requestService = new RequestService($pdo);
    $res = $requestService->create(
        $userId,
        $categoryId,
        $location,
        $problemTitle,
        $description,
        $priority,
        $uploadedFile
    );

    if ($res['ok'] && isset($res['id'], $res['request_number'])) {
        Security::clearOldInput();
        $_SESSION['flash_success'] = "Request {$res['request_number']} submitted successfully.";
        Security::safeRedirect(BASE_URL . '/user/request_view.php?id=' . $res['id']);
    }

    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to submit your request.');
    Security::safeRedirect($formUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/submit_request');
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = 'An unexpected error occurred while submitting your request.';
    Security::safeRedirect($formUrl);
}
