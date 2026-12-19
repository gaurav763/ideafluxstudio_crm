<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('payment-service');
load_service('export-service');

$user = require_permission('payments.view');
$bizId = (int)$user['business_id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'record') {
        require_permission('payments.record');
        $res = PaymentService::record($bizId, (int)$user['id'], $_POST);
        if ($res['ok']) {
            flash('success', !empty($res['duplicate']) ? 'Duplicate submission prevented — existing payment retained.' : 'Payment ' . $res['payment_number'] . ' recorded successfully.');
        } else {
            flash('error', (string)$res['error']);
        }
        redirect('payments.php');
    } elseif ($action === 'reverse') {
        require_permission('payments.reverse');
        $res = PaymentService::reverse($bizId, (int)$user['id'], safe_int($_POST['id'] ?? 0), (string)($_POST['reason'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Payment reversed and linked invoice balances recalculated.' : (string)$res['error']);
        redirect('payments.php');
    }
}

$methodFilter = (string)($_GET['method'] ?? '');
$statusFilter = (string)($_GET['status'] ?? '');
$where = ['p.business_id = ?'];
$params = [$bizId];
if (in_array($methodFilter, ['cash', 'bank_transfer', 'upi', 'card', 'cheque', 'other'], true)) {
    $where[] = 'p.method = ?';
    $params[] = $methodFilter;
}
if (in_array($statusFilter, ['recorded', 'reversed'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $statusFilter;
}

$rows = DB::fetchAll(
    'SELECT p.*, c.full_name AS customer_name, c.company_name AS customer_company,
            (SELECT GROUP_CONCAT(i.invoice_number SEPARATOR ", ") FROM payment_allocations pa INNER JOIN invoices i ON i.id = pa.invoice_id WHERE pa.payment_id = p.id) AS invoice_numbers
     FROM payments p INNER JOIN customers c ON c.id = p.customer_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.payment_date DESC, p.id DESC LIMIT 200',
    $params
);

if (($_GET['export'] ?? '') === 'csv') {
    $csv = array_map(static fn($r) => [$r['payment_number'], $r['payment_date'], $r['company_name'] ?? $r['customer_company'] ?: $r['customer_name'], $r['invoice_numbers'], $r['method'], $r['reference_number'], $r['amount'], $r['status']], $rows);
    ExportService::streamCsv('payments-' . date('Ymd') . '.csv', ['Receipt #', 'Date', 'Customer', 'Invoices', 'Method', 'Reference', 'Amount', 'Status'], $csv);
}

$customers = DB::fetchAll('SELECT id, full_name, company_name FROM customers WHERE business_id = ? AND archived_at IS NULL ORDER BY full_name', [$bizId]);
$openInvoices = DB::fetchAll("SELECT id, invoice_number, customer_id, balance_due FROM invoices WHERE business_id = ? AND status NOT IN ('draft','void','paid') AND balance_due > 0 AND archived_at IS NULL ORDER BY due_date ASC", [$bizId]);
$totalCollected = array_sum(array_map(static fn($r) => $r['status'] === 'recorded' ? (float)$r['amount'] : 0.0, $rows));
$idemKey = 'pay_' . bin2hex(random_bytes(12));
$openModal = ($_GET['action'] ?? '') === 'new' && can('payments.record', $user);

$pageTitle = 'Payments';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Payments</h1>
    <p class="page-subtitle">Record customer receipts with idempotency protection, invoice allocation, and reversal audit trails.</p>
  </div>
  <div class="page-actions">
    <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export CSV</a>
    <?php if (can('payments.record', $user)): ?>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="recordPayModal"><?= icon('plus', 15) ?> Record Payment</button>
    <?php endif; ?>
  </div>
</div>

<div class="card mb-4"><div class="card-body flex items-center justify-between flex-wrap gap-3">
  <div><div class="text-xs text-muted font-semibold">RECORDED RECEIPTS (SHOWN)</div><div class="kpi-value text-success"><?= e(format_money($totalCollected)) ?></div></div>
  <div class="text-sm text-muted"><?= count($openInvoices) ?> open invoice(s) awaiting payment</div>
</div></div>

<div class="card">
  <form method="get" class="filter-bar">
    <select name="method" class="form-select form-control-sm">
      <option value="">All Methods</option>
      <?php foreach (['upi', 'bank_transfer', 'cash', 'card', 'cheque', 'other'] as $m): ?>
        <option value="<?= $m ?>" <?= $methodFilter === $m ? 'selected' : '' ?>><?= e(label_from_slug($m)) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" class="form-select form-control-sm">
      <option value="">All Statuses</option>
      <option value="recorded" <?= $statusFilter === 'recorded' ? 'selected' : '' ?>>Recorded</option>
      <option value="reversed" <?= $statusFilter === 'reversed' ? 'selected' : '' ?>>Reversed</option>
    </select>
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Filter</button>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Receipt #</th><th>Date</th><th>Customer</th><th>Allocated Invoice(s)</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th>Status</th><th class="text-right">Action</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="9" class="text-center text-muted" style="padding:28px;">No payments recorded yet.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td class="font-mono font-semibold"><?= e($r['payment_number']) ?> <?php if (!empty($r['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></td>
            <td><?= e(format_date($r['payment_date'])) ?></td>
            <td><?= e($r['customer_company'] ?: $r['customer_name']) ?></td>
            <td class="font-mono text-xs"><?= e($r['invoice_numbers'] ?: 'Unallocated') ?></td>
            <td><?= e(label_from_slug((string)$r['method'])) ?></td>
            <td class="text-sm text-muted"><?= e($r['reference_number'] ?: '—') ?></td>
            <td class="num font-semibold <?= $r['status'] === 'reversed' ? 'text-muted' : 'text-success' ?>"><?= e(format_money($r['amount'])) ?></td>
            <td><span class="badge <?= status_badge_class((string)$r['status']) ?>"><?= e(ucfirst((string)$r['status'])) ?></span></td>
            <td class="actions-cell">
              <?php if ($r['status'] === 'recorded' && can('payments.reverse', $user)): ?>
                <form method="post" style="display:inline;" data-confirm="Reverse payment <?= e($r['payment_number']) ?>? Linked invoice balances will be recalculated." data-confirm-title="Reverse Payment" data-confirm-ok="Reverse">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reverse">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input type="hidden" name="reason" value="Reversed from Payments register">
                  <button type="submit" class="btn btn-sm btn-outline text-danger"><?= icon('arrow-back-up', 14) ?> Reverse</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (can('payments.record', $user)): ?>
<div class="modal-overlay" id="recordPayModal" <?= $openModal ? '' : 'hidden' ?>>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Record Customer Payment</h3><button type="button" class="icon-btn" data-close-modal="recordPayModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="record">
      <input type="hidden" name="idempotency_key" value="<?= e($idemKey) ?>">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group span-full"><label class="form-label">Allocate to Open Invoice (optional)</label>
            <select name="invoice_id" id="payInvSel" class="form-select">
              <option value="">— Unallocated / Advance Payment —</option>
              <?php foreach ($openInvoices as $oi): ?>
                <option value="<?= (int)$oi['id'] ?>" data-cust="<?= (int)$oi['customer_id'] ?>" data-due="<?= e($oi['balance_due']) ?>"><?= e($oi['invoice_number']) ?> — Due: <?= e(format_money($oi['balance_due'])) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Customer *</label>
            <select name="customer_id" id="payCustSel" class="form-select" required>
              <option value="">Select customer...</option>
              <?php foreach ($customers as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= safe_int($_GET['customer_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['company_name'] ?: $c['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Amount *</label><input type="number" step="0.01" min="0.01" name="amount" id="payAmtInp" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Date *</label><input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
          <div class="form-group"><label class="form-label">Method</label>
            <select name="method" class="form-select">
              <option value="upi">UPI</option><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="card">Card</option><option value="cheque">Cheque</option><option value="other">Other</option>
            </select>
          </div>
          <div class="form-group span-full"><label class="form-label">Reference / UTR / Cheque #</label><input type="text" name="reference_number" class="form-control"></div>
          <div class="form-group span-full"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="recordPayModal">Cancel</button>
        <button type="submit" class="btn btn-success">Record Payment</button>
      </div>
    </form>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const inv = document.getElementById('payInvSel');
  if (inv) {
    inv.addEventListener('change', function () {
      const opt = inv.options[inv.selectedIndex];
      if (opt && opt.value) {
        document.getElementById('payCustSel').value = opt.dataset.cust || '';
        document.getElementById('payAmtInp').value = opt.dataset.due || '';
      }
    });
  }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
