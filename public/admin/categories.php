<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin();

use CampusFix\Helpers\Badges;
use CampusFix\Helpers\Security;
use CampusFix\Services\CategoryService;

$categoryService = new CategoryService($pdo);
$categories = $categoryService->listAllWithCounts();

$activeCount = 0;
foreach ($categories as $cat) {
    if ((string) ($cat['status'] ?? '') === 'active') {
        $activeCount++;
    }
}

$csrfToken = Security::csrfToken();
$isCreateOld = Security::old('action') === 'create';
$oldCatName = $isCreateOld ? Security::old('name') : '';
$oldCatDesc = $isCreateOld ? Security::old('description') : '';

$pageTitle = 'Manage Categories';
require_once dirname(__DIR__, 2) . '/src/includes/header.php';
?>

<main class="container py-4 py-lg-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">
                <i class="fa-solid fa-tags me-2 text-primary" aria-hidden="true"></i>Maintenance Categories
            </h1>
            <p class="text-muted mb-0">
                <?= count($categories) ?> total categor<?= count($categories) === 1 ? 'y' : 'ies' ?> &middot; <?= $activeCount ?> active
            </p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back to Dashboard
        </a>
    </div>

    <div class="row g-4 align-items-start">
        <!-- Add Category Form -->
        <div class="col-lg-4">
            <div class="cf-glass-panel cf-sticky-panel">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-plus"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">Add Category</h2>
                    </div>
                </div>
                <div class="p-3 p-sm-4">
                    <form method="POST" action="../actions/manage_category.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="create">

                        <div class="mb-3">
                            <label for="cat_name" class="form-label cf-field-label">
                                Category Name <span class="text-danger">*</span>
                            </label>
                            <input
                                type="text"
                                class="form-control"
                                id="cat_name"
                                name="name"
                                maxlength="100"
                                value="<?= Security::e($oldCatName) ?>"
                                required
                                placeholder="e.g., Laboratory Equipment"
                            >
                        </div>

                        <details class="cf-desc-dropdown mb-4"<?= $oldCatDesc !== '' ? ' open' : '' ?>>
                            <summary class="cf-desc-dropdown-toggle">
                                <span class="d-inline-flex align-items-center gap-2">
                                    <span>Description</span>
                                    <span class="cf-field-hint">Optional</span>
                                </span>
                                <i class="fa-solid fa-chevron-down cf-desc-chevron" aria-hidden="true"></i>
                            </summary>
                            <div class="cf-desc-dropdown-body">
                                <label for="cat_description" class="visually-hidden">Category Description</label>
                                <textarea
                                    class="form-control"
                                    id="cat_description"
                                    name="description"
                                    rows="3"
                                    maxlength="255"
                                    placeholder="Briefly describe issues covered..."
                                ><?= Security::e($oldCatDesc) ?></textarea>
                            </div>
                        </details>

                        <button type="submit" class="btn btn-primary w-100 rounded-pill shadow-sm">
                            <i class="fa-solid fa-plus me-2" aria-hidden="true"></i>Create Category
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Categories List -->
        <div class="col-lg-8">
            <div class="cf-glass-panel overflow-hidden">
                <div class="cf-glass-panel-header">
                    <div class="cf-glass-panel-title">
                        <span class="cf-panel-icon" aria-hidden="true">
                            <i class="fa-solid fa-tags"></i>
                        </span>
                        <h2 class="cf-glass-panel-heading">All Categories</h2>
                    </div>
                    <span class="cf-panel-count-pill">
                        <?= count($categories) ?> total
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 cf-glass-table">
                        <thead>
                            <tr>
                                <th scope="col">Category</th>
                                <th scope="col" class="text-center">Requests</th>
                                <th scope="col" class="text-center">Status</th>
                                <th scope="col" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($categories === []): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-5 text-muted">
                                        <i class="fa-solid fa-folder-open fs-2 mb-2 d-block opacity-50" aria-hidden="true"></i>
                                        No categories configured yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($categories as $cat): ?>
                                    <?php
                                    $catId = (int) ($cat['id'] ?? 0);
                                    $catName = (string) ($cat['name'] ?? '');
                                    $catDesc = isset($cat['description']) && is_string($cat['description']) ? trim($cat['description']) : '';
                                    $catStatus = (string) ($cat['status'] ?? 'active');
                                    $reqCount = (int) ($cat['request_count'] ?? 0);
                                    $isActive = $catStatus === 'active';
                                    $nextStatus = $isActive ? 'inactive' : 'active';
                                    ?>
                                    <tr>
                                        <td class="cf-col-category">
                                            <?php if ($catDesc !== ''): ?>
                                                <details class="cf-cat-desc">
                                                    <summary class="cf-cat-summary">
                                                        <span class="fw-semibold"><?= Security::e($catName) ?></span>
                                                        <i class="fa-solid fa-chevron-down cf-cat-chevron" aria-hidden="true"></i>
                                                    </summary>
                                                    <p class="cf-cat-desc-body mb-0"><?= Security::e($catDesc) ?></p>
                                                </details>
                                            <?php else: ?>
                                                <span class="fw-semibold"><?= Security::e($catName) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-secondary-subtle text-body rounded-pill px-3">
                                                <?= $reqCount ?>
                                            </span>
                                        </td>
                                        <td class="text-center text-nowrap"><?= Badges::accountStatusBadge($catStatus) ?></td>
                                        <td class="text-end text-nowrap">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <button
                                                    type="button"
                                                    class="cf-table-action-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editCategoryModal<?= $catId ?>"
                                                    title="Edit category"
                                                >
                                                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                    <span class="d-none d-sm-inline">Edit</span>
                                                </button>

                                                <form method="POST" action="../actions/manage_category.php" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="toggle_status">
                                                    <input type="hidden" name="id" value="<?= $catId ?>">
                                                    <input type="hidden" name="status" value="<?= Security::e($nextStatus) ?>">
                                                    <button
                                                        type="submit"
                                                        class="cf-table-action-btn <?= $isActive ? 'cf-table-action-warning' : 'cf-table-action-success' ?>"
                                                        title="<?= $isActive ? 'Deactivate category' : 'Activate category' ?>"
                                                    >
                                                        <i class="fa-solid <?= $isActive ? 'fa-ban' : 'fa-circle-check' ?>" aria-hidden="true"></i>
                                                        <span class="d-none d-md-inline"><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                                                    </button>
                                                </form>

                                                <?php if ($reqCount > 0): ?>
                                                    <span
                                                        class="d-inline-block"
                                                        tabindex="0"
                                                        title="Cannot delete: referenced by <?= $reqCount ?> existing maintenance request<?= $reqCount === 1 ? '' : 's' ?>. Deactivate instead."
                                                    >
                                                        <button type="button" class="cf-table-action-btn cf-table-action-danger cf-table-action-icon" disabled aria-label="Delete disabled for category in use">
                                                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                                        </button>
                                                    </span>
                                                <?php else: ?>
                                                    <form
                                                        method="POST"
                                                        action="../actions/manage_category.php"
                                                        class="d-inline"
                                                        data-confirm="Permanently delete category '<?= Security::e($catName) ?>'?"
                                                    >
                                                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= $catId ?>">
                                                        <button type="submit" class="cf-table-action-btn cf-table-action-danger cf-table-action-icon" title="Delete unused category" aria-label="Delete <?= Security::e($catName) ?>">
                                                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Category Modals -->
    <?php foreach ($categories as $cat): ?>
        <?php
        $catId = (int) ($cat['id'] ?? 0);
        $catName = (string) ($cat['name'] ?? '');
        $catDesc = isset($cat['description']) && is_string($cat['description']) ? $cat['description'] : '';
        ?>
        <div class="modal fade" id="editCategoryModal<?= $catId ?>" tabindex="-1" aria-labelledby="editCategoryLabel<?= $catId ?>" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content rounded-4">
                    <form method="POST" action="../actions/manage_category.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" value="<?= $catId ?>">

                        <div class="modal-header">
                            <h3 class="modal-title h5 fw-bold" id="editCategoryLabel<?= $catId ?>">Edit Category</h3>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="edit_name_<?= $catId ?>" class="form-label cf-field-label">
                                    Category Name <span class="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="edit_name_<?= $catId ?>"
                                    name="name"
                                    value="<?= Security::e($catName) ?>"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="mb-0">
                                <label for="edit_desc_<?= $catId ?>" class="form-label cf-field-label">
                                    Description
                                </label>
                                <textarea
                                    class="form-control"
                                    id="edit_desc_<?= $catId ?>"
                                    name="description"
                                    rows="3"
                                    maxlength="255"
                                    placeholder="Optional description..."
                                ><?= Security::e($catDesc) ?></textarea>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4">
                                <i class="fa-solid fa-check me-1" aria-hidden="true"></i>Save Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
