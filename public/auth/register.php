<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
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

$isAdminProvisioning = false;
$allowPublicRegistration = (bool) constant('ALLOW_PUBLIC_REGISTRATION');

if (!$allowPublicRegistration) {
    if ($isJsonRequest) {
        $authService = new AuthService($pdo);
        $activeUser = isset($_SESSION['user_id']) ? $authService->validateActiveSession() : null;
        if ($activeUser === null) {
            if (isset($_SESSION['user_id'])) {
                $authService->logout();
            }
            $sendJson(401, [
                'ok' => false,
                'error' => 'Your session has expired. Please sign in again.',
                'redirect' => BASE_URL . '/auth/login.php',
            ]);
        }
        if ((string) $activeUser['role'] !== 'admin') {
            $sendJson(403, [
                'ok' => false,
                'error' => 'Administrator access is required to register users.',
            ]);
        }
    } else {
        require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
        requireSuperAdmin();
    }
    $isAdminProvisioning = true;
} elseif (isset($_SESSION['user_id'])) {
    $authService = new AuthService($pdo);
    $activeUser = $authService->validateActiveSession();

    if ($activeUser !== null) {
        if ((string) $activeUser['role'] === 'admin') {
            $isAdminProvisioning = true;
        } else {
            $dashboardPath = Security::roleDashboardPath((string) $activeUser['role']);
            if ($isJsonRequest) {
                $sendJson(403, [
                    'ok' => false,
                    'error' => 'You are already signed in.',
                    'redirect' => $dashboardPath,
                ]);
            }
            Security::safeRedirect($dashboardPath);
        }
    } else {
        $authService->logout();
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
            session_start();
        }
        Security::rotateCsrfToken();
    }
}

$roleLabels = $isAdminProvisioning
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

$allowedRoles = array_keys($roleLabels);

$error = '';
$success = '';
$fullNameValue = '';
$emailValue = '';
$selectedRole = 'student';

if (Security::isPost()) {
    $rawFullName = $_POST['full_name'] ?? '';
    $rawEmail = $_POST['email'] ?? '';
    $rawPassword = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $rawRole = $_POST['role'] ?? 'student';
    $csrf = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

    $fullNameValue = is_string($rawFullName) ? trim($rawFullName) : '';
    $emailValue = is_string($rawEmail) ? trim($rawEmail) : '';
    $selectedRole = is_string($rawRole) ? trim($rawRole) : 'student';

    $fullName = Validator::requiredString($rawFullName, 2, 255);
    $email = Validator::email($rawEmail);
    $role = Validator::inAllowlist($rawRole, $allowedRoles);
    $statusCode = 200;

    if (!hash_equals(Security::csrfToken(), $csrf)) {
        $error = 'Invalid CSRF token.';
        $statusCode = 403;
    } elseif ($fullName === null) {
        $error = 'Please enter a valid full name (2 to 255 characters).';
        $statusCode = 400;
    } elseif ($email === null) {
        $error = 'Please enter a valid email address.';
        $statusCode = 400;
    } elseif (!Validator::password($rawPassword, 8, 128)) {
        $error = 'Password must be between 8 and 128 characters.';
        $statusCode = 400;
    } elseif ($role === null) {
        $error = 'Invalid role selected.';
        $statusCode = 400;
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);

        if ($stmt->fetch() !== false) {
            $error = 'Email is already registered.';
            $statusCode = 409;
        } else {
            $hashedPassword = password_hash($rawPassword, PASSWORD_DEFAULT);

            try {
                $insertStmt = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, ?, 'active')"
                );
                if ($insertStmt->execute([$fullName, $email, $hashedPassword, $role])) {
                    Security::rotateCsrfToken();
                    Security::clearOldInput();
                    $success = 'User registered successfully!';
                    $fullNameValue = '';
                    $emailValue = '';
                    $selectedRole = 'student';

                    if ($isJsonRequest) {
                        $_SESSION['flash_success'] = $isAdminProvisioning
                            ? sprintf('User "%s" registered successfully.', $fullName)
                            : 'Account created! You can now sign in.';
                        $sendJson(201, [
                            'ok' => true,
                            'message' => $success,
                            'redirect' => $isAdminProvisioning
                                ? BASE_URL . '/admin/users.php'
                                : BASE_URL . '/auth/login.php',
                            'csrf_token' => Security::csrfToken(),
                        ]);
                    }
                } else {
                    $error = 'Something went wrong. Please try again.';
                    $statusCode = 500;
                }
            } catch (\PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    $error = 'Email is already registered.';
                    $statusCode = 409;
                } else {
                    throw $e;
                }
            }
        }
    }

    if ($error !== '') {
        if ($isJsonRequest) {
            $sendJson($statusCode, [
                'ok' => false,
                'error' => $error,
                'csrf_token' => Security::csrfToken(),
            ]);
        }
        Security::flashOldInput($_POST);
        http_response_code($statusCode);
    }
}

$pageTitle = $isAdminProvisioning ? 'Register User' : 'Register';
$registerModalAutoOpen = true;
$registerModalError = $error;
$registerModalSuccess = $success;
$registerModalFullName = $fullNameValue;
$registerModalEmail = $emailValue;
$registerModalRole = $selectedRole;
$forceRenderRegisterModal = true;

require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container landing-viewport text-center">
    <div class="row justify-content-center w-100 mx-0">
        <div class="col-12 col-sm-10 col-md-8 col-lg-7 landing-content landing-hero-card">
            <span class="brand-logo-switch">
                <img src="<?= BASE_URL ?>/assets/images/logo.png" alt="CampusFix Maintenance Request System" width="220" height="197" fetchpriority="high" class="theme-logo-light brand-logo-hero landing-logo">
                <img src="<?= BASE_URL ?>/assets/images/logo-dark.png" alt="CampusFix Maintenance Request System" width="220" height="197" fetchpriority="high" class="theme-logo-dark brand-logo-hero landing-logo">
            </span>
            <p class="lead landing-tagline text-muted">
                <?= $isAdminProvisioning
                    ? 'Provision a new CampusFix user account with an assigned campus role.'
                    : 'Create your CampusFix account to submit and track campus maintenance requests.' ?>
            </p>

            <div class="d-grid gap-3 d-sm-flex justify-content-sm-center">
                <button
                    type="button"
                    class="btn btn-primary btn-lg px-5 shadow-sm rounded-pill landing-login-btn"
                    data-open-register-modal
                    aria-haspopup="dialog"
                    aria-controls="registerModal"
                >
                    <i class="fa-solid fa-user-plus me-2" aria-hidden="true"></i><?= $isAdminProvisioning ? 'Register User' : 'Create Account' ?>
                </button>
                <?php if ($isAdminProvisioning): ?>
                    <a href="<?= Security::e(BASE_URL . '/admin/users.php') ?>" class="btn btn-outline-secondary btn-lg px-4 rounded-pill">
                        <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Manage Users
                    </a>
                <?php else: ?>
                    <a href="<?= Security::e(BASE_URL . '/auth/login.php') ?>" class="btn btn-outline-secondary btn-lg px-4 rounded-pill" data-open-login-modal>
                        <i class="fa-solid fa-right-to-bracket me-2" aria-hidden="true"></i>Sign In
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
