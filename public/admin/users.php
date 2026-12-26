<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\AccountId;
use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Services\UserService;

$userService = new UserService($pdo);

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$role = isset($_GET['role']) && is_string($_GET['role']) ? trim($_GET['role']) : '';
$status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
$rawPage = isset($_GET['page']) && is_string($_GET['page']) ? trim($_GET['page']) : '1';
$page = ctype_digit($rawPage) && (int) $rawPage > 0 ? (int) $rawPage : 1;

$filters = [];
if ($search !== '') {
    $filters['search'] = $search;
}
if (in_array($role, UserService::ROLES, true)) {
    $filters['role'] = $role;
} else {
    $role = '';
}
if (in_array($status, UserService::STATUSES, true)) {
    $filters['status'] = $status;
} else {
    $status = '';
}

$result = $userService->list($filters, $page, 15);
$users = $result['items'];
$pagination = $result['pagination'];

$currentUserId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

$queryParams = [
    'search' => $search,
    'role'   => $role,
    'status' => $status,
];
$hasActiveFilters = $search !== '' || $role !== '' || $status !== '';

$pageTitle = 'Manage Users';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-users me-2 text-primary" aria-hidden="true"></i>Manage Users
            </h1>
            <p class="text-muted mb-0">
                Showing <?= count($users) ?> of <?= $pagination['total_items'] ?> user account<?= $pagination['total_items'] === 1 ? '' : 's' ?>
                (Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?>)
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="../auth/register.php" class="btn btn-primary shadow-sm rounded-pill px-4" data-open-register-modal aria-haspopup="dialog" aria-controls="registerModal">
                <i class="fa-solid fa-user-plus me-2" aria-hidden="true"></i>Register User
            </a>
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4">
                <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Dashboard
            </a>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="cf-filter-bar mb-4">
        <form method="GET" action="users.php" class="cf-filter-row">
            <div class="cf-search-field">
                <label for="search" class="visually-hidden">Search name or email</label>
                <i class="fa-solid fa-magnifying-glass cf-search-icon" aria-hidden="true"></i>
                <input
                    type="search"
                    class="cf-search-input"
                    id="search"
                    name="search"
                    value="<?= Security::e($search) ?>"
                    placeholder="Search name or email..."
                >
            </div>

            <label for="role" class="visually-hidden">Role</label>
            <select class="form-select cf-filter-select" id="role" name="role" data-auto-submit>
                <option value="">All roles</option>
                <?php foreach (UserService::ROLES as $roleOpt): ?>
                    <option value="<?= Security::e($roleOpt) ?>" <?= $role === $roleOpt ? 'selected' : '' ?>>
                        <?= Security::e(ucfirst($roleOpt)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="status" class="visually-hidden">Account status</label>
            <select class="form-select cf-filter-select" id="status" name="status" data-auto-submit>
                <option value="">All statuses</option>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>

            <div class="cf-filter-actions">
                <button type="submit" class="btn btn-primary cf-filter-submit" aria-label="Search" title="Search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <span class="d-lg-none">Search</span>
                </button>
                <?php if ($hasActiveFilters): ?>
                    <a href="users.php" class="cf-filter-clear" aria-label="Clear filters">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Users Table -->
    <div class="cf-glass-panel overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 cf-table-centered">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Name</th>
                        <th scope="col">Email</th>
                        <th scope="col">Role</th>
                        <th scope="col">Account Status</th>
                        <th scope="col">Registered</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($users === []): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-users-slash fs-2 mb-2 d-block opacity-50" aria-hidden="true"></i>
                                No users found matching your criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <?php
                            $uid = (int) ($u['id'] ?? 0);
                            $fullName = (string) ($u['full_name'] ?? '');
                            $email = (string) ($u['email'] ?? '');
                            $userRole = (string) ($u['role'] ?? 'student');
                            $userStatus = (string) ($u['status'] ?? 'active');
                            $createdRaw = isset($u['created_at']) && is_string($u['created_at']) ? $u['created_at'] : '';
                            $createdTs = $createdRaw !== '' ? strtotime($createdRaw) : false;
                            $createdFormatted = $createdTs !== false ? date('M d, Y', $createdTs) : '—';
                            $formattedAccountId = AccountId::format($uid, $userRole, $createdRaw !== '' ? $createdRaw : null);
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <code class="cf-account-id-code"><?= Security::e($formattedAccountId) ?></code>
                                </td>
                                <td class="fw-semibold text-nowrap">
                                    <?= Security::e($fullName) ?>
                                    <?php if ($uid === $currentUserId): ?>
                                        <span class="badge bg-primary ms-1">You</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-break cf-col-email">
                                    <a href="mailto:<?= Security::e($email) ?>" class="text-decoration-none">
                                        <?= Security::e($email) ?>
                                    </a>
                                </td>
                                <td class="text-nowrap"><?= Badges::roleBadge($userRole) ?></td>
                                <td class="text-nowrap"><?= Badges::accountStatusBadge($userStatus) ?></td>
                                <td class="text-muted small text-nowrap"><?= Security::e($createdFormatted) ?></td>
                                <td class="text-nowrap">
                                    <a href="user_view.php?id=<?= $uid ?>" class="cf-table-action-btn">
                                        Manage
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pagination['total_pages'] > 1): ?>
            <div class="cf-glass-panel-footer">
                <div class="small text-muted">
                    Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?>
                </div>
                <nav aria-label="Users pagination">
                    <ul class="pagination pagination-sm flex-wrap justify-content-center mb-0">
                        <?php $prevDisabled = $pagination['page'] <= 1; ?>
                        <li class="page-item <?= $prevDisabled ? 'disabled' : '' ?>">
                            <a class="page-link" href="users.php?<?= Security::e(Pagination::queryString($queryParams, max(1, $pagination['page'] - 1))) ?>" aria-label="Previous page" <?= $prevDisabled ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                &laquo; Prev
                            </a>
                        </li>
                        <?php
                        $startPage = max(1, $pagination['page'] - 2);
                        $endPage = min($pagination['total_pages'], $pagination['page'] + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?= $p === $pagination['page'] ? 'active' : '' ?>">
                                <a class="page-link" href="users.php?<?= Security::e(Pagination::queryString($queryParams, $p)) ?>" <?= $p === $pagination['page'] ? 'aria-current="page"' : '' ?>>
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <?php $nextDisabled = $pagination['page'] >= $pagination['total_pages']; ?>
                        <li class="page-item <?= $nextDisabled ? 'disabled' : '' ?>">
                            <a class="page-link" href="users.php?<?= Security::e(Pagination::queryString($queryParams, min($pagination['total_pages'], $pagination['page'] + 1))) ?>" aria-label="Next page" <?= $nextDisabled ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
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
