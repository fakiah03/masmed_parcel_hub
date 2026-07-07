<?php
/**
 * MASMED Parcel Hub System
 * admin/lockers.php — Manage locker slots with visual grid
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'lockers';
$userRole    = 'admin';
$pdo         = getDB();

// ── Quick Status Change ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && validateCsrf()) {
    $action = $_POST['action'] ?? '';
    $sid    = (int)($_POST['slot_id'] ?? 0);
    if ($sid) {
        if ($action === 'set_available')  $pdo->prepare("UPDATE locker_slots SET status = 'available'  WHERE slot_id = :id")->execute([':id' => $sid]);
        if ($action === 'set_defective')  $pdo->prepare("UPDATE locker_slots SET status = 'defective'  WHERE slot_id = :id")->execute([':id' => $sid]);
        if ($action === 'set_reserved')   $pdo->prepare("UPDATE locker_slots SET status = 'reserved'   WHERE slot_id = :id")->execute([':id' => $sid]);
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM locker_slots WHERE slot_id = :id AND status != "occupied"')->execute([':id' => $sid]);
            logActivity('locker_deleted', "Admin deleted locker slot ID {$sid}.");
        }
        if (in_array($action, ['set_available','set_defective','set_reserved'])) {
            logActivity('locker_status_changed', "Admin changed locker {$sid} to {$action}.");
        }
        header('Location: ' . APP_URL . '/admin/lockers.php');
        exit;
    }
}

// ── Summary Stats ────────────────────────────────────────────
$summaryStmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM locker_slots GROUP BY status");
$summary = [];
foreach ($summaryStmt->fetchAll() as $row) $summary[$row['status']] = $row['cnt'];

// ── List Lockers ─────────────────────────────────────────────
$filter = clean($_GET['filter'] ?? '');
$size   = clean($_GET['size']   ?? '');
$where  = ['1=1'];
$params = [];
if ($filter && in_array($filter, ['available','occupied','defective','reserved'])) {
    $where[] = 'status = :st'; $params[':st'] = $filter;
}
if ($size && in_array($size, ['small','medium','large'])) {
    $where[] = 'size = :sz'; $params[':sz'] = $size;
}
$whereStr = implode(' AND ', $where);
$lockers = $pdo->prepare("SELECT * FROM locker_slots WHERE $whereStr ORDER BY slot_code ASC");
$lockers->execute($params);
$lockers = $lockers->fetchAll();

$flashSuccess = getFlash('success');
$pageTitle    = 'Manage Lockers';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-grid-3x3-gap me-2"></i>Locker Slots</h1>
      <p class="page-subtitle"><?= count($lockers) ?> locker(s) displayed</p>
    </div>
    <a href="<?= APP_URL ?>/admin/locker_edit.php?action=add" class="btn btn-primary">
      <i class="bi bi-plus-circle me-2"></i>Add Locker
    </a>
  </div>

  <?php if ($flashSuccess): ?><div class="alert alert-success alert-auto-dismiss"><i class="bi bi-check-circle-fill me-2"></i><?= e($flashSuccess) ?></div><?php endif; ?>

  <!-- Summary -->
  <div class="row g-3 mb-4">
    <?php foreach ([
      'available' => ['success', 'Available', 'bi-check-circle'],
      'occupied'  => ['info',    'Occupied',  'bi-lock'],
      'defective' => ['danger',  'Defective', 'bi-x-circle'],
      'reserved'  => ['warning', 'Reserved',  'bi-clock'],
    ] as $st => [$col, $lbl, $icon]): ?>
    <div class="col-6 col-md-3">
      <a href="?filter=<?= $st ?>" class="stat-card <?= $col ?> text-decoration-none">
        <div class="stat-icon <?= $col ?>"><i class="bi <?= $icon ?>"></i></div>
        <div>
          <div class="stat-label"><?= $lbl ?></div>
          <div class="stat-value"><?= $summary[$st] ?? 0 ?></div>
        </div>
      </a>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
        <div>
          <label class="form-label small fw-600">Status</label>
          <select class="form-select form-select-sm" name="filter" style="min-width:130px;">
            <option value="">All Status</option>
            <?php foreach (['available','occupied','defective','reserved'] as $s): ?>
              <option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label small fw-600">Size</label>
          <select class="form-select form-select-sm" name="size" style="min-width:110px;">
            <option value="">All Sizes</option>
            <?php foreach (['small','medium','large'] as $s): ?>
              <option value="<?= $s ?>" <?= $size === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        <a href="<?= APP_URL ?>/admin/lockers.php" class="btn btn-outline-secondary btn-sm">Clear</a>
      </form>
    </div>
  </div>

  <!-- Locker Grid -->
  <?php if (empty($lockers)): ?>
    <div class="card-masmed"><div class="empty-state"><div class="empty-state-icon">🗄</div><h5>No Lockers Found</h5></div></div>
  <?php else: ?>
  <div class="locker-grid mb-4">
    <?php foreach ($lockers as $lock): ?>
    <div class="locker-cell <?= e($lock['status']) ?>"
         data-bs-toggle="modal" data-bs-target="#lockerModal"
         data-id="<?= $lock['slot_id'] ?>"
         data-code="<?= e($lock['slot_code']) ?>"
         data-status="<?= e($lock['status']) ?>"
         data-location="<?= e($lock['location']) ?>"
         data-size="<?= e($lock['size']) ?>">
      <div class="locker-cell-icon">
        <?= match($lock['status']) {
          'available' => '🟢',
          'occupied'  => '🔒',
          'defective' => '🔴',
          'reserved'  => '🟡',
          default     => '⬜',
        } ?>
      </div>
      <div class="locker-cell-code"><?= e($lock['slot_code']) ?></div>
      <div class="locker-cell-size"><?= $lock['size'] ?></div>
      <span class="badge-status badge-<?= e($lock['status']) ?> mt-1"><?= ucfirst($lock['status']) ?></span>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

</div></div></div>

<!-- Locker Detail Modal -->
<div class="modal fade" id="lockerModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Locker <span id="mCode"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="mb-1"><strong>Size:</strong> <span id="mSize" class="text-capitalize"></span></p>
        <p class="mb-1"><strong>Location:</strong> <span id="mLocation"></span></p>
        <p class="mb-3"><strong>Status:</strong> <span id="mStatus"></span></p>
      </div>
      <div class="modal-footer flex-column gap-2">
        <a id="mEditBtn" href="#" class="btn btn-primary w-100">
          <i class="bi bi-pencil me-2"></i>Edit Locker
        </a>
        <div class="d-flex gap-2 w-100">
          <form method="POST" class="flex-grow-1">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="slot_id" id="mSlotId">
            <button name="action" value="set_available" class="btn btn-outline-success w-100 btn-sm">
              ✅ Set Available
            </button>
          </form>
          <form method="POST" class="flex-grow-1">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="slot_id" id="mSlotId2">
            <button name="action" value="set_defective" class="btn btn-outline-danger w-100 btn-sm">
              🔴 Defective
            </button>
          </form>
        </div>
        <form method="POST" class="w-100"
              onsubmit="return confirm('Delete this locker slot?')">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
          <input type="hidden" name="slot_id" id="mSlotId3">
          <button name="action" value="delete" class="btn btn-outline-danger w-100 btn-sm">
            <i class="bi bi-trash3 me-1"></i>Delete
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
document.getElementById('lockerModal')?.addEventListener('show.bs.modal', e => {
  const el = e.relatedTarget;
  const id   = el.dataset.id;
  const code = el.dataset.code;
  document.getElementById('mCode').textContent     = code;
  document.getElementById('mSize').textContent     = el.dataset.size;
  document.getElementById('mLocation').textContent = el.dataset.location;
  document.getElementById('mStatus').innerHTML     = `<span class="badge-status badge-${el.dataset.status}">${el.dataset.status}</span>`;
  document.getElementById('mEditBtn').href         = `<?= APP_URL ?>/admin/locker_edit.php?id=${id}`;
  ['mSlotId','mSlotId2','mSlotId3'].forEach(i => document.getElementById(i).value = id);
});
</script>
