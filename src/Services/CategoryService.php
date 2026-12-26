<?php

declare(strict_types=1);

namespace CampusFix\Services;

use PDO;
use PDOException;

final class CategoryService
{
    private const VALID_STATUSES = ['active', 'inactive'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActive(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id, name, description, status, created_at, updated_at
             FROM categories
             WHERE status = 'active'
             ORDER BY (LOWER(name) = 'other') ASC, name ASC"
        );

        if ($stmt === false) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllWithCounts(): array
    {
        $stmt = $this->pdo->query(
            "SELECT
                c.id,
                c.name,
                c.description,
                c.status,
                c.created_at,
                c.updated_at,
                COUNT(mr.id) AS request_count
             FROM categories c
             LEFT JOIN maintenance_requests mr ON mr.category_id = c.id
             GROUP BY c.id, c.name, c.description, c.status, c.created_at, c.updated_at
             ORDER BY (LOWER(c.name) = 'other') ASC, c.name ASC"
        );

        if ($stmt === false) {
            return [];
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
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
            'SELECT id, name, description, status, created_at, updated_at
             FROM categories
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function create(string $name, ?string $description): array
    {
        $cleanName = trim($name);
        $nameLen = mb_strlen($cleanName);
        if ($nameLen < 1 || $nameLen > 100) {
            return ['ok' => false, 'error' => 'Category name must be between 1 and 100 characters.'];
        }

        $cleanDesc = $description !== null ? trim($description) : null;
        if ($cleanDesc === '') {
            $cleanDesc = null;
        }
        if ($cleanDesc !== null && mb_strlen($cleanDesc) > 255) {
            return ['ok' => false, 'error' => 'Category description must be 255 characters or fewer.'];
        }

        $dupStmt = $this->pdo->prepare(
            'SELECT id FROM categories WHERE LOWER(name) = LOWER(:name) LIMIT 1'
        );
        $dupStmt->execute([':name' => $cleanName]);
        if ($dupStmt->fetchColumn() !== false) {
            return ['ok' => false, 'error' => 'A category with this name already exists.'];
        }

        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO categories (name, description, status)
                 VALUES (:name, :description, 'active')"
            );
            $stmt->execute([
                ':name'        => $cleanName,
                ':description' => $cleanDesc,
            ]);

            return [
                'ok' => true,
                'id' => (int) $this->pdo->lastInsertId(),
            ];
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['ok' => false, 'error' => 'A category with this name already exists.'];
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function update(int $id, string $name, ?string $description): array
    {
        if ($this->findById($id) === null) {
            return ['ok' => false, 'error' => 'Category not found.'];
        }

        $cleanName = trim($name);
        $nameLen = mb_strlen($cleanName);
        if ($nameLen < 1 || $nameLen > 100) {
            return ['ok' => false, 'error' => 'Category name must be between 1 and 100 characters.'];
        }

        $cleanDesc = $description !== null ? trim($description) : null;
        if ($cleanDesc === '') {
            $cleanDesc = null;
        }
        if ($cleanDesc !== null && mb_strlen($cleanDesc) > 255) {
            return ['ok' => false, 'error' => 'Category description must be 255 characters or fewer.'];
        }

        $dupStmt = $this->pdo->prepare(
            'SELECT id FROM categories WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1'
        );
        $dupStmt->bindValue(':name', $cleanName);
        $dupStmt->bindValue(':id', $id, PDO::PARAM_INT);
        $dupStmt->execute();
        if ($dupStmt->fetchColumn() !== false) {
            return ['ok' => false, 'error' => 'Another category with this name already exists.'];
        }

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE categories
                 SET name = :name, description = :description
                 WHERE id = :id'
            );
            $stmt->bindValue(':name', $cleanName);
            $stmt->bindValue(':description', $cleanDesc, $cleanDesc === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return ['ok' => true];
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['ok' => false, 'error' => 'Another category with this name already exists.'];
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function setStatus(int $id, string $status): array
    {
        if (!in_array($status, self::VALID_STATUSES, true)) {
            return ['ok' => false, 'error' => 'Invalid category status.'];
        }

        if ($this->findById($id) === null) {
            return ['ok' => false, 'error' => 'Category not found.'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE categories SET status = :status WHERE id = :id'
        );
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return ['ok' => true];
    }

    /**
     * Refuses deletion when referenced by any maintenance_requests row.
     *
     * @return array{ok: bool, error?: string}
     */
    public function deleteIfUnused(int $id): array
    {
        if ($this->findById($id) === null) {
            return ['ok' => false, 'error' => 'Category not found.'];
        }

        $usageStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM maintenance_requests WHERE category_id = :id'
        );
        $usageStmt->bindValue(':id', $id, PDO::PARAM_INT);
        $usageStmt->execute();
        $usageCount = (int) $usageStmt->fetchColumn();

        if ($usageCount > 0) {
            return [
                'ok'    => false,
                'error' => 'Cannot delete this category because it is referenced by existing maintenance requests. Deactivate it instead.',
            ];
        }

        try {
            $delStmt = $this->pdo->prepare('DELETE FROM categories WHERE id = :id');
            $delStmt->bindValue(':id', $id, PDO::PARAM_INT);
            $delStmt->execute();

            return ['ok' => true];
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return [
                    'ok'    => false,
                    'error' => 'Cannot delete this category because it is referenced by existing maintenance requests. Deactivate it instead.',
                ];
            }
            throw $e;
        }
    }
}
