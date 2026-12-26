<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireReporter();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\AttachmentService;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;

$userId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;

$rawId = $_GET['id'] ?? null;
$requestId = is_numeric($rawId) ? (int) $rawId : 0;

if ($requestId <= 0) {
    $_SESSION['flash_error'] = 'Invalid maintenance request ID.';
    Security::safeRedirect(BASE_URL . '/user/my_requests.php');
}

$requestService = new RequestService($pdo);
$request = $requestService->findById($requestId);

if ($request === null || (int) ($request['user_id'] ?? 0) !== $userId) {
    $_SESSION['flash_error'] = 'Request not found or you do not have permission to view it.';
    Security::safeRedirect(BASE_URL . '/user/my_requests.php');
}

$attachmentService = new AttachmentService($pdo);
$attachments = $attachmentService->listForRequest($requestId);
$history = $requestService->getHistory($requestId, false);

$requestNumber = (string) ($request['request_number'] ?? ('#' . $requestId));
$problemTitle = (string) ($request['problem_title'] ?? '');
$categoryId = (int) ($request['category_id'] ?? 0);
$categoryName = (string) ($request['category_name'] ?? 'Uncategorized');
$location = (string) ($request['location'] ?? '');
$priority = (string) ($request['priority'] ?? 'Medium');
$status = (string) ($request['status'] ?? 'Pending');
$description = (string) ($request['description'] ?? '');
$assigneeName = isset($request['assignee_name']) && is_string($request['assignee_name']) && trim($request['assignee_name']) !== ''
    ? $request['assignee_name']
    : null;
$completerName = isset($request['completer_name']) && is_string($request['completer_name']) && trim($request['completer_name']) !== ''
    ? $request['completer_name']
    : null;

