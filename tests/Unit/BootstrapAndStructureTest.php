<?php

declare(strict_types=1);

namespace CampusFix\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BootstrapAndStructureTest extends TestCase
{
    private string $projectRoot;

    protected function setUp(): void
    {
        $this->projectRoot = dirname(__DIR__, 2);
    }

    public function testBootstrapDefinesPathConstants(): void
    {
        require_once $this->projectRoot . '/config/bootstrap.php';

        $this->assertSame(realpath($this->projectRoot), realpath((string) APP_ROOT));
        $this->assertSame(realpath($this->projectRoot . '/public'), realpath((string) PUBLIC_ROOT));
        $this->assertSame(realpath($this->projectRoot . '/storage'), realpath((string) STORAGE_ROOT));
        $this->assertSame(realpath($this->projectRoot . '/storage/uploads/requests'), realpath((string) UPLOAD_ROOT));
        $this->assertSame(realpath($this->projectRoot . '/storage/logs'), realpath((string) LOG_ROOT));
        $this->assertIsBool(constant('ALLOW_PUBLIC_REGISTRATION'));
        $this->assertGreaterThan(0, (int) constant('DAILY_REQUEST_LIMIT'));
        $this->assertFalse(str_ends_with((string) BASE_URL, '/'));
    }

    public function testRequiredRuntimeAndSecurityFilesExist(): void
    {
        $expectedFiles = [
            'config/bootstrap.php',
            'config/database.php',
            'database/init.sql',
            'database/seed.sql',
            'database/migrations/002_v2_schema.sql',
            'database/migrations/003_expand_categories.sql',
            'storage/uploads/requests/.gitkeep',
            'storage/logs/.gitkeep',
            'docker/apache/000-default.conf',
            'docker/php/uploads.ini',
            'public/index.php',
            'public/.htaccess',
            'public/assets/css/style.css',
            'public/assets/css/login-modal.css',
            'public/assets/js/theme.js',
            'public/assets/js/login-modal.js',
            'public/assets/js/register-modal.js',
            'public/assets/js/submit-request-modal.js',
            'public/assets/js/edit-request-modal.js',
            'public/assets/js/app.js',
            'public/notifications.php',
            'public/profile.php',
            'public/maintenance/dashboard.php',
            'public/maintenance/requests.php',
            'public/maintenance/request_view.php',
            'public/maintenance/history.php',
            'public/admin/categories.php',
            'public/admin/reports.php',
            'public/admin/user_view.php',
            'public/actions/attachment.php',
            'public/actions/assign_request.php',
            'public/actions/export_report.php',
            'public/actions/manage_category.php',
            'public/actions/manage_user.php',
            'public/actions/notification_actions.php',
            'public/actions/update_profile.php',
            'public/actions/update_request.php',
            'public/assets/images/logo.png',
            'public/assets/images/logo-dark.png',
            'public/assets/images/logo-mark.png',
            'public/assets/images/logo-mark-dark.png',
            'public/assets/images/favicon.png',
            'public/assets/images/bg-light.jpg',
            'public/assets/images/bg-dark.jpg',
            'public/assets/uploads/.gitkeep',
            'public/assets/uploads/.htaccess',
            'src/Helpers/AccountId.php',
            'src/includes/auth.php',
            'src/includes/header.php',
            'src/includes/navbar.php',
            'src/includes/footer.php',
            'src/includes/login_modal.php',
            'src/includes/register_modal.php',
            'src/includes/submit_request_modal.php',
        ];

        foreach ($expectedFiles as $relativePath) {
            $this->assertFileExists(
                $this->projectRoot . '/' . $relativePath,
                "Expected project file missing: {$relativePath}"
            );
        }
    }

    public function testSchemaDefinesCoreTablesAndForeignKeys(): void
    {
        $schema = file_get_contents($this->projectRoot . '/database/init.sql');
        $this->assertIsString($schema);

        foreach ([
            'users',
            'categories',
            'maintenance_requests',
            'maintenance_updates',
            'attachments',
            'notifications',
            'login_attempts',
        ] as $table) {
            $this->assertStringContainsString("CREATE TABLE IF NOT EXISTS {$table}", $schema);
        }

        $this->assertStringContainsString('UNIQUE KEY users_email_unique', $schema);
        $this->assertStringContainsString('ON DELETE RESTRICT', $schema);
        $this->assertStringContainsString('ON DELETE CASCADE', $schema);
        $this->assertStringContainsString('ON DELETE SET NULL', $schema);
    }

