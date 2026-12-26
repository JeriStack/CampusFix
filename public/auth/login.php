<?php
require_once dirname(__DIR__, 2) . '/config/database.php';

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

// Redirect if already logged in (must run before any HTML output)
if (isset($_SESSION['user_id'])) {
    $alreadyLoggedInRedirect = ($_SESSION['user_role'] === 'admin' || $_SESSION['user_role'] === 'maintenance')
        ? BASE_URL . '/admin/dashboard.php'
        : BASE_URL . '/user/dashboard.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isJsonRequest) {
        $sendJson(200, [
            'ok' => true,
            'redirect' => $alreadyLoggedInRedirect,
        ]);
    }

    header('Location: ' . $alreadyLoggedInRedirect);
    exit();
}

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    $emailValue = $email;

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    $statusCode = 200;

    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        $error = 'Invalid CSRF token.';
        $statusCode = 403;
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
        $statusCode = 400;
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Verify user exists and password is correct
        if (is_array($user) && password_verify($password, (string) $user['password'])) {
            // Prevent session fixation and rotate CSRF token
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            // Store authenticated session variables
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];

            $redirectUrl = ($user['role'] === 'admin' || $user['role'] === 'maintenance')
                ? BASE_URL . '/admin/dashboard.php'
                : BASE_URL . '/user/dashboard.php';

            if ($isJsonRequest) {
                $sendJson(200, [
                    'ok' => true,
                    'redirect' => $redirectUrl,
                ]);
            }

            // Redirect based on role
            header('Location: ' . $redirectUrl);
            exit();
        } else {
            $error = 'Invalid email or password.';
            $statusCode = 401;
        }
    }

    if ($isJsonRequest) {
        $sendJson($statusCode, [
            'ok' => false,
            'error' => $error,
            'csrf_token' => $_SESSION['csrf_token'],
        ]);
    }
}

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
                    <h4 class="mb-0"><i class="fa-solid fa-right-to-bracket me-2"></i>Login</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) $_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="email" name="email" autocomplete="email" value="<?= htmlspecialchars($emailValue, ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="mb-4">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100 py-2">Login</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
