<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('invoice-service');

$user = require_permission('invoices.create');
$bizId = (int)$user['business_id'];
$editId = safe_int($_GET['id'] ?? 0);
$existing = $editId > 0 ? InvoiceService::get($bizId, $editId) : null;
if ($existing && $existing['status'] !== 'draft') {
    flash('warning', 'Issued invoices cannot be edited directly. Use void or create a credit note.');
    redirect('invoice-view.php?id=' . $editId);
}

$invDefaults = get_business_settings_group($bizId, 'invoice', app_defaults('invoice'));
$reg = regional_config($bizId);
$dueDays = max(0, (int)($invDefaults['due_days'] ?? 15));

if (is_post()) {
    csrf_require();
    $issueNow = !empty($_POST['issue_now']);
    if ($issueNow) {
        require_permission('invoices.issue');
    }
    $names = $_POST['items_name'] ?? [];
    $items = [];
    if (is_array($names)) {
        foreach ($names as $i => $nm) {
            $items[] = [
                'product_id'       => $_POST['items_product_id'][$i] ?? null,
                'item_name'        => $nm,
                'description'      => $_POST['items_description'][$i] ?? '',
                'hsn_sac'          => $_POST['items_hsn'][$i] ?? '',
                'quantity'         => $_POST['items_qty'][$i] ?? 0,
                'unit'             => $_POST['items_unit'][$i] ?? 'Unit',
                'unit_price'       => $_POST['items_price'][$i] ?? 0,
                'discount_percent' => $_POST['items_discount'][$i] ?? 0,
                'tax_rate'         => $_POST['items_tax'][$i] ?? 0,
            ];
        }
    }
    $_POST['issue_now'] = $issueNow ? 1 : 0;
    $res = InvoiceService::save($bizId, (int)$user['id'], $_POST, $items, $editId > 0 ? $editId : null);
    if ($res['ok']) {
        flash('success', $issueNow ? 'Invoice issued and snapshot locked.' : 'Draft invoice saved.');
        redirect('invoice-view.php?id=' . $res['id']);
    }
    flash('error', (string)$res['error']);
}

$customers = DB::fetchAll('SELECT id, full_name, company_name, state FROM customers WHERE business_id = ? AND archived_at IS NULL ORDER BY full_name', [$bizId]);
$products = DB::fetchAll('SELECT id, name, description, hsn_sac, unit, selling_price, tax_rate FROM products WHERE business_id = ? AND archived_at IS NULL AND is_active = 1 ORDER BY name', [$bizId]);
$selectedCustomerId = $existing ? (int)$existing['customer_id'] : safe_int($_GET['customer_id'] ?? 0);

