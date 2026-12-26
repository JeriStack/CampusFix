<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireMaintenance();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

$rawPage = $_GET['page'] ?? '1';
$page = is_scalar($rawPage) && ctype_digit((string) $rawPage) && (int) $rawPage > 0 ? (int) $rawPage : 1;
$perPage = 15;

// Count updates performed by the current user
$countStmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM maintenance_updates mu
     INNER JOIN maintenance_requests mr ON mr.id = mu.request_id
     INNER JOIN categories c ON c.id = mr.category_id
     WHERE mu.user_id = :user_id'
);
$countStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
$countStmt->execute();
$totalItems = (int) $countStmt->fetchColumn();

$pagination = Pagination::calculate($totalItems, $page, $perPage);

// Fetch paginated updates newest first
$listStmt = $pdo->prepare(
    'SELECT
        mu.id,
        mu.request_id,
        mu.old_status,
        mu.new_status,
        mu.notes,
        mu.is_internal,
        mu.created_at,
        mr.request_number,
        mr.problem_title,
        mr.location,
        c.name AS category_name
     FROM maintenance_updates mu
     INNER JOIN maintenance_requests mr ON mr.id = mu.request_id
     INNER JOIN categories c ON c.id = mr.category_id
     WHERE mu.user_id = :user_id
     ORDER BY mu.created_at DESC, mu.id DESC
     LIMIT :limit OFFSET :offset'
);
$listStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
$listStmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
$listStmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
$listStmt->execute();

/** @var list<array<string, mixed>> $updates */
$updates = $listStmt->fetchAll(PDO::FETCH_ASSOC);

// Count total tickets completed by current user
$completedStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM maintenance_requests WHERE completed_by = :user_id'
);
$completedStmt->bindValue(':user_id', $currentUserId, PDO::PARAM_INT);
$completedStmt->execute();
$completedByMeCount = (int) $completedStmt->fetchColumn();

$showingFrom = $pagination['total_items'] > 0 ? $pagination['offset'] + 1 : 0;
$showingTo = min($pagination['offset'] + $pagination['per_page'], $pagination['total_items']);

$pageTitle = 'My Maintenance History';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-clock-rotate-left me-2 text-primary" aria-hidden="true"></i>My Maintenance History
            </h1>
            <p class="text-muted mb-0">Chronological log of all status updates, assignments, and remarks you have recorded.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="fa-solid fa-gauge me-1" aria-hidden="true"></i>Dashboard
            </a>
            <a href="requests.php" class="btn btn-primary rounded-pill px-4">
                <i class="fa-solid fa-list-check me-1" aria-hidden="true"></i>Request Queue
            </a>
        </div>
    </div>

    <!-- Summary Strip -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card p-3 h-100">
                <div class="small text-muted text-uppercase fw-semibold mb-1">Updates Logged</div>
                <div class="h3 fw-bold mb-0"><?= $totalItems ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card p-3 h-100">
                <div class="small text-muted text-uppercase fw-semibold mb-1">Tickets Completed</div>
                <div class="h3 fw-bold text-success mb-0"><?= $completedByMeCount ?></div>
            </div>
        </div>
    </div>

    <!-- Results Count -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 px-1">
        <p class="text-muted small mb-0">
            <?php if ($pagination['total_items'] > 0): ?>
                Showing <strong><?= $showingFrom ?>–<?= $showingTo ?></strong> of <strong><?= $pagination['total_items'] ?></strong> update<?= $pagination['total_items'] === 1 ? '' : 's' ?>
            <?php else: ?>
                Showing <strong>0</strong> updates
            <?php endif; ?>
        </p>
        <?php if ($pagination['total_pages'] > 1): ?>
            <p class="text-muted small mb-0">
                Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?>
            </p>
        <?php endif; ?>
    </div>

    <!-- History Table -->
    <div class="card overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Ticket</th>
                            <th>Location &amp; Category</th>
                            <th>Status Transition</th>
                            <th>Notes</th>
                            <th>Timestamp</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($updates === []): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-clock-rotate-left fs-2 mb-3 d-block opacity-50" aria-hidden="true"></i>
                                    <div class="mb-2">You have not recorded any maintenance updates yet.</div>
                                    <a href="requests.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                        Go to Request Queue
                                    </a>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($updates as $row): ?>
                                <?php
                                $reqId = (int) ($row['request_id'] ?? 0);
                                $reqNum = (string) ($row['request_number'] ?? '');
                                $title = (string) ($row['problem_title'] ?? '');
                                $location = (string) ($row['location'] ?? '');
                                $categoryName = (string) ($row['category_name'] ?? '');
                                $oldStatus = isset($row['old_status']) && is_string($row['old_status']) ? $row['old_status'] : null;
                                $newStatus = (string) ($row['new_status'] ?? '');
                                $notes = isset($row['notes']) && is_string($row['notes']) ? trim($row['notes']) : '';
                                $isInternal = ((int) ($row['is_internal'] ?? 0)) === 1;
                                $createdRaw = (string) ($row['created_at'] ?? '');
                                $createdTs = $createdRaw !== '' ? strtotime($createdRaw) : false;
                                $createdLabel = $createdTs !== false ? date('M d, Y g:i A', $createdTs) : '—';
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="font-monospace small fw-semibold text-primary"><?= Security::e($reqNum) ?></div>
                                        <div class="fw-semibold text-break"><?= Security::e($title) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-break"><?= Security::e($location) ?></div>
                                        <div class="small text-muted"><?= Security::e($categoryName) ?></div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            <?php if ($oldStatus === null): ?>
                                                <?= Badges::statusBadge($newStatus) ?>
                                            <?php elseif ($oldStatus !== $newStatus): ?>
                                                <?= Badges::statusBadge($oldStatus) ?>
                                                <i class="fa-solid fa-arrow-right small text-muted" aria-hidden="true"></i>
                                                <?= Badges::statusBadge($newStatus) ?>
                                            <?php else: ?>
                                                <?= Badges::statusBadge($newStatus) ?>
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis">Note</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="max-width: 300px;">
                                        <?php if ($isInternal): ?>
                                            <div class="mb-1">
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Internal
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($notes !== ''): ?>
                                            <div class="small text-break"><?= nl2br(Security::e($notes)) ?></div>
                                        <?php else: ?>
                                            <span class="small text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap small text-muted"><?= Security::e($createdLabel) ?></td>
                                    <td class="pe-4 text-end">
                                        <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($pagination['total_pages'] > 1): ?>
        <?php
        $currentPage = $pagination['page'];
        $totalPages = $pagination['total_pages'];
        $startPage = max(1, $currentPage - 2);
        $endPage = min($totalPages, $currentPage + 2);
        ?>
        <nav aria-label="Maintenance history pagination" class="mt-4">
            <ul class="pagination justify-content-center flex-wrap mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link"
                       href="history.php?<?= Security::e(Pagination::queryString([], $currentPage - 1)) ?>"
                       aria-label="Previous page">
                        &laquo; Prev
                    </a>
                </li>
                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>" <?= $p === $currentPage ? 'aria-current="page"' : '' ?>>
                        <a class="page-link" href="history.php?<?= Security::e(Pagination::queryString([], $p)) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link"
                       href="history.php?<?= Security::e(Pagination::queryString([], $currentPage + 1)) ?>"
                       aria-label="Next page">
                        Next &raquo;
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
