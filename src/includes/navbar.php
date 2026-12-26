<?php
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : '';
?>
<div class="container px-0">
    <nav class="navbar navbar-expand-lg glass-navbar sticky-top w-100 px-3 px-lg-4">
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
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?php if ($user_role === 'student' || $user_role === 'teacher' || $user_role === 'staff'): ?>
                        <!-- Regular User Links -->
                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>/user/dashboard.php">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>/user/submit_request.php">Submit Request</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>/user/my_requests.php">My Requests</a>
                        </li>
                    <?php elseif ($user_role === 'admin' || $user_role === 'maintenance'): ?>
                        <!-- Admin / Maintenance Links -->
                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>/admin/requests.php">All Requests</a>
                        </li>
                        <?php if ($user_role === 'admin'): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?= BASE_URL ?>/admin/users.php">Manage Users</a>
                            </li>
                        <?php endif; ?>
                    <?php else: ?>
                        <!-- Guest Links -->
                        <li class="nav-item">
                            <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/index.php" aria-label="Home">
                                <i class="fa-solid fa-house" aria-hidden="true"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>

                <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                    <?php if ($user_role): ?>
                        <li class="nav-item">
                            <span class="nav-link navbar-user-label me-lg-1">
                                <i class="fa-solid fa-user me-1" aria-hidden="true"></i>
                                <?= htmlspecialchars($_SESSION['full_name'] ?? 'User', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </li>
                    <?php endif; ?>

                    <li class="nav-item d-flex align-items-center">
                        <button
                            type="button"
                            id="themeToggle"
                            class="btn glass-btn-theme d-inline-flex align-items-center gap-2 px-3 py-2"
                            data-theme-toggle
                            aria-label="Switch to dark mode"
                            aria-pressed="false"
                        >
                            <span class="theme-toggle-icon" aria-hidden="true">
                                <i class="fa-solid fa-moon theme-icon-moon"></i>
                                <i class="fa-solid fa-sun theme-icon-sun"></i>
                            </span>
                            <span class="theme-toggle-label" data-theme-label>Dark</span>
                        </button>
                    </li>

                    <?php if ($user_role): ?>
                        <li class="nav-item d-flex align-items-center">
                            <a class="nav-link btn btn-danger text-white px-3 py-2 rounded-pill glass-btn-logout" href="<?= BASE_URL ?>/auth/logout.php">Logout</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
</div>
