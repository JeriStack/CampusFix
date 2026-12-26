<?php
$isGuest = !isset($_SESSION['user_id']);
$loginModalPath = dirname(__DIR__) . '/includes/login_modal.php';
$themeJsPath = PUBLIC_ROOT . '/assets/js/theme.js';
$themeJsVersion = is_file($themeJsPath) ? (string) filemtime($themeJsPath) : '1';
$loginModalJsPath = PUBLIC_ROOT . '/assets/js/login-modal.js';
$hasLoginModalJs = $isGuest && is_file($loginModalJsPath);
$loginModalJsVersion = $hasLoginModalJs ? (string) filemtime($loginModalJsPath) : '1';
?>
    </div> <!-- End Page Wrapper -->

    <?php if ($isGuest && is_file($loginModalPath)): ?>
        <?php require_once $loginModalPath; ?>
    <?php endif; ?>

    <!-- Bootstrap 5 JS Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/theme.js?v=<?= $themeJsVersion ?>"></script>
    <?php if ($hasLoginModalJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/login-modal.js?v=<?= $loginModalJsVersion ?>"></script>
    <?php endif; ?>
</body>
</html>
