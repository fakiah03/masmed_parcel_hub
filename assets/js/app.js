/**
 * MASMED Parcel Hub System — Global JavaScript
 * Handles: sidebar toggle, QR refresh, AJAX helpers,
 *          form validation, notifications, auto-logout timer
 */

'use strict';

// ════════════════════════════════════════════════════════════
// DOM Ready
// ════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {
  initSidebar();
  initTooltips();
  initAlertDismiss();
  initFormValidation();
  initTableSort();
  initSearchFilter();
  startInactivityTimer();
});

// ════════════════════════════════════════════════════════════
// Sidebar Toggle (mobile)
// ════════════════════════════════════════════════════════════
function initSidebar() {
  const toggleBtn = document.getElementById('sidebarToggle');
  const sidebar   = document.getElementById('sidebar');
  const overlay   = document.getElementById('sidebarOverlay');

  if (!toggleBtn || !sidebar) return;

  toggleBtn.addEventListener('click', () => {
    sidebar.classList.toggle('open');
    overlay?.classList.toggle('d-none');
  });

  overlay?.addEventListener('click', () => {
    sidebar.classList.remove('open');
    overlay.classList.add('d-none');
  });
}

// ════════════════════════════════════════════════════════════
// Bootstrap Tooltips
// ════════════════════════════════════════════════════════════
function initTooltips() {
  const tips = document.querySelectorAll('[data-bs-toggle="tooltip"]');
  tips.forEach(el => new bootstrap.Tooltip(el, { trigger: 'hover' }));
}

// ════════════════════════════════════════════════════════════
// Auto-dismiss Alerts
// ════════════════════════════════════════════════════════════
function initAlertDismiss() {
  document.querySelectorAll('.alert-auto-dismiss').forEach(el => {
    setTimeout(() => {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
      bsAlert.close();
    }, 5000);
  });
}

// ════════════════════════════════════════════════════════════
// Bootstrap Form Validation
// ════════════════════════════════════════════════════════════
function initFormValidation() {
  document.querySelectorAll('form.needs-validation').forEach(form => {
    form.addEventListener('submit', e => {
      if (!form.checkValidity()) {
        e.preventDefault();
        e.stopPropagation();
      }
      form.classList.add('was-validated');
    });
  });
}

// ════════════════════════════════════════════════════════════
// AJAX Helpers
// ════════════════════════════════════════════════════════════

/**
 * Generic fetch wrapper that returns parsed JSON.
 * @param {string} url
 * @param {object} options  fetch options
 * @returns {Promise<object>}
 */
async function apiFetch(url, options = {}) {
  const defaults = {
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    credentials: 'same-origin',
  };
  const res = await fetch(url, { ...defaults, ...options });
  if (!res.ok) throw new Error(`HTTP ${res.status}: ${res.statusText}`);
  return res.json();
}

/**
 * POST JSON data via fetch.
 */
async function apiPost(url, data = {}) {
  const form = new FormData();
  Object.entries(data).forEach(([k, v]) => form.append(k, v));
  // Append CSRF token
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  if (csrf) form.append('csrf_token', csrf);
  return apiFetch(url, { method: 'POST', body: form });
}

// ════════════════════════════════════════════════════════════
// QR Code Refresh Timer
// ════════════════════════════════════════════════════════════

/**
 * Start QR refresh countdown.
 * @param {number} parcelId
 * @param {number} refreshSeconds  default 60
 */
function startQrRefresh(parcelId, refreshSeconds = 60) {
  const imgEl        = document.getElementById('qrImage');
  const countdownEl  = document.getElementById('qrCountdown');
  const overlayEl    = document.getElementById('qrOverlay');

  if (!imgEl || !countdownEl) return;

  let timeLeft = refreshSeconds;

  const update = () => {
    if (countdownEl) {
      countdownEl.textContent = timeLeft + 's';
      countdownEl.classList.toggle('urgent', timeLeft <= 10);
    }
  };

  const refresh = async () => {
    // Show overlay while refreshing
    if (overlayEl) overlayEl.style.display = 'flex';
    try {
      const data = await apiPost('/masmed_parcel_hub/api/qr_generate.php', { parcel_id: parcelId });
      if (data.success && data.qr_url) {
        imgEl.src = data.qr_url + '?t=' + Date.now();
        timeLeft  = refreshSeconds;
      } else {
        showToast(data.message || 'QR refresh failed.', 'danger');
      }
    } catch (err) {
      console.error('QR refresh error:', err);
    } finally {
      if (overlayEl) overlayEl.style.display = 'none';
    }
  };

  update();

  const interval = setInterval(() => {
    timeLeft--;
    update();
    if (timeLeft <= 0) {
      refresh();
    }
  }, 1000);

  // Clean up on page unload
  window.addEventListener('beforeunload', () => clearInterval(interval));

  return interval;
}

