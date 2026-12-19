<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('customer-service');

$user = require_permission('customers.view');
$bizId = (int)$user['business_id'];
$id = safe_int($_GET['id'] ?? 0);
$customer = CustomerService::get($bizId, $id);

if (!$customer) {
    flash('error', 'Customer not found.');
    redirect('customers.php');
}

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'update') {
        require_permission('customers.edit');
        $res = CustomerService::update($bizId, (int)$user['id'], $id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Customer profile updated.' : (string)$res['error']);
        redirect('customer-view.php?id=' . $id . '&tab=' . urlencode((string)($_POST['tab'] ?? 'overview')));
    } elseif ($action === 'save_note') {
        require_permission('customers.edit');
        DB::query('UPDATE customers SET notes = ? WHERE id = ? AND business_id = ?', [trim((string)($_POST['notes'] ?? '')) ?: null, $id, $bizId]);
        log_activity($bizId, (int)$user['id'], 'customer.note_updated', 'Updated notes for ' . $customer['full_name'], 'customer', $id);
        flash('success', 'Customer notes saved.');
        redirect('customer-view.php?id=' . $id . '&tab=notes');
    }
}

$tab = (string)($_GET['tab'] ?? 'overview');
$invoices = DB::fetchAll('SELECT * FROM invoices WHERE business_id = ? AND customer_id = ? AND archived_at IS NULL ORDER BY invoice_date DESC, id DESC', [$bizId, $id]);
$payments = DB::fetchAll('SELECT * FROM payments WHERE business_id = ? AND customer_id = ? ORDER BY payment_date DESC, id DESC', [$bizId, $id]);
$quotes = DB::fetchAll('SELECT * FROM quotations WHERE business_id = ? AND customer_id = ? AND archived_at IS NULL ORDER BY quotation_date DESC, id DESC', [$bizId, $id]);
$tasks = DB::fetchAll('SELECT t.*, u.full_name AS assignee_name FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to WHERE t.business_id = ? AND t.customer_id = ? ORDER BY t.due_date ASC', [$bizId, $id]);
$activities = DB::fetchAll('SELECT a.*, u.full_name AS actor_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.business_id = ? AND a.entity_type = "customer" AND a.entity_id = ? ORDER BY a.created_at DESC LIMIT 30', [$bizId, $id]);

