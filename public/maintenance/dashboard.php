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

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-screwdriver-wrench me-2 text-primary" aria-hidden="true"></i>Maintenance Dashboard
            </h1>
            <p class="text-muted mb-0">
                Welcome back, <span class="fw-semibold"><?= Security::e($currentUserName) ?></span>.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="requests.php?scope=unassigned" class="btn btn-outline-primary rounded-pill px-3">
                <i class="fa-solid fa-inbox me-1" aria-hidden="true"></i>Unassigned
            </a>
            <a href="history.php" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="fa-solid fa-clock-rotate-left me-1" aria-hidden="true"></i>My History
            </a>
            <a href="requests.php" class="btn btn-primary rounded-pill px-4 shadow-sm">
                <i class="fa-solid fa-list-check me-1" aria-hidden="true"></i>Request Queue
            </a>
        </div>
    </div>

    <!-- Operational Overview: 4 KPI Cards -->
    <section aria-label="Operational summary metrics" class="row g-3 g-lg-4 mb-4">
        <div class="col-6 col-lg-3">
            <a href="requests.php" class="cf-kpi-card cf-kpi-total h-100">
                <div class="cf-kpi-value"><?= $overallStats['total'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Total Requests
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=Pending" class="cf-kpi-card cf-kpi-pending h-100">
                <div class="cf-kpi-value"><?= $overallStats['pending'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Pending
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=In+Progress" class="cf-kpi-card cf-kpi-progress h-100">
                <div class="cf-kpi-value"><?= $overallStats['in_progress'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>In Progress
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=Completed" class="cf-kpi-card cf-kpi-completed h-100">
                <div class="cf-kpi-value"><?= $overallStats['completed'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Completed
                </div>
            </a>
        </div>
    </section>

    <!-- My Workload Summary Banner -->
    <section class="cf-glass-panel cf-workload-banner mb-4" aria-label="My assigned workload">
        <div class="cf-workload-main">
            <span class="cf-workload-icon" aria-hidden="true">
                <i class="fa-solid fa-user-check"></i>
            </span>
            <div class="cf-workload-copy">
                <h2 class="cf-workload-title">My Workload</h2>
                <div class="cf-workload-stats">
                    <span class="cf-workload-pill cf-workload-pill-pending">
                        <?= $myStats['pending'] ?> Pending
                    </span>
                    <span class="cf-workload-pill cf-workload-pill-progress">
                        <?= $myStats['in_progress'] ?> In Progress
                    </span>
                    <span class="cf-workload-pill cf-workload-pill-completed">
                        <?= $myStats['completed'] ?> Completed
                    </span>
                </div>
            </div>
        </div>
        <div class="cf-workload-actions">
            <span class="cf-workload-pill cf-workload-pill-active">
                <?= $myActiveCount ?> Active
            </span>
            <a href="requests.php?scope=mine" class="cf-table-action-btn">
                My Queue <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
    </section>

    <!-- Open Queue (Pending & In Progress) -->
    <section class="cf-glass-panel overflow-hidden mb-4" aria-label="Open queue">
        <div class="cf-glass-panel-header">
            <div class="cf-glass-panel-title">
                <span class="cf-panel-icon" aria-hidden="true">
                    <i class="fa-solid fa-fire-flame-curved"></i>
                </span>
                <h2 class="cf-glass-panel-heading">Open Queue</h2>
            </div>
            <a href="requests.php" class="cf-glass-panel-link">
                View All <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 cf-table-centered">
                <thead>
                    <tr>
                        <th scope="col">Request #</th>
                        <th scope="col">Priority</th>
                        <th scope="col">Status</th>
                        <th scope="col">Assignee</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($openQueue === []): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-circle-check fs-2 mb-2 d-block text-success" aria-hidden="true"></i>
                                No open tickets in the queue right now.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($openQueue as $ticket): ?>
                            <?php
                            $ticketId = (int) ($ticket['id'] ?? 0);
                            $reqNum = (string) ($ticket['request_number'] ?? ('#' . $ticketId));
                            $title = (string) ($ticket['problem_title'] ?? '');
                            $location = (string) ($ticket['location'] ?? '');
                            $tooltip = $location !== '' ? ($title . ' — ' . $location) : $title;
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
                                <td class="text-nowrap">
                                    <a href="request_view.php?id=<?= $ticketId ?>" class="cf-ref-link" title="<?= Security::e($tooltip) ?>">
                                        <?= Security::e($reqNum) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap"><?= Badges::priorityBadge($priority) ?></td>
                                <td class="text-nowrap"><?= Badges::statusBadge($status) ?></td>
                                <td class="text-nowrap">
                                    <?php if ($assigneeName !== ''): ?>
                                        <span><?= Security::e($assigneeName) ?></span>
                                        <?php if ($assignedToId === $currentUserId): ?>
                                            <span class="badge bg-primary ms-1">You</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">Unassigned</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <a href="request_view.php?id=<?= $ticketId ?>" class="cf-table-action-btn">
                                        Manage
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- My Assigned Tickets -->
    <section class="cf-glass-panel overflow-hidden" aria-label="My assigned tickets">
        <div class="cf-glass-panel-header">
            <div class="cf-glass-panel-title">
                <span class="cf-panel-icon" aria-hidden="true">
                    <i class="fa-solid fa-clipboard-user"></i>
                </span>
                <h2 class="cf-glass-panel-heading">My Assigned Tickets</h2>
            </div>
            <a href="requests.php?scope=mine" class="cf-glass-panel-link">
                View All <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
            </a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 cf-table-centered">
                <thead>
                    <tr>
                        <th scope="col">Request #</th>
                        <th scope="col">Priority</th>
                        <th scope="col">Status</th>
                        <th scope="col">Updated</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($myAssignedTickets === []): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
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
                            $reqNum = (string) ($ticket['request_number'] ?? ('#' . $ticketId));
                            $title = (string) ($ticket['problem_title'] ?? '');
                            $location = (string) ($ticket['location'] ?? '');
                            $tooltip = $location !== '' ? ($title . ' — ' . $location) : $title;
                            $priority = (string) ($ticket['priority'] ?? 'Medium');
                            $status = (string) ($ticket['status'] ?? 'Pending');
                            $updatedRaw = (string) ($ticket['updated_at'] ?? $ticket['created_at'] ?? '');
                            $updatedTs = $updatedRaw !== '' ? strtotime($updatedRaw) : false;
                            $updatedLabel = $updatedTs !== false ? date('M j, Y', $updatedTs) : '—';
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <a href="request_view.php?id=<?= $ticketId ?>" class="cf-ref-link" title="<?= Security::e($tooltip) ?>">
                                        <?= Security::e($reqNum) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap"><?= Badges::priorityBadge($priority) ?></td>
                                <td class="text-nowrap"><?= Badges::statusBadge($status) ?></td>
                                <td class="text-nowrap small text-muted"><?= Security::e($updatedLabel) ?></td>
                                <td class="text-nowrap">
                                    <a href="request_view.php?id=<?= $ticketId ?>" class="cf-table-action-btn">
                                        Manage
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
