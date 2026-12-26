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
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-file-lines me-2 text-primary" aria-hidden="true"></i>Request Details
                    </h2>
                </div>
                <div class="card-body p-4">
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
                        <div class="small text-muted fw-semibold text-uppercase mb-2">
                            Attachments (<?= count($attachments) ?>)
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
                                        <div class="border rounded-3 p-2 h-100 d-flex flex-column justify-content-between gap-2">
                                            <a href="<?= Security::e($attUrl) ?>" target="_blank" rel="noopener" class="d-block text-center">
                                                <img
                                                    src="<?= Security::e($attUrl) ?>"
                                                    alt="<?= Security::e($attName) ?>"
                                                    class="img-fluid rounded-2 cf-image-preview"
                                                >
                                            </a>
                                            <div class="d-flex justify-content-between align-items-center gap-2 px-1 small text-muted">
                                                <span class="text-truncate" title="<?= Security::e($attName) ?>"><?= Security::e($attName) ?></span>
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
            </div>

            <!-- Maintenance Updates Timeline (includes internal notes) -->
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header py-3 px-4 d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-timeline me-2 text-primary" aria-hidden="true"></i>Maintenance Timeline
                    </h2>
                    <span class="badge bg-secondary-subtle text-body rounded-pill"><?= count($history) ?> entr<?= count($history) === 1 ? 'y' : 'ies' ?></span>
                </div>
                <div class="card-body p-4">
                    <?php if ($history === []): ?>
                        <p class="text-muted mb-0">No status history recorded yet.</p>
                    <?php else: ?>
                        <div class="cf-timeline">
                            <?php foreach ($history as $entry): ?>
                                <?php
                                $actorName = (string) ($entry['actor_name'] ?? 'System');
                                $actorRole = (string) ($entry['actor_role'] ?? '');
                                $oldStatus = isset($entry['old_status']) && is_string($entry['old_status']) ? $entry['old_status'] : null;
                                $newStatus = (string) ($entry['new_status'] ?? '');
                                $notes = isset($entry['notes']) && is_string($entry['notes']) ? trim($entry['notes']) : '';
                                $isInternal = (int) ($entry['is_internal'] ?? 0) === 1;
                                $entryTs = strtotime((string) ($entry['created_at'] ?? ''));
                                $entryTime = $entryTs !== false ? date('M j, Y \a\t g:i a', $entryTs) : '';
                                ?>
                                <div class="cf-timeline-item <?= $isInternal ? 'cf-timeline-item-internal' : '' ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <strong class="small"><?= Security::e($actorName) ?></strong>
                                            <?php if ($actorRole !== ''): ?>
                                                <?= Badges::roleBadge($actorRole) ?>
                                            <?php endif; ?>
                                            <?php if ($isInternal): ?>
                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                    <i class="fa-solid fa-eye-slash me-1" aria-hidden="true"></i>Internal Note
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="small text-muted text-nowrap"><?= Security::e($entryTime) ?></span>
                                    </div>

                                    <div class="d-flex flex-wrap align-items-center gap-2 my-2">
                                        <?php if ($oldStatus !== null && $oldStatus !== $newStatus): ?>
                                            <?= Badges::statusBadge($oldStatus) ?>
                                            <i class="fa-solid fa-arrow-right small text-muted" aria-hidden="true"></i>
                                            <?= Badges::statusBadge($newStatus) ?>
                                        <?php elseif ($oldStatus === null && $newStatus !== ''): ?>
                                            <?= Badges::statusBadge($newStatus) ?>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-body">
                                                <i class="fa-solid fa-comment-dots me-1" aria-hidden="true"></i>Note added
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($notes !== ''): ?>
                                        <p class="mb-0 small"><?= nl2br(Security::e($notes)) ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="col-lg-4">
            <!-- Assign Worker Card -->
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header py-3 px-4">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="fa-solid fa-user-gear me-2 text-primary" aria-hidden="true"></i>Assign Worker
                    </h2>
                </div>
                <div class="card-body p-4">
                    <?php if ($isCompleted): ?>
                        <p class="text-muted small mb-0">
                            <i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Completed tickets cannot be reassigned.
                        </p>
                    <?php else: ?>
                        <form method="POST" action="../actions/assign_request.php">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                            <input type="hidden" name="id" value="<?= $id ?>">
                            <div class="mb-3">
                                <label for="assigned_to" class="form-label small fw-semibold text-muted">Maintenance / Admin Assignee</label>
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
                            <button type="submit" class="btn btn-outline-primary w-100">
                                <i class="fa-solid fa-user-check me-2" aria-hidden="true"></i>Save Assignment
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Update Status & Remarks Card -->
            <div class="card border-0 shadow-sm rounded-4 mb-4 border-top border-4 border-primary">
                <div class="card-header py-3 px-4">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="fa-solid fa-sliders me-2 text-primary" aria-hidden="true"></i>Update Status &amp; Remarks
                    </h2>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="../actions/update_status.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $id ?>">

                        <?php if ($isCompleted): ?>
                            <div class="alert alert-success small mb-3" role="status">
                                <i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>
                                This request is <strong>Completed</strong> and locked from status reopening. You may still add a follow-up remark below.
                            </div>
                            <input type="hidden" name="status" value="Completed">
                        <?php else: ?>
                            <div class="mb-3">
                                <label for="status" class="form-label small fw-semibold text-muted">Next Action / Status</label>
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
                            <label for="notes" class="form-label small fw-semibold text-muted">
                                Remarks <?= $isCompleted ? '<span class="text-danger">*</span>' : '(optional on status change)' ?>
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
                                Internal staff note (hidden from reporter)
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 shadow-sm">
                            <i class="fa-solid fa-floppy-disk me-2" aria-hidden="true"></i><?= $isCompleted ? 'Add Remark' : 'Save Update' ?>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Reporter Info Card -->
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header py-3 px-4">
                    <h2 class="h6 fw-bold mb-0">
                        <i class="fa-solid fa-user me-2 text-primary" aria-hidden="true"></i>Reporter Information
                    </h2>
                </div>
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-primary text-white rounded-circle d-flex justify-content-center align-items-center flex-shrink-0 shadow-sm" style="width: 44px; height: 44px;">
                            <i class="fa-solid fa-user" aria-hidden="true"></i>
                        </div>
                        <div class="min-w-0">
                            <div class="fw-bold text-truncate"><?= Security::e($reporterName) ?></div>
                            <div class="mt-1"><?= Badges::roleBadge($reporterRole) ?></div>
                        </div>
                    </div>
                    <hr class="my-3">
                    <p class="small mb-3 text-break">
                        <i class="fa-solid fa-envelope me-2 text-primary" aria-hidden="true"></i>
                        <a href="mailto:<?= Security::e($reporterEmail) ?>" class="text-decoration-none"><?= Security::e($reporterEmail) ?></a>
                    </p>
                    <?php if ($reporterId > 0): ?>
                        <a href="user_view.php?id=<?= $reporterId ?>" class="btn btn-sm btn-outline-secondary rounded-pill w-100">
                            <i class="fa-solid fa-id-card me-1" aria-hidden="true"></i>View User Profile
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Danger Zone (Admin Only) -->
            <div class="card border-0 shadow-sm rounded-4 border-top border-4 border-danger">
                <div class="card-header py-3 px-4">
                    <h2 class="h6 fw-bold mb-0 text-danger">
                        <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>Danger Zone (Admin Only)
                    </h2>
                </div>
                <div class="card-body p-4">
                    <p class="text-muted small mb-3">
                        Permanently deleting this ticket removes the request, its timeline updates, and all uploaded attachments.
                    </p>
                    <form
                        method="POST"
                        action="../actions/delete_request.php"
                        data-confirm="Are you sure you want to permanently delete request <?= Security::e($requestNumber) ?>? This action cannot be undone."
                    >
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button type="submit" class="btn btn-outline-danger w-100">
                            <i class="fa-solid fa-trash-can me-2" aria-hidden="true"></i>Delete Request
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
