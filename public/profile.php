<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/includes/auth.php';

use CampusFix\Helpers\AccountId;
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
$memberSince = $createdTs !== false ? date('M j, Y', $createdTs) : '—';
$formattedAccountId = AccountId::format($userId, $userRole, $createdRaw !== '' ? $createdRaw : null);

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
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 class="h2 fw-bold mb-0">
            <i class="fa-solid fa-user-shield me-2 text-primary" aria-hidden="true"></i>Account &amp; Security
        </h1>
        <a href="<?= Security::e($dashboardUrl) ?>" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back
        </a>
    </div>

    <!-- Top Identity Banner -->
    <section class="cf-glass-panel cf-profile-banner mb-4" aria-label="Account summary">
        <div class="cf-profile-identity">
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

        <div class="cf-profile-meta-tiles">
            <div class="cf-profile-meta-tile">
                <span class="cf-profile-meta-label">Account ID</span>
                <div class="cf-profile-meta-value">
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

            <div class="cf-profile-meta-tile">
                <span class="cf-profile-meta-label">Member Since</span>
                <div class="cf-profile-meta-value">
                    <span><?= Security::e($memberSince) ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Balanced 2-Column Settings Row -->
    <div class="row g-4">
        <!-- Display Name Card -->
        <div class="col-lg-5">
            <section class="cf-glass-panel h-100 d-flex flex-column">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-id-badge"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Display Name</h2>
                    </div>
                </div>

                <div class="p-3 p-sm-4 flex-grow-1 d-flex flex-column">
                    <form method="POST" action="<?= BASE_URL ?>/actions/update_profile.php" class="d-flex flex-column flex-grow-1">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="update_name">

                        <div class="mb-4">
                            <label for="profile_full_name" class="form-label fw-semibold">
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
                        </div>

                        <div class="cf-profile-card-footer mt-auto pt-3 border-top">
                            <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm">
                                <i class="fa-solid fa-floppy-disk me-2" aria-hidden="true"></i>Save
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </div>

        <!-- Change Password Card -->
        <div class="col-lg-7">
            <section class="cf-glass-panel h-100 d-flex flex-column">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-key"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Change Password</h2>
                    </div>
                </div>

                <div class="p-3 p-sm-4 flex-grow-1 d-flex flex-column">
                    <form method="POST" action="<?= BASE_URL ?>/actions/update_profile.php" class="d-flex flex-column flex-grow-1">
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
                                    placeholder="Current password"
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

                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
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
                                        placeholder="Min. 8 characters"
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
                            </div>

                            <div class="col-sm-6">
                                <label for="confirm_password" class="form-label fw-semibold">
                                    Confirm Password <span class="text-danger">*</span>
                                </label>
                                <div class="cf-password-field">
                                    <input
                                        type="password"
                                        class="form-control cf-password-input"
                                        id="confirm_password"
                                        name="confirm_password"
                                        autocomplete="new-password"
                                        minlength="8"
                                        placeholder="Re-enter password"
                                        required
                                    >
                                    <button
                                        type="button"
                                        class="cf-password-toggle"
                                        data-toggle-password-target="#confirm_password"
                                        aria-label="Show confirm password"
                                        aria-pressed="false"
                                        aria-controls="confirm_password"
                                    >
                                        <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="cf-profile-card-footer mt-auto pt-3 border-top">
                            <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm">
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
