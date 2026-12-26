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
            <div class="card bg-primary text-white text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                    <i class="fa-solid fa-layer-group me-1" aria-hidden="true"></i>Total Requests
                </div>
                <div class="display-5 fw-bold mb-0"><?= $stats['total'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-warning text-dark text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                    <i class="fa-solid fa-clock me-1" aria-hidden="true"></i>Pending
                </div>
                <div class="display-5 fw-bold mb-0"><?= $stats['pending'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-info text-dark text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                    <i class="fa-solid fa-wrench me-1" aria-hidden="true"></i>In Progress
                </div>
                <div class="display-5 fw-bold mb-0"><?= $stats['in_progress'] ?></div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-success text-white text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">
                    <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>Completed
                </div>
                <div class="display-5 fw-bold mb-0"><?= $stats['completed'] ?></div>
            </div>
        </div>
    </div>

    <!-- Management Quick-Cards -->
    <div class="row g-3 g-lg-4 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-4">
                <div class="card-body p-4 d-flex flex-column justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                            <i class="fa-solid fa-clipboard-list fs-5" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="h6 fw-bold mb-1">All Requests</h2>
                            <p class="text-muted small mb-0"><?= $openCount ?> open of <?= $stats['total'] ?> total</p>
                        </div>
                    </div>
                    <a href="requests.php" class="btn btn-outline-primary btn-sm rounded-pill w-100">
                        Open Queue <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-4">
                <div class="card-body p-4 d-flex flex-column justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-info bg-opacity-10 text-info d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                            <i class="fa-solid fa-tags fs-5" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="h6 fw-bold mb-1">Categories</h2>
                            <p class="text-muted small mb-0"><?= count($categories) ?> total (<?= $activeCategoryCount ?> active)</p>
                        </div>
                    </div>
                    <a href="categories.php" class="btn btn-outline-primary btn-sm rounded-pill w-100">
                        Manage Categories <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-4">
                <div class="card-body p-4 d-flex flex-column justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                            <i class="fa-solid fa-users fs-5" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="h6 fw-bold mb-1">Users</h2>
                            <p class="text-muted small mb-0"><?= $totalUsers ?> registered account<?= $totalUsers === 1 ? '' : 's' ?></p>
                        </div>
                    </div>
                    <a href="users.php" class="btn btn-outline-primary btn-sm rounded-pill w-100">
                        Manage Users <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card h-100 border-0 shadow-sm rounded-4">
                <div class="card-body p-4 d-flex flex-column justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 bg-warning bg-opacity-10 text-warning d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px;">
                            <i class="fa-solid fa-chart-pie fs-5" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="h6 fw-bold mb-1">Analytics &amp; Reports</h2>
                            <p class="text-muted small mb-0">Trends, hotspots &amp; CSV export</p>
                        </div>
                    </div>
                    <a href="reports.php" class="btn btn-outline-primary btn-sm rounded-pill w-100">
                        View Reports <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Requests Table -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 class="h5 fw-bold mb-0">
                    <i class="fa-solid fa-clock-rotate-left me-2 text-primary" aria-hidden="true"></i>Recent Maintenance Requests
                </h2>
            </div>
            <a href="requests.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                View All <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4 py-3">Request #</th>
                            <th class="py-3">Problem Title</th>
                            <th class="py-3">Category</th>
                            <th class="py-3">Location</th>
                            <th class="py-3">Priority</th>
                            <th class="py-3">Status</th>
                            <th class="pe-4 py-3 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentRequests === []): ?>
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-inbox fs-2 mb-2 d-block opacity-50" aria-hidden="true"></i>
                                    No maintenance requests submitted yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentRequests as $req): ?>
                                <?php
                                $reqId = (int) ($req['id'] ?? 0);
                                $reqNum = (string) ($req['request_number'] ?? '');
                                $title = (string) ($req['problem_title'] ?? '');
                                $category = (string) ($req['category_name'] ?? '');
                                $location = (string) ($req['location'] ?? '');
                                $priority = (string) ($req['priority'] ?? 'Medium');
                                $status = (string) ($req['status'] ?? 'Pending');
                                ?>
                                <tr>
                                    <td class="ps-4 fw-semibold text-nowrap">
                                        <span class="font-monospace small"><?= Security::e($reqNum) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= Security::e($title) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary bg-opacity-25 text-body fw-medium"><?= Security::e($category) ?></span>
                                    </td>
                                    <td><?= Security::e($location) ?></td>
                                    <td><?= Badges::priorityBadge($priority) ?></td>
                                    <td><?= Badges::statusBadge($status) ?></td>
                                    <td class="pe-4 text-end text-nowrap">
                                        <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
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
