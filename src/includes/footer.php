<?php

declare(strict_types=1);

use CampusFix\Helpers\Security;

$isGuest = !isset($_SESSION['user_id']);
$loginModalPath = dirname(__DIR__) . '/includes/login_modal.php';
$themeJsPath = PUBLIC_ROOT . '/assets/js/theme.js';
$themeJsVersion = is_file($themeJsPath) ? (string) filemtime($themeJsPath) : '1';
$loginModalJsPath = PUBLIC_ROOT . '/assets/js/login-modal.js';
$hasLoginModalJs = $isGuest && is_file($loginModalJsPath);
$loginModalJsVersion = $hasLoginModalJs ? (string) filemtime($loginModalJsPath) : '1';
$appJsPath = PUBLIC_ROOT . '/assets/js/app.js';
$hasAppJs = is_file($appJsPath);
$appJsVersion = $hasAppJs ? (string) filemtime($appJsPath) : '1';
?>
    </div> <!-- End Page Wrapper -->

    <?php if ($isGuest && is_file($loginModalPath)): ?>
        <?php require_once $loginModalPath; ?>
    <?php endif; ?>

    <!-- Accessible Confirmation Dialog (replaces browser-native window.confirm) -->
    <dialog
        id="cfConfirmDialog"
        class="cf-confirm-dialog"
        aria-labelledby="cfConfirmTitle"
        aria-describedby="cfConfirmMessage"
        closedby="any"
    >
        <div class="cf-confirm-card">
            <div class="cf-confirm-header">
                <span class="cf-confirm-icon" aria-hidden="true">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </span>
                <div class="min-w-0">
                    <h2 id="cfConfirmTitle" class="cf-confirm-title">Confirm Action</h2>
                    <p id="cfConfirmMessage" class="cf-confirm-message mb-0">Are you sure you want to proceed?</p>
                </div>
            </div>
            <div class="cf-confirm-actions">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-confirm-cancel>Cancel</button>
                <button type="button" class="btn btn-danger rounded-pill px-4" data-confirm-accept>Confirm</button>
            </div>
        </div>
    </dialog>

    <!-- Bootstrap 5 JS Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/theme.js?v=<?= $themeJsVersion ?>"></script>
    <?php if ($hasLoginModalJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/login-modal.js?v=<?= $loginModalJsVersion ?>"></script>
    <?php endif; ?>
    <?php if ($hasAppJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= $appJsVersion ?>"></script>
    <?php endif; ?>
</body>
</html>
<?php Security::clearOldInput(); ?>
