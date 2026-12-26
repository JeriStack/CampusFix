<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/includes/auth.php';

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\UserService;

$userId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;

$userService = new UserService($pdo);
$userRecord = $userService->findById($userId);

if ($userRecord === null) {
    $_SESSION['flash_error'] = 'Unable to load your account profile.';
    $fallbackRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) ? $_SESSION['user_role'] : '';
    Security::safeRedirect(Security::roleDashboardPath($fallbackRole));
}

$fullName = trim((string) ($userRecord['full_name'] ?? ''));
$email = (string) ($userRecord['email'] ?? '');
$userRole = (string) ($userRecord['role'] ?? 'student');
$userStatus = (string) ($userRecord['status'] ?? 'active');

$createdRaw = isset($userRecord['created_at']) && is_string($userRecord['created_at'])
    ? $userRecord['created_at']
    : '';
$createdTs = $createdRaw !== '' ? strtotime($createdRaw) : false;
$memberSince = $createdTs !== false ? date('F j, Y', $createdTs) : '—';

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

$oldFullName = Security::old('full_name', $fullName);
$csrfToken = Security::csrfToken();
$dashboardUrl = Security::roleDashboardPath($userRole);

$pageTitle = 'Account & Security';
require_once dirname(__DIR__) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-user-shield me-2 text-primary" aria-hidden="true"></i>Account &amp; Security
            </h1>
            <p class="text-muted mb-0">Manage your display name and keep your campus account password secure.</p>
        </div>
        <a href="<?= Security::e($dashboardUrl) ?>" class="btn btn-outline-secondary rounded-pill px-4 align-self-start align-self-md-auto">
            <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back to Dashboard
        </a>
    </div>

    <div class="row g-4">
        <!-- Profile Summary & Update Display Name -->
        <div class="col-lg-5">
            <section class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="cf-profile-hero p-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="cf-profile-avatar flex-shrink-0" aria-hidden="true"><?= Security::e($initials) ?></div>
                        <div class="min-w-0">
                            <h2 class="h4 fw-bold mb-1 text-break"><?= Security::e($fullName) ?></h2>
                            <div class="small text-muted text-break mb-2">
                                <i class="fa-solid fa-envelope me-1 text-primary" aria-hidden="true"></i><?= Security::e($email) ?>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <?= Badges::roleBadge($userRole) ?>
                                <?= Badges::accountStatusBadge($userStatus) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card-body p-4 d-flex flex-column">
                    <div class="cf-profile-meta rounded-3 p-3 mb-4">
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="small text-muted fw-semibold text-uppercase">Account ID</div>
                                <div class="fw-bold">#<?= $userId ?></div>
                            </div>
                            <div class="col-6">
                                <div class="small text-muted fw-semibold text-uppercase">Member Since</div>
                                <div class="fw-semibold"><?= Security::e($memberSince) ?></div>
                            </div>
                        </div>
                    </div>

                    <h3 class="h6 fw-bold mb-3">
                        <i class="fa-solid fa-id-badge me-2 text-primary" aria-hidden="true"></i>Update Display Name
                    </h3>

                    <form method="POST" action="<?= BASE_URL ?>/actions/update_profile.php" class="mt-auto">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="update_name">

                        <div class="mb-3">
                            <label for="profile_full_name" class="form-label small fw-semibold">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="profile_full_name"
                                name="full_name"
                                value="<?= Security::e($oldFullName) ?>"
                                maxlength="100"
                                autocomplete="name"
                                required
                            >
                            <div class="form-text">This name appears on your tickets, activity updates, and navigation bar.</div>
                        </div>

                        <div class="mb-4">
                            <label for="profile_email_readonly" class="form-label small fw-semibold">Email Address</label>
                            <input
                                type="email"
                                class="form-control"
                                id="profile_email_readonly"
                                value="<?= Security::e($email) ?>"
                                disabled
                                readonly
                            >
                            <div class="form-text">Contact a campus administrator if your institutional email needs to change.</div>
                        </div>

                        <button type="submit" class="btn btn-primary rounded-pill px-4 w-100 shadow-sm">
                            <i class="fa-solid fa-floppy-disk me-2" aria-hidden="true"></i>Save Display Name
                        </button>
                    </form>
                </div>
            </section>
        </div>

        <!-- Change Password Card -->
        <div class="col-lg-7">
            <section class="card border-0 shadow-sm rounded-4 overflow-hidden h-100">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-key me-2 text-primary" aria-hidden="true"></i>Change Password
                    </h2>
                </div>
                <div class="card-body p-4">
                    <p class="text-muted small mb-4">
                        Use a strong password with at least <strong>8 characters</strong> that you do not reuse on other services.
                    </p>

                    <form method="POST" action="<?= BASE_URL ?>/actions/update_profile.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="change_password">

                        <div class="mb-3">
                            <label for="current_password" class="form-label fw-semibold">
                                Current Password <span class="text-danger">*</span>
                            </label>
                            <div class="cf-password-field">
                                <input
                                    type="password"
                                    class="form-control cf-password-input"
                                    id="current_password"
                                    name="current_password"
                                    autocomplete="current-password"
                                    placeholder="Enter your current password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cf-password-toggle"
                                    data-toggle-password-target="#current_password"
                                    aria-label="Show current password"
                                    aria-pressed="false"
                                    aria-controls="current_password"
                                >
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label fw-semibold">
                                New Password <span class="text-danger">*</span>
                            </label>
                            <div class="cf-password-field">
                                <input
                                    type="password"
                                    class="form-control cf-password-input"
                                    id="new_password"
                                    name="new_password"
                                    autocomplete="new-password"
                                    minlength="8"
                                    placeholder="Create a new password (min. 8 characters)"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cf-password-toggle"
                                    data-toggle-password-target="#new_password"
                                    aria-label="Show new password"
                                    aria-pressed="false"
                                    aria-controls="new_password"
                                >
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="form-text">Minimum 8 characters. Mix uppercase, lowercase, numbers, and symbols for better security.</div>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label fw-semibold">
                                Confirm New Password <span class="text-danger">*</span>
                            </label>
                            <div class="cf-password-field">
                                <input
                                    type="password"
                                    class="form-control cf-password-input"
                                    id="confirm_password"
                                    name="confirm_password"
                                    autocomplete="new-password"
                                    minlength="8"
                                    placeholder="Re-enter your new password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="cf-password-toggle"
                                    data-toggle-password-target="#confirm_password"
                                    aria-label="Show confirm new password"
                                    aria-pressed="false"
                                    aria-controls="confirm_password"
                                >
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 pt-3 border-top" style="border-color: var(--campus-border) !important;">
                            <span class="small text-muted">
                                <i class="fa-solid fa-shield-halved me-1 text-primary" aria-hidden="true"></i>
                                Your session stays active after updating your password.
                            </span>
                            <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm flex-shrink-0">
                                <i class="fa-solid fa-lock me-2" aria-hidden="true"></i>Update Password
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__) . '/src/includes/footer.php'; ?>
