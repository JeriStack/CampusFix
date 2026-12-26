<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;
use CampusFix\Services\UserService;

$requestService = new RequestService($pdo);
$categoryService = new CategoryService($pdo);
$userService = new UserService($pdo);

$stats = $requestService->getStats();
$categories = $categoryService->listAllWithCounts();
$activeCategoryCount = 0;
foreach ($categories as $cat) {
    if ((string) ($cat['status'] ?? '') === 'active') {
        $activeCategoryCount++;
    }
}

$usersSummary = $userService->list([], 1, 1);
$totalUsers = $usersSummary['pagination']['total_items'];

$recentResult = $requestService->list(['sort' => 'newest'], 1, 6);
$recentRequests = $recentResult['items'];

$openCount = $stats['pending'] + $stats['in_progress'];

$pageTitle = 'Admin Dashboard';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-gauge-high me-2 text-primary" aria-hidden="true"></i>Admin Dashboard
            </h1>
            <p class="text-muted mb-0">System-wide overview of campus maintenance operations, categories, and accounts.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="reports.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fa-solid fa-chart-column me-2" aria-hidden="true"></i>Reports
            </a>
            <a href="requests.php" class="btn btn-primary rounded-pill px-4 shadow-sm">
                <i class="fa-solid fa-list-check me-2" aria-hidden="true"></i>Manage Requests
            </a>
        </div>
    </div>

    <!-- 4 KPI Status Cards -->
    <div class="row g-3 g-lg-4 mb-4">
        <div class="col-6 col-lg-3">
            <a href="requests.php" class="cf-kpi-card cf-kpi-total h-100">
                <div class="cf-kpi-value"><?= $stats['total'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Total Requests
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=Pending" class="cf-kpi-card cf-kpi-pending h-100">
                <div class="cf-kpi-value"><?= $stats['pending'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Pending
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=In+Progress" class="cf-kpi-card cf-kpi-progress h-100">
                <div class="cf-kpi-value"><?= $stats['in_progress'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>In Progress
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="requests.php?status=Completed" class="cf-kpi-card cf-kpi-completed h-100">
                <div class="cf-kpi-value"><?= $stats['completed'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Completed
                </div>
            </a>
        </div>
    </div>

    <!-- Management Quick-Cards -->
    <div class="row g-3 g-lg-4 mb-4">
        <div class="col-sm-6 col-xl-3">
            <a href="requests.php" class="cf-glass-panel cf-admin-module-card h-100">
                <span class="cf-admin-module-icon cf-admin-module-icon-primary" aria-hidden="true">
                    <i class="fa-solid fa-clipboard-list"></i>
                </span>
                <div class="cf-admin-module-body">
                    <h2 class="cf-admin-module-title">All Requests</h2>
                    <p class="cf-admin-module-meta"><?= $openCount ?> open of <?= $stats['total'] ?> total</p>
                </div>
                <i class="fa-solid fa-chevron-right cf-admin-module-chevron" aria-hidden="true"></i>
            </a>
        </div>

        <div class="col-sm-6 col-xl-3">
            <a href="categories.php" class="cf-glass-panel cf-admin-module-card h-100">
                <span class="cf-admin-module-icon cf-admin-module-icon-info" aria-hidden="true">
                    <i class="fa-solid fa-tags"></i>
                </span>
                <div class="cf-admin-module-body">
                    <h2 class="cf-admin-module-title">Categories</h2>
                    <p class="cf-admin-module-meta"><?= $activeCategoryCount ?> active</p>
                </div>
                <i class="fa-solid fa-chevron-right cf-admin-module-chevron" aria-hidden="true"></i>
            </a>
        </div>

        <div class="col-sm-6 col-xl-3">
            <a href="users.php" class="cf-glass-panel cf-admin-module-card h-100">
                <span class="cf-admin-module-icon cf-admin-module-icon-success" aria-hidden="true">
                    <i class="fa-solid fa-users"></i>
                </span>
                <div class="cf-admin-module-body">
                    <h2 class="cf-admin-module-title">Users</h2>
                    <p class="cf-admin-module-meta"><?= $totalUsers ?> account<?= $totalUsers === 1 ? '' : 's' ?></p>
                </div>
                <i class="fa-solid fa-chevron-right cf-admin-module-chevron" aria-hidden="true"></i>
            </a>
        </div>

        <div class="col-sm-6 col-xl-3">
            <a href="reports.php" class="cf-glass-panel cf-admin-module-card h-100">
                <span class="cf-admin-module-icon cf-admin-module-icon-warning" aria-hidden="true">
                    <i class="fa-solid fa-chart-pie"></i>
                </span>
                <div class="cf-admin-module-body">
                    <h2 class="cf-admin-module-title">Analytics &amp; Reports</h2>
                    <p class="cf-admin-module-meta">Trends &amp; CSV</p>
                </div>
                <i class="fa-solid fa-chevron-right cf-admin-module-chevron" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    <!-- Recent Requests Table -->
    <div class="cf-glass-panel overflow-hidden">
        <div class="cf-glass-panel-header">
            <div class="cf-glass-panel-title">
                <span class="cf-panel-icon" aria-hidden="true">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </span>
                <h2 class="cf-glass-panel-heading">Recent Maintenance Requests</h2>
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
                        <th scope="col">Submitted</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentRequests === []): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-inbox fs-2 mb-2 d-block opacity-50" aria-hidden="true"></i>
                                No maintenance requests submitted yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentRequests as $req): ?>
                            <?php
                            $reqId = (int) ($req['id'] ?? 0);
                            $reqNum = (string) ($req['request_number'] ?? ('#' . $reqId));
                            $title = (string) ($req['problem_title'] ?? '');
                            $priority = (string) ($req['priority'] ?? 'Medium');
                            $status = (string) ($req['status'] ?? 'Pending');
                            $createdTs = strtotime((string) ($req['created_at'] ?? ''));
                            $createdFormatted = $createdTs !== false ? date('M j, Y', $createdTs) : '—';
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <a href="request_view.php?id=<?= $reqId ?>" class="cf-ref-link" title="<?= Security::e($title) ?>">
                                        <?= Security::e($reqNum) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap"><?= Badges::priorityBadge($priority) ?></td>
                                <td class="text-nowrap"><?= Badges::statusBadge($status) ?></td>
                                <td class="text-nowrap text-muted small"><?= Security::e($createdFormatted) ?></td>
                                <td class="text-nowrap">
                                    <a href="request_view.php?id=<?= $reqId ?>" class="cf-table-action-btn">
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
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
