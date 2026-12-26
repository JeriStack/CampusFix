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
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$today = new DateTimeImmutable('today');
$todayStr = $today->format('Y-m-d');
$last7From = $today->modify('-6 days')->format('Y-m-d');
$last30From = $today->modify('-29 days')->format('Y-m-d');
$thisMonthFrom = $today->format('Y-m-01');

$hasDateFilter = $dateFrom !== '' || $dateTo !== '';
$activePreset = 'custom';
if (!$hasDateFilter) {
    $activePreset = 'all';
} elseif ($dateFrom === $last7From && $dateTo === $todayStr) {
    $activePreset = '7d';
} elseif ($dateFrom === $last30From && $dateTo === $todayStr) {
    $activePreset = '30d';
} elseif ($dateFrom === $thisMonthFrom && $dateTo === $todayStr) {
    $activePreset = 'month';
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

$activeCategories = [];
$emptyCategories = [];
foreach ($byCategory as $catRow) {
    if ($catRow['total'] > 0) {
        $activeCategories[] = $catRow;
    } else {
        $emptyCategories[] = $catRow;
    }
}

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
    if ($monthRow['completed'] > $maxMonthlyTotal) {
        $maxMonthlyTotal = $monthRow['completed'];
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

$buildPresetUrl = static function (string $from, string $to): string {
    if ($from === '' && $to === '') {
        return 'reports.php';
    }

    return 'reports.php?' . http_build_query([
        'date_from' => $from,
        'date_to' => $to,
    ], '', '&', PHP_QUERY_RFC3986);
};

$extractInitials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    if (!is_array($parts) || $parts === []) {
        return 'U';
    }
    $initials = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        if (mb_strlen($initials) >= 2) {
            break;
        }
    }

    return $initials !== '' ? $initials : 'U';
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
                Volume trends, location hotspots, category distribution, and worker activity.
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

    <!-- Single-Line Date Filter & Quick Presets Toolbar -->
    <div class="cf-filter-bar mb-4">
        <form method="GET" action="reports.php" class="cf-report-filter-row">
            <div class="cf-report-presets" role="group" aria-label="Quick date range">
                <a href="<?= Security::e($buildPresetUrl('', '')) ?>" class="cf-report-preset-pill<?= $activePreset === 'all' ? ' is-active' : '' ?>">All Time</a>
                <a href="<?= Security::e($buildPresetUrl($last7From, $todayStr)) ?>" class="cf-report-preset-pill<?= $activePreset === '7d' ? ' is-active' : '' ?>">Last 7 Days</a>
                <a href="<?= Security::e($buildPresetUrl($last30From, $todayStr)) ?>" class="cf-report-preset-pill<?= $activePreset === '30d' ? ' is-active' : '' ?>">Last 30 Days</a>
                <a href="<?= Security::e($buildPresetUrl($thisMonthFrom, $todayStr)) ?>" class="cf-report-preset-pill<?= $activePreset === 'month' ? ' is-active' : '' ?>">This Month</a>
            </div>

            <div class="cf-report-date-controls">
                <div class="cf-filter-date-group">
                    <label for="date_from" class="cf-filter-date-label">From</label>
                    <input
                        type="date"
                        class="cf-filter-date-input"
                        id="date_from"
                        name="date_from"
                        value="<?= Security::e($dateFrom) ?>"
                        data-auto-submit
                    >
                </div>

                <div class="cf-filter-date-group">
                    <label for="date_to" class="cf-filter-date-label">To</label>
                    <input
                        type="date"
                        class="cf-filter-date-input"
                        id="date_to"
                        name="date_to"
                        value="<?= Security::e($dateTo) ?>"
                        data-auto-submit
                    >
                </div>

                <div class="cf-filter-actions">
                    <button type="submit" class="btn btn-primary cf-filter-submit" aria-label="Apply date range" title="Apply date range">
                        <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                        <span class="d-lg-none">Apply</span>
                    </button>
                    <?php if ($hasDateFilter): ?>
                        <a href="reports.php" class="cf-filter-clear" aria-label="Clear date range">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>Clear
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- 4 KPI Metric Cards -->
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

    <!-- Row 1: Visual Monthly Trend Chart + Top Locations -->
    <div class="row g-4 mb-4">
        <!-- Monthly Trend (Last 6 Months) -->
        <div class="col-lg-7">
            <section class="cf-glass-panel h-100">
                <div class="cf-glass-panel-header flex-wrap">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-chart-line"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Monthly Trend (Last 6 Months)</h2>
                    </div>
                    <div class="cf-chart-legend" aria-hidden="true">
                        <span class="cf-chart-legend-item">
                            <span class="cf-chart-dot cf-chart-dot-submitted"></span>Submitted
                        </span>
                        <span class="cf-chart-legend-item">
                            <span class="cf-chart-dot cf-chart-dot-completed"></span>Completed
                        </span>
                    </div>
                </div>

                <div class="p-3 p-md-4 flex-grow-1 d-flex flex-column justify-content-end">
                    <div class="cf-trend-chart" role="list" aria-label="Monthly submitted and completed requests">
                        <?php foreach ($monthlyTrend as $m): ?>
                            <?php
                            $monthTs = strtotime($m['month'] . '-01');
                            $monthShort = $monthTs !== false ? date('M', $monthTs) : $m['month'];
                            $monthYear = $monthTs !== false ? date('Y', $monthTs) : '';
                            $monthFull = $monthTs !== false ? date('M Y', $monthTs) : $m['month'];
                            $subHeight = $maxMonthlyTotal > 0 && $m['total'] > 0
                                ? max(10, (int) round(($m['total'] / $maxMonthlyTotal) * 100))
                                : 0;
                            $doneHeight = $maxMonthlyTotal > 0 && $m['completed'] > 0
                                ? max(10, (int) round(($m['completed'] / $maxMonthlyTotal) * 100))
                                : 0;
                            ?>
                            <div
                                class="cf-trend-col"
                                role="listitem"
                                aria-label="<?= Security::e($monthFull) ?>: <?= $m['total'] ?> submitted, <?= $m['completed'] ?> completed"
                                title="<?= Security::e($monthFull) ?> — Submitted: <?= $m['total'] ?>, Completed: <?= $m['completed'] ?>"
                            >
                                <div class="cf-trend-bars">
                                    <div class="cf-trend-bar-track">
                                        <?php if ($m['total'] > 0): ?>
                                            <span class="cf-trend-bar-val"><?= $m['total'] ?></span>
                                        <?php endif; ?>
                                        <div
                                            class="cf-trend-bar cf-trend-bar-submitted<?= $subHeight === 0 ? ' is-zero' : '' ?>"
                                            style="height: <?= $subHeight > 0 ? $subHeight . '%' : '4px' ?>;"
                                        ></div>
                                    </div>
                                    <div class="cf-trend-bar-track">
                                        <?php if ($m['completed'] > 0): ?>
                                            <span class="cf-trend-bar-val cf-trend-bar-val-done"><?= $m['completed'] ?></span>
                                        <?php endif; ?>
                                        <div
                                            class="cf-trend-bar cf-trend-bar-completed<?= $doneHeight === 0 ? ' is-zero' : '' ?>"
                                            style="height: <?= $doneHeight > 0 ? $doneHeight . '%' : '4px' ?>;"
                                        ></div>
                                    </div>
                                </div>
                                <div class="cf-trend-month">
                                    <span class="cf-trend-month-name"><?= Security::e($monthShort) ?></span>
                                    <?php if ($monthYear !== ''): ?>
                                        <span class="cf-trend-month-year"><?= Security::e($monthYear) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </div>

        <!-- Top Locations -->
        <div class="col-lg-5">
            <section class="cf-glass-panel h-100">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-location-dot"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Top Locations</h2>
                    </div>
                    <?php if ($topLocations !== []): ?>
                        <span class="cf-panel-count-pill"><?= count($topLocations) ?> <?= count($topLocations) === 1 ? 'hotspot' : 'hotspots' ?></span>
                    <?php endif; ?>
                </div>

                <div class="p-3 p-md-4 flex-grow-1 d-flex flex-column">
                    <?php if ($topLocations === []): ?>
                        <div class="cf-report-empty my-auto">
                            <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i>
                            <p class="mb-0">No location activity recorded in this date range.</p>
                        </div>
                    <?php else: ?>
                        <div class="cf-report-loc-list">
                            <?php foreach ($topLocations as $idx => $loc): ?>
                                <?php
                                $barWidth = $maxLocationTotal > 0 ? (int) round(($loc['total'] / $maxLocationTotal) * 100) : 0;
                                ?>
                                <div class="cf-report-loc-item">
                                    <div class="cf-report-loc-top">
                                        <div class="cf-report-loc-name-wrap">
                                            <span class="cf-report-rank">#<?= $idx + 1 ?></span>
                                            <span class="cf-report-loc-name" title="<?= Security::e($loc['location']) ?>"><?= Security::e($loc['location']) ?></span>
                                        </div>
                                        <div class="cf-report-loc-metrics">
                                            <span class="cf-report-loc-total" title="Total requests"><?= $loc['total'] ?></span>
                                            <?php if ($loc['open_count'] > 0): ?>
                                                <span class="cf-report-status-pill is-open"><?= $loc['open_count'] ?> open</span>
                                            <?php else: ?>
                                                <span class="cf-report-status-pill is-clear">All done</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="cf-report-bar">
                                        <div class="cf-report-bar-fill" style="width: <?= $barWidth ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>

    <!-- Row 2: Requests by Category + Maintenance Worker Activity -->
    <div class="row g-4 align-items-start">
        <!-- Requests by Category -->
        <div class="col-lg-7">
            <section class="cf-glass-panel overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-tags"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Requests by Category</h2>
                    </div>
                    <span class="cf-panel-count-pill">
                        <?= count($activeCategories) ?> active / <?= count($byCategory) ?> total
                    </span>
                </div>

                <?php if ($activeCategories === []): ?>
                    <div class="p-4">
                        <div class="cf-report-empty">
                            <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                            <p class="mb-0">No requests recorded across any category in this range.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 cf-glass-table cf-report-table">
                            <thead>
                                <tr>
                                    <th scope="col">Category</th>
                                    <th scope="col" class="text-center">Total</th>
                                    <th scope="col" class="text-center">Pending</th>
                                    <th scope="col" class="text-center">In Prog.</th>
                                    <th scope="col" class="text-center">Done</th>
                                    <th scope="col" style="min-width: 135px;">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activeCategories as $cat): ?>
                                    <?php
                                    $pct = $totalCount > 0 ? round(($cat['total'] / $totalCount) * 100, 1) : 0.0;
                                    $pctBar = (int) min(100, round($pct));
                                    ?>
                                    <tr>
                                        <td class="fw-semibold cf-col-category"><?= Security::e($cat['category_name']) ?></td>
                                        <td class="text-center fw-bold"><?= $cat['total'] ?></td>
                                        <td class="text-center <?= $cat['pending'] > 0 ? 'cf-num-pending' : 'cf-num-zero' ?>"><?= $cat['pending'] ?></td>
                                        <td class="text-center <?= $cat['in_progress'] > 0 ? 'cf-num-progress' : 'cf-num-zero' ?>"><?= $cat['in_progress'] ?></td>
                                        <td class="text-center <?= $cat['completed'] > 0 ? 'cf-num-done' : 'cf-num-zero' ?>"><?= $cat['completed'] ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="cf-report-bar flex-grow-1" role="progressbar" aria-label="<?= Security::e($cat['category_name']) ?> share: <?= number_format($pct, 1) ?>%" aria-valuenow="<?= $pctBar ?>" aria-valuemin="0" aria-valuemax="100">
                                                    <div class="cf-report-bar-fill" style="width: <?= $pctBar ?>%;"></div>
                                                </div>
                                                <span class="cf-report-pct"><?= number_format($pct, 1) ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($emptyCategories !== []): ?>
                    <details class="cf-report-empty-cats">
                        <summary class="cf-report-empty-cats-summary">
                            <span>
                                <i class="fa-solid fa-layer-group me-2" aria-hidden="true"></i>
                                <?= count($emptyCategories) ?> <?= count($emptyCategories) === 1 ? 'category' : 'categories' ?> with 0 requests
                            </span>
                            <i class="fa-solid fa-chevron-down cf-cat-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="cf-report-zero-chips">
                            <?php foreach ($emptyCategories as $emptyCat): ?>
                                <span class="cf-report-zero-chip"><?= Security::e($emptyCat['category_name']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>
            </section>
        </div>

        <!-- Maintenance Worker Activity -->
        <div class="col-lg-5">
            <section class="cf-glass-panel overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-screwdriver-wrench"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Worker Activity</h2>
                    </div>
                    <span class="cf-panel-count-pill"><?= count($workerStats) ?> staff</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-glass-table cf-report-table">
                        <thead>
                            <tr>
                                <th scope="col">Worker</th>
                                <th scope="col" class="text-center">Role</th>
                                <th scope="col" class="text-center">Done</th>
                                <th scope="col" class="text-center">Open</th>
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
                                        <td>
                                            <a href="user_view.php?id=<?= $worker['worker_id'] ?>" class="cf-worker-link">
                                                <span class="cf-worker-avatar" aria-hidden="true"><?= Security::e($extractInitials($worker['full_name'])) ?></span>
                                                <span class="fw-semibold text-truncate"><?= Security::e($worker['full_name']) ?></span>
                                            </a>
                                        </td>
                                        <td class="text-center text-nowrap"><?= Badges::roleBadge($worker['role']) ?></td>
                                        <td class="text-center <?= $worker['completed_count'] > 0 ? 'cf-num-done' : 'cf-num-zero' ?>">
                                            <?= $worker['completed_count'] ?>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($worker['assigned_open_count'] > 0): ?>
                                                <span class="cf-report-status-pill is-open"><?= $worker['assigned_open_count'] ?></span>
                                            <?php else: ?>
                                                <span class="cf-num-zero">0</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
