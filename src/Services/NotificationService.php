<?php

declare(strict_types=1);

namespace CampusFix\Services;

use CampusFix\Helpers\Pagination;
use PDO;

final class NotificationService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $userId, ?int $requestId, string $title, string $message): void
    {
        if ($userId <= 0) {
            return;
        }

        $cleanTitle = mb_substr(trim($title), 0, 150);
        $cleanMessage = trim($message);

        $stmt = $this->pdo->prepare(
            'INSERT INTO notifications (user_id, request_id, title, message, is_read, read_at)
             VALUES (:user_id, :request_id, :title, :message, 0, NULL)'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':request_id', $requestId, $requestId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':title', $cleanTitle);
        $stmt->bindValue(':message', $cleanMessage);
        $stmt->execute();
    }

    /**
     * Notify all active users holding a given role.
     */
    public function notifyRole(string $role, ?int $requestId, string $title, string $message): void
    {
        $cleanTitle = mb_substr(trim($title), 0, 150);
        $cleanMessage = trim($message);

        $stmt = $this->pdo->prepare(
            "INSERT INTO notifications (user_id, request_id, title, message, is_read, read_at)
             SELECT u.id, :request_id, :title, :message, 0, NULL
             FROM users u
             WHERE u.role = :role
               AND u.status = 'active'"
        );
        $stmt->bindValue(':request_id', $requestId, $requestId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':title', $cleanTitle);
        $stmt->bindValue(':message', $cleanMessage);
        $stmt->bindValue(':role', $role);
        $stmt->execute();
    }

    public function unreadCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array{
     *     items: list<array<string, mixed>>,
     *     pagination: array{page: int, per_page: int, total_items: int, total_pages: int, offset: int}
     * }
     */
    public function listForUser(int $userId, int $page = 1, int $perPage = 15): array
    {
        if ($userId <= 0) {
            return [
                'items'      => [],
                'pagination' => Pagination::calculate(0, 1, $perPage),
            ];
        }

        $countStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id'
        );
        $countStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $countStmt->execute();
        $totalItems = (int) $countStmt->fetchColumn();

        $pagination = Pagination::calculate($totalItems, $page, $perPage);

        $stmt = $this->pdo->prepare(
            'SELECT
                n.id,
                n.user_id,
                n.request_id,
                n.title,
                n.message,
                n.is_read,
                n.read_at,
                n.created_at,
                mr.request_number
             FROM notifications n
             LEFT JOIN maintenance_requests mr ON mr.id = n.request_id
             WHERE n.user_id = :user_id
             ORDER BY n.is_read ASC, n.created_at DESC, n.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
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
     * Mark a single notification as read with strict user_id ownership enforcement.
     */
    public function markRead(int $notificationId, int $userId): bool
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return false;
        }

        $checkStmt = $this->pdo->prepare(
            'SELECT id, is_read FROM notifications WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $checkStmt->bindValue(':id', $notificationId, PDO::PARAM_INT);
        $checkStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $checkStmt->execute();

        $row = $checkStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return false;
        }

        if ((int) $row['is_read'] === 0) {
            $updateStmt = $this->pdo->prepare(
                'UPDATE notifications
                 SET is_read = 1, read_at = NOW()
                 WHERE id = :id AND user_id = :user_id'
            );
            $updateStmt->bindValue(':id', $notificationId, PDO::PARAM_INT);
            $updateStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $updateStmt->execute();
        }

        return true;
    }

    public function markAllRead(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE notifications
             SET is_read = 1, read_at = NOW()
             WHERE user_id = :user_id AND is_read = 0'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount();
    }
}
