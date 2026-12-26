<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireMaintenance();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\RequestService;

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$currentUserName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name'])
    ? $_SESSION['full_name']
    : 'Maintenance Staff';

$requestService = new RequestService($pdo);
$overallStats = $requestService->getStats();
$myStats = $requestService->getStats(null, $currentUserId);
$myActiveCount = $myStats['pending'] + $myStats['in_progress'];

// Latest 6 open tickets (Pending & In Progress)
$openQueueStmt = $pdo->query(
    "SELECT
        mr.id,
        mr.request_number,
        mr.problem_title,
        mr.location,
        mr.priority,
        mr.status,
        mr.assigned_to,
        mr.created_at,
        c.name AS category_name,
        assignee.full_name AS assignee_name
     FROM maintenance_requests mr
     INNER JOIN categories c ON c.id = mr.category_id
     LEFT JOIN users assignee ON assignee.id = mr.assigned_to
     WHERE mr.status IN ('Pending', 'In Progress')
     ORDER BY mr.created_at DESC, mr.id DESC
     LIMIT 6"
);
/** @var list<array<string, mixed>> $openQueue */
$openQueue = $openQueueStmt !== false ? $openQueueStmt->fetchAll(PDO::FETCH_ASSOC) : [];

// My assigned tickets (ordered so Pending and In Progress appear first)
$myAssignedResult = $requestService->list(
    [
        'assigned_to' => $currentUserId,
        'sort'        => 'status',
    ],
    1,
    6
);
$myAssignedTickets = $myAssignedResult['items'];

