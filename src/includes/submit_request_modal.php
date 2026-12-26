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
    closedby="any"
>
    <div class="cf-submit-card">
        <div class="cf-submit-header">
            <h2 id="submitRequestModalTitle" class="cf-submit-title mb-0">Submit Request</h2>
            <button type="button" class="cf-submit-close" data-close-submit-modal aria-label="Close">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>

        <?php if ($submitModalCategories === []): ?>
            <div class="cf-submit-body">
                <div class="alert alert-warning mb-0" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>
                    No active maintenance categories are available. Contact an administrator.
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
                        <label for="submitModalTitle" class="form-label cf-field-label">
                            Title <span class="text-danger">*</span>
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="submitModalTitle"
                            name="problem_title"
                            maxlength="150"
                            placeholder="e.g., Leaking sink in 2nd floor restroom"
                            required
                        >
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label for="submitModalLocation" class="form-label cf-field-label">
                                Location <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="submitModalLocation"
                                name="location"
                                maxlength="255"
                                placeholder="e.g., Science Bldg, Room 205"
                                required
                            >
                        </div>

                        <div class="col-sm-6">
                            <label for="submitModalCategory" class="form-label cf-field-label">
                                Category <span class="text-danger">*</span>
                            </label>
                            <select class="form-select" id="submitModalCategory" name="category_id" required>
                                <option value="" selected disabled>Select category</option>
                                <?php foreach ($submitModalCategories as $category): ?>
                                    <?php
                                    $catId = (int) ($category['id'] ?? 0);
                                    $catName = (string) ($category['name'] ?? '');
                                    ?>
                                    <option value="<?= $catId ?>"><?= Security::e($catName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <span class="form-label cf-field-label d-block" id="submitModalPriorityLabel">
                            Priority <span class="text-danger">*</span>
                        </span>
                        <div class="cf-priority-group" role="radiogroup" aria-labelledby="submitModalPriorityLabel">
                            <?php foreach (RequestService::PRIORITIES as $priorityOption): ?>
                                <?php
                                $prioritySlug = strtolower($priorityOption);
                                $radioId = 'submitModalPriority_' . $prioritySlug;
                                ?>
                                <input
                                    type="radio"
                                    class="cf-priority-radio"
                                    name="priority"
                                    id="<?= Security::e($radioId) ?>"
                                    value="<?= Security::e($priorityOption) ?>"
                                    <?= $priorityOption === 'Medium' ? 'checked' : '' ?>
                                >
                                <label class="cf-priority-pill cf-priority-<?= Security::e($prioritySlug) ?>" for="<?= Security::e($radioId) ?>">
                                    <?= Security::e($priorityOption) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="submitModalDescription" class="form-label cf-field-label">
                            Description <span class="text-danger">*</span>
                        </label>
                        <textarea
                            class="form-control"
                            id="submitModalDescription"
                            name="description"
                            rows="3"
                            maxlength="5000"
                            placeholder="Describe what needs repair..."
                            required
                        ></textarea>
                    </div>

                    <div>
                        <div class="d-flex justify-content-between align-items-baseline mb-1">
                            <label for="submitModalImage" class="form-label cf-field-label mb-0">Photo</label>
                            <span class="cf-field-hint">Optional · max 5 MB</span>
                        </div>
                        <div class="cf-file-picker">
                            <input
                                type="file"
                                class="visually-hidden"
                                id="submitModalImage"
                                name="image"
                                accept="image/jpeg,image/png,image/gif,image/webp"
                                data-image-preview="#submitModalImagePreview"
                            >
                            <label for="submitModalImage" class="cf-file-drop" id="submitModalFileDrop">
                                <i class="fa-regular fa-image cf-file-icon" aria-hidden="true"></i>
                                <span class="cf-file-label" id="submitModalFileName">Choose photo (JPG, PNG, WebP)</span>
                            </label>
                            <button type="button" class="cf-file-clear" id="submitModalFileClear" aria-label="Remove selected photo" hidden>
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div id="submitModalImagePreview" class="cf-image-preview mt-2 d-none" aria-live="polite"></div>
                    </div>
                </div>

                <div class="cf-submit-footer">
                    <span class="cf-submit-limit">Max <?= $submitModalDailyLimit ?>/day</span>
                    <div class="d-flex gap-2 justify-content-end ms-auto">
                        <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-close-submit-modal>Cancel</button>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm" data-submit-request-btn>
                            <span class="cf-submit-btn-label">Submit</span>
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
