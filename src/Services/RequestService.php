<?php

declare(strict_types=1);

namespace CampusFix\Services;

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\RequestNumber;
use CampusFix\Helpers\Validator;
use DateTimeImmutable;
use PDO;
use PDOException;
use Throwable;

final class RequestService
{
    /** @var array<string, list<string>> */
    public const ALLOWED_TRANSITIONS = [
        'Pending'     => ['In Progress'],
        'In Progress' => ['Completed'],
        'Completed'   => [],
    ];

    /** @var list<string> */
    public const STATUSES = ['Pending', 'In Progress', 'Completed'];

    /** @var list<string> */
    public const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];

    public const MAX_ATTACHMENTS = 2;

    private readonly AttachmentService $attachments;
    private readonly NotificationService $notifications;
    private readonly int $dailyLimit;

    public function __construct(
        private readonly PDO $pdo,
        ?AttachmentService $attachments = null,
        ?NotificationService $notifications = null,
        ?int $dailyLimit = null
    ) {
        $this->attachments = $attachments ?? new AttachmentService($pdo);
        $this->notifications = $notifications ?? new NotificationService($pdo);
        $defaultLimit = \defined('DAILY_REQUEST_LIMIT') ? (int) \DAILY_REQUEST_LIMIT : 5;
        $this->dailyLimit = max(1, $dailyLimit ?? $defaultLimit);
    }

    public static function isValidTransition(string $from, string $to): bool
    {
        return isset(self::ALLOWED_TRANSITIONS[$from])
            && in_array($to, self::ALLOWED_TRANSITIONS[$from], true);
    }

    /**
     * @return array{total: int, pending: int, in_progress: int, completed: int}
     */
    public function getStats(?int $userId = null, ?int $assignedTo = null): array
    {
        $conditions = [];
        $params = [];

        if ($userId !== null && $userId > 0) {
            $conditions[] = 'user_id = :user_id';
            $params[':user_id'] = $userId;
        }
        if ($assignedTo !== null && $assignedTo > 0) {
            $conditions[] = 'assigned_to = :assigned_to';
            $params[':assigned_to'] = $assignedTo;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $sql = "SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending,
                    COALESCE(SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END), 0) AS in_progress,
                    COALESCE(SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END), 0) AS completed
                FROM maintenance_requests
                {$where}";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, PDO::PARAM_INT);
        }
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
     * Create a maintenance request transactionally with initial history, optional attachments (up to 2), and notifications.
     *
     * @param array<int|string, mixed>|null $uploadedFile Single $_FILES entry, multi-file $_FILES entry, or normalized list
     * @return array{ok: bool, id?: int, request_number?: string, error?: string}
     */
    public function create(
        int $userId,
        int $categoryId,
        string $location,
        string $problemTitle,
        string $description,
        string $priority = 'Medium',
        ?array $uploadedFile = null
    ): array {
        if ($userId <= 0 || $categoryId <= 0) {
            return ['ok' => false, 'error' => 'Invalid user or category reference.'];
        }

        $cleanLocation = trim($location);
        $cleanTitle = trim($problemTitle);
        $cleanDescription = trim($description);

        if ($cleanLocation === '' || mb_strlen($cleanLocation) > 255) {
            return ['ok' => false, 'error' => 'Location must be between 1 and 255 characters.'];
        }
        if ($cleanTitle === '' || mb_strlen($cleanTitle) > 150) {
            return ['ok' => false, 'error' => 'Problem title must be between 1 and 150 characters.'];
        }
        if ($cleanDescription === '' || mb_strlen($cleanDescription) > 5000) {
            return ['ok' => false, 'error' => 'Description must be between 1 and 5000 characters.'];
        }
        if (!in_array($priority, self::PRIORITIES, true)) {
            return ['ok' => false, 'error' => 'Invalid priority selected.'];
        }

        // Sargable daily limit check using idx_mr_user_created(user_id, created_at)
        $limitStmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM maintenance_requests
             WHERE user_id = :user_id
               AND created_at >= CURDATE()
               AND created_at < CURDATE() + INTERVAL 1 DAY'
        );
        $limitStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $limitStmt->execute();
        if ((int) $limitStmt->fetchColumn() >= $this->dailyLimit) {
            return [
                'ok'    => false,
                'error' => "Daily request limit ({$this->dailyLimit}) reached. Please try again tomorrow.",
            ];
        }

        // Verify category exists and is active
        $catStmt = $this->pdo->prepare(
            "SELECT id FROM categories WHERE id = :id AND status = 'active' LIMIT 1"
        );
        $catStmt->bindValue(':id', $categoryId, PDO::PARAM_INT);
        $catStmt->execute();
        if ($catStmt->fetchColumn() === false) {
            return ['ok' => false, 'error' => 'Selected category is invalid or inactive.'];
        }

        $filesToUpload = self::normalizeFileList($uploadedFile);
        if (count($filesToUpload) > self::MAX_ATTACHMENTS) {
            return [
                'ok'    => false,
                'error' => sprintf('You can upload a maximum of %d photos per request.', self::MAX_ATTACHMENTS),
            ];
        }

        foreach ($filesToUpload as $fileEntry) {
            $imageCheck = Validator::validateUploadedImage($fileEntry);
            if (!$imageCheck['ok']) {
                return [
                    'ok'    => false,
                    'error' => (string) ($imageCheck['error'] ?? 'Invalid image upload.'),
                ];
            }
        }

        /** @var list<string> $storedFilePaths */
        $storedFilePaths = [];

        try {
            $this->pdo->beginTransaction();

            $requestNumber = '';
            $inserted = false;
            $insertStmt = $this->pdo->prepare(
                "INSERT INTO maintenance_requests
                    (request_number, user_id, category_id, location, problem_title, description, priority, status)
                 VALUES
                    (:request_number, :user_id, :category_id, :location, :problem_title, :description, :priority, 'Pending')"
            );

            for ($attempt = 0; $attempt < 5; $attempt++) {
                $requestNumber = RequestNumber::generate($this->pdo, null, $attempt);
                try {
                    $insertStmt->bindValue(':request_number', $requestNumber);
                    $insertStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
                    $insertStmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
                    $insertStmt->bindValue(':location', $cleanLocation);
                    $insertStmt->bindValue(':problem_title', $cleanTitle);
                    $insertStmt->bindValue(':description', $cleanDescription);
                    $insertStmt->bindValue(':priority', $priority);
                    $insertStmt->execute();
                    $inserted = true;
                    break;
                } catch (PDOException $e) {
                    $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
                    $isDuplicateKey = $e->getCode() === '23000' && ($driverCode === 1062 || $driverCode === 0);
                    if ($isDuplicateKey && $attempt < 4) {
                        continue;
                    }
                    throw $e;
                }
            }

            if (!$inserted) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Unable to allocate a unique request number. Please retry.'];
            }

            $requestId = (int) $this->pdo->lastInsertId();

            $historyStmt = $this->pdo->prepare(
                "INSERT INTO maintenance_updates
                    (request_id, user_id, old_status, new_status, notes, is_internal)
                 VALUES
                    (:request_id, :user_id, NULL, 'Pending', 'Request submitted.', 0)"
            );
            $historyStmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $historyStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $historyStmt->execute();

            foreach ($filesToUpload as $fileEntry) {
                $attResult = $this->attachments->storeForRequest($requestId, $userId, $fileEntry);
                if (!$attResult['ok']) {
                    $this->pdo->rollBack();
                    foreach ($storedFilePaths as $storedPath) {
                        $this->attachments->safeUnlinkPath($storedPath);
                    }

                    return [
                        'ok'    => false,
                        'error' => (string) ($attResult['error'] ?? 'Failed to upload attachment.'),
                    ];
                }
                if (isset($attResult['path']) && $attResult['path'] !== '') {
                    $storedFilePaths[] = $attResult['path'];
                }
            }

            $this->notifications->create(
                $userId,
                $requestId,
                "Request {$requestNumber} Submitted",
                "Your maintenance request \"{$cleanTitle}\" has been submitted and is pending review."
            );

            $this->notifications->notifyRole(
                'maintenance',
                $requestId,
                "New Request {$requestNumber}",
                "New {$priority} priority request at {$cleanLocation}: {$cleanTitle}"
            );

            $this->pdo->commit();

            return [
                'ok'             => true,
                'id'             => $requestId,
                'request_number' => $requestNumber,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($storedFilePaths as $storedPath) {
                $this->attachments->safeUnlinkPath($storedPath);
            }
            Logger::exception($e, 'RequestService::create');

            return ['ok' => false, 'error' => 'Unable to submit your request right now. Please try again.'];
        }
    }

    /**
     * Filter, sort, and paginate maintenance requests with reporter/assignee/category joins
     * and related open issue counts at the same (location, category_id).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     pagination: array{page: int, per_page: int, total_items: int, total_pages: int, offset: int}
     * }
     */
    public function list(array $filters, int $page = 1, int $perPage = 10): array
    {
        $conditions = [];
        /** @var array<string, array{value: int|string, type: int}> $bindings */
        $bindings = [];

        if (isset($filters['user_id']) && is_numeric($filters['user_id']) && (int) $filters['user_id'] > 0) {
            $conditions[] = 'mr.user_id = :user_id';
            $bindings[':user_id'] = ['value' => (int) $filters['user_id'], 'type' => PDO::PARAM_INT];
        }

        if (isset($filters['assigned_to']) && is_numeric($filters['assigned_to']) && (int) $filters['assigned_to'] > 0) {
            $conditions[] = 'mr.assigned_to = :assigned_to';
            $bindings[':assigned_to'] = ['value' => (int) $filters['assigned_to'], 'type' => PDO::PARAM_INT];
        }

        if (!empty($filters['unassigned_only'])) {
            $conditions[] = 'mr.assigned_to IS NULL';
        }

        if (isset($filters['search']) && is_string($filters['search'])) {
            $search = trim($filters['search']);
            if ($search !== '') {
                $escaped = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $conditions[] = '(mr.request_number LIKE :search_num OR mr.problem_title LIKE :search_title OR mr.location LIKE :search_loc OR mr.description LIKE :search_desc)';
                $bindings[':search_num'] = ['value' => $escaped, 'type' => PDO::PARAM_STR];
                $bindings[':search_title'] = ['value' => $escaped, 'type' => PDO::PARAM_STR];
                $bindings[':search_loc'] = ['value' => $escaped, 'type' => PDO::PARAM_STR];
                $bindings[':search_desc'] = ['value' => $escaped, 'type' => PDO::PARAM_STR];
            }
        }

        if (isset($filters['status']) && is_string($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $conditions[] = 'mr.status = :status';
            $bindings[':status'] = ['value' => $filters['status'], 'type' => PDO::PARAM_STR];
        }

        if (isset($filters['category_id']) && is_numeric($filters['category_id']) && (int) $filters['category_id'] > 0) {
            $conditions[] = 'mr.category_id = :category_id';
            $bindings[':category_id'] = ['value' => (int) $filters['category_id'], 'type' => PDO::PARAM_INT];
        }

        if (isset($filters['priority']) && is_string($filters['priority']) && in_array($filters['priority'], self::PRIORITIES, true)) {
            $conditions[] = 'mr.priority = :priority';
            $bindings[':priority'] = ['value' => $filters['priority'], 'type' => PDO::PARAM_STR];
        }

        $fromDate = isset($filters['date_from']) && is_string($filters['date_from'])
            ? self::parseDate($filters['date_from'])
            : null;
        $toDate = isset($filters['date_to']) && is_string($filters['date_to'])
            ? self::parseDate($filters['date_to'])
            : null;

        if ($fromDate !== null && $toDate !== null && $fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        if ($fromDate !== null) {
            $conditions[] = 'mr.created_at >= :date_from';
            $bindings[':date_from'] = ['value' => $fromDate->format('Y-m-d 00:00:00'), 'type' => PDO::PARAM_STR];
        }

        if ($toDate !== null) {
            $nextDay = $toDate->modify('+1 day');
            $conditions[] = 'mr.created_at < :date_to_end';
            $bindings[':date_to_end'] = ['value' => $nextDay->format('Y-m-d 00:00:00'), 'type' => PDO::PARAM_STR];
        }

        $sortMap = [
            'newest'        => 'mr.created_at DESC, mr.id DESC',
            'oldest'        => 'mr.created_at ASC, mr.id ASC',
            'priority_desc' => "FIELD(mr.priority, 'Urgent', 'High', 'Medium', 'Low') ASC, mr.created_at DESC",
            'priority_asc'  => "FIELD(mr.priority, 'Low', 'Medium', 'High', 'Urgent') ASC, mr.created_at DESC",
            'status'        => "FIELD(mr.status, 'Pending', 'In Progress', 'Completed') ASC, mr.created_at DESC",
            'updated_desc'  => 'mr.updated_at DESC, mr.id DESC',
        ];
        $sortKey = isset($filters['sort']) && is_string($filters['sort']) ? $filters['sort'] : 'newest';
        $orderBy = $sortMap[$sortKey] ?? $sortMap['newest'];

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM maintenance_requests mr {$where}");
        foreach ($bindings as $key => $binding) {
            $countStmt->bindValue($key, $binding['value'], $binding['type']);
        }
        $countStmt->execute();
        $totalItems = (int) $countStmt->fetchColumn();

        $pagination = Pagination::calculate($totalItems, $page, $perPage);

        $sql = "SELECT
                    mr.id,
                    mr.request_number,
                    mr.user_id,
                    mr.category_id,
                    mr.location,
                    mr.problem_title,
                    mr.description,
                    mr.priority,
                    mr.status,
                    mr.assigned_to,
                    mr.completed_by,
                    mr.created_at,
                    mr.updated_at,
                    mr.completed_at,
                    c.name AS category_name,
                    reporter.full_name AS reporter_name,
                    reporter.email AS reporter_email,
                    reporter.role AS reporter_role,
                    assignee.full_name AS assignee_name,
                    (
                        SELECT COUNT(*)
                        FROM maintenance_requests rel
                        WHERE rel.location = mr.location
                          AND rel.category_id = mr.category_id
                          AND rel.status <> 'Completed'
                          AND rel.id <> mr.id
                    ) AS related_open_count
                FROM maintenance_requests mr
                INNER JOIN categories c ON c.id = mr.category_id
                INNER JOIN users reporter ON reporter.id = mr.user_id
                LEFT JOIN users assignee ON assignee.id = mr.assigned_to
                {$where}
                ORDER BY {$orderBy}
                LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);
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
            "SELECT
                mr.id,
                mr.request_number,
                mr.user_id,
                mr.category_id,
                mr.location,
                mr.problem_title,
                mr.description,
                mr.priority,
                mr.status,
                mr.assigned_to,
                mr.completed_by,
                mr.created_at,
                mr.updated_at,
                mr.completed_at,
                c.name AS category_name,
                reporter.full_name AS reporter_name,
                reporter.email AS reporter_email,
                reporter.role AS reporter_role,
                assignee.full_name AS assignee_name,
                assignee.email AS assignee_email,
                completer.full_name AS completer_name,
                (
                    SELECT COUNT(*)
                    FROM maintenance_requests rel
                    WHERE rel.location = mr.location
                      AND rel.category_id = mr.category_id
                      AND rel.status <> 'Completed'
                      AND rel.id <> mr.id
                ) AS related_open_count
             FROM maintenance_requests mr
             INNER JOIN categories c ON c.id = mr.category_id
             INNER JOIN users reporter ON reporter.id = mr.user_id
             LEFT JOIN users assignee ON assignee.id = mr.assigned_to
             LEFT JOIN users completer ON completer.id = mr.completed_by
             WHERE mr.id = :id
             LIMIT 1"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getHistory(int $requestId, bool $includeInternal = false): array
    {
        if ($requestId <= 0) {
            return [];
        }

        $internalFilter = $includeInternal ? '' : 'AND mu.is_internal = 0';
        $stmt = $this->pdo->prepare(
            "SELECT
                mu.id,
                mu.request_id,
                mu.user_id,
                mu.old_status,
                mu.new_status,
                mu.notes,
                mu.is_internal,
                mu.created_at,
                u.full_name AS actor_name,
                u.role AS actor_role
             FROM maintenance_updates mu
             INNER JOIN users u ON u.id = mu.user_id
             WHERE mu.request_id = :request_id
               {$internalFilter}
             ORDER BY mu.created_at ASC, mu.id ASC"
        );
        $stmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * Allow a reporter to edit their own Pending request, including removing/adding up to 2 photos.
     *
     * @param array<int|string, mixed> $uploadedFiles Normalized list of uploaded files (or $_FILES entry)
     * @param list<int> $removeAttachmentIds Attachment IDs to remove from this request
     * @return array{ok: bool, error?: string}
     */
    public function updatePendingByReporter(
        int $requestId,
        int $reporterId,
        int $categoryId,
        string $location,
        string $problemTitle,
        string $description,
        string $priority,
        array $uploadedFiles = [],
        array $removeAttachmentIds = []
    ): array {
        if ($requestId <= 0 || $reporterId <= 0 || $categoryId <= 0) {
            return ['ok' => false, 'error' => 'Invalid request parameters.'];
        }

        $cleanLocation = trim($location);
        $cleanTitle = trim($problemTitle);
        $cleanDescription = trim($description);

        if ($cleanLocation === '' || mb_strlen($cleanLocation) > 255) {
            return ['ok' => false, 'error' => 'Location must be between 1 and 255 characters.'];
        }
        if ($cleanTitle === '' || mb_strlen($cleanTitle) > 150) {
            return ['ok' => false, 'error' => 'Problem title must be between 1 and 150 characters.'];
        }
        if ($cleanDescription === '' || mb_strlen($cleanDescription) > 5000) {
            return ['ok' => false, 'error' => 'Description must be between 1 and 5000 characters.'];
        }
        if (!in_array($priority, self::PRIORITIES, true)) {
            return ['ok' => false, 'error' => 'Invalid priority selected.'];
        }

        $filesToUpload = self::normalizeFileList($uploadedFiles);
        if (count($filesToUpload) > self::MAX_ATTACHMENTS) {
            return [
                'ok'    => false,
                'error' => sprintf('You can have a maximum of %d photos per request.', self::MAX_ATTACHMENTS),
            ];
        }

        foreach ($filesToUpload as $fileEntry) {
            $imageCheck = Validator::validateUploadedImage($fileEntry);
            if (!$imageCheck['ok']) {
                return [
                    'ok'    => false,
                    'error' => (string) ($imageCheck['error'] ?? 'Invalid image upload.'),
                ];
            }
        }

        /** @var list<string> $storedFilePaths */
        $storedFilePaths = [];
        /** @var list<string> $removedFilePaths */
        $removedFilePaths = [];

        try {
            $this->pdo->beginTransaction();

            $lockStmt = $this->pdo->prepare(
                'SELECT id, user_id, status FROM maintenance_requests WHERE id = :id FOR UPDATE'
            );
            $lockStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $lockStmt->execute();
            $row = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row) || (int) $row['user_id'] !== $reporterId) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Request not found or access denied.'];
            }

            if ((string) $row['status'] !== 'Pending') {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Only pending requests can be edited.'];
            }

            $catStmt = $this->pdo->prepare(
                "SELECT id FROM categories WHERE id = :id AND status = 'active' LIMIT 1"
            );
            $catStmt->bindValue(':id', $categoryId, PDO::PARAM_INT);
            $catStmt->execute();
            if ($catStmt->fetchColumn() === false) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Selected category is invalid or inactive.'];
            }

            $existingAttachments = $this->attachments->listForRequest($requestId);
            /** @var array<int, bool> $existingIds */
            $existingIds = [];
            foreach ($existingAttachments as $att) {
                $attId = (int) ($att['id'] ?? 0);
                if ($attId > 0) {
                    $existingIds[$attId] = true;
                }
            }

            /** @var array<int, int> $validRemovalMap */
            $validRemovalMap = [];
            foreach ($removeAttachmentIds as $rawId) {
                $intId = is_int($rawId) ? $rawId : (is_numeric($rawId) ? (int) $rawId : 0);
                if ($intId > 0 && isset($existingIds[$intId])) {
                    $validRemovalMap[$intId] = $intId;
                }
            }
            $validRemovals = array_values($validRemovalMap);

            $resultingPhotoCount = count($existingAttachments) - count($validRemovals) + count($filesToUpload);
            if ($resultingPhotoCount > self::MAX_ATTACHMENTS) {
                $this->pdo->rollBack();

                return [
                    'ok'    => false,
                    'error' => sprintf('You can have a maximum of %d photos per request.', self::MAX_ATTACHMENTS),
                ];
            }

            $updateStmt = $this->pdo->prepare(
                'UPDATE maintenance_requests
                 SET category_id = :category_id,
                     location = :location,
                     problem_title = :problem_title,
                     description = :description,
                     priority = :priority
                 WHERE id = :id'
            );
            $updateStmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
            $updateStmt->bindValue(':location', $cleanLocation);
            $updateStmt->bindValue(':problem_title', $cleanTitle);
            $updateStmt->bindValue(':description', $cleanDescription);
            $updateStmt->bindValue(':priority', $priority);
            $updateStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $updateStmt->execute();

            if ($validRemovals !== []) {
                $removedFilePaths = $this->attachments->deleteSelectedForRequest($requestId, $validRemovals);
            }

            foreach ($filesToUpload as $fileEntry) {
                $attResult = $this->attachments->storeForRequest($requestId, $reporterId, $fileEntry);
                if (!$attResult['ok']) {
                    $this->pdo->rollBack();
                    foreach ($storedFilePaths as $storedPath) {
                        $this->attachments->safeUnlinkPath($storedPath);
                    }

                    return [
                        'ok'    => false,
                        'error' => (string) ($attResult['error'] ?? 'Failed to upload attachment.'),
                    ];
                }
                if (isset($attResult['path']) && $attResult['path'] !== '') {
                    $storedFilePaths[] = $attResult['path'];
                }
            }

            $noteStmt = $this->pdo->prepare(
                "INSERT INTO maintenance_updates
                    (request_id, user_id, old_status, new_status, notes, is_internal)
                 VALUES
                    (:request_id, :user_id, 'Pending', 'Pending', 'Request details updated by reporter.', 0)"
            );
            $noteStmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $noteStmt->bindValue(':user_id', $reporterId, PDO::PARAM_INT);
            $noteStmt->execute();

            $this->pdo->commit();

            foreach ($removedFilePaths as $removedPath) {
                $this->attachments->safeUnlinkPath($removedPath);
            }

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($storedFilePaths as $storedPath) {
                $this->attachments->safeUnlinkPath($storedPath);
            }
            Logger::exception($e, 'RequestService::updatePendingByReporter');

            return ['ok' => false, 'error' => 'Unable to update the request right now.'];
        }
    }

    /**
     * Allow a reporter to withdraw (delete) their own Pending request and its attachments.
     *
     * @return array{ok: bool, error?: string}
     */
    public function withdrawPendingByReporter(int $requestId, int $reporterId): array
    {
        if ($requestId <= 0 || $reporterId <= 0) {
            return ['ok' => false, 'error' => 'Invalid request parameters.'];
        }

        $attachmentPaths = [];

        try {
            $this->pdo->beginTransaction();

            $lockStmt = $this->pdo->prepare(
                'SELECT id, user_id, status FROM maintenance_requests WHERE id = :id FOR UPDATE'
            );
            $lockStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $lockStmt->execute();
            $row = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row) || (int) $row['user_id'] !== $reporterId) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Request not found or access denied.'];
            }

            if ((string) $row['status'] !== 'Pending') {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Only pending requests can be withdrawn.'];
            }

            foreach ($this->attachments->listForRequest($requestId) as $att) {
                $resolved = $this->attachments->resolveSafePath((string) ($att['file_name'] ?? ''));
                if ($resolved !== null) {
                    $attachmentPaths[] = $resolved;
                }
            }

            $delStmt = $this->pdo->prepare('DELETE FROM maintenance_requests WHERE id = :id');
            $delStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $delStmt->execute();

            $this->pdo->commit();

            foreach ($attachmentPaths as $path) {
                $this->attachments->safeUnlinkPath($path);
            }

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::exception($e, 'RequestService::withdrawPendingByReporter');

            return ['ok' => false, 'error' => 'Unable to withdraw the request right now.'];
        }
    }

    /**
     * Assign or unassign a maintenance request to an active maintenance/admin user.
     *
     * @return array{ok: bool, error?: string}
     */
    public function assignTo(int $requestId, int $actorId, string $actorRole, ?int $assigneeId): array
    {
        if ($requestId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'error' => 'Invalid request or actor reference.'];
        }

        if (!in_array($actorRole, ['admin', 'maintenance'], true)) {
            return ['ok' => false, 'error' => 'You are not authorized to assign maintenance requests.'];
        }

        if ($actorRole === 'maintenance' && $assigneeId !== null && $assigneeId !== $actorId) {
            return [
                'ok'    => false,
                'error' => 'Maintenance staff may only claim requests for themselves or release their own assignments.',
            ];
        }

        try {
            $this->pdo->beginTransaction();

            $lockStmt = $this->pdo->prepare(
                'SELECT id, request_number, status, problem_title, assigned_to
                 FROM maintenance_requests
                 WHERE id = :id
                 FOR UPDATE'
            );
            $lockStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $lockStmt->execute();
            $row = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Maintenance request not found.'];
            }

            $currentStatus = (string) $row['status'];
            if ($currentStatus === 'Completed') {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Cannot reassign a completed maintenance request.'];
            }

            $currentAssignee = isset($row['assigned_to']) ? (int) $row['assigned_to'] : null;

            if ($actorRole === 'maintenance' && $currentAssignee !== null && $currentAssignee !== $actorId) {
                $this->pdo->rollBack();

                return [
                    'ok'    => false,
                    'error' => $assigneeId === null
                        ? 'You can only unassign requests currently assigned to you.'
                        : 'This request is already assigned to another staff member.',
                ];
            }

            if ($currentAssignee === $assigneeId) {
                $this->pdo->rollBack();

                return ['ok' => true];
            }

            $note = 'Request unassigned.';
            if ($assigneeId !== null) {
                if ($assigneeId <= 0) {
                    $this->pdo->rollBack();

                    return ['ok' => false, 'error' => 'Invalid assignee selected.'];
                }

                $userStmt = $this->pdo->prepare(
                    "SELECT id, full_name
                     FROM users
                     WHERE id = :id
                       AND status = 'active'
                       AND role IN ('maintenance', 'admin')
                     LIMIT 1"
                );
                $userStmt->bindValue(':id', $assigneeId, PDO::PARAM_INT);
                $userStmt->execute();
                $assignee = $userStmt->fetch(PDO::FETCH_ASSOC);

                if (!is_array($assignee)) {
                    $this->pdo->rollBack();

                    return ['ok' => false, 'error' => 'Selected assignee must be an active maintenance or admin user.'];
                }

                $note = sprintf('Assigned to %s.', (string) $assignee['full_name']);
            }

            $updateStmt = $this->pdo->prepare(
                'UPDATE maintenance_requests SET assigned_to = :assigned_to WHERE id = :id'
            );
            $updateStmt->bindValue(
                ':assigned_to',
                $assigneeId,
                $assigneeId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
            );
            $updateStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $updateStmt->execute();

            $logStmt = $this->pdo->prepare(
                'INSERT INTO maintenance_updates
                    (request_id, user_id, old_status, new_status, notes, is_internal)
                 VALUES
                    (:request_id, :user_id, :old_status, :new_status, :notes, 0)'
            );
            $logStmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $logStmt->bindValue(':user_id', $actorId, PDO::PARAM_INT);
            $logStmt->bindValue(':old_status', $currentStatus);
            $logStmt->bindValue(':new_status', $currentStatus);
            $logStmt->bindValue(':notes', $note);
            $logStmt->execute();

            if ($assigneeId !== null) {
                $reqNumber = (string) $row['request_number'];
                $title = (string) $row['problem_title'];
                $this->notifications->create(
                    $assigneeId,
                    $requestId,
                    "Assigned: {$reqNumber}",
                    "You have been assigned to maintenance request {$reqNumber} ({$title})."
                );
            }

            $this->pdo->commit();

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::exception($e, 'RequestService::assignTo');

            return ['ok' => false, 'error' => 'Unable to update assignment right now.'];
        }
    }

    /**
     * Transactionally transition status (or add a note at the current status) and notify reporter.
     *
     * @return array{ok: bool, error?: string}
     */
    public function updateStatus(
        int $requestId,
        int $actorId,
        string $newStatus,
        string $notes = '',
        bool $isInternal = false
    ): array {
        if ($requestId <= 0 || $actorId <= 0) {
            return ['ok' => false, 'error' => 'Invalid request or actor reference.'];
        }

        if (!in_array($newStatus, self::STATUSES, true)) {
            return ['ok' => false, 'error' => 'Invalid maintenance status.'];
        }

        $cleanNotes = trim($notes);
        if (mb_strlen($cleanNotes) > 5000) {
            return ['ok' => false, 'error' => 'Update notes must be 5000 characters or fewer.'];
        }

        try {
            $this->pdo->beginTransaction();

            $lockStmt = $this->pdo->prepare(
                'SELECT id, request_number, user_id, status, problem_title
                 FROM maintenance_requests
                 WHERE id = :id
                 FOR UPDATE'
            );
            $lockStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $lockStmt->execute();
            $row = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Maintenance request not found.'];
            }

            $currentStatus = (string) $row['status'];
            $isNoteOnly = ($newStatus === $currentStatus);

            if ($isNoteOnly) {
                if ($cleanNotes === '') {
                    $this->pdo->rollBack();

                    return ['ok' => false, 'error' => 'Please enter a note or select a new status.'];
                }
            } elseif (!self::isValidTransition($currentStatus, $newStatus)) {
                $this->pdo->rollBack();

                return [
                    'ok'    => false,
                    'error' => "Invalid status transition from {$currentStatus} to {$newStatus}.",
                ];
            }

            if (!$isNoteOnly) {
                if ($newStatus === 'Completed') {
                    $updateStmt = $this->pdo->prepare(
                        'UPDATE maintenance_requests
                         SET status = :status, completed_at = NOW(), completed_by = :completed_by
                         WHERE id = :id'
                    );
                    $updateStmt->bindValue(':status', $newStatus);
                    $updateStmt->bindValue(':completed_by', $actorId, PDO::PARAM_INT);
                    $updateStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
                    $updateStmt->execute();
                } else {
                    $updateStmt = $this->pdo->prepare(
                        'UPDATE maintenance_requests SET status = :status WHERE id = :id'
                    );
                    $updateStmt->bindValue(':status', $newStatus);
                    $updateStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
                    $updateStmt->execute();
                }
            }

            $historyStmt = $this->pdo->prepare(
                'INSERT INTO maintenance_updates
                    (request_id, user_id, old_status, new_status, notes, is_internal)
                 VALUES
                    (:request_id, :user_id, :old_status, :new_status, :notes, :is_internal)'
            );
            $historyStmt->bindValue(':request_id', $requestId, PDO::PARAM_INT);
            $historyStmt->bindValue(':user_id', $actorId, PDO::PARAM_INT);
            $historyStmt->bindValue(':old_status', $currentStatus);
            $historyStmt->bindValue(':new_status', $newStatus);
            $historyStmt->bindValue(
                ':notes',
                $cleanNotes !== '' ? $cleanNotes : null,
                $cleanNotes !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL
            );
            $historyStmt->bindValue(':is_internal', $isInternal ? 1 : 0, PDO::PARAM_INT);
            $historyStmt->execute();

            $reporterId = (int) $row['user_id'];
            $reqNumber = (string) $row['request_number'];
            $title = (string) $row['problem_title'];

            if (!$isNoteOnly) {
                $msg = "Your request \"{$title}\" moved from {$currentStatus} to {$newStatus}.";
                if (!$isInternal && $cleanNotes !== '') {
                    $msg .= " Note: {$cleanNotes}";
                }
                $this->notifications->create(
                    $reporterId,
                    $requestId,
                    "Request {$reqNumber} — {$newStatus}",
                    $msg
                );
            } elseif (!$isInternal && $reporterId !== $actorId) {
                $this->notifications->create(
                    $reporterId,
                    $requestId,
                    "Update on {$reqNumber}",
                    "A new note was added to \"{$title}\": {$cleanNotes}"
                );
            }

            $this->pdo->commit();

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::exception($e, 'RequestService::updateStatus');

            return ['ok' => false, 'error' => 'Unable to update request status right now.'];
        }
    }

    /**
     * Permanently delete a maintenance request and its stored attachment files (admin action).
     *
     * @return array{ok: bool, error?: string}
     */
    public function deleteByAdmin(int $requestId): array
    {
        if ($requestId <= 0) {
            return ['ok' => false, 'error' => 'Invalid request ID.'];
        }

        $attachmentPaths = [];

        try {
            $this->pdo->beginTransaction();

            $lockStmt = $this->pdo->prepare(
                'SELECT id FROM maintenance_requests WHERE id = :id FOR UPDATE'
            );
            $lockStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $lockStmt->execute();
            if ($lockStmt->fetchColumn() === false) {
                $this->pdo->rollBack();

                return ['ok' => false, 'error' => 'Maintenance request not found.'];
            }

            foreach ($this->attachments->listForRequest($requestId) as $att) {
                $resolved = $this->attachments->resolveSafePath((string) ($att['file_name'] ?? ''));
                if ($resolved !== null) {
                    $attachmentPaths[] = $resolved;
                }
            }

            $delStmt = $this->pdo->prepare('DELETE FROM maintenance_requests WHERE id = :id');
            $delStmt->bindValue(':id', $requestId, PDO::PARAM_INT);
            $delStmt->execute();

            $this->pdo->commit();

            foreach ($attachmentPaths as $path) {
                $this->attachments->safeUnlinkPath($path);
            }

            return ['ok' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::exception($e, 'RequestService::deleteByAdmin');

            return ['ok' => false, 'error' => 'Unable to delete the maintenance request right now.'];
        }
    }

    /**
     * Accept either a single $_FILES entry, a multi-file $_FILES['images'] entry,
     * or an already-normalized list of single-file entries.
     *
     * @param array<int|string, mixed>|null $uploadedFiles
     * @return list<array<string, mixed>>
     */
    private static function normalizeFileList(?array $uploadedFiles): array
    {
        if ($uploadedFiles === null || $uploadedFiles === []) {
            return [];
        }

        if (array_is_list($uploadedFiles)) {
            $normalized = [];
            foreach ($uploadedFiles as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                foreach (AttachmentService::normalizeUploadedFiles($entry) as $single) {
                    $normalized[] = $single;
                }
            }

            return $normalized;
        }

        return AttachmentService::normalizeUploadedFiles($uploadedFiles);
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
