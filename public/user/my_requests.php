<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireReporter();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;

$userId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$status = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], RequestService::STATUSES, true)
    ? $_GET['status']
    : '';
$categoryId = isset($_GET['category_id']) && is_numeric($_GET['category_id']) && (int) $_GET['category_id'] > 0
    ? (int) $_GET['category_id']
    : 0;

$rawSort = isset($_GET['sort']) && is_string($_GET['sort']) ? trim($_GET['sort']) : 'newest';
$sortMap = [
    'newest'        => 'newest',
    'oldest'        => 'oldest',
    'updated'       => 'updated_desc',
    'updated_desc'  => 'updated_desc',
    'priority'      => 'priority_desc',
    'priority_desc' => 'priority_desc',
];
$serviceSort = $sortMap[$rawSort] ?? 'newest';
$selectedSort = match ($serviceSort) {
    'oldest'        => 'oldest',
    'updated_desc'  => 'updated',
    'priority_desc' => 'priority',
    default         => 'newest',
};

$requestedPage = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;

$filters = [
    'user_id' => $userId,
    'sort'    => $serviceSort,
];
if ($search !== '') {
    $filters['search'] = $search;
}
if ($status !== '') {
    $filters['status'] = $status;
}
if ($categoryId > 0) {
    $filters['category_id'] = $categoryId;
}

$requestService = new RequestService($pdo);
$listResult = $requestService->list($filters, $requestedPage, 10);
$requests = $listResult['items'];
$pagination = $listResult['pagination'];

$categoryService = new CategoryService($pdo);
$categories = $categoryService->listActive();

$hasActiveFilters = $search !== '' || $status !== '' || $categoryId > 0 || $selectedSort !== 'newest';
$queryParams = [
    'search'      => $search,
    'status'      => $status,
    'category_id' => $categoryId > 0 ? $categoryId : '',
    'sort'        => $selectedSort !== 'newest' ? $selectedSort : '',
];

