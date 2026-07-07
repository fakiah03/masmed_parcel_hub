<?php
/**
 * MASMED Parcel Hub System
 * staff/scan_qr.php — Scan student QR code for collection
 * Redesigned Modern Layout
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireRole(['staff', 'admin']);

$user        = getCurrentUser();
$userId      = getUserId();
$unreadCount = getUnreadCount($userId);
$currentPage = 'scan_qr';
$userRole    = getUserRole();

// Fetch Dashboard Statistics
$pdo = getDB();
$statToday = (int)$pdo->query("SELECT COUNT(*) FROM parcels WHERE status='collected' AND DATE(collected_at) = CURDATE()")->fetchColumn();
$statPending = (int)$pdo->query("SELECT COUNT(*) FROM parcels WHERE status IN ('stored','pending')")->fetchColumn();
$statProblem = (int)$pdo->query("SELECT COUNT(*) FROM parcels WHERE status = 'unclaimed'")->fetchColumn();

$pageTitle = 'Scan QR / Collect Parcel';
include __DIR__ . '/../includes/header.php';
?>

<style>
/* Modern UI Improvements */
.modern-stat-card {
    background: #FFFFFF;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    display: flex;
    align-items: center;
    gap: 15px;
    border: 1px solid #E5E7EB;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.modern-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
}
.modern-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}
.stat-icon-green { background: #E8F5E9; color: #2E7D32; }
.stat-icon-warning { background: #FFF3E0; color: #F57C00; }
.stat-icon-danger { background: #FFEBEE; color: #D32F2F; }

.modern-stat-value { font-size: 24px; font-weight: 800; color: #1F2937; line-height: 1.2; }
.modern-stat-label { font-size: 13px; font-weight: 600; color: #6B7280; text-transform: uppercase; letter-spacing: 0.5px; }

.scanner-box {
    background: #F7F9F5;
    border: 2px dashed #43A047;
    border-radius: 16px;
    padding: 40px 20px;
    text-align: center;
    margin-bottom: 25px;
    transition: all 0.3s ease;
}
.scanner-box:hover {
    background: #F1F8EE;
    border-color: #2E7D32;
}
.scanner-box i.scanner-icon { 
    font-size: 64px; 
    color: #2E7D32; 
    margin-bottom: 15px; 
    display: inline-block; 
    animation: scanPulse 2s infinite; 
}
.scanner-box h4 { font-weight: 700; color: #2E7D32; margin-bottom: 8px; }
.scanner-box p { color: #6B7280; font-size: 14px; margin-bottom: 0; }

.btn-modern-primary {
    background: #2E7D32;
    color: #fff;
    border: none;
    border-radius: 8px;
    padding: 10px 20px;
    font-weight: 600;
    transition: all 0.2s;
    box-shadow: 0 4px 6px rgba(46, 125, 50, 0.2);
}
.btn-modern-primary:hover {
    background: #1B5E20;
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(46, 125, 50, 0.3);
    color: #fff;
}

.input-modern {
    border-radius: 8px;
    border: 1px solid #D1D5DB;
    padding: 12px 15px;
    font-size: 15px;
}
.input-modern:focus {
    border-color: #2E7D32;
    box-shadow: 0 0 0 3px rgba(46, 125, 50, 0.2);
}

.empty-state-box {
    background: #FFFFFF;
    border-radius: 16px;
    border: 1px solid #E5E7EB;
    height: 100%;
    min-height: 400px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: #9CA3AF;
    text-align: center;
    padding: 40px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.02);
}
.empty-state-box i { font-size: 48px; margin-bottom: 15px; color: #D1D5DB; }
.empty-state-box h5 { color: #6B7280; font-weight: 600; }

#qrResult .card-masmed {
    border-radius: 16px;
    border: 1px solid #E5E7EB;
    box-shadow: 0 8px 25px rgba(0,0,0,0.05);
    overflow: hidden;
    animation: fadeScaleIn 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}

@keyframes fadeScaleIn {
    0% { opacity: 0; transform: scale(0.95) translateY(10px); }
    100% { opacity: 1; transform: scale(1) translateY(0); }
}
@keyframes scanPulse {
    0% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.05); opacity: 0.8; }
    100% { transform: scale(1); opacity: 1; }
}
</style>

<div class="d-flex">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<div class="main-with-sidebar flex-grow-1">
<div class="page-wrapper">

  <!-- Header -->
  <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom pb-3 mb-4">
    <div>
      <h1 class="page-title mb-1"><i class="bi bi-qr-code-scan me-2"></i>Scan QR / Collect Parcel</h1>
      <p class="page-subtitle mb-0">Process student collections instantly.</p>
    </div>
    <a href="<?= APP_URL ?>/staff/parcel_search.php" class="btn btn-outline-primary rounded-pill px-4">
      <i class="bi bi-search me-2"></i>Search Parcel
    </a>
  </div>

  <!-- Statistics Row -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="modern-stat-card">
        <div class="modern-stat-icon stat-icon-green"><i class="bi bi-box2-heart"></i></div>
        <div>
          <div class="modern-stat-value"><?= number_format($statToday) ?></div>
          <div class="modern-stat-label">Collected Today</div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="modern-stat-card">
        <div class="modern-stat-icon stat-icon-warning"><i class="bi bi-hourglass-split"></i></div>
        <div>
          <div class="modern-stat-value"><?= number_format($statPending) ?></div>
          <div class="modern-stat-label">Pending Collection</div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="modern-stat-card">
        <div class="modern-stat-icon stat-icon-danger"><i class="bi bi-exclamation-triangle"></i></div>
        <div>
          <div class="modern-stat-value"><?= number_format($statProblem) ?></div>
          <div class="modern-stat-label">Problem Parcels</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Main 2-Column Layout -->
  <div class="row g-4">
    
    <!-- Left Column: Scanner -->
    <div class="col-lg-5">
      <div class="card-masmed h-100" style="border-radius:16px; border:1px solid #E5E7EB; box-shadow:0 4px 15px rgba(0,0,0,0.02);">
        <div class="card-body p-4">
          
          <div class="scanner-box">
            <i class="bi bi-qr-code-scan scanner-icon"></i>
            <h4>QR Scanner</h4>
            <p>Place QR code inside frame or scan barcode</p>
          </div>

          <form id="manualQrForm" onsubmit="handleUnifiedSubmit(event)" class="needs-validation" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
            <label class="form-label fw-600 text-muted small text-uppercase">QR Token / Tracking Number</label>
            <div class="input-group mb-3">
              <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-keyboard"></i></span>
              <input type="text" class="form-control input-modern border-start-0 ps-0" id="unifiedInput"
                     placeholder="e.g. MY1234567890"
                     autofocus required autocomplete="off">
            </div>
            <button type="submit" class="btn btn-modern-primary w-100">
              <i class="bi bi-upc-scan me-2"></i>Validate Parcel
            </button>
          </form>

        </div>
      </div>
    </div>

    <!-- Right Column: Parcel Details -->
    <div class="col-lg-7">
      <div id="qrResult" class="h-100">
        <!-- Initial Empty State -->
        <div class="empty-state-box">
          <i class="bi bi-inboxes"></i>
          <h5>No parcel selected</h5>
          <p class="mb-0">Scan a QR code or enter a tracking number to view details and process collection.</p>
        </div>
      </div>
    </div>

  </div>

</div></div></div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
// Auto-load if tracking is in URL
document.addEventListener('DOMContentLoaded', () => {
  const params = new URLSearchParams(window.location.search);
  const track = params.get('tracking');
  if (track) {
    document.getElementById('unifiedInput').value = track;
    lookupByTracking(track);
  }
});

async function handleUnifiedSubmit(e) {
  e.preventDefault();
  const input = document.getElementById('unifiedInput');
  const token = input.value.trim();
  if (!token) { input.focus(); return; }
  
  // QR tokens in this system are 64 char hex strings, while tracking numbers are shorter.
  // If it's long enough, treat as QR, else treat as Tracking Number.
  if (token.length > 30) {
    await validateAndDisplay(token);
  } else {
    await lookupByTracking(token);
  }
}

async function validateAndDisplay(token) {
  const result = document.getElementById('qrResult');
  result.innerHTML = `<div class="empty-state-box">
    <div class="spinner-masmed mx-auto mb-3"></div>
    <p class="text-muted fw-600 mb-0">Validating QR token...</p>
  </div>`;

  try {
    const fd = new FormData();
    fd.append('token', token);
    fd.append('csrf_token', '<?= e($_SESSION['csrf_token'] ?? '') ?>');

    const res = await fetch('<?= APP_URL ?>/api/qr_validate.php', {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    const data = await res.json();

    if (data.success) {
      result.innerHTML = buildCollectionCard(data.parcel);
    } else {
      result.innerHTML = `<div class="empty-state-box">
        <i class="bi bi-x-circle text-danger"></i>
        <h5 class="text-danger">Invalid QR Code</h5>
        <p>${data.message}</p>
      </div>`;
    }
  } catch (err) {
    result.innerHTML = `<div class="empty-state-box"><i class="bi bi-wifi-off text-danger"></i><h5 class="text-danger">Network Error</h5><p>Please try again.</p></div>`;
  }
}

async function lookupByTracking(tracking) {
  const result = document.getElementById('qrResult');
  result.innerHTML = `<div class="empty-state-box">
    <div class="spinner-masmed mx-auto mb-3"></div>
    <p class="text-muted fw-600 mb-0">Looking up parcel...</p>
  </div>`;

  try {
    const fd = new FormData();
    fd.append('tracking_number', tracking);
    fd.append('csrf_token', '<?= e($_SESSION['csrf_token'] ?? '') ?>');

    const res = await fetch('<?= APP_URL ?>/api/parcel_barcode.php', {
      method: 'POST', body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    const data = await res.json();

    if (data.success && data.parcel) {
      if (['stored', 'pending'].includes(data.parcel.status)) {
        result.innerHTML = buildCollectionCard(data.parcel);
      } else {
        result.innerHTML = buildParcelCard(data.parcel);
      }
    } else {
      result.innerHTML = `<div class="empty-state-box">
        <i class="bi bi-search text-warning"></i>
        <h5 class="text-warning">Parcel Not Found</h5>
        <p>${data.message || 'No active parcel matches this tracking number.'}</p>
      </div>`;
    }
  } catch(err) {
    result.innerHTML = `<div class="empty-state-box"><i class="bi bi-wifi-off text-danger"></i><h5 class="text-danger">Network Error</h5><p>Please try again.</p></div>`;
  }
}

function buildCollectionCard(p) {
  const payOk   = p.payment_status === 'paid' || p.payment_status === 'waived';
  const feeStr  = parseFloat(p.total_amount || 0).toFixed(2);
  const payBadge = payOk
    ? `<span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill"><i class="bi bi-check-circle me-1"></i>Payment OK</span>`
    : `<span class="badge bg-warning bg-opacity-10 text-warning px-3 py-2 rounded-pill"><i class="bi bi-exclamation-triangle me-1"></i>RM ${feeStr} Due</span>`;

  return `
  <div class="card-masmed h-100" style="border-radius:16px; border:1px solid #E5E7EB;">
    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center py-3" style="border-radius: 16px 16px 0 0;">
      <span class="fs-5 fw-bold text-dark"><i class="bi bi-person-check text-success me-2"></i>${p.student_name}</span>
      ${payBadge}
    </div>
    <div class="card-body p-4">
      <div class="row g-4 mb-4">
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Matric No.</div>
          <div class="fw-bold fs-6">${p.student_matric || '—'}</div>
        </div>
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Tracking Number</div>
          <div class="fw-bold fs-6 text-primary">${p.tracking_number}</div>
        </div>
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Locker Slot</div>
          <div class="fw-bold fs-6">${p.slot_code || '—'}</div>
        </div>
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Courier</div>
          <div class="fw-bold fs-6">${p.courier}</div>
        </div>
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Size</div>
          <div class="fw-bold fs-6 text-capitalize">${p.size}</div>
        </div>
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Days Held</div>
          <div class="fw-bold fs-6 ${!payOk ? 'text-danger' : ''}">${p.days_held}d</div>
        </div>
      </div>

      <hr class="text-muted opacity-25 mb-4">

      ${!payOk ? `
        <div class="alert alert-warning border-warning border-opacity-50" style="border-radius:12px;">
          <div class="d-flex mb-3">
            <i class="bi bi-exclamation-triangle fs-4 me-3"></i>
            <div>
              <strong class="d-block mb-1">Collect payment of RM ${feeStr} before releasing parcel.</strong>
              <small class="text-muted">Please confirm the payment method below.</small>
            </div>
          </div>
          <form method="POST" action="<?= APP_URL ?>/staff/confirm_collection.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="parcel_id" value="${p.parcel_id}">
            <input type="hidden" name="qr_token" value="${p.qr_token}">
            <input type="hidden" name="payment_confirmed" value="1">
            <div class="d-flex gap-2">
              <select name="payment_method" class="form-select form-select-lg" style="border-radius:8px;">
                <option value="cash">Cash Payment</option>
                <option value="online">Online / Transfer</option>
              </select>
              <button type="submit" class="btn btn-warning btn-lg flex-shrink-0" style="border-radius:8px; font-weight:600;">
                <i class="bi bi-check2-circle me-1"></i>Collect & Release
              </button>
            </div>
          </form>
        </div>
      ` : `
        <div class="text-center py-4 border border-success border-opacity-50" style="border-radius:12px; background-color:#f0fdf4;">
          <i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i>
          <h4 class="text-success fw-bold mt-3 mb-1">Pre-Paid - Ready for Release</h4>
          <p class="text-muted small mb-4">No payment needed. Hand over the parcel to the student.</p>
          <form method="POST" action="<?= APP_URL ?>/staff/confirm_collection.php">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="parcel_id" value="${p.parcel_id}">
            <input type="hidden" name="qr_token" value="${p.qr_token}">
            <button type="submit" class="btn btn-success w-100 btn-lg" style="padding:15px; font-size:18px; font-weight:700;">
              <i class="bi bi-box-seam me-2 fs-5"></i>Confirm Collection & Release Parcel
            </button>
          </form>
        </div>
      `}
    </div>
  </div>`;
}

function buildParcelCard(p) {
  return `
  <div class="card-masmed h-100" style="border-radius:16px; border:1px solid #E5E7EB;">
    <div class="card-header bg-white border-bottom py-3" style="border-radius: 16px 16px 0 0;">
      <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-box-seam text-primary me-2"></i>Parcel Found</h5>
    </div>
    <div class="card-body p-4 text-center">
      <div class="mb-4">
        <div class="small text-muted fw-600 text-uppercase mb-1">Tracking Number</div>
        <div class="fw-bold fs-4">${p.tracking_number}</div>
      </div>
      <div class="row g-3 mb-4 text-start">
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Student</div>
          <div class="fw-bold">${p.student_name || '—'}</div>
        </div>
        <div class="col-6">
          <div class="small text-muted fw-600 text-uppercase mb-1">Status</div>
          <span class="badge-status badge-${p.status} fs-6">${p.status}</span>
        </div>
      </div>
      <a href="<?= APP_URL ?>/staff/parcel_edit.php?id=${p.parcel_id}" class="btn btn-outline-primary w-100 btn-lg" style="border-radius:8px;">
        <i class="bi bi-pencil me-2"></i>Edit / Manage This Parcel
      </a>
    </div>
  </div>`;
}
</script>
