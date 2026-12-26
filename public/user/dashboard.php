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
            <div class="card shadow-sm border-0 bg-primary text-white h-100">
                <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-center">
                    <div class="display-5 fw-bold mb-1"><?= $stats['total'] ?></div>
                    <div class="small text-uppercase fw-semibold opacity-75">Total Submitted</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 bg-warning text-dark h-100">
                <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-center">
                    <div class="display-5 fw-bold mb-1"><?= $stats['pending'] ?></div>
                    <div class="small text-uppercase fw-semibold opacity-75">Pending</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 bg-info text-dark h-100">
                <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-center">
                    <div class="display-5 fw-bold mb-1"><?= $stats['in_progress'] ?></div>
                    <div class="small text-uppercase fw-semibold opacity-75">In Progress</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm border-0 bg-success text-white h-100">
                <div class="card-body p-3 p-md-4 text-center d-flex flex-column justify-content-center">
                    <div class="display-5 fw-bold mb-1"><?= $stats['completed'] ?></div>
                    <div class="small text-uppercase fw-semibold opacity-75">Completed</div>
                </div>
            </div>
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
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="py-3 ps-3">Request #</th>
                                <th class="py-3">Problem</th>
                                <th class="py-3">Category</th>
                                <th class="py-3">Location</th>
                                <th class="py-3">Priority</th>
                                <th class="py-3">Status</th>
                                <th class="py-3">Submitted</th>
                                <th class="py-3 pe-3 text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($recentRequests === []): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 px-3 text-muted">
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
                                    $categoryName = (string) ($req['category_name'] ?? 'Uncategorized');
                                    $location = (string) ($req['location'] ?? '');
                                    $priority = (string) ($req['priority'] ?? 'Medium');
                                    $status = (string) ($req['status'] ?? 'Pending');
                                    $createdTs = strtotime((string) ($req['created_at'] ?? ''));
                                    $createdFormatted = $createdTs !== false ? date('M j, Y', $createdTs) : '—';
                                    ?>
                                    <tr>
                                        <td class="ps-3 text-nowrap">
                                            <a href="request_view.php?id=<?= $reqId ?>" class="fw-semibold text-decoration-none">
                                                <?= Security::e($reqNumber) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="fw-medium"><?= Security::e($title) ?></span>
                                        </td>
                                        <td class="text-nowrap"><?= Security::e($categoryName) ?></td>
                                        <td><?= Security::e($location) ?></td>
                                        <td class="text-nowrap"><?= Badges::priorityBadge($priority) ?></td>
                                        <td class="text-nowrap"><?= Badges::statusBadge($status) ?></td>
                                        <td class="text-nowrap text-muted small"><?= Security::e($createdFormatted) ?></td>
                                        <td class="pe-3 text-end text-nowrap">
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
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header d-flex justify-content-between align-items-center py-3 px-4">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="h5 fw-bold mb-0">
                            <i class="fa-solid fa-bell me-2 text-primary" aria-hidden="true"></i>Recent Notifications
                        </h2>
                        <?php if ($unreadCount > 0): ?>
                            <span class="badge rounded-pill bg-danger"><?= $unreadCount ?> unread</span>
                        <?php endif; ?>
                    </div>
                    <a href="../notifications.php" class="small fw-semibold text-decoration-none">
                        View All <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </div>
                <div class="card-body p-0">
                    <?php if ($recentNotifications === []): ?>
                        <div class="text-center py-4 px-3 text-muted">
                            <i class="fa-regular fa-bell-slash fs-3 mb-2 d-block" aria-hidden="true"></i>
                            <p class="mb-0 small">No notifications yet. Updates on your tickets will show up here.</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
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
                                ?>
                                <div class="list-group-item cf-notif-item px-4 py-3 <?= $isRead ? 'cf-notif-read opacity-75' : 'cf-notif-unread border-start border-4 border-primary' ?>">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="d-flex align-items-center gap-2 mb-1">
                                                <?php if (!$isRead): ?>
                                                    <span class="badge bg-primary rounded-pill">New</span>
                                                <?php endif; ?>
                                                <span class="fw-semibold small"><?= Security::e($notifTitle) ?></span>
                                            </div>
                                            <p class="small text-muted mb-1"><?= Security::e($notifMessage) ?></p>
                                            <span class="small text-muted">
                                                <i class="fa-regular fa-clock me-1" aria-hidden="true"></i><?= Security::e($notifDate) ?>
                                            </span>
                                        </div>
                                        <?php if ($notifReqId > 0): ?>
                                            <a href="request_view.php?id=<?= $notifReqId ?>" class="btn btn-sm btn-outline-primary rounded-pill flex-shrink-0">Open</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-bolt me-2 text-primary" aria-hidden="true"></i>Quick Actions
                    </h2>
                </div>
                <div class="card-body p-4 d-flex flex-column gap-3">
                    <a href="submit_request.php" class="btn btn-primary rounded-pill py-2 shadow-sm" data-open-submit-modal>
                        <i class="fa-solid fa-wrench me-2" aria-hidden="true"></i>Submit Maintenance Request
                    </a>
                    <a href="my_requests.php" class="btn btn-outline-primary rounded-pill py-2">
                        <i class="fa-solid fa-magnifying-glass me-2" aria-hidden="true"></i>Filter &amp; Track My Requests
                    </a>
                    <a href="../notifications.php" class="btn btn-outline-secondary rounded-pill py-2">
                        <i class="fa-solid fa-bell me-2" aria-hidden="true"></i>Notifications Center
                    </a>
                    <div class="small text-muted mt-auto pt-2 border-top d-flex align-items-start gap-2" style="border-color: var(--campus-border) !important;">
                        <i class="fa-solid fa-circle-info text-primary mt-1 flex-shrink-0" aria-hidden="true"></i>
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
