<?php

declare(strict_types=1);

namespace CampusFix\Services;

use DateTimeImmutable;
use PDO;

final class ReportService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Build maintenance analytics summary for an optional inclusive date window.
     *
     * @return array{
     *     totals: array{total: int, pending: int, in_progress: int, completed: int},
     *     by_status: list<array{status: string, count: int}>,
     *     by_category: list<array{category_id: int, category_name: string, total: int, pending: int, in_progress: int, completed: int}>,
     *     top_locations: list<array{location: string, total: int, open_count: int}>,
     *     monthly_trend: list<array{month: string, total: int, completed: int}>,
     *     worker_stats: list<array{worker_id: int, full_name: string, role: string, completed_count: int, assigned_open_count: int}>
     * }
     */
    public function summary(?string $dateFrom = null, ?string $dateTo = null): array
    {
        [$startBound, $endBound] = $this->normalizeDateBounds($dateFrom, $dateTo);

        // 1. Totals
        [$whereSql, $params] = $this->buildDateClause('mr.created_at', $startBound, $endBound, 'tot');
        $totalsStmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN mr.status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending,
                COALESCE(SUM(CASE WHEN mr.status = 'In Progress' THEN 1 ELSE 0 END), 0) AS in_progress,
                COALESCE(SUM(CASE WHEN mr.status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed
             FROM maintenance_requests mr
             {$whereSql}"
        );
        $totalsStmt->execute($params);
        $totRow = $totalsStmt->fetch(PDO::FETCH_ASSOC);
        $totals = [
            'total'       => is_array($totRow) ? (int) ($totRow['total'] ?? 0) : 0,
            'pending'     => is_array($totRow) ? (int) ($totRow['pending'] ?? 0) : 0,
            'in_progress' => is_array($totRow) ? (int) ($totRow['in_progress'] ?? 0) : 0,
            'completed'   => is_array($totRow) ? (int) ($totRow['completed'] ?? 0) : 0,
        ];

        $byStatus = [
            ['status' => 'Pending', 'count' => $totals['pending']],
            ['status' => 'In Progress', 'count' => $totals['in_progress']],
            ['status' => 'Completed', 'count' => $totals['completed']],
        ];

        // 2. By Category
        [$catJoinFilter, $catParams] = $this->buildAndDateClause('mr.created_at', $startBound, $endBound, 'cat');
        $catStmt = $this->pdo->prepare(
            "SELECT
                c.id AS category_id,
                c.name AS category_name,
                COUNT(mr.id) AS total,
                COALESCE(SUM(CASE WHEN mr.status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending,
                COALESCE(SUM(CASE WHEN mr.status = 'In Progress' THEN 1 ELSE 0 END), 0) AS in_progress,
                COALESCE(SUM(CASE WHEN mr.status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed
             FROM categories c
             LEFT JOIN maintenance_requests mr ON mr.category_id = c.id {$catJoinFilter}
             GROUP BY c.id, c.name
             ORDER BY total DESC, c.name ASC"
        );
        $catStmt->execute($catParams);
        $byCategory = [];
        foreach ($catStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byCategory[] = [
                'category_id'   => (int) $row['category_id'],
                'category_name' => (string) $row['category_name'],
                'total'         => (int) $row['total'],
                'pending'       => (int) $row['pending'],
                'in_progress'   => (int) $row['in_progress'],
                'completed'     => (int) $row['completed'],
            ];
        }

        // 3. Top 10 Locations
        [$locWhere, $locParams] = $this->buildDateClause('mr.created_at', $startBound, $endBound, 'loc');
        $locStmt = $this->pdo->prepare(
            "SELECT
                mr.location,
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN mr.status <> 'Completed' THEN 1 ELSE 0 END), 0) AS open_count
             FROM maintenance_requests mr
             {$locWhere}
             GROUP BY mr.location
             ORDER BY total DESC, mr.location ASC
             LIMIT 10"
        );
        $locStmt->execute($locParams);
        $topLocations = [];
        foreach ($locStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $topLocations[] = [
                'location'   => (string) $row['location'],
                'total'      => (int) $row['total'],
                'open_count' => (int) $row['open_count'],
            ];
        }

        // 4. Monthly trend (last 6 calendar months ending at dateTo or today)
        $anchor = $endBound !== null
            ? (new DateTimeImmutable($endBound))->modify('-1 day')
            : new DateTimeImmutable('today');
        $monthAnchor = new DateTimeImmutable($anchor->format('Y-m-01 00:00:00'));
        $sixMonthsStart = $monthAnchor->modify('-5 months');
        $sixMonthsEnd = $monthAnchor->modify('+1 month');

        $trendStart = $startBound !== null && $startBound > $sixMonthsStart->format('Y-m-d H:i:s')
            ? $startBound
            : $sixMonthsStart->format('Y-m-d H:i:s');
        $trendEnd = $endBound !== null && $endBound < $sixMonthsEnd->format('Y-m-d H:i:s')
            ? $endBound
            : $sixMonthsEnd->format('Y-m-d H:i:s');

        /** @var array<string, array{total: int, completed: int}> $trendMap */
        $trendMap = [];
        if ($trendStart < $trendEnd) {
            $trendStmt = $this->pdo->prepare(
                "SELECT
                    DATE_FORMAT(mr.created_at, '%Y-%m') AS month,
                    COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN mr.status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed
                 FROM maintenance_requests mr
                 WHERE mr.created_at >= :trend_start
                   AND mr.created_at < :trend_end
                 GROUP BY DATE_FORMAT(mr.created_at, '%Y-%m')
                 ORDER BY month ASC"
            );
            $trendStmt->execute([
                ':trend_start' => $trendStart,
                ':trend_end'   => $trendEnd,
            ]);

            foreach ($trendStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $monthKey = (string) $row['month'];
                $trendMap[$monthKey] = [
                    'total'     => (int) $row['total'],
                    'completed' => (int) $row['completed'],
                ];
            }
        }

        $monthlyTrend = [];
        for ($i = 0; $i < 6; $i++) {
            $monthKey = $sixMonthsStart->modify("+{$i} months")->format('Y-m');
            $monthlyTrend[] = [
                'month'     => $monthKey,
                'total'     => $trendMap[$monthKey]['total'] ?? 0,
                'completed' => $trendMap[$monthKey]['completed'] ?? 0,
            ];
        }

        // 5. Maintenance worker completion stats
        [$workerDateClause, $workerParams] = $this->buildAndDateClause('mr_c.completed_at', $startBound, $endBound, 'wrk');
        $workerStmt = $this->pdo->prepare(
            "SELECT
                u.id AS worker_id,
                u.full_name,
                u.role,
                (
                    SELECT COUNT(*)
                    FROM maintenance_requests mr_c
                    WHERE mr_c.completed_by = u.id
                      AND mr_c.status = 'Completed'
                      {$workerDateClause}
                ) AS completed_count,
                (
                    SELECT COUNT(*)
                    FROM maintenance_requests mr_a
                    WHERE mr_a.assigned_to = u.id
                      AND mr_a.status <> 'Completed'
                ) AS assigned_open_count
             FROM users u
             WHERE u.role IN ('maintenance', 'admin')
             ORDER BY completed_count DESC, u.full_name ASC"
        );
        $workerStmt->execute($workerParams);
        $workerStats = [];
        foreach ($workerStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $workerStats[] = [
                'worker_id'           => (int) $row['worker_id'],
                'full_name'           => (string) $row['full_name'],
                'role'                => (string) $row['role'],
                'completed_count'     => (int) $row['completed_count'],
                'assigned_open_count' => (int) $row['assigned_open_count'],
            ];
        }

        return [
            'totals'        => $totals,
            'by_status'     => $byStatus,
            'by_category'   => $byCategory,
            'top_locations' => $topLocations,
            'monthly_trend' => $monthlyTrend,
            'worker_stats'  => $workerStats,
        ];
    }

    /**
     * Build CSV export rows with formula-injection neutralization.
     *
     * @return list<list<string>>
     */
    public function buildCsvRows(?string $dateFrom = null, ?string $dateTo = null): array
    {
        [$startBound, $endBound] = $this->normalizeDateBounds($dateFrom, $dateTo);
        [$whereSql, $params] = $this->buildDateClause('mr.created_at', $startBound, $endBound, 'csv');

        $stmt = $this->pdo->prepare(
            "SELECT
                mr.request_number,
                mr.problem_title,
                c.name AS category_name,
                mr.location,
                mr.priority,
                mr.status,
                reporter.full_name AS reporter_name,
                assignee.full_name AS assignee_name,
                completer.full_name AS completer_name,
                mr.created_at,
                mr.completed_at
             FROM maintenance_requests mr
             INNER JOIN categories c ON c.id = mr.category_id
             INNER JOIN users reporter ON reporter.id = mr.user_id
             LEFT JOIN users assignee ON assignee.id = mr.assigned_to
             LEFT JOIN users completer ON completer.id = mr.completed_by
             {$whereSql}
             ORDER BY mr.created_at DESC, mr.id DESC"
        );
        $stmt->execute($params);

        $rows = [
            [
                'Request Number',
                'Problem Title',
                'Category',
                'Location',
                'Priority',
                'Status',
                'Reporter',
                'Assigned To',
                'Completed By',
                'Created At',
                'Completed At',
            ],
        ];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $rows[] = [
                self::sanitizeCsvCell(isset($record['request_number']) ? (string) $record['request_number'] : ''),
                self::sanitizeCsvCell(isset($record['problem_title']) ? (string) $record['problem_title'] : ''),
                self::sanitizeCsvCell(isset($record['category_name']) ? (string) $record['category_name'] : ''),
                self::sanitizeCsvCell(isset($record['location']) ? (string) $record['location'] : ''),
                self::sanitizeCsvCell(isset($record['priority']) ? (string) $record['priority'] : ''),
                self::sanitizeCsvCell(isset($record['status']) ? (string) $record['status'] : ''),
                self::sanitizeCsvCell(isset($record['reporter_name']) ? (string) $record['reporter_name'] : ''),
                self::sanitizeCsvCell(isset($record['assignee_name']) ? (string) $record['assignee_name'] : ''),
                self::sanitizeCsvCell(isset($record['completer_name']) ? (string) $record['completer_name'] : ''),
                self::sanitizeCsvCell(isset($record['created_at']) ? (string) $record['created_at'] : ''),
                self::sanitizeCsvCell(isset($record['completed_at']) ? (string) $record['completed_at'] : ''),
            ];
        }

        return $rows;
    }

    /**
     * Neutralize spreadsheet formula injection payloads (=, +, -, @, tab, CR, LF).
     */
    public static function sanitizeCsvCell(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $firstChar = $value[0];
        if (
            in_array($firstChar, ['=', '+', '-', '@', "\t", "\r", "\n"], true)
            || preg_match('/^\s+[=+\-@]/', $value) === 1
        ) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Normalize optional inclusive date bounds, swapping inverted ranges (dateFrom > dateTo).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function normalizeDateBounds(?string $dateFrom, ?string $dateTo): array
    {
        $fromDt = $dateFrom !== null ? self::parseDate($dateFrom) : null;
        $toDt = $dateTo !== null ? self::parseDate($dateTo) : null;

        if ($fromDt !== null && $toDt !== null && $fromDt > $toDt) {
            [$fromDt, $toDt] = [$toDt, $fromDt];
        }

        $startBound = $fromDt?->format('Y-m-d 00:00:00');
        $endBound = $toDt?->modify('+1 day')->format('Y-m-d 00:00:00');

        return [$startBound, $endBound];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildDateClause(string $column, ?string $startBound, ?string $endBound, string $prefix): array
    {
        $conditions = [];
        $params = [];

        if ($startBound !== null) {
            $key = ":{$prefix}_from";
            $conditions[] = "{$column} >= {$key}";
            $params[$key] = $startBound;
        }
        if ($endBound !== null) {
            $key = ":{$prefix}_to";
            $conditions[] = "{$column} < {$key}";
            $params[$key] = $endBound;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$where, $params];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildAndDateClause(string $column, ?string $startBound, ?string $endBound, string $prefix): array
    {
        $conditions = [];
        $params = [];

        if ($startBound !== null) {
            $key = ":{$prefix}_from";
            $conditions[] = "{$column} >= {$key}";
            $params[$key] = $startBound;
        }
        if ($endBound !== null) {
            $key = ":{$prefix}_to";
            $conditions[] = "{$column} < {$key}";
            $params[$key] = $endBound;
        }

        $andClause = $conditions !== [] ? 'AND ' . implode(' AND ', $conditions) : '';

        return [$andClause, $params];
    }

    private static function parseDate(string $value): ?DateTimeImmutable
    {
        $trimmed = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($dt === false || $dt->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $dt;
    }
}
