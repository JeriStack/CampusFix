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
        $this->assertFalse(str_ends_with((string) BASE_URL, '/'));
    }

    public function testRequiredRuntimeAndSecurityFilesExist(): void
    {
        $expectedFiles = [
            'config/bootstrap.php',
            'config/database.php',
            'database/init.sql',
            'docker/apache/000-default.conf',
            'docker/php/uploads.ini',
            'public/index.php',
            'public/.htaccess',
            'public/assets/css/style.css',
            'public/assets/images/logo.png',
            'public/assets/images/logo-dark.png',
            'public/assets/images/logo-mark.png',
            'public/assets/images/logo-mark-dark.png',
            'public/assets/images/favicon.png',
            'public/assets/images/bg-light.jpg',
            'public/assets/images/bg-dark.jpg',
            'public/assets/uploads/.gitkeep',
            'public/assets/uploads/.htaccess',
            'src/includes/auth.php',
            'src/includes/header.php',
            'src/includes/navbar.php',
            'src/includes/footer.php',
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
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS users', $schema);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS maintenance_requests', $schema);
        $this->assertStringContainsString('UNIQUE KEY users_email_unique', $schema);
        $this->assertStringContainsString('ON DELETE CASCADE', $schema);
        $this->assertStringContainsString('ON DELETE SET NULL', $schema);
    }

    public function testRedirectPagesDoNotRenderHeaderBeforeRedirect(): void
    {
        $pagesWithEarlyRedirect = [
            'public/index.php',
            'public/auth/login.php',
            'public/user/request_view.php',
            'public/admin/request_view.php',
            'public/admin/user_view.php',
        ];

        foreach ($pagesWithEarlyRedirect as $relativePath) {
            $source = file_get_contents($this->projectRoot . '/' . $relativePath);
            $this->assertIsString($source);

            $headerIncludePos = strpos($source, "src/includes/header.php");
            $lastRedirectPos = strrpos($source, 'header(');

            $this->assertNotFalse($headerIncludePos, "{$relativePath} should include header.php");
            $this->assertNotFalse($lastRedirectPos, "{$relativePath} should contain redirect header()");
            $this->assertGreaterThan(
                $lastRedirectPos,
                $headerIncludePos,
                "{$relativePath} includes header.php before a redirect header() call"
            );
        }
    }

    public function testActionHandlersValidateStatusAndRoles(): void
    {
        $updateStatus = file_get_contents($this->projectRoot . '/public/actions/update_status.php');
        $this->assertIsString($updateStatus);
        $this->assertStringContainsString("in_array(\$status", $updateStatus);

        $register = file_get_contents($this->projectRoot . '/public/auth/register.php');
        $this->assertIsString($register);
        $this->assertStringContainsString("FILTER_VALIDATE_EMAIL", $register);
        $this->assertStringContainsString("in_array(\$role", $register);
    }
}
