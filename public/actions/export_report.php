<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Services\ReportService;

requireSuperAdmin();

$dateFrom = isset($_GET['date_from']) && is_string($_GET['date_from']) && trim($_GET['date_from']) !== ''
    ? trim($_GET['date_from'])
    : null;
$dateTo = isset($_GET['date_to']) && is_string($_GET['date_to']) && trim($_GET['date_to']) !== ''
    ? trim($_GET['date_to'])
    : null;

try {
    $reportService = new ReportService($pdo);
    $rows = $reportService->buildCsvRows($dateFrom, $dateTo);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $filename = 'campusfix-report-' . date('Ymd') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');

    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new \RuntimeException('Failed to open output stream for CSV export.');
    }

    foreach ($rows as $row) {
        fputcsv($output, $row, ',', '"', '');
    }

    fclose($output);
    exit();
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/export_report');

    if (!headers_sent()) {
        $_SESSION['flash_error'] = 'Unable to export report right now. Please try again.';
        Security::safeRedirect(BASE_URL . '/admin/reports.php');
    }

    exit(1);
}
