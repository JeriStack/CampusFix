<?php

declare(strict_types=1);

namespace CampusFix\Tests\Integration;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class DatabaseAndHttpTest extends TestCase
{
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

    public function testSchemaTablesAndCascadeBehavior(): void
    {
        $pdo = $this->connectDatabase();

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('users', $tables);
        $this->assertContains('maintenance_requests', $tables);

        $email = 'ci-test-' . bin2hex(random_bytes(6)) . '@campusfix.test';
        $hash = password_hash('TestPassword!123', PASSWORD_DEFAULT);

        $insertUser = $pdo->prepare(
            'INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)'
        );
        $insertUser->execute(['CI Test User', $email, $hash, 'student']);
        $userId = (int) $pdo->lastInsertId();

        try {
            $insertRequest = $pdo->prepare(
                'INSERT INTO maintenance_requests (user_id, location, problem_type, description, status) VALUES (?, ?, ?, ?, ?)'
            );
            $insertRequest->execute([$userId, 'Room 101', 'Electrical', 'CI integration test ticket', 'Pending']);
            $requestId = (int) $pdo->lastInsertId();

            $this->assertGreaterThan(0, $requestId);

            // Deleting the user must cascade delete their maintenance request
            $deleteUser = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $deleteUser->execute([$userId]);

            $checkRequest = $pdo->prepare('SELECT COUNT(*) FROM maintenance_requests WHERE id = ?');
            $checkRequest->execute([$requestId]);
            $this->assertSame(0, (int) $checkRequest->fetchColumn());
        } finally {
            $cleanup = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $cleanup->execute([$userId]);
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
