<?php
require_once dirname(__DIR__, 2) . '/src/includes/auth.php';
requireSuperAdmin(); // Guard for super admin only

$id = $_GET['id'] ?? null;

if (!$id) {
    header("Location: users.php");
    exit();
}

require_once dirname(__DIR__, 2) . '/src/includes/header.php';

// Fetch user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    echo "<div class='container mt-5'><div class='alert alert-danger'>User not found.</div></div>";
    require_once dirname(__DIR__, 2) . '/src/includes/footer.php';
    exit();
}

$is_self = ($user['id'] == $_SESSION['user_id']);

// Aggregate user request stats
$stmt_stats = $pdo->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed
    FROM maintenance_requests WHERE user_id = ?");
$stmt_stats->execute([$id]);
$stats = $stmt_stats->fetch();

$completedProblems = [];
if ($user['role'] === 'maintenance') {
    $stmt_completed = $pdo->prepare("SELECT location, problem_type, description
                                     FROM maintenance_requests
                                     WHERE completed_by = ? AND status = 'Completed'
                                     ORDER BY id DESC");
    $stmt_completed->execute([$id]);
    $completedProblems = $stmt_completed->fetchAll();
}

$full_name = trim((string) $user['full_name']);
$name_parts = preg_split('/\s+/', $full_name);
$initials = '';
foreach ($name_parts as $part) {
    if ($part !== '') {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
}
$initials = mb_substr($initials, 0, 2);

$role_labels = [
    'student' => 'Student',
    'teacher' => 'Teacher',
    'staff' => 'Staff',
    'maintenance' => 'Maintenance',
    'admin' => 'Super Admin',
];
$role_label = $role_labels[$user['role']] ?? ucfirst($user['role']);

$total_requests = (int) ($stats['total'] ?? 0);
$pending_requests = (int) ($stats['pending'] ?? 0);
$completed_requests = (int) ($stats['completed'] ?? 0);
$completion_rate = $total_requests > 0
    ? (int) round(($completed_requests / $total_requests) * 100)
    : 0;
?>

<main class="container admin-user-page py-4 py-lg-5">
    <div class="admin-page-heading mb-4">
        <div>
            <nav aria-label="Breadcrumb">
                <ol class="breadcrumb admin-breadcrumb mb-2">
                    <li class="breadcrumb-item"><a href="users.php">User management</a></li>
                    <li class="breadcrumb-item active" aria-current="page">User profile</li>
                </ol>
            </nav>
            <h1 class="admin-page-title mb-1">Manage user</h1>
            <p class="text-secondary mb-0">Review account details, role access, and maintenance activity.</p>
        </div>
        <a href="users.php" class="btn admin-back-btn">
            <i class="fa-solid fa-arrow-left me-2"></i>Back to users
        </a>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show admin-alert" role="alert">
            <i class="fa-solid fa-circle-check me-2"></i><?= htmlspecialchars($_GET['success'], ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_GET['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show admin-alert" role="alert">
            <i class="fa-solid fa-circle-exclamation me-2"></i><?= htmlspecialchars($_GET['error'], ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-8">
            <section class="admin-profile-card card border-0">
                <div class="admin-profile-hero">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3 gap-sm-4">
                            <div class="admin-avatar" aria-hidden="true"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="min-w-0">
                                <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                                    <h2 class="admin-profile-name mb-0"><?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?></h2>
                                    <?php if ($is_self): ?>
                                        <span class="admin-self-badge">You</span>
                                    <?php endif; ?>
                                </div>
                                <a href="mailto:<?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>" class="admin-email">
                                    <i class="fa-solid fa-envelope me-2"></i><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </div>
                        </div>
                        <span class="admin-role-badge role-<?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($role_label, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                </div>

                <div class="admin-profile-body">
                    <div class="admin-section-heading">
                        <div>
                            <span class="admin-section-eyebrow">Activity overview</span>
                            <h3 class="h5 mb-0">Maintenance requests</h3>
                        </div>
                        <span class="admin-completion-pill"><?= $completion_rate ?>% completed</span>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-sm-4">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-total"><i class="fa-solid fa-layer-group"></i></div>
                                <div>
                                    <strong><?= $total_requests ?></strong>
                                    <span>Total requests</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-pending"><i class="fa-solid fa-clock"></i></div>
                                <div>
                                    <strong><?= $pending_requests ?></strong>
                                    <span>Pending</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="admin-stat-card">
                                <div class="admin-stat-icon admin-stat-icon-complete"><i class="fa-solid fa-circle-check"></i></div>
                                <div>
                                    <strong><?= $completed_requests ?></strong>
                                    <span>Completed</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="admin-account-meta">
                        <div>
                            <span>Account ID</span>
                            <strong>#<?= htmlspecialchars($user['id'], ENT_QUOTES, 'UTF-8') ?></strong>
                        </div>
                        <div>
                            <span>Registered</span>
                            <strong><?= date('F j, Y, g:i a', strtotime($user['created_at'])) ?></strong>
                        </div>
                    </div>

                    <?php if ($user['role'] === 'maintenance'): ?>
                        <div class="admin-completed-work">
                            <div class="admin-section-heading mb-3">
                                <div>
                                    <span class="admin-section-eyebrow">Work history</span>
                                    <h3 class="h5 mb-0">Completed by this worker</h3>
                                </div>
                                <span class="admin-completion-pill"><?= count($completedProblems) ?> completed</span>
                            </div>
                            <?php if (empty($completedProblems)): ?>
                                <p class="admin-empty-work mb-0">No completed problems recorded yet.</p>
                            <?php else: ?>
                                <div class="admin-work-list">
                                    <?php foreach ($completedProblems as $problem): ?>
                                        <article class="admin-work-item">
                                            <div class="d-flex justify-content-between align-items-start gap-3">
                                                <div>
                                                    <h4><?= htmlspecialchars($problem['location'], ENT_QUOTES, 'UTF-8') ?></h4>
                                                    <span><?= htmlspecialchars($problem['problem_type'], ENT_QUOTES, 'UTF-8') ?></span>
                                                </div>
                                                <span class="admin-work-status"><i class="fa-solid fa-check me-1"></i>Done</span>
                                            </div>
                                            <p class="mb-0 mt-2"><?= htmlspecialchars($problem['description'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <div class="col-lg-4">
            <section class="admin-action-card card border-0 mb-4">
                <div class="admin-action-header">
                    <div class="admin-action-icon"><i class="fa-solid fa-shield-halved"></i></div>
                    <div>
                        <span>Access control</span>
                        <h3 class="h5 mb-0">System role</h3>
                    </div>
                </div>
                <div class="p-4">
                    <form method="POST" action="../actions/update_user_role.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id" value="<?= htmlspecialchars($user['id'], ENT_QUOTES, 'UTF-8') ?>">
                        
                        <div class="mb-4">
                            <label for="role" class="form-label admin-form-label">Assigned role</label>
                            <select class="form-select admin-form-select" id="role" name="role" required <?= $is_self ? 'disabled' : '' ?>>
                                <option value="student" <?= $user['role'] === 'student' ? 'selected' : '' ?>>Student</option>
                                <option value="teacher" <?= $user['role'] === 'teacher' ? 'selected' : '' ?>>Teacher</option>
                                <option value="staff" <?= $user['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                                <option value="maintenance" <?= $user['role'] === 'maintenance' ? 'selected' : '' ?>>Maintenance Worker</option>
                                <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Super Admin</option>
                            </select>
                            <?php if ($is_self): ?>
                                <div class="admin-form-note"><i class="fa-solid fa-lock me-1"></i>You cannot change your own role.</div>
                            <?php endif; ?>
                        </div>
                        
                        <button type="submit" class="btn admin-primary-btn w-100" <?= $is_self ? 'disabled' : '' ?>>
                            <i class="fa-solid fa-check me-2"></i>Save role
                        </button>
                    </form>
                </div>
            </section>

            <section class="admin-danger-card card border-0">
                <div class="admin-danger-header">
                    <div>
                        <span>Permanent action</span>
                        <h3 class="h5 mb-0">Delete account</h3>
                    </div>
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <div class="p-4">
                    <p class="admin-danger-copy">Deleting this account also removes all maintenance requests submitted by the user.</p>
                    <form method="POST" action="../actions/delete_user.php" onsubmit="return confirm('Are you absolutely sure you want to delete this user? This action cannot be undone and will destroy all of their data.');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id" value="<?= htmlspecialchars($user['id'], ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn admin-danger-btn w-100" <?= $is_self ? 'disabled' : '' ?>>
                            <i class="fa-solid fa-trash-can me-2"></i>Delete user
                        </button>
                    </form>
                    <?php if ($is_self): ?>
                        <div class="admin-form-note text-center mt-3"><i class="fa-solid fa-lock me-1"></i>You cannot delete your own account.</div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once dirname(__DIR__, 2) . '/src/includes/footer.php'; ?>
