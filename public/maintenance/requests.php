<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireMaintenance();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);

// Sanitize GET filter parameters
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';

$rawStatus = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : 'All';
$validStatuses = array_merge(['All'], RequestService::STATUSES);
$status = in_array($rawStatus, $validStatuses, true) ? $rawStatus : 'All';

$rawCategoryId = $_GET['category_id'] ?? '';
$categoryId = is_scalar($rawCategoryId) && ctype_digit((string) $rawCategoryId) ? (int) $rawCategoryId : 0;

$rawPriority = isset($_GET['priority']) && is_string($_GET['priority']) ? trim($_GET['priority']) : '';
$priority = in_array($rawPriority, RequestService::PRIORITIES, true) ? $rawPriority : '';

$rawScope = isset($_GET['scope']) && is_string($_GET['scope']) ? trim($_GET['scope']) : 'all';
$scope = in_array($rawScope, ['all', 'mine', 'unassigned'], true) ? $rawScope : 'all';

$rawDateFrom = isset($_GET['date_from']) && is_string($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateFrom) === 1 ? $rawDateFrom : '';

$rawDateTo = isset($_GET['date_to']) && is_string($_GET['date_to']) ? trim($_GET['date_to']) : '';
$dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateTo) === 1 ? $rawDateTo : '';

$rawSort = isset($_GET['sort']) && is_string($_GET['sort']) ? trim($_GET['sort']) : 'newest';
$sortNormalize = [
    'newest'        => 'newest',
    'oldest'        => 'oldest',
    'priority'      => 'priority',
    'priority_desc' => 'priority',
    'updated'       => 'updated',
    'updated_desc'  => 'updated',
];
$sort = $sortNormalize[$rawSort] ?? 'newest';

$serviceSortMap = [
    'newest'   => 'newest',
    'oldest'   => 'oldest',
    'priority' => 'priority_desc',
    'updated'  => 'updated_desc',
];

$rawPage = $_GET['page'] ?? '1';
$page = is_scalar($rawPage) && ctype_digit((string) $rawPage) && (int) $rawPage > 0 ? (int) $rawPage : 1;

