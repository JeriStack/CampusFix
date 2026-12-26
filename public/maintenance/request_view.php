<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireMaintenance();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\AttachmentService;
use CampusFix\Services\RequestService;

$rawId = $_GET['id'] ?? null;
$requestId = is_scalar($rawId) && ctype_digit((string) $rawId) ? (int) $rawId : 0;

if ($requestId <= 0) {
    $_SESSION['flash_error'] = 'Invalid maintenance request ID.';
    Security::safeRedirect(BASE_URL . '/maintenance/requests.php');
}

$requestService = new RequestService($pdo);
$request = $requestService->findById($requestId);

if ($request === null) {
    $_SESSION['flash_error'] = 'Maintenance request not found.';
    Security::safeRedirect(BASE_URL . '/maintenance/requests.php');
}

$attachmentService = new AttachmentService($pdo);
$attachments = $attachmentService->listForRequest($requestId);
$history = $requestService->getHistory($requestId, true);

$currentUserId = (int) ($_SESSION['user_id'] ?? 0);
$currentUserRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role']) ? $_SESSION['user_role'] : '';

$requestNumber = (string) ($request['request_number'] ?? '');
$problemTitle = (string) ($request['problem_title'] ?? '');
$location = (string) ($request['location'] ?? '');
$categoryName = (string) ($request['category_name'] ?? '');
$priority = (string) ($request['priority'] ?? 'Medium');
$status = (string) ($request['status'] ?? 'Pending');
$description = (string) ($request['description'] ?? '');
$relatedOpenCount = (int) ($request['related_open_count'] ?? 0);

$assignedTo = isset($request['assigned_to']) && is_numeric($request['assigned_to'])
    ? (int) $request['assigned_to']
    : null;
$assigneeName = isset($request['assignee_name']) && is_string($request['assignee_name'])
    ? $request['assignee_name']
    : '';
$completerName = isset($request['completer_name']) && is_string($request['completer_name'])
    ? $request['completer_name']
    : '';

$reporterName = (string) ($request['reporter_name'] ?? 'Unknown');
$reporterRole = (string) ($request['reporter_role'] ?? 'student');
$reporterEmail = (string) ($request['reporter_email'] ?? '');

$formatDateTime = static function (?string $raw): string {
    if ($raw === null || $raw === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts !== false ? date('M d, Y, g:i A', $ts) : '—';
};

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

$formatFileSize = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }

    return $bytes . ' B';
};

$createdAtLabel = $formatDateTime(isset($request['created_at']) && is_string($request['created_at']) ? $request['created_at'] : null);
$updatedAtLabel = $formatDateTime(isset($request['updated_at']) && is_string($request['updated_at']) ? $request['updated_at'] : null);
$completedAtLabel = $formatDateTime(isset($request['completed_at']) && is_string($request['completed_at']) ? $request['completed_at'] : null);

$isCompleted = ($status === 'Completed');
$csrfToken = Security::csrfToken();

