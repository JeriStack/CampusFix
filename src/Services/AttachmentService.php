<?php

declare(strict_types=1);

namespace CampusFix\Services;

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Validator;
use PDO;
use Throwable;

final class AttachmentService
{
    private readonly string $uploadRoot;

    public function __construct(
        private readonly PDO $pdo,
        ?string $uploadRoot = null
    ) {
        $defaultRoot = \defined('UPLOAD_ROOT')
            ? (string) \UPLOAD_ROOT
            : dirname(__DIR__, 2) . '/storage/uploads/requests';
        $this->uploadRoot = rtrim($uploadRoot ?? $defaultRoot, '/\\');
    }

    /**
     * Validate and store an uploaded image for a maintenance request outside public/.
     *
     * @param array<string, mixed> $file
     * @return array{ok: bool, id?: int, path?: string, error?: string}
     */
    public function storeForRequest(int $requestId, int $uploadedBy, array $file): array
    {
        if ($requestId <= 0 || $uploadedBy <= 0) {
            return ['ok' => false, 'error' => 'Invalid request or uploader reference.'];
        }

        $validation = Validator::validateUploadedImage($file);
        if (!$validation['ok']) {
            return [
                'ok'    => false,
                'error' => (string) ($validation['error'] ?? 'Invalid image upload.'),
            ];
        }

        $tmpName = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
        $extension = (string) ($validation['extension'] ?? '');
        $mimeType = (string) ($validation['mime'] ?? '');
        $originalName = basename((string) ($validation['original_name'] ?? 'upload'));
        $originalName = mb_substr($originalName !== '' ? $originalName : 'upload', 0, 255);
        $fileSize = (int) ($validation['size'] ?? 0);

        if ($tmpName === '' || $extension === '' || $mimeType === '') {
            return ['ok' => false, 'error' => 'Uploaded image metadata is incomplete.'];
        }

        if (!is_dir($this->uploadRoot) && !mkdir($this->uploadRoot, 0750, true) && !is_dir($this->uploadRoot)) {
            return ['ok' => false, 'error' => 'Upload storage directory is unavailable.'];
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
        $destPath = $this->uploadRoot . DIRECTORY_SEPARATOR . $fileName;

        if (!move_uploaded_file($tmpName, $destPath)) {
            return ['ok' => false, 'error' => 'Failed to save uploaded image.'];
        }

        $storedRelativePath = 'storage/uploads/requests/' . $fileName;

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO attachments
                    (request_id, original_name, file_name, file_path, mime_type, file_size, uploaded_by)
                 VALUES
                    (:request_id, :original_name, :file_name, :file_path, :mime_type, :file_size, :uploaded_by)'
            );
            $stmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $stmt->bindValue(':original_name', $originalName);
            $stmt->bindValue(':file_name', $fileName);
            $stmt->bindValue(':file_path', $storedRelativePath);
            $stmt->bindValue(':mime_type', $mimeType);
            $stmt->bindValue(':file_size', $fileSize, PDO::PARAM_INT);
            $stmt->bindValue(':uploaded_by', $uploadedBy, PDO::PARAM_INT);
            $stmt->execute();

            return [
                'ok'   => true,
                'id'   => (int) $this->pdo->lastInsertId(),
                'path' => $destPath,
            ];
        } catch (Throwable $e) {
            $this->safeUnlinkPath($destPath);
            Logger::exception($e, 'AttachmentService::storeForRequest');

            return ['ok' => false, 'error' => 'Failed to record uploaded attachment.'];
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForRequest(int $requestId): array
    {
        if ($requestId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            'SELECT
                a.id,
                a.request_id,
                a.original_name,
                a.file_name,
                a.file_path,
                a.mime_type,
                a.file_size,
                a.uploaded_by,
                a.created_at,
                u.full_name AS uploader_name
             FROM attachments a
             LEFT JOIN users u ON u.id = a.uploaded_by
             WHERE a.request_id = :request_id
             ORDER BY a.created_at ASC, a.id ASC'
        );
        $stmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * Authorize attachment access strictly for admin, maintenance, or the request owner.
     *
     * @return array<string, mixed>|null
     */
    public function findAuthorized(int $attachmentId, int $viewerId, string $viewerRole): ?array
    {
        if ($attachmentId <= 0 || $viewerId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT
                a.id,
                a.request_id,
                a.original_name,
                a.file_name,
                a.file_path,
                a.mime_type,
                a.file_size,
                a.uploaded_by,
                a.created_at,
                mr.user_id AS request_owner_id
             FROM attachments a
             INNER JOIN maintenance_requests mr ON mr.id = a.request_id
             WHERE a.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $attachmentId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $isPrivileged = in_array($viewerRole, ['admin', 'maintenance'], true);
        $isOwner = (int) $row['request_owner_id'] === $viewerId;
        if (!$isPrivileged && !$isOwner) {
            return null;
        }

        $resolvedPath = $this->resolveSafePath((string) $row['file_name']);
        if ($resolvedPath !== null) {
            $row['resolved_path'] = $resolvedPath;
        }

        return $row;
    }

    /**
     * Safely unlink all stored files belonging to a maintenance request.
     */
    public function deleteFilesForRequest(int $requestId): void
    {
        if ($requestId <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'SELECT file_name FROM attachments WHERE request_id = :request_id'
        );
        $stmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $fileName = basename((string) ($row['file_name'] ?? ''));
            if ($fileName === '') {
                continue;
            }
            $candidate = $this->uploadRoot . DIRECTORY_SEPARATOR . $fileName;
            $this->safeUnlinkPath($candidate);
        }
    }

    /**
     * Resolve an attachment filename and verify realpath containment inside UPLOAD_ROOT.
     */
    public function resolveSafePath(string $fileName): ?string
    {
        $cleanName = basename($fileName);
        if ($cleanName === '' || $cleanName !== $fileName) {
            return null;
        }

        $rootReal = realpath($this->uploadRoot);
        if ($rootReal === false) {
            return null;
        }

        $candidate = $rootReal . DIRECTORY_SEPARATOR . $cleanName;
        $fileReal = realpath($candidate);
        if ($fileReal === false || !is_file($fileReal)) {
            return null;
        }

        $rootPrefix = rtrim($rootReal, '/\\') . DIRECTORY_SEPARATOR;
        if (!str_starts_with($fileReal, $rootPrefix)) {
            return null;
        }

        return $fileReal;
    }

    /**
     * Unlink a file only if its realpath strictly stays inside UPLOAD_ROOT.
     */
    public function safeUnlinkPath(string $path): bool
    {
        $rootReal = realpath($this->uploadRoot);
        $fileReal = realpath($path);

        if ($rootReal === false || $fileReal === false || !is_file($fileReal)) {
            return false;
        }

        $rootPrefix = rtrim($rootReal, '/\\') . DIRECTORY_SEPARATOR;
        if (!str_starts_with($fileReal, $rootPrefix)) {
            return false;
        }

        return @unlink($fileReal);
    }
}
