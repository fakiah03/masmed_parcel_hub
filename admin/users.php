<?php
/**
 * MASMED Parcel Hub System
 * admin/users.php — Full CRUD user management
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'users';
$userRole    = 'admin';

$pdo    = getDB();
$search = clean($_GET['search'] ?? '');
$role   = clean($_GET['role']   ?? '');
$status = clean($_GET['status'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));

// ── Handle Quick Status Toggle ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);

    if ($uid && $uid !== $userId) {
        if ($action === 'activate')  $pdo->prepare("UPDATE users SET status = 'active' WHERE user_id = :id")->execute([':id' => $uid]);
        if ($action === 'suspend')   $pdo->prepare("UPDATE users SET status = 'suspended' WHERE user_id = :id")->execute([':id' => $uid]);
        if ($action === 'deactivate')$pdo->prepare("UPDATE users SET status = 'inactive' WHERE user_id = :id")->execute([':id' => $uid]);
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM users WHERE user_id = :id')->execute([':id' => $uid]);
            logActivity('user_deleted', "Admin deleted user ID {$uid}.");
        }
        if (in_array($action, ['activate','suspend','deactivate'])) {
            logActivity('user_status_changed', "Admin changed user ID {$uid} status to {$action}.");
        }
        header('Location: ' . APP_URL . '/admin/users.php?' . http_build_query(['search'=>$search,'role'=>$role,'status'=>$status,'page'=>$page]));
        exit;
    }
}

// ── Build Query ──────────────────────────────────────────────
$where  = ['1=1'];
$params = [];
if ($search) {
    $where[] = '(full_name LIKE :q1 OR email LIKE :q2 OR student_id LIKE :q3)';
    $params[':q1'] = "%{$search}%";
    $params[':q2'] = "%{$search}%";
    $params[':q3'] = "%{$search}%";
}
if ($role && in_array($role, ['student','staff','admin']))   { $where[] = 'role = :role';   $params[':role']   = $role; }
if ($status && in_array($status, ['active','inactive','suspended'])) { $where[] = 'status = :status'; $params[':status'] = $status; }
$whereStr = implode(' AND ', $where);

$stC = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $whereStr");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
$pag   = paginate($total, $page);

$stmt = $pdo->prepare(
    "SELECT user_id, student_id, full_name, email, phone, role, status, created_at, last_login
     FROM users WHERE $whereStr ORDER BY created_at DESC LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$users = $stmt->fetchAll();

$flashSuccess = getFlash('success');
$pageTitle    = 'Manage Users';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-people me-2"></i>Manage Users</h1>
      <p class="page-subtitle"><?= $total ?> user(s) found</p>
    </div>
    <a href="<?= APP_URL ?>/admin/user_edit.php?action=add" class="btn btn-primary">
      <i class="bi bi-person-plus me-2"></i>Add User
    </a>
  </div>

  <?php if ($flashSuccess): ?><div class="alert alert-success alert-auto-dismiss"><i class="bi bi-check-circle-fill me-2"></i><?= e($flashSuccess) ?></div><?php endif; ?>

  <!-- Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="1">
        <div class="col-md-4">
          <label class="form-label small fw-600">Search</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search text-green"></i></span>
            <input type="text" class="form-control" name="search"
                   placeholder="Name, email, matric..." value="<?= e($search) ?>">
          </div>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Role</label>
          <select class="form-select" name="role">
            <option value="">All Roles</option>
            <option value="student" <?= $role === 'student' ? 'selected' : '' ?>>Student</option>
            <option value="staff"   <?= $role === 'staff'   ? 'selected' : '' ?>>Staff</option>
            <option value="admin"   <?= $role === 'admin'   ? 'selected' : '' ?>>Admin</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600">Status</label>
          <select class="form-select" name="status">
            <option value="">All</option>
            <option value="active"    <?= $status === 'active'    ? 'selected' : '' ?>>Active</option>
            <option value="inactive"  <?= $status === 'inactive'  ? 'selected' : '' ?>>Inactive</option>
            <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option>
          </select>
        </div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary w-100">Filter</button></div>
        <div class="col-md-2"><a href="<?= APP_URL ?>/admin/users.php" class="btn btn-outline-secondary w-100">Clear</a></div>
      </form>
    </div>
  </div>

  <!-- Table -->
  <div class="card-masmed">
    <div class="card-body p-0">
      <?php if (empty($users)): ?>
        <div class="empty-state"><div class="empty-state-icon">👥</div><h5>No Users Found</h5></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr>
                <th>#</th><th>Name</th><th>Email</th><th>Role</th>
                <th>Status</th><th>Last Login</th><th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
              <tr>
                <td class="text-muted small"><?= $u['student_id'] ?: $u['user_id'] ?></td>
                <td>
                  <div class="fw-700"><?= e($u['full_name']) ?></div>
                  <div class="small text-muted"><?= e($u['phone'] ?? '') ?></div>
                </td>
                <td class="small"><?= e($u['email']) ?></td>
                <td><span class="badge-status badge-<?= e($u['role']) ?>"><?= ucfirst($u['role']) ?></span></td>
                <td><span class="badge-status badge-<?= e($u['status']) ?>"><?= ucfirst($u['status']) ?></span></td>
                <td class="small text-muted"><?= $u['last_login'] ? formatDate($u['last_login'], 'd M Y') : 'Never' ?></td>
                <td class="actions">
                  <a href="<?= APP_URL ?>/admin/user_edit.php?id=<?= $u['user_id'] ?>"
                     class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="tooltip" title="Edit">
                    <i class="bi bi-pencil"></i>
                  </a>
                  <?php if ($u['user_id'] !== $userId): ?>
                    <?php if ($u['status'] !== 'active'): ?>
                    <form method="POST" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                      <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                      <button name="action" value="activate" class="btn btn-sm btn-outline-success me-1" data-bs-toggle="tooltip" title="Activate">
                        <i class="bi bi-check-circle"></i>
                      </button>
                    </form>
                    <?php else: ?>
                    <form method="POST" class="d-inline">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                      <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                      <button name="action" value="suspend" class="btn btn-sm btn-outline-warning me-1" data-bs-toggle="tooltip" title="Suspend">
                        <i class="bi bi-slash-circle"></i>
                      </button>
                    </form>
                    <?php endif; ?>
                    <form method="POST" class="d-inline"
                          onsubmit="return confirm('Delete user <?= e(addslashes($u['full_name'])) ?>? This cannot be undone.');">
                      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                      <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                      <button name="action" value="delete" class="btn btn-sm btn-outline-danger" data-bs-toggle="tooltip" title="Delete">
                        <i class="bi bi-trash3"></i>
                      </button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <?php if ($pag['pages'] > 1): ?>
        <div class="p-3 border-top">
          <nav><ul class="pagination mb-0">
            <?php for ($i = 1; $i <= $pag['pages']; $i++): ?>
              <li class="page-item <?= $i === $pag['current'] ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&role=<?= $role ?>&status=<?= $status ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
          </ul></nav>
        </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
