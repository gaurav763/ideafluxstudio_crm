<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('customer-service');
load_service('export-service');

$user = require_permission('customers.view');
$bizId = (int)$user['business_id'];

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    require_permission('customers.export');
    $data = CustomerService::list($bizId, $_GET, 1, 5000);
    $rows = [];
    foreach ($data['rows'] as $r) {
        $rows[] = [
            $r['id'], $r['customer_type'], $r['full_name'], $r['company_name'], $r['email'],
            $r['mobile'], $r['city'], $r['state'], $r['gstin'], $r['category'],
            $r['total_billed'], $r['total_received'], $r['total_outstanding'], $r['status'],
        ];
    }
    log_activity($bizId, (int)$user['id'], 'customer.exported', 'Exported ' . count($rows) . ' customers to CSV');
    ExportService::streamCsv('customers-' . date('Ymd') . '.csv', ['ID', 'Type', 'Name', 'Company', 'Email', 'Mobile', 'City', 'State', 'GSTIN', 'Category', 'Billed', 'Received', 'Outstanding', 'Status'], $rows);
}

// POST actions
if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        require_permission('customers.create');
        $res = CustomerService::create($bizId, (int)$user['id'], $_POST);
        if ($res['ok']) {
            flash('success', 'Customer added successfully.');
            redirect('customer-view.php?id=' . $res['id']);
        }
        flash('error', (string)$res['error']);
    } elseif ($action === 'update') {
        require_permission('customers.edit');
        $id = safe_int($_POST['id'] ?? 0);
        $res = CustomerService::update($bizId, (int)$user['id'], $id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Customer updated.' : (string)$res['error']);
        redirect('customers.php');
    } elseif ($action === 'archive') {
        require_permission('customers.archive');
        $id = safe_int($_POST['id'] ?? 0);
        $res = CustomerService::archive($bizId, (int)$user['id'], $id);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Customer archived.' : (string)$res['error']);
        redirect('customers.php');
    }
}

$filters = [
    'q'                => trim((string)($_GET['q'] ?? '')),
    'status'           => (string)($_GET['status'] ?? ''),
    'type'             => (string)($_GET['type'] ?? ''),
    'outstanding_only' => !empty($_GET['outstanding']),
    'sort'             => (string)($_GET['sort'] ?? 'created'),
    'dir'              => (string)($_GET['dir'] ?? 'DESC'),
];
$page = max(1, safe_int($_GET['page'] ?? 1));
$list = CustomerService::list($bizId, $filters, $page, 20);
$openNewModal = ($_GET['action'] ?? '') === 'new' && can('customers.create', $user);

