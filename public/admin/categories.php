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

    <div class="row g-4">
        <!-- Add Category Form -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header py-3 px-4">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="fa-solid fa-circle-plus me-2 text-primary" aria-hidden="true"></i>Add Category
                    </h2>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="../actions/manage_category.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="create">

                        <div class="mb-3">
                            <label for="cat_name" class="form-label small fw-semibold text-muted">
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
                                placeholder="e.g., HVAC / Air Conditioning"
                            >
                        </div>

                        <div class="mb-4">
                            <label for="cat_description" class="form-label small fw-semibold text-muted">
                                Description <span class="text-muted fw-normal">(optional)</span>
                            </label>
                            <textarea
                                class="form-control"
                                id="cat_description"
                                name="description"
                                rows="3"
                                maxlength="255"
                                placeholder="Brief scope of issues covered by this category..."
                            ><?= Security::e($oldCatDesc) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 shadow-sm">
                            <i class="fa-solid fa-plus me-2" aria-hidden="true"></i>Create Category
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Categories List -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                <div class="card-header py-3 px-4 d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0">All Categories</h2>
                    <span class="badge bg-primary-subtle text-primary-emphasis rounded-pill px-3">
                        <?= count($categories) ?> total
                    </span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4 py-3">Category</th>
                                    <th class="py-3 text-center">Requests</th>
                                    <th class="py-3">Status</th>
                                    <th class="pe-4 py-3 text-end">Actions</th>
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
                                            <td class="ps-4">
                                                <div class="fw-bold"><?= Security::e($catName) ?></div>
                                                <?php if ($catDesc !== ''): ?>
                                                    <div class="small text-muted"><?= Security::e($catDesc) ?></div>
                                                <?php else: ?>
                                                    <div class="small text-muted fst-italic">No description</div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-secondary-subtle text-body rounded-pill px-3">
                                                    <?= $reqCount ?>
                                                </span>
                                            </td>
                                            <td><?= Badges::accountStatusBadge($catStatus) ?></td>
                                            <td class="pe-4 text-end text-nowrap">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-primary"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editCategoryModal<?= $catId ?>"
                                                        title="Edit category"
                                                    >
                                                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                        <span class="d-none d-sm-inline ms-1">Edit</span>
                                                    </button>

                                                    <form method="POST" action="../actions/manage_category.php" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="id" value="<?= $catId ?>">
                                                        <input type="hidden" name="status" value="<?= Security::e($nextStatus) ?>">
                                                        <button
                                                            type="submit"
                                                            class="btn btn-sm <?= $isActive ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                                            title="<?= $isActive ? 'Deactivate category' : 'Activate category' ?>"
                                                        >
                                                            <i class="fa-solid <?= $isActive ? 'fa-ban' : 'fa-circle-check' ?>" aria-hidden="true"></i>
                                                            <span class="d-none d-md-inline ms-1"><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                                                        </button>
                                                    </form>

                                                    <?php if ($reqCount > 0): ?>
                                                        <span
                                                            class="d-inline-block"
                                                            tabindex="0"
                                                            title="Cannot delete: referenced by <?= $reqCount ?> existing maintenance request<?= $reqCount === 1 ? '' : 's' ?>. Deactivate instead."
                                                        >
                                                            <button type="button" class="btn btn-sm btn-outline-danger" disabled aria-label="Delete disabled for category in use">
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
                                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete unused category" aria-label="Delete <?= Security::e($catName) ?>">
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
    </div>

    <!-- Edit Category Modals -->
    <?php foreach ($categories as $cat): ?>
        <?php
        $catId = (int) ($cat['id'] ?? 0);
        $catName = (string) ($cat['name'] ?? '');
        $catDesc = isset($cat['description']) && is_string($cat['description']) ? $cat['description'] : '';
        ?>
        <div class="modal fade" id="editCategoryModal<?= $catId ?>" tabindex="-1" aria-labelledby="editCategoryLabel<?= $catId ?>" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4">
                    <form method="POST" action="../actions/manage_category.php">
                        <input type="hidden" name="csrf_token" value="<?= Security::e($csrfToken) ?>">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" value="<?= $catId ?>">

                        <div class="modal-header">
                            <h3 class="modal-title h5 fw-bold" id="editCategoryLabel<?= $catId ?>">
                                <i class="fa-solid fa-pen-to-square me-2 text-primary" aria-hidden="true"></i>Edit Category
                            </h3>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="edit_name_<?= $catId ?>" class="form-label small fw-semibold text-muted">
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
                                <label for="edit_desc_<?= $catId ?>" class="form-label small fw-semibold text-muted">
                                    Description
                                </label>
                                <textarea
                                    class="form-control"
                                    id="edit_desc_<?= $catId ?>"
                                    name="description"
                                    rows="3"
                                    maxlength="255"
                                ><?= Security::e($catDesc) ?></textarea>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">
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