$pageTitle = 'Maintenance Dashboard';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-screwdriver-wrench me-2 text-primary" aria-hidden="true"></i>Maintenance Dashboard
            </h1>
            <p class="text-muted mb-0">
                Welcome back, <span class="fw-semibold"><?= Security::e($currentUserName) ?></span>. Monitor active tickets and manage your workload.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="requests.php?scope=unassigned" class="btn btn-outline-primary rounded-pill px-3">
                <i class="fa-solid fa-inbox me-1" aria-hidden="true"></i>Unassigned
            </a>
            <a href="history.php" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="fa-solid fa-clock-rotate-left me-1" aria-hidden="true"></i>My History
            </a>
            <a href="requests.php" class="btn btn-primary rounded-pill px-4">
                <i class="fa-solid fa-list-check me-1" aria-hidden="true"></i>Request Queue
            </a>
        </div>
    </div>

    <!-- Operational Overview: 4 Stat Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <a href="requests.php" class="text-decoration-none d-block h-100">
                <div class="card h-100 p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Total Requests</span>
                        <span class="badge bg-primary-subtle text-primary-emphasis rounded-pill px-2 py-1">
                            <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                        </span>
                    </div>
                    <div class="display-6 fw-bold mb-0"><?= $overallStats['total'] ?></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=Pending" class="text-decoration-none d-block h-100">
                <div class="card h-100 p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Pending</span>
                        <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-2 py-1">
                            <i class="fa-solid fa-clock" aria-hidden="true"></i>
                        </span>
                    </div>
                    <div class="display-6 fw-bold mb-0"><?= $overallStats['pending'] ?></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=In+Progress" class="text-decoration-none d-block h-100">
                <div class="card h-100 p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">In Progress</span>
                        <span class="badge bg-info-subtle text-info-emphasis rounded-pill px-2 py-1">
                            <i class="fa-solid fa-wrench" aria-hidden="true"></i>
                        </span>
                    </div>
                    <div class="display-6 fw-bold mb-0"><?= $overallStats['in_progress'] ?></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=Completed" class="text-decoration-none d-block h-100">
                <div class="card h-100 p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-muted small fw-semibold text-uppercase">Completed</span>
                        <span class="badge bg-success-subtle text-success-emphasis rounded-pill px-2 py-1">
                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        </span>
                    </div>
                    <div class="display-6 fw-bold mb-0"><?= $overallStats['completed'] ?></div>
                </div>
            </a>
        </div>
    </div>

    <!-- My Assigned Active Tickets Summary Card -->
    <div class="card mb-4 border-start border-4 border-primary">
        <div class="card-body p-4">
            <div class="row align-items-center g-3">
                <div class="col-md-7">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-primary-subtle text-primary-emphasis d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px;">
                            <i class="fa-solid fa-user-check fs-4" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="h5 fw-bold mb-1">My Assigned Active Tickets</h2>
                            <p class="text-muted small mb-0">
                                You currently have <strong class="text-body"><?= $myActiveCount ?></strong> active assigned ticket<?= $myActiveCount === 1 ? '' : 's' ?>
                                (<?= $myStats['pending'] ?> Pending, <?= $myStats['in_progress'] ?> In Progress)
                                and <?= $myStats['completed'] ?> Completed out of <?= $myStats['total'] ?> total assigned.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="col-md-5 d-flex flex-wrap align-items-center justify-content-md-end gap-2">
                    <span class="badge bg-primary fs-6 rounded-pill px-3 py-2">
                        <?= $myActiveCount ?> Active
                    </span>
                    <a href="requests.php?scope=mine" class="btn btn-outline-primary rounded-pill px-3">
                        View My Queue <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Open Queue (Pending & In Progress) -->
    <div class="card mb-4 overflow-hidden">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 px-4">
            <h2 class="h5 fw-bold mb-0">
                <i class="fa-solid fa-fire-flame-curved me-2 text-warning" aria-hidden="true"></i>Open Queue (Pending &amp; In Progress)
            </h2>
            <a href="requests.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">View All Requests</a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Ticket</th>
                            <th>Location &amp; Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Assignee</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($openQueue === []): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-circle-check fs-2 mb-2 d-block text-success" aria-hidden="true"></i>
                                    No open tickets in the queue right now.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($openQueue as $ticket): ?>
                                <?php
                                $ticketId = (int) ($ticket['id'] ?? 0);
                                $reqNum = (string) ($ticket['request_number'] ?? '');
                                $title = (string) ($ticket['problem_title'] ?? '');
                                $location = (string) ($ticket['location'] ?? '');
                                $catName = (string) ($ticket['category_name'] ?? '');
                                $priority = (string) ($ticket['priority'] ?? 'Medium');
                                $status = (string) ($ticket['status'] ?? 'Pending');
                                $assigneeName = isset($ticket['assignee_name']) && is_string($ticket['assignee_name'])
                                    ? $ticket['assignee_name']
                                    : '';
                                $assignedToId = isset($ticket['assigned_to']) && is_numeric($ticket['assigned_to'])
                                    ? (int) $ticket['assigned_to']
                                    : 0;
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="font-monospace small fw-semibold text-primary"><?= Security::e($reqNum) ?></div>
                                        <div class="fw-semibold text-break"><?= Security::e($title) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-break"><?= Security::e($location) ?></div>
                                        <div class="small text-muted"><?= Security::e($catName) ?></div>
                                    </td>
                                    <td><?= Badges::priorityBadge($priority) ?></td>
                                    <td><?= Badges::statusBadge($status) ?></td>
                                    <td>
                                        <?php if ($assigneeName !== ''): ?>
                                            <span><?= Security::e($assigneeName) ?></span>
                                            <?php if ($assignedToId === $currentUserId): ?>
                                                <span class="badge bg-primary-subtle text-primary-emphasis ms-1">You</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-4 text-end">
                                        <a href="request_view.php?id=<?= $ticketId ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            Manage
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

    <!-- My Assigned Tickets -->
    <div class="card overflow-hidden">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3 px-4">
            <h2 class="h5 fw-bold mb-0">
                <i class="fa-solid fa-clipboard-user me-2 text-primary" aria-hidden="true"></i>My Assigned Tickets
            </h2>
            <a href="requests.php?scope=mine" class="btn btn-sm btn-outline-primary rounded-pill px-3">View All Assigned</a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Ticket</th>
                            <th>Location &amp; Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($myAssignedTickets === []): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-inbox fs-2 mb-2 d-block opacity-50" aria-hidden="true"></i>
                                    You have no assigned tickets yet.
                                    <div class="mt-2">
                                        <a href="requests.php?scope=unassigned" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            Browse Unassigned Tickets
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($myAssignedTickets as $ticket): ?>
                                <?php
                                $ticketId = (int) ($ticket['id'] ?? 0);
                                $reqNum = (string) ($ticket['request_number'] ?? '');
                                $title = (string) ($ticket['problem_title'] ?? '');
                                $location = (string) ($ticket['location'] ?? '');
                                $catName = (string) ($ticket['category_name'] ?? '');
                                $priority = (string) ($ticket['priority'] ?? 'Medium');
                                $status = (string) ($ticket['status'] ?? 'Pending');
                                $updatedRaw = (string) ($ticket['updated_at'] ?? $ticket['created_at'] ?? '');
                                $updatedTs = $updatedRaw !== '' ? strtotime($updatedRaw) : false;
                                $updatedLabel = $updatedTs !== false ? date('M d, Y', $updatedTs) : '—';
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="font-monospace small fw-semibold text-primary"><?= Security::e($reqNum) ?></div>
                                        <div class="fw-semibold text-break"><?= Security::e($title) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-break"><?= Security::e($location) ?></div>
                                        <div class="small text-muted"><?= Security::e($catName) ?></div>
                                    </td>
                                    <td><?= Badges::priorityBadge($priority) ?></td>
                                    <td><?= Badges::statusBadge($status) ?></td>
                                    <td class="text-nowrap small text-muted"><?= Security::e($updatedLabel) ?></td>
                                    <td class="pe-4 text-end">
                                        <a href="request_view.php?id=<?= $ticketId ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            Manage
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
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