// ════════════════════════════════════════════════════════════
// Notification Badge Update
// ════════════════════════════════════════════════════════════
async function refreshNotifBadge() {
  try {
    const data = await apiFetch('/masmed_parcel_hub/api/notification_mark.php?action=count');
    const badge = document.getElementById('notifBadge');
    if (!badge) return;
    if (data.count > 0) {
      badge.textContent = data.count > 99 ? '99+' : data.count;
      badge.style.display = 'flex';
    } else {
      badge.style.display = 'none';
    }
  } catch (_) {}
}

// Poll notifications every 30s
setInterval(refreshNotifBadge, 30000);

// ════════════════════════════════════════════════════════════
// Mark Notification Read
// ════════════════════════════════════════════════════════════
async function markNotifRead(notifId, el) {
  try {
    await apiPost('/masmed_parcel_hub/api/notification_mark.php', {
      action: 'mark_read',
      notification_id: notifId,
    });
    el?.classList.remove('unread');
    refreshNotifBadge();
  } catch (_) {}
}

async function markAllRead() {
  try {
    await apiPost('/masmed_parcel_hub/api/notification_mark.php', { action: 'mark_all_read' });
    document.querySelectorAll('.notification-item.unread').forEach(el => el.classList.remove('unread'));
    refreshNotifBadge();
    showToast('All notifications marked as read.', 'success');
  } catch (_) {}
}

// ════════════════════════════════════════════════════════════
// Table Client-Side Sort
// ════════════════════════════════════════════════════════════
function initTableSort() {
  document.querySelectorAll('.table-masmed thead th[data-sort]').forEach(th => {
    th.style.cursor = 'pointer';
    th.addEventListener('click', () => {
      const table  = th.closest('table');
      const tbody  = table.querySelector('tbody');
      const col    = Array.from(th.parentNode.children).indexOf(th);
      const asc    = th.classList.toggle('sort-asc');
      th.classList.toggle('sort-desc', !asc);

      // Reset siblings
      th.parentNode.querySelectorAll('th').forEach(s => {
        if (s !== th) { s.classList.remove('sort-asc', 'sort-desc'); }
      });

      const rows = Array.from(tbody.querySelectorAll('tr'));
      rows.sort((a, b) => {
        const av = a.cells[col]?.textContent.trim() ?? '';
        const bv = b.cells[col]?.textContent.trim() ?? '';
        const n  = parseFloat(av) - parseFloat(bv);
        if (!isNaN(n)) return asc ? n : -n;
        return asc ? av.localeCompare(bv) : bv.localeCompare(av);
      });
      rows.forEach(r => tbody.appendChild(r));
    });
  });
}

// ════════════════════════════════════════════════════════════
// Live Search Filter (client-side)
// ════════════════════════════════════════════════════════════
function initSearchFilter() {
  const input = document.getElementById('liveSearch');
  if (!input) return;

  const table = document.querySelector('.table-masmed tbody');
  if (!table) return;

  input.addEventListener('input', () => {
    const q = input.value.toLowerCase();
    table.querySelectorAll('tr').forEach(row => {
      const text = row.textContent.toLowerCase();
      row.style.display = text.includes(q) ? '' : 'none';
    });
  });
}

// ════════════════════════════════════════════════════════════
// Toast Notifications (Bootstrap)
// ════════════════════════════════════════════════════════════
function showToast(message, type = 'info') {
  // Remove existing
  document.querySelectorAll('.toast-masmed').forEach(t => t.remove());

  const colors = {
    success: '#27AE60', danger: '#E74C3C',
    warning: '#F39C12', info:   '#3498DB',
  };
  const icons = {
    success: 'bi-check-circle-fill', danger: 'bi-x-circle-fill',
    warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill',
  };

  const el = document.createElement('div');
  el.className = 'toast-masmed';
  el.style.cssText = `
    position:fixed; bottom:1.5rem; right:1.5rem; z-index:9999;
    background:#fff; border-radius:12px; padding:.85rem 1.25rem;
    display:flex; align-items:center; gap:.75rem; min-width:280px;
    box-shadow:0 8px 30px rgba(0,0,0,.15); font-family:'Montserrat',sans-serif;
    font-size:.875rem; font-weight:600; border-left:4px solid ${colors[type]};
    animation: slideUp .3s ease both;
  `;
  el.innerHTML = `
    <i class="bi ${icons[type]}" style="color:${colors[type]};font-size:1.1rem;flex-shrink:0;"></i>
    <span>${message}</span>
    <button onclick="this.parentElement.remove()" style="margin-left:auto;background:none;border:none;font-size:1rem;color:#aaa;cursor:pointer;line-height:1;">×</button>
  `;

  document.body.appendChild(el);
  setTimeout(() => el.remove(), 5000);
}