$pageTitle = $customer['company_name'] ?: $customer['full_name'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <div class="breadcrumb"><a href="customers.php">Customers</a><span>/</span><span><?= e($pageTitle) ?></span></div>
    <h1><?= e($pageTitle) ?> <?php if (!empty($customer['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></h1>
    <p class="page-subtitle"><?= e($customer['full_name']) ?> &middot; <?= e(ucfirst((string)$customer['customer_type'])) ?> &middot; <span class="badge <?= status_badge_class((string)$customer['status']) ?>"><?= e(ucfirst((string)$customer['status'])) ?></span></p>
  </div>
  <div class="page-actions">
    <?php if (can('invoices.create', $user)): ?>
      <a href="invoice-create.php?customer_id=<?= $id ?>" class="btn btn-primary btn-sm"><?= icon('receipt', 15) ?> New Invoice</a>
    <?php endif; ?>
    <?php if (can('quotations.create', $user)): ?>
      <a href="quotation-create.php?customer_id=<?= $id ?>" class="btn btn-outline btn-sm"><?= icon('file-description', 15) ?> New Quotation</a>
    <?php endif; ?>
    <?php if (can('payments.record', $user)): ?>
      <a href="payments.php?action=new&customer_id=<?= $id ?>" class="btn btn-outline btn-sm"><?= icon('credit-card', 15) ?> Record Payment</a>
    <?php endif; ?>
    <?php if (can('customers.edit', $user)): ?>
      <button type="button" class="btn btn-outline btn-sm" data-open-modal="editCustomerModal"><?= icon('edit', 15) ?> Edit</button>
    <?php endif; ?>
  </div>
</div>

<div class="kpi-grid mb-4">
  <div class="kpi-card">
    <div class="kpi-label">Total Billed</div>
    <div class="kpi-value"><?= e(format_money($customer['total_billed'])) ?></div>
    <div class="kpi-meta"><span><?= (int)$customer['invoice_count'] ?> invoices</span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Total Received</div>
    <div class="kpi-value text-success"><?= e(format_money($customer['total_received'])) ?></div>
    <div class="kpi-meta"><span><?= count($payments) ?> receipts</span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Outstanding Balance</div>
    <div class="kpi-value <?= (float)$customer['total_outstanding'] > 0 ? 'text-danger' : '' ?>"><?= e(format_money($customer['total_outstanding'])) ?></div>
    <div class="kpi-meta"><span>Open receivable</span></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Quotations</div>
    <div class="kpi-value"><?= count($quotes) ?></div>
    <div class="kpi-meta"><span><?= count($tasks) ?> linked tasks</span></div>
  </div>
</div>

<div class="tabs">
  <a href="?id=<?= $id ?>&tab=overview" class="tab-link<?= $tab === 'overview' ? ' active' : '' ?>"><?= icon('user', 15) ?> Overview</a>
  <a href="?id=<?= $id ?>&tab=invoices" class="tab-link<?= $tab === 'invoices' ? ' active' : '' ?>"><?= icon('receipt', 15) ?> Invoices (<?= count($invoices) ?>)</a>
  <a href="?id=<?= $id ?>&tab=payments" class="tab-link<?= $tab === 'payments' ? ' active' : '' ?>"><?= icon('credit-card', 15) ?> Payments (<?= count($payments) ?>)</a>
  <a href="?id=<?= $id ?>&tab=quotations" class="tab-link<?= $tab === 'quotations' ? ' active' : '' ?>"><?= icon('file-description', 15) ?> Quotations (<?= count($quotes) ?>)</a>
  <a href="?id=<?= $id ?>&tab=activities" class="tab-link<?= $tab === 'activities' ? ' active' : '' ?>"><?= icon('history', 15) ?> Activities</a>
  <a href="?id=<?= $id ?>&tab=notes" class="tab-link<?= $tab === 'notes' ? ' active' : '' ?>"><?= icon('edit', 15) ?> Notes</a>
</div>

<?php if ($tab === 'overview'): ?>
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Contact &amp; Tax Information</h3></div>
      <div class="card-body">
        <div class="stat-row"><span class="text-muted">Full Name</span><strong><?= e($customer['full_name']) ?></strong></div>
        <div class="stat-row"><span class="text-muted">Company</span><strong><?= e($customer['company_name'] ?: '—') ?></strong></div>
        <div class="stat-row"><span class="text-muted">Email</span><span><?= e($customer['email'] ?: '—') ?></span></div>
        <div class="stat-row"><span class="text-muted">Mobile</span><span><?= e($customer['mobile'] ?: '—') ?></span></div>
        <div class="stat-row"><span class="text-muted">GSTIN</span><span class="font-mono"><?= e($customer['gstin'] ?: '—') ?></span></div>
        <div class="stat-row"><span class="text-muted">PAN</span><span class="font-mono"><?= e($customer['pan'] ?: '—') ?></span></div>
        <div class="stat-row"><span class="text-muted">Category</span><span><?= e($customer['category'] ?: '—') ?></span></div>
        <div class="stat-row"><span class="text-muted">Tags</span><span><?= e($customer['tags'] ?: '—') ?></span></div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><h3 class="card-title">Addresses</h3></div>
      <div class="card-body">
        <div class="mb-3">
          <div class="text-xs text-muted font-semibold mb-1">BILLING ADDRESS</div>
          <p class="mb-0"><?= nl2br(e($customer['billing_address'] ?: '—')) ?></p>
          <p class="text-sm text-muted mb-0"><?= e(trim(($customer['city'] ?? '') . ' ' . ($customer['state'] ?? '') . ' ' . ($customer['postal_code'] ?? '') . ' ' . ($customer['country'] ?? ''))) ?></p>
        </div>
        <div>
          <div class="text-xs text-muted font-semibold mb-1">SHIPPING ADDRESS</div>
          <p class="mb-0"><?= nl2br(e($customer['shipping_address'] ?: 'Same as billing')) ?></p>
        </div>
      </div>
    </div>
  </div>
<?php elseif ($tab === 'invoices'): ?>
  <div class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Invoice #</th><th>Date</th><th>Due Date</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php if (!$invoices): ?>
            <tr><td colspan="8" class="text-center text-muted" style="padding:28px;">No invoices yet for this customer.</td></tr>
          <?php else: foreach ($invoices as $inv): ?>
            <tr>
              <td><a href="invoice-view.php?id=<?= (int)$inv['id'] ?>" class="font-semibold font-mono"><?= e($inv['invoice_number']) ?></a></td>
              <td><?= e(format_date($inv['invoice_date'])) ?></td>
              <td><?= e(format_date($inv['due_date'])) ?></td>
              <td class="num"><?= e(format_money($inv['grand_total'])) ?></td>
              <td class="num text-success"><?= e(format_money($inv['amount_paid'])) ?></td>
              <td class="num <?= (float)$inv['balance_due'] > 0 ? 'text-danger font-semibold' : '' ?>"><?= e(format_money($inv['balance_due'])) ?></td>
              <td><span class="badge <?= status_badge_class((string)$inv['status']) ?>"><?= e(label_from_slug((string)$inv['status'])) ?></span></td>
              <td class="actions-cell"><a href="invoice-view.php?id=<?= (int)$inv['id'] ?>" class="btn btn-sm btn-outline">View</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php elseif ($tab === 'payments'): ?>
  <div class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Receipt #</th><th>Date</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (!$payments): ?>
            <tr><td colspan="6" class="text-center text-muted" style="padding:28px;">No payments recorded yet.</td></tr>
          <?php else: foreach ($payments as $p): ?>
            <tr>
              <td class="font-mono font-semibold"><?= e($p['payment_number']) ?></td>
              <td><?= e(format_date($p['payment_date'])) ?></td>
              <td><?= e(label_from_slug((string)$p['method'])) ?></td>
              <td><?= e($p['reference_number'] ?: '—') ?></td>
              <td class="num font-semibold"><?= e(format_money($p['amount'])) ?></td>
              <td><span class="badge <?= status_badge_class((string)$p['status']) ?>"><?= e(ucfirst((string)$p['status'])) ?></span></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php elseif ($tab === 'quotations'): ?>
  <div class="card">
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Quotation #</th><th>Date</th><th>Valid Until</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php if (!$quotes): ?>
            <tr><td colspan="6" class="text-center text-muted" style="padding:28px;">No quotations yet.</td></tr>
          <?php else: foreach ($quotes as $q): ?>
            <tr>
              <td><a href="quotation-view.php?id=<?= (int)$q['id'] ?>" class="font-mono font-semibold"><?= e($q['quotation_number']) ?></a></td>
              <td><?= e(format_date($q['quotation_date'])) ?></td>
              <td><?= e(format_date($q['valid_until'])) ?></td>
              <td class="num"><?= e(format_money($q['grand_total'])) ?></td>
              <td><span class="badge <?= status_badge_class((string)$q['status']) ?>"><?= e(ucfirst((string)$q['status'])) ?></span></td>
              <td class="actions-cell"><a href="quotation-view.php?id=<?= (int)$q['id'] ?>" class="btn btn-sm btn-outline">View</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php elseif ($tab === 'activities'): ?>
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Linked Tasks</h3></div>
      <div class="card-body">
        <?php if (!$tasks): ?><p class="text-muted mb-0">No tasks linked to this customer.</p><?php else: ?>
          <?php foreach ($tasks as $t): ?>
            <div class="stat-row">
              <div>
                <div class="font-semibold"><?= e($t['title']) ?></div>
                <div class="text-xs text-muted">Due: <?= e(format_date($t['due_date'])) ?> &middot; <?= e($t['assignee_name'] ?: 'Unassigned') ?></div>
              </div>
              <span class="badge <?= status_badge_class((string)$t['status']) ?>"><?= e(label_from_slug((string)$t['status'])) ?></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><h3 class="card-title">Audit History</h3></div>
      <div class="card-body">
        <?php if (!$activities): ?><p class="text-muted mb-0">No recorded events yet.</p><?php else: ?>
          <?php foreach ($activities as $a): ?>
            <div class="stat-row">
              <div>
                <div class="text-sm"><?= e($a['summary']) ?></div>
                <div class="text-xs text-muted"><?= e($a['actor_name'] ?: 'System') ?> &middot; <?= e(format_datetime($a['created_at'])) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php elseif ($tab === 'notes'): ?>
  <div class="card">
    <div class="card-body">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_note">
        <div class="form-group">
          <label class="form-label">Internal Customer Notes</label>
          <textarea name="notes" class="form-control" rows="6" <?= can('customers.edit', $user) ? '' : 'readonly' ?>><?= e($customer['notes'] ?? '') ?></textarea>
        </div>
        <?php if (can('customers.edit', $user)): ?>
          <button type="submit" class="btn btn-primary btn-sm">Save Notes</button>
        <?php endif; ?>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if (can('customers.edit', $user)): ?>
<div class="modal-overlay" id="editCustomerModal" hidden>
  <div class="modal-box modal-box-lg">
    <div class="modal-header">
      <h3 class="modal-title">Edit Customer</h3>
      <button type="button" class="icon-btn" data-close-modal="editCustomerModal"><?= icon('x', 18) ?></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Type</label>
            <select name="customer_type" class="form-select">
              <option value="business" <?= $customer['customer_type'] === 'business' ? 'selected' : '' ?>>Business</option>
              <option value="individual" <?= $customer['customer_type'] === 'individual' ? 'selected' : '' ?>>Individual</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <option value="active" <?= $customer['status'] === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="inactive" <?= $customer['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Full Name *</label><input type="text" name="full_name" class="form-control" value="<?= e($customer['full_name']) ?>" required></div>
          <div class="form-group"><label class="form-label">Company Name</label><input type="text" name="company_name" class="form-control" value="<?= e($customer['company_name']) ?>"></div>
          <div class="form-group"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?= e($customer['email']) ?>"></div>
          <div class="form-group"><label class="form-label">Mobile</label><input type="text" name="mobile" class="form-control" value="<?= e($customer['mobile']) ?>"></div>
          <div class="form-group"><label class="form-label">GSTIN</label><input type="text" name="gstin" class="form-control" value="<?= e($customer['gstin']) ?>"></div>
          <div class="form-group"><label class="form-label">PAN</label><input type="text" name="pan" class="form-control" value="<?= e($customer['pan']) ?>"></div>
          <div class="form-group span-full"><label class="form-label">Billing Address</label><textarea name="billing_address" class="form-control" rows="2"><?= e($customer['billing_address']) ?></textarea></div>
          <div class="form-group"><label class="form-label">City</label><input type="text" name="city" class="form-control" value="<?= e($customer['city']) ?>"></div>
          <div class="form-group"><label class="form-label">State</label><input type="text" name="state" class="form-control" value="<?= e($customer['state']) ?>"></div>
          <div class="form-group"><label class="form-label">Postal Code</label><input type="text" name="postal_code" class="form-control" value="<?= e($customer['postal_code']) ?>"></div>
          <div class="form-group"><label class="form-label">Category</label><input type="text" name="category" class="form-control" value="<?= e($customer['category']) ?>"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="editCustomerModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
