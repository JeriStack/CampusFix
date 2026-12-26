<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\AttachmentService;
use CampusFix\Services\AuthService;
use CampusFix\Services\RequestService;

$acceptHeader = isset($_SERVER['HTTP_ACCEPT']) && is_string($_SERVER['HTTP_ACCEPT'])
    ? $_SERVER['HTTP_ACCEPT']
    : '';
$requestedWith = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && is_string($_SERVER['HTTP_X_REQUESTED_WITH'])
    ? $_SERVER['HTTP_X_REQUESTED_WITH']
    : '';
$isJsonRequest = str_contains(strtolower($acceptHeader), 'application/json')
    || strtolower($requestedWith) === 'xmlhttprequest';

/**
 * @param array<string, mixed> $payload
 */
$sendJson = static function (int $statusCode, array $payload): never {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit();
};

if ($isJsonRequest) {
    $authService = new AuthService($pdo);
    $activeUser = isset($_SESSION['user_id']) ? $authService->validateActiveSession() : null;
    if ($activeUser === null) {
        if (isset($_SESSION['user_id'])) {
            $authService->logout();
        }
        $sendJson(401, [
            'ok' => false,
            'error' => 'Your session has expired. Please sign in again.',
            'redirect' => BASE_URL . '/auth/login.php',
        ]);
    }
    if (!in_array((string) $activeUser['role'], ['student', 'teacher', 'staff'], true)) {
        $sendJson(403, [
            'ok' => false,
            'error' => 'Access Denied: Reporter account required.',
        ]);
    }
} else {
    require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
    requireReporter();
}

$listUrl = BASE_URL . '/user/my_requests.php';

if (!Security::isPost()) {
    if ($isJsonRequest) {
        $sendJson(405, [
            'ok' => false,
            'error' => 'Method not allowed.',
            'csrf_token' => Security::csrfToken(),
        ]);
    }
    Security::safeRedirect($listUrl);
}

// Detect oversized multipart requests that exceed PHP post_max_size before CSRF check,
// because PHP discards both $_POST and $_FILES when post_max_size is exceeded.
$contentLength = isset($_SERVER['CONTENT_LENGTH']) && is_numeric($_SERVER['CONTENT_LENGTH'])
    ? (int) $_SERVER['CONTENT_LENGTH']
    : 0;
$postMaxRaw = (string) ini_get('post_max_size');
$postMaxBytes = $postMaxRaw !== '' ? ini_parse_quantity($postMaxRaw) : 0;
if ($postMaxBytes > 0 && $contentLength > $postMaxBytes && $_POST === [] && $_FILES === []) {
    $oversizeError = 'Uploaded photos exceed the maximum allowed size.';
    if ($isJsonRequest) {
        $sendJson(413, [
            'ok' => false,
            'error' => $oversizeError,
            'csrf_token' => Security::csrfToken(),
        ]);
    }
    $_SESSION['flash_error'] = $oversizeError;
    $referer = isset($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])
        ? trim($_SERVER['HTTP_REFERER'])
        : '';
    Security::safeRedirect($referer !== '' ? $referer : $listUrl, $listUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
if ($isJsonRequest) {
    $sessionCsrf = Security::csrfToken();
    if ($csrfToken === null || !hash_equals($sessionCsrf, $csrfToken)) {
        $sendJson(403, [
            'ok' => false,
            'error' => 'Your session token expired. Please try submitting again.',
            'csrf_token' => $sessionCsrf,
        ]);
    }
} else {
    verifyCsrfToken($csrfToken);
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$id = Validator::positiveInt($_POST['id'] ?? null);

if ($id === null) {
    $idError = 'Invalid request ID.';
    if ($isJsonRequest) {
        $sendJson(422, [
            'ok' => false,
            'error' => $idError,
            'csrf_token' => Security::csrfToken(),
        ]);
    }
    $_SESSION['flash_error'] = $idError;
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
    $categoryError = 'Please select a valid maintenance category.';
    if ($isJsonRequest) {
        $sendJson(422, [
            'ok' => false,
            'error' => $categoryError,
            'csrf_token' => Security::csrfToken(),
        ]);
    }
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = $categoryError;
    Security::safeRedirect($viewUrl);
}

/** @var list<int> $removeAttachmentIds */
$removeAttachmentIds = [];
if (isset($_POST['remove_attachment_ids']) && is_array($_POST['remove_attachment_ids'])) {
    foreach ($_POST['remove_attachment_ids'] as $rawAttachmentId) {
        $parsedAttachmentId = Validator::positiveInt($rawAttachmentId);
        if ($parsedAttachmentId !== null) {
            $removeAttachmentIds[] = $parsedAttachmentId;
        }
    }
}
$removeAttachmentIds = array_values(array_unique($removeAttachmentIds));

$multiFiles = isset($_FILES['images']) && is_array($_FILES['images']) ? $_FILES['images'] : null;
$singleFile = isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : null;
$uploadedFiles = AttachmentService::normalizeUploadedFiles($multiFiles, $singleFile);

try {
    $requestService = new RequestService($pdo);
    $res = $requestService->updatePendingByReporter(
        $id,
        $userId,
        $categoryId,
        $location,
        $problemTitle,
        $description,
        $priority,
        $uploadedFiles,
        $removeAttachmentIds
    );

    if ($res['ok']) {
        Security::clearOldInput();
        $_SESSION['flash_success'] = 'Request updated successfully.';
        if ($isJsonRequest) {
            $sendJson(200, [
                'ok' => true,
                'id' => $id,
                'redirect' => $viewUrl,
            ]);
        }
        Security::safeRedirect($viewUrl);
    }

    $errorMessage = (string) ($res['error'] ?? 'Unable to update request.');
    if ($isJsonRequest) {
        $sendJson(422, [
            'ok' => false,
            'error' => $errorMessage,
            'csrf_token' => Security::csrfToken(),
        ]);
    }
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = $errorMessage;
    Security::safeRedirect($viewUrl);
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/update_request');
    $unexpectedError = 'An unexpected error occurred while updating your request.';
    if ($isJsonRequest) {
        $sendJson(500, [
            'ok' => false,
            'error' => $unexpectedError,
            'csrf_token' => Security::csrfToken(),
        ]);
    }
    Security::flashOldInput($_POST);
    $_SESSION['flash_error'] = $unexpectedError;
    Security::safeRedirect($viewUrl);
}
