<?php

declare(strict_types=1);

namespace CampusFix\Services;

use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use PDO;

final class UserService
{
    /** @var list<string> */
    public const ROLES = ['student', 'teacher', 'staff', 'maintenance', 'admin'];

    /** @var list<string> */
    public const STATUSES = ['active', 'inactive'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Filter and paginate user accounts (never exposing password hashes).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     pagination: array{page: int, per_page: int, total_items: int, total_pages: int, offset: int}
     * }
     */
    public function list(array $filters, int $page = 1, int $perPage = 15): array
    {
        $conditions = [];
        /** @var array<string, array{value: int|string, type: int}> $bindings */
        $bindings = [];

        if (isset($filters['search']) && is_string($filters['search'])) {
            $search = trim($filters['search']);
            if ($search !== '') {
                $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $conditions[] = '(u.full_name LIKE :search_name OR u.email LIKE :search_email)';
                $bindings[':search_name'] = ['value' => $escaped, 'type' => PDO::PARAM_STR];
                $bindings[':search_email'] = ['value' => $escaped, 'type' => PDO::PARAM_STR];
            }
        }

        if (isset($filters['role']) && is_string($filters['role']) && in_array($filters['role'], self::ROLES, true)) {
            $conditions[] = 'u.role = :role';
            $bindings[':role'] = ['value' => $filters['role'], 'type' => PDO::PARAM_STR];
        }

        if (isset($filters['status']) && is_string($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $conditions[] = 'u.status = :status';
            $bindings[':status'] = ['value' => $filters['status'], 'type' => PDO::PARAM_STR];
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM users u {$where}");
        foreach ($bindings as $key => $binding) {
            $countStmt->bindValue($key, $binding['value'], $binding['type']);
        }
        $countStmt->execute();
        $totalItems = (int) $countStmt->fetchColumn();

        $pagination = Pagination::calculate($totalItems, $page, $perPage);

        $stmt = $this->pdo->prepare(
            "SELECT
                u.id,
                u.full_name,
                u.email,
                u.role,
                u.status,
                u.created_at,
                u.updated_at,
                (SELECT COUNT(*) FROM maintenance_requests mr WHERE mr.user_id = u.id) AS submitted_count,
                (SELECT COUNT(*) FROM maintenance_requests mr_c WHERE mr_c.completed_by = u.id) AS completed_count
             FROM users u
             {$where}
             ORDER BY u.created_at DESC, u.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($bindings as $key => $binding) {
            $stmt->bindValue($key, $binding['value'], $binding['type']);
        }
        $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $items */
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items'      => $items,
            'pagination' => $pagination,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email, role, status, created_at, updated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array{total: int, pending: int, in_progress: int, completed: int}
     */
    public function getReporterStats(int $userId): array
    {
        if ($userId <= 0) {
            return ['total' => 0, 'pending' => 0, 'in_progress' => 0, 'completed' => 0];
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending,
                COALESCE(SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END), 0) AS in_progress,
                COALESCE(SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed
             FROM maintenance_requests
             WHERE user_id = :user_id"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['total' => 0, 'pending' => 0, 'in_progress' => 0, 'completed' => 0];
        }

        return [
            'total'       => (int) ($row['total'] ?? 0),
            'pending'     => (int) ($row['pending'] ?? 0),
            'in_progress' => (int) ($row['in_progress'] ?? 0),
            'completed'   => (int) ($row['completed'] ?? 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getCompletedWork(int $workerId): array
    {
        if ($workerId <= 0) {
            return [];
        }

        $stmt = $this->pdo->prepare(
            "SELECT
                mr.id,
                mr.request_number,
                mr.problem_title,
                mr.location,
                mr.priority,
                mr.status,
                mr.created_at,
                mr.completed_at,
                c.name AS category_name,
                reporter.full_name AS reporter_name
             FROM maintenance_requests mr
             INNER JOIN categories c ON c.id = mr.category_id
             INNER JOIN users reporter ON reporter.id = mr.user_id
             WHERE mr.completed_by = :worker_id
             ORDER BY mr.completed_at DESC, mr.id DESC"
        );
        $stmt->bindValue(':worker_id', $workerId, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * Update a user's role, blocking self-modification and validating the role allowlist.
     *
     * @return array{ok: bool, error?: string}
     */
    public function updateRole(int $targetId, int $actorId, string $newRole): array
    {
        if ($targetId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'error' => 'Invalid user reference.'];
        }

        if ($targetId === $actorId) {
            return ['ok' => false, 'error' => 'You cannot change your own role.'];
        }

        if (!in_array($newRole, self::ROLES, true)) {
            return ['ok' => false, 'error' => 'Invalid user role selected.'];
        }

        if ($this->findById($targetId) === null) {
            return ['ok' => false, 'error' => 'User account not found.'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users SET role = :role WHERE id = :id'
        );
        $stmt->bindValue(':role', $newRole);
        $stmt->bindValue(':id', $targetId, PDO::PARAM_INT);
        $stmt->execute();

        return ['ok' => true];
    }

    /**
     * Soft-deactivate or reactivate a user account, blocking self-deactivation.
     *
     * @return array{ok: bool, error?: string}
     */
    public function setStatus(int $targetId, int $actorId, string $status): array
    {
        if ($targetId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'error' => 'Invalid user reference.'];
        }

        if (!in_array($status, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'Invalid account status selected.'];
        }

        if ($targetId === $actorId && $status === 'inactive') {
            return ['ok' => false, 'error' => 'You cannot deactivate your own account.'];
        }

        if ($this->findById($targetId) === null) {
            return ['ok' => false, 'error' => 'User account not found.'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users SET status = :status WHERE id = :id'
        );
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':id', $targetId, PDO::PARAM_INT);
        $stmt->execute();

        return ['ok' => true];
    }

    /**
     * Update an authenticated user's own display name.
     *
     * @return array{ok: bool, full_name?: string, error?: string}
     */
    public function updateProfile(int $userId, string $fullName): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'Invalid user reference.'];
        }

        $cleanName = Validator::requiredString($fullName, 2, 255);
        if ($cleanName === null) {
            return ['ok' => false, 'error' => 'Full name must be between 2 and 255 characters.'];
        }

        $user = $this->findById($userId);
        if ($user === null || (string) ($user['status'] ?? '') !== 'active') {
            return ['ok' => false, 'error' => 'User account not found or inactive.'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users SET full_name = :full_name WHERE id = :id'
        );
        $stmt->bindValue(':full_name', $cleanName);
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'ok'        => true,
            'full_name' => $cleanName,
        ];
    }

    /**
     * Change an authenticated user's own password after verifying the current password.
     * Rotates the active session ID and CSRF token upon success.
     *
     * @return array{ok: bool, error?: string}
     */
    public function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'Invalid user reference.'];
        }

        if ($currentPassword === '') {
            return ['ok' => false, 'error' => 'Please enter your current password.'];
        }

        if (!Validator::password($newPassword, 8, 128)) {
            return ['ok' => false, 'error' => 'New password must be between 8 and 128 characters.'];
        }

        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'error' => 'New password and confirmation do not match.'];
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, password, status FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row) || (string) ($row['status'] ?? '') !== 'active') {
            return ['ok' => false, 'error' => 'User account not found or inactive.'];
        }

        $existingHash = (string) $row['password'];
        if (!password_verify($currentPassword, $existingHash)) {
            return ['ok' => false, 'error' => 'Current password is incorrect.'];
        }

        if ($newPassword === $currentPassword || password_verify($newPassword, $existingHash)) {
            return ['ok' => false, 'error' => 'New password must be different from your current password.'];
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $updateStmt = $this->pdo->prepare(
            'UPDATE users SET password = :password WHERE id = :id'
        );
        $updateStmt->bindValue(':password', $newHash);
        $updateStmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $updateStmt->execute();

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
            $_SESSION['regenerated_at'] = time();
        }
        Security::rotateCsrfToken();

        return ['ok' => true];
    }
}
