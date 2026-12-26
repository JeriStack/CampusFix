<?php

declare(strict_types=1);

use CampusFix\Helpers\Security;

$isGuest = !isset($_SESSION['user_id']);
$footerUserRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
    ? $_SESSION['user_role']
    : '';
$isReporterSession = !$isGuest && in_array($footerUserRole, ['student', 'teacher', 'staff'], true);
$isAdminSession = !$isGuest && $footerUserRole === 'admin';
$allowPublicReg = defined('ALLOW_PUBLIC_REGISTRATION') && (bool) constant('ALLOW_PUBLIC_REGISTRATION');
$shouldRenderRegisterModal = $isAdminSession
    || ($isGuest && $allowPublicReg)
    || (isset($forceRenderRegisterModal) && $forceRenderRegisterModal === true);
$loginModalPath = dirname(__DIR__) . '/includes/login_modal.php';
$registerModalPath = dirname(__DIR__) . '/includes/register_modal.php';
$submitRequestModalPath = dirname(__DIR__) . '/includes/submit_request_modal.php';
$themeJsPath = PUBLIC_ROOT . '/assets/js/theme.js';
$themeJsVersion = is_file($themeJsPath) ? (string) filemtime($themeJsPath) : '1';
$loginModalJsPath = PUBLIC_ROOT . '/assets/js/login-modal.js';
$hasLoginModalJs = $isGuest && is_file($loginModalJsPath);
$loginModalJsVersion = $hasLoginModalJs ? (string) filemtime($loginModalJsPath) : '1';
$registerModalJsPath = PUBLIC_ROOT . '/assets/js/register-modal.js';
$hasRegisterModalJs = $shouldRenderRegisterModal && is_file($registerModalJsPath);
$registerModalJsVersion = $hasRegisterModalJs ? (string) filemtime($registerModalJsPath) : '1';
$submitModalJsPath = PUBLIC_ROOT . '/assets/js/submit-request-modal.js';
$hasSubmitModalJs = $isReporterSession && is_file($submitModalJsPath);
$submitModalJsVersion = $hasSubmitModalJs ? (string) filemtime($submitModalJsPath) : '1';
$editModalJsPath = PUBLIC_ROOT . '/assets/js/edit-request-modal.js';
$hasEditModalJs = $isReporterSession && is_file($editModalJsPath);
$editModalJsVersion = $hasEditModalJs ? (string) filemtime($editModalJsPath) : '1';
$appJsPath = PUBLIC_ROOT . '/assets/js/app.js';
$hasAppJs = is_file($appJsPath);
$appJsVersion = $hasAppJs ? (string) filemtime($appJsPath) : '1';
?>
    </div> <!-- End Page Wrapper -->

    <?php if ($isGuest && is_file($loginModalPath)): ?>
        <?php require_once $loginModalPath; ?>
    <?php endif; ?>

    <?php if ($shouldRenderRegisterModal && is_file($registerModalPath)): ?>
        <?php require_once $registerModalPath; ?>
    <?php endif; ?>

    <?php if ($isReporterSession && is_file($submitRequestModalPath)): ?>
        <?php require_once $submitRequestModalPath; ?>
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
    <?php if ($hasRegisterModalJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/register-modal.js?v=<?= $registerModalJsVersion ?>"></script>
    <?php endif; ?>
    <?php if ($hasSubmitModalJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/submit-request-modal.js?v=<?= $submitModalJsVersion ?>"></script>
    <?php endif; ?>
    <?php if ($hasEditModalJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/edit-request-modal.js?v=<?= $editModalJsVersion ?>"></script>
    <?php endif; ?>
    <?php if ($hasAppJs): ?>
    <script src="<?= BASE_URL ?>/assets/js/app.js?v=<?= $appJsVersion ?>"></script>
    <?php endif; ?>
</body>
</html>
<?php Security::clearOldInput(); ?>
