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
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= Security::e($exportUrl) ?>" class="btn btn-success rounded-pill px-4 shadow-sm">
                <i class="fa-solid fa-file-csv me-2" aria-hidden="true"></i>Export CSV
            </a>
            <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4">
                <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Dashboard
            </a>
        </div>
    </div>

    <!-- Date Range Filter -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3 p-md-4">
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
                    <button type="submit" class="btn btn-primary flex-grow-1 shadow-sm">
                        <i class="fa-solid fa-calendar-check me-2" aria-hidden="true"></i>Apply Date Range
                    </button>
                    <?php if ($dateFrom !== '' || $dateTo !== ''): ?>
                        <a href="reports.php" class="btn btn-outline-secondary">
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
            <div class="card bg-primary text-white text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">Total Requests</div>
                <div class="display-5 fw-bold mb-1"><?= $totals['total'] ?></div>
                <div class="small opacity-75"><?= $completionRate ?>% completion rate</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-warning text-dark text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">Pending</div>
                <div class="display-5 fw-bold mb-1"><?= $totals['pending'] ?></div>
                <div class="small opacity-75">Awaiting work</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-info text-dark text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">In Progress</div>
                <div class="display-5 fw-bold mb-1"><?= $totals['in_progress'] ?></div>
                <div class="small opacity-75">Active repairs</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card bg-success text-white text-center h-100 p-3 p-md-4 border-0 rounded-4 shadow-sm">
                <div class="small text-uppercase fw-semibold opacity-75 mb-1">Completed</div>
                <div class="display-5 fw-bold mb-1"><?= $totals['completed'] ?></div>
                <div class="small opacity-75">Resolved tickets</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Requests by Category -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-tags me-2 text-primary" aria-hidden="true"></i>Requests by Category
                    </h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Category</th>
                                    <th class="py-3 text-end">Total</th>
                                    <th class="py-3 text-end">Pending</th>
                                    <th class="py-3 text-end">In Prog.</th>
                                    <th class="py-3 text-end">Done</th>
                                    <th class="pe-4 py-3" style="min-width: 140px;">Share</th>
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
                                            <td class="ps-4 fw-semibold"><?= Security::e($cat['category_name']) ?></td>
                                            <td class="text-end fw-bold"><?= $cat['total'] ?></td>
                                            <td class="text-end text-muted"><?= $cat['pending'] ?></td>
                                            <td class="text-end text-muted"><?= $cat['in_progress'] ?></td>
                                            <td class="text-end text-success fw-semibold"><?= $cat['completed'] ?></td>
                                            <td class="pe-4">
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
        </div>

        <!-- Top 10 Locations -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-location-dot me-2 text-primary" aria-hidden="true"></i>Top 10 Locations
                    </h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Location</th>
                                    <th class="py-3 text-end">Total</th>
                                    <th class="pe-4 py-3 text-end">Open</th>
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
                                            <td class="ps-4">
                                                <div class="fw-semibold mb-1"><?= Security::e($loc['location']) ?></div>
                                                <div class="cf-report-bar">
                                                    <div class="cf-report-bar-fill" style="width: <?= $barWidth ?>%;"></div>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold"><?= $loc['total'] ?></td>
                                            <td class="pe-4 text-end">
                                                <?php if ($loc['open_count'] > 0): ?>
                                                    <span class="badge bg-warning text-dark rounded-pill"><?= $loc['open_count'] ?></span>
                                                <?php else: ?>
                                                    <span class="badge bg-success-subtle text-success-emphasis rounded-pill">0</span>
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
    </div>

    <div class="row g-4">
        <!-- Monthly Trend (Last 6 Months) -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-chart-line me-2 text-primary" aria-hidden="true"></i>Monthly Trend (Last 6 Months)
                    </h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Month</th>
                                    <th class="py-3 text-end">Submitted</th>
                                    <th class="py-3 text-end">Completed</th>
                                    <th class="pe-4 py-3" style="min-width: 140px;">Volume</th>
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
                                        <td class="ps-4 fw-semibold text-nowrap"><?= Security::e($monthLabel) ?></td>
                                        <td class="text-end fw-bold"><?= $m['total'] ?></td>
                                        <td class="text-end text-success fw-semibold"><?= $m['completed'] ?></td>
                                        <td class="pe-4">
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
        </div>

        <!-- Maintenance Worker Activity -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-screwdriver-wrench me-2 text-primary" aria-hidden="true"></i>Maintenance Worker Activity
                    </h2>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Worker</th>
                                    <th class="py-3">Role</th>
                                    <th class="py-3 text-end">Completed</th>
                                    <th class="pe-4 py-3 text-end">Assigned Open</th>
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
                                            <td class="ps-4 fw-semibold">
                                                <a href="user_view.php?id=<?= $worker['worker_id'] ?>" class="text-decoration-none">
                                                    <?= Security::e($worker['full_name']) ?>
                                                </a>
                                            </td>
                                            <td><?= Badges::roleBadge($worker['role']) ?></td>
                                            <td class="text-end fw-bold text-success"><?= $worker['completed_count'] ?></td>
                                            <td class="pe-4 text-end">
                                                <?php if ($worker['assigned_open_count'] > 0): ?>
                                                    <span class="badge bg-info text-dark rounded-pill"><?= $worker['assigned_open_count'] ?></span>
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
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
