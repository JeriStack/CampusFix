<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireReporter();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\NotificationService;
use CampusFix\Services\RequestService;

$userId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;
$fullName = isset($_SESSION['full_name']) && is_string($_SESSION['full_name']) && trim($_SESSION['full_name']) !== ''
    ? $_SESSION['full_name']
    : 'Reporter';

$requestService = new RequestService($pdo);
$stats = $requestService->getStats($userId);
$recentResult = $requestService->list(['user_id' => $userId, 'sort' => 'newest'], 1, 5);
$recentRequests = $recentResult['items'];

$notificationService = new NotificationService($pdo);
$notifResult = $notificationService->listForUser($userId, 1, 3);
$recentNotifications = $notifResult['items'];
$unreadCount = $notificationService->unreadCount($userId);

$dailyLimit = defined('DAILY_REQUEST_LIMIT') ? (int) DAILY_REQUEST_LIMIT : 5;

$pageTitle = 'Dashboard';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container my-4 my-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Welcome, <?= Security::e($fullName) ?>!</h1>
            <p class="text-muted mb-0">Track your campus maintenance requests and stay up to date on resolution progress.</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="my_requests.php" class="btn btn-outline-primary rounded-pill px-4">
                <i class="fa-solid fa-list-check me-2" aria-hidden="true"></i>My Requests
            </a>
            <a href="submit_request.php" class="btn btn-primary rounded-pill px-4 shadow-sm" data-open-submit-modal>
                <i class="fa-solid fa-plus me-2" aria-hidden="true"></i>New Request
            </a>
        </div>
    </div>

    <!-- Metric Cards -->
    <section aria-label="Request summary metrics" class="row g-3 g-md-4 mb-4">
        <div class="col-6 col-lg-3">
            <a href="my_requests.php" class="cf-kpi-card cf-kpi-total h-100">
                <div class="cf-kpi-value"><?= $stats['total'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Total Submitted
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="my_requests.php?status=Pending" class="cf-kpi-card cf-kpi-pending h-100">
                <div class="cf-kpi-value"><?= $stats['pending'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Pending
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="my_requests.php?status=In+Progress" class="cf-kpi-card cf-kpi-progress h-100">
                <div class="cf-kpi-value"><?= $stats['in_progress'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>In Progress
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="my_requests.php?status=Completed" class="cf-kpi-card cf-kpi-completed h-100">
                <div class="cf-kpi-value"><?= $stats['completed'] ?></div>
                <div class="cf-kpi-label">
                    <span class="cf-kpi-dot" aria-hidden="true"></span>Completed
                </div>
            </a>
        </div>
    </section>

    <!-- Recent Requests -->
    <section aria-label="Recent maintenance requests" class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h4 fw-bold mb-0">Recent Requests</h2>
            <a href="my_requests.php" class="text-decoration-none fw-semibold">
                View All <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        <div class="card shadow-sm border-0 overflow-hidden">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-table-centered">
                        <thead class="table-light">
                            <tr>
                                <th class="py-3">Request #</th>
                                <th class="py-3">Priority</th>
                                <th class="py-3">Status</th>
                                <th class="py-3">Submitted</th>
                                <th class="py-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($recentRequests === []): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5 px-3 text-muted">
                                        <i class="fa-regular fa-folder-open fs-2 mb-2 d-block" aria-hidden="true"></i>
                                        <p class="mb-3">You have not submitted any maintenance requests yet.</p>
                                        <a href="submit_request.php" class="btn btn-primary btn-sm rounded-pill px-4" data-open-submit-modal>
                                            <i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Submit Your First Request
                                        </a>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentRequests as $req): ?>
                                    <?php
                                    $reqId = (int) ($req['id'] ?? 0);
                                    $reqNumber = (string) ($req['request_number'] ?? ('#' . $reqId));
                                    $title = (string) ($req['problem_title'] ?? '');
                                    $priority = (string) ($req['priority'] ?? 'Medium');
                                    $status = (string) ($req['status'] ?? 'Pending');
                                    $createdTs = strtotime((string) ($req['created_at'] ?? ''));
                                    $createdFormatted = $createdTs !== false ? date('M j, Y', $createdTs) : '—';
                                    ?>
                                    <tr>
                                        <td class="text-nowrap">
                                            <a href="request_view.php?id=<?= $reqId ?>" class="fw-semibold text-decoration-none" title="<?= Security::e($title) ?>">
                                                <?= Security::e($reqNumber) ?>
                                            </a>
                                        </td>
                                        <td class="text-nowrap"><?= Badges::priorityBadge($priority) ?></td>
                                        <td class="text-nowrap"><?= Badges::statusBadge($status) ?></td>
                                        <td class="text-nowrap text-muted small"><?= Security::e($createdFormatted) ?></td>
                                        <td class="text-nowrap">
                                            <a href="request_view.php?id=<?= $reqId ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">View</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <!-- Notifications Preview & Quick Actions -->
    <section aria-label="Notifications and quick actions" class="row g-4">
        <div class="col-lg-8">
            <div class="cf-glass-panel h-100">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-bell"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Recent Notifications</h2>
                        <?php if ($unreadCount > 0): ?>
                            <span class="cf-unread-pill"><?= $unreadCount ?> unread</span>
                        <?php endif; ?>
                    </div>
                    <a href="../notifications.php" class="cf-glass-panel-link">
                        View all <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="cf-dash-notif-body-wrap">
                    <?php if ($recentNotifications === []): ?>
                        <div class="cf-dash-notif-empty">
                            <span class="cf-dash-notif-empty-icon" aria-hidden="true">
                                <i class="fa-regular fa-bell-slash"></i>
                            </span>
                            <p class="cf-dash-notif-empty-title mb-1">No notifications yet</p>
                            <p class="mb-0 small text-muted">Updates on your maintenance tickets will appear here.</p>
                        </div>
                    <?php else: ?>
                        <div class="cf-dash-notif-list">
                            <?php foreach ($recentNotifications as $notif): ?>
                                <?php
                                $isRead = (int) ($notif['is_read'] ?? 0) === 1;
                                $notifTitle = (string) ($notif['title'] ?? 'Notification');
                                $notifMessage = (string) ($notif['message'] ?? '');
                                $notifReqId = isset($notif['request_id']) && is_numeric($notif['request_id'])
                                    ? (int) $notif['request_id']
                                    : 0;
                                $notifTs = strtotime((string) ($notif['created_at'] ?? ''));
                                $notifDate = $notifTs !== false ? date('M j, g:i A', $notifTs) : '—';

                                $notifGlyphClass = 'cf-notif-glyph-default';
                                $notifGlyphIcon = 'fa-bell';
                                if (stripos($notifTitle, 'completed') !== false) {
                                    $notifGlyphClass = 'cf-notif-glyph-completed';
                                    $notifGlyphIcon = 'fa-circle-check';
                                } elseif (stripos($notifTitle, 'in progress') !== false) {
                                    $notifGlyphClass = 'cf-notif-glyph-progress';
                                    $notifGlyphIcon = 'fa-wrench';
                                }
                                ?>
                                <div class="cf-dash-notif<?= !$isRead ? ' is-unread' : '' ?>">
                                    <span class="cf-notif-glyph <?= $notifGlyphClass ?>" aria-hidden="true">
                                        <i class="fa-solid <?= $notifGlyphIcon ?>"></i>
                                    </span>
                                    <div class="cf-dash-notif-content">
                                        <div class="cf-dash-notif-head">
                                            <span class="cf-dash-notif-title"><?= Security::e($notifTitle) ?></span>
                                            <?php if (!$isRead): ?>
                                                <span class="cf-notif-dot" aria-hidden="true"></span>
                                                <span class="visually-hidden">Unread notification</span>
                                            <?php endif; ?>
                                            <span class="cf-dash-notif-time">
                                                <i class="fa-regular fa-clock me-1" aria-hidden="true"></i><?= Security::e($notifDate) ?>
                                            </span>
                                        </div>
                                        <?php if ($notifMessage !== ''): ?>
                                            <p class="cf-dash-notif-msg"><?= Security::e($notifMessage) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($notifReqId > 0): ?>
                                        <a href="request_view.php?id=<?= $notifReqId ?>" class="cf-notif-open">
                                            Open
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="cf-glass-panel h-100">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-bolt"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Quick Actions</h2>
                    </div>
                </div>
                <div class="cf-quick-actions-body">
                    <a href="submit_request.php" class="cf-quick-action cf-quick-action-primary" data-open-submit-modal>
                        <span class="cf-quick-action-icon" aria-hidden="true">
                            <i class="fa-solid fa-wrench"></i>
                        </span>
                        <span class="cf-quick-action-label">New Maintenance Request</span>
                        <i class="fa-solid fa-chevron-right cf-quick-action-chevron" aria-hidden="true"></i>
                    </a>
                    <a href="my_requests.php" class="cf-quick-action">
                        <span class="cf-quick-action-icon" aria-hidden="true">
                            <i class="fa-solid fa-list-check"></i>
                        </span>
                        <span class="cf-quick-action-label">My Requests</span>
                        <i class="fa-solid fa-chevron-right cf-quick-action-chevron" aria-hidden="true"></i>
                    </a>
                    <a href="../notifications.php" class="cf-quick-action">
                        <span class="cf-quick-action-icon" aria-hidden="true">
                            <i class="fa-solid fa-bell"></i>
                        </span>
                        <span class="cf-quick-action-label">Notifications</span>
                        <?php if ($unreadCount > 0): ?>
                            <span class="cf-unread-pill"><?= $unreadCount ?><span class="visually-hidden"> unread</span></span>
                        <?php endif; ?>
                        <i class="fa-solid fa-chevron-right cf-quick-action-chevron" aria-hidden="true"></i>
                    </a>
                    <div class="cf-quick-tip mt-auto">
                        <i class="fa-solid fa-circle-info cf-quick-tip-icon" aria-hidden="true"></i>
                        <p class="mb-0" style="text-align: justify;">
                            You can submit up to <strong><?= $dailyLimit ?></strong> maintenance requests per day and edit or withdraw any request while it is still <strong>Pending</strong>.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