// ════════════════════════════════════════════════════════════
// Confirm Delete Modal
// ════════════════════════════════════════════════════════════
function confirmDelete(formId, message = 'Are you sure you want to delete this item? This action cannot be undone.') {
  const modal = document.getElementById('deleteModal');
  if (!modal) {
    if (confirm(message)) {
      document.getElementById(formId)?.submit();
    }
    return;
  }
  document.getElementById('deleteModalMessage').textContent = message;
  document.getElementById('deleteConfirmBtn').onclick = () => {
    document.getElementById(formId)?.submit();
    bootstrap.Modal.getInstance(modal).hide();
  };
  bootstrap.Modal.getOrCreateInstance(modal).show();
}

// ════════════════════════════════════════════════════════════
// Inactivity Auto-Logout
// ════════════════════════════════════════════════════════════
function startInactivityTimer() {
  const TIMEOUT_MS = 30 * 60 * 1000; // 30 minutes
  let timer;

  const reset = () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      showToast('You have been logged out due to inactivity.', 'warning');
      setTimeout(() => { window.location.href = '/masmed_parcel_hub/auth/logout.php'; }, 2000);
    }, TIMEOUT_MS);
  };

  ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(evt => {
    document.addEventListener(evt, reset, { passive: true });
  });

  reset();
}

// ════════════════════════════════════════════════════════════
// Payment Calculator (live update on payment page)
// ════════════════════════════════════════════════════════════
function initPaymentCalc(arrivedAt, baseFee, lateFeePerDay, freeDays) {
  const now        = new Date();
  const arrival    = new Date(arrivedAt);
  const daysHeld   = Math.floor((now - arrival) / 86400000);
  const lateDays   = Math.max(0, daysHeld - freeDays);
  const lateFee    = lateDays * lateFeePerDay;
  const total      = baseFee + lateFee;

  document.getElementById('calcDaysHeld')?.textContent  && (document.getElementById('calcDaysHeld').textContent  = daysHeld);
  document.getElementById('calcLateDays')?.textContent  && (document.getElementById('calcLateDays').textContent  = lateDays);
  document.getElementById('calcBaseFee')?.textContent   && (document.getElementById('calcBaseFee').textContent   = 'RM ' + baseFee.toFixed(2));
  document.getElementById('calcLateFee')?.textContent   && (document.getElementById('calcLateFee').textContent   = 'RM ' + lateFee.toFixed(2));
  document.getElementById('calcTotal')?.textContent     && (document.getElementById('calcTotal').textContent     = 'RM ' + total.toFixed(2));

  return { daysHeld, lateDays, lateFee, total };
}

// ════════════════════════════════════════════════════════════
// Barcode Scanner Input Handler (Staff)
// ════════════════════════════════════════════════════════════
function initBarcodeInput(inputId) {
  const input = document.getElementById(inputId);
  if (!input) return;

  let debounce;
  input.addEventListener('input', () => {
    clearTimeout(debounce);
    const val = input.value.trim();
    if (val.length < 6) return;
    debounce = setTimeout(() => lookupBarcode(val), 500);
  });

  input.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      clearTimeout(debounce);
      lookupBarcode(input.value.trim());
    }
  });
}

async function lookupBarcode(tracking) {
  const section = document.getElementById('parcelInfoSection');
  if (!section) return;

  section.innerHTML = `<div class="text-center py-3"><div class="spinner-masmed mx-auto"></div><p class="mt-2 text-muted small fw-600">Looking up parcel...</p></div>`;

  try {
    const data = await apiPost('/masmed_parcel_hub/api/parcel_barcode.php', { tracking_number: tracking });
    if (data.success) {
      populateParcelForm(data.parcel);
    } else {
      section.innerHTML = `<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> ${data.message}</div>`;
    }
  } catch (err) {
    section.innerHTML = `<div class="alert alert-danger"><i class="bi bi-x-circle"></i> Error looking up barcode.</div>`;
  }
}

