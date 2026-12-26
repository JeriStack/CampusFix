<?php
require_once dirname(__DIR__) . '/config/bootstrap.php';

// Route logged-in users to their respective dashboards
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'maintenance') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: user/dashboard.php');
    }
    exit();
}
?>
<?php require_once dirname(__DIR__) . '/src/includes/header.php'; ?>

<div class="container mt-4 mt-md-5 mb-5 text-center">
    <div class="row justify-content-center">
        <div class="col-11 col-sm-10 col-md-8 col-lg-7 py-5 landing-content landing-hero-card">
            <span class="brand-logo-switch">
                <img src="assets/images/logo.png" alt="CampusFix Maintenance Request System" width="280" height="251" fetchpriority="high" class="theme-logo-light brand-logo-hero mb-4">
                <img src="assets/images/logo-dark.png" alt="CampusFix Maintenance Request System" width="280" height="251" fetchpriority="high" class="theme-logo-dark brand-logo-hero mb-4">
            </span>
            <p class="lead landing-tagline mb-4 mb-md-5 text-muted">Welcome to the CampusFix Maintenance Request System. Please login to submit and track maintenance issues across the campus.</p>

            <div class="d-grid gap-3 d-sm-flex justify-content-sm-center">
                <a href="auth/login.php" class="btn btn-primary btn-lg px-5 shadow-sm rounded-pill landing-login-btn" data-open-login-modal aria-haspopup="dialog" aria-controls="loginModal">
                    <i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Login
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/src/includes/footer.php'; ?>