$pageTitle = 'Customers';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Customers</h1>
    <p class="page-subtitle">Manage client profiles, billing totals, and outstanding balances.</p>
  </div>
  <div class="page-actions">
    <?php if (can('customers.export', $user)): ?>
      <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline btn-sm">
        <?= icon('download', 15) ?> Export CSV
      </a>
    <?php endif; ?>
    <?php if (can('customers.create', $user)): ?>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="customerModal">
        <?= icon('user-plus', 15) ?> Add Customer
      </button>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <form method="get" class="filter-bar">
    <input type="search" name="q" value="<?= e($filters['q']) ?>" class="form-control form-control-sm filter-search" placeholder="Search name, company, email, mobile, GSTIN...">
    <select name="type" class="form-select form-control-sm">
      <option value="">All Types</option>
      <option value="business" <?= $filters['type'] === 'business' ? 'selected' : '' ?>>Business</option>
      <option value="individual" <?= $filters['type'] === 'individual' ? 'selected' : '' ?>>Individual</option>
    </select>
    <select name="status" class="form-select form-control-sm">
      <option value="">All Statuses</option>
      <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active</option>
      <option value="inactive" <?= $filters['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
    </select>
    <select name="sort" class="form-select form-control-sm">
      <option value="created" <?= $filters['sort'] === 'created' ? 'selected' : '' ?>>Newest</option>
      <option value="name" <?= $filters['sort'] === 'name' ? 'selected' : '' ?>>Name</option>
      <option value="billed" <?= $filters['sort'] === 'billed' ? 'selected' : '' ?>>Highest Billed</option>
      <option value="outstanding" <?= $filters['sort'] === 'outstanding' ? 'selected' : '' ?>>Highest Outstanding</option>
    </select>
    <label class="checkbox-row text-sm">
      <input type="checkbox" name="outstanding" value="1" <?= $filters['outstanding_only'] ? 'checked' : '' ?>>
      <span>With Balance Due</span>
    </label>
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Filter</button>
    <?php if ($filters['q'] || $filters['status'] || $filters['type'] || $filters['outstanding_only']): ?>
      <a href="customers.php" class="btn btn-ghost btn-sm">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (!$list['rows']): ?>
    <div class="empty-state">
      <div class="empty-state-icon"><?= icon('users', 24) ?></div>
      <h3>No customers found</h3>
      <p>Add your first customer to start creating quotations, invoices, and tracking payments.</p>
      <?php if (can('customers.create', $user)): ?>
        <button type="button" class="btn btn-primary btn-sm" data-open-modal="customerModal"><?= icon('plus', 15) ?> Add Customer</button>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Customer</th>
            <th>Contact</th>
            <th>Location</th>
            <th class="num">Billed</th>
            <th class="num">Received</th>
            <th class="num">Outstanding</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($list['rows'] as $c): ?>
            <tr>
              <td>
                <a href="customer-view.php?id=<?= (int)$c['id'] ?>" class="font-semibold">
                  <?= e($c['company_name'] ?: $c['full_name']) ?>
                </a>
                <?php if (!empty($c['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?>
                <div class="text-xs text-muted">
                  <?= e(ucfirst((string)$c['customer_type'])) ?>
                  <?= $c['company_name'] ? ' &middot; ' . e($c['full_name']) : '' ?>
                  <?= $c['gstin'] ? ' &middot; GST: ' . e($c['gstin']) : '' ?>
                </div>
              </td>
              <td>
                <div class="text-sm"><?= e($c['mobile'] ?: '—') ?></div>
                <div class="text-xs text-muted"><?= e($c['email'] ?: '') ?></div>
              </td>
              <td class="text-sm text-muted"><?= e(trim(($c['city'] ?? '') . ($c['city'] && $c['state'] ? ', ' : '') . ($c['state'] ?? '')) ?: '—') ?></td>
              <td class="num"><?= e(format_money($c['total_billed'])) ?></td>
              <td class="num text-success"><?= e(format_money($c['total_received'])) ?></td>
              <td class="num <?= (float)$c['total_outstanding'] > 0 ? 'text-danger font-semibold' : 'text-muted' ?>"><?= e(format_money($c['total_outstanding'])) ?></td>
              <td><span class="badge <?= status_badge_class((string)$c['status']) ?>"><?= e(ucfirst((string)$c['status'])) ?></span></td>
              <td class="actions-cell">
                <a href="customer-view.php?id=<?= (int)$c['id'] ?>" class="icon-btn icon-btn-sm" title="View customer"><?= icon('eye', 15) ?></a>
                <?php if (can('customers.archive', $user)): ?>
                  <form method="post" style="display:inline;" data-confirm="Archive this customer? Historical invoices and payments will be preserved." data-confirm-title="Archive Customer" data-confirm-ok="Archive">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="archive">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button type="submit" class="icon-btn icon-btn-sm text-danger" title="Archive"><?= icon('archive', 15) ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= render_pagination($list['pagination']) ?>
  <?php endif; ?>
</div>

<?php if (can('customers.create', $user)): ?>
<div class="modal-overlay" id="customerModal" <?= $openNewModal ? '' : 'hidden' ?>>
  <div class="modal-box modal-box-lg">
    <div class="modal-header">
      <h3 class="modal-title">Add New Customer</h3>
      <button type="button" class="icon-btn" data-close-modal="customerModal" aria-label="Close"><?= icon('x', 18) ?></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Customer Type</label>
            <select name="customer_type" class="form-select">
              <option value="business">Business</option>
              <option value="individual">Individual</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Full Name <span class="req">*</span></label>
            <input type="text" name="full_name" class="form-control" required>
          </div>
          <div class="form-group">
            <label class="form-label">Company Name</label>
            <input type="text" name="company_name" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Category / Segment</label>
            <input type="text" name="category" class="form-control" placeholder="e.g., Retail, Agency, Enterprise">
          </div>
          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Mobile</label>
            <input type="text" name="mobile" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">GSTIN</label>
            <input type="text" name="gstin" class="form-control" maxlength="20">
          </div>
          <div class="form-group">
            <label class="form-label">PAN</label>
            <input type="text" name="pan" class="form-control" maxlength="15">
          </div>
          <div class="form-group span-full">
            <label class="form-label">Billing Address</label>
            <textarea name="billing_address" class="form-control" rows="2"></textarea>
          </div>
          <div class="form-group">
            <label class="form-label">City</label>
            <input type="text" name="city" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">State</label>
            <input type="text" name="state" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Postal Code</label>
            <input type="text" name="postal_code" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Tags</label>
            <input type="text" name="tags" class="form-control" placeholder="VIP, Repeat, Wholesale">
          </div>
          <div class="form-group span-full">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" rows="2"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="customerModal">Cancel</button>
        <button type="submit" class="btn btn-primary"><?= icon('check', 15) ?> Save Customer</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