function populateParcelForm(parcel) {
  // Fill form fields if they exist
  const fields = ['tracking_number', 'courier', 'weight', 'size', 'description'];
  fields.forEach(f => {
    const el = document.getElementById('field_' + f);
    if (el && parcel[f] !== undefined) el.value = parcel[f];
  });

  const section = document.getElementById('parcelInfoSection');
  if (section) {
    section.innerHTML = `
      <div class="alert alert-success animate-fade-in">
        <i class="bi bi-check-circle-fill me-2"></i>
        Parcel <strong>${parcel.tracking_number}</strong> found. Please verify and confirm details below.
      </div>`;
  }
}

// ════════════════════════════════════════════════════════════
// QR Scanner (Staff — camera-based via html5-qrcode or manual input)
// ════════════════════════════════════════════════════════════
function initQrScanner(containerId) {
  const container = document.getElementById(containerId);
  if (!container) return;

  // Manual input fallback (camera requires library)
  const manualForm = document.getElementById('manualQrForm');
  if (manualForm) {
    manualForm.addEventListener('submit', async e => {
      e.preventDefault();
      const token = document.getElementById('manualQrInput')?.value.trim();
      if (!token) return;
      await validateQrToken(token);
    });
  }
}

async function validateQrToken(token) {
  const resultSection = document.getElementById('qrResult');
  if (resultSection) {
    resultSection.innerHTML = `<div class="text-center py-3"><div class="spinner-masmed mx-auto"></div><p class="mt-2 text-muted small fw-600">Validating QR token...</p></div>`;
  }

  try {
    const data = await apiPost('/masmed_parcel_hub/api/qr_validate.php', { token });
    if (data.success && resultSection) {
      resultSection.innerHTML = buildQrResult(data);
    } else if (resultSection) {
      resultSection.innerHTML = `<div class="alert alert-danger animate-fade-in"><i class="bi bi-x-circle-fill me-2"></i>${data.message}</div>`;
    }
  } catch (err) {
    if (resultSection) {
      resultSection.innerHTML = `<div class="alert alert-danger animate-fade-in"><i class="bi bi-x-circle-fill me-2"></i>Validation error. Please try again.</div>`;
    }
  }
}

function buildQrResult(data) {
  const p = data.parcel;
  const payOk = p.payment_status === 'paid' || p.payment_status === 'waived' || parseFloat(p.total_amount) <= 0;
  const payBadge = payOk
    ? `<span class="badge-status badge-paid">Payment OK</span>`
    : `<span class="badge-status badge-pending">Payment Pending — RM${parseFloat(p.total_amount).toFixed(2)}</span>`;

  return `
    <div class="card-masmed animate-fade-in">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-person-fill me-2"></i>${p.student_name}</span>
        ${payBadge}
      </div>
      <div class="card-body">
        <div class="row g-3 mb-3">
          <div class="col-6"><div class="fw-600 small text-muted">MATRIC</div><div class="fw-700">${p.student_matric || '—'}</div></div>
          <div class="col-6"><div class="fw-600 small text-muted">TRACKING</div><div class="fw-700">${p.tracking_number}</div></div>
          <div class="col-6"><div class="fw-600 small text-muted">LOCKER</div><div class="fw-700">${p.slot_code || '—'}</div></div>
          <div class="col-6"><div class="fw-600 small text-muted">COURIER</div><div class="fw-700">${p.courier}</div></div>
        </div>
        ${payOk
          ? `<form method="POST" action="/masmed_parcel_hub/staff/confirm_collection.php">
              <input type="hidden" name="csrf_token" value="${document.querySelector('meta[name=csrf-token]')?.content}">
              <input type="hidden" name="parcel_id" value="${p.parcel_id}">
              <input type="hidden" name="qr_token" value="${p.qr_token}">
              <button type="submit" class="btn btn-primary w-100 btn-lg">
                <i class="bi bi-check2-circle me-2"></i>Confirm Collection
              </button>
            </form>`
          : `<div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-2"></i>Payment must be settled before collection.</div>`
        }
      </div>
    </div>`;
}

// ════════════════════════════════════════════════════════════
// Print Helper
// ════════════════════════════════════════════════════════════
function printReceipt() {
  window.print();
}

// ════════════════════════════════════════════════════════════
// Copy to Clipboard
// ════════════════════════════════════════════════════════════
function copyToClipboard(text, btn) {
  navigator.clipboard.writeText(text).then(() => {
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-check2"></i>';
    btn.classList.add('btn-success');
    setTimeout(() => { btn.innerHTML = orig; btn.classList.remove('btn-success'); }, 2000);
  });
}
