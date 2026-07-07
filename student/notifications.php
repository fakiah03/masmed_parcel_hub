<?php
/**
 * MASMED Parcel Hub System
 * student/notifications.php — View and manage notifications
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('student');

$user        = getCurrentUser();
$userId      = getUserId();
$currentPage = 'notifications';

$pdo = getDB();

// Mark single notification as read via GET
if (isset($_GET['mark_read'])) {
    $nid  = (int)$_GET['mark_read'];
    $stmt = $pdo->prepare(
        'UPDATE notifications SET is_read = 1 WHERE notification_id = :id AND user_id = :uid'
    );
    $stmt->execute([':id' => $nid, ':uid' => $userId]);
}

// Mark all read via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read']) && validateCsrf()) {
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid')
        ->execute([':uid' => $userId]);
}

$unreadCount = getUnreadCount($userId);

// Filter
$filter = clean($_GET['filter'] ?? '');
$typeFilter = in_array($filter, ['parcel_arrived','reminder','collected','announcement']) ? $filter : '';

$where  = ['user_id = :uid'];
$params = [':uid' => $userId];
if ($typeFilter) { $where[] = 'type = :type'; $params[':type'] = $typeFilter; }
if (isset($_GET['unread'])) { $where[] = 'is_read = 0'; }
$whereStr = implode(' AND ', $where);

$page  = max(1, (int)($_GET['page'] ?? 1));
$stC   = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $whereStr");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
$pag   = paginate($total, $page, 20);

$stmt = $pdo->prepare(
    "SELECT * FROM notifications WHERE $whereStr ORDER BY created_at DESC LIMIT :lim OFFSET :off"
);
$stmt->bindValue(':lim', $pag['perPage'], PDO::PARAM_INT);
$stmt->bindValue(':off', $pag['offset'],  PDO::PARAM_INT);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$notifications = $stmt->fetchAll();

$iconMap = [
    'parcel_arrived' => ['bi-box-seam',    'arrived'],
    'reminder'       => ['bi-clock',        'reminder'],
    'collected'      => ['bi-check2-circle','collected'],
    'announcement'   => ['bi-megaphone',    'announcement'],
];

$pageTitle = 'Notifications';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">
<div class="container py-4" style="max-width:800px;">
  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h1 class="page-title">
        <i class="bi bi-bell me-2"></i>Notifications
        <?php if ($unreadCount > 0): ?>
          <span class="badge bg-danger ms-2"><?= $unreadCount ?></span>
        <?php endif; ?>
      </h1>
      <p class="page-subtitle">Stay updated on your parcels</p>
    </div>
    <?php if ($unreadCount > 0): ?>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
      <button name="mark_all_read" value="1" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-check-all me-1"></i>Mark All Read
      </button>
    </form>
    <?php endif; ?>
  </div>

  <!-- Filter Pills -->
  <div class="d-flex gap-2 mb-3 flex-wrap">
    <a href="<?= APP_URL ?>/student/notifications.php"
       class="btn btn-sm <?= !$typeFilter && !isset($_GET['unread']) ? 'btn-primary' : 'btn-outline-secondary' ?>">
      All
    </a>
    <a href="?filter=parcel_arrived"
       class="btn btn-sm <?= $typeFilter === 'parcel_arrived' ? 'btn-primary' : 'btn-outline-secondary' ?>">
      📦 Arrived
    </a>
    <a href="?filter=reminder"
       class="btn btn-sm <?= $typeFilter === 'reminder' ? 'btn-warning' : 'btn-outline-secondary' ?>">
      ⏰ Reminders
    </a>
    <a href="?filter=collected"
       class="btn btn-sm <?= $typeFilter === 'collected' ? 'btn-success' : 'btn-outline-secondary' ?>">
      ✅ Collected
    </a>
    <a href="?filter=announcement"
       class="btn btn-sm <?= $typeFilter === 'announcement' ? 'btn-info text-white' : 'btn-outline-secondary' ?>">
      📢 Announcements
    </a>
    <a href="?unread=1"
       class="btn btn-sm <?= isset($_GET['unread']) ? 'btn-danger' : 'btn-outline-secondary' ?>">
      🔴 Unread
    </a>
  </div>

  <div class="card-masmed">
    <?php if (empty($notifications)): ?>
      <div class="empty-state">
        <div class="empty-state-icon">🔔</div>
        <h5>No Notifications</h5>
        <p>You're all caught up!</p>
      </div>
    <?php else: ?>
      <?php foreach ($notifications as $notif):
        [$icon, $cls] = $iconMap[$notif['type']] ?? ['bi-bell', 'announcement'];
      ?>
      <div class="notification-item <?= $notif['is_read'] ? '' : 'unread' ?>"
           id="notif-<?= $notif['notification_id'] ?>"
           onclick="markNotifRead(<?= $notif['notification_id'] ?>, this)">
        <?php if (!$notif['is_read']): ?>
          <div style="width:8px;height:8px;background:var(--forest-green);border-radius:50%;margin-top:.5rem;flex-shrink:0;"></div>
        <?php endif; ?>
        <div class="notification-icon <?= $cls ?>">
          <i class="bi <?= $icon ?>"></i>
        </div>
        <div style="flex:1;min-width:0;">
          <div class="notification-title"><?= e($notif['title']) ?></div>
          <div class="notification-msg"><?= e($notif['message']) ?></div>
          <div class="notification-time">
            <i class="bi bi-clock me-1"></i><?= formatDate($notif['created_at']) ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- Pagination -->
      <?php if ($pag['pages'] > 1): ?>
      <div class="p-3 border-top">
        <nav><ul class="pagination mb-0">
          <?php for ($i = 1; $i <= $pag['pages']; $i++): ?>
            <li class="page-item <?= $i === $pag['current'] ? 'active' : '' ?>">
              <a class="page-link" href="?page=<?= $i ?>&filter=<?= $typeFilter ?>">
                <?= $i ?>
              </a>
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
