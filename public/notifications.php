<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/includes/auth.php';

use CampusFix\Helpers\Pagination;
use CampusFix\Helpers\Security;
use CampusFix\Services\NotificationService;

$userId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;
$userRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
    ? $_SESSION['user_role']
    : '';
$requestedPage = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;

$notificationService = new NotificationService($pdo);
$result = $notificationService->listForUser($userId, $requestedPage, 15);
$notifications = $result['items'];
$pagination = $result['pagination'];
$unreadCount = $notificationService->unreadCount($userId);

$returnUrl = BASE_URL . '/notifications.php' . ($pagination['page'] > 1 ? '?page=' . $pagination['page'] : '');
$csrfToken = Security::csrfToken();

$ticketBasePath = match ($userRole) {
    'admin'       => BASE_URL . '/admin/request_view.php?id=',
    'maintenance' => BASE_URL . '/maintenance/request_view.php?id=',
    default       => BASE_URL . '/user/request_view.php?id=',
};

$pageTitle = 'Notifications';
require_once dirname(__DIR__) . '/src/includes/header.php';
?>

<main class="container my-4 my-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h1 class="h2 fw-bold mb-0">
                    <i class="fa-solid fa-bell me-2 text-primary" aria-hidden="true"></i>Notifications
                </h1>
                <?php if ($unreadCount > 0): ?>
                    <span class="badge rounded-pill bg-danger px-3 py-2"><?= $unreadCount ?> unread</span>
                <?php else: ?>
                    <span class="badge rounded-pill bg-secondary px-3 py-2">All caught up</span>
                <?php endif; ?>
            </div>
            <p class="text-muted mb-0 mt-1">Stay updated on maintenance request submissions, assignments, and status changes.</p>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="<?= Security::e(Security::roleDashboardPath($userRole)) ?>" class="btn btn-outline-secondary rounded-pill px-3">
                <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Dashboard
            </a>
            <?php if ($unreadCount > 0): ?>
                <form method="POST" action="<?= BASE_URL ?>/actions/notification_actions.php" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                    <input type="hidden" name="action" value="mark_all_read">
                    <input type="hidden" name="return_to" value="<?= Security::e($returnUrl) ?>">
                    <button type="submit" class="btn btn-primary rounded-pill px-3 shadow-sm">
                        <i class="fa-solid fa-check-double me-1" aria-hidden="true"></i>Mark all as read
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <section class="cf-glass-panel overflow-hidden" aria-label="Notification list">
        <div class="cf-glass-panel-header">
            <div class="cf-glass-panel-title">
                <span class="cf-panel-icon" aria-hidden="true">
                    <i class="fa-solid fa-bell"></i>
                </span>
                <h2 class="cf-glass-panel-heading">Activity Feed</h2>
                <?php if ($unreadCount > 0): ?>
                    <span class="cf-unread-pill"><?= $unreadCount ?> unread</span>
                <?php endif; ?>
            </div>
            <span class="cf-panel-count-pill">
                <?= $pagination['total_items'] ?> total
            </span>
        </div>

        <?php if ($notifications === []): ?>
            <div class="text-center py-5 px-4">
                <span class="cf-dash-notif-empty-icon mx-auto mb-3" aria-hidden="true">
                    <i class="fa-regular fa-bell-slash"></i>
                </span>
                <h3 class="h5 fw-bold mb-2">No notifications yet</h3>
                <p class="text-muted mb-0">When there is activity on your maintenance requests, updates will appear here.</p>
            </div>
        <?php else: ?>
            <div class="cf-notif-feed">
                <?php foreach ($notifications as $notif): ?>
                    <?php
                    $notifId = (int) ($notif['id'] ?? 0);
                    $isRead = (int) ($notif['is_read'] ?? 0) === 1;
                    $title = (string) ($notif['title'] ?? 'Notification');
                    $message = (string) ($notif['message'] ?? '');
                    $requestId = isset($notif['request_id']) && is_numeric($notif['request_id'])
                        ? (int) $notif['request_id']
                        : 0;
                    $requestNumber = isset($notif['request_number']) && is_string($notif['request_number'])
                        ? trim($notif['request_number'])
                        : '';
                    $createdTs = strtotime((string) ($notif['created_at'] ?? ''));
                    $createdFormatted = $createdTs !== false ? date('M j, Y \a\t g:i A', $createdTs) : '—';
                    ?>
                    <article class="cf-notif-item p-3 p-md-4 <?= $isRead ? 'cf-notif-read' : 'cf-notif-unread' ?>">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                            <div class="flex-grow-1 min-w-0 cf-notif-body">
                                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <?php if (!$isRead): ?>
                                        <span class="badge bg-primary rounded-pill">New</span>
                                    <?php endif; ?>
                                    <h3 class="h6 fw-bold mb-0 text-break"><?= Security::e($title) ?></h3>
                                </div>
                                <p class="mb-2 text-break"><?= Security::e($message) ?></p>
                                <div class="small text-muted d-flex align-items-center gap-3 flex-wrap">
                                    <span>
                                        <i class="fa-regular fa-clock me-1" aria-hidden="true"></i><?= Security::e($createdFormatted) ?>
                                    </span>
                                    <?php if ($requestNumber !== ''): ?>
                                        <span class="fw-semibold">
                                            <i class="fa-solid fa-hashtag me-1" aria-hidden="true"></i><?= Security::e($requestNumber) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-2 flex-shrink-0 flex-wrap">
                                <?php if ($requestId > 0): ?>
                                    <a href="<?= Security::e($ticketBasePath . $requestId) ?>" class="cf-table-action-btn">
                                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>View Ticket
                                    </a>
                                <?php endif; ?>
                                <?php if (!$isRead && $notifId > 0): ?>
                                    <form method="POST" action="<?= BASE_URL ?>/actions/notification_actions.php" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="id" value="<?= $notifId ?>">
                                        <input type="hidden" name="return_to" value="<?= Security::e($returnUrl) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                                            <i class="fa-solid fa-check me-1" aria-hidden="true"></i>Mark read
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($pagination['total_pages'] > 1): ?>
        <nav aria-label="Notifications pagination" class="mt-4 d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <p class="small text-muted mb-0">
                Page <?= $pagination['page'] ?> of <?= $pagination['total_pages'] ?> (<?= $pagination['total_items'] ?> total notifications)
            </p>
            <ul class="pagination flex-wrap justify-content-center mb-0">
                <?php $prevDisabled = $pagination['page'] <= 1; ?>
                <li class="page-item <?= $prevDisabled ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= Security::e(Pagination::queryString($_GET, max(1, $pagination['page'] - 1))) ?>" <?= $prevDisabled ? 'tabindex="-1" aria-disabled="true"' : '' ?>>Previous</a>
                </li>

                <?php
                $startPage = max(1, $pagination['page'] - 2);
                $endPage = min($pagination['total_pages'], $pagination['page'] + 2);
                for ($p = $startPage; $p <= $endPage; $p++):
                ?>
                    <li class="page-item <?= $p === $pagination['page'] ? 'active' : '' ?>">
                        <a class="page-link" href="?<?= Security::e(Pagination::queryString($_GET, $p)) ?>" <?= $p === $pagination['page'] ? 'aria-current="page"' : '' ?>><?= $p ?></a>
                    </li>
                <?php endfor; ?>

                <?php $nextDisabled = $pagination['page'] >= $pagination['total_pages']; ?>
                <li class="page-item <?= $nextDisabled ? 'disabled' : '' ?>">
                    <a class="page-link" href="?<?= Security::e(Pagination::queryString($_GET, min($pagination['total_pages'], $pagination['page'] + 1))) ?>" <?= $nextDisabled ? 'tabindex="-1" aria-disabled="true"' : '' ?>>Next</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</main>

<?php require_once dirname(__DIR__) . '/src/includes/footer.php'; ?>
