<?php
/**
 * MASMED Parcel Hub System
 * staff/parcel_search.php — Search and manage parcels
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'parcel_search';
$userRole    = getUserRole();

$pdo    = getDB();
$search = clean($_GET['search'] ?? '');
$status = clean($_GET['status'] ?? '');
$sort   = in_array($_GET['sort'] ?? '', ['tracking_number','arrived_at','status','courier']) ? $_GET['sort'] : 'arrived_at';
$dir    = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$page   = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];

if ($search) {
    $where[] = '(p.tracking_number LIKE :q1 OR u.full_name LIKE :q2 OR u.student_id LIKE :q3 OR p.courier LIKE :q4)';
    $params[':q1'] = "%{$search}%";
    $params[':q2'] = "%{$search}%";
    $params[':q3'] = "%{$search}%";
    $params[':q4'] = "%{$search}%";
}
if ($status && in_array($status, ['pending','stored','collected','unclaimed'])) {
    $where[]        = 'p.status = :st';
    $params[':st']  = $status;
}

$whereStr = implode(' AND ', $where);

$stC = $pdo->prepare(
    "SELECT COUNT(*) FROM parcels p JOIN users u ON p.student_id = u.user_id WHERE $whereStr"
);
$stC->execute($params);
$total = (int)$stC->fetchColumn();
$pag   = paginate($total, $page);

// Get the UNASSIGNED user ID
$unassignedId = (int)$pdo->query("SELECT user_id FROM users WHERE student_id = 'UNASSIGNED'")->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT p.parcel_id, p.tracking_number, p.courier, p.size, p.status, p.arrived_at, p.collected_at, p.student_id, p.description,
            u.full_name AS student_name, u.student_id AS student_matric,
            ls.slot_code,
            py.payment_status, py.total_amount
     FROM parcels p
     JOIN users u ON p.student_id = u.user_id
     LEFT JOIN locker_slots ls ON p.slot_id = ls.slot_id
     LEFT JOIN payments py ON p.parcel_id = py.parcel_id
     WHERE $whereStr
     ORDER BY p.{$sort} {$dir}
     LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$parcels = $stmt->fetchAll();

// Flash
$flashSuccess = getFlash('success');
$flashError   = getFlash('error');

$pageTitle = 'Search Parcels';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title"><i class="bi bi-search me-2"></i>Search Parcels</h1>
      <p class="page-subtitle"><?= $total ?> parcel(s) found</p>
    </div>
    <a href="<?= APP_URL ?>/staff/parcel_register.php" class="btn btn-primary">
      <i class="bi bi-plus-circle me-2"></i>Register Parcel
    </a>
  </div>

  <?php if ($flashSuccess): ?><div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= e($flashSuccess) ?></div><?php endif; ?>
  <?php if ($flashError):   ?><div class="alert alert-danger"><i class="bi bi-x-circle me-2"></i><?= e($flashError) ?></div><?php endif; ?>

  <!-- Search & Filters -->
  <div class="card-masmed mb-4">
    <div class="card-body">
      <form method="GET" id="searchForm" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="1">
        <div class="col-md-5">
          <label class="form-label small fw-600" for="searchInput">Search</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search text-green"></i></span>
            <input type="text" class="form-control" id="searchInput" name="search"
                   placeholder="Tracking, student name, matric, courier..."
                   value="<?= e($search) ?>"
                   autocomplete="off">
            <?php if ($search): ?>
              <a href="<?= APP_URL ?>/staff/parcel_search.php<?= $status ? '?status='.urlencode($status) : '' ?>"
                 class="btn btn-outline-secondary" title="Clear search">
                <i class="bi bi-x"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600" for="statusFilter">Status</label>
          <select class="form-select" id="statusFilter" name="status">
            <option value="">All</option>
            <?php foreach (['pending','stored','collected','unclaimed'] as $s): ?>
              <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-600" for="sortBy">Sort By</label>
          <select class="form-select" id="sortBy" name="sort">
            <option value="arrived_at" <?= $sort === 'arrived_at' ? 'selected' : '' ?>>Arrival Date</option>
            <option value="tracking_number" <?= $sort === 'tracking_number' ? 'selected' : '' ?>>Tracking</option>
            <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>Status</option>
            <option value="courier" <?= $sort === 'courier' ? 'selected' : '' ?>>Courier</option>
          </select>
        </div>
        <div class="col-md-1">
          <select class="form-select" name="dir" id="sortDir">
            <option value="desc" <?= $dir === 'DESC' ? 'selected' : '' ?>>↓</option>
            <option value="asc"  <?= $dir === 'ASC'  ? 'selected' : '' ?>>↑</option>
          </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-search me-1"></i>Search
          </button>
          <a href="<?= APP_URL ?>/staff/parcel_search.php" class="btn btn-outline-secondary" title="Reset filters">
            <i class="bi bi-x-circle"></i>
          </a>
        </div>
      </form>
    </div>
  </div>


  <!-- Results Table -->
  <div class="card-masmed">
    <div class="card-body p-0">
      <?php if (empty($parcels)): ?>
        <div class="empty-state">
          <div class="empty-state-icon">🔍</div>
          <h5>No Parcels Found</h5>
          <p>Try adjusting your search or filters.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table-masmed w-100">
            <thead>
              <tr>
                <th>Tracking Number</th>
                <th>Student</th>
                <th>Courier</th>
                <th>Locker</th>
                <th>Arrived</th>
                <th>Status</th>
                <th>Payment</th>
                <th>Days</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($parcels as $p):
                $pay     = calculatePayment($p['arrived_at']);
                $overdue = $pay['late_days'] > 0 && in_array($p['status'], ['stored','pending']);
              ?>
              <tr class="<?= $overdue ? 'table-warning' : '' ?>">
                <td>
                  <span class="fw-700"><?= e($p['tracking_number']) ?></span>
                </td>
                <td>
                  <?php if ($p['student_id'] == $unassignedId): ?>
                    <div class="fw-600 text-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i>Unverified Name</div>
                    <div class="small text-muted" title="<?= e($p['description']) ?>">
                      <?= e(mb_strimwidth($p['description'] ?? '', 0, 30, '...')) ?>
                    </div>
                  <?php else: ?>
                    <div class="fw-600"><?= e($p['student_name']) ?></div>
                    <div class="small text-muted"><?= e($p['student_matric']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= e($p['courier']) ?></td>
                <td><?= e($p['slot_code'] ?? '—') ?></td>
                <td class="small"><?= formatDate($p['arrived_at'], 'd M Y') ?></td>
                <td><span class="badge-status badge-<?= e($p['status']) ?>"><?= ucfirst($p['status']) ?></span></td>
                <td>
                  <?php if ($p['payment_status']): ?>
                    <span class="badge-status badge-<?= e($p['payment_status']) ?>"><?= ucfirst($p['payment_status']) ?></span>
                    <?php if ($overdue && $p['payment_status'] === 'pending'): ?>
                      <div class="small text-danger fw-600">RM <?= number_format($pay['total'], 2) ?></div>
                    <?php endif; ?>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td>
                  <span class="fw-700 <?= $overdue ? 'text-danger' : 'text-muted' ?>">
                    <?= $pay['days_held'] ?>d
                  </span>
                </td>
                <td class="actions d-flex gap-1">
                  <?php if ($p['student_id'] == $unassignedId && in_array($p['status'], ['stored','pending'])): ?>
                    <button class="btn btn-sm btn-outline-warning" onclick="assignParcelModal(<?= $p['parcel_id'] ?>, '<?= e($p['tracking_number']) ?>')" data-bs-toggle="tooltip" title="Link to Registered Student">
                      <i class="bi bi-person-plus-fill"></i>
                    </button>
                  <?php elseif (in_array($p['status'], ['stored','pending'])): ?>
                    <a href="<?= APP_URL ?>/staff/scan_qr.php?tracking=<?= urlencode($p['tracking_number']) ?>"
                       class="btn btn-sm btn-outline-success" data-bs-toggle="tooltip" title="Collect">
                      <i class="bi bi-box-arrow-right"></i>
                    </a>
                  <?php endif; ?>
                  <a href="<?= APP_URL ?>/staff/parcel_edit.php?id=<?= $p['parcel_id'] ?>"
                     class="btn btn-sm btn-outline-primary" data-bs-toggle="tooltip" title="Edit">
                    <i class="bi bi-pencil"></i>
                  </a>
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
            <li class="page-item <?= $pag['current'] <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="?page=<?= $pag['current']-1 ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>&sort=<?= $sort ?>&dir=<?= strtolower($dir) ?>">Prev</a>
            </li>
            <?php for ($i = 1; $i <= $pag['pages']; $i++): ?>
              <li class="page-item <?= $i === $pag['current'] ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>&sort=<?= $sort ?>&dir=<?= strtolower($dir) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
            <li class="page-item <?= $pag['current'] >= $pag['pages'] ? 'disabled' : '' ?>">
              <a class="page-link" href="?page=<?= $pag['current']+1 ?>&search=<?= urlencode($search) ?>&status=<?= $status ?>&sort=<?= $sort ?>&dir=<?= strtolower($dir) ?>">Next</a>
            </li>
          </ul></nav>
        </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

</div></div></div>

<!-- Assign Parcel Modal -->
<div class="modal fade" id="assignParcelModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST" action="<?= APP_URL ?>/api/parcel_assign.php">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-person-plus me-2 text-warning"></i>Link Parcel to Student</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p>You are about to assign parcel <strong id="assignTrackingNumber"></strong> to a registered student.</p>
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
          <input type="hidden" name="parcel_id" id="assignParcelId" value="">
          
          <div class="mb-3">
            <label class="form-label">Search Registered Student <span class="text-danger">*</span></label>
            <input type="hidden" name="new_student_id" id="newStudentId" required>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-search text-green"></i></span>
              <input type="text" class="form-control" id="modalStudentSearch" placeholder="Name or Matric..." autocomplete="off">
            </div>
            <div id="modalStudentSuggestions" class="list-group mt-1" style="position:absolute;z-index:1055;width:90%;"></div>
          </div>
          <div class="alert alert-info py-2 small mb-0">
            <i class="bi bi-info-circle me-1"></i>Once linked, the student will receive a notification and can view the parcel on their dashboard.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-warning fw-600">Assign & Notify Student</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// Student Data for Modal Autocomplete
const studentsData = <?= json_encode($pdo->query("SELECT user_id as id, student_id as matric, full_name as name, email FROM users WHERE role='student' AND status='active' AND student_id != 'UNASSIGNED'")->fetchAll(PDO::FETCH_ASSOC)) ?>;

function assignParcelModal(parcelId, trackingStr) {
  document.getElementById('assignParcelId').value = parcelId;
  document.getElementById('assignTrackingNumber').textContent = trackingStr;
  
  // Clear previous
  document.getElementById('modalStudentSearch').value = '';
  document.getElementById('newStudentId').value = '';
  document.getElementById('modalStudentSuggestions').innerHTML = '';
  
  new bootstrap.Modal(document.getElementById('assignParcelModal')).show();
}

// Modal Autocomplete Logic
const modSearch = document.getElementById('modalStudentSearch');
const modHidden = document.getElementById('newStudentId');
const modSugg   = document.getElementById('modalStudentSuggestions');

modSearch?.addEventListener('input', function() {
  const q = this.value.toLowerCase().trim();
  modSugg.innerHTML = '';
  modHidden.value = '';
  if (!q) return;

  const matches = studentsData.filter(s =>
    s.name.toLowerCase().includes(q) || s.matric.includes(q) || s.email.toLowerCase().includes(q)
  ).slice(0, 6);

  matches.forEach(s => {
    const item = document.createElement('a');
    item.href = '#';
    item.className = 'list-group-item list-group-item-action py-2';
    item.innerHTML = `<strong>${s.name}</strong> <span class="text-muted">${s.matric}</span><br><small class="text-muted">${s.email}</small>`;
    item.addEventListener('click', e => {
      e.preventDefault();
      modSearch.value = `${s.name} (${s.matric})`;
      modHidden.value = s.id;
      modSugg.innerHTML = '';
    });
    modSugg.appendChild(item);
  });
});
document.addEventListener('click', e => {
  if (modSugg && !modSugg.contains(e.target) && e.target !== modSearch) modSugg.innerHTML = '';
});
</script>
