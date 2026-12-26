<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;

$requestService = new RequestService($pdo);
$categoryService = new CategoryService($pdo);

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
$rawCategoryId = isset($_GET['category_id']) && is_string($_GET['category_id']) ? trim($_GET['category_id']) : '';
$categoryId = ctype_digit($rawCategoryId) ? (int) $rawCategoryId : 0;
$priority = isset($_GET['priority']) && is_string($_GET['priority']) ? trim($_GET['priority']) : '';
$assignedToRaw = isset($_GET['assigned_to']) && is_string($_GET['assigned_to']) ? trim($_GET['assigned_to']) : '';
$dateFrom = isset($_GET['date_from']) && is_string($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) && is_string($_GET['date_to']) ? trim($_GET['date_to']) : '';
$sort = isset($_GET['sort']) && is_string($_GET['sort']) ? trim($_GET['sort']) : 'newest';
$rawPage = isset($_GET['page']) && is_string($_GET['page']) ? trim($_GET['page']) : '1';
$page = ctype_digit($rawPage) && (int) $rawPage > 0 ? (int) $rawPage : 1;

$validSorts = ['newest', 'oldest', 'priority_desc', 'priority_asc', 'status', 'updated_desc'];
if (!in_array($sort, $validSorts, true)) {
    $sort = 'newest';
}

$filters = [
    'sort' => $sort,
];
if ($search !== '') {
    $filters['search'] = $search;
}
if (in_array($status, RequestService::STATUSES, true)) {
    $filters['status'] = $status;
} else {
    $status = '';
}
if ($categoryId > 0) {
    $filters['category_id'] = $categoryId;
}
if (in_array($priority, RequestService::PRIORITIES, true)) {
    $filters['priority'] = $priority;
} else {
    $priority = '';
}
if ($assignedToRaw === 'unassigned') {
    $filters['unassigned_only'] = true;
} elseif (ctype_digit($assignedToRaw) && (int) $assignedToRaw > 0) {
    $filters['assigned_to'] = (int) $assignedToRaw;
} else {
    $assignedToRaw = '';
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
    $filters['date_from'] = $dateFrom;
} else {
    $dateFrom = '';
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
    $filters['date_to'] = $dateTo;
} else {
    $dateTo = '';
}

$result = $requestService->list($filters, $page, 12);
$requests = $result['items'];
$pagination = $result['pagination'];

$categories = $categoryService->listAllWithCounts();

$workerStmt = $pdo->query(
    "SELECT id, full_name, role
     FROM users
     WHERE status = 'active' AND role IN ('maintenance', 'admin')
     ORDER BY FIELD(role, 'maintenance', 'admin'), full_name ASC"
);
/** @var list<array<string, mixed>> $activeWorkers */
$activeWorkers = $workerStmt !== false ? $workerStmt->fetchAll(PDO::FETCH_ASSOC) : [];

$queryParams = [
    'search'      => $search,
    'status'      => $status,
    'category_id' => $categoryId > 0 ? (string) $categoryId : '',
    'priority'    => $priority,
    'assigned_to' => $assignedToRaw,
    'date_from'   => $dateFrom,
    'date_to'     => $dateTo,
    'sort'        => $sort !== 'newest' ? $sort : '',
];

$hasActiveFilters = $search !== '' || $status !== '' || $categoryId > 0 || $priority !== ''
    || $assignedToRaw !== '' || $dateFrom !== '' || $dateTo !== '' || $sort !== 'newest';

