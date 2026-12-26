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
                <div>
                    <h1 class="h2 fw-bold mb-1">Submit Maintenance Request</h1>
                    <p class="text-muted mb-0">Report a campus issue so the maintenance team can inspect and resolve it.</p>
                </div>
                <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-3">
                    <i class="fa-solid fa-arrow-left me-1" aria-hidden="true"></i>Back to Dashboard
                </a>
            </div>

            <div class="card shadow-sm border-0 overflow-hidden">
                <div class="card-header bg-primary text-white py-3 px-4">
                    <h2 class="h5 mb-0 text-white">
                        <i class="fa-solid fa-wrench me-2" aria-hidden="true"></i>Issue Details
                    </h2>
                </div>
                <div class="card-body p-4">
                    <?php if ($categories === []): ?>
                        <div class="alert alert-warning mb-0" role="alert">
                            <i class="fa-solid fa-triangle-exclamation me-2" aria-hidden="true"></i>
                            No active maintenance categories are currently available. Please contact an administrator.
                        </div>
                    <?php else: ?>
                        <form action="../actions/submit_request.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">

                            <div class="mb-3">
                                <label for="problem_title" class="form-label fw-semibold">
                                    Problem Title <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="problem_title"
                                    name="problem_title"
                                    maxlength="150"
                                    value="<?= Security::e($oldTitle) ?>"
                                    placeholder="e.g., Leaking sink pipe in 2nd floor restroom"
                                    required
                                >
                                <div class="form-text">Provide a concise summary (up to 150 characters).</div>
                            </div>

                            <div class="mb-3">
                                <label for="location" class="form-label fw-semibold">
                                    Location <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="location"
                                    name="location"
                                    maxlength="255"
                                    value="<?= Security::e($oldLocation) ?>"
                                    placeholder="e.g., Science Building, Room 205"
                                    required
                                >
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-7">
                                    <label for="category_id" class="form-label fw-semibold">
                                        Category <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="category_id" name="category_id" required>
                                        <option value="" <?= $oldCategoryId <= 0 ? 'selected' : '' ?> disabled>Select a category...</option>
                                        <?php foreach ($categories as $category): ?>
                                            <?php
                                            $catId = (int) ($category['id'] ?? 0);
                                            $catName = (string) ($category['name'] ?? '');
                                            $catDesc = isset($category['description']) && is_string($category['description'])
                                                ? trim($category['description'])
                                                : '';
                                            $optionLabel = $catDesc !== '' ? $catName . ' — ' . $catDesc : $catName;
                                            ?>
                                            <option value="<?= $catId ?>" <?= $oldCategoryId === $catId ? 'selected' : '' ?>><?= Security::e($optionLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-5">
                                    <label for="priority" class="form-label fw-semibold">
                                        Priority <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="priority" name="priority" required>
                                        <?php foreach (RequestService::PRIORITIES as $priorityOption): ?>
                                            <option value="<?= Security::e($priorityOption) ?>" <?= $priorityOption === $oldPriority ? 'selected' : '' ?>>
                                                <?= Security::e($priorityOption) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label fw-semibold">
                                    Description <span class="text-danger">*</span>
                                </label>
                                <textarea
                                    class="form-control"
                                    id="description"
                                    name="description"
                                    rows="5"
                                    maxlength="5000"
                                    placeholder="Describe the issue clearly, including safety concerns or exact room landmarks..."
                                    required
                                ><?= Security::e($oldDescription) ?></textarea>
                            </div>

                            <div class="mb-4">
                                <label for="image" class="form-label fw-semibold">
                                    Attach Photo <span class="text-muted fw-normal">(optional, max 5 MB)</span>
                                </label>
                                <input
                                    type="file"
                                    class="form-control"
                                    id="image"
                                    name="image"
                                    accept="image/jpeg,image/png,image/gif,image/webp"
                                    data-image-preview="#imagePreview"
                                >
                                <div class="form-text">Accepted formats: JPG, PNG, GIF, or WebP. Stored securely for authorized staff review.</div>
                                <div id="imagePreview" class="cf-image-preview mt-3 d-none" aria-live="polite"></div>
                            </div>

                            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 pt-2 border-top" style="border-color: var(--campus-border) !important;">
                                <span class="small text-muted">
                                    <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>Limit: <?= $dailyLimit ?> requests per day.
                                </span>
                                <div class="d-flex gap-2 justify-content-end">
                                    <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4">Cancel</a>
                                    <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm">
                                        <i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i>Submit Request
                                    </button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
