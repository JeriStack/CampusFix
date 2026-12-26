<?php
require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
$stylePath = PUBLIC_ROOT . '/assets/css/style.css';
$styleVersion = is_file($stylePath) ? (string) filemtime($stylePath) : '1';
$loginModalCssPath = PUBLIC_ROOT . '/assets/css/login-modal.css';
$hasLoginModalCss = is_file($loginModalCssPath);
$loginModalCssVersion = $hasLoginModalCss ? (string) filemtime($loginModalCssPath) : '1';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <script>
        (function () {
            try {
                var stored = null;
                try {
                    stored = localStorage.getItem('color-scheme');
                } catch (e) {}
                var valid = stored === 'light' || stored === 'dark' ? stored : null;
                var meta = document.querySelector('meta[name="color-scheme"]');
                if (meta) {
                    meta.setAttribute('content', valid || 'light dark');
                }
                var prefersDark = Boolean(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
                var resolved = valid || (prefersDark ? 'dark' : 'light');
                document.documentElement.dataset.theme = resolved;
                document.documentElement.setAttribute('data-bs-theme', resolved);
            } catch (e) {}
        })();
    </script>
    <title>CampusFix - Maintenance System</title>
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>/assets/images/favicon.png">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/images/logo-mark.png">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Custom CSS -->
    <link href="<?= BASE_URL ?>/assets/css/style.css?v=<?= $styleVersion ?>" rel="stylesheet">
    <?php if ($hasLoginModalCss): ?>
    <link href="<?= BASE_URL ?>/assets/css/login-modal.css?v=<?= $loginModalCssVersion ?>" rel="stylesheet">
    <?php endif; ?>
</head>

<body>
    <!-- Page Wrapper -->
    <div class="d-flex flex-column min-vh-100 position-relative z-1">
        <?php require_once __DIR__ . '/navbar.php'; ?>

        <?php if (isset($_SESSION['flash_success']) || isset($_SESSION['flash_error'])): ?>
            <div class="container mt-3">
                <?php if (isset($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                        <i class="fa-solid fa-circle-check me-2"></i><?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                        <i class="fa-solid fa-circle-exclamation me-2"></i><?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