$formatDateTime = static function (?string $raw): string {
    if ($raw === null || trim($raw) === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts !== false ? date('M j, Y \a\t g:i A', $ts) : '—';
};

$formatTimelineTime = static function (?string $raw): string {
    if ($raw === null || trim($raw) === '') {
        return '—';
    }
    $ts = strtotime($raw);

    return $ts !== false ? date('M j, Y · g:i A', $ts) : '—';
};

$timelineStatusClass = static function (string $statusValue): string {
    return match ($statusValue) {
        'Completed' => 'cf-timeline-completed',
        'In Progress' => 'cf-timeline-progress',
        'Pending' => 'cf-timeline-pending',
        default => '',
    };
};

$createdFormatted = $formatDateTime(isset($request['created_at']) && is_string($request['created_at']) ? $request['created_at'] : null);
$updatedFormatted = $formatDateTime(isset($request['updated_at']) && is_string($request['updated_at']) ? $request['updated_at'] : null);
$completedFormatted = isset($request['completed_at']) && is_string($request['completed_at']) && trim($request['completed_at']) !== ''
    ? $formatDateTime($request['completed_at'])
    : null;

$isPending = $status === 'Pending';
$activeCategories = $isPending ? (new CategoryService($pdo))->listActive() : [];
$hasCurrentCategoryInActive = false;
foreach ($activeCategories as $activeCat) {
    if ((int) ($activeCat['id'] ?? 0) === $categoryId) {
        $hasCurrentCategoryInActive = true;
        break;
    }
}

$csrfToken = Security::csrfToken();
$pageTitle = 'Request ' . $requestNumber;
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container my-4 my-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <span class="badge bg-secondary-subtle text-body border font-monospace px-3 py-2 fw-semibold"><?= Security::e($requestNumber) ?></span>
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
            </div>
            <h1 class="h2 fw-bold mb-0 text-break"><?= Security::e($problemTitle) ?></h1>
        </div>
        <a href="my_requests.php" class="btn btn-outline-secondary rounded-pill px-4 align-self-start align-self-md-auto">
            <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Back to My Requests
        </a>
    </div>

    <div class="row g-4">
        <!-- Main Request Details + Pending Actions -->
        <div class="col-lg-8">
            <section class="cf-glass-panel mb-4">
                <div class="cf-glass-panel-header flex-wrap">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-ticket"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Request Details</h2>
                    </div>
                    <?php if ($isPending): ?>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-primary rounded-pill px-3"
                                data-open-edit-modal
                            >
                                <i class="fa-solid fa-pen-to-square me-1" aria-hidden="true"></i>Edit Request
                            </button>
                            <form
                                method="POST"
                                action="../actions/delete_request.php"
                                class="d-inline"
                                data-confirm="Are you sure you want to withdraw this maintenance request? This action cannot be undone."
                            >
                                <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= $requestId ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                    <i class="fa-solid fa-trash me-1" aria-hidden="true"></i>Withdraw Request
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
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
                                <?php if ($assigneeName !== null): ?>
                                    <?= Security::e($assigneeName) ?>
                                <?php else: ?>
                                    <span class="cf-meta-sub fst-italic">Unassigned (pending review)</span>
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
                        <?php if ($completedFormatted !== null): ?>
                            <div class="cf-meta-item cf-meta-completed">
                                <span class="cf-meta-label"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>Completed</span>
                                <span class="cf-meta-value">
                                    <?= Security::e($completedFormatted) ?>
                                    <?php if ($completerName !== null): ?>
                                        <span class="cf-meta-sub d-block">by <?= Security::e($completerName) ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="<?= $attachments !== [] ? 'mb-4' : '' ?>">
                        <h3 class="cf-section-label">
                            <i class="fa-solid fa-align-left" aria-hidden="true"></i>Description
                        </h3>
                        <div class="cf-description-box">
                            <?= nl2br(Security::e($description)) ?>
                        </div>
                    </div>

                    <?php if ($attachments !== []): ?>
                        <div>
                            <h3 class="cf-section-label">
                                <i class="fa-solid fa-paperclip" aria-hidden="true"></i>Attachments (<?= count($attachments) ?>)
                            </h3>
                            <div class="row g-3">
                                <?php foreach ($attachments as $att): ?>
                                    <?php
                                    $attId = (int) ($att['id'] ?? 0);
                                    $attName = (string) ($att['original_name'] ?? 'Attachment');
                                    $attSize = (int) ($att['file_size'] ?? 0);
                                    $attSizeLabel = $attSize >= 1048576
                                        ? number_format($attSize / 1048576, 2) . ' MB'
                                        : number_format(max(1, (int) round($attSize / 1024))) . ' KB';
                                    $attUrl = BASE_URL . '/actions/attachment.php?id=' . $attId;
                                    ?>
                                    <div class="col-sm-6">
                                        <div class="p-2 rounded-3 border h-100 d-flex flex-column gap-2" style="background: var(--campus-surface-subtle); border-color: var(--campus-border) !important;">
                                            <a href="<?= Security::e($attUrl) ?>" target="_blank" rel="noopener" class="d-block text-center">
                                                <img
                                                    src="<?= Security::e($attUrl) ?>"
                                                    alt="<?= Security::e($attName) ?>"
                                                    class="img-fluid rounded-2"
                                                    style="max-height: 240px; object-fit: contain;"
                                                    loading="lazy"
                                                >
                                            </a>
                                            <div class="d-flex justify-content-between align-items-center gap-2 px-1 small">
                                                <span class="text-truncate fw-medium min-w-0" title="<?= Security::e($attName) ?>"><?= Security::e($attName) ?></span>
                                                <span class="text-muted text-nowrap"><?= Security::e($attSizeLabel) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- Activity Timeline Sidebar -->
        <div class="col-lg-4 cf-request-sidebar">
            <section class="cf-glass-panel">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Activity Timeline</h2>
                    </div>
                    <span class="cf-panel-count-pill">
                        <?= count($history) ?> entr<?= count($history) === 1 ? 'y' : 'ies' ?>
                    </span>
                </div>
                <div class="p-3 p-sm-4">
                    <?php if ($history === []): ?>
                        <p class="text-muted small mb-0">No status updates recorded yet.</p>
                    <?php else: ?>
                        <ol class="cf-timeline list-unstyled mb-0">
                            <?php foreach ($history as $entry): ?>
                                <?php
                                $actorName = (string) ($entry['actor_name'] ?? 'System');
                                $oldStatus = isset($entry['old_status']) && is_string($entry['old_status']) && $entry['old_status'] !== ''
                                    ? $entry['old_status']
                                    : null;
                                $newStatus = (string) ($entry['new_status'] ?? '');
                                $notes = isset($entry['notes']) && is_string($entry['notes']) ? trim($entry['notes']) : '';
                                $entryTime = $formatTimelineTime(isset($entry['created_at']) && is_string($entry['created_at']) ? $entry['created_at'] : null);
                                $itemClasses = trim('cf-timeline-item ' . $timelineStatusClass($newStatus));
                                ?>
                                <li class="<?= Security::e($itemClasses) ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <span class="fw-semibold small"><?= Security::e($actorName) ?></span>
                                        <span class="cf-timeline-time"><?= Security::e($entryTime) ?></span>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap <?= $notes !== '' ? 'mb-2' : '' ?>">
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
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php if ($isPending): ?>
    <?php
    $existingPhotoCount = count($attachments);
    $isPhotoLimitReached = $existingPhotoCount >= 2;
    ?>
    <dialog
        id="editRequestModal"
        class="cf-submit-dialog"
        aria-labelledby="editRequestModalTitle"
        closedby="any"
    >
        <div class="cf-submit-card">
            <div class="cf-submit-header">
                <h2 id="editRequestModalTitle" class="cf-submit-title mb-0">Edit Request</h2>
                <button type="button" class="cf-submit-close" data-close-edit-modal aria-label="Close">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <form
                id="editRequestModalForm"
                class="cf-submit-form"
                action="../actions/update_request.php"
                method="POST"
                enctype="multipart/form-data"
                data-no-double-submit
                novalidate
            >
                <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $requestId ?>">

                <div class="cf-submit-body">
                    <div id="editRequestModalError" class="cf-submit-error" role="alert" aria-live="assertive" hidden>
                        <i class="fa-solid fa-circle-exclamation cf-submit-error-icon" aria-hidden="true"></i>
                        <span id="editRequestModalErrorText"></span>
                    </div>

                    <div class="mb-3">
                        <label for="editModalTitle" class="form-label cf-field-label">
                            Title <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="editModalTitle"
                            name="problem_title"
                            maxlength="150"
                            value="<?= Security::e($problemTitle) ?>"
                            required
                        >
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="editModalLocation" class="form-label cf-field-label">
                                Location <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="editModalLocation"
                                name="location"
                                maxlength="255"
                                value="<?= Security::e($location) ?>"
                                required
                            >
                        </div>

                        <div class="col-sm-6">
                            <label for="editModalCategory" class="form-label cf-field-label">
                                Category <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="editModalCategory" name="category_id" required>
                                <?php if (!$hasCurrentCategoryInActive && $categoryId > 0): ?>
                                    <option value="<?= $categoryId ?>" selected><?= Security::e($categoryName) ?> (Inactive)</option>
                                <?php endif; ?>
                                <?php foreach ($activeCategories as $cat): ?>
                                    <?php $catId = (int) ($cat['id'] ?? 0); ?>
                                    <option value="<?= $catId ?>" <?= $catId === $categoryId ? 'selected' : '' ?>>
                                        <?= Security::e((string) ($cat['name'] ?? '')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <span class="form-label cf-field-label d-block" id="editModalPriorityLabel">
                            Priority <span class="text-danger">*</span>
                        </span>
                        <div class="cf-priority-group" role="radiogroup" aria-labelledby="editModalPriorityLabel">
                            <?php foreach (RequestService::PRIORITIES as $priorityOpt): ?>
                                <?php
                                $prioritySlug = strtolower($priorityOpt);
                                $radioId = 'editModalPriority_' . $prioritySlug;
                                ?>
                                <input
                                    type="radio"
                                    class="cf-priority-radio"
                                    name="priority"
                                    id="<?= Security::e($radioId) ?>"
                                    value="<?= Security::e($priorityOpt) ?>"
                                    <?= $priorityOpt === $priority ? 'checked' : '' ?>
                                >
                                <label class="cf-priority-pill cf-priority-<?= Security::e($prioritySlug) ?>" for="<?= Security::e($radioId) ?>">
                                    <?= Security::e($priorityOpt) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="editModalDescription" class="form-label cf-field-label">
                            Description <span class="text-danger">*</span>
                        </label>
                        <textarea
                            class="form-control"
                            id="editModalDescription"
                            name="description"
                            rows="3"
                            maxlength="5000"
                            required
                        ><?= Security::e($description) ?></textarea>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between align-items-baseline mb-1 gap-2 flex-wrap">
                            <label for="editModalImages" class="form-label cf-field-label mb-0">
                                Photos <span class="cf-photo-count" id="editModalPhotoCount">· <?= $existingPhotoCount ?>/2</span>
                            </label>
                            <span class="cf-field-hint">Max 2 total · 5 MB each</span>
                        </div>

                        <?php if ($attachments !== []): ?>
                            <div id="editModalExistingPhotos" class="cf-photo-list mb-2">
                                <?php foreach ($attachments as $att): ?>
                                    <?php
                                    $attId = (int) ($att['id'] ?? 0);
                                    $attName = (string) ($att['original_name'] ?? 'Attachment');
                                    $attSize = (int) ($att['file_size'] ?? 0);
                                    $attSizeLabel = $attSize >= 1048576
                                        ? number_format($attSize / 1048576, 2) . ' MB'
                                        : number_format(max(1, (int) round($attSize / 1024))) . ' KB';
                                    $attUrl = BASE_URL . '/actions/attachment.php?id=' . $attId;
                                    ?>
                                    <div class="cf-photo-item cf-photo-existing" data-existing-photo data-attachment-id="<?= $attId ?>">
                                        <input
                                            type="checkbox"
                                            class="visually-hidden"
                                            name="remove_attachment_ids[]"
                                            value="<?= $attId ?>"
                                            data-remove-checkbox
                                        >
                                        <img
                                            src="<?= Security::e($attUrl) ?>"
                                            alt="<?= Security::e($attName) ?>"
                                            class="cf-photo-thumb"
                                            loading="lazy"
                                        >
                                        <div class="cf-photo-meta">
                                            <span class="cf-photo-name" title="<?= Security::e($attName) ?>"><?= Security::e($attName) ?></span>
                                            <span class="cf-photo-size" data-existing-status data-original-size="<?= Security::e($attSizeLabel) ?>"><?= Security::e($attSizeLabel) ?></span>
                                        </div>
                                        <button
                                            type="button"
                                            class="cf-photo-toggle"
                                            data-toggle-remove-photo
                                            aria-pressed="false"
                                            aria-label="Remove <?= Security::e($attName) ?>"
                                        >Remove</button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="cf-file-picker">
                            <input
                                type="file"
                                class="visually-hidden"
                                id="editModalImages"
                                name="images[]"
                                accept="image/jpeg,image/png,image/gif,image/webp"
                                multiple
                                <?= $isPhotoLimitReached ? 'tabindex="-1"' : '' ?>
                            >
                            <label
                                for="editModalImages"
                                class="cf-file-drop<?= $isPhotoLimitReached ? ' is-disabled' : '' ?>"
                                id="editModalFileDrop"
                                aria-disabled="<?= $isPhotoLimitReached ? 'true' : 'false' ?>"
                            >
                                <i class="fa-regular fa-images cf-file-icon" aria-hidden="true"></i>
                                <span class="cf-file-label" id="editModalFileName">
                                    <?= $isPhotoLimitReached ? '2/2 photos attached' : ($existingPhotoCount === 1 ? 'Add another photo (1 remaining)' : 'Add photos (JPG, PNG, WebP)') ?>
                                </span>
                            </label>
                        </div>
                        <div id="editModalNewPhotos" class="cf-photo-list" aria-live="polite" hidden></div>
                    </div>
                </div>

                <div class="cf-submit-footer justify-content-end">
                    <div class="d-flex gap-2 justify-content-end ms-auto">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-close-edit-modal>Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm" data-edit-request-btn>
                            <span class="cf-submit-btn-label">Save Changes</span>
                            <span class="cf-submit-btn-loading" hidden>
                                <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Saving...
                            </span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </dialog>
<?php endif; ?>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
