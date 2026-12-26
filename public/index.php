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

<div class="container mt-5 text-center">
    <div class="row justify-content-center">
        <div class="col-md-8 py-5 landing-content">
            <picture>
                <source media="(prefers-color-scheme: dark)" srcset="assets/images/logo-dark.png">
                <source media="(prefers-color-scheme: light)" srcset="assets/images/logo.png">
                <img src="assets/images/logo.png" alt="CampusFix Maintenance Request System" width="280" height="251" fetchpriority="high" class="brand-logo-hero mb-4">
            </picture>
            <p class="lead mb-5 text-muted">Welcome to the CampusFix Maintenance Request System. Please login to submit and track maintenance issues across the campus.</p>

            <div class="d-grid gap-3 d-sm-flex justify-content-sm-center">
                <a href="auth/login.php" class="btn btn-primary btn-lg px-5 shadow-sm rounded-pill">Login</a>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/src/includes/footer.php'; ?>