    public function testRedirectPagesDoNotRenderHeaderBeforeRedirect(): void
    {
        $pagesWithEarlyRedirect = [
            'public/index.php',
            'public/auth/login.php',
            'public/profile.php',
            'public/user/request_view.php',
            'public/maintenance/request_view.php',
            'public/admin/request_view.php',
            'public/admin/user_view.php',
        ];

        foreach ($pagesWithEarlyRedirect as $relativePath) {
            $source = file_get_contents($this->projectRoot . '/' . $relativePath);
            $this->assertIsString($source);

            $headerIncludePos = strpos($source, 'src/includes/header.php');
            $lastSafeRedirectPos = strrpos($source, 'Security::safeRedirect(');
            $lastHeaderRedirectPos = strrpos($source, "header('Location:");
            $lastRedirectPos = max(
                $lastSafeRedirectPos === false ? -1 : $lastSafeRedirectPos,
                $lastHeaderRedirectPos === false ? -1 : $lastHeaderRedirectPos
            );

            $this->assertNotFalse($headerIncludePos, "{$relativePath} should include header.php");
            $this->assertGreaterThan(-1, $lastRedirectPos, "{$relativePath} should contain an early redirect");
            $this->assertGreaterThan(
                $lastRedirectPos,
                $headerIncludePos,
                "{$relativePath} includes header.php before a redirect call"
            );
        }
    }

    public function testActionHandlersValidateStatusAndRoles(): void
    {
        $updateStatus = file_get_contents($this->projectRoot . '/public/actions/update_status.php');
        $this->assertIsString($updateStatus);
        $this->assertStringContainsString('requireAdmin()', $updateStatus);
        $this->assertStringContainsString('verifyCsrfToken(', $updateStatus);
        $this->assertStringContainsString('->updateStatus(', $updateStatus);

        $deleteRequest = file_get_contents($this->projectRoot . '/public/actions/delete_request.php');
        $this->assertIsString($deleteRequest);
        $this->assertStringContainsString("if (\$role === 'maintenance')", $deleteRequest);
        $this->assertStringContainsString('verifyCsrfToken(', $deleteRequest);

        $register = file_get_contents($this->projectRoot . '/public/auth/register.php');
        $this->assertIsString($register);
        $this->assertStringContainsString('Validator::email(', $register);
        $this->assertStringContainsString('Validator::password(', $register);
        $this->assertStringContainsString('Validator::inAllowlist(', $register);

        $updateProfile = file_get_contents($this->projectRoot . '/public/actions/update_profile.php');
        $this->assertIsString($updateProfile);
        $this->assertStringContainsString('verifyCsrfToken(', $updateProfile);
        $this->assertStringContainsString('->updateProfile(', $updateProfile);
        $this->assertStringContainsString('->changePassword(', $updateProfile);
    }

    public function testCategoryExpansionMigrationAndEditRequestModalStructure(): void
    {
        $migration = file_get_contents($this->projectRoot . '/database/migrations/003_expand_categories.sql');
        $this->assertIsString($migration);
        $this->assertStringContainsString('INSERT IGNORE INTO categories', $migration);
        foreach ([
            'Audio / Visual',
            'Doors, Locks & Windows',
            'Grounds & Exterior',
            'HVAC / Air Conditioning',
            'Janitorial & Sanitation',
            'Lighting',
            'Network & Wi-Fi',
            'Pest Control',
            'Safety & Security',
        ] as $newCategory) {
            $this->assertStringContainsString($newCategory, $migration);
        }

        $requestView = file_get_contents($this->projectRoot . '/public/user/request_view.php');
        $this->assertIsString($requestView);
        $this->assertStringContainsString('id="editRequestModal"', $requestView);
        $this->assertStringContainsString('data-open-edit-modal', $requestView);
        $this->assertStringNotContainsString('editRequestCollapse', $requestView);

        $editModalJs = file_get_contents($this->projectRoot . '/public/assets/js/edit-request-modal.js');
        $this->assertIsString($editModalJs);
        $this->assertStringContainsString('editRequestModal', $editModalJs);
        $this->assertStringContainsString('DataTransfer', $editModalJs);
        $this->assertStringContainsString('application/json', $editModalJs);
    }
}
