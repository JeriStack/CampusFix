<?php

declare(strict_types=1);

use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;

$submitModalRole = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
    ? $_SESSION['user_role']
    : '';
$submitModalUserId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;

if (
    $submitModalUserId <= 0
    || !in_array($submitModalRole, ['student', 'teacher', 'staff'], true)
    || !isset($pdo)
    || !($pdo instanceof \PDO)
) {
    return;
}

$submitModalCategories = [];
try {
    $submitModalCategoryService = new CategoryService($pdo);
    $submitModalCategories = $submitModalCategoryService->listActive();
} catch (\Throwable) {
    $submitModalCategories = [];
}

$submitModalCsrf = Security::csrfToken();
$submitModalDailyLimit = defined('DAILY_REQUEST_LIMIT') ? (int) DAILY_REQUEST_LIMIT : 5;
?>
<dialog
    id="submitRequestModal"
    class="cf-submit-dialog"
    aria-labelledby="submitRequestModalTitle"
    aria-describedby="submitRequestModalSubtitle"
    closedby="any"
>
    <div class="cf-submit-card">
        <div class="cf-submit-header">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <span class="cf-submit-badge" aria-hidden="true">
                    <i class="fa-solid fa-wrench"></i>
                </span>
                <div class="min-w-0">
                    <h2 id="submitRequestModalTitle" class="cf-submit-title mb-0">Submit Maintenance Request</h2>
                    <p id="submitRequestModalSubtitle" class="cf-submit-subtitle mb-0">
                        Report a campus issue so the maintenance team can inspect and resolve it.
                    </p>
                </div>
            </div>
            <button type="button" class="cf-submit-close" data-close-submit-modal aria-label="Close submit request dialog">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <?php if ($submitModalCategories === []): ?>
            <div class="cf-submit-body">
                <div class="alert alert-warning mb-0" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>
                    No active maintenance categories are currently available. Please contact an administrator.
                </div>
            </div>
            <div class="cf-submit-footer justify-content-end">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-close-submit-modal>Close</button>
            </div>
        <?php else: ?>
            <form
                id="submitRequestModalForm"
                class="cf-submit-form"
                action="<?= BASE_URL ?>/actions/submit_request.php"
                method="POST"
                enctype="multipart/form-data"
                data-no-double-submit
                novalidate
            >
                <input type="hidden" name="csrf_token" value="<?= Security::e($submitModalCsrf) ?>">

                <div class="cf-submit-body">
                    <div id="submitRequestModalError" class="cf-submit-error" role="alert" aria-live="assertive" hidden>
                        <i class="fa-solid fa-circle-exclamation cf-submit-error-icon" aria-hidden="true"></i>
                        <span id="submitRequestModalErrorText"></span>
                    </div>

                    <div class="mb-3">
                        <label for="submitModalTitle" class="form-label fw-semibold">
                            Problem Title <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="submitModalTitle"
                            name="problem_title"
                            maxlength="150"
                            placeholder="e.g., Leaking sink pipe in 2nd floor restroom"
                            required
                        >
                        <div class="form-text">Provide a concise summary (up to 150 characters).</div>
                    </div>

                    <div class="mb-3">
                        <label for="submitModalLocation" class="form-label fw-semibold">
                            Location <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="submitModalLocation"
                            name="location"
                            maxlength="255"
                            placeholder="e.g., Science Building, Room 205"
                            required
                        >
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label for="submitModalCategory" class="form-label fw-semibold">
                                Category <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="submitModalCategory" name="category_id" required>
                                <option value="" selected disabled>Select a category...</option>
                                <?php foreach ($submitModalCategories as $category): ?>
                                    <?php
                                    $catId = (int) ($category['id'] ?? 0);
                                    $catName = (string) ($category['name'] ?? '');
                                    $catDesc = isset($category['description']) && is_string($category['description'])
                                        ? trim($category['description'])
                                        : '';
                                    $optionLabel = $catDesc !== '' ? $catName . ' — ' . $catDesc : $catName;
                                    ?>
                                    <option value="<?= $catId ?>"><?= Security::e($optionLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-5">
                            <label for="submitModalPriority" class="form-label fw-semibold">
                                Priority <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="submitModalPriority" name="priority" required>
                                <?php foreach (RequestService::PRIORITIES as $priorityOption): ?>
                                    <option value="<?= Security::e($priorityOption) ?>" <?= $priorityOption === 'Medium' ? 'selected' : '' ?>>
                                        <?= Security::e($priorityOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="submitModalDescription" class="form-label fw-semibold">
                            Description <span class="text-danger">*</span>
                        </label>
                        <textarea
                            class="form-control"
                            id="submitModalDescription"
                            name="description"
                            rows="4"
                            maxlength="5000"
                            placeholder="Describe the issue clearly, including safety concerns or exact room landmarks..."
                            required
                        ></textarea>
                    </div>

                    <div class="mb-1">
                        <label for="submitModalImage" class="form-label fw-semibold">
                            Attach Photo <span class="text-muted fw-normal">(optional, max 5 MB)</span>
                        </label>
                        <input
                            type="file"
                            class="form-control"
                            id="submitModalImage"
                            name="image"
                            accept="image/jpeg,image/png,image/gif,image/webp"
                            data-image-preview="#submitModalImagePreview"
                        >
                        <div class="form-text">Accepted formats: JPG, PNG, GIF, or WebP. Stored securely for authorized staff review.</div>
                        <div id="submitModalImagePreview" class="cf-image-preview mt-3 d-none" aria-live="polite"></div>
                    </div>
                </div>

                <div class="cf-submit-footer">
                    <span class="small text-muted">
                        <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>Limit: <?= $submitModalDailyLimit ?> requests per day.
                    </span>
                    <div class="d-flex gap-2 justify-content-end ms-auto">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-close-submit-modal>Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm" data-submit-request-btn>
                            <span class="cf-submit-btn-label">
                                <i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i>Submit Request
                            </span>
                            <span class="cf-submit-btn-loading" hidden>
                                <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Submitting...
                            </span>
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </div>
</dialog>