$pageTitle = 'My Requests';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container my-4 my-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-list-check me-2 text-primary" aria-hidden="true"></i>My Requests
            </h1>
            <p class="text-muted mb-0">Search, filter, and review all maintenance requests you have submitted.</p>
        </div>
        <a href="submit_request.php" class="btn btn-primary rounded-pill px-4 shadow-sm align-self-start align-self-md-auto" data-open-submit-modal>
            <i class="fa-solid fa-plus me-2" aria-hidden="true"></i>New Request
        </a>
    </div>

    <!-- Filter Bar -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="GET" action="my_requests.php" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="search" class="form-label small fw-semibold">Search</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                        <input
                            type="search"
                            class="form-control"
                            id="search"
                            name="search"
                            value="<?= Security::e($search) ?>"
                            placeholder="Ref #, title, location..."
                        >
                    </div>
                </div>

                <div class="col-6 col-md-2">
                    <label for="status" class="form-label small fw-semibold">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All Statuses</option>
                        <?php foreach (RequestService::STATUSES as $statusOpt): ?>
                            <option value="<?= Security::e($statusOpt) ?>" <?= $status === $statusOpt ? 'selected' : '' ?>>
                                <?= Security::e($statusOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label for="category_id" class="form-label small fw-semibold">Category</label>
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

                <div class="col-6 col-md-2">
                    <label for="sort" class="form-label small fw-semibold">Sort By</label>
                    <select class="form-select" id="sort" name="sort">
                        <option value="newest" <?= $selectedSort === 'newest' ? 'selected' : '' ?>>Newest First</option>
                        <option value="oldest" <?= $selectedSort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                        <option value="updated" <?= $selectedSort === 'updated' ? 'selected' : '' ?>>Recently Updated</option>
                        <option value="priority" <?= $selectedSort === 'priority' ? 'selected' : '' ?>>Highest Priority</option>
                    </select>
                </div>

                <div class="col-6 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Apply</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="my_requests.php" class="btn btn-outline-secondary" aria-label="Reset filters" title="Reset filters">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Results Table -->
    <div class="card shadow-sm border-0 overflow-hidden">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="py-3 ps-3">Request #</th>
                            <th class="py-3">Problem Title</th>
                            <th class="py-3">Category</th>
                            <th class="py-3">Location</th>
                            <th class="py-3">Priority</th>
                            <th class="py-3">Status</th>
                            <th class="py-3">Last Updated</th>
                            <th class="py-3 pe-3 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($requests === []): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 px-3 text-muted">
                                    <i class="fa-regular fa-folder-open fs-1 mb-3 d-block" aria-hidden="true"></i>
                                    <?php if ($hasActiveFilters): ?>
                                        <p class="mb-3">No maintenance requests match your current filters.</p>
                                        <a href="my_requests.php" class="btn btn-outline-primary btn-sm rounded-pill px-4">Reset Filters</a>
                                    <?php else: ?>
                                        <p class="mb-3">You haven't submitted any maintenance requests yet.</p>
                                        <a href="submit_request.php" class="btn btn-primary btn-sm rounded-pill px-4" data-open-submit-modal>
                                            <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Submit Request
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($requests as $request): ?>
                                <?php
                                $reqId = (int) ($request['id'] ?? 0);
                                $reqNumber = (string) ($request['request_number'] ?? ('#' . $reqId));
                                $title = (string) ($request['problem_title'] ?? '');
                                $categoryName = (string) ($request['category_name'] ?? 'Uncategorized');
                                $location = (string) ($request['location'] ?? '');
                                $priority = (string) ($request['priority'] ?? 'Medium');
                                $statusVal = (string) ($request['status'] ?? 'Pending');
                                $updatedTs = strtotime((string) ($request['updated_at'] ?? ($request['created_at'] ?? '')));
                                $updatedFormatted = $updatedTs !== false ? date('M j, Y g:i A', $updatedTs) : '—';
                                ?>
                                <tr>
                                    <td class="ps-3 text-nowrap">
                                        <a href="request_view.php?id=<?= $reqId ?>" class="fw-semibold text-decoration-none">
                                            <?= Security::e($reqNumber) ?>
                                        </a>
                                    </td>
                                    <td><span class="fw-medium"><?= Security::e($title) ?></span></td>
                                    <td class="text-nowrap"><?= Security::e($categoryName) ?></td>
                                    <td><?= Security::e($location) ?></td>
                                    <td class="text-nowrap"><?= Badges::priorityBadge($priority) ?></td>
                                    <td class="text-nowrap"><?= Badges::statusBadge($statusVal) ?></td>
                                    <td class="text-nowrap text-muted small"><?= Security::e($updatedFormatted) ?></td>
                                    <td class="pe-3 text-end text-nowrap">
                                        <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">View</a>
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
    <?php if ($pagination['total_items'] > 0): ?>
        <?php
        $showingStart = $pagination['offset'] + 1;
        $showingEnd = min($pagination['total_items'], $pagination['offset'] + count($requests));
        ?>
        <nav aria-label="My requests pagination" class="mt-4 d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <p class="small text-muted mb-0">
                Showing <?= $showingStart ?>–<?= $showingEnd ?> of <?= $pagination['total_items'] ?> request<?= $pagination['total_items'] === 1 ? '' : 's' ?>
            </p>
            <?php if ($pagination['total_pages'] > 1): ?>
                <ul class="pagination flex-wrap justify-content-center mb-0">
                    <?php $prevDisabled = $pagination['page'] <= 1; ?>
                    <li class="page-item <?= $prevDisabled ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= Security::e(Pagination::queryString($queryParams, max(1, $pagination['page'] - 1))) ?>" <?= $prevDisabled ? 'tabindex="-1" aria-disabled="true"' : '' ?>>Previous</a>
                    </li>

                    <?php
                    $startPage = max(1, $pagination['page'] - 2);
                    $endPage = min($pagination['total_pages'], $pagination['page'] + 2);
                    for ($p = $startPage; $p <= $endPage; $p++):
                    ?>
                        <li class="page-item <?= $p === $pagination['page'] ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= Security::e(Pagination::queryString($queryParams, $p)) ?>" <?= $p === $pagination['page'] ? 'aria-current="page"' : '' ?>><?= $p ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php $nextDisabled = $pagination['page'] >= $pagination['total_pages']; ?>
                    <li class="page-item <?= $nextDisabled ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= Security::e(Pagination::queryString($queryParams, min($pagination['total_pages'], $pagination['page'] + 1))) ?>" <?= $nextDisabled ? 'tabindex="-1" aria-disabled="true"' : '' ?>>Next</a>
                    </li>
                </ul>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
