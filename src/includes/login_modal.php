<?php

declare(strict_types=1);

use CampusFix\Helpers\Security;

$loginModalCsrf = Security::csrfToken();
?>
<dialog id="loginModal" class="cf-login-dialog" aria-labelledby="loginModalTitle" closedby="any">
    <div class="cf-login-card">
        <button type="button" class="cf-login-close" data-close-login-modal aria-label="Close login dialog">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>

        <div class="cf-login-header">
            <span class="brand-logo-switch">
                <img src="<?= BASE_URL ?>/assets/images/logo-mark.png" alt="CampusFix logo mark" width="120" height="120" class="theme-logo-light cf-login-logo">
                <img src="<?= BASE_URL ?>/assets/images/logo-mark-dark.png" alt="CampusFix logo mark" width="120" height="120" class="theme-logo-dark cf-login-logo">
            </span>
            <h2 id="loginModalTitle" class="cf-login-title">Sign in to CampusFix</h2>
            <p class="cf-login-subtitle">Enter your campus credentials to continue.</p>
        </div>

        <div id="loginModalError" class="cf-login-error" role="alert" aria-live="assertive" hidden>
            <i class="fa-solid fa-circle-exclamation cf-login-error-icon" aria-hidden="true"></i>
            <span id="loginModalErrorText"></span>
        </div>

        <form id="loginModalForm" class="cf-login-form" action="<?= BASE_URL ?>/auth/login.php" method="POST" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($loginModalCsrf, ENT_QUOTES, 'UTF-8') ?>">

            <div class="mb-3">
                <label for="loginModalEmail" class="form-label cf-login-label">Email address</label>
                <div class="cf-login-input-wrap">
                    <input
                        type="email"
                        class="form-control cf-login-input"
                        id="loginModalEmail"
                        name="email"
                        autocomplete="email"
                        placeholder="name@campus.edu"
                        required
                    >
                    <i class="fa-solid fa-envelope cf-login-input-icon" aria-hidden="true"></i>
                </div>
            </div>

            <div class="mb-4">
                <label for="loginModalPassword" class="form-label cf-login-label">Password</label>
                <div class="cf-password-field">
                    <input
                        type="password"
                        class="form-control cf-login-input cf-password-input"
                        id="loginModalPassword"
                        name="password"
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        required
                    >
                    <i class="fa-solid fa-lock cf-login-input-icon" aria-hidden="true"></i>
                    <button
                        type="button"
                        class="cf-password-toggle"
                        data-toggle-password
                        aria-label="Show password"
                        aria-pressed="false"
                        aria-controls="loginModalPassword"
                    >
                        <i class="fa-regular fa-eye" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 cf-login-submit" data-login-submit>
                <span class="cf-login-submit-label">
                    <i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Sign In
                </span>
                <span class="cf-login-submit-loading" hidden>
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Signing in...
                </span>
            </button>
        </form>
    </div>
</dialog>
