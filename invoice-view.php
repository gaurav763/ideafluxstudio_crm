<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('invoice-service');
load_service('payment-service');

$user = require_permission('invoices.view');
$bizId = (int)$user['business_id'];
$id = safe_int($_GET['id'] ?? 0);
$inv = InvoiceService::get($bizId, $id);
if (!$inv) {
    flash('error', 'Invoice not found.');
    redirect('invoices.php');
}

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'issue') {
        require_permission('invoices.issue');
        $res = InvoiceService::issue($bizId, (int)$user['id'], $id);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Invoice issued and historical snapshot locked.' : (string)$res['error']);
    } elseif ($action === 'void') {
        require_permission('invoices.void');
        $res = InvoiceService::voidInvoice($bizId, (int)$user['id'], $id, (string)($_POST['reason'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Invoice marked as void.' : (string)$res['error']);
    } elseif ($action === 'record_payment') {
        require_permission('payments.record');
        $res = PaymentService::record($bizId, (int)$user['id'], [
            'invoice_id'       => $id,
            'customer_id'      => (int)$inv['customer_id'],
            'amount'           => $_POST['amount'] ?? 0,
            'payment_date'     => $_POST['payment_date'] ?? date('Y-m-d'),
            'method'           => $_POST['method'] ?? 'bank_transfer',
            'reference_number' => $_POST['reference_number'] ?? '',
            'notes'            => $_POST['notes'] ?? '',
            'idempotency_key'  => $_POST['idempotency_key'] ?? '',
        ]);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Payment recorded and invoice balance updated.' : (string)$res['error']);
    }
    redirect('invoice-view.php?id=' . $id);
}

$biz = $inv['business_snapshot'] ?: [];
$cust = $inv['customer_snapshot'] ?: [];
$idemKey = 'pay_' . bin2hex(random_bytes(12));
$pageTitle = 'Invoice ' . $inv['invoice_number'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header no-print">
  <div class="page-header-left">
    <div class="breadcrumb"><a href="invoices.php">Invoices</a><span>/</span><span><?= e($inv['invoice_number']) ?></span></div>
    <h1>Invoice <?= e($inv['invoice_number']) ?> <span class="badge <?= status_badge_class((string)$inv['status']) ?>"><?= e(label_from_slug((string)$inv['status'])) ?></span> <?php if (!empty($inv['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></h1>
    <p class="page-subtitle"><?= e(label_from_slug((string)$inv['invoice_type'])) ?> &middot; Preserved issue-time business snapshot</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()"><?= icon('printer', 15) ?> Print</button>
    <?php if (can('invoices.print', $user)): ?>
      <a href="download.php?type=invoice_pdf&id=<?= $id ?>" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Download PDF</a>
    <?php endif; ?>
    <?php if ($inv['status'] === 'draft' && can('invoices.create', $user)): ?>
      <a href="invoice-create.php?id=<?= $id ?>" class="btn btn-outline btn-sm"><?= icon('edit', 15) ?> Edit Draft</a>
    <?php endif; ?>
    <?php if ($inv['status'] === 'draft' && can('invoices.issue', $user)): ?>
      <form method="post" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="issue">
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('check', 15) ?> Issue Invoice</button>
      </form>
    <?php endif; ?>
    <?php if (!in_array($inv['status'], ['draft', 'void', 'paid'], true) && can('payments.record', $user)): ?>
      <button type="button" class="btn btn-success btn-sm" data-open-modal="payModal"><?= icon('credit-card', 15) ?> Record Payment</button>
    <?php endif; ?>
    <?php if ($inv['status'] !== 'void' && (float)$inv['amount_paid'] <= 0 && can('invoices.void', $user)): ?>
      <button type="button" class="btn btn-danger btn-sm" data-open-modal="voidModal"><?= icon('ban', 15) ?> Void</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($inv['status'] === 'void'): ?>
  <div class="alert alert-error mb-4 no-print">
    <?= icon('ban', 17) ?>
    <span><strong>This invoice is VOID.</strong> Reason: <?= e($inv['void_reason'] ?: 'Voided') ?>. Excluded from active revenue metrics.</span>
  </div>
<?php endif; ?>

<div class="doc-sheet mb-4">
  <div class="doc-header">
    <div>
      <h2 style="color:#075985;font-size:1.35rem;margin-bottom:4px;"><?= e($biz['name'] ?? 'Ideafluxstudio_crm') ?></h2>
      <?php if (!empty($biz['tagline'])): ?><div class="text-xs text-muted mb-1"><?= e($biz['tagline']) ?></div><?php endif; ?>
      <div class="text-sm text-muted"><?= e($biz['address_line1'] ?? '') ?> <?= e(trim(($biz['city'] ?? '') . ' ' . ($biz['state'] ?? '') . ' ' . ($biz['postal_code'] ?? ''))) ?></div>
      <?php if (!empty($biz['phone']) || !empty($biz['email'])): ?><div class="text-sm text-muted"><?= e($biz['phone'] ?? '') ?> <?= !empty($biz['email']) ? '&middot; ' . e($biz['email']) : '' ?></div><?php endif; ?>
      <?php if (!empty($biz['gstin'])): ?><div class="text-xs font-mono mt-1">GSTIN: <?= e($biz['gstin']) ?><?= !empty($biz['pan']) ? ' | PAN: ' . e($biz['pan']) : '' ?></div><?php endif; ?>
    </div>
    <div class="text-right">
      <div style="font-size:1.55rem;font-weight:700;letter-spacing:0.04em;"><?= $inv['invoice_type'] === 'credit_note' ? 'CREDIT NOTE' : ($inv['invoice_type'] === 'proforma' ? 'PROFORMA' : 'TAX INVOICE') ?></div>
      <div class="font-mono font-semibold" style="color:#0EA5E9;font-size:1rem;"><?= e($inv['invoice_number']) ?></div>
      <div class="text-sm text-muted mt-1">Invoice Date: <?= e(format_date($inv['invoice_date'])) ?></div>
      <?php if ($inv['due_date']): ?><div class="text-sm text-muted">Due Date: <?= e(format_date($inv['due_date'])) ?></div><?php endif; ?>
      <?php if ($inv['place_of_supply']): ?><div class="text-xs text-muted">Place of Supply: <?= e($inv['place_of_supply']) ?></div><?php endif; ?>
    </div>
  </div>

  <div class="mb-4">
    <div class="text-xs font-semibold text-muted mb-1">BILL TO</div>
    <strong style="font-size:1rem;"><?= e(($cust['company_name'] ?? '') ?: ($cust['full_name'] ?? $inv['customer_name'])) ?></strong>
    <?php if (!empty($cust['company_name']) && !empty($cust['full_name'])): ?><div class="text-sm">Attn: <?= e($cust['full_name']) ?></div><?php endif; ?>
    <?php if (!empty($cust['billing_address'])): ?><div class="text-sm text-muted"><?= nl2br(e($cust['billing_address'])) ?></div><?php endif; ?>
    <div class="text-sm text-muted"><?= e(trim(($cust['city'] ?? '') . ' ' . ($cust['state'] ?? '') . ' ' . ($cust['postal_code'] ?? ''))) ?></div>
    <?php if (!empty($cust['mobile']) || !empty($cust['email'])): ?><div class="text-sm text-muted"><?= e($cust['mobile'] ?? '') ?> <?= !empty($cust['email']) ? '&middot; ' . e($cust['email']) : '' ?></div><?php endif; ?>
    <?php if (!empty($cust['gstin'])): ?><div class="text-xs font-mono mt-1">GSTIN: <?= e($cust['gstin']) ?></div><?php endif; ?>
  </div>

  <table class="data-table mb-4">
    <thead><tr><th>Item / Description</th><th>HSN/SAC</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Disc</th><th class="num">Tax</th><th class="num">Total</th></tr></thead>
    <tbody>
      <?php foreach ($inv['items'] as $it): ?>
        <tr>
          <td><strong><?= e($it['item_name']) ?></strong><?php if ($it['description']): ?><div class="text-xs text-muted"><?= e($it['description']) ?></div><?php endif; ?></td>
          <td class="font-mono text-xs"><?= e($it['hsn_sac'] ?: '—') ?></td>
          <td class="num"><?= e(rtrim(rtrim((string)$it['quantity'], '0'), '.')) ?> <?= e($it['unit']) ?></td>
          <td class="num"><?= e(format_money($it['unit_price'])) ?></td>
          <td class="num"><?= (float)$it['discount_amount'] > 0 ? e(format_money($it['discount_amount'])) : '—' ?></td>
          <td class="num"><?= e(rtrim(rtrim((string)$it['tax_rate'], '0'), '.')) ?>%</td>
          <td class="num font-semibold"><?= e(format_money($it['line_total'])) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="doc-totals">
    <div class="doc-totals-row"><span>Subtotal</span><span><?= e(format_money($inv['subtotal'])) ?></span></div>
    <?php if ((float)$inv['discount_total'] > 0): ?><div class="doc-totals-row"><span>Discount</span><span>-<?= e(format_money($inv['discount_total'])) ?></span></div><?php endif; ?>
    <div class="doc-totals-row"><span>Taxable Value</span><span><?= e(format_money($inv['taxable_total'])) ?></span></div>
    <?php if ((float)$inv['cgst_total'] > 0): ?>
      <div class="doc-totals-row"><span>CGST</span><span><?= e(format_money($inv['cgst_total'])) ?></span></div>
      <div class="doc-totals-row"><span>SGST</span><span><?= e(format_money($inv['sgst_total'])) ?></span></div>
    <?php endif; ?>
    <?php if ((float)$inv['igst_total'] > 0): ?><div class="doc-totals-row"><span>IGST</span><span><?= e(format_money($inv['igst_total'])) ?></span></div><?php endif; ?>
    <div class="doc-totals-row grand"><span>Grand Total</span><span><?= e(format_money($inv['grand_total'])) ?></span></div>
    <div class="doc-totals-row text-success"><span>Amount Paid</span><span><?= e(format_money($inv['amount_paid'])) ?></span></div>
    <div class="doc-totals-row font-bold <?= (float)$inv['balance_due'] > 0 ? 'text-danger' : '' ?>"><span>Balance Due</span><span><?= e(format_money($inv['balance_due'])) ?></span></div>
  </div>

  <p class="text-xs text-muted mt-3"><strong>Amount in words:</strong> <?= e(amount_in_words_inr((float)$inv['grand_total'])) ?></p>

  <?php if (!empty($biz['bank_name']) || !empty($biz['upi_id'])): ?>
    <div class="mt-4 pt-3" style="border-top:1px solid #E2E8F0;">
      <div class="text-xs font-semibold text-muted mb-1">PAYMENT DETAILS</div>
      <div class="text-sm">
        <?= !empty($biz['bank_name']) ? 'Bank: ' . e($biz['bank_name']) : '' ?>
        <?= !empty($biz['bank_account_number']) ? ' &middot; A/C: ****' . e(substr((string)$biz['bank_account_number'], -4)) : '' ?>
        <?= !empty($biz['bank_ifsc']) ? ' &middot; IFSC: ' . e($biz['bank_ifsc']) : '' ?>
        <?= !empty($biz['upi_id']) ? ' &middot; UPI: ' . e($biz['upi_id']) : '' ?>
      </div>
      <?php if (!empty($biz['payment_instructions'])): ?><div class="text-xs text-muted mt-1"><?= e($biz['payment_instructions']) ?></div><?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($inv['notes']): ?><div class="mt-3 text-sm"><strong>Notes:</strong> <?= nl2br(e($inv['notes'])) ?></div><?php endif; ?>
  <?php if ($inv['payment_terms']): ?><div class="mt-1 text-xs text-muted"><strong>Payment Terms:</strong> <?= e($inv['payment_terms']) ?></div><?php endif; ?>

  <div class="flex justify-between items-end mt-4 pt-3" style="border-top:1px solid #E2E8F0;">
    <span class="text-xs text-muted"><?= e($inv['footer_text'] ?: 'This is a computer-generated invoice.') ?></span>
    <span class="text-xs font-semibold">Authorized Signatory</span>
  </div>
</div>

<?php if ($inv['payments']): ?>
<div class="card no-print" style="max-width:900px;margin:0 auto;">
  <div class="card-header"><h3 class="card-title">Payment Allocations</h3></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Receipt #</th><th>Date</th><th>Method</th><th>Reference</th><th class="num">Allocated</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($inv['payments'] as $p): ?>
          <tr>
            <td class="font-mono font-semibold"><?= e($p['payment_number']) ?></td>
            <td><?= e(format_date($p['payment_date'])) ?></td>
            <td><?= e(label_from_slug((string)$p['method'])) ?></td>
            <td><?= e($p['reference_number'] ?: '—') ?></td>
            <td class="num font-semibold"><?= e(format_money($p['allocated_amount'])) ?></td>
            <td><span class="badge <?= status_badge_class((string)$p['status']) ?>"><?= e(ucfirst((string)$p['status'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if (!in_array($inv['status'], ['draft', 'void', 'paid'], true) && can('payments.record', $user)): ?>
<div class="modal-overlay" id="payModal" hidden>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Record Payment — <?= e($inv['invoice_number']) ?></h3><button type="button" class="icon-btn" data-close-modal="payModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="record_payment">
      <input type="hidden" name="idempotency_key" value="<?= e($idemKey) ?>">
      <div class="modal-body">
        <div class="alert alert-info mb-3"><?= icon('info-circle', 16) ?><span>Balance due: <strong><?= e(format_money($inv['balance_due'])) ?></strong></span></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Amount *</label><input type="number" step="0.01" min="0.01" max="<?= e($inv['balance_due']) ?>" name="amount" class="form-control" value="<?= e($inv['balance_due']) ?>" required></div>
          <div class="form-group"><label class="form-label">Payment Date *</label><input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
          <div class="form-group"><label class="form-label">Method</label>
            <select name="method" class="form-select">
              <option value="upi">UPI</option>
              <option value="bank_transfer">Bank Transfer</option>
              <option value="cash">Cash</option>
              <option value="card">Card</option>
              <option value="cheque">Cheque</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Reference / UTR</label><input type="text" name="reference_number" class="form-control"></div>
          <div class="form-group span-full"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="payModal">Cancel</button>
        <button type="submit" class="btn btn-success">Record Payment</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($inv['status'] !== 'void' && (float)$inv['amount_paid'] <= 0 && can('invoices.void', $user)): ?>
<div class="modal-overlay" id="voidModal" hidden>
  <div class="modal-box" style="max-width:460px;">
    <div class="modal-header"><h3 class="modal-title">Void Invoice</h3><button type="button" class="icon-btn" data-close-modal="voidModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="void">
      <div class="modal-body">
        <p class="text-sm text-muted">Voided invoices remain in the audit trail and are excluded from active revenue.</p>
        <div class="form-group mb-0"><label class="form-label">Reason for voiding *</label><input type="text" name="reason" class="form-control" required placeholder="e.g., Duplicate invoice / customer cancelled"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="voidModal">Cancel</button>
        <button type="submit" class="btn btn-danger">Confirm Void</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
