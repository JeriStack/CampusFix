<?php

declare(strict_types=1);

use CampusFix\Helpers\Security;

$registerModalCsrf = Security::csrfToken();
$registerModalIsAdmin = isset($isAdminProvisioning)
    ? (bool) $isAdminProvisioning
    : (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin');
$shouldAutoOpenRegister = isset($registerModalAutoOpen) && $registerModalAutoOpen === true;
$initialRegisterError = isset($registerModalError) && is_string($registerModalError) ? trim($registerModalError) : '';
$initialRegisterSuccess = isset($registerModalSuccess) && is_string($registerModalSuccess) ? trim($registerModalSuccess) : '';
$initialRegisterName = isset($registerModalFullName) && is_string($registerModalFullName) ? trim($registerModalFullName) : '';
$initialRegisterEmail = isset($registerModalEmail) && is_string($registerModalEmail) ? trim($registerModalEmail) : '';
$initialRegisterRole = isset($registerModalRole) && is_string($registerModalRole) ? trim($registerModalRole) : 'student';

$registerRoleOptions = $registerModalIsAdmin
    ? [
        'student' => 'Student',
        'teacher' => 'Teacher',
        'staff' => 'Staff',
        'maintenance' => 'Maintenance',
        'admin' => 'Admin',
    ]
    : [
        'student' => 'Student',
        'teacher' => 'Teacher',
        'staff' => 'Staff',
    ];

if (!array_key_exists($initialRegisterRole, $registerRoleOptions)) {
    $initialRegisterRole = 'student';
}

$registerHeadingText = $registerModalIsAdmin ? 'Register User' : 'Create Account';
$registerSubmitText = $registerModalIsAdmin ? 'Register User' : 'Create Account';
?>
<dialog
    id="registerModal"
    class="cf-login-dialog cf-register-dialog"
    aria-labelledby="registerModalTitle"
    closedby="any"<?= $shouldAutoOpenRegister ? ' data-auto-open="true"' : '' ?>
>
    <div class="cf-login-card cf-register-card">
        <button type="button" class="cf-login-close" data-close-register-modal aria-label="Close registration dialog">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>

        <div class="cf-register-header">
            <span class="cf-panel-icon" aria-hidden="true">
                <i class="fa-solid fa-user-plus"></i>
            </span>
            <h2 id="registerModalTitle" class="cf-register-title"><?= Security::e($registerHeadingText) ?></h2>
        </div>

        <div id="registerModalError" class="cf-login-error" role="alert" aria-live="assertive"<?= $initialRegisterError === '' ? ' hidden' : '' ?>>
            <i class="fa-solid fa-circle-exclamation cf-login-error-icon" aria-hidden="true"></i>
            <span id="registerModalErrorText"><?= Security::e($initialRegisterError) ?></span>
        </div>

        <div id="registerModalSuccess" class="cf-register-success" role="status" aria-live="polite"<?= $initialRegisterSuccess === '' ? ' hidden' : '' ?>>
            <i class="fa-solid fa-circle-check cf-login-error-icon" aria-hidden="true"></i>
            <span id="registerModalSuccessText"><?= Security::e($initialRegisterSuccess) ?></span>
        </div>

        <form id="registerModalForm" class="cf-login-form" action="<?= BASE_URL ?>/auth/register.php" method="POST" data-no-double-submit novalidate>
            <input type="hidden" name="csrf_token" value="<?= Security::e($registerModalCsrf) ?>">

            <div class="cf-register-field mb-3">
                <label for="registerModalFullName" class="form-label cf-login-label">Full Name</label>
                <div class="cf-login-input-wrap">
                    <input
                        type="text"
                        class="form-control cf-login-input"
                        id="registerModalFullName"
                        name="full_name"
                        minlength="2"
                        maxlength="255"
                        autocomplete="name"
                        value="<?= Security::e($initialRegisterName) ?>"
                        placeholder="e.g., Juan Dela Cruz"
                        data-error="registerFullNameError"
                        aria-invalid="false"
                        autofocus
                        required
                    >
                    <i class="fa-solid fa-user cf-login-input-icon" aria-hidden="true"></i>
                </div>
                <div id="registerFullNameError" class="cf-register-field-error">
                    Enter a full name (at least 2 characters).
                </div>
            </div>

            <div class="cf-register-field mb-3">
                <label for="registerModalEmail" class="form-label cf-login-label">Email Address</label>
                <div class="cf-login-input-wrap">
                    <input
                        type="email"
                        class="form-control cf-login-input"
                        id="registerModalEmail"
                        name="email"
                        maxlength="255"
                        autocomplete="email"
                        value="<?= Security::e($initialRegisterEmail) ?>"
                        placeholder="name@campus.edu"
                        data-error="registerEmailError"
                        aria-invalid="false"
                        required
                    >
                    <i class="fa-solid fa-envelope cf-login-input-icon" aria-hidden="true"></i>
                </div>
                <div id="registerEmailError" class="cf-register-field-error">
                    Enter a valid email address (e.g., name@campus.edu).
                </div>
            </div>

            <div class="cf-register-field mb-3">
                <div class="cf-register-label-row">
                    <label for="registerModalPassword" class="form-label cf-login-label mb-0">Password</label>
                    <span id="registerPasswordHint" class="cf-register-hint">Min. 8 characters</span>
                </div>
                <div class="cf-password-field">
                    <input
                        type="password"
                        class="form-control cf-login-input cf-password-input"
                        id="registerModalPassword"
                        name="password"
                        minlength="8"
                        maxlength="128"
                        autocomplete="new-password"
                        placeholder="Create a password"
                        aria-describedby="registerPasswordHint"
                        data-error="registerPasswordError"
                        aria-invalid="false"
                        required
                    >
                    <i class="fa-solid fa-lock cf-login-input-icon" aria-hidden="true"></i>
                    <button
                        type="button"
                        class="cf-password-toggle"
                        data-toggle-register-password
                        aria-label="Show password"
                        aria-pressed="false"
                        aria-controls="registerModalPassword"
                    >
                        <i class="fa-regular fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <div id="registerPasswordError" class="cf-register-field-error">
                    Password must be at least 8 characters.
                </div>
            </div>

            <div class="cf-register-field mb-4">
                <label for="registerModalRole" class="form-label cf-login-label">Role</label>
                <div class="cf-login-input-wrap">
                    <select
                        class="form-select cf-login-input cf-register-select"
                        id="registerModalRole"
                        name="role"
                        aria-invalid="false"
                        required
                    >
                        <?php foreach ($registerRoleOptions as $roleKey => $roleLabel): ?>
                            <option value="<?= Security::e($roleKey) ?>" <?= $initialRegisterRole === $roleKey ? 'selected' : '' ?>>
                                <?= Security::e($roleLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <i class="fa-solid fa-id-badge cf-login-input-icon" aria-hidden="true"></i>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 cf-login-submit" data-register-submit>
                <span class="cf-login-submit-label">
                    <i class="fa-solid fa-user-plus me-2" aria-hidden="true"></i><?= Security::e($registerSubmitText) ?>
                </span>
                <span class="cf-login-submit-loading" hidden>
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Registering...
                </span>
            </button>
        </form>

        <?php if (!$registerModalIsAdmin): ?>
            <p class="text-center small text-muted mt-3 mb-0">
                Already have an account?
                <a href="<?= BASE_URL ?>/auth/login.php" class="text-decoration-none fw-semibold" data-open-login-modal>Sign in</a>
            </p>
        <?php endif; ?>
    </div>
</dialog>
