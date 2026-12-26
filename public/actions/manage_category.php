<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/includes/auth.php';

use CampusFix\Helpers\Logger;
use CampusFix\Helpers\Security;
use CampusFix\Helpers\Validator;
use CampusFix\Services\CategoryService;

requireSuperAdmin();

$redirectUrl = BASE_URL . '/admin/categories.php';

if (!Security::isPost()) {
    Security::safeRedirect($redirectUrl);
}

$csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
verifyCsrfToken($csrfToken);

$action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

try {
    $categoryService = new CategoryService($pdo);

    if ($action === 'create') {
        $name = isset($_POST['name']) && is_string($_POST['name']) ? $_POST['name'] : '';
        $description = isset($_POST['description']) && is_string($_POST['description']) ? $_POST['description'] : null;
        $res = $categoryService->create($name, $description);

        if ($res['ok']) {
            Security::clearOldInput();
            $_SESSION['flash_success'] = 'Category created successfully.';
        } else {
            Security::flashOldInput($_POST);
            $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to create category.');
        }
    } elseif ($action === 'update') {
        $id = Validator::positiveInt($_POST['id'] ?? null);
        if ($id === null) {
            Security::flashOldInput($_POST);
            $_SESSION['flash_error'] = 'Invalid category ID.';
        } else {
            $name = isset($_POST['name']) && is_string($_POST['name']) ? $_POST['name'] : '';
            $description = isset($_POST['description']) && is_string($_POST['description']) ? $_POST['description'] : null;
            $res = $categoryService->update($id, $name, $description);

            if ($res['ok']) {
                Security::clearOldInput();
                $_SESSION['flash_success'] = 'Category updated successfully.';
            } else {
                Security::flashOldInput($_POST);
                $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update category.');
            }
        }
    } elseif ($action === 'toggle_status') {
        $id = Validator::positiveInt($_POST['id'] ?? null);
        $status = isset($_POST['status']) && is_string($_POST['status']) ? trim($_POST['status']) : '';
        if ($id === null) {
            $_SESSION['flash_error'] = 'Invalid category ID.';
        } else {
            $res = $categoryService->setStatus($id, $status);

            if ($res['ok']) {
                $_SESSION['flash_success'] = $status === 'active'
                    ? 'Category activated successfully.'
                    : 'Category deactivated successfully.';
            } else {
                $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to update category status.');
            }
        }
    } elseif ($action === 'delete') {
        $id = Validator::positiveInt($_POST['id'] ?? null);
        if ($id === null) {
            $_SESSION['flash_error'] = 'Invalid category ID.';
        } else {
            $res = $categoryService->deleteIfUnused($id);

            if ($res['ok']) {
                $_SESSION['flash_success'] = 'Category deleted successfully.';
            } else {
                $_SESSION['flash_error'] = (string) ($res['error'] ?? 'Unable to delete category.');
            }
        }
    } else {
        $_SESSION['flash_error'] = 'Invalid category action.';
    }
} catch (\Throwable $e) {
    Logger::exception($e, 'actions/manage_category');
    $_SESSION['flash_error'] = 'An unexpected error occurred while managing categories.';
}

Security::safeRedirect($redirectUrl);
