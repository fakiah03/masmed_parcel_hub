<!-- ════════════════════════════════════════════════════
     MASMED Parcel Hub — Page Footer
     ════════════════════════════════════════════════════ -->

  <!-- Global Delete Confirm Modal -->
  <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-trash3 me-2 text-danger"></i>Confirm Delete</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p id="deleteModalMessage" class="mb-0">Are you sure? This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-danger btn-sm" id="deleteConfirmBtn">
            <i class="bi bi-trash3 me-1"></i>Delete
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Sidebar overlay for mobile -->
  <div id="sidebarOverlay" class="sidebar-overlay d-none"></div>

  <footer class="footer-masmed">
    <div>
      &copy; <?= date('Y') ?> <strong><?= APP_NAME ?></strong> — University Parcel Management System.
      All rights reserved. Version <?= APP_VERSION ?>.
    </div>
  </footer>

  <!-- Bootstrap 5 JS Bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <!-- Chart.js (for reports) -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
  <!-- App JS -->
  <script src="<?= APP_URL ?>/assets/js/app.js"></script>
</body>
</html>
