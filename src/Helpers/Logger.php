<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

final class Logger
{
    private const REDACT_PATTERN = '/password|passwd|token|secret|csrf|authorization|cookie|api_?key/i';

    /**
     * @param array<string, mixed> $context
     */
    public static function error(string $message, array $context = []): void
    {
        $sanitizedContext = self::redact($context);
        $record = [
            'timestamp' => gmdate('c'),
            'level' => 'ERROR',
            'message' => $message,
            'context' => $sanitizedContext,
        ];

        $encoded = json_encode(
            $record,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
        $line = is_string($encoded)
            ? $encoded
            : sprintf('[%s] ERROR: %s', gmdate('c'), $message);

        self::writeLine($line);
    }

    public static function exception(\Throwable $e, string $context = ''): void
    {
        $payload = [
            'exception' => $e::class,
            'code' => $e->getCode(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ];

        if ($context !== '') {
            $payload['context'] = $context;
        }

        self::error($e->getMessage(), $payload);
    }

    private static function redact(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::REDACT_PATTERN, $key) === 1) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $sanitized;
    }

    private static function writeLine(string $line): void
    {
        try {
            $logRoot = defined('LOG_ROOT') ? (string) constant('LOG_ROOT') : '';
            if ($logRoot !== '') {
                if (!is_dir($logRoot)) {
                    @mkdir($logRoot, 0775, true);
                }

                if (is_dir($logRoot)) {
                    $logFile = rtrim($logRoot, '/\\') . '/app.log';
                    $written = @file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
                    if ($written !== false) {
                        return;
                    }
                }
            }
        } catch (\Throwable) {
            // Fall back to PHP's system error log below.
        }

        error_log($line);
    }
}