$pageTitle = $requestNumber !== '' ? ($requestNumber . ' — Manage Request') : 'Manage Request';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4">
    <!-- Top Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <span class="badge bg-primary-subtle text-primary-emphasis font-monospace fs-6 px-3 py-2">
                    <?= Security::e($requestNumber) ?>
                </span>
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
                <?= Badges::priorityBadge($priority) ?>
                <?= Badges::statusBadge($status) ?>
                <?php if ($relatedOpenCount > 0): ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                        <i class="fa-solid fa-link me-1" aria-hidden="true"></i>+<?= $relatedOpenCount ?> related open
                    </span>
                <?php endif; ?>
            </div>
            <h1 class="h3 fw-bold mb-1 text-break"><?= Security::e($problemTitle) ?></h1>
            <p class="text-muted small mb-0">
                <i class="fa-solid fa-location-dot me-1 text-primary" aria-hidden="true"></i><?= Security::e($location) ?>
                <span class="mx-2">&bull;</span>
                <i class="fa-solid fa-tag me-1 text-primary" aria-hidden="true"></i><?= Security::e($categoryName) ?>
            </p>
        </div>
        <a href="requests.php" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Back to Queue
        </a>
    </div>

    <div class="row g-4">
        <!-- Main Column: Details & Timeline -->
        <div class="col-lg-8">
            <!-- Request Details Card -->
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
                            <span class="cf-meta-label"><i class="fa-solid fa-location-dot" aria-hidden="true"></i>Location</span>
                            <span class="cf-meta-value"><?= Security::e($location) ?></span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-solid fa-tag" aria-hidden="true"></i>Category</span>
                            <span class="cf-meta-value"><?= Security::e($categoryName) ?></span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i>Submitted</span>
                            <span class="cf-meta-value"><?= Security::e($createdAtLabel) ?></span>
                        </div>
                        <div class="cf-meta-item">
                            <span class="cf-meta-label"><i class="fa-regular fa-clock" aria-hidden="true"></i>Last Updated</span>
                            <span class="cf-meta-value"><?= Security::e($updatedAtLabel) ?></span>
                        </div>
                        <div class="cf-meta-item <?= $isCompleted ? 'cf-meta-completed' : '' ?>">
                            <span class="cf-meta-label"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Completed</span>
                            <span class="cf-meta-value">
                                <?php if ($isCompleted): ?>
                                    <?= Security::e($completedAtLabel) ?>
                                    <?php if ($completerName !== ''): ?>
                                        <span class="cf-meta-sub d-block">by <?= Security::e($completerName) ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="cf-meta-sub fst-italic">Not yet completed</span>
                                <?php endif; ?>
                            </span>
                        </div>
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
                            <p class="text-muted small mb-0">No attachments were uploaded with this request.</p>
                        <?php else: ?>
                            <div class="row g-3">
                                <?php foreach ($attachments as $att): ?>
                                    <?php
                                    $attId = (int) ($att['id'] ?? 0);
                                    $attName = (string) ($att['original_name'] ?? 'attachment');
                                    $attMime = (string) ($att['mime_type'] ?? '');
                                    $attSize = (int) ($att['file_size'] ?? 0);
                                    $attUrl = BASE_URL . '/actions/attachment.php?id=' . $attId;
                                    $isImage = str_starts_with($attMime, 'image/');
                                    ?>
                                    <div class="col-sm-6">
                                        <div class="p-3 rounded-3 border h-100 d-flex flex-column justify-content-between" style="background-color: var(--campus-surface-subtle);">
                                            <?php if ($isImage): ?>
                                                <a href="<?= Security::e($attUrl) ?>" target="_blank" rel="noopener" class="d-block text-center mb-2">
                                                    <img
                                                        src="<?= Security::e($attUrl) ?>"
                                                        alt="<?= Security::e($attName) ?>"
                                                        class="img-fluid rounded-2 border"
                                                        style="max-height: 240px; object-fit: contain;"
                                                    >
                                                </a>
                                            <?php endif; ?>
                                            <div class="d-flex justify-content-between align-items-center gap-2 pt-2 border-top">
                                                <div class="small text-truncate min-w-0" title="<?= Security::e($attName) ?>">
                                                    <i class="fa-solid fa-paperclip me-1 text-primary" aria-hidden="true"></i>
                                                    <?= Security::e($attName) ?>
                                                    <span class="text-muted ms-1">(<?= Security::e($formatFileSize($attSize)) ?>)</span>
                                                </div>
                                                <a href="<?= Security::e($attUrl) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary flex-shrink-0">
                                                    Open
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Chronological Maintenance History Timeline -->
            <section class="cf-glass-panel">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-timeline"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Maintenance History Timeline</h2>
                    </div>
                    <span class="cf-panel-count-pill">
                        <?= count($history) ?> entr<?= count($history) === 1 ? 'y' : 'ies' ?>
                    </span>
                </div>
                <div class="p-3 p-sm-4">
                    <?php if ($history === []): ?>
                        <p class="text-muted small mb-0">No history entries recorded for this request yet.</p>
                    <?php else: ?>
                        <div class="cf-timeline">
                            <?php foreach ($history as $entry): ?>
                                <?php
                                $actorName = (string) ($entry['actor_name'] ?? 'System');
                                $actorRole = (string) ($entry['actor_role'] ?? 'staff');
                                $oldStatus = isset($entry['old_status']) && is_string($entry['old_status']) && $entry['old_status'] !== ''
                                    ? $entry['old_status']
                                    : null;
                                $newStatus = (string) ($entry['new_status'] ?? '');
                                $notes = isset($entry['notes']) && is_string($entry['notes']) ? trim($entry['notes']) : '';
                                $isInternal = ((int) ($entry['is_internal'] ?? 0)) === 1;
                                $entryTime = $formatTimelineTime(isset($entry['created_at']) && is_string($entry['created_at']) ? $entry['created_at'] : null);
                                $itemClasses = trim('cf-timeline-item ' . $timelineStatusClass($newStatus) . ($isInternal ? ' cf-timeline-item-internal' : ''));
                                ?>
                                <div class="<?= Security::e($itemClasses) ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-semibold small"><?= Security::e($actorName) ?></span>
                                            <?= Badges::roleBadge($actorRole) ?>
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
            <!-- Assignment Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-user-gear"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Assignment</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <div class="mb-3">
                        <span class="cf-sidebar-meta-label mb-2">Current Assignee</span>
                        <?php if ($assignedTo !== null && $assigneeName !== ''): ?>
                            <div class="cf-sidebar-assignee-row">
                                <span class="cf-sidebar-avatar cf-sidebar-avatar-sm" aria-hidden="true"><?= Security::e($assigneeInitials) ?></span>
                                <div class="min-w-0">
                                    <div class="fw-semibold small text-break"><?= Security::e($assigneeName) ?></div>
                                    <?php if ($assignedTo === $currentUserId): ?>
                                        <span class="badge bg-primary mt-1">Assigned to you</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <span class="badge bg-secondary">
                                <i class="fa-solid fa-user-slash me-1" aria-hidden="true"></i>Unassigned
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php if ($isCompleted): ?>
                        <p class="small text-muted mb-0">
                            <i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Locked on completed requests.
                        </p>
                    <?php elseif ($assignedTo === null): ?>
                        <form method="POST" action="../actions/assign_request.php">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $requestId ?>">
                            <input type="hidden" name="assigned_to" value="self">
                            <button type="submit" class="btn btn-primary rounded-pill w-100 shadow-sm">
                                <i class="fa-solid fa-hand-pointer me-2" aria-hidden="true"></i>Claim Ticket
                            </button>
                        </form>
                    <?php elseif ($assignedTo === $currentUserId): ?>
                        <form method="POST" action="../actions/assign_request.php">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $requestId ?>">
                            <input type="hidden" name="assigned_to" value="">
                            <button type="submit" class="btn btn-outline-secondary rounded-pill w-100">
                                <i class="fa-solid fa-user-minus me-2" aria-hidden="true"></i>Release Ticket
                            </button>
                        </form>
                    <?php else: ?>
                        <p class="small text-muted mb-2">
                            Assigned to <strong><?= Security::e($assigneeName) ?></strong>.
                        </p>
                        <?php if ($currentUserRole === 'admin'): ?>
                            <div class="d-grid gap-2">
                                <form method="POST" action="../actions/assign_request.php">
                                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $requestId ?>">
                                    <input type="hidden" name="assigned_to" value="self">
                                    <button type="submit" class="btn btn-outline-primary rounded-pill w-100">
                                        <i class="fa-solid fa-hand-pointer me-2" aria-hidden="true"></i>Assign to Me
                                    </button>
                                </form>
                                <form method="POST" action="../actions/assign_request.php">
                                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= $requestId ?>">
                                    <input type="hidden" name="assigned_to" value="">
                                    <button type="submit" class="btn btn-outline-secondary rounded-pill w-100">
                                        <i class="fa-solid fa-user-minus me-2" aria-hidden="true"></i>Unassign
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Status & Remarks Card -->
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-arrows-rotate"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Status &amp; Remarks</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <?php if ($isCompleted): ?>
                        <div class="cf-status-locked" role="status">
                            <span class="cf-status-locked-icon" aria-hidden="true">
                                <i class="fa-solid fa-circle-check"></i>
                            </span>
                            <div class="min-w-0">
                                <div class="cf-status-locked-title">Completed &amp; Locked</div>
                                <p class="cf-status-locked-meta">
                                    <?= Security::e($completedAtLabel) ?><?php if ($completerName !== ''): ?> by <strong><?= Security::e($completerName) ?></strong><?php endif; ?>.
                                </p>
                            </div>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="../actions/update_status.php">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $requestId ?>">

                            <div class="mb-3">
                                <label for="status" class="form-label cf-sidebar-meta-label mb-1">Next Action / Status</label>
                                <select class="form-select" id="status" name="status" required>
                                    <?php if ($status === 'Pending' && RequestService::isValidTransition('Pending', 'In Progress')): ?>
                                        <option value="In Progress" selected>In Progress — Start Work</option>
                                        <option value="Pending">Pending — Add Note Only</option>
                                    <?php elseif ($status === 'In Progress' && RequestService::isValidTransition('In Progress', 'Completed')): ?>
                                        <option value="Completed" selected>Completed — Mark Completed</option>
                                        <option value="In Progress">In Progress — Add Progress Note</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label for="notes" class="form-label cf-sidebar-meta-label mb-1">Remarks</label>
                                <textarea
                                    class="form-control"
                                    id="notes"
                                    name="notes"
                                    rows="4"
                                    maxlength="5000"
                                    placeholder="Describe work performed, parts needed, or resolution details..."
                                ></textarea>
                                <div class="form-text">Required when adding a note without changing status.</div>
                            </div>

                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="is_internal" name="is_internal" value="1">
                                <label class="form-check-label small" for="is_internal">
                                    Internal note — hidden from reporter
                                </label>
                            </div>

                            <button type="submit" class="btn btn-primary rounded-pill w-100 py-2 shadow-sm">
                                <i class="fa-solid fa-floppy-disk me-2" aria-hidden="true"></i>Save Update
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Reporter Info Card -->
            <section class="cf-glass-panel">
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
                    <div class="mb-0">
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
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
