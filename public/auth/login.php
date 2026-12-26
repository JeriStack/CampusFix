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
$loginModalAutoOpen = true;
$loginModalError = $error;
$loginModalEmail = $emailValue;

require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container landing-viewport text-center">
    <div class="row justify-content-center w-100 mx-0">
        <div class="col-12 col-sm-10 col-md-8 col-lg-7 landing-content landing-hero-card">
            <span class="brand-logo-switch">
                <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="CampusFix Maintenance Request System" width="240" height="215" fetchpriority="high" class="theme-logo-light brand-logo-hero landing-logo">
                <img src="<?= BASE_URL ?>/assets/images/logo-dark.png" alt="CampusFix Maintenance Request System" width="240" height="215" fetchpriority="high" class="theme-logo-dark brand-logo-hero landing-logo">
            </span>
            <p class="lead landing-tagline text-muted">Welcome to the CampusFix Maintenance Request System. Please login to submit and track maintenance issues across the campus.</p>

            <div class="d-grid gap-3 d-sm-flex justify-content-sm-center">
                <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-primary btn-lg px-5 shadow-sm rounded-pill landing-login-btn" data-open-login-modal aria-haspopup="dialog" aria-controls="loginModal">
                    <i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Login
                </a>
            </div>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
