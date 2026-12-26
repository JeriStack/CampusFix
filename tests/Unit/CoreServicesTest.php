<?php

declare(strict_types=1);

namespace CampusFix\Tests\Unit;

use CampusFix\Helpers\AccountId;
use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\AttachmentService;
use CampusFix\Services\ReportService;
use CampusFix\Services\RequestService;
use PHPUnit\Framework\TestCase;

final class CoreServicesTest extends TestCase
{
    private mixed $previousHttpHost = null;
    private mixed $previousRemoteAddr = null;
    private mixed $previousXff = null;
    private string|false $previousTrustedProxies = false;
    private string|false $previousCampusIdSuffix = false;
    private mixed $previousEnvCampusIdSuffix = null;
    private bool $hadEnvCampusIdSuffix = false;
    /** @var array<string, mixed>|null */
    private ?array $previousSession = null;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
        $this->previousHttpHost = $_SERVER['HTTP_HOST'] ?? null;
        $this->previousRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $this->previousXff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
        $this->previousTrustedProxies = getenv('TRUSTED_PROXIES');
        $this->previousCampusIdSuffix = getenv('CAMPUS_ID_SUFFIX');
        $this->hadEnvCampusIdSuffix = array_key_exists('CAMPUS_ID_SUFFIX', $_ENV);
        $this->previousEnvCampusIdSuffix = $_ENV['CAMPUS_ID_SUFFIX'] ?? null;
        $this->previousSession = $_SESSION ?? null;
    }

    protected function tearDown(): void
    {
        if ($this->previousHttpHost === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->previousHttpHost;
        }

        if ($this->previousRemoteAddr === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->previousRemoteAddr;
        }

        if ($this->previousXff === null) {
            unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        } else {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $this->previousXff;
        }

        if ($this->previousTrustedProxies === false) {
            putenv('TRUSTED_PROXIES');
        } else {
            putenv('TRUSTED_PROXIES=' . $this->previousTrustedProxies);
        }

        if ($this->previousCampusIdSuffix === false) {
            putenv('CAMPUS_ID_SUFFIX');
        } else {
            putenv('CAMPUS_ID_SUFFIX=' . $this->previousCampusIdSuffix);
        }

        if ($this->hadEnvCampusIdSuffix) {
            $_ENV['CAMPUS_ID_SUFFIX'] = $this->previousEnvCampusIdSuffix;
        } else {
            unset($_ENV['CAMPUS_ID_SUFFIX']);
        }

        if ($this->previousSession === null) {
            $_SESSION = [];
        } else {
            $_SESSION = $this->previousSession;
        }
    }

    // -------------------------------------------------------------------------
    // Validator tests
    // -------------------------------------------------------------------------

    public function testValidatorEmailValidationAndNormalization(): void
    {
        $this->assertSame('student@campusfix.edu', Validator::email('  Student@CampusFix.EDU  '));
        $this->assertNull(Validator::email(''));
        $this->assertNull(Validator::email('not-an-email'));
        $this->assertNull(Validator::email("user@campusfix.edu\r\nBcc:evil@example.com"));
        $this->assertNull(Validator::email(12345));
        $this->assertNull(Validator::email(str_repeat('a', 250) . '@example.com'));
    }

    public function testValidatorPasswordLengthBounds(): void
    {
        $this->assertFalse(Validator::password(''));
        $this->assertFalse(Validator::password('1234567'));
        $this->assertTrue(Validator::password('12345678'));
        $this->assertTrue(Validator::password('StrongPass!2026'));
        $this->assertTrue(Validator::password(str_repeat('x', 128)));
        $this->assertFalse(Validator::password(str_repeat('x', 129)));
        $this->assertFalse(Validator::password('validpass', 0, 128));
        $this->assertFalse(Validator::password('validpass', 16, 8));
    }

    public function testValidatorRequiredStringBounds(): void
    {
        $this->assertSame('Room 204', Validator::requiredString('  Room 204  ', 1, 20));
        $this->assertNull(Validator::requiredString('   ', 1, 20));
        $this->assertNull(Validator::requiredString('ab', 3, 20));
        $this->assertNull(Validator::requiredString(str_repeat('a', 21), 1, 20));
        $this->assertNull(Validator::requiredString(['not', 'string'], 1, 20));
        $this->assertSame('Café', Validator::requiredString('Café', 4, 4));
    }

    public function testValidatorPositiveInt(): void
    {
        $this->assertSame(1, Validator::positiveInt(1));
        $this->assertSame(42, Validator::positiveInt('42'));
        $this->assertSame(9, Validator::positiveInt(' 9 '));
        $this->assertNull(Validator::positiveInt(0));
        $this->assertNull(Validator::positiveInt(-5));
        $this->assertNull(Validator::positiveInt('0'));
        $this->assertNull(Validator::positiveInt('-3'));
        $this->assertNull(Validator::positiveInt('12.5'));
        $this->assertNull(Validator::positiveInt('12abc'));
        $this->assertNull(Validator::positiveInt(null));
        $this->assertNull(Validator::positiveInt(true));
    }

    public function testValidatorInAllowlist(): void
    {
        $roles = ['student', 'teacher', 'staff'];
        $this->assertSame('student', Validator::inAllowlist('student', $roles));
        $this->assertSame('teacher', Validator::inAllowlist('  teacher  ', $roles));
        $this->assertNull(Validator::inAllowlist('admin', $roles));
        $this->assertNull(Validator::inAllowlist('STUDENT', $roles));
        $this->assertNull(Validator::inAllowlist(123, $roles));
    }

    public function testValidatorUploadedImageRejectsInvalidPayloads(): void
    {
        $missing = Validator::validateUploadedImage([]);
        $this->assertFalse($missing['ok']);

        $noFile = Validator::validateUploadedImage([
            'name' => '',
            'tmp_name' => '',
            'error' => \UPLOAD_ERR_NO_FILE,
        ]);
        $this->assertFalse($noFile['ok']);

        $tooBig = Validator::validateUploadedImage([
            'name' => 'photo.jpg',
            'tmp_name' => '/tmp/fake',
            'error' => \UPLOAD_ERR_INI_SIZE,
        ]);
        $this->assertFalse($tooBig['ok']);

        $notUploaded = Validator::validateUploadedImage([
            'name' => 'photo.jpg',
            'tmp_name' => __FILE__,
            'error' => \UPLOAD_ERR_OK,
        ]);
        $this->assertFalse($notUploaded['ok']);
    }

    // -------------------------------------------------------------------------
    // Pagination tests
    // -------------------------------------------------------------------------

    public function testPaginationCalculateClampingAndOffsets(): void
    {
        $empty = Pagination::calculate(0, 1, 10);
        $this->assertSame([
            'page' => 1,
            'per_page' => 10,
            'total_items' => 0,
            'total_pages' => 1,
            'offset' => 0,
        ], $empty);

        $negative = Pagination::calculate(-15, -3, 0);
        $this->assertSame([
            'page' => 1,
            'per_page' => 1,
            'total_items' => 0,
            'total_pages' => 1,
            'offset' => 0,
        ], $negative);

        $middle = Pagination::calculate(45, 3, 10);
        $this->assertSame([
            'page' => 3,
            'per_page' => 10,
            'total_items' => 45,
            'total_pages' => 5,
            'offset' => 20,
        ], $middle);

        $clampedHigh = Pagination::calculate(45, 99, 10);
        $this->assertSame(5, $clampedHigh['page']);
        $this->assertSame(40, $clampedHigh['offset']);

        $clampedLow = Pagination::calculate(45, 0, 10);
        $this->assertSame(1, $clampedLow['page']);
        $this->assertSame(0, $clampedLow['offset']);
    }

    public function testPaginationQueryStringPreservesFiltersAndReplacesPage(): void
    {
        $qs = Pagination::queryString([
            'status' => 'Pending',
            'search' => 'Room 101',
            'empty' => '',
            'null_val' => null,
            'nested' => ['ignored'],
            'page' => 1,
        ], 4);

        $this->assertSame('status=Pending&search=Room%20101&page=4', $qs);
        $this->assertSame('page=1', Pagination::queryString(['page' => 9], 0));
    }

    // -------------------------------------------------------------------------
    // Badges tests
    // -------------------------------------------------------------------------

    public function testBadgesRenderTextIconsAndEscapeUntrustedValues(): void
    {
        foreach (['Pending', 'In Progress', 'Completed'] as $status) {
            $html = Badges::statusBadge($status);
            $this->assertStringContainsString('class="badge ', $html);
            $this->assertStringContainsString('<i class="fa-solid ', $html);
            $this->assertStringContainsString($status, $html);
        }

        foreach (['Low', 'Medium', 'High', 'Urgent'] as $priority) {
            $html = Badges::priorityBadge($priority);
            $this->assertStringContainsString('<i class="fa-solid ', $html);
            $this->assertStringContainsString($priority, $html);
        }

        foreach ([
            'admin' => 'Admin',
            'maintenance' => 'Maintenance',
            'teacher' => 'Teacher',
            'staff' => 'Staff',
            'student' => 'Student',
        ] as $role => $label) {
            $html = Badges::roleBadge($role);
            $this->assertStringContainsString('<i class="fa-solid ', $html);
            $this->assertStringContainsString($label, $html);
        }

        $activeHtml = Badges::accountStatusBadge('active');
        $this->assertStringContainsString('Active', $activeHtml);
        $inactiveHtml = Badges::accountStatusBadge('inactive');
        $this->assertStringContainsString('Inactive', $inactiveHtml);

        $xssPayload = '<script>alert("xss")</script>';
        foreach ([
            Badges::statusBadge($xssPayload),
            Badges::priorityBadge($xssPayload),
            Badges::roleBadge($xssPayload),
            Badges::accountStatusBadge($xssPayload),
        ] as $rendered) {
            $this->assertStringNotContainsString('<script>', $rendered);
            $this->assertStringContainsString('&lt;script&gt;', $rendered);
        }
    }

    // -------------------------------------------------------------------------
    // RequestService transition matrix tests
    // -------------------------------------------------------------------------

    public function testRequestServiceValidAndInvalidTransitions(): void
    {
        // Valid transitions
        $this->assertTrue(RequestService::isValidTransition('Pending', 'In Progress'));
        $this->assertTrue(RequestService::isValidTransition('In Progress', 'Completed'));

        // Reject skips
        $this->assertFalse(RequestService::isValidTransition('Pending', 'Completed'));

        // Reject regressions and reopens
        $this->assertFalse(RequestService::isValidTransition('In Progress', 'Pending'));
        $this->assertFalse(RequestService::isValidTransition('Completed', 'Pending'));
        $this->assertFalse(RequestService::isValidTransition('Completed', 'In Progress'));

        // Reject same-state and unknown values
        $this->assertFalse(RequestService::isValidTransition('Pending', 'Pending'));
        $this->assertFalse(RequestService::isValidTransition('Completed', 'Completed'));
        $this->assertFalse(RequestService::isValidTransition('Unknown', 'In Progress'));
        $this->assertFalse(RequestService::isValidTransition('Pending', 'Closed'));
    }

    // -------------------------------------------------------------------------
    // Security escaping & safe redirect tests
    // -------------------------------------------------------------------------

    public function testSecurityEscapingHandlesSpecialCharsAndNull(): void
    {
        $this->assertSame('', Security::e(null));
        $this->assertSame(
            '&lt;img src=&quot;x&quot; onerror=&apos;alert(1)&apos;&gt;&amp;',
            Security::e('<img src="x" onerror=\'alert(1)\'>&')
        );
    }

    public function testSecuritySafeRedirectValidation(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost:8080';

        // Local root-relative paths are safe
        $this->assertTrue(Security::isSafeRedirect('/user/dashboard.php'));
        $this->assertTrue(Security::isSafeRedirect('/admin/request_view.php?id=12#history'));
        $this->assertSame('/admin/requests.php?status=Pending', Security::resolveSafeRedirect('/admin/requests.php?status=Pending'));

        // Same-origin absolute URLs matching host and port resolve to safe local paths
        $this->assertTrue(Security::isSafeRedirect('http://localhost:8080/auth/login.php?next=1'));
        $this->assertSame('/auth/login.php?next=1', Security::resolveSafeRedirect('http://localhost:8080/auth/login.php?next=1'));

        // Unsafe redirects must be rejected and replaced with fallback
        $unsafeTargets = [
            '',
            '   ',
            '//evil.example/phish',
            '///evil.example/phish',
            '/\\evil.example',
            'https://evil.example/dashboard',
            'http://localhost:9999/auth/login.php',
            'http://user:pass@localhost:8080/admin',
            'javascript:alert(1)',
            "/user/dashboard.php\r\nSet-Cookie: evil=1",
            'relative/path.php',
        ];

        foreach ($unsafeTargets as $target) {
            $this->assertFalse(Security::isSafeRedirect($target), "Expected unsafe redirect to be rejected: {$target}");
            $this->assertSame(
                '/fallback.php',
                Security::resolveSafeRedirect($target, '/fallback.php'),
                "Expected unsafe redirect to fall back cleanly: {$target}"
            );
        }
    }

    public function testSecurityRoleDashboardPaths(): void
    {
        $base = rtrim((string) BASE_URL, '/');
        $this->assertSame($base . '/admin/dashboard.php', Security::roleDashboardPath('admin'));
        $this->assertSame($base . '/maintenance/dashboard.php', Security::roleDashboardPath('maintenance'));
        $this->assertSame($base . '/user/dashboard.php', Security::roleDashboardPath('student'));
        $this->assertSame($base . '/user/dashboard.php', Security::roleDashboardPath('teacher'));
        $this->assertSame($base . '/user/dashboard.php', Security::roleDashboardPath('staff'));
    }

    public function testSecurityFlashOldInputStripsSensitiveKeysAndClears(): void
    {
        $_SESSION = [];

        Security::flashOldInput([
            'problem_title'    => 'Flickering hallway lights',
            'location'         => 'Science Hall 204',
            'category_id'      => 3,
            'nested_array'     => ['should', 'be', 'ignored'],
            'password'         => 'SuperSecret123!',
            'current_password' => 'OldSecret123!',
            'new_password'     => 'NewSecret123!',
            'confirm_password' => 'NewSecret123!',
            'PASSWORD_UPPER'   => 'UpperSecret!',
            'csrf_token'       => 'deadbeef1234',
            'CSRF'             => 'deadbeef5678',
            'api_token'        => 'tok_secret_value',
            'resetToken'       => 'tok_reset_value',
        ]);

        // Safe scalar fields are preserved
        $this->assertSame('Flickering hallway lights', Security::old('problem_title'));
        $this->assertSame('Science Hall 204', Security::old('location'));
        $this->assertSame('3', Security::old('category_id'));
        $this->assertSame('fallback', Security::old('nested_array', 'fallback'));
        $this->assertSame('default-val', Security::old('missing_key', 'default-val'));

        // Sensitive keys MUST NOT be stored in $_SESSION['flash_old'] or returned by old()
        $flashOld = $_SESSION['flash_old'] ?? [];
        $this->assertIsArray($flashOld);
        foreach ([
            'password',
            'current_password',
            'new_password',
            'confirm_password',
            'PASSWORD_UPPER',
            'csrf_token',
            'CSRF',
            'api_token',
            'resetToken',
        ] as $sensitiveKey) {
            $this->assertArrayNotHasKey($sensitiveKey, $flashOld, "Sensitive key '{$sensitiveKey}' must be stripped.");
            $this->assertSame('', Security::old($sensitiveKey));
        }

        // clearOldInput removes the flash bag completely
        Security::clearOldInput();
        $this->assertArrayNotHasKey('flash_old', $_SESSION);
        $this->assertSame('', Security::old('problem_title'));
        $this->assertSame('Default Title', Security::old('problem_title', 'Default Title'));
    }

    public function testSecurityClientIpIgnoresSpoofedForwardedHeaderByDefault(): void
    {
        putenv('TRUSTED_PROXIES');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.42';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.99, 10.0.0.1';

        $this->assertSame(
            '198.51.100.42',
            Security::clientIp(),
            'Spoofed X-Forwarded-For must NOT override REMOTE_ADDR when no trusted proxies are configured.'
        );

        // Even when TRUSTED_PROXIES is set to a different proxy, spoofed XFF is still ignored
        putenv('TRUSTED_PROXIES=10.10.10.10');
        $this->assertSame('198.51.100.42', Security::clientIp());

        // When REMOTE_ADDR matches an explicit trusted proxy, the rightmost untrusted hop is honored
        putenv('TRUSTED_PROXIES=198.51.100.42,10.0.0.1');
        $this->assertSame('203.0.113.99', Security::clientIp());

        // Invalid REMOTE_ADDR falls back safely to 0.0.0.0
        putenv('TRUSTED_PROXIES');
        $_SERVER['REMOTE_ADDR'] = 'not-an-ip';
        $this->assertSame('0.0.0.0', Security::clientIp());
    }

    public function testSecuritySanitizeHeaderFilenameStripsInjectionChars(): void
    {
        $this->assertSame('photo.png', Security::sanitizeHeaderFilename('photo.png'));
        $this->assertSame(
            'evil.pngSet-Cookie__a_1',
            Security::sanitizeHeaderFilename("../../evil.png\"\r\nSet-Cookie: a=1")
        );
        $this->assertStringNotContainsString("\r", Security::sanitizeHeaderFilename("a\r\nb.jpg"));
        $this->assertStringNotContainsString("\n", Security::sanitizeHeaderFilename("a\r\nb.jpg"));
        $this->assertStringNotContainsString('"', Security::sanitizeHeaderFilename('a"b.jpg'));
        $this->assertSame('attachment', Security::sanitizeHeaderFilename('....'));
    }

    // -------------------------------------------------------------------------
    // ReportService CSV formula neutralization unit check
    // -------------------------------------------------------------------------

    public function testReportServiceSanitizesCsvFormulaCells(): void
    {
        $this->assertSame('', ReportService::sanitizeCsvCell(null));
        $this->assertSame('', ReportService::sanitizeCsvCell(''));
        $this->assertSame('Room 101', ReportService::sanitizeCsvCell('Room 101'));
        $this->assertSame("'=cmd|' /C calc'!A0", ReportService::sanitizeCsvCell("=cmd|' /C calc'!A0"));
        $this->assertSame("'+SUM(A1:A2)", ReportService::sanitizeCsvCell('+SUM(A1:A2)'));
        $this->assertSame("'-2+3", ReportService::sanitizeCsvCell('-2+3'));
        $this->assertSame("'@SUM(1,2)", ReportService::sanitizeCsvCell('@SUM(1,2)'));
        $this->assertSame("'\t=1+1", ReportService::sanitizeCsvCell("\t=1+1"));
        $this->assertSame("'\r=1+1", ReportService::sanitizeCsvCell("\r=1+1"));
        $this->assertSame("'\n=1+1", ReportService::sanitizeCsvCell("\n=1+1"));
        $this->assertSame("'  =HYPERLINK()", ReportService::sanitizeCsvCell('  =HYPERLINK()'));
    }

    public function testAttachmentServiceResolveSafePathRejectsTraversalPayloads(): void
    {
        $pdoStub = $this->createStub(\PDO::class);
        $service = new AttachmentService($pdoStub, dirname(__DIR__, 2) . '/storage/uploads/requests');

        foreach ([
            '',
            '.',
            '..',
            '../.env',
            '..\\..\\config\\database.php',
            'subdir/photo.png',
            'subdir\\photo.png',
            "photo.png\0.jpg",
            'nonexistent-file-that-does-not-exist.png',
        ] as $unsafeName) {
            $this->assertNull(
                $service->resolveSafePath($unsafeName),
                "Expected resolveSafePath() to reject: {$unsafeName}"
            );
        }
    }

    // -------------------------------------------------------------------------
    // AttachmentService::normalizeUploadedFiles() tests
    // -------------------------------------------------------------------------

    public function testAttachmentServiceNormalizeUploadedFilesHandlesMultiLegacyAndErrors(): void
    {
        $this->assertSame(2, AttachmentService::MAX_FILES_PER_REQUEST);
        $this->assertSame(2, RequestService::MAX_ATTACHMENTS);

        // Null and empty inputs
        $this->assertSame([], AttachmentService::normalizeUploadedFiles(null, null));
        $this->assertSame([], AttachmentService::normalizeUploadedFiles([], []));

        // Empty slot (UPLOAD_ERR_NO_FILE) is skipped in both multi and legacy shapes
        $emptyMulti = [
            'name'     => [''],
            'type'     => [''],
            'tmp_name' => [''],
            'error'    => [\UPLOAD_ERR_NO_FILE],
            'size'     => [0],
        ];
        $emptySingle = [
            'name'     => '',
            'type'     => '',
            'tmp_name' => '',
            'error'    => \UPLOAD_ERR_NO_FILE,
            'size'     => 0,
        ];
        $this->assertSame([], AttachmentService::normalizeUploadedFiles($emptyMulti, $emptySingle));

        // Multi-file payload with 2 valid files, 1 empty slot, and 1 real error (UPLOAD_ERR_INI_SIZE)
        $multiPayload = [
            'name'     => ['photo1.png', '', 'oversized.jpg', 'photo2.webp'],
            'type'     => ['image/png', '', 'image/jpeg', 'image/webp'],
            'tmp_name' => ['/tmp/p1', '', '', '/tmp/p2'],
            'error'    => [\UPLOAD_ERR_OK, (string) \UPLOAD_ERR_NO_FILE, \UPLOAD_ERR_INI_SIZE, '0'],
            'size'     => [1024, 0, 0, 2048],
        ];
        $normalizedMulti = AttachmentService::normalizeUploadedFiles($multiPayload);
        $this->assertCount(3, $normalizedMulti);
        $this->assertSame('photo1.png', $normalizedMulti[0]['name']);
        $this->assertSame(\UPLOAD_ERR_OK, $normalizedMulti[0]['error']);
        $this->assertSame('oversized.jpg', $normalizedMulti[1]['name']);
        $this->assertSame(\UPLOAD_ERR_INI_SIZE, $normalizedMulti[1]['error']);
        $this->assertSame('photo2.webp', $normalizedMulti[2]['name']);
        $this->assertSame(\UPLOAD_ERR_OK, $normalizedMulti[2]['error']);

        // Legacy single-file payload combined with multi-file payload
        $legacySingle = [
            'name'     => 'legacy.jpg',
            'type'     => 'image/jpeg',
            'tmp_name' => '/tmp/legacy',
            'error'    => \UPLOAD_ERR_OK,
            'size'     => 512,
        ];
        $combined = AttachmentService::normalizeUploadedFiles(
            [
                'name'     => ['first.png'],
                'type'     => ['image/png'],
                'tmp_name' => ['/tmp/first'],
                'error'    => [\UPLOAD_ERR_OK],
                'size'     => [256],
            ],
            $legacySingle
        );
        $this->assertCount(2, $combined);
        $this->assertSame('first.png', $combined[0]['name']);
        $this->assertSame('legacy.jpg', $combined[1]['name']);
    }

    // -------------------------------------------------------------------------
    // AccountId institutional formatter tests
    // -------------------------------------------------------------------------

    public function testAccountIdFormatMatchesInstitutionalPattern(): void
    {
        putenv('CAMPUS_ID_SUFFIX');
        unset($_ENV['CAMPUS_ID_SUFFIX']);

        $pattern = '/^C\d{2}-\d{2}-\d{5}-[A-Z]{3}\d{3}$/';

        $cases = [
            ['id' => 1, 'role' => 'admin', 'created_at' => '2026-01-15 08:30:00', 'expected' => 'C26-01-00001-MAN121'],
            ['id' => 2, 'role' => 'maintenance', 'created_at' => '2025-07-01 12:00:00', 'expected' => 'C25-02-00002-MAN121'],
            ['id' => 42, 'role' => 'staff', 'created_at' => '2024-03-12 09:15:00', 'expected' => 'C24-03-00042-MAN121'],
            ['id' => 7, 'role' => 'teacher', 'created_at' => '2026-06-01 14:45:00', 'expected' => 'C26-04-00007-MAN121'],
            ['id' => 3, 'role' => 'student', 'created_at' => '2026-12-26 10:00:00', 'expected' => 'C26-05-00003-MAN121'],
        ];

        foreach ($cases as $case) {
            $formatted = AccountId::format($case['id'], $case['role'], $case['created_at']);
            $this->assertMatchesRegularExpression($pattern, $formatted);
            $this->assertSame($case['expected'], $formatted);
        }

        // Unknown role and negative ID clamp safely to '00' and '00000'
        $unknownRole = AccountId::format(-5, 'guest', '2026-12-26 10:00:00');
        $this->assertMatchesRegularExpression($pattern, $unknownRole);
        $this->assertSame('C26-00-00000-MAN121', $unknownRole);

        // Case-insensitive role normalization and null timestamp fallback to current 2-digit year
        $nullTimestamp = AccountId::format(9, '  STUDENT ', null);
        $this->assertMatchesRegularExpression($pattern, $nullTimestamp);
        $this->assertSame('C' . date('y') . '-05-00009-MAN121', $nullTimestamp);

        // Valid CAMPUS_ID_SUFFIX override (trimmed and uppercased)
        putenv('CAMPUS_ID_SUFFIX= ceb204 ');
        $overridden = AccountId::format(3, 'student', '2026-12-26 10:00:00');
        $this->assertMatchesRegularExpression($pattern, $overridden);
        $this->assertSame('C26-05-00003-CEB204', $overridden);

        // Invalid CAMPUS_ID_SUFFIX values fall back to DEFAULT_SUFFIX ('MAN121')
        foreach (['INVALID', 'AB123', 'ABCD12', '123ABC', 'MAN-121', ''] as $invalidSuffix) {
            putenv('CAMPUS_ID_SUFFIX=' . $invalidSuffix);
            $fallback = AccountId::format(3, 'student', '2026-12-26 10:00:00');
            $this->assertMatchesRegularExpression($pattern, $fallback);
            $this->assertSame('C26-05-00003-MAN121', $fallback);
        }
    }
}
