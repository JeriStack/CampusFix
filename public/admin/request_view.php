<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\AttachmentService;
use CampusFix\Services\RequestService;

$rawId = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';
$id = ctype_digit($rawId) ? (int) $rawId : 0;

if ($id <= 0) {
    $_SESSION['flash_error'] = 'Invalid maintenance request ID.';
    Security::safeRedirect(BASE_URL . '/admin/requests.php');
}

$requestService = new RequestService($pdo);
$request = $requestService->findById($id);

if ($request === null) {
    $_SESSION['flash_error'] = 'Maintenance request not found.';
    Security::safeRedirect(BASE_URL . '/admin/requests.php');
}

$attachmentService = new AttachmentService($pdo);
$attachments = $attachmentService->listForRequest($id);
$history = $requestService->getHistory($id, true);

$workerStmt = $pdo->query(
    "SELECT id, full_name, role
     FROM users
     WHERE status = 'active' AND role IN ('maintenance', 'admin')
     ORDER BY FIELD(role, 'maintenance', 'admin'), full_name ASC"
);
/** @var list<array<string, mixed>> $activeWorkers */
$activeWorkers = $workerStmt !== false ? $workerStmt->fetchAll(PDO::FETCH_ASSOC) : [];

$requestNumber = (string) ($request['request_number'] ?? '');
$problemTitle = (string) ($request['problem_title'] ?? '');
$categoryName = (string) ($request['category_name'] ?? '');
$location = (string) ($request['location'] ?? '');
$description = (string) ($request['description'] ?? '');
$priority = (string) ($request['priority'] ?? 'Medium');
$status = (string) ($request['status'] ?? 'Pending');
$assignedTo = isset($request['assigned_to']) && is_numeric($request['assigned_to']) ? (int) $request['assigned_to'] : null;
$assigneeName = isset($request['assignee_name']) && is_string($request['assignee_name']) ? trim($request['assignee_name']) : '';
$completerName = isset($request['completer_name']) && is_string($request['completer_name']) ? trim($request['completer_name']) : '';
$reporterId = (int) ($request['user_id'] ?? 0);
$reporterName = (string) ($request['reporter_name'] ?? '');
$reporterEmail = (string) ($request['reporter_email'] ?? '');
$reporterRole = (string) ($request['reporter_role'] ?? 'student');
$relatedOpenCount = (int) ($request['related_open_count'] ?? 0);

$createdTs = strtotime((string) ($request['created_at'] ?? ''));
$createdFormatted = $createdTs !== false ? date('F j, Y, g:i a', $createdTs) : '—';

$updatedTs = strtotime((string) ($request['updated_at'] ?? ''));
$updatedFormatted = $updatedTs !== false ? date('F j, Y, g:i a', $updatedTs) : '—';

$completedAtRaw = isset($request['completed_at']) && is_string($request['completed_at']) ? $request['completed_at'] : '';
$completedTs = $completedAtRaw !== '' ? strtotime($completedAtRaw) : false;
$completedFormatted = $completedTs !== false ? date('F j, Y, g:i a', $completedTs) : '';

