<?php
/**
 * MASMED Parcel Hub System
 * admin/notifications.php — Broadcast announcements to users
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole('admin');

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'notifications';
$userRole    = 'admin';
$pdo         = getDB();

$errors  = [];
$success = '';

// ── Send Broadcast Notification ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_notification']) && validateCsrf()) {
    $title   = trim($_POST['title']   ?? '');
    $message = trim($_POST['message'] ?? '');
    $target  = clean($_POST['target'] ?? '');
    $type    = 'announcement';

    if (empty($title))   $errors[] = 'Title is required.';
    if (empty($message)) $errors[] = 'Message is required.';

    if (empty($errors)) {
        if ($target === 'all') {
            $uids = $pdo->query('SELECT user_id FROM users WHERE status = "active"')->fetchAll(PDO::FETCH_COLUMN);
        } elseif (in_array($target, ['student','staff'])) {
            $uids = $pdo->prepare('SELECT user_id FROM users WHERE role = :r AND status = "active"');
            $uids->execute([':r' => $target]);
            $uids = $uids->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $uids = [];
        }

        $count = 0;
        foreach ($uids as $uid) {
            sendNotification((int)$uid, $title, $message, $type);
            $count++;
        }

        logActivity('broadcast_notification', "Admin sent announcement '{$title}' to {$count} users ({$target}).");
        $success = "Announcement sent to {$count} user(s) successfully.";
    }
}

// ── Recent Announcements ─────────────────────────────────────
$recent = $pdo->query(
    "SELECT n.*, COUNT(DISTINCT n2.notification_id) as total_sent,
            SUM(n2.is_read = 1) as total_read
     FROM notifications n
     LEFT JOIN notifications n2 ON n.title = n2.title AND n.type = 'announcement'
     WHERE n.type = 'announcement'
     GROUP BY n.notification_id
     ORDER BY n.created_at DESC LIMIT 10"
)->fetchAll();

$pageTitle = 'Send Notifications';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper" style="max-width:900px;">

  <div class="page-header">
    <h1 class="page-title"><i class="bi bi-megaphone me-2"></i>Broadcast Notifications</h1>
    <p class="page-subtitle">Send announcements to students, staff, or all users</p>
  </div>

  <?php if ($errors): ?>
    <div class="alert alert-danger">
      <?php foreach ($errors as $e): ?><i class="bi bi-x-circle me-2"></i><?= e($e) ?><br><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert-success alert-auto-dismiss"><i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Compose Form -->
    <div class="col-lg-6">
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-pencil-square me-2"></i>Compose Announcement</div>
        <div class="card-body">
          <form method="POST" class="needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
            <div class="mb-3">
              <label class="form-label">Target Audience <span class="text-danger">*</span></label>
              <select class="form-select" name="target" required>
                <option value="all">📢 All Users (Students + Staff)</option>
                <option value="student">🎓 Students Only</option>
                <option value="staff">👤 Staff Only</option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Notification Title <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="title"
                     placeholder="e.g. System Maintenance, Important Notice"
                     maxlength="120" required>
              <div class="invalid-feedback">Title is required.</div>
            </div>
            <div class="mb-4">
              <label class="form-label">Message <span class="text-danger">*</span></label>
              <textarea class="form-control" name="message" rows="5"
                        placeholder="Type your announcement here..."
                        required></textarea>
              <div class="invalid-feedback">Message is required.</div>
            </div>
            <button type="submit" name="send_notification" value="1" class="btn btn-primary w-100 btn-lg">
              <i class="bi bi-send me-2"></i>Send Announcement
            </button>
          </form>
        </div>
      </div>
    </div>

    <!-- Recent Announcements -->
    <div class="col-lg-6">
      <div class="card-masmed">
        <div class="card-header"><i class="bi bi-clock-history me-2"></i>Recent Announcements</div>
        <div class="card-body p-0">
          <?php if (empty($recent)): ?>
            <div class="empty-state"><div class="empty-state-icon">📢</div><h5>No Announcements Yet</h5></div>
          <?php else: ?>
            <?php foreach ($recent as $notif): ?>
            <div class="notification-item">
              <div class="notification-icon announcement"><i class="bi bi-megaphone"></i></div>
              <div style="flex:1;min-width:0;">
                <div class="notification-title"><?= e($notif['title']) ?></div>
                <div class="notification-msg"><?= e(mb_substr($notif['message'], 0, 90)) ?>...</div>
                <div class="notification-time">
                  <i class="bi bi-clock me-1"></i><?= formatDate($notif['created_at']) ?>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
document.querySelectorAll('form.needs-validation').forEach(f => {
  f.addEventListener('submit', e => { if (!f.checkValidity()) { e.preventDefault(); e.stopPropagation(); } f.classList.add('was-validated'); });
});
</script>