$pageTitle = 'All Maintenance Requests';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-list-check me-2 text-primary" aria-hidden="true"></i>All Maintenance Requests
            </h1>
            <p class="text-muted mb-0">
                Showing <?= count($requests) ?> of <?= $pagination['total_items'] ?> ticket<?= $pagination['total_items'] === 1 ? '' : 's' ?>
                (Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?>)
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="reports.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fa-solid fa-chart-column me-2" aria-hidden="true"></i>Reports
            </a>
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4">
                <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Dashboard
            </a>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="cf-filter-bar mb-4">
        <form method="GET" action="requests.php" class="cf-filter-row">
            <div class="cf-search-field">
                <label for="search" class="visually-hidden">Search requests</label>
                <i class="fa-solid fa-magnifying-glass cf-search-icon" aria-hidden="true"></i>
                <input
                    type="search"
                    class="cf-search-input"
                    id="search"
                    name="search"
                    value="<?= Security::e($search) ?>"
                    placeholder="Search requests..."
                >
            </div>

            <label for="status" class="visually-hidden">Status</label>
            <select class="form-select cf-filter-select" id="status" name="status" data-auto-submit>
                <option value="">All statuses</option>
                <?php foreach (RequestService::STATUSES as $statusOpt): ?>
                    <option value="<?= Security::e($statusOpt) ?>" <?= $status === $statusOpt ? 'selected' : '' ?>>
                        <?= Security::e($statusOpt) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="category_id" class="visually-hidden">Category</label>
            <select class="form-select cf-filter-select" id="category_id" name="category_id" data-auto-submit>
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <?php
                    $catId = (int) ($cat['id'] ?? 0);
                    $catName = (string) ($cat['name'] ?? '');
                    $isInactive = (string) ($cat['status'] ?? 'active') !== 'active';
                    ?>
                    <option value="<?= $catId ?>" <?= $categoryId === $catId ? 'selected' : '' ?>>
                        <?= Security::e($catName) ?><?= $isInactive ? ' (Inactive)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="priority" class="visually-hidden">Priority</label>
            <select class="form-select cf-filter-select" id="priority" name="priority" data-auto-submit>
                <option value="">All priorities</option>
                <?php foreach (RequestService::PRIORITIES as $prioOpt): ?>
                    <option value="<?= Security::e($prioOpt) ?>" <?= $priority === $prioOpt ? 'selected' : '' ?>>
                        <?= Security::e($prioOpt) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="assigned_to" class="visually-hidden">Assignee</label>
            <select class="form-select cf-filter-select" id="assigned_to" name="assigned_to" data-auto-submit>
                <option value="">All assignees</option>
                <option value="unassigned" <?= $assignedToRaw === 'unassigned' ? 'selected' : '' ?>>Unassigned</option>
                <?php foreach ($activeWorkers as $worker): ?>
                    <?php
                    $workerId = (int) ($worker['id'] ?? 0);
                    $workerName = (string) ($worker['full_name'] ?? '');
                    $workerRole = (string) ($worker['role'] ?? '');
                    ?>
                    <option value="<?= $workerId ?>" <?= $assignedToRaw === (string) $workerId ? 'selected' : '' ?>>
                        <?= Security::e($workerName) ?> (<?= Security::e(ucfirst($workerRole)) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="sort" class="visually-hidden">Sort by</label>
            <select class="form-select cf-filter-select" id="sort" name="sort" data-auto-submit>
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest</option>
                <option value="priority_desc" <?= $sort === 'priority_desc' ? 'selected' : '' ?>>Priority &darr;</option>
                <option value="priority_asc" <?= $sort === 'priority_asc' ? 'selected' : '' ?>>Priority &uarr;</option>
                <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Status</option>
                <option value="updated_desc" <?= $sort === 'updated_desc' ? 'selected' : '' ?>>Updated</option>
            </select>

            <div class="cf-filter-date-group">
                <label for="date_from" class="cf-filter-date-label">From</label>
                <input
                    type="date"
                    class="cf-filter-date-input"
                    id="date_from"
                    name="date_from"
                    value="<?= Security::e($dateFrom) ?>"
                    data-auto-submit
                >
            </div>

            <div class="cf-filter-date-group">
                <label for="date_to" class="cf-filter-date-label">To</label>
                <input
                    type="date"
                    class="cf-filter-date-input"
                    id="date_to"
                    name="date_to"
                    value="<?= Security::e($dateTo) ?>"
                    data-auto-submit
                >
            </div>

            <div class="cf-filter-actions">
                <button type="submit" class="btn btn-primary cf-filter-submit">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <span>Search</span>
                </button>
                <?php if ($hasActiveFilters): ?>
                    <a href="requests.php" class="cf-filter-clear" aria-label="Clear filters">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Requests Table -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4 py-3">Ticket</th>
                            <th class="py-3">Reporter</th>
                            <th class="py-3">Location &amp; Category</th>
                            <th class="py-3">Priority</th>
                            <th class="py-3">Status</th>
                            <th class="py-3">Assignee</th>
                            <th class="py-3">Submitted</th>
                            <th class="pe-4 py-3 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($requests === []): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-magnifying-glass fs-2 mb-3 d-block opacity-50" aria-hidden="true"></i>
                                    No maintenance requests found matching your criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $req): ?>
                                <?php
                                $reqId = (int) ($req['id'] ?? 0);
                                $reqNum = (string) ($req['request_number'] ?? '');
                                $title = (string) ($req['problem_title'] ?? '');
                                $reporterName = (string) ($req['reporter_name'] ?? '');
                                $reporterRole = (string) ($req['reporter_role'] ?? '');
                                $location = (string) ($req['location'] ?? '');
                                $categoryName = (string) ($req['category_name'] ?? '');
                                $priorityVal = (string) ($req['priority'] ?? 'Medium');
                                $statusVal = (string) ($req['status'] ?? 'Pending');
                                $assigneeName = isset($req['assignee_name']) && is_string($req['assignee_name']) ? trim($req['assignee_name']) : '';
                                $relatedCount = (int) ($req['related_open_count'] ?? 0);
                                $createdAt = (string) ($req['created_at'] ?? '');
                                $createdTs = strtotime($createdAt);
                                $createdFormatted = $createdTs !== false ? date('M d, Y', $createdTs) : '—';
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span class="font-monospace small fw-semibold text-primary"><?= Security::e($reqNum) ?></span>
                                            <?php if ($relatedCount > 0): ?>
                                                <span
                                                    class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle"
                                                    title="Other open requests in the same location and category"
                                                >
                                                    +<?= $relatedCount ?> related
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="fw-semibold"><?= Security::e($title) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= Security::e($reporterName) ?></div>
                                        <div class="small text-muted"><?= Security::e(ucfirst($reporterRole)) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= Security::e($location) ?></div>
                                        <div class="small text-muted"><?= Security::e($categoryName) ?></div>
                                    </td>
                                    <td><?= Badges::priorityBadge($priorityVal) ?></td>
                                    <td><?= Badges::statusBadge($statusVal) ?></td>
                                    <td>
                                        <?php if ($assigneeName !== ''): ?>
                                            <span class="fw-medium">
                                                <i class="fa-solid fa-user-check me-1 text-primary small" aria-hidden="true"></i><?= Security::e($assigneeName) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small fst-italic">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap text-muted small"><?= Security::e($createdFormatted) ?></td>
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

        <?php if ($pagination['total_pages'] > 1): ?>
            <div class="card-footer py-3 px-4 bg-transparent border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-muted">
                    Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?>
                </div>
                <nav aria-label="Maintenance requests pagination">
                    <ul class="pagination pagination-sm flex-wrap justify-content-center mb-0">
                        <li class="page-item <?= $pagination['page'] <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="requests.php?<?= Security::e(Pagination::queryString($queryParams, $pagination['page'] - 1)) ?>" aria-label="Previous page">
                                &laquo; Prev
                            </a>
                        </li>
                        <?php
                        $startPage = max(1, $pagination['page'] - 2);
                        $endPage = min($pagination['total_pages'], $pagination['page'] + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?= $p === $pagination['page'] ? 'active' : '' ?>">
                                <a class="page-link" href="requests.php?<?= Security::e(Pagination::queryString($queryParams, $p)) ?>">
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $pagination['page'] >= $pagination['total_pages'] ? 'disabled' : '' ?>">
                            <a class="page-link" href="requests.php?<?= Security::e(Pagination::queryString($queryParams, $pagination['page'] + 1)) ?>" aria-label="Next page">
                                Next &raquo;
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
