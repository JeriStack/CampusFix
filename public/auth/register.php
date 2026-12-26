<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\AuthService;

$isAdminProvisioning = false;
$allowPublicRegistration = (bool) constant('ALLOW_PUBLIC_REGISTRATION');

if (!$allowPublicRegistration) {
    require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
    requireSuperAdmin();
    $isAdminProvisioning = true;
} elseif (isset($_SESSION['user_id'])) {
    $authService = new AuthService($pdo);
    $activeUser = $authService->validateActiveSession();

    if ($activeUser !== null) {
        if ((string) $activeUser['role'] === 'admin') {
            $isAdminProvisioning = true;
        } else {
            Security::safeRedirect(Security::roleDashboardPath((string) $activeUser['role']));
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

    if (!hash_equals(Security::csrfToken(), $csrf)) {
        $error = 'Invalid CSRF token.';
    } elseif ($fullName === null) {
        $error = 'Please enter a valid full name (2 to 255 characters).';
    } elseif ($email === null) {
        $error = 'Please enter a valid email address.';
    } elseif (!Validator::password($rawPassword, 8, 128)) {
        $error = 'Password must be between 8 and 128 characters.';
    } elseif ($role === null) {
        $error = 'Invalid role selected.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);

        if ($stmt->fetch() !== false) {
            $error = 'Email is already registered.';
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
                } else {
                    $error = 'Something went wrong. Please try again.';
                }
            } catch (\PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    $error = 'Email is already registered.';
                } else {
                    throw $e;
                }
            }
        }
    }

    if ($error !== '') {
        Security::flashOldInput($_POST);
    }
}

$pageTitle = $isAdminProvisioning ? 'Register User' : 'Register';
$csrfToken = Security::csrfToken();

require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="text-center mb-4">
                <span class="brand-logo-switch">
                    <img src="../assets/images/logo.png" alt="CampusFix Maintenance Request System" width="180" height="162" fetchpriority="high" class="theme-logo-light brand-logo-auth">
                    <img src="../assets/images/logo-dark.png" alt="CampusFix Maintenance Request System" width="180" height="162" fetchpriority="high" class="theme-logo-dark brand-logo-auth">
                </span>
            </div>
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fa-solid fa-user-plus me-2" aria-hidden="true"></i>Register</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger" role="alert"><?= Security::e($error) ?></div>
                    <?php endif; ?>
                    <?php if ($success !== ''): ?>
                        <div class="alert alert-success" role="status">
                            <?= Security::e($success) ?>
                            <?php if ($isAdminProvisioning): ?>
                                <a href="<?= Security::e(BASE_URL . '/admin/users.php') ?>" class="alert-link">Back to Manage Users</a>.
                            <?php else: ?>
                                <a href="<?= Security::e(BASE_URL . '/auth/login.php') ?>" class="alert-link" data-open-login-modal>Proceed to Login</a>.
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <div class="mb-3">
                            <label for="full_name" class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" minlength="2" maxlength="255" autocomplete="name" value="<?= Security::e($fullNameValue) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="email" name="email" maxlength="255" autocomplete="email" value="<?= Security::e($emailValue) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password" minlength="8" maxlength="128" autocomplete="new-password" required>
                            <div class="form-text">Must be at least 8 characters.</div>
                        </div>
                        <div class="mb-4">
                            <label for="role" class="form-label">Role</label>
                            <select class="form-select" id="role" name="role" required>
                                <?php foreach ($roleLabels as $roleKey => $roleLabel): ?>
                                    <option value="<?= Security::e($roleKey) ?>" <?= $selectedRole === $roleKey ? 'selected' : '' ?>>
                                        <?= Security::e($roleLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 py-2">Register</button>
                    </form>
                    <div class="mt-4 text-center">
                        <?php if ($isAdminProvisioning): ?>
                            <p class="mb-0"><a href="<?= Security::e(BASE_URL . '/admin/users.php') ?>">Back to Manage Users</a></p>
                        <?php else: ?>
                            <p class="mb-0">Already have an account? <a href="login.php">Login here</a>.</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
