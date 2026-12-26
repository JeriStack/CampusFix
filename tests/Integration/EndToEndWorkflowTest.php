<?php

declare(strict_types=1);

namespace CampusFix\Tests\Integration;

use CampusFix\Services\ReportService;
use CampusFix\Services\RequestService;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class EndToEndWorkflowTest extends TestCase
{
    private string $baseUrl = '';

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

        $baseUrl = getenv('APP_BASE_URL');
        if ($baseUrl === false || trim($baseUrl) === '') {
            if (getenv('CI_INTEGRATION') === '1') {
                $this->fail('APP_BASE_URL must be set when CI_INTEGRATION=1');
            }
            $this->markTestSkipped('APP_BASE_URL not set; skipping live E2E workflow tests.');
        }

        $this->baseUrl = rtrim(trim($baseUrl), '/');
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
            $this->markTestSkipped('MySQL integration database not reachable: ' . $e->getMessage());
        }
    }

    public function testFullEndToEndWorkflowAcrossAllThreeRoles(): void
    {
        $pdo = $this->connectDatabase();

        $suffix = bin2hex(random_bytes(4));
        $studentEmail = "e2e-student-{$suffix}@campusfix.test";
        $studentPassword = "Student#{$suffix}!";
        $maintEmail = "e2e-maint-{$suffix}@campusfix.test";
        $maintPassword = "Maint#{$suffix}!";
        $adminEmail = "e2e-admin-{$suffix}@campusfix.test";
        $adminPassword = "Admin#{$suffix}!";

        $studentId = $this->createEphemeralUser($pdo, "QA Student {$suffix}", $studentEmail, $studentPassword, 'student');
        $maintId = $this->createEphemeralUser($pdo, "QA Maintenance {$suffix}", $maintEmail, $maintPassword, 'maintenance');
        $adminId = $this->createEphemeralUser($pdo, "QA Admin {$suffix}", $adminEmail, $adminPassword, 'admin');

        $initialTitle = "QA Broken Valve {$suffix}";
        $updatedTitle = "QA Updated Broken Valve {$suffix}";
        $location = "Engineering Wing Room 214-{$suffix}";
        $updatedLocation = "Engineering Wing Room 215-{$suffix}";
        $publicProgressNote = "QA_PUBLIC_PROGRESS_NOTE_{$suffix}: Replaced compression fitting.";
        $internalNote = "QA_SECRET_INTERNAL_NOTE_{$suffix}: Check adjacent riser next quarter.";
        $completionNote = "QA_PUBLIC_COMPLETION_NOTE_{$suffix}: Pressure tested with zero leaks.";
        $tempCategoryName = "QA Temp Category {$suffix}";
        $tempCategoryUpdatedName = "QA Temp Category Updated {$suffix}";

        $createdRequestId = null;
        $createdCategoryId = null;
        $studentCookies = [];
        $maintCookies = [];
        $adminCookies = [];

        try {
            // ================================================================
            // 1. STUDENT: JSON login -> submit with PNG upload -> view -> edit
            // ================================================================
            $studentCsrf = $this->loginJson(
                $studentCookies,
                $studentEmail,
                $studentPassword,
                '/user/dashboard.php'
            );

            $dashRes = $this->httpRequest('GET', '/user/dashboard.php', $studentCookies);
            $this->assertSame(200, $dashRes['status']);
            $this->assertNoPhpErrors($dashRes['body'], '/user/dashboard.php');
            $this->assertNavbarAccountDropdown($dashRes['body'], 'student');

            $submitPage = $this->httpRequest('GET', '/user/submit_request.php', $studentCookies);
            $this->assertSame(200, $submitPage['status']);
            $this->assertNoPhpErrors($submitPage['body'], '/user/submit_request.php');
            $studentCsrf = $this->extractCsrfToken($submitPage['body']);

            $categoryId = (int) $pdo->query("SELECT id FROM categories WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
            $this->assertGreaterThan(0, $categoryId, 'Expected at least one active seeded category.');

            // Minimal valid 1x1 PNG binary
            $pngBytes = base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
                true
            );
            $this->assertIsString($pngBytes);

            $submitRes = $this->httpPostMultipart(
                '/actions/submit_request.php',
                $studentCookies,
                [
                    'csrf_token'    => $studentCsrf,
                    'category_id'   => (string) $categoryId,
                    'location'      => $location,
                    'problem_title' => $initialTitle,
                    'description'   => 'Water dripping steadily under sink trap.',
                    'priority'      => 'High',
                ],
                'image',
                'leak-proof.png',
                'image/png',
                $pngBytes
            );

            $this->assertSame(302, $submitRes['status'], 'Submit request should redirect.');
            $submitLocation = $submitRes['headers']['location'] ?? '';
            $this->assertMatchesRegularExpression('#/user/request_view\.php\?id=(\d+)#', $submitLocation);
            preg_match('#/user/request_view\.php\?id=(\d+)#', $submitLocation, $idMatches);
            $createdRequestId = (int) ($idMatches[1] ?? 0);
            $this->assertGreaterThan(0, $createdRequestId);

            // Student views own request & sees MR-YYYY-NNNNN, initial Pending timeline, and attachment
            $studentView = $this->httpRequest('GET', '/user/request_view.php?id=' . $createdRequestId, $studentCookies);
            $this->assertSame(200, $studentView['status']);
            $this->assertNoPhpErrors($studentView['body'], '/user/request_view.php');
            $this->assertStringContainsString($initialTitle, $studentView['body']);
            $this->assertMatchesRegularExpression('/MR-\d{4}-\d{5}/', $studentView['body']);
            preg_match('/MR-\d{4}-\d{5}/', $studentView['body'], $numMatches);
            $requestNumber = $numMatches[0] ?? '';
            $this->assertNotSame('', $requestNumber);

            $this->assertStringContainsString('Pending', $studentView['body']);
            $this->assertMatchesRegularExpression('#/actions/attachment\.php\?id=(\d+)#', $studentView['body']);
            preg_match('#/actions/attachment\.php\?id=(\d+)#', $studentView['body'], $attMatches);
            $attachmentId = (int) ($attMatches[1] ?? 0);
            $this->assertGreaterThan(0, $attachmentId);

            // Authorized attachment download returns 200 image/png with nosniff + valid PNG signature
            $attRes = $this->httpRequest('GET', '/actions/attachment.php?id=' . $attachmentId, $studentCookies);
            $this->assertSame(200, $attRes['status']);
            $this->assertStringContainsString('image/png', strtolower($attRes['headers']['content-type'] ?? ''));
            $this->assertSame('nosniff', strtolower($attRes['headers']['x-content-type-options'] ?? ''));
            $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $attRes['body']);

            // Student edits request while Pending
            $studentCsrf = $this->extractCsrfToken($studentView['body']);
            $editRes = $this->httpPostForm('/actions/update_request.php', $studentCookies, [
                'csrf_token'    => $studentCsrf,
                'id'            => (string) $createdRequestId,
                'category_id'   => (string) $categoryId,
                'location'      => $updatedLocation,
                'problem_title' => $updatedTitle,
                'description'   => 'Water dripping steadily under sink trap — urgent bucket placed.',
                'priority'      => 'Urgent',
            ]);
            $this->assertSame(302, $editRes['status']);

            $studentViewAfterEdit = $this->httpRequest('GET', '/user/request_view.php?id=' . $createdRequestId, $studentCookies);
            $this->assertSame(200, $studentViewAfterEdit['status']);
            $this->assertStringContainsString($updatedTitle, $studentViewAfterEdit['body']);
            $this->assertStringContainsString($updatedLocation, $studentViewAfterEdit['body']);
            $this->assertStringContainsString('Urgent', $studentViewAfterEdit['body']);

            // Student sees initial confirmation notification
            $studentNotifs = $this->httpRequest('GET', '/notifications.php', $studentCookies);
            $this->assertSame(200, $studentNotifs['status']);
            $this->assertNoPhpErrors($studentNotifs['body'], '/notifications.php');
            $this->assertStringContainsString($requestNumber, $studentNotifs['body']);

            // ================================================================
            // 2. MAINTENANCE: login -> queue -> claim -> In Progress -> internal note -> Completed -> reject reopen -> history
            // ================================================================
            $this->loginForm(
                $maintCookies,
                $maintEmail,
                $maintPassword,
                '/maintenance/dashboard.php'
            );

            $maintDash = $this->httpRequest('GET', '/maintenance/dashboard.php', $maintCookies);
            $this->assertSame(200, $maintDash['status']);
            $this->assertNoPhpErrors($maintDash['body'], '/maintenance/dashboard.php');
            $this->assertNavbarAccountDropdown($maintDash['body'], 'maintenance');

            $maintQueue = $this->httpRequest(
                'GET',
                '/maintenance/requests.php?search=' . rawurlencode($requestNumber),
                $maintCookies
            );
            $this->assertSame(200, $maintQueue['status']);
            $this->assertNoPhpErrors($maintQueue['body'], '/maintenance/requests.php');
            $this->assertStringContainsString($requestNumber, $maintQueue['body']);
            $this->assertStringContainsString($updatedTitle, $maintQueue['body']);

            $maintView = $this->httpRequest('GET', '/maintenance/request_view.php?id=' . $createdRequestId, $maintCookies);
            $this->assertSame(200, $maintView['status']);
            $this->assertNoPhpErrors($maintView['body'], '/maintenance/request_view.php');
            $this->assertStringNotContainsString('delete_request.php', $maintView['body'], 'Maintenance view must not expose delete form (D7).');
            $maintCsrf = $this->extractCsrfToken($maintView['body']);

            // Maintenance authorized to view attachment too
            $maintAtt = $this->httpRequest('GET', '/actions/attachment.php?id=' . $attachmentId, $maintCookies);
            $this->assertSame(200, $maintAtt['status']);

            // Claim ticket
            $claimRes = $this->httpPostForm('/actions/assign_request.php', $maintCookies, [
                'csrf_token'  => $maintCsrf,
                'id'          => (string) $createdRequestId,
                'assigned_to' => 'self',
            ]);
            $this->assertSame(302, $claimRes['status']);

            $maintViewClaimed = $this->httpRequest('GET', '/maintenance/request_view.php?id=' . $createdRequestId, $maintCookies);
            $this->assertSame(200, $maintViewClaimed['status']);
            $this->assertStringContainsString('Assigned to you', $maintViewClaimed['body']);
            $maintCsrf = $this->extractCsrfToken($maintViewClaimed['body']);

            // Pending -> In Progress with public note
            $inProgRes = $this->httpPostForm('/actions/update_status.php', $maintCookies, [
                'csrf_token' => $maintCsrf,
                'id'         => (string) $createdRequestId,
                'status'     => 'In Progress',
                'notes'      => $publicProgressNote,
            ]);
            $this->assertSame(302, $inProgRes['status']);

            // Add internal staff note while In Progress
            $internalRes = $this->httpPostForm('/actions/update_status.php', $maintCookies, [
                'csrf_token'  => $maintCsrf,
                'id'          => (string) $createdRequestId,
                'status'      => 'In Progress',
                'notes'       => $internalNote,
                'is_internal' => '1',
            ]);
            $this->assertSame(302, $internalRes['status']);

            // Maintenance sees both public and internal notes on timeline
            $maintViewInProg = $this->httpRequest('GET', '/maintenance/request_view.php?id=' . $createdRequestId, $maintCookies);
            $this->assertSame(200, $maintViewInProg['status']);
            $this->assertStringContainsString($publicProgressNote, $maintViewInProg['body']);
            $this->assertStringContainsString($internalNote, $maintViewInProg['body']);
            $this->assertStringContainsString('Internal Note', $maintViewInProg['body']);

            // In Progress -> Completed
            $completeRes = $this->httpPostForm('/actions/update_status.php', $maintCookies, [
                'csrf_token' => $maintCsrf,
                'id'         => (string) $createdRequestId,
                'status'     => 'Completed',
                'notes'      => $completionNote,
            ]);
            $this->assertSame(302, $completeRes['status']);

            // Invalid reopen Completed -> In Progress must be rejected
            $reopenRes = $this->httpPostForm('/actions/update_status.php', $maintCookies, [
                'csrf_token' => $maintCsrf,
                'id'         => (string) $createdRequestId,
                'status'     => 'In Progress',
                'notes'      => 'Trying illegal reopen',
            ]);
            $this->assertSame(302, $reopenRes['status']);

            $statusCheckStmt = $pdo->prepare('SELECT status, completed_at, completed_by FROM maintenance_requests WHERE id = ?');
            $statusCheckStmt->execute([$createdRequestId]);
            $dbRow = $statusCheckStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($dbRow);
            $this->assertSame('Completed', $dbRow['status']);
            $this->assertNotNull($dbRow['completed_at']);
            $this->assertGreaterThan(0, (int) $dbRow['completed_by']);

            // Maintenance history view shows logged updates
            $maintHistory = $this->httpRequest('GET', '/maintenance/history.php', $maintCookies);
            $this->assertSame(200, $maintHistory['status']);
            $this->assertNoPhpErrors($maintHistory['body'], '/maintenance/history.php');
            $this->assertStringContainsString($requestNumber, $maintHistory['body']);
            $this->assertStringContainsString($completionNote, $maintHistory['body']);

            // ================================================================
            // 3. STUDENT: verifies Completed + public notes + NO internal note + marks notification read
            // ================================================================
            $studentCompletedView = $this->httpRequest('GET', '/user/request_view.php?id=' . $createdRequestId, $studentCookies);
            $this->assertSame(200, $studentCompletedView['status']);
            $this->assertStringContainsString('Completed', $studentCompletedView['body']);
            $this->assertStringContainsString($publicProgressNote, $studentCompletedView['body']);
            $this->assertStringContainsString($completionNote, $studentCompletedView['body']);
            $this->assertStringNotContainsString(
                $internalNote,
                $studentCompletedView['body'],
                'Internal maintenance note must NEVER leak to reporter view.'
            );
            $this->assertStringNotContainsString('Edit Pending Request', $studentCompletedView['body']);

            $studentNotifsAfter = $this->httpRequest('GET', '/notifications.php', $studentCookies);
            $this->assertSame(200, $studentNotifsAfter['status']);
            $this->assertStringContainsString('Completed', $studentNotifsAfter['body']);
            $studentNotifCsrf = $this->extractCsrfToken($studentNotifsAfter['body']);

            $markAllRes = $this->httpPostForm('/actions/notification_actions.php', $studentCookies, [
                'csrf_token' => $studentNotifCsrf,
                'action'     => 'mark_all_read',
                'return_to'  => '/notifications.php',
            ]);
            $this->assertSame(302, $markAllRes['status']);

            $studentNotifsRead = $this->httpRequest('GET', '/notifications.php', $studentCookies);
            $this->assertSame(200, $studentNotifsRead['status']);
            $this->assertStringContainsString('All caught up', $studentNotifsRead['body']);

            // ================================================================
            // 4. ADMIN: dashboard, requests, categories CRUD, users, reports, CSV export, cleanup
            // ================================================================
            $this->loginForm(
                $adminCookies,
                $adminEmail,
                $adminPassword,
                '/admin/dashboard.php'
            );

            foreach ([
                '/admin/dashboard.php',
                '/admin/requests.php?search=' . rawurlencode($requestNumber),
                '/admin/request_view.php?id=' . $createdRequestId,
                '/admin/categories.php',
                '/admin/users.php',
                '/admin/user_view.php?id=' . $studentId,
                '/admin/reports.php',
            ] as $adminPath) {
                $res = $this->httpRequest('GET', $adminPath, $adminCookies);
                $this->assertSame(200, $res['status'], "Expected 200 on {$adminPath}");
                $this->assertNoPhpErrors($res['body'], $adminPath);
                if ($adminPath === '/admin/dashboard.php') {
                    $this->assertNavbarAccountDropdown($res['body'], 'admin');
                }
            }

            // Admin Categories CRUD: Create -> Update -> Toggle Inactive -> Delete
            $catPage = $this->httpRequest('GET', '/admin/categories.php', $adminCookies);
            $adminCsrf = $this->extractCsrfToken($catPage['body']);

            $catCreate = $this->httpPostForm('/actions/manage_category.php', $adminCookies, [
                'csrf_token'  => $adminCsrf,
                'action'      => 'create',
                'name'        => $tempCategoryName,
                'description' => 'Temporary QA category',
            ]);
            $this->assertSame(302, $catCreate['status']);

            $catIdStmt = $pdo->prepare('SELECT id FROM categories WHERE name = ? LIMIT 1');
            $catIdStmt->execute([$tempCategoryName]);
            $createdCategoryId = (int) $catIdStmt->fetchColumn();
            $this->assertGreaterThan(0, $createdCategoryId, 'Admin category create did not persist.');

            $catUpdate = $this->httpPostForm('/actions/manage_category.php', $adminCookies, [
                'csrf_token'  => $adminCsrf,
                'action'      => 'update',
                'id'          => (string) $createdCategoryId,
                'name'        => $tempCategoryUpdatedName,
                'description' => 'Updated QA category description',
            ]);
            $this->assertSame(302, $catUpdate['status']);

            $catToggle = $this->httpPostForm('/actions/manage_category.php', $adminCookies, [
                'csrf_token' => $adminCsrf,
                'action'     => 'toggle_status',
                'id'         => (string) $createdCategoryId,
                'status'     => 'inactive',
            ]);
            $this->assertSame(302, $catToggle['status']);

            $catVerifyStmt = $pdo->prepare('SELECT name, status FROM categories WHERE id = ?');
            $catVerifyStmt->execute([$createdCategoryId]);
            $catRow = $catVerifyStmt->fetch(PDO::FETCH_ASSOC);
            $this->assertIsArray($catRow);
            $this->assertSame($tempCategoryUpdatedName, $catRow['name']);
            $this->assertSame('inactive', $catRow['status']);

            $catDelete = $this->httpPostForm('/actions/manage_category.php', $adminCookies, [
                'csrf_token' => $adminCsrf,
                'action'     => 'delete',
                'id'         => (string) $createdCategoryId,
            ]);
            $this->assertSame(302, $catDelete['status']);
            $catExistsStmt = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = ?');
            $catExistsStmt->execute([$createdCategoryId]);
            $this->assertSame(0, (int) $catExistsStmt->fetchColumn());
            $createdCategoryId = null;

            // Admin CSV Export
            $csvRes = $this->httpRequest('GET', '/actions/export_report.php', $adminCookies);
            $this->assertSame(200, $csvRes['status']);
            $this->assertStringContainsString('text/csv', strtolower($csvRes['headers']['content-type'] ?? ''));
            $this->assertSame('nosniff', strtolower($csvRes['headers']['x-content-type-options'] ?? ''));
            $this->assertStringContainsString($requestNumber, $csvRes['body']);
            $this->assertStringContainsString($updatedTitle, $csvRes['body']);

            // Admin deletes test ticket via HTTP action (also removes uploaded attachment file inside container)
            $deleteRes = $this->httpPostForm('/actions/delete_request.php', $adminCookies, [
                'csrf_token' => $adminCsrf,
                'id'         => (string) $createdRequestId,
            ]);
            $this->assertSame(302, $deleteRes['status']);

            $reqExistsStmt = $pdo->prepare('SELECT COUNT(*) FROM maintenance_requests WHERE id = ?');
            $reqExistsStmt->execute([$createdRequestId]);
            $this->assertSame(0, (int) $reqExistsStmt->fetchColumn());
            $createdRequestId = null;
        } finally {
            if ($createdRequestId !== null) {
                $this->unlinkAttachmentsForRequest($pdo, $createdRequestId);
                $delReq = $pdo->prepare('DELETE FROM maintenance_requests WHERE id = ?');
                $delReq->execute([$createdRequestId]);
            }
            if ($createdCategoryId !== null) {
                $delCat = $pdo->prepare('DELETE FROM categories WHERE id = ?');
                $delCat->execute([$createdCategoryId]);
            }
            // Clean up any broadcast notifications mentioning this test run
            $delNotifs = $pdo->prepare('DELETE FROM notifications WHERE title LIKE ? OR message LIKE ?');
            $delNotifs->execute(["%{$suffix}%", "%{$suffix}%"]);

            $this->cleanupEphemeralUsers(
                $pdo,
                [$studentId, $maintId, $adminId],
                [$studentEmail, $maintEmail, $adminEmail]
            );
        }
    }

    public function testSecurityRbacUnauthenticatedAndLogoutCsrfEnforcement(): void
    {
        $pdo = $this->connectDatabase();

        $suffix = bin2hex(random_bytes(4));
        $studentEmail = "rbac-student-{$suffix}@campusfix.test";
        $studentPassword = "Student#{$suffix}!";
        $maintEmail = "rbac-maint-{$suffix}@campusfix.test";
        $maintPassword = "Maint#{$suffix}!";

        $studentId = $this->createEphemeralUser($pdo, "QA RBAC Student {$suffix}", $studentEmail, $studentPassword, 'student');
        $maintId = $this->createEphemeralUser($pdo, "QA RBAC Maintenance {$suffix}", $maintEmail, $maintPassword, 'maintenance');

        try {
            // ================================================================
            // 1. Unauthenticated requests blocked (302 to login or 403)
            // ================================================================
            $guestCookies = [];
            foreach ([
                '/actions/attachment.php?id=1',
                '/notifications.php',
                '/maintenance/dashboard.php',
                '/admin/reports.php',
                '/actions/export_report.php',
            ] as $protectedPath) {
                $res = $this->httpRequest('GET', $protectedPath, $guestCookies);
                $this->assertContains(
                    $res['status'],
                    [302, 403],
                    "Unauthenticated GET {$protectedPath} must return 302 or 403, got {$res['status']}"
                );
                if ($res['status'] === 302) {
                    $this->assertStringContainsString('/auth/login.php', $res['headers']['location'] ?? '');
                }
            }

            // ================================================================
            // 2. Student RBAC abuse checks + Logout GET / missing-CSRF checks
            // ================================================================
            $studentCookies = [];
            $this->loginJson($studentCookies, $studentEmail, $studentPassword, '/user/dashboard.php');

            $studentDash = $this->httpRequest('GET', '/user/dashboard.php', $studentCookies);
            $this->assertSame(200, $studentDash['status']);
            $studentCsrf = $this->extractCsrfToken($studentDash['body']);

            // Blocked GET pages
            foreach ([
                '/maintenance/dashboard.php',
                '/maintenance/requests.php',
                '/maintenance/history.php',
                '/admin/dashboard.php',
                '/admin/requests.php',
                '/admin/categories.php',
                '/admin/users.php',
                '/admin/reports.php',
                '/actions/export_report.php',
            ] as $forbiddenForStudent) {
                $res = $this->httpRequest('GET', $forbiddenForStudent, $studentCookies);
                $this->assertSame(302, $res['status'], "Student should be redirected away from {$forbiddenForStudent}");
                $this->assertStringContainsString('/user/dashboard.php', $res['headers']['location'] ?? '');
                $this->assertStringNotContainsString('text/csv', strtolower($res['headers']['content-type'] ?? ''));
            }

            // Blocked POST actions
            $studentUpdateStatus = $this->httpPostForm('/actions/update_status.php', $studentCookies, [
                'csrf_token' => $studentCsrf,
                'id'         => '1',
                'status'     => 'Completed',
                'notes'      => 'Unauthorized student status change',
            ]);
            $this->assertSame(302, $studentUpdateStatus['status']);
            $this->assertStringContainsString('/user/dashboard.php', $studentUpdateStatus['headers']['location'] ?? '');

            $blockedCatName = 'Blocked Student Category ' . bin2hex(random_bytes(3));
            $studentManageCat = $this->httpPostForm('/actions/manage_category.php', $studentCookies, [
                'csrf_token' => $studentCsrf,
                'action'     => 'create',
                'name'       => $blockedCatName,
            ]);
            $this->assertSame(302, $studentManageCat['status']);
            $this->assertStringContainsString('/user/dashboard.php', $studentManageCat['headers']['location'] ?? '');

            $catCheck = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE name = ?');
            $catCheck->execute([$blockedCatName]);
            $this->assertSame(0, (int) $catCheck->fetchColumn(), 'Student must not be able to create categories.');

            // GET /auth/logout.php does NOT log out
            $getLogout = $this->httpRequest('GET', '/auth/logout.php', $studentCookies);
            $this->assertSame(302, $getLogout['status']);
            $stillLoggedIn1 = $this->httpRequest('GET', '/user/dashboard.php', $studentCookies);
            $this->assertSame(200, $stillLoggedIn1['status'], 'GET /auth/logout.php must NOT log out the session.');

            // POST /auth/logout.php without valid CSRF does NOT log out
            $badCsrfLogout = $this->httpPostForm('/auth/logout.php', $studentCookies, [
                'csrf_token' => 'invalid-csrf-token-value',
            ]);
            $this->assertSame(302, $badCsrfLogout['status']);
            $stillLoggedIn2 = $this->httpRequest('GET', '/user/dashboard.php', $studentCookies);
            $this->assertSame(200, $stillLoggedIn2['status'], 'POST /auth/logout.php with bad CSRF must NOT log out.');

            // Valid POST /auth/logout.php WITH valid CSRF DOES log out
            $validLogoutCsrf = $this->extractCsrfToken($stillLoggedIn2['body']);
            $goodLogout = $this->httpPostForm('/auth/logout.php', $studentCookies, [
                'csrf_token' => $validLogoutCsrf,
            ]);
            $this->assertSame(302, $goodLogout['status']);
            $afterLogout = $this->httpRequest('GET', '/user/dashboard.php', $studentCookies);
            $this->assertSame(302, $afterLogout['status'], 'Valid POST+CSRF logout must end the session.');
            $this->assertStringContainsString('/auth/login.php', $afterLogout['headers']['location'] ?? '');

            // ================================================================
            // 3. Maintenance RBAC abuse checks
            // ================================================================
            $maintCookies = [];
            $this->loginForm($maintCookies, $maintEmail, $maintPassword, '/maintenance/dashboard.php');

            $maintDash = $this->httpRequest('GET', '/maintenance/dashboard.php', $maintCookies);
            $this->assertSame(200, $maintDash['status']);
            $maintCsrf = $this->extractCsrfToken($maintDash['body']);

            foreach ([
                '/admin/dashboard.php',
                '/admin/requests.php',
                '/admin/categories.php',
                '/admin/users.php',
                '/admin/reports.php',
                '/user/dashboard.php',
                '/user/submit_request.php',
                '/user/my_requests.php',
                '/actions/export_report.php',
            ] as $forbiddenForMaint) {
                $res = $this->httpRequest('GET', $forbiddenForMaint, $maintCookies);
                $this->assertSame(302, $res['status'], "Maintenance should be redirected away from {$forbiddenForMaint}");
                $this->assertStringContainsString('/maintenance/dashboard.php', $res['headers']['location'] ?? '');
            }

            // Maintenance blocked from deleting requests (D7)
            $maintDeleteReq = $this->httpPostForm('/actions/delete_request.php', $maintCookies, [
                'csrf_token' => $maintCsrf,
                'id'         => '1',
            ]);
            $this->assertSame(302, $maintDeleteReq['status']);
            $this->assertStringContainsString('/maintenance/requests.php', $maintDeleteReq['headers']['location'] ?? '');

            // Maintenance blocked from managing categories
            $blockedMaintCat = 'Blocked Maint Category ' . bin2hex(random_bytes(3));
            $maintManageCat = $this->httpPostForm('/actions/manage_category.php', $maintCookies, [
                'csrf_token' => $maintCsrf,
                'action'     => 'create',
                'name'       => $blockedMaintCat,
            ]);
            $this->assertSame(302, $maintManageCat['status']);
            $this->assertStringContainsString('/maintenance/dashboard.php', $maintManageCat['headers']['location'] ?? '');

            $catCheck->execute([$blockedMaintCat]);
            $this->assertSame(0, (int) $catCheck->fetchColumn(), 'Maintenance must not be able to create categories.');

            // Maintenance blocked from managing users
            $maintManageUser = $this->httpPostForm('/actions/manage_user.php', $maintCookies, [
                'csrf_token' => $maintCsrf,
                'action'     => 'set_status',
                'id'         => (string) $studentId,
                'status'     => 'inactive',
            ]);
            $this->assertSame(302, $maintManageUser['status']);
            $this->assertStringContainsString('/maintenance/dashboard.php', $maintManageUser['headers']['location'] ?? '');

            $statusStmt = $pdo->prepare('SELECT status FROM users WHERE id = ?');
            $statusStmt->execute([$studentId]);
            $studentStatus = (string) $statusStmt->fetchColumn();
            $this->assertSame('active', $studentStatus, 'Maintenance must not be able to deactivate users.');
        } finally {
            $this->cleanupEphemeralUsers(
                $pdo,
                [$studentId, $maintId],
                [$studentEmail, $maintEmail]
            );
        }
    }

    public function testInclusiveDateToFilteringInRequestListAndReportSummary(): void
    {
        $pdo = $this->connectDatabase();

        $suffix = bin2hex(random_bytes(4));
        $studentEmail = "date-student-{$suffix}@campusfix.test";
        $studentPassword = "DateStu#{$suffix}!";
        $adminEmail = "date-admin-{$suffix}@campusfix.test";
        $adminPassword = "DateAdm#{$suffix}!";

        $studentId = $this->createEphemeralUser($pdo, "QA Date Student {$suffix}", $studentEmail, $studentPassword, 'student');
        $adminId = $this->createEphemeralUser($pdo, "QA Date Admin {$suffix}", $adminEmail, $adminPassword, 'admin');

        $createdRequestId = null;

        try {
            $categoryId = (int) $pdo->query("SELECT id FROM categories WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
            $this->assertGreaterThan(0, $categoryId);

            $requestService = new RequestService($pdo);
            $reportService = new ReportService($pdo);

            $uniqueTitle = "QA Inclusive DateTo Ticket {$suffix}";
            $uniqueLocation = "QA Date Wing {$suffix}";

            $createRes = $requestService->create(
                $studentId,
                $categoryId,
                $uniqueLocation,
                $uniqueTitle,
                'Testing inclusive date_to filtering at current server date.',
                'Medium'
            );
            $this->assertTrue($createRes['ok'], $createRes['error'] ?? 'Failed creating test ticket.');
            $createdRequestId = (int) ($createRes['id'] ?? 0);
            $requestNumber = (string) ($createRes['request_number'] ?? '');
            $this->assertGreaterThan(0, $createdRequestId);
            $this->assertNotSame('', $requestNumber);

            // Use the exact MySQL date of the created row to avoid host/container timezone drift
            $dateStmt = $pdo->prepare('SELECT DATE(created_at) FROM maintenance_requests WHERE id = ?');
            $dateStmt->execute([$createdRequestId]);
            $todayDate = (string) $dateStmt->fetchColumn();
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $todayDate);

            // 1. RequestService::list() with date_from = today AND date_to = today MUST include today's ticket
            $listResult = $requestService->list([
                'search'    => $requestNumber,
                'date_from' => $todayDate,
                'date_to'   => $todayDate,
            ], 1, 10);
            $this->assertSame(
                1,
                $listResult['pagination']['total_items'],
                "RequestService::list() with date_to={$todayDate} must inclusively include today's ticket."
            );
            $this->assertSame($createdRequestId, (int) $listResult['items'][0]['id']);

            // 2. ReportService::summary() with date_from = today AND date_to = today MUST count today's ticket
            $summary = $reportService->summary($todayDate, $todayDate);
            $this->assertGreaterThanOrEqual(
                1,
                $summary['totals']['total'],
                "ReportService::summary() with date_to={$todayDate} must include today's ticket."
            );
            $matchedLocation = false;
            foreach ($summary['top_locations'] as $locRow) {
                if ($locRow['location'] === $uniqueLocation && $locRow['total'] >= 1) {
                    $matchedLocation = true;
                    break;
                }
            }
            $this->assertTrue($matchedLocation, 'ReportService::summary() top_locations must include today\'s ticket.');

            // 3. ReportService::buildCsvRows() with date_to = today MUST include today's ticket
            $csvRows = $reportService->buildCsvRows($todayDate, $todayDate);
            $foundInCsv = false;
            foreach ($csvRows as $row) {
                if (($row[0] ?? '') === $requestNumber) {
                    $foundInCsv = true;
                    break;
                }
            }
            $this->assertTrue($foundInCsv, 'ReportService::buildCsvRows() with date_to=today must include today\'s ticket.');

            // 4. Live HTTP verification on Admin requests & CSV export with date_to=today
            $adminCookies = [];
            $this->loginForm($adminCookies, $adminEmail, $adminPassword, '/admin/dashboard.php');

            $adminReqRes = $this->httpRequest(
                'GET',
                '/admin/requests.php?search=' . rawurlencode($requestNumber)
                    . '&date_from=' . rawurlencode($todayDate)
                    . '&date_to=' . rawurlencode($todayDate),
                $adminCookies
            );
            $this->assertSame(200, $adminReqRes['status']);
            $this->assertStringContainsString($requestNumber, $adminReqRes['body']);
            $this->assertStringContainsString($uniqueTitle, $adminReqRes['body']);

            $adminCsvRes = $this->httpRequest(
                'GET',
                '/actions/export_report.php?date_from=' . rawurlencode($todayDate)
                    . '&date_to=' . rawurlencode($todayDate),
                $adminCookies
            );
            $this->assertSame(200, $adminCsvRes['status']);
            $this->assertStringContainsString($requestNumber, $adminCsvRes['body']);
        } finally {
            if ($createdRequestId !== null) {
                $delReq = $pdo->prepare('DELETE FROM maintenance_requests WHERE id = ?');
                $delReq->execute([$createdRequestId]);
            }
            $delNotifs = $pdo->prepare('DELETE FROM notifications WHERE title LIKE ? OR message LIKE ?');
            $delNotifs->execute(["%{$suffix}%", "%{$suffix}%"]);

            $this->cleanupEphemeralUsers(
                $pdo,
                [$studentId, $adminId],
                [$studentEmail, $adminEmail]
            );
        }
    }

    public function testProfileDisplayNameAndPasswordChangeEndToEnd(): void
    {
        $pdo = $this->connectDatabase();

        $suffix = bin2hex(random_bytes(4));
        $email = "profile-user-{$suffix}@campusfix.test";
        $initialPassword = "InitPass#{$suffix}!";
        $newPassword = "NewPass#{$suffix}9!";
        $initialName = "QA Profile User {$suffix}";
        $updatedName = "QA Updated Name {$suffix}";

        $userId = $this->createEphemeralUser($pdo, $initialName, $email, $initialPassword, 'student');

        try {
            // Unauthenticated GET /profile.php must redirect to login
            $guestCookies = [];
            $guestProfile = $this->httpRequest('GET', '/profile.php', $guestCookies);
            $this->assertSame(302, $guestProfile['status']);
            $this->assertStringContainsString('/auth/login.php', $guestProfile['headers']['location'] ?? '');

            // Log in as ephemeral user
            $cookies = [];
            $this->loginJson($cookies, $email, $initialPassword, '/user/dashboard.php');

            // Render /profile.php cleanly
            $profilePage = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertSame(200, $profilePage['status']);
            $this->assertNoPhpErrors($profilePage['body'], '/profile.php');
            $this->assertStringContainsString($initialName, $profilePage['body']);
            $this->assertStringContainsString($email, $profilePage['body']);
            $this->assertNavbarAccountDropdown($profilePage['body'], 'student');
            $csrf = $this->extractCsrfToken($profilePage['body']);

            // 1. Update display name
            $nameRes = $this->httpPostForm('/actions/update_profile.php', $cookies, [
                'csrf_token' => $csrf,
                'action'     => 'update_name',
                'full_name'  => $updatedName,
            ]);
            $this->assertSame(302, $nameRes['status']);
            $this->assertStringContainsString('/profile.php', $nameRes['headers']['location'] ?? '');

            $afterNamePage = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertSame(200, $afterNamePage['status']);
            $this->assertStringContainsString($updatedName, $afterNamePage['body']);
            $this->assertStringContainsString('Profile display name updated successfully.', $afterNamePage['body']);

            $dbNameStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = ?');
            $dbNameStmt->execute([$userId]);
            $this->assertSame($updatedName, (string) $dbNameStmt->fetchColumn());

            // 2. Reject wrong current password
            $csrf = $this->extractCsrfToken($afterNamePage['body']);
            $wrongCurrRes = $this->httpPostForm('/actions/update_profile.php', $cookies, [
                'csrf_token'       => $csrf,
                'action'           => 'change_password',
                'current_password' => 'WrongCurrentPass#99!',
                'new_password'     => $newPassword,
                'confirm_password' => $newPassword,
            ]);
            $this->assertSame(302, $wrongCurrRes['status']);
            $afterWrongCurr = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertStringContainsString('Current password is incorrect.', $afterWrongCurr['body']);

            // 3. Reject too-short password (< 8 chars)
            $csrf = $this->extractCsrfToken($afterWrongCurr['body']);
            $shortPassRes = $this->httpPostForm('/actions/update_profile.php', $cookies, [
                'csrf_token'       => $csrf,
                'action'           => 'change_password',
                'current_password' => $initialPassword,
                'new_password'     => 'short7!',
                'confirm_password' => 'short7!',
            ]);
            $this->assertSame(302, $shortPassRes['status']);
            $afterShortPass = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertStringContainsString('between 8 and 128 characters', $afterShortPass['body']);

            // 4. Reject mismatched confirmation password
            $csrf = $this->extractCsrfToken($afterShortPass['body']);
            $mismatchRes = $this->httpPostForm('/actions/update_profile.php', $cookies, [
                'csrf_token'       => $csrf,
                'action'           => 'change_password',
                'current_password' => $initialPassword,
                'new_password'     => $newPassword,
                'confirm_password' => $newPassword . 'Mismatch',
            ]);
            $this->assertSame(302, $mismatchRes['status']);
            $afterMismatch = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertStringContainsString('do not match', $afterMismatch['body']);

            // 5. Reject same-as-current password
            $csrf = $this->extractCsrfToken($afterMismatch['body']);
            $samePassRes = $this->httpPostForm('/actions/update_profile.php', $cookies, [
                'csrf_token'       => $csrf,
                'action'           => 'change_password',
                'current_password' => $initialPassword,
                'new_password'     => $initialPassword,
                'confirm_password' => $initialPassword,
            ]);
            $this->assertSame(302, $samePassRes['status']);
            $afterSamePass = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertStringContainsString('must be different', $afterSamePass['body']);

            // 6. Change password cleanly (rotates session ID and CSRF token)
            $oldCsrf = $this->extractCsrfToken($afterSamePass['body']);
            $changeRes = $this->httpPostForm('/actions/update_profile.php', $cookies, [
                'csrf_token'       => $oldCsrf,
                'action'           => 'change_password',
                'current_password' => $initialPassword,
                'new_password'     => $newPassword,
                'confirm_password' => $newPassword,
            ]);
            $this->assertSame(302, $changeRes['status']);
            $this->assertStringContainsString('/profile.php', $changeRes['headers']['location'] ?? '');

            $afterChange = $this->httpRequest('GET', '/profile.php', $cookies);
            $this->assertSame(200, $afterChange['status']);
            $this->assertStringContainsString('Password updated successfully.', $afterChange['body']);

            $rotatedCsrf = $this->extractCsrfToken($afterChange['body']);
            $this->assertNotSame($oldCsrf, $rotatedCsrf, 'Password change must rotate CSRF token.');

            // 7. Log out via POST + CSRF using the rotated token
            $logoutRes = $this->httpPostForm('/auth/logout.php', $cookies, [
                'csrf_token' => $rotatedCsrf,
            ]);
            $this->assertSame(302, $logoutRes['status']);

            // 8. Verify OLD password fails with 401 on JSON login
            $freshCookies = [];
            $loginPage1 = $this->httpRequest('GET', '/auth/login.php', $freshCookies);
            $this->assertSame(200, $loginPage1['status']);
            $loginCsrf1 = $this->extractCsrfToken($loginPage1['body']);

            $oldLoginRes = $this->httpPostForm(
                '/auth/login.php',
                $freshCookies,
                [
                    'csrf_token' => $loginCsrf1,
                    'email'      => $email,
                    'password'   => $initialPassword,
                ],
                [
                    'Accept: application/json',
                    'X-Requested-With: XMLHttpRequest',
                ]
            );
            $this->assertSame(401, $oldLoginRes['status'], 'Old password must fail with 401 after password change.');
            $oldDecoded = json_decode($oldLoginRes['body'], true);
            $this->assertIsArray($oldDecoded);
            $this->assertFalse((bool) ($oldDecoded['ok'] ?? true));

            // 9. Verify NEW password succeeds with 200 on JSON login
            $newLoginCsrf = is_string($oldDecoded['csrf_token'] ?? null) ? $oldDecoded['csrf_token'] : $loginCsrf1;
            $newLoginRes = $this->httpPostForm(
                '/auth/login.php',
                $freshCookies,
                [
                    'csrf_token' => $newLoginCsrf,
                    'email'      => $email,
                    'password'   => $newPassword,
                ],
                [
                    'Accept: application/json',
                    'X-Requested-With: XMLHttpRequest',
                ]
            );
            $this->assertSame(200, $newLoginRes['status'], 'New password must succeed with 200 after password change.');
            $newDecoded = json_decode($newLoginRes['body'], true);
            $this->assertIsArray($newDecoded);
            $this->assertTrue((bool) ($newDecoded['ok'] ?? false));
            $this->assertStringContainsString('/user/dashboard.php', (string) ($newDecoded['redirect'] ?? ''));
        } finally {
            $this->cleanupEphemeralUsers(
                $pdo,
                [$userId],
                [$email]
            );
        }
    }

    private function createEphemeralUser(
        PDO $pdo,
        string $fullName,
        string $email,
        string $password,
        string $role
    ): int {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, password, role, status) VALUES (?, ?, ?, ?, 'active')"
        );
        $stmt->execute([$fullName, $email, $hash, $role]);

        return (int) $pdo->lastInsertId();
    }

    private function unlinkAttachmentsForRequest(PDO $pdo, int $requestId): void
    {
        $stmt = $pdo->prepare('SELECT file_name FROM attachments WHERE request_id = ?');
        $stmt->execute([$requestId]);
        $fileNames = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $uploadRoot = defined('UPLOAD_ROOT')
            ? (string) constant('UPLOAD_ROOT')
            : dirname(__DIR__, 2) . '/storage/uploads/requests';
        $rootReal = realpath($uploadRoot);
        if ($rootReal === false) {
            return;
        }
        $prefix = rtrim($rootReal, '/\\') . DIRECTORY_SEPARATOR;

        foreach ($fileNames as $fileName) {
            if (!is_string($fileName) || $fileName === '') {
                continue;
            }
            $candidate = realpath($rootReal . DIRECTORY_SEPARATOR . basename($fileName));
            if ($candidate !== false && str_starts_with($candidate, $prefix) && is_file($candidate)) {
                @unlink($candidate);
            }
        }
    }

    /**
     * @param list<int> $userIds
     * @param list<string> $emails
     */
    private function cleanupEphemeralUsers(PDO $pdo, array $userIds, array $emails): void
    {
        if ($emails !== []) {
            $emailPlaceholders = implode(',', array_fill(0, count($emails), '?'));
            $emailHashes = array_map(
                static fn (string $email): string => hash('sha256', strtolower(trim($email))),
                $emails
            );
            $delAttempts = $pdo->prepare("DELETE FROM login_attempts WHERE email_hash IN ({$emailPlaceholders})");
            $delAttempts->execute($emailHashes);
        }

        if ($userIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '?'));

        $reqStmt = $pdo->prepare("SELECT id FROM maintenance_requests WHERE user_id IN ({$placeholders})");
        $reqStmt->execute($userIds);
        foreach ($reqStmt->fetchAll(PDO::FETCH_COLUMN) as $reqId) {
            if (is_numeric($reqId)) {
                $this->unlinkAttachmentsForRequest($pdo, (int) $reqId);
            }
        }

        $delAttByUploader = $pdo->prepare("DELETE FROM attachments WHERE uploaded_by IN ({$placeholders})");
        $delAttByUploader->execute($userIds);

        $delUpdatesByUser = $pdo->prepare("DELETE FROM maintenance_updates WHERE user_id IN ({$placeholders})");
        $delUpdatesByUser->execute($userIds);

        $delNotifsByUser = $pdo->prepare("DELETE FROM notifications WHERE user_id IN ({$placeholders})");
        $delNotifsByUser->execute($userIds);

        $delReqsByUser = $pdo->prepare("DELETE FROM maintenance_requests WHERE user_id IN ({$placeholders})");
        $delReqsByUser->execute($userIds);

        $delUsers = $pdo->prepare("DELETE FROM users WHERE id IN ({$placeholders})");
        $delUsers->execute($userIds);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function loginJson(array &$cookies, string $email, string $password, string $expectedRedirect): string
    {
        $loginPage = $this->httpRequest('GET', '/auth/login.php', $cookies);
        $this->assertSame(200, $loginPage['status']);
        $csrf = $this->extractCsrfToken($loginPage['body']);

        $res = $this->httpPostForm(
            '/auth/login.php',
            $cookies,
            [
                'csrf_token' => $csrf,
                'email'      => $email,
                'password'   => $password,
            ],
            [
                'Accept: application/json',
                'X-Requested-With: XMLHttpRequest',
            ]
        );

        $this->assertSame(200, $res['status'], "JSON login failed for {$email}: {$res['body']}");
        $decoded = json_decode($res['body'], true);
        $this->assertIsArray($decoded);
        $this->assertTrue((bool) ($decoded['ok'] ?? false), "JSON login ok=false for {$email}");
        $this->assertStringContainsString($expectedRedirect, (string) ($decoded['redirect'] ?? ''));

        return $csrf;
    }

    /**
     * @param array<string, string> $cookies
     */
    private function loginForm(array &$cookies, string $email, string $password, string $expectedRedirect): void
    {
        $loginPage = $this->httpRequest('GET', '/auth/login.php', $cookies);
        $this->assertSame(200, $loginPage['status']);
        $csrf = $this->extractCsrfToken($loginPage['body']);

        $res = $this->httpPostForm('/auth/login.php', $cookies, [
            'csrf_token' => $csrf,
            'email'      => $email,
            'password'   => $password,
        ]);

        $this->assertSame(302, $res['status'], "Form login failed for {$email}");
        $this->assertStringContainsString($expectedRedirect, $res['headers']['location'] ?? '');
    }

    private function extractCsrfToken(string $html): string
    {
        $matched = preg_match('/name=["\']csrf_token["\']\s+value=["\']([a-f0-9]+)["\']/i', $html, $matches);
        if ($matched !== 1) {
            $matched = preg_match('/value=["\']([a-f0-9]+)["\']\s+name=["\']csrf_token["\']/i', $html, $matches);
        }
        $this->assertSame(1, $matched, 'Expected CSRF token input in HTML response.');

        return $matches[1];
    }

    private function assertNavbarAccountDropdown(string $html, string $roleLabel): void
    {
        $this->assertStringContainsString(
            'id="navAccountDropdown"',
            $html,
            "Navbar Account dropdown trigger missing for {$roleLabel} role."
        );
        $this->assertStringContainsString(
            '/profile.php',
            $html,
            "Navbar Account dropdown missing /profile.php link for {$roleLabel} role."
        );
        $this->assertMatchesRegularExpression(
            '#<form[^>]+method=["\']POST["\'][^>]+action=["\'][^"\']*/auth/logout\.php["\'][^>]*>.*?name=["\']csrf_token["\'].*?</form>#is',
            $html,
            "Navbar Account dropdown missing POST+CSRF logout form for {$roleLabel} role."
        );
    }

    private function assertNoPhpErrors(string $body, string $path): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/Fatal error:|Parse error:|Warning:|Notice:|Deprecated:|Database connection failed/i',
            $body,
            "Unexpected PHP error output on {$path}"
        );
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $fields
     * @param list<string> $extraHeaders
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function httpPostForm(string $path, array &$cookies, array $fields, array $extraHeaders = []): array
    {
        $body = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
        $headers = array_merge(['Content-Type: application/x-www-form-urlencoded'], $extraHeaders);

        return $this->httpRequest('POST', $path, $cookies, $body, $headers);
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $fields
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function httpPostMultipart(
        string $path,
        array &$cookies,
        array $fields,
        string $fileField,
        string $fileName,
        string $mimeType,
        string $fileContents
    ): array {
        $boundary = '----CampusFixQABoundary' . bin2hex(random_bytes(8));
        $eol = "\r\n";
        $payload = '';

        foreach ($fields as $name => $value) {
            $payload .= "--{$boundary}{$eol}";
            $payload .= "Content-Disposition: form-data; name=\"{$name}\"{$eol}{$eol}";
            $payload .= "{$value}{$eol}";
        }

        $payload .= "--{$boundary}{$eol}";
        $payload .= "Content-Disposition: form-data; name=\"{$fileField}\"; filename=\"{$fileName}\"{$eol}";
        $payload .= "Content-Type: {$mimeType}{$eol}{$eol}";
        $payload .= $fileContents . $eol;
        $payload .= "--{$boundary}--{$eol}";

        return $this->httpRequest(
            'POST',
            $path,
            $cookies,
            $payload,
            ["Content-Type: multipart/form-data; boundary={$boundary}"]
        );
    }

    /**
     * @param array<string, string> $cookies
     * @param list<string> $extraHeaders
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function httpRequest(
        string $method,
        string $path,
        array &$cookies,
        ?string $content = null,
        array $extraHeaders = []
    ): array {
        $url = str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
            ? $path
            : $this->baseUrl . $path;

        $headerLines = $extraHeaders;
        if ($cookies !== []) {
            $pairs = [];
            foreach ($cookies as $k => $v) {
                $pairs[] = "{$k}={$v}";
            }
            $headerLines[] = 'Cookie: ' . implode('; ', $pairs);
        }

        $httpOptions = [
            'method'          => $method,
            'follow_location' => 0,
            'ignore_errors'   => true,
            'timeout'         => 15,
            'header'          => implode("\r\n", $headerLines),
        ];

        if ($content !== null) {
            $httpOptions['content'] = $content;
        }

        $context = stream_context_create(['http' => $httpOptions]);
        $stream = fopen($url, 'rb', false, $context);
        $this->assertIsResource($stream, "HTTP {$method} failed for {$url}");

        $meta = stream_get_meta_data($stream);
        $body = stream_get_contents($stream);
        fclose($stream);

        $this->assertIsString($body, "Failed reading HTTP response body for {$url}");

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
            if ($colonPos === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $colonPos)));
            $value = trim(substr($line, $colonPos + 1));

            if ($name === 'set-cookie') {
                $cookiePart = explode(';', $value, 2)[0];
                $eqPos = strpos($cookiePart, '=');
                if ($eqPos !== false) {
                    $cName = trim(substr($cookiePart, 0, $eqPos));
                    $cVal = trim(substr($cookiePart, $eqPos + 1));
                    if ($cName !== '') {
                        if ($cVal === '' || $cVal === 'deleted') {
                            unset($cookies[$cName]);
                        } else {
                            $cookies[$cName] = $cVal;
                        }
                    }
                }
            }

            $headers[$name] = $value;
        }

        return [
            'status'  => $statusCode,
            'body'    => $body,
            'headers' => $headers,
        ];
    }
}