$pageTitle = $existing ? 'Edit Draft Invoice' : 'Create Invoice';
$extraJs = ['assets/js/forms.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb"><a href="invoices.php">Invoices</a><span>/</span><span><?= e($pageTitle) ?></span></div>
    <h1><?= e($pageTitle) ?></h1>
    <p class="page-subtitle">Totals, CGST/SGST/IGST splits, and balance due are computed server-side inside a database transaction.</p>
  </div>
</div>

<form method="post">
  <?= csrf_field() ?>
  <div class="card mb-4">
    <div class="card-body">
      <div class="form-grid-3">
        <div class="form-group">
          <label class="form-label">Customer <span class="req">*</span></label>
          <select name="customer_id" class="form-select" required>
            <option value="">Select customer...</option>
            <?php foreach ($customers as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $selectedCustomerId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['company_name'] ? $c['company_name'] . ' (' . $c['full_name'] . ')' : $c['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Invoice Type</label>
          <select name="invoice_type" class="form-select">
            <?php foreach (['gst' => 'GST Invoice', 'standard' => 'Standard Invoice', 'non_gst' => 'Non-GST Invoice', 'proforma' => 'Proforma Invoice', 'credit_note' => 'Credit Note'] as $k => $lbl): ?>
              <option value="<?= $k ?>" <?= ($existing['invoice_type'] ?? ($invDefaults['default_type'] ?? 'gst')) === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Tax Mode</label>
          <select name="tax_mode" id="taxModeSel" class="form-select">
            <option value="gst_intra" <?= ($existing['tax_mode'] ?? 'gst_intra') === 'gst_intra' ? 'selected' : '' ?>>Intra-State GST (CGST + SGST)</option>
            <option value="gst_inter" <?= ($existing['tax_mode'] ?? '') === 'gst_inter' ? 'selected' : '' ?>>Inter-State GST (IGST)</option>
            <option value="non_gst" <?= ($existing['tax_mode'] ?? '') === 'non_gst' ? 'selected' : '' ?>>Non-GST / Zero Tax</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Invoice Date <span class="req">*</span></label>
          <input type="date" name="invoice_date" class="form-control" value="<?= e($existing['invoice_date'] ?? date('Y-m-d')) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Due Date</label>
          <input type="date" name="due_date" class="form-control" value="<?= e($existing['due_date'] ?? date('Y-m-d', strtotime("+{$dueDays} days"))) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Place of Supply</label>
          <input type="text" name="place_of_supply" class="form-control" value="<?= e($existing['place_of_supply'] ?? '') ?>" placeholder="e.g., Maharashtra">
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h3 class="card-title">Line Items</h3>
      <button type="button" class="btn btn-outline btn-sm" id="addLineBtn"><?= icon('plus', 15) ?> Add Line Item</button>
    </div>
    <div class="table-wrap">
      <table class="data-table line-items-table">
        <thead><tr><th>Item / Description</th><th>HSN/SAC</th><th>Qty</th><th>Unit</th><th>Rate</th><th>Disc %</th><th>Tax %</th><th class="num">Total</th><th></th></tr></thead>
        <tbody id="lineItemsBody"></tbody>
      </table>
    </div>
  </div>

  <div class="grid grid-2 mb-4">
    <div class="card">
      <div class="card-body">
        <div class="form-group"><label class="form-label">Payment Terms</label><textarea name="payment_terms" class="form-control" rows="2"><?= e($existing['payment_terms'] ?? ($invDefaults['payment_terms'] ?? '')) ?></textarea></div>
        <div class="form-group"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"><?= e($existing['notes'] ?? ($invDefaults['default_notes'] ?? '')) ?></textarea></div>
        <div class="form-group mb-0"><label class="form-label">Footer Text</label><input type="text" name="footer_text" class="form-control" value="<?= e($existing['footer_text'] ?? ($invDefaults['footer_text'] ?? '')) ?>"></div>
      </div>
    </div>
    <div class="summary-box">
      <div class="doc-totals-row"><span class="text-muted">Subtotal</span><span id="sumSubtotal">₹0.00</span></div>
      <div class="doc-totals-row"><span class="text-muted">Discount</span><span id="sumDiscount">₹0.00</span></div>
      <div class="doc-totals-row"><span class="text-muted">Taxable Value</span><span id="sumTaxable">₹0.00</span></div>
      <div class="doc-totals-row tax-intra-row"><span class="text-muted">CGST</span><span id="sumCgst">₹0.00</span></div>
      <div class="doc-totals-row tax-intra-row"><span class="text-muted">SGST</span><span id="sumSgst">₹0.00</span></div>
      <div class="doc-totals-row tax-inter-row" style="display:none;"><span class="text-muted">IGST</span><span id="sumIgst">₹0.00</span></div>
      <div class="doc-totals-row"><span class="text-muted">Total Tax</span><span id="sumTax">₹0.00</span></div>
      <div class="doc-totals-row grand"><span>Grand Total (Preview)</span><span id="sumGrand">₹0.00</span></div>
      <div class="flex justify-end gap-2 mt-4 flex-wrap">
        <a href="invoices.php" class="btn btn-outline">Cancel</a>
        <button type="submit" name="issue_now" value="0" class="btn btn-dark">Save Draft</button>
        <?php if (can('invoices.issue', $user)): ?>
          <button type="submit" name="issue_now" value="1" class="btn btn-primary"><?= icon('check', 15) ?> Issue Invoice</button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
  YBTLineItems({
    tbodyId: 'lineItemsBody',
    addBtnId: 'addLineBtn',
    taxModeId: 'taxModeSel',
    currencySymbol: <?= json_encode((string)($reg['currency_symbol'] ?? '₹')) ?>,
    products: <?= json_encode($products, JSON_UNESCAPED_UNICODE) ?>,
    initialItems: <?= json_encode($existing['items'] ?? [], JSON_UNESCAPED_UNICODE) ?>
  });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