/** @var array<string, mixed> $filters */
$filters = [
    'sort' => $serviceSortMap[$sort],
];
if ($search !== '') {
    $filters['search'] = $search;
}
if ($status !== 'All') {
    $filters['status'] = $status;
}
if ($categoryId > 0) {
    $filters['category_id'] = $categoryId;
}
if ($priority !== '') {
    $filters['priority'] = $priority;
}
if ($scope === 'mine') {
    $filters['assigned_to'] = $currentUserId;
} elseif ($scope === 'unassigned') {
    $filters['unassigned_only'] = true;
}
if ($dateFrom !== '') {
    $filters['date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $filters['date_to'] = $dateTo;
}

$requestService = new RequestService($pdo);
$categoryService = new CategoryService($pdo);

$categories = $categoryService->listAllWithCounts();
$result = $requestService->list($filters, $page, 10);
$requests = $result['items'];
$pagination = $result['pagination'];

$queryParams = [
    'search'      => $search,
    'status'      => $status !== 'All' ? $status : '',
    'category_id' => $categoryId > 0 ? $categoryId : '',
    'priority'    => $priority,
    'scope'       => $scope !== 'all' ? $scope : '',
    'date_from'   => $dateFrom,
    'date_to'     => $dateTo,
    'sort'        => $sort !== 'newest' ? $sort : '',
];

$hasActiveFilters = $search !== ''
    || $status !== 'All'
    || $categoryId > 0
    || $priority !== ''
    || $scope !== 'all'
    || $dateFrom !== ''
    || $dateTo !== ''
    || $sort !== 'newest';

$showingFrom = $pagination['total_items'] > 0 ? $pagination['offset'] + 1 : 0;
$showingTo = min($pagination['offset'] + $pagination['per_page'], $pagination['total_items']);

$pageTitle = 'Maintenance Request Queue';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-list-check me-2 text-primary" aria-hidden="true"></i>Maintenance Request Queue
            </h1>
            <p class="text-muted mb-0">Filter, claim, and update individual campus maintenance tickets.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="fa-solid fa-gauge me-1" aria-hidden="true"></i>Dashboard
            </a>
            <a href="history.php" class="btn btn-outline-primary rounded-pill px-3">
                <i class="fa-solid fa-clock-rotate-left me-1" aria-hidden="true"></i>My History
            </a>
        </div>
    </div>

    <!-- Quick Scope Pills -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="requests.php?<?= Security::e(Pagination::queryString(array_merge($queryParams, ['scope' => '']), 1)) ?>"
           class="btn btn-sm rounded-pill px-3 <?= $scope === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            All Tickets
        </a>
        <a href="requests.php?<?= Security::e(Pagination::queryString(array_merge($queryParams, ['scope' => 'mine']), 1)) ?>"
           class="btn btn-sm rounded-pill px-3 <?= $scope === 'mine' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i class="fa-solid fa-user-check me-1" aria-hidden="true"></i>Assigned to Me
        </a>
        <a href="requests.php?<?= Security::e(Pagination::queryString(array_merge($queryParams, ['scope' => 'unassigned']), 1)) ?>"
           class="btn btn-sm rounded-pill px-3 <?= $scope === 'unassigned' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i class="fa-solid fa-inbox me-1" aria-hidden="true"></i>Unassigned
        </a>
    </div>

    <!-- Filter Bar -->
    <div class="card mb-4">
        <div class="card-body p-4">
            <form method="GET" action="requests.php" class="row g-3">
                <div class="col-12 col-md-6 col-lg-4">
                    <label for="search" class="form-label small fw-semibold text-muted">Search</label>
                    <input
                        type="text"
                        class="form-control"
                        id="search"
                        name="search"
                        value="<?= Security::e($search) ?>"
                        placeholder="Ref #, title, location, or description..."
                    >
                </div>
                <div class="col-6 col-md-3 col-lg-2">
                    <label for="status" class="form-label small fw-semibold text-muted">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="All" <?= $status === 'All' ? 'selected' : '' ?>>All Statuses</option>
                        <?php foreach (RequestService::STATUSES as $st): ?>
                            <option value="<?= Security::e($st) ?>" <?= $status === $st ? 'selected' : '' ?>>
                                <?= Security::e($st) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-lg-3">
                    <label for="category_id" class="form-label small fw-semibold text-muted">Category</label>
                    <select class="form-select" id="category_id" name="category_id">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <?php $catId = (int) ($cat['id'] ?? 0); ?>
                            <option value="<?= $catId ?>" <?= $categoryId === $catId ? 'selected' : '' ?>>
                                <?= Security::e((string) ($cat['name'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-lg-3">
                    <label for="priority" class="form-label small fw-semibold text-muted">Priority</label>
                    <select class="form-select" id="priority" name="priority">
                        <option value="">All Priorities</option>
                        <?php foreach (RequestService::PRIORITIES as $prio): ?>
                            <option value="<?= Security::e($prio) ?>" <?= $priority === $prio ? 'selected' : '' ?>>
                                <?= Security::e($prio) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-4 col-lg-2">
                    <label for="scope" class="form-label small fw-semibold text-muted">Assignment Scope</label>
                    <select class="form-select" id="scope" name="scope">
                        <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All Tickets</option>
                        <option value="mine" <?= $scope === 'mine' ? 'selected' : '' ?>>Assigned to Me</option>
                        <option value="unassigned" <?= $scope === 'unassigned' ? 'selected' : '' ?>>Unassigned Only</option>
                    </select>
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <label for="date_from" class="form-label small fw-semibold text-muted">Date From</label>
                    <input
                        type="date"
                        class="form-control"
                        id="date_from"
                        name="date_from"
                        value="<?= Security::e($dateFrom) ?>"
                    >
                </div>
                <div class="col-6 col-md-4 col-lg-2">
                    <label for="date_to" class="form-label small fw-semibold text-muted">Date To</label>
                    <input
                        type="date"
                        class="form-control"
                        id="date_to"
                        name="date_to"
                        value="<?= Security::e($dateTo) ?>"
                    >
                </div>
                <div class="col-6 col-md-4 col-lg-3">
                    <label for="sort" class="form-label small fw-semibold text-muted">Sort By</label>
                    <select class="form-select" id="sort" name="sort">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest Submitted</option>
                        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest Submitted</option>
                        <option value="priority" <?= $sort === 'priority' ? 'selected' : '' ?>>Highest Priority</option>
                        <option value="updated" <?= $sort === 'updated' ? 'selected' : '' ?>>Recently Updated</option>
                    </select>
                </div>
                <div class="col-12 col-md-4 col-lg-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        <i class="fa-solid fa-filter me-1" aria-hidden="true"></i>Apply
                    </button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="requests.php" class="btn btn-outline-secondary" title="Reset filters">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span class="visually-hidden">Reset Filters</span>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Results Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 px-1">
        <p class="text-muted small mb-0">
            <?php if ($pagination['total_items'] > 0): ?>
                Showing <strong><?= $showingFrom ?>–<?= $showingTo ?></strong> of <strong><?= $pagination['total_items'] ?></strong> ticket<?= $pagination['total_items'] === 1 ? '' : 's' ?>
            <?php else: ?>
                Showing <strong>0</strong> tickets
            <?php endif; ?>
        </p>
        <?php if ($pagination['total_pages'] > 1): ?>
            <p class="text-muted small mb-0">
                Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?>
            </p>
        <?php endif; ?>
    </div>

    <!-- Requests Table -->
    <div class="card overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Ticket</th>
                            <th>Reporter</th>
                            <th>Location &amp; Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Assignee</th>
                            <th>Submitted</th>
                            <th class="pe-4 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($requests === []): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-magnifying-glass fs-2 mb-3 d-block opacity-50" aria-hidden="true"></i>
                                    <div class="mb-2">No maintenance requests match your current filters.</div>
                                    <?php if ($hasActiveFilters): ?>
                                        <a href="requests.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            Clear All Filters
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $req): ?>
                                <?php
                                $reqId = (int) ($req['id'] ?? 0);
                                $reqNumber = (string) ($req['request_number'] ?? '');
                                $reqTitle = (string) ($req['problem_title'] ?? '');
                                $reqLocation = (string) ($req['location'] ?? '');
                                $reqCategory = (string) ($req['category_name'] ?? '');
                                $reqReporter = (string) ($req['reporter_name'] ?? '');
                                $reqPriority = (string) ($req['priority'] ?? 'Medium');
                                $reqStatus = (string) ($req['status'] ?? 'Pending');
                                $reqAssigneeName = isset($req['assignee_name']) && is_string($req['assignee_name'])
                                    ? $req['assignee_name']
                                    : '';
                                $reqAssignedTo = isset($req['assigned_to']) && is_numeric($req['assigned_to'])
                                    ? (int) $req['assigned_to']
                                    : 0;
                                $relatedOpenCount = (int) ($req['related_open_count'] ?? 0);
                                $createdRaw = (string) ($req['created_at'] ?? '');
                                $createdTs = $createdRaw !== '' ? strtotime($createdRaw) : false;
                                $createdLabel = $createdTs !== false ? date('M d, Y', $createdTs) : '—';
                                ?>
                                <tr>
                                    <td class="ps-4">
                                        <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                            <span class="font-monospace small fw-semibold text-primary"><?= Security::e($reqNumber) ?></span>
                                            <?php if ($relatedOpenCount > 0): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"
                                                      title="<?= $relatedOpenCount ?> other open ticket<?= $relatedOpenCount === 1 ? '' : 's' ?> at this location and category">
                                                    +<?= $relatedOpenCount ?> related
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="fw-semibold text-break"><?= Security::e($reqTitle) ?></div>
                                    </td>
                                    <td class="text-break"><?= Security::e($reqReporter) ?></td>
                                    <td>
                                        <div class="text-break"><?= Security::e($reqLocation) ?></div>
                                        <div class="small text-muted"><?= Security::e($reqCategory) ?></div>
                                    </td>
                                    <td><?= Badges::priorityBadge($reqPriority) ?></td>
                                    <td><?= Badges::statusBadge($reqStatus) ?></td>
                                    <td>
                                        <?php if ($reqAssigneeName !== ''): ?>
                                            <span class="text-break"><?= Security::e($reqAssigneeName) ?></span>
                                            <?php if ($reqAssignedTo === $currentUserId): ?>
                                                <span class="badge bg-primary-subtle text-primary-emphasis ms-1">You</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-nowrap small text-muted"><?= Security::e($createdLabel) ?></td>
                                    <td class="pe-4 text-end">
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

    <!-- Pagination -->
    <?php if ($pagination['total_pages'] > 1): ?>
        <?php
        $currentPage = $pagination['page'];
        $totalPages = $pagination['total_pages'];
        $startPage = max(1, $currentPage - 2);
        $endPage = min($totalPages, $currentPage + 2);
        ?>
        <nav aria-label="Maintenance requests pagination" class="mt-4">
            <ul class="pagination justify-content-center flex-wrap mb-0">
                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link"
                       href="requests.php?<?= Security::e(Pagination::queryString($queryParams, $currentPage - 1)) ?>"
                       aria-label="Previous page">
                        &laquo; Prev
                    </a>
                </li>
                <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>" <?= $p === $currentPage ? 'aria-current="page"' : '' ?>>
                        <a class="page-link" href="requests.php?<?= Security::e(Pagination::queryString($queryParams, $p)) ?>">
                            <?= $p ?>
                        </a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link"
                       href="requests.php?<?= Security::e(Pagination::queryString($queryParams, $currentPage + 1)) ?>"
                       aria-label="Next page">
                        Next &raquo;
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
