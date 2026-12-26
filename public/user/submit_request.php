<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireReporter();

use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;
use CampusFix\Services\RequestService;

$categoryService = new CategoryService($pdo);
$categories = $categoryService->listActive();
$csrfToken = Security::csrfToken();
$dailyLimit = defined('DAILY_REQUEST_LIMIT') ? (int) DAILY_REQUEST_LIMIT : 5;

$oldTitle = Security::old('problem_title');
$oldLocation = Security::old('location');
$oldCategoryRaw = Security::old('category_id');
$oldCategoryId = ctype_digit($oldCategoryRaw) ? (int) $oldCategoryRaw : 0;
$oldPriorityRaw = Security::old('priority', 'Medium');
$oldPriority = in_array($oldPriorityRaw, RequestService::PRIORITIES, true) ? $oldPriorityRaw : 'Medium';
$oldDescription = Security::old('description');

$pageTitle = 'Submit Request';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container my-4 my-lg-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h1 class="h2 fw-bold mb-0">Submit Request</h1>
                <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-3">
                    <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Dashboard
                </a>
            </div>

            <section class="cf-glass-panel overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-wrench"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Request Details</h2>
                    </div>
                    <span class="cf-panel-count-pill">Max <?= $dailyLimit ?>/day</span>
                </div>
                <div class="p-3 p-sm-4">
                    <?php if ($categories === []): ?>
                        <div class="alert alert-warning mb-0" role="alert">
                            <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>
                            No active maintenance categories are available. Contact an administrator.
                        </div>
                    <?php else: ?>
                        <form action="../actions/submit_request.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">

                            <div class="mb-3">
                                <label for="problem_title" class="form-label cf-field-label">
                                    Title <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="problem_title"
                                    name="problem_title"
                                    maxlength="150"
                                    value="<?= Security::e($oldTitle) ?>"
                                    placeholder="e.g., Leaking sink in 2nd floor restroom"
                                    required
                                >
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label for="location" class="form-label cf-field-label">
                                        Location <span class="text-danger">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="location"
                                        name="location"
                                        maxlength="255"
                                        value="<?= Security::e($oldLocation) ?>"
                                        placeholder="e.g., Science Bldg, Room 205"
                                        required
                                    >
                                </div>

                                <div class="col-md-6">
                                    <label for="category_id" class="form-label cf-field-label">
                                        Category <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="category_id" name="category_id" required>
                                        <option value="" <?= $oldCategoryId <= 0 ? 'selected' : '' ?> disabled>Select category</option>
                                        <?php foreach ($categories as $category): ?>
                                            <?php
                                            $catId = (int) ($category['id'] ?? 0);
                                            $catName = (string) ($category['name'] ?? '');
                                            ?>
                                            <option value="<?= $catId ?>" <?= $oldCategoryId === $catId ? 'selected' : '' ?>><?= Security::e($catName) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <span class="form-label cf-field-label d-block" id="pagePriorityLabel">
                                    Priority <span class="text-danger">*</span>
                                </span>
                                <div class="cf-priority-group" role="radiogroup" aria-labelledby="pagePriorityLabel">
                                    <?php foreach (RequestService::PRIORITIES as $priorityOption): ?>
                                        <?php
                                        $prioritySlug = strtolower($priorityOption);
                                        $radioId = 'pagePriority_' . $prioritySlug;
                                        ?>
                                        <input
                                            type="radio"
                                            class="cf-priority-radio"
                                            name="priority"
                                            id="<?= Security::e($radioId) ?>"
                                            value="<?= Security::e($priorityOption) ?>"
                                            <?= $priorityOption === $oldPriority ? 'checked' : '' ?>
                                        >
                                        <label class="cf-priority-pill cf-priority-<?= Security::e($prioritySlug) ?>" for="<?= Security::e($radioId) ?>">
                                            <?= Security::e($priorityOption) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label cf-field-label">
                                    Description <span class="text-danger">*</span>
                                </label>
                                <textarea
                                    class="form-control"
                                    id="description"
                                    name="description"
                                    rows="4"
                                    maxlength="5000"
                                    placeholder="Describe what needs repair..."
                                    required
                                ><?= Security::e($oldDescription) ?></textarea>
                            </div>

                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-baseline mb-1 gap-2 flex-wrap">
                                    <label for="pageSubmitImages" class="form-label cf-field-label mb-0">
                                        Photos <span class="cf-photo-count" id="pageSubmitPhotoCount">· 0/2</span>
                                    </label>
                                    <span class="cf-field-hint">Optional · up to 2 photos, max 5 MB each</span>
                                </div>
                                <div id="pageSubmitPhotoError" class="cf-submit-error mb-2" role="alert" aria-live="assertive" hidden>
                                    <i class="fa-solid fa-circle-exclamation cf-submit-error-icon" aria-hidden="true"></i>
                                    <span id="pageSubmitPhotoErrorText"></span>
                                </div>
                                <div class="cf-file-picker">
                                    <input
                                        type="file"
                                        class="visually-hidden"
                                        id="pageSubmitImages"
                                        name="images[]"
                                        accept="image/jpeg,image/png,image/gif,image/webp"
                                        multiple
                                    >
                                    <label for="pageSubmitImages" class="cf-file-drop" id="pageSubmitFileDrop">
                                        <i class="fa-regular fa-images cf-file-icon" aria-hidden="true"></i>
                                        <span class="cf-file-label" id="pageSubmitFileName">Add photos (JPG, PNG, WebP)</span>
                                    </label>
                                </div>
                                <div id="pageSubmitPhotoList" class="cf-photo-list" aria-live="polite" hidden></div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-3 border-top" style="border-color: var(--campus-border) !important;">
                                <span class="cf-submit-limit">Max <?= $dailyLimit ?>/day</span>
                                <div class="d-flex flex-wrap gap-2 justify-content-end flex-grow-1 flex-sm-grow-0">
                                    <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4 flex-grow-1 flex-sm-grow-0">Cancel</a>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm flex-grow-1 flex-sm-grow-0">Submit</button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
