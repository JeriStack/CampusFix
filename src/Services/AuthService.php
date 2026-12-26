<?php

declare(strict_types=1);

namespace CampusFix\Services;

use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;

final class AuthService
{
    private const MAX_FAILED_ATTEMPTS = 5;
    private const THROTTLE_WINDOW_MINUTES = 15;
    private const SESSION_REGENERATE_INTERVAL_SECONDS = 900;
    private const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * @return array{ok: bool, status: int, error?: string, user?: array<string, mixed>}
     */
    public function attemptLogin(string $email, string $password, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));
        $normalizedIp = $this->normalizeIp($ipAddress);
        $emailHash = hash('sha256', $normalizedEmail);

        if ($this->isThrottled($normalizedIp, $emailHash)) {
            return [
                'ok' => false,
                'status' => 429,
                'error' => 'Too many failed login attempts. Please wait 15 minutes and try again.',
            ];
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email, password, role, status FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$normalizedEmail]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        $passwordHash = is_array($user) ? (string) $user['password'] : self::DUMMY_PASSWORD_HASH;
        $passwordValid = password_verify($password, $passwordHash);

        if (!is_array($user) || !$passwordValid) {
            $this->recordFailedAttempt($normalizedIp, $emailHash);

            return [
                'ok' => false,
                'status' => 401,
                'error' => 'Invalid email or password.',
            ];
        }

        if ((string) ($user['status'] ?? 'active') !== 'active') {
            return [
                'ok' => false,
                'status' => 403,
                'error' => 'Your account has been deactivated. Please contact an administrator.',
            ];
        }

        $this->clearFailedAttempts($normalizedIp, $emailHash);

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        Security::rotateCsrfToken();

        $now = time();
        $userId = (int) $user['id'];
        $fullName = (string) $user['full_name'];
        $role = (string) $user['role'];

        $_SESSION['user_id'] = $userId;
        $_SESSION['full_name'] = $fullName;
        $_SESSION['user_role'] = $role;
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity'] = $now;
        $_SESSION['regenerated_at'] = $now;

        return [
            'ok' => true,
            'status' => 200,
            'user' => [
                'id' => $userId,
                'full_name' => $fullName,
                'email' => (string) $user['email'],
                'role' => $role,
                'status' => (string) $user['status'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function validateActiveSession(int $idleTimeoutSeconds = 1800, int $absoluteTimeoutSeconds = 28800): ?array
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }

        $userId = Validator::positiveInt($_SESSION['user_id']);
        if ($userId === null) {
            return null;
        }

        $now = time();
        $lastActivity = $this->sessionTimestamp('last_activity');
        if ($lastActivity !== null && ($now - $lastActivity) > $idleTimeoutSeconds) {
            return null;
        }

        $createdAt = $this->sessionTimestamp('created_at');
        if ($createdAt !== null && ($now - $createdAt) > $absoluteTimeoutSeconds) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email, role, status FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($user) || (string) ($user['status'] ?? '') !== 'active') {
            return null;
        }

        $id = (int) $user['id'];
        $fullName = (string) $user['full_name'];
        $role = (string) $user['role'];

        $_SESSION['user_id'] = $id;
        $_SESSION['full_name'] = $fullName;
        $_SESSION['user_role'] = $role;
        if ($createdAt === null) {
            $_SESSION['created_at'] = $now;
        }
        $_SESSION['last_activity'] = $now;

        $regeneratedAt = $this->sessionTimestamp('regenerated_at');
        if ($regeneratedAt === null) {
            $_SESSION['regenerated_at'] = $now;
        } elseif (($now - $regeneratedAt) >= self::SESSION_REGENERATE_INTERVAL_SECONDS) {
            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['regenerated_at'] = $now;
        }

        return [
            'id' => $id,
            'full_name' => $fullName,
            'email' => (string) $user['email'],
            'role' => $role,
            'status' => (string) $user['status'],
        ];
    }

    public function logout(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies') && !headers_sent()) {
                $params = session_get_cookie_params();
                $isHttps = (
                    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (($_SERVER['SERVER_PORT'] ?? null) == 443)
                );
                $cookieName = session_name();

                if ($cookieName !== false) {
                    setcookie($cookieName, '', [
                        'expires' => time() - 42000,
                        'path' => '/',
                        'domain' => $params['domain'],
                        'secure' => (bool) ($params['secure'] || $isHttps),
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
            }

            session_destroy();
        }
    }

    private function isThrottled(string $ipAddress, string $emailHash): bool
    {
        $ipStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at >= (NOW() - INTERVAL '
            . self::THROTTLE_WINDOW_MINUTES
            . ' MINUTE)'
        );
        $ipStmt->execute([$ipAddress]);
        $ipCount = (int) $ipStmt->fetchColumn();

        if ($ipCount >= self::MAX_FAILED_ATTEMPTS) {
            return true;
        }

        $emailStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE email_hash = ? AND attempted_at >= (NOW() - INTERVAL '
            . self::THROTTLE_WINDOW_MINUTES
            . ' MINUTE)'
        );
        $emailStmt->execute([$emailHash]);
        $emailCount = (int) $emailStmt->fetchColumn();

        return $emailCount >= self::MAX_FAILED_ATTEMPTS;
    }

    private function recordFailedAttempt(string $ipAddress, string $emailHash): void
    {
        $this->pruneExpiredAttempts();

        $stmt = $this->pdo->prepare(
            'INSERT INTO login_attempts (ip_address, email_hash) VALUES (?, ?)'
        );
        $stmt->execute([$ipAddress, $emailHash]);
    }

    private function clearFailedAttempts(string $ipAddress, string $emailHash): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM login_attempts
             WHERE (email_hash = ? AND ip_address = ?)
                OR attempted_at < (NOW() - INTERVAL ' . self::THROTTLE_WINDOW_MINUTES . ' MINUTE)'
        );
        $stmt->execute([$emailHash, $ipAddress]);
    }

    private function pruneExpiredAttempts(): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM login_attempts
             WHERE attempted_at < (NOW() - INTERVAL ' . self::THROTTLE_WINDOW_MINUTES . ' MINUTE)'
        );
        $stmt->execute();
    }

    private function normalizeIp(string $ipAddress): string
    {
        $trimmed = trim($ipAddress);
        if ($trimmed === '') {
            return '0.0.0.0';
        }

        return substr($trimmed, 0, 45);
    }

    private function sessionTimestamp(string $key): ?int
    {
        if (!isset($_SESSION[$key])) {
            return null;
        }

        $value = $_SESSION[$key];
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }
}
