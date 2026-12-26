<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\AccountId;
use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\UserService;

$rawId = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';
$id = ctype_digit($rawId) ? (int) $rawId : 0;

if ($id <= 0) {
    $_SESSION['flash_error'] = 'Invalid user account ID.';
    Security::safeRedirect(BASE_URL . '/admin/users.php');
}

$userService = new UserService($pdo);
$user = $userService->findById($id);

if ($user === null) {
    $_SESSION['flash_error'] = 'User account not found.';
    Security::safeRedirect(BASE_URL . '/admin/users.php');
}

$currentUserId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$userId = (int) ($user['id'] ?? 0);
$isSelf = $userId === $currentUserId;

$fullName = trim((string) ($user['full_name'] ?? ''));
$email = (string) ($user['email'] ?? '');
$userRole = (string) ($user['role'] ?? 'student');
$userStatus = (string) ($user['status'] ?? 'active');
$isActive = $userStatus === 'active';

$stats = $userService->getReporterStats($userId);
$completedWork = ($userRole === 'maintenance' || $userRole === 'admin')
    ? $userService->getCompletedWork($userId)
    : [];

$nameParts = preg_split('/\s+/', $fullName);
$initials = '';
if (is_array($nameParts)) {
    foreach ($nameParts as $part) {
        if ($part !== '') {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
    }
}
$initials = mb_substr($initials !== '' ? $initials : 'U', 0, 2);

$roleLabels = [
    'student'     => 'Student',
    'teacher'     => 'Teacher',
    'staff'       => 'Staff',
    'maintenance' => 'Maintenance',
    'admin'       => 'Super Admin',
];
$roleLabel = $roleLabels[$userRole] ?? ucfirst($userRole);

$totalRequests = $stats['total'];
$pendingRequests = $stats['pending'];
$inProgressRequests = $stats['in_progress'];
$completedRequests = $stats['completed'];
$completionRate = $totalRequests > 0
    ? (int) round(($completedRequests / $totalRequests) * 100)
    : 0;

$createdRaw = isset($user['created_at']) && is_string($user['created_at']) ? $user['created_at'] : '';
$createdTs = $createdRaw !== '' ? strtotime($createdRaw) : false;
$createdFormatted = $createdTs !== false ? date('F j, Y, g:i a', $createdTs) : '—';
$formattedAccountId = AccountId::format($userId, $userRole, $createdRaw !== '' ? $createdRaw : null);

$csrfToken = Security::csrfToken();

$pageTitle = 'Manage User: ' . $fullName;
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container admin-user-page py-4 py-lg-5">
    <div class="admin-page-heading mb-4">
        <div>
            <nav aria-label="Breadcrumb">
                <ol class="breadcrumb admin-breadcrumb mb-2">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="users.php">User management</a></li>
                    <li class="breadcrumb-item active" aria-current="page">User profile</li>
                </ol>
            </nav>
            <h1 class="admin-page-title mb-1">Manage user</h1>
            <p class="text-secondary mb-0">Review account details, access status, role permissions, and maintenance activity.</p>
        </div>
        <a href="users.php" class="btn admin-back-btn">
            <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back to users
        </a>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <section class="cf-glass-panel">
                <div class="admin-profile-hero">
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 gap-sm-4 min-w-0 flex-grow-1">
                            <div class="admin-avatar" aria-hidden="true"><?= Security::e($initials) ?></div>
                            <div class="min-w-0">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                    <h2 class="admin-profile-name mb-0 text-break"><?= Security::e($fullName) ?></h2>
                                    <?php if ($isSelf): ?>
                                        <span class="admin-self-badge">You</span>
                                    <?php endif; ?>
                                </div>
                                <a href="mailto:<?= Security::e($email) ?>" class="admin-email">
                                    <i class="fa-solid fa-envelope me-2" aria-hidden="true"></i><?= Security::e($email) ?>
                                </a>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-start justify-content-sm-end gap-2">
                            <?= Badges::accountStatusBadge($userStatus) ?>
                            <span class="admin-role-badge role-<?= Security::e($userRole) ?>">
                                <?= Security::e($roleLabel) ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="admin-profile-body">
                    <div class="admin-section-heading">
                        <div class="cf-glass-panel-title">
                            <span class="cf-panel-icon" aria-hidden="true">
                                <i class="fa-solid fa-clipboard-list"></i>
                            </span>
                            <h3 class="cf-glass-panel-heading">Submitted Maintenance Requests</h3>
                        </div>
                        <span class="admin-completion-pill"><?= $completionRate ?>% completed</span>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-6 col-xl-3">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-total"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></div>
                                <div>
                                    <strong><?= $totalRequests ?></strong>
                                    <span>Total</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-pending"><i class="fa-solid fa-clock" aria-hidden="true"></i></div>
                                <div>
                                    <strong><?= $pendingRequests ?></strong>
                                    <span>Pending</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-total"><i class="fa-solid fa-wrench" aria-hidden="true"></i></div>
                                <div>
                                    <strong><?= $inProgressRequests ?></strong>
                                    <span>In Progress</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-xl-3">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-complete"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
                                <div>
                                    <strong><?= $completedRequests ?></strong>
                                    <span>Completed</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="admin-account-meta">
                        <div>
                            <span>Account ID</span>
                            <div class="d-inline-flex flex-wrap align-items-center gap-2">
                                <code class="cf-account-id-code"><?= Security::e($formattedAccountId) ?></code>
                                <button
                                    type="button"
                                    class="cf-id-copy-btn"
                                    data-copy-text="<?= Security::e($formattedAccountId) ?>"
                                    aria-label="Copy account ID"
                                    title="Copy account ID"
                                >
                                    <i class="fa-regular fa-copy" aria-hidden="true"></i>
                                    <span data-copy-label class="visually-hidden">Copy</span>
                                </button>
                            </div>
                        </div>
                        <div>
                            <span>Registered</span>
                            <strong><?= Security::e($createdFormatted) ?></strong>
                        </div>
                    </div>

                    <?php if ($userRole === 'maintenance' || $completedWork !== []): ?>
                        <div class="admin-completed-work">
                            <div class="admin-section-heading mb-3">
                                <div class="cf-glass-panel-title">
                                    <span class="cf-panel-icon" aria-hidden="true">
                                        <i class="fa-solid fa-wrench"></i>
                                    </span>
                                    <h3 class="cf-glass-panel-heading">Completed by This Worker</h3>
                                </div>
                                <span class="admin-completion-pill"><?= count($completedWork) ?> completed</span>
                            </div>
                            <?php if ($completedWork === []): ?>
                                <p class="admin-empty-work mb-0">No completed maintenance requests recorded yet.</p>
                            <?php else: ?>
                                <div class="admin-work-list">
                                    <?php foreach ($completedWork as $work): ?>
                                        <?php
                                        $workId = (int) ($work['id'] ?? 0);
                                        $workNum = (string) ($work['request_number'] ?? '');
                                        $workTitle = (string) ($work['problem_title'] ?? '');
                                        $workLoc = (string) ($work['location'] ?? '');
                                        $workCat = (string) ($work['category_name'] ?? '');
                                        $workCompletedTs = strtotime((string) ($work['completed_at'] ?? ''));
                                        $workCompletedDate = $workCompletedTs !== false ? date('M d, Y', $workCompletedTs) : '';
                                        ?>
                                        <article class="admin-work-item">
                                            <div class="d-flex justify-content-between align-items-start gap-3">
                                                <div class="min-w-0 text-break">
                                                    <h4>
                                                        <a href="request_view.php?id=<?= $workId ?>" class="text-decoration-none">
                                                            <?= Security::e($workTitle) ?>
                                                        </a>
                                                    </h4>
                                                    <span>
                                                        <?= Security::e($workNum) ?> &middot; <?= Security::e($workLoc) ?> &middot; <?= Security::e($workCat) ?>
                                                    </span>
                                                </div>
                                                <span class="admin-work-status">
                                                    <i class="fa-solid fa-check me-1" aria-hidden="true"></i>Done
                                                </span>
                                            </div>
                                            <?php if ($workCompletedDate !== ''): ?>
                                                <p class="mb-0 mt-2">Completed on <?= Security::e($workCompletedDate) ?></p>
                                            <?php endif; ?>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <div class="col-lg-4">
            <!-- System Role Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-shield-halved"></i>
                        </span>
                        <h3 class="cf-glass-panel-heading">System Role</h3>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <form method="POST" action="../actions/update_user_role.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $userId ?>">

                        <div class="mb-4">
                            <label for="role" class="form-label admin-form-label">Assigned role</label>
                            <select class="form-select admin-form-select" id="role" name="role" required <?= $isSelf ? 'disabled' : '' ?>>
                                <option value="student" <?= $userRole === 'student' ? 'selected' : '' ?>>Student</option>
                                <option value="teacher" <?= $userRole === 'teacher' ? 'selected' : '' ?>>Teacher</option>
                                <option value="staff" <?= $userRole === 'staff' ? 'selected' : '' ?>>Staff</option>
                                <option value="maintenance" <?= $userRole === 'maintenance' ? 'selected' : '' ?>>Maintenance Worker</option>
                                <option value="admin" <?= $userRole === 'admin' ? 'selected' : '' ?>>Super Admin</option>
                            </select>
                            <?php if ($isSelf): ?>
                                <div class="admin-form-note"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>You cannot change your own role.</div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn admin-primary-btn w-100" <?= $isSelf ? 'disabled' : '' ?>>
                            <i class="fa-solid fa-check me-2" aria-hidden="true"></i>Save role
                        </button>
                    </form>
                </div>
            </section>

            <!-- Account Access (Deactivate / Reactivate) Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid <?= $isActive ? 'fa-user-check' : 'fa-user-slash' ?>"></i>
                        </span>
                        <h3 class="cf-glass-panel-heading"><?= $isActive ? 'Deactivate Account' : 'Reactivate Account' ?></h3>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <p class="admin-danger-copy">
                        <?php if ($isActive): ?>
                            Deactivating immediately blocks sign-in while preserving all historical maintenance tickets and audit records.
                        <?php else: ?>
                            This account is currently inactive and cannot sign in. Reactivate it to restore system access.
                        <?php endif; ?>
                    </p>
                    <form
                        method="POST"
                        action="../actions/manage_user.php"
                        <?php if ($isActive && !$isSelf): ?>
                            data-confirm="Deactivate <?= Security::e($fullName) ?>? They will immediately lose access until reactivated."
                        <?php endif; ?>
                    >
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="id" value="<?= $userId ?>">
                        <input type="hidden" name="status" value="<?= $isActive ? 'inactive' : 'active' ?>">

                        <button
                            type="submit"
                            class="btn w-100 fw-bold <?= $isActive ? 'btn-outline-warning' : 'btn-success' ?>"
                            style="min-height: 46px; border-radius: 11px;"
                            <?= $isSelf ? 'disabled' : '' ?>
                        >
                            <i class="fa-solid <?= $isActive ? 'fa-user-lock' : 'fa-user-check' ?> me-2" aria-hidden="true"></i>
                            <?= $isActive ? 'Deactivate account' : 'Reactivate account' ?>
                        </button>
                    </form>
                    <?php if ($isSelf): ?>
                        <div class="admin-form-note text-center mt-3"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>You cannot deactivate your own account.</div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Danger Zone Delete Card -->
            <section class="cf-glass-panel cf-glass-panel-danger">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                        <h3 class="cf-glass-panel-heading">Delete Account</h3>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <p class="admin-danger-copy">
                        Only accounts with no maintenance requests or work history can be permanently deleted. Accounts with existing history should be deactivated above instead.
                    </p>
                    <form
                        method="POST"
                        action="../actions/delete_user.php"
                        data-confirm="Permanently delete user <?= Security::e($fullName) ?>? This action cannot be undone."
                    >
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $userId ?>">
                        <button type="submit" class="btn admin-danger-btn w-100" <?= $isSelf ? 'disabled' : '' ?>>
                            <i class="fa-solid fa-trash-can me-2" aria-hidden="true"></i>Delete user
                        </button>
                    </form>
                    <?php if ($isSelf): ?>
                        <div class="admin-form-note text-center mt-3"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>You cannot delete your own account.</div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