$formatTimelineTime = static function (?string $raw): string {
    if ($raw === null || $raw === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts !== false ? date('M j, Y · g:i A', $ts) : '—';
};

$getInitials = static function (string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    if (is_array($parts)) {
        foreach ($parts as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }
    }

    return mb_substr($initials !== '' ? $initials : 'U', 0, 2);
};

$timelineStatusClass = static function (string $statusValue): string {
    return match ($statusValue) {
        'Completed' => 'cf-timeline-completed',
        'In Progress' => 'cf-timeline-progress',
        'Pending' => 'cf-timeline-pending',
        default => '',
    };
};

$reporterInitials = $getInitials($reporterName);
$assigneeInitials = $assigneeName !== '' ? $getInitials($assigneeName) : '';

$csrfToken = Security::csrfToken();
$isCompleted = $status === 'Completed';

$pageTitle = 'Request ' . $requestNumber;
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3 mb-4">
        <div>
            <nav aria-label="Breadcrumb">
                <ol class="breadcrumb small mb-2">
                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="requests.php">All Requests</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?= Security::e($requestNumber) ?></li>
                </ol>
            </nav>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h1 class="h3 fw-bold mb-0 text-break"><?= Security::e($problemTitle) ?></h1>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <span class="badge bg-dark-subtle text-body font-monospace px-3 py-2"><?= Security::e($requestNumber) ?></span>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary cf-copy-btn rounded-pill"
                    data-copy-text="<?= Security::e($requestNumber) ?>"
                    aria-label="Copy ticket reference <?= Security::e($requestNumber) ?>"
                    title="Copy ticket reference"
                >
                    <i class="fa-regular fa-copy me-1" aria-hidden="true"></i>
                    <span data-copy-label>Copy</span>
                </button>
                <?= Badges::statusBadge($status) ?>
                <?= Badges::priorityBadge($priority) ?>
                <?php if ($relatedOpenCount > 0): ?>
                    <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                        <i class="fa-solid fa-layer-group me-1" aria-hidden="true"></i>+<?= $relatedOpenCount ?> related open
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <a href="requests.php" class="btn btn-outline-secondary rounded-pill px-4 flex-shrink-0">
            <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back to Requests
        </a>
    </div>

    <div class="row g-4">
        <!-- Main Column: Details + Attachments + Timeline -->
        <div class="col-lg-8">
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-file-lines"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Request Details</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <div class="cf-meta-grid">
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-solid fa-tag" aria-hidden="true"></i>Category</span>
                            <span class="cf-meta-value"><?= Security::e($categoryName) ?></span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-solid fa-location-dot" aria-hidden="true"></i>Location</span>
                            <span class="cf-meta-value"><?= Security::e($location) ?></span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-solid fa-user-gear" aria-hidden="true"></i>Assigned Technician</span>
                            <span class="cf-meta-value">
                                <?php if ($assigneeName !== ''): ?>
                                    <?= Security::e($assigneeName) ?>
                                <?php else: ?>
                                    <span class="cf-meta-sub fst-italic">Unassigned</span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i>Submitted</span>
                            <span class="cf-meta-value"><?= Security::e($createdFormatted) ?></span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-regular fa-clock" aria-hidden="true"></i>Last Updated</span>
                            <span class="cf-meta-value"><?= Security::e($updatedFormatted) ?></span>
                        </div>
                        <?php if ($completedFormatted !== ''): ?>
                            <div class="cf-meta-item cf-meta-completed">
                                <span class="cf-meta-label"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Completed</span>
                                <span class="cf-meta-value">
                                    <?= Security::e($completedFormatted) ?>
                                    <?php if ($completerName !== ''): ?>
                                        <span class="cf-meta-sub d-block">by <?= Security::e($completerName) ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-4">
                        <div class="cf-section-label">
                            <i class="fa-solid fa-align-left" aria-hidden="true"></i>Description
                        </div>
                        <div class="cf-description-box">
                            <?= nl2br(Security::e($description)) ?>
                        </div>
                    </div>

                    <div>
                        <div class="cf-section-label">
                            <i class="fa-solid fa-paperclip" aria-hidden="true"></i>Attachments (<?= count($attachments) ?>)
                        </div>
                        <?php if ($attachments === []): ?>
                            <p class="text-muted small mb-0">No attachments uploaded for this request.</p>
                        <?php else: ?>
                            <div class="row g-3">
                                <?php foreach ($attachments as $att): ?>
                                    <?php
                                    $attId = (int) ($att['id'] ?? 0);
                                    $attName = (string) ($att['original_name'] ?? 'Attachment');
                                    $attSize = (int) ($att['file_size'] ?? 0);
                                    $attSizeKb = $attSize > 0 ? number_format($attSize / 1024, 1) . ' KB' : '';
                                    $attUrl = BASE_URL . '/actions/attachment.php?id=' . $attId;
                                    ?>
                                    <div class="col-sm-6">
                                        <div class="border rounded-3 p-2 h-100 d-flex flex-column justify-content-between gap-2" style="background-color: var(--campus-surface-subtle); border-color: var(--campus-border) !important;">
                                            <a href="<?= Security::e($attUrl) ?>" target="_blank" rel="noopener" class="d-block text-center">
                                                <img
                                                    src="<?= Security::e($attUrl) ?>"
                                                    alt="<?= Security::e($attName) ?>"
                                                    class="img-fluid rounded-2 cf-image-preview"
                                                    loading="lazy"
                                                >
                                            </a>
                                            <div class="d-flex justify-content-between align-items-center gap-2 px-1 small text-muted">
                                                <span class="text-truncate min-w-0" title="<?= Security::e($attName) ?>"><?= Security::e($attName) ?></span>
                                                <?php if ($attSizeKb !== ''): ?>
                                                    <span class="flex-shrink-0"><?= Security::e($attSizeKb) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Maintenance Updates Timeline (includes internal notes) -->
            <section class="cf-glass-panel">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-timeline"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Maintenance Timeline</h2>
                    </div>
                    <span class="cf-panel-count-pill"><?= count($history) ?> entr<?= count($history) === 1 ? 'y' : 'ies' ?></span>
                </div>
                <div class="p-3 p-sm-4">
                    <?php if ($history === []): ?>
                        <p class="text-muted small mb-0">No status history recorded yet.</p>
                    <?php else: ?>
                        <div class="cf-timeline">
                            <?php foreach ($history as $entry): ?>
                                <?php
                                $actorName = (string) ($entry['actor_name'] ?? 'System');
                                $actorRole = (string) ($entry['actor_role'] ?? '');
                                $oldStatus = isset($entry['old_status']) && is_string($entry['old_status']) && $entry['old_status'] !== ''
                                    ? $entry['old_status']
                                    : null;
                                $newStatus = (string) ($entry['new_status'] ?? '');
                                $notes = isset($entry['notes']) && is_string($entry['notes']) ? trim($entry['notes']) : '';
                                $isInternal = (int) ($entry['is_internal'] ?? 0) === 1;
                                $entryTime = $formatTimelineTime(isset($entry['created_at']) && is_string($entry['created_at']) ? $entry['created_at'] : null);
                                $itemClasses = trim('cf-timeline-item ' . $timelineStatusClass($newStatus) . ($isInternal ? ' cf-timeline-item-internal' : ''));
                                ?>
                                <div class="<?= Security::e($itemClasses) ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-semibold small"><?= Security::e($actorName) ?></span>
                                            <?php if ($actorRole !== ''): ?>
                                                <?= Badges::roleBadge($actorRole) ?>
                                            <?php endif; ?>
                                            <?php if ($isInternal): ?>
                                                <span class="badge bg-warning">
                                                    <i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Internal Note
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="cf-timeline-time"><?= Security::e($entryTime) ?></span>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2 <?= $notes !== '' ? 'mb-2' : '' ?>">
                                        <?php if ($oldStatus !== null && $oldStatus !== $newStatus): ?>
                                            <?= Badges::statusBadge($oldStatus) ?>
                                            <i class="fa-solid fa-arrow-right cf-timeline-arrow" aria-hidden="true"></i>
                                            <?= Badges::statusBadge($newStatus) ?>
                                        <?php elseif ($oldStatus === null && $newStatus !== ''): ?>
                                            <?= Badges::statusBadge($newStatus) ?>
                                        <?php else: ?>
                                            <?php if ($newStatus !== ''): ?>
                                                <?= Badges::statusBadge($newStatus) ?>
                                            <?php endif; ?>
                                            <span class="badge bg-secondary">
                                                <i class="fa-solid fa-note-sticky me-1" aria-hidden="true"></i>Note
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($notes !== ''): ?>
                                        <p class="cf-timeline-note"><?= nl2br(Security::e($notes)) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4 cf-request-sidebar">
            <!-- Assign Worker Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-user-gear"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Assign Worker</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <div class="mb-3">
                        <span class="cf-sidebar-meta-label mb-2">Current Assignee</span>
                        <?php if ($assignedTo !== null && $assigneeName !== ''): ?>
                            <div class="cf-sidebar-assignee-row">
                                <span class="cf-sidebar-avatar cf-sidebar-avatar-sm" aria-hidden="true"><?= Security::e($assigneeInitials) ?></span>
                                <div class="fw-semibold small text-break min-w-0"><?= Security::e($assigneeName) ?></div>
                            </div>
                        <?php else: ?>
                            <span class="badge bg-secondary">
                                <i class="fa-solid fa-user-slash me-1" aria-hidden="true"></i>Unassigned
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isCompleted): ?>
                        <p class="text-muted small mb-0">
                            <i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Locked on completed tickets.
                        </p>
                    <?php else: ?>
                        <form method="POST" action="../actions/assign_request.php">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $id ?>">
                            <div class="mb-3">
                                <label for="assigned_to" class="form-label cf-sidebar-meta-label mb-1">Reassign Technician</label>
                                <select class="form-select" id="assigned_to" name="assigned_to">
                                    <option value="">Unassigned</option>
                                    <?php foreach ($activeWorkers as $worker): ?>
                                        <?php
                                        $workerId = (int) ($worker['id'] ?? 0);
                                        $workerName = (string) ($worker['full_name'] ?? '');
                                        $workerRole = (string) ($worker['role'] ?? '');
                                        ?>
                                        <option value="<?= $workerId ?>" <?= $assignedTo === $workerId ? 'selected' : '' ?>>
                                            <?= Security::e($workerName) ?> (<?= Security::e(ucfirst($workerRole)) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-outline-primary rounded-pill w-100">
                                <i class="fa-solid fa-user-check me-2" aria-hidden="true"></i>Save Assignment
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Update Status & Remarks Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-sliders"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Status &amp; Remarks</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <form method="POST" action="../actions/update_status.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $id ?>">

                        <?php if ($isCompleted): ?>
                            <div class="cf-status-locked mb-3" role="status">
                                <span class="cf-status-locked-icon" aria-hidden="true">
                                    <i class="fa-solid fa-circle-check"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="cf-status-locked-title">Completed &amp; Locked</div>
                                    <p class="cf-status-locked-meta">
                                        <?php if ($completedFormatted !== ''): ?>
                                            <?= Security::e($completedFormatted) ?><?php if ($completerName !== ''): ?> by <strong><?= Security::e($completerName) ?></strong><?php endif; ?>.
                                        <?php else: ?>
                                            Locked · Cannot be reopened.
                                        <?php endif; ?>
                                        Follow-up remarks remain enabled.
                                    </p>
                                </div>
                            </div>
                            <input type="hidden" name="status" value="Completed">
                        <?php else: ?>
                            <div class="mb-3">
                                <label for="status" class="form-label cf-sidebar-meta-label mb-1">Next Action / Status</label>
                                <select class="form-select" id="status" name="status" required>
                                    <?php if ($status === 'Pending'): ?>
                                        <option value="In Progress">Start Work &rarr; In Progress</option>
                                        <option value="Pending">Keep Pending (Add Note Only)</option>
                                    <?php elseif ($status === 'In Progress'): ?>
                                        <option value="Completed">Mark Completed</option>
                                        <option value="In Progress">Keep In Progress (Add Progress Note)</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="notes" class="form-label cf-sidebar-meta-label mb-1">
                                Remarks <?= $isCompleted ? '<span class="text-danger">*</span>' : '' ?>
                            </label>
                            <textarea
                                class="form-control"
                                id="notes"
                                name="notes"
                                rows="3"
                                maxlength="5000"
                                placeholder="Add work notes, inspection findings, or resolution details..."
                                <?= $isCompleted ? 'required' : '' ?>
                            ></textarea>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" value="1" id="is_internal" name="is_internal">
                            <label class="form-check-label small text-muted" for="is_internal">
                                Internal note — hidden from reporter
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary rounded-pill w-100 py-2 shadow-sm">
                            <i class="fa-solid fa-floppy-disk me-2" aria-hidden="true"></i><?= $isCompleted ? 'Add Remark' : 'Save Update' ?>
                        </button>
                    </form>
                </div>
            </section>

            <!-- Reporter Info Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-user"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Reporter Information</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="cf-sidebar-avatar" aria-hidden="true"><?= Security::e($reporterInitials) ?></div>
                        <div class="min-w-0">
                            <div class="fw-bold text-break"><?= Security::e($reporterName) ?></div>
                            <div class="mt-1"><?= Badges::roleBadge($reporterRole) ?></div>
                        </div>
                    </div>
                    <div class="cf-sidebar-divider" role="separator"></div>
                    <div class="<?= $reporterId > 0 ? 'mb-3' : 'mb-0' ?>">
                        <?php if ($reporterEmail !== ''): ?>
                            <a href="mailto:<?= Security::e($reporterEmail) ?>" class="cf-sidebar-email-link">
                                <i class="fa-solid fa-envelope text-primary" aria-hidden="true"></i>
                                <span><?= Security::e($reporterEmail) ?></span>
                            </a>
                        <?php else: ?>
                            <span class="small text-muted">
                                <i class="fa-solid fa-envelope me-2" aria-hidden="true"></i>No email available
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($reporterId > 0): ?>
                        <a href="user_view.php?id=<?= $reporterId ?>" class="cf-table-action-btn w-100">
                            <i class="fa-solid fa-id-card" aria-hidden="true"></i>View Profile
                        </a>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Danger Zone (Admin Only) -->
            <section class="cf-glass-panel cf-glass-panel-danger">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Danger Zone</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <p class="text-muted small mb-3">
                        Permanently deletes this ticket, its timeline history, and all uploaded attachments.
                    </p>
                    <form
                        method="POST"
                        action="../actions/delete_request.php"
                        data-confirm="Are you sure you want to permanently delete request <?= Security::e($requestNumber) ?>? This action cannot be undone."
                    >
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button type="submit" class="btn btn-outline-danger rounded-pill w-100">
                            <i class="fa-solid fa-trash-can me-2" aria-hidden="true"></i>Delete Request
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
