<?php

declare(strict_types=1);

namespace CampusFix\Helpers;

use PDO;
use RuntimeException;

final class RequestNumber
{
    private const MAX_COLLISION_RETRIES = 25;

    /**
     * Generate a unique request number in MR-YYYY-NNNNN format.
     */
    public static function generate(PDO $pdo, ?int $year = null, int $attempt = 0): string
    {
        $targetYear = $year ?? (int) date('Y');
        $prefix = sprintf('MR-%04d-', $targetYear);

        $stmt = $pdo->prepare(
            'SELECT MAX(CAST(SUBSTRING(request_number, 9) AS UNSIGNED)) AS max_seq
             FROM maintenance_requests
             WHERE request_number LIKE :prefix'
        );
        $stmt->execute([':prefix' => $prefix . '%']);
        $maxSeq = $stmt->fetchColumn();

        $nextSeq = ($maxSeq !== false && $maxSeq !== null ? (int) $maxSeq : 0) + 1 + max(0, $attempt);

        $checkStmt = $pdo->prepare(
            'SELECT 1 FROM maintenance_requests WHERE request_number = :request_number LIMIT 1'
        );

        for ($i = 0; $i < self::MAX_COLLISION_RETRIES; $i++) {
            $candidate = sprintf('%s%05d', $prefix, $nextSeq + $i);
            $checkStmt->execute([':request_number' => $candidate]);
            if ($checkStmt->fetchColumn() === false) {
                return $candidate;
            }
        }

        throw new RuntimeException('Unable to generate a unique maintenance request number.');
    }
}
