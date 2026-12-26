<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use CampusFix\Helpers\Security;

// Route logged-in users to their respective dashboards
if (isset($_SESSION['user_id'])) {
    $userRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
        ? $_SESSION['user_role']
        : '';
    Security::safeRedirect(Security::roleDashboardPath($userRole));
}

require_once dirname(__DIR__) . '/src/includes/header.php';
?>

<main class="container landing-viewport text-center">
    <div class="row justify-content-center w-100 mx-0">
        <div class="col-12 col-sm-10 col-md-8 col-lg-7 landing-content landing-hero-card">
            <h1 class="visually-hidden">CampusFix Maintenance Request System</h1>
            <span class="brand-logo-switch">
                <img src="assets/images/logo.png" alt="CampusFix Maintenance Request System" width="240" height="215" fetchpriority="high" class="theme-logo-light brand-logo-hero landing-logo">
                <img src="assets/images/logo-dark.png" alt="CampusFix Maintenance Request System" width="240" height="215" fetchpriority="high" class="theme-logo-dark brand-logo-hero landing-logo">
            </span>
            <p class="lead landing-tagline text-muted">Welcome to the CampusFix Maintenance Request System. Please login to submit and track maintenance issues across the campus.</p>

            <div class="d-grid gap-3 d-sm-flex justify-content-sm-center">
                <a href="auth/login.php" class="btn btn-primary btn-lg px-5 shadow-sm rounded-pill landing-login-btn" data-open-login-modal aria-haspopup="dialog" aria-controls="loginModal">
                    <i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Login
                </a>
            </div>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__) . '/src/includes/footer.php'; ?>
