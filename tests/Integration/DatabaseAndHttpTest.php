<?php

declare(strict_types=1);

namespace CampusFix\Tests\Integration;

use CampusFix\Services\AuthService;
use CampusFix\Services\CategoryService;
use CampusFix\Services\NotificationService;
use CampusFix\Services\RequestService;
use CampusFix\Services\UserService;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class DatabaseAndHttpTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
    }

    private function connectDatabase(): PDO
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $db   = getenv('DB_NAME') ?: 'campusfix';
        $user = getenv('DB_USER') ?: 'campusfix';
        $pass = getenv('DB_PASSWORD');
        $pass = $pass === false ? '' : $pass;

        try {
            return new PDO(
                "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            if (getenv('CI_INTEGRATION') === '1') {
                $this->fail('Could not connect to integration MySQL database: ' . $e->getMessage());
            }
            $this->markTestSkipped('MySQL integration database not configured/reachable: ' . $e->getMessage());
        }
    }

    public function testAllSevenSchemaTablesAndDefaultCategoriesExist(): void
    {
        $pdo = $this->connectDatabase();

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $expectedTables = [
            'users',
            'categories',
            'maintenance_requests',
            'maintenance_updates',
            'attachments',
            'notifications',
            'login_attempts',
        ];

        foreach ($expectedTables as $table) {
            $this->assertContains($table, $tables, "Missing required v2 table: {$table}");
        }

        $categoryService = new CategoryService($pdo);
        $activeCategories = $categoryService->listActive();
        $activeNames = array_column($activeCategories, 'name');

        foreach ([
            'Plumbing',
            'Electrical',
            'Furniture',
            'Classroom',
            'Computer Equipment',
            'Facility',
            'Other',
        ] as $defaultCategory) {
            $this->assertContains($defaultCategory, $activeNames, "Missing seeded active category: {$defaultCategory}");
        }
    }

    public function testRequestTransactionalLifecycleNotificationsAndRestrictDelete(): void
    {
        $pdo = $this->connectDatabase();

        $suffix = bin2hex(random_bytes(6));
        $reporterEmail = "qa-reporter-{$suffix}@campusfix.test";
        $workerEmail = "qa-worker-{$suffix}@campusfix.test";
        $hash = password_hash('TestPassword!123', PASSWORD_DEFAULT);

        $insertUser = $pdo->prepare(
            "INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, ?, 'active')"
        );
        $insertUser->execute(['QA Test Reporter', $reporterEmail, $hash, 'student']);
        $reporterId = (int) $pdo->lastInsertId();

        $insertUser->execute(['QA Test Maintainer', $workerEmail, $hash, 'maintenance']);
        $workerId = (int) $pdo->lastInsertId();

        $requestId = null;

        try {
            $categoryService = new CategoryService($pdo);
            $activeCategories = $categoryService->listActive();
            $this->assertNotEmpty($activeCategories);
            $categoryId = (int) $activeCategories[0]['id'];

            $requestService = new RequestService($pdo);
            $notificationService = new NotificationService($pdo);
            $userService = new UserService($pdo);

            // 1. Transactional create
            $created = $requestService->create(
                $reporterId,
                $categoryId,
                'Science Hall Room 302',
                'Flickering overhead fluorescent fixture',
                'Overhead lamp near projector flickers continuously during lectures.',
                'High'
            );

            $this->assertTrue($created['ok'], $created['error'] ?? 'RequestService::create() failed');
            $this->assertArrayHasKey('id', $created);
            $this->assertArrayHasKey('request_number', $created);

            $requestId = (int) $created['id'];
            $requestNumber = (string) $created['request_number'];

            $this->assertGreaterThan(0, $requestId);
            $this->assertMatchesRegularExpression('/^MR-\d{4}-\d{5}$/', $requestNumber);

            // Initial Pending history entry & reporter confirmation notification exist
            $initialHistory = $requestService->getHistory($requestId, true);
            $this->assertCount(1, $initialHistory);
            $this->assertNull($initialHistory[0]['old_status']);
            $this->assertSame('Pending', $initialHistory[0]['new_status']);
            $this->assertGreaterThanOrEqual(1, $notificationService->unreadCount($reporterId));

            // 2. Reject invalid skip Pending -> Completed
            $skipResult = $requestService->updateStatus($requestId, $workerId, 'Completed', 'Skipping ahead');
            $this->assertFalse($skipResult['ok']);
            $stillPending = $requestService->findById($requestId);
            $this->assertIsArray($stillPending);
            $this->assertSame('Pending', $stillPending['status']);
            $this->assertNull($stillPending['completed_at']);

            // 3. Valid Pending -> In Progress
            $inProgressResult = $requestService->updateStatus(
                $requestId,
                $workerId,
                'In Progress',
                'Technician inspected ballast and ordered replacement.'
            );
            $this->assertTrue($inProgressResult['ok'], $inProgressResult['error'] ?? 'Pending -> In Progress failed');

            $inProgressRow = $requestService->findById($requestId);
            $this->assertIsArray($inProgressRow);
            $this->assertSame('In Progress', $inProgressRow['status']);
            $this->assertNull($inProgressRow['completed_at']);

            // 4. Reject invalid regression In Progress -> Pending
            $regressResult = $requestService->updateStatus($requestId, $workerId, 'Pending', 'Rolling back');
            $this->assertFalse($regressResult['ok']);

            // 5. Valid In Progress -> Completed sets completed_at + completed_by + reporter notification
            $beforeCompleteNotifs = $notificationService->unreadCount($reporterId);
            $completeResult = $requestService->updateStatus(
                $requestId,
                $workerId,
                'Completed',
                'Ballast replaced and tested.'
            );
            $this->assertTrue($completeResult['ok'], $completeResult['error'] ?? 'In Progress -> Completed failed');

            $completedRow = $requestService->findById($requestId);
            $this->assertIsArray($completedRow);
            $this->assertSame('Completed', $completedRow['status']);
            $this->assertNotNull($completedRow['completed_at']);
            $this->assertSame($workerId, (int) $completedRow['completed_by']);

            $afterCompleteNotifs = $notificationService->unreadCount($reporterId);
            $this->assertSame($beforeCompleteNotifs + 1, $afterCompleteNotifs);

            $fullHistory = $requestService->getHistory($requestId, true);
            $this->assertCount(3, $fullHistory);
            $this->assertSame('Pending', $fullHistory[0]['new_status']);
            $this->assertSame('In Progress', $fullHistory[1]['new_status']);
            $this->assertSame('Completed', $fullHistory[2]['new_status']);

            // 6. Reject reopening a Completed request
            $reopenResult = $requestService->updateStatus($requestId, $workerId, 'In Progress', 'Reopen');
            $this->assertFalse($reopenResult['ok']);

            // 7. CategoryService refuses deleting a category referenced by a request
            $catDeleteResult = $categoryService->deleteIfUnused($categoryId);
            $this->assertFalse($catDeleteResult['ok']);

            // 8. ON DELETE RESTRICT prevents deleting a user with maintenance_requests / updates history
            $restrictTriggered = false;
            try {
                $deleteUser = $pdo->prepare('DELETE FROM users WHERE id = ?');
                $deleteUser->execute([$reporterId]);
            } catch (PDOException $e) {
                $restrictTriggered = ($e->getCode() === '23000');
            }
            $this->assertTrue($restrictTriggered, 'Expected ON DELETE RESTRICT (SQLSTATE 23000) when deleting a user with request history');

            $preservedRequest = $requestService->findById($requestId);
            $this->assertNotNull($preservedRequest);
            $this->assertCount(3, $requestService->getHistory($requestId, true));

            // 9. Soft-deactivation succeeds while preserving user and request history
            $deactivateResult = $userService->setStatus($reporterId, $workerId, 'inactive');
            $this->assertTrue($deactivateResult['ok'], $deactivateResult['error'] ?? 'Soft-deactivation failed');

            $deactivatedUser = $userService->findById($reporterId);
            $this->assertIsArray($deactivatedUser);
            $this->assertSame('inactive', $deactivatedUser['status']);
            $this->assertNotNull($requestService->findById($requestId));
        } finally {
            if ($requestId !== null) {
                $delReq = $pdo->prepare('DELETE FROM maintenance_requests WHERE id = ?');
                $delReq->execute([$requestId]);
            }
            $delNotifs = $pdo->prepare('DELETE FROM notifications WHERE user_id IN (?, ?)');
            $delNotifs->execute([$reporterId, $workerId]);
            $delUsers = $pdo->prepare('DELETE FROM users WHERE id IN (?, ?)');
            $delUsers->execute([$reporterId, $workerId]);
        }
    }

    public function testAuthServiceLoginFailuresDeactivationAndThrottling(): void
    {
        $pdo = $this->connectDatabase();

        $suffix = bin2hex(random_bytes(6));
        $email = "qa-auth-{$suffix}@campusfix.test";
        $emailHash = hash('sha256', strtolower($email));
        $password = 'CampusFix#2026!';
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $testIp = '198.51.100.' . (string) random_int(10, 240);

        $previousSession = $_SESSION ?? [];
        $_SESSION = [];

        $insertUser = $pdo->prepare(
            "INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, 'student', 'active')"
        );
        $insertUser->execute(['QA Auth User', $email, $hash]);
        $userId = (int) $pdo->lastInsertId();

        try {
            $authService = new AuthService($pdo);

            // 1. Wrong password returns 401
            $wrongPass = $authService->attemptLogin($email, 'WrongPassword!1', $testIp);
            $this->assertFalse($wrongPass['ok']);
            $this->assertSame(401, $wrongPass['status']);

            // 2. Valid credentials return 200, clear attempts, and establish active session
            $success = $authService->attemptLogin($email, $password, $testIp);
            $this->assertTrue($success['ok'], $success['error'] ?? 'Valid login failed');
            $this->assertSame(200, $success['status']);
            $this->assertSame($userId, $_SESSION['user_id'] ?? null);
            $this->assertSame('student', $_SESSION['user_role'] ?? null);

            $validated = $authService->validateActiveSession();
            $this->assertIsArray($validated);
            $this->assertSame($userId, (int) $validated['id']);

            // 3. Deactivated user cannot log in (403) and active session becomes invalid
            $deactivate = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
            $deactivate->execute([$userId]);

            $this->assertNull($authService->validateActiveSession());

            $deactivatedAttempt = $authService->attemptLogin($email, $password, $testIp);
            $this->assertFalse($deactivatedAttempt['ok']);
            $this->assertSame(403, $deactivatedAttempt['status']);

            // Reactivate to verify throttling
            $reactivate = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?");
            $reactivate->execute([$userId]);

            // 4. Five failed attempts trigger 429 throttling on the 6th attempt
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $failed = $authService->attemptLogin($email, 'BadPass#' . $attempt, $testIp);
                $this->assertFalse($failed['ok']);
                $this->assertSame(401, $failed['status'], "Attempt {$attempt} should return 401 before throttle kicks in");
            }

            $throttled = $authService->attemptLogin($email, $password, $testIp);
            $this->assertFalse($throttled['ok']);
            $this->assertSame(429, $throttled['status']);
        } finally {
            $_SESSION = $previousSession;
            $cleanupAttempts = $pdo->prepare('DELETE FROM login_attempts WHERE email_hash = ? OR ip_address = ?');
            $cleanupAttempts->execute([$emailHash, $testIp]);
            $cleanupUser = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $cleanupUser->execute([$userId]);
        }
    }

    public function testHttpEndpointsAndAuthRedirects(): void
    {
        $baseUrl = getenv('APP_BASE_URL');
        if ($baseUrl === false || $baseUrl === '') {
            if (getenv('CI_INTEGRATION') === '1') {
                $this->fail('APP_BASE_URL must be set when CI_INTEGRATION=1');
            }
            $this->markTestSkipped('APP_BASE_URL not set; skipping HTTP smoke tests.');
        }

        $baseUrl = rtrim($baseUrl, '/');

        // 1. Landing page returns 200 without PHP errors
        [$homeCode, $homeBody] = $this->httpGet($baseUrl . '/');
        $this->assertSame(200, $homeCode);
        $this->assertStringContainsString('CampusFix', $homeBody);
        $this->assertDoesNotMatchRegularExpression('/Fatal error|Warning:|Notice:|Parse error/i', $homeBody);

        // 2. Login page returns 200 and includes CSRF token
        [$loginCode, $loginBody] = $this->httpGet($baseUrl . '/auth/login.php');
        $this->assertSame(200, $loginCode);
        $this->assertStringContainsString('name="csrf_token"', $loginBody);
        $this->assertDoesNotMatchRegularExpression('/Fatal error|Warning:|Notice:|Database connection failed/i', $loginBody);

        // 3. Protected pages redirect unauthenticated users to login
        foreach (['/admin/dashboard.php', '/user/dashboard.php'] as $protectedPath) {
            [$statusCode, , $headers] = $this->httpGet($baseUrl . $protectedPath);
            $this->assertSame(302, $statusCode, "Expected 302 redirect on {$protectedPath}");
            $location = $headers['location'] ?? '';
            $this->assertStringContainsString('/auth/login.php', $location);
        }

        // 4. GET logout safely redirects without server error (POST + CSRF only)
        [$logoutCode, , $logoutHeaders] = $this->httpGet($baseUrl . '/auth/logout.php');
        $this->assertSame(302, $logoutCode);
        $this->assertNotSame('', $logoutHeaders['location'] ?? '');
    }

    /**
     * @return array{0: int, 1: string, 2: array<string, string>}
     */
    private function httpGet(string $url): array
    {
        $context = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'follow_location' => 0,
                'ignore_errors'   => true,
                'timeout'         => 10,
            ],
        ]);

        $stream = fopen($url, 'rb', false, $context);
        $this->assertIsResource($stream, "HTTP request failed for {$url}");

        $meta = stream_get_meta_data($stream);
        $body = stream_get_contents($stream);
        fclose($stream);

        $this->assertIsString($body, "Failed reading HTTP body for {$url}");

        $responseHeaders = is_array($meta['wrapper_data'] ?? null) ? $meta['wrapper_data'] : [];
        $statusCode = 0;
        $headers = [];

        foreach ($responseHeaders as $index => $line) {
            if (!is_string($line)) {
                continue;
            }
            if ($index === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
                $statusCode = (int) $matches[1];
                continue;
            }
            $colonPos = strpos($line, ':');
            if ($colonPos !== false) {
                $name = strtolower(trim(substr($line, 0, $colonPos)));
                $value = trim(substr($line, $colonPos + 1));
                $headers[$name] = $value;
            }
        }

        return [$statusCode, $body, $headers];
    }
}
