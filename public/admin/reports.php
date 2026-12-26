<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\ReportService;

$dateFrom = isset($_GET['date_from']) && is_string($_GET['date_from']) ? trim($_GET['date_from']) : '';
$dateTo = isset($_GET['date_to']) && is_string($_GET['date_to']) ? trim($_GET['date_to']) : '';

if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) !== 1) {
    $dateFrom = '';
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) !== 1) {
    $dateTo = '';
}

$reportService = new ReportService($pdo);
$summary = $reportService->summary(
    $dateFrom !== '' ? $dateFrom : null,
    $dateTo !== '' ? $dateTo : null
);

$totals = $summary['totals'];
$byCategory = $summary['by_category'];
$topLocations = $summary['top_locations'];
$monthlyTrend = $summary['monthly_trend'];
$workerStats = $summary['worker_stats'];

$totalCount = $totals['total'];
$completionRate = $totalCount > 0 ? (int) round(($totals['completed'] / $totalCount) * 100) : 0;

$maxLocationTotal = 0;
foreach ($topLocations as $loc) {
    if ($loc['total'] > $maxLocationTotal) {
        $maxLocationTotal = $loc['total'];
    }
}

$maxMonthlyTotal = 0;
foreach ($monthlyTrend as $monthRow) {
    if ($monthRow['total'] > $maxMonthlyTotal) {
        $maxMonthlyTotal = $monthRow['total'];
    }
}

