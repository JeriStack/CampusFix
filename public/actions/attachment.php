<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\AttachmentService;

$sendPlainError = static function (int $statusCode, string $message): never {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $message;
    exit();
};

$id = Validator::positiveInt($_GET['id'] ?? null);
if ($id === null) {
    $sendPlainError(404, 'Attachment not found.');
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) ? $_SESSION['user_role'] : '';

try {
    $attachmentService = new AttachmentService($pdo);
    $attachment = $attachmentService->findAuthorized($id, $userId, $role);

    if ($attachment === null) {
        $sendPlainError(404, 'Attachment not found or access denied.');
    }

    $fileName = isset($attachment['file_name']) && is_string($attachment['file_name'])
        ? basename($attachment['file_name'])
        : '';
    if ($fileName === '') {
        $sendPlainError(404, 'Attachment file not found.');
    }

    $uploadRootReal = realpath((string) UPLOAD_ROOT);
    if ($uploadRootReal === false) {
        $sendPlainError(404, 'Attachment storage unavailable.');
    }

    $candidatePath = isset($attachment['resolved_path']) && is_string($attachment['resolved_path'])
        ? $attachment['resolved_path']
        : $uploadRootReal . DIRECTORY_SEPARATOR . $fileName;

    $fileReal = realpath($candidatePath);
    $rootPrefix = rtrim($uploadRootReal, '/\\') . DIRECTORY_SEPARATOR;

    if (
        $fileReal === false
        || !str_starts_with($fileReal, $rootPrefix)
        || !is_file($fileReal)
        || !is_readable($fileReal)
    ) {
        $sendPlainError(404, 'Attachment file not found.');
    }

    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $mime = isset($attachment['mime_type']) && is_string($attachment['mime_type'])
        ? trim($attachment['mime_type'])
        : '';
    $isSafeImage = in_array($mime, $allowedMimes, true);
    if (!$isSafeImage) {
        $mime = 'application/octet-stream';
    }

    $rawOriginalName = isset($attachment['original_name']) && is_string($attachment['original_name'])
        ? $attachment['original_name']
        : $fileName;
    $sanitizedName = Security::sanitizeHeaderFilename($rawOriginalName, 'attachment');
    $disposition = $isSafeImage ? 'inline' : 'attachment';

    $fileSize = filesize($fileReal);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Disposition: ' . $disposition . '; filename="' . $sanitizedName . '"');
    if (is_int($fileSize)) {
        header('Content-Length: ' . $fileSize);
    }

    readfile($fileReal);
    exit();
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/attachment');
    $sendPlainError(500, 'Unable to stream attachment right now.');
}
