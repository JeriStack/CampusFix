<?php

declare(strict_types=1);

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\NotificationService;

$navUserId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;
$navUserRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
    ? $_SESSION['user_role']
    : '';
$navFullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name']) && trim($_SESSION['full_name']) !== ''
    ? trim($_SESSION['full_name'])
    : 'User';
$navIsAuthenticated = $navUserId > 0 && $navUserRole !== '';

$navNameParts = preg_split('/\s+/', $navFullName);
$navFirstName = (is_array($navNameParts) && isset($navNameParts[0]) && $navNameParts[0] !== '')
    ? $navNameParts[0]
    : $navFullName;
$navInitials = '';
if (is_array($navNameParts)) {
    foreach ($navNameParts as $part) {
        if ($part !== '') {
            $navInitials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
    }
}
$navInitials = mb_substr($navInitials !== '' ? $navInitials : 'U', 0, 2);

$navCurrentPath = str_replace(
    '\\',
    '/',
    isset($_SERVER['PHP_SELF']) && is_string($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : ''
);

$navIsActive = static function (string ...$suffixes) use ($navCurrentPath): bool {
    foreach ($suffixes as $suffix) {
        if (str_ends_with($navCurrentPath, $suffix)) {
            return true;
        }
    }

    return false;
};

$navUnreadCount = 0;
if ($navIsAuthenticated && isset($pdo) && $pdo instanceof \PDO) {
    try {
        $navNotificationService = new NotificationService($pdo);
        $navUnreadCount = $navNotificationService->unreadCount($navUserId);
    } catch (\Throwable) {
        $navUnreadCount = 0;
    }
}

$navUnreadBadgeText = $navUnreadCount > 99 ? '99+' : (string) $navUnreadCount;
$navNotificationsAriaLabel = $navUnreadCount > 0
    ? sprintf('Notifications (%d unread)', $navUnreadCount)
    : 'Notifications';
$navCsrfToken = $navIsAuthenticated ? Security::csrfToken() : '';
?>
<div class="container-lg px-0 cf-navbar-wrap">
    <nav class="navbar navbar-expand-lg glass-navbar w-100 px-3 px-xl-4" aria-label="Main navigation">
        <div class="container-fluid px-0">
            <a class="navbar-brand d-flex align-items-center" href="<?= BASE_URL ?>/index.php">
                <span class="brand-logo-switch me-2" aria-hidden="true">
                    <img src="<?= BASE_URL ?>/assets/images/logo-mark.png" alt="" width="34" height="34" class="theme-logo-light brand-navbar-mark">
                    <img src="<?= BASE_URL ?>/assets/images/logo-mark-dark.png" alt="" width="34" height="34" class="theme-logo-dark brand-navbar-mark">
                </span>
                <span>Campus<span class="brand-accent">Fix</span></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarCollapse" aria-controls="navbarCollapse" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarCollapse">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 align-items-lg-center gap-lg-1">
                    <?php if (in_array($navUserRole, ['student', 'teacher', 'staff'], true)): ?>
                        <li class="nav-item">
                            <a
                                class="nav-link nav-icon-btn d-inline-flex align-items-center justify-content-center <?= $navIsActive('/user/dashboard.php') ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/user/dashboard.php"
                                aria-label="Dashboard"
                                title="Dashboard"
                                <?= $navIsActive('/user/dashboard.php') ? 'aria-current="page"' : '' ?>
                            >
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <rect width="7" height="9" x="3" y="3" rx="1.5"></rect>
                                    <rect width="7" height="5" x="14" y="3" rx="1.5"></rect>
                                    <rect width="7" height="9" x="14" y="12" rx="1.5"></rect>
                                    <rect width="7" height="5" x="3" y="16" rx="1.5"></rect>
                                </svg>
                            </a>
                        </li>
                    <?php elseif ($navUserRole === 'maintenance'): ?>
                        <li class="nav-item">
                            <a
                                class="nav-link nav-icon-btn d-inline-flex align-items-center justify-content-center <?= $navIsActive('/maintenance/dashboard.php') ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/maintenance/dashboard.php"
                                aria-label="Dashboard"
                                title="Dashboard"
                                <?= $navIsActive('/maintenance/dashboard.php') ? 'aria-current="page"' : '' ?>
                            >
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <rect width="7" height="9" x="3" y="3" rx="1.5"></rect>
                                    <rect width="7" height="5" x="14" y="3" rx="1.5"></rect>
                                    <rect width="7" height="9" x="14" y="12" rx="1.5"></rect>
                                    <rect width="7" height="5" x="3" y="16" rx="1.5"></rect>
                                </svg>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-nowrap <?= $navIsActive('/maintenance/requests.php', '/maintenance/request_view.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/maintenance/requests.php" <?= $navIsActive('/maintenance/requests.php', '/maintenance/request_view.php') ? 'aria-current="page"' : '' ?>>Request Queue</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-nowrap <?= $navIsActive('/maintenance/history.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/maintenance/history.php" <?= $navIsActive('/maintenance/history.php') ? 'aria-current="page"' : '' ?>>My History</a>
                        </li>
                    <?php elseif ($navUserRole === 'admin'): ?>
                        <li class="nav-item">
                            <a
                                class="nav-link nav-icon-btn d-inline-flex align-items-center justify-content-center <?= $navIsActive('/admin/dashboard.php') ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/admin/dashboard.php"
                                aria-label="Dashboard"
                                title="Dashboard"
                                <?= $navIsActive('/admin/dashboard.php') ? 'aria-current="page"' : '' ?>
                            >
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <rect width="7" height="9" x="3" y="3" rx="1.5"></rect>
                                    <rect width="7" height="5" x="14" y="3" rx="1.5"></rect>
                                    <rect width="7" height="9" x="14" y="12" rx="1.5"></rect>
                                    <rect width="7" height="5" x="3" y="16" rx="1.5"></rect>
                                </svg>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-nowrap <?= $navIsActive('/admin/requests.php', '/admin/request_view.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/requests.php" <?= $navIsActive('/admin/requests.php', '/admin/request_view.php') ? 'aria-current="page"' : '' ?>>All Requests</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-nowrap <?= $navIsActive('/admin/categories.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/categories.php" <?= $navIsActive('/admin/categories.php') ? 'aria-current="page"' : '' ?>>Categories</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-nowrap <?= $navIsActive('/admin/users.php', '/admin/user_view.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/users.php" <?= $navIsActive('/admin/users.php', '/admin/user_view.php') ? 'aria-current="page"' : '' ?>>Users</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-nowrap <?= $navIsActive('/admin/reports.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/admin/reports.php" <?= $navIsActive('/admin/reports.php') ? 'aria-current="page"' : '' ?>>Reports</a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $navIsActive('/index.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/index.php" aria-label="Home" <?= $navIsActive('/index.php') ? 'aria-current="page"' : '' ?>>
                                <i class="fa-solid fa-house" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>

                <ul class="navbar-nav cf-nav-controls ms-auto align-items-lg-center gap-2 mt-2 mt-lg-0 pt-2 pt-lg-0">
                    <?php if ($navIsAuthenticated): ?>
                        <li class="nav-item d-flex align-items-center">
                            <a
                                class="nav-link nav-notif-btn position-relative d-inline-flex align-items-center justify-content-center <?= $navIsActive('/notifications.php') ? 'active' : '' ?>"
                                href="<?= BASE_URL ?>/notifications.php"
                                aria-label="<?= Security::e($navNotificationsAriaLabel) ?>"
                                title="<?= Security::e($navNotificationsAriaLabel) ?>"
                                <?= $navIsActive('/notifications.php') ? 'aria-current="page"' : '' ?>
                            >
                                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                                <span class="d-lg-none ms-2">Notifications</span>
                                <?php if ($navUnreadCount > 0): ?>
                                    <span class="badge rounded-pill bg-danger nav-notif-badge ms-1"><?= Security::e($navUnreadBadgeText) ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endif; ?>

                    <li class="nav-item d-flex align-items-center">
                        <button
                            type="button"
                            id="themeToggle"
                            class="btn glass-btn-theme d-inline-flex align-items-center justify-content-center"
                            data-theme-toggle
                            aria-label="Switch to dark mode"
                            title="Switch to dark mode"
                            aria-pressed="false"
                        >
                            <span class="theme-toggle-icon" aria-hidden="true">
                                <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                    <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>
                                </svg>
                                <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                    <circle cx="12" cy="12" r="4"></circle>
                                    <path d="M12 2v2"></path>
                                    <path d="M12 20v2"></path>
                                    <path d="m4.93 4.93 1.41 1.41"></path>
                                    <path d="m17.66 17.66 1.41 1.41"></path>
                                    <path d="M2 12h2"></path>
                                    <path d="M20 12h2"></path>
                                    <path d="m6.34 17.66-1.41 1.41"></path>
                                    <path d="m19.07 4.93-1.41 1.41"></path>
                                </svg>
                            </span>
                        </button>
                    </li>

                    <?php if ($navIsAuthenticated): ?>
                        <li class="nav-item dropdown cf-account-dropdown d-lg-flex align-items-lg-center">
                            <button
                                type="button"
                                id="navAccountDropdown"
                                class="btn cf-account-pill dropdown-toggle d-inline-flex align-items-center gap-2 <?= $navIsActive('/profile.php') ? 'active' : '' ?>"
                                data-bs-toggle="dropdown"
                                data-bs-auto-close="true"
                                aria-expanded="false"
                                aria-label="Account menu for <?= Security::e($navFullName) ?>"
                            >
                                <span class="cf-account-avatar" aria-hidden="true"><?= Security::e($navInitials) ?></span>
                                <span class="cf-account-name"><?= Security::e($navFirstName) ?></span>
                            </button>

                            <ul class="dropdown-menu dropdown-menu-end cf-account-menu shadow-lg" aria-labelledby="navAccountDropdown">
                                <li class="cf-account-menu-header d-flex align-items-center justify-content-between gap-3 px-3 py-2">
                                    <div class="fw-semibold cf-account-menu-fullname text-nowrap text-truncate min-w-0" title="<?= Security::e($navFullName) ?>"><?= Security::e($navFullName) ?></div>
                                    <div class="flex-shrink-0"><?= Badges::roleBadge($navUserRole) ?></div>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li>
                                    <a
                                        class="dropdown-item cf-account-menu-item d-flex align-items-center gap-2 <?= $navIsActive('/profile.php') ? 'active' : '' ?>"
                                        href="<?= BASE_URL ?>/profile.php"
                                        <?= $navIsActive('/profile.php') ? 'aria-current="page"' : '' ?>
                                    >
                                        <i class="fa-solid fa-user-shield cf-account-menu-icon" aria-hidden="true"></i>
                                        <span>Account &amp; Password</span>
                                    </a>
                                </li>
                                <li>
                                    <a
                                        class="dropdown-item cf-account-menu-item d-flex align-items-center justify-content-between gap-2 <?= $navIsActive('/notifications.php') ? 'active' : '' ?>"
                                        href="<?= BASE_URL ?>/notifications.php"
                                    >
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="fa-solid fa-bell cf-account-menu-icon" aria-hidden="true"></i>
                                            <span>Notifications</span>
                                        </span>
                                        <?php if ($navUnreadCount > 0): ?>
                                            <span class="badge rounded-pill bg-danger"><?= Security::e($navUnreadBadgeText) ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li class="px-2 pb-1">
                                    <form method="POST" action="<?= BASE_URL ?>/auth/logout.php" class="m-0">
                                        <input type="hidden" name="csrf_token" value="<?= Security::e($navCsrfToken) ?>">
                                        <button type="submit" class="dropdown-item cf-dropdown-danger rounded-2 d-flex align-items-center gap-2">
                                            <i class="fa-solid fa-right-from-bracket cf-account-menu-icon" aria-hidden="true"></i>
                                            <span>Logout</span>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
</div>
