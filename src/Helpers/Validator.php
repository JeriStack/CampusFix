<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

final class Validator
{
    /** @var array<string, string> */
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    public static function positiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }

        $parsed = filter_var($trimmed, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return is_int($parsed) ? $parsed : null;
    }

    public static function requiredString(mixed $value, int $minLen = 1, int $maxLen = 255): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        $length = mb_strlen($trimmed, 'UTF-8');

        if ($length < $minLen || $length > $maxLen) {
            return null;
        }

        return $trimmed;
    }

    public static function email(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = strtolower(trim($value));
        if ($trimmed === '' || strlen($trimmed) > 255) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return null;
        }

        return filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false ? $trimmed : null;
    }

    public static function password(string $value, int $minLen = 8, int $maxLen = 128): bool
    {
        if ($minLen < 1 || $maxLen < $minLen) {
            return false;
        }

        $length = mb_strlen($value, 'UTF-8');

        return $length >= $minLen && $length <= $maxLen;
    }

    /**
     * @param array<int|string, string> $allowed
     */
    public static function inAllowlist(mixed $value, array $allowed): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return in_array($trimmed, $allowed, true) ? $trimmed : null;
    }

    /**
     * @param array<string, mixed> $file
     * @return array{ok: bool, error?: string, mime?: string, extension?: string, original_name?: string, size?: int}
     */
    public static function validateUploadedImage(array $file, int $maxBytes = 5242880): array
    {
        if (
            !isset($file['error'], $file['tmp_name'], $file['name'])
            || !is_int($file['error'])
            || !is_string($file['tmp_name'])
            || !is_string($file['name'])
        ) {
            return ['ok' => false, 'error' => 'Invalid file upload payload.'];
        }

        $errorCode = $file['error'];
        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'No file was uploaded.'];
        }

        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'Uploaded image exceeds the maximum allowed file size.'];
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File upload failed. Please try again.'];
        }

        $tmpName = $file['tmp_name'];
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['ok' => false, 'error' => 'Invalid uploaded file source.'];
        }

        $actualSize = filesize($tmpName);
        if ($actualSize === false || $actualSize <= 0) {
            return ['ok' => false, 'error' => 'Uploaded image file is empty.'];
        }

        if ($actualSize > $maxBytes) {
            $maxMb = round($maxBytes / 1048576, 1);

            return ['ok' => false, 'error' => sprintf('Image must be %.1f MB or smaller.', $maxMb)];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpName);
        if (!is_string($detectedMime) || !isset(self::ALLOWED_IMAGE_MIMES[$detectedMime])) {
            return ['ok' => false, 'error' => 'Only JPG, PNG, GIF, and WebP images are allowed.'];
        }

        $imageInfo = @getimagesize($tmpName);
        if (
            $imageInfo === false
            || $imageInfo[0] <= 0
            || $imageInfo[1] <= 0
            || $imageInfo['mime'] !== $detectedMime
        ) {
            return ['ok' => false, 'error' => 'Uploaded file is not a valid image.'];
        }

        $extension = self::ALLOWED_IMAGE_MIMES[$detectedMime];
        $originalName = basename(str_replace('\\', '/', $file['name']));
        $originalName = preg_replace('/[\x00-\x1F\x7F]/', '', $originalName) ?? '';
        $originalName = trim($originalName);

        if ($originalName === '') {
            $originalName = 'upload.' . $extension;
        } elseif (mb_strlen($originalName, 'UTF-8') > 255) {
            $originalName = mb_substr($originalName, 0, 255, 'UTF-8');
        }

        return [
            'ok' => true,
            'mime' => $detectedMime,
            'extension' => $extension,
            'original_name' => $originalName,
            'size' => $actualSize,
        ];
    }
}
