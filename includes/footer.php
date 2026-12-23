<?php
/**
 * Shared footer, toast container, confirm modal, and scripts.
 */

declare(strict_types=1);

$footerUser = current_user();
?>
<?php if ($footerUser): ?>
    </main>
    <footer class="app-footer">
      <span>Ideafluxstudio_crm v<?= e(app_config('app.version')) ?></span>
      <span><?= e($footerUser['business_name']) ?> &middot; <?= e(date('d M Y')) ?></span>
    </footer>
  </div>
</div>

<!-- Reusable confirmation modal -->
<div class="modal-overlay" id="confirmModal" hidden>
  <div class="modal-box" style="max-width:440px;">
    <div class="modal-header">
      <h3 class="modal-title" id="confirmModalTitle">Confirm Action</h3>
      <button type="button" class="icon-btn" id="confirmModalClose" aria-label="Close"><?= icon('x', 18) ?></button>
    </div>
    <div class="modal-body">
      <p id="confirmModalMessage" style="margin:0;"></p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" id="confirmModalCancel">Cancel</button>
      <button type="button" class="btn btn-danger" id="confirmModalOk">Confirm</button>
    </div>
  </div>
</div>

<div class="toast-container" id="toastContainer" aria-live="polite"></div>
<?php endif; ?>

<script src="<?= e(app_url('assets/js/theme.js')) ?>"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<?php if (!empty($loadCharts)): ?>
<script src="<?= e(app_url('assets/vendor/chart.umd.min.js')) ?>"></script>
<?php endif; ?>
<?php if (!empty($extraJs) && is_array($extraJs)): ?>
  <?php foreach ($extraJs as $jsFile): ?>
    <script src="<?= e(app_url($jsFile)) ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>
<div style="text-align:center;font-size:.78rem;color:#64748B;padding:18px 12px 26px;display:flex;gap:14px;justify-content:center;flex-wrap:wrap;"><?= legal_footer_links() ?></div>
</body>
</html>
