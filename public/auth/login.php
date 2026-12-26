<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

use CampusFix\Helpers\Security;
use CampusFix\Services\AuthService;

$acceptHeader = isset($_SERVER['HTTP_ACCEPT']) && is_string($_SERVER['HTTP_ACCEPT'])
    ? $_SERVER['HTTP_ACCEPT']
    : '';
$requestedWith = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && is_string($_SERVER['HTTP_X_REQUESTED_WITH'])
    ? $_SERVER['HTTP_X_REQUESTED_WITH']
    : '';
$isJsonRequest = str_contains(strtolower($acceptHeader), 'application/json')
    || strtolower($requestedWith) === 'xmlhttprequest';

/**
 * @param array<string, mixed> $payload
 */
$sendJson = static function (int $statusCode, array $payload): never {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit();
};

$authService = new AuthService($pdo);

// Redirect if already logged in with a valid active session (must run before any HTML output)
if (isset($_SESSION['user_id'])) {
    $activeUser = $authService->validateActiveSession();

    if ($activeUser !== null) {
        $alreadyLoggedInRedirect = Security::roleDashboardPath((string) $activeUser['role']);

        if (Security::isPost() && $isJsonRequest) {
            $sendJson(200, [
                'ok' => true,
                'redirect' => $alreadyLoggedInRedirect,
            ]);
        }

        Security::safeRedirect($alreadyLoggedInRedirect);
    }

    // Stale or deactivated session: clean up and start a fresh guest session for login
    $authService->logout();
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
        session_start();
    }
    Security::rotateCsrfToken();
}

$error = '';
$emailValue = '';

if (Security::isPost()) {
    $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $emailValue = $email;

    $sessionCsrf = Security::csrfToken();
    $statusCode = 200;

    if (!hash_equals($sessionCsrf, $csrf)) {
        $error = 'Invalid CSRF token.';
        $statusCode = 403;
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
        $statusCode = 400;
    } else {
        $result = $authService->attemptLogin($email, $password, Security::clientIp());

        if ($result['ok'] && isset($result['user'])) {
            $redirectUrl = Security::roleDashboardPath((string) $result['user']['role']);

            if ($isJsonRequest) {
                $sendJson(200, [
                    'ok' => true,
                    'redirect' => $redirectUrl,
                ]);
            }

            Security::safeRedirect($redirectUrl);
        }

        $error = $result['error'] ?? 'Invalid email or password.';
        $statusCode = $result['status'];
    }

    if ($isJsonRequest) {
        $sendJson($statusCode, [
            'ok' => false,
            'error' => $error,
            'csrf_token' => Security::csrfToken(),
        ]);
    }

    http_response_code($statusCode);
}

$pageTitle = 'Sign In';
$csrfToken = Security::csrfToken();
$allowPublicRegistration = (bool) constant('ALLOW_PUBLIC_REGISTRATION');

require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="text-center mb-4">
                <span class="brand-logo-switch">
                    <img src="../assets/images/logo.png" alt="CampusFix Maintenance Request System" width="180" height="162" fetchpriority="high" class="theme-logo-light brand-logo-auth">
                    <img src="../assets/images/logo-dark.png" alt="CampusFix Maintenance Request System" width="180" height="162" fetchpriority="high" class="theme-logo-dark brand-logo-auth">
                </span>
            </div>
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Login</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?= Security::e($error) ?></div>
                    <?php endif; ?>
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="email" name="email" autocomplete="email" value="<?= Security::e($emailValue) ?>" required>
                        </div>
                        <div class="mb-4">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100 py-2">Login</button>
                    </form>
                    <?php if ($allowPublicRegistration): ?>
                        <div class="mt-4 text-center">
                            <p class="mb-0">Need an account? <a href="register.php">Register here</a>.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