$exportParams = [];
if ($dateFrom !== '') {
    $exportParams['date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $exportParams['date_to'] = $dateTo;
}
$exportQuery = http_build_query($exportParams, '', '&', PHP_QUERY_RFC3986);
$exportUrl = '../actions/export_report.php' . ($exportQuery !== '' ? '?' . $exportQuery : '');

$buildRequestsUrl = static function (?string $status = null) use ($exportParams): string {
    $params = $exportParams;
    if ($status !== null) {
        $params['status'] = $status;
    }
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

    return 'requests.php' . ($query !== '' ? '?' . $query : '');
};

$pageTitle = 'Analytics & Reports';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-chart-column me-2 text-primary" aria-hidden="true"></i>Analytics &amp; Reports
            </h1>
            <p class="text-muted mb-0">
                Maintenance volume, category distribution, hotspot locations, 6-month trends, and worker completions.
            </p>
        </div>
        <div class="d-flex flex-wrap flex-md-nowrap flex-shrink-0 gap-2">
            <a href="<?= Security::e($exportUrl) ?>" class="btn btn-success rounded-pill px-4 shadow-sm text-nowrap">
                <i class="fa-solid fa-file-csv me-2" aria-hidden="true"></i>Export CSV
            </a>
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4 text-nowrap">
                <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Dashboard
            </a>
        </div>
    </div>

    <!-- Date Range Filter -->
    <div class="cf-glass-panel mb-4">
        <div class="p-3 p-md-4">
            <form method="GET" action="reports.php" class="row g-3 align-items-end">
                <div class="col-sm-6 col-md-4">
                    <label for="date_from" class="form-label small fw-semibold text-muted">From Date</label>
                    <input type="date" class="form-control" id="date_from" name="date_from" value="<?= Security::e($dateFrom) ?>">
                </div>
                <div class="col-sm-6 col-md-4">
                    <label for="date_to" class="form-label small fw-semibold text-muted">To Date</label>
                    <input type="date" class="form-control" id="date_to" name="date_to" value="<?= Security::e($dateTo) ?>">
                </div>
                <div class="col-md-4 d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary rounded-pill flex-grow-1 shadow-sm">
                        <i class="fa-solid fa-calendar-check me-2" aria-hidden="true"></i>Apply Date Range
                    </button>
                    <?php if ($dateFrom !== '' || $dateTo !== ''): ?>
                        <a href="reports.php" class="btn btn-outline-secondary rounded-pill">
                            <i class="fa-solid fa-rotate-left me-1" aria-hidden="true"></i>Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="row g-3 g-lg-4 mb-4">
        <div class="col-6 col-lg-3">
            <a href="<?= Security::e($buildRequestsUrl()) ?>" class="cf-kpi-card cf-kpi-total h-100">
                <div class="cf-kpi-value"><?= $totals['total'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Total Requests
                </div>
                <div class="cf-kpi-sub"><?= $completionRate ?>% completion rate</div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="<?= Security::e($buildRequestsUrl('Pending')) ?>" class="cf-kpi-card cf-kpi-pending h-100">
                <div class="cf-kpi-value"><?= $totals['pending'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Pending
                </div>
                <div class="cf-kpi-sub">Awaiting work</div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="<?= Security::e($buildRequestsUrl('In Progress')) ?>" class="cf-kpi-card cf-kpi-progress h-100">
                <div class="cf-kpi-value"><?= $totals['in_progress'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>In Progress
                </div>
                <div class="cf-kpi-sub">Active repairs</div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="<?= Security::e($buildRequestsUrl('Completed')) ?>" class="cf-kpi-card cf-kpi-completed h-100">
                <div class="cf-kpi-value"><?= $totals['completed'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Completed
                </div>
                <div class="cf-kpi-sub">Resolved tickets</div>
            </a>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Requests by Category -->
        <div class="col-lg-7">
            <div class="cf-glass-panel h-100 overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-tags"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Requests by Category</h2>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-glass-table">
                        <thead>
                            <tr>
                                <th scope="col">Category</th>
                                <th scope="col" class="text-end">Total</th>
                                <th scope="col" class="text-end">Pending</th>
                                <th scope="col" class="text-end">In Prog.</th>
                                <th scope="col" class="text-end">Done</th>
                                <th scope="col" style="min-width: 140px;">Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($byCategory === []): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">No category data available.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($byCategory as $cat): ?>
                                    <?php
                                    $pct = $totalCount > 0 ? round(($cat['total'] / $totalCount) * 100, 1) : 0.0;
                                    $pctBar = (int) min(100, round($pct));
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= Security::e($cat['category_name']) ?></td>
                                        <td class="text-end fw-bold"><?= $cat['total'] ?></td>
                                        <td class="text-end text-muted"><?= $cat['pending'] ?></td>
                                        <td class="text-end text-muted"><?= $cat['in_progress'] ?></td>
                                        <td class="text-end text-success fw-semibold"><?= $cat['completed'] ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="cf-report-bar flex-grow-1" role="progressbar" aria-valuenow="<?= $pctBar ?>" aria-valuemin="0" aria-valuemax="100">
                                                    <div class="cf-report-bar-fill" style="width: <?= $pctBar ?>%;"></div>
                                                </div>
                                                <span class="small text-muted text-nowrap" style="min-width: 42px; text-align: right;"><?= number_format($pct, 1) ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Top 10 Locations -->
        <div class="col-lg-5">
            <div class="cf-glass-panel h-100 overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-location-dot"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Top 10 Locations</h2>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-glass-table">
                        <thead>
                            <tr>
                                <th scope="col">Location</th>
                                <th scope="col" class="text-end">Total</th>
                                <th scope="col" class="text-end">Open</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($topLocations === []): ?>
                                <tr>
                                    <td colspan="3" class="text-center py-4 text-muted">No location records in selected range.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($topLocations as $loc): ?>
                                    <?php
                                    $barWidth = $maxLocationTotal > 0 ? (int) round(($loc['total'] / $maxLocationTotal) * 100) : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold mb-1"><?= Security::e($loc['location']) ?></div>
                                            <div class="cf-report-bar">
                                                <div class="cf-report-bar-fill" style="width: <?= $barWidth ?>%;"></div>
                                            </div>
                                        </td>
                                        <td class="text-end fw-bold"><?= $loc['total'] ?></td>
                                        <td class="text-end">
                                            <?php if ($loc['open_count'] > 0): ?>
                                                <span class="badge bg-warning text-dark"><?= $loc['open_count'] ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-success">0</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Monthly Trend (Last 6 Months) -->
        <div class="col-lg-6">
            <div class="cf-glass-panel h-100 overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-chart-line"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Monthly Trend (Last 6 Months)</h2>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-glass-table">
                        <thead>
                            <tr>
                                <th scope="col">Month</th>
                                <th scope="col" class="text-end">Submitted</th>
                                <th scope="col" class="text-end">Completed</th>
                                <th scope="col" style="min-width: 140px;">Volume</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monthlyTrend as $m): ?>
                                <?php
                                $monthTs = strtotime($m['month'] . '-01');
                                $monthLabel = $monthTs !== false ? date('M Y', $monthTs) : $m['month'];
                                $totalBar = $maxMonthlyTotal > 0 ? (int) round(($m['total'] / $maxMonthlyTotal) * 100) : 0;
                                $doneBar = $maxMonthlyTotal > 0 ? (int) round(($m['completed'] / $maxMonthlyTotal) * 100) : 0;
                                ?>
                                <tr>
                                    <td class="fw-semibold text-nowrap"><?= Security::e($monthLabel) ?></td>
                                    <td class="text-end fw-bold"><?= $m['total'] ?></td>
                                    <td class="text-end text-success fw-semibold"><?= $m['completed'] ?></td>
                                    <td>
                                        <div class="cf-report-bar mb-1" title="Submitted: <?= $m['total'] ?>">
                                            <div class="cf-report-bar-fill" style="width: <?= $totalBar ?>%;"></div>
                                        </div>
                                        <div class="cf-report-bar" title="Completed: <?= $m['completed'] ?>">
                                            <div class="cf-report-bar-fill cf-report-bar-fill-success" style="width: <?= $doneBar ?>%;"></div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Maintenance Worker Activity -->
        <div class="col-lg-6">
            <div class="cf-glass-panel h-100 overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-screwdriver-wrench"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Maintenance Worker Activity</h2>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-glass-table">
                        <thead>
                            <tr>
                                <th scope="col">Worker</th>
                                <th scope="col">Role</th>
                                <th scope="col" class="text-end">Completed</th>
                                <th scope="col" class="text-end">Assigned Open</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($workerStats === []): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted">No maintenance or admin staff accounts found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($workerStats as $worker): ?>
                                    <tr>
                                        <td class="fw-semibold">
                                            <a href="user_view.php?id=<?= $worker['worker_id'] ?>" class="text-decoration-none">
                                                <?= Security::e($worker['full_name']) ?>
                                            </a>
                                        </td>
                                        <td class="text-nowrap"><?= Badges::roleBadge($worker['role']) ?></td>
                                        <td class="text-end fw-bold text-success"><?= $worker['completed_count'] ?></td>
                                        <td class="text-end">
                                            <?php if ($worker['assigned_open_count'] > 0): ?>
                                                <span class="badge bg-info text-dark"><?= $worker['assigned_open_count'] ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">0</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
