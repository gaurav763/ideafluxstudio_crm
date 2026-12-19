<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('export-service');

$user = require_permission('expenses.view');
$bizId = (int)$user['business_id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        require_permission('expenses.create');
        $desc = trim((string)($_POST['description'] ?? ''));
        $amt = round(safe_float($_POST['amount'] ?? 0), 2);
        if ($desc === '' || $amt <= 0) {
            flash('error', 'Description and a positive amount are required.');
            redirect('expenses.php');
        }
        $receiptFileId = null;
        if (!empty($_FILES['receipt']['name'])) {
            $chk = validate_upload($_FILES['receipt'], ['pdf', 'jpg', 'jpeg', 'png', 'webp'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], (int)app_config('storage.max_upload_bytes', 5242880));
            if ($chk['ok']) {
                $stored = 'rcpt_' . bin2hex(random_bytes(12)) . '.' . $chk['ext'];
                $dest = (string)app_config('storage.uploads') . '/' . $stored;
                if (move_uploaded_file($_FILES['receipt']['tmp_name'], $dest)) {
                    $receiptFileId = DB::insert(
                        'INSERT INTO files (business_id, category, original_name, stored_name, relative_path, mime_type, size_bytes, checksum_sha256, uploaded_by)
                         VALUES (?, "receipt", ?, ?, ?, ?, ?, ?, ?)',
                        [$bizId, $chk['original'], $stored, 'uploads/' . $stored, $chk['mime'], (int)filesize($dest), hash_file('sha256', $dest) ?: null, (int)$user['id']]
                    );
                }
            } else {
                flash('warning', 'Expense saved, but receipt upload rejected: ' . $chk['error']);
            }
        }
        $id = DB::insert(
            'INSERT INTO expenses (business_id, category_id, expense_date, description, vendor, amount, method, reference_number, receipt_file_id, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $bizId,
                safe_int($_POST['category_id'] ?? 0) ?: null,
                trim((string)($_POST['expense_date'] ?? date('Y-m-d'))),
                $desc,
                trim((string)($_POST['vendor'] ?? '')) ?: null,
                $amt,
                in_array($_POST['method'] ?? '', ['cash', 'bank_transfer', 'upi', 'card', 'cheque', 'other'], true) ? $_POST['method'] : 'bank_transfer',
                trim((string)($_POST['reference_number'] ?? '')) ?: null,
                $receiptFileId,
                trim((string)($_POST['notes'] ?? '')) ?: null,
                (int)$user['id'],
            ]
        );
        log_activity($bizId, (int)$user['id'], 'expense.created', 'Recorded expense: ' . $desc . ' (' . format_money($amt) . ')', 'expense', $id);
        flash('success', 'Expense recorded.');
        redirect('expenses.php');
    } elseif ($action === 'add_category') {
        require_permission('expenses.create');
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name !== '') {
            DB::query('INSERT IGNORE INTO expense_categories (business_id, name, color) VALUES (?, ?, ?)', [$bizId, $name, preg_match('/^#[0-9A-Fa-f]{6}$/', (string)($_POST['color'] ?? '')) ? $_POST['color'] : '#0EA5E9']);
            flash('success', 'Expense category added.');
        }
        redirect('expenses.php');
    } elseif ($action === 'archive') {
        require_permission('expenses.archive');
        DB::query('UPDATE expenses SET archived_at = NOW() WHERE id = ? AND business_id = ?', [safe_int($_POST['id'] ?? 0), $bizId]);
        flash('success', 'Expense archived.');
        redirect('expenses.php');
    }
}

$catFilter = safe_int($_GET['category_id'] ?? 0);
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
$where = ['e.business_id = ?', 'e.archived_at IS NULL'];
$params = [$bizId];
if ($catFilter > 0) { $where[] = 'e.category_id = ?'; $params[] = $catFilter; }
if ($from !== '') { $where[] = 'e.expense_date >= ?'; $params[] = $from; }
if ($to !== '') { $where[] = 'e.expense_date <= ?'; $params[] = $to; }

$rows = DB::fetchAll(
    'SELECT e.*, ec.name AS category_name, ec.color AS category_color
     FROM expenses e LEFT JOIN expense_categories ec ON ec.id = e.category_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY e.expense_date DESC, e.id DESC LIMIT 200',
    $params
);

if (($_GET['export'] ?? '') === 'csv') {
    $csv = array_map(static fn($r) => [$r['expense_date'], $r['category_name'] ?: 'Uncategorized', $r['description'], $r['vendor'], $r['method'], $r['reference_number'], $r['amount']], $rows);
    ExportService::streamCsv('expenses-' . date('Ymd') . '.csv', ['Date', 'Category', 'Description', 'Vendor', 'Method', 'Reference', 'Amount'], $csv);
}

$categories = DB::fetchAll('SELECT * FROM expense_categories WHERE business_id = ? AND is_active = 1 ORDER BY name', [$bizId]);
$totalExp = array_sum(array_map(static fn($r) => (float)$r['amount'], $rows));
$openNewModal = ($_GET['action'] ?? '') === 'new' && can('expenses.create', $user);

$pageTitle = 'Expenses';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Expenses</h1>
    <p class="page-subtitle">Track operating outflows, vendor bills, receipts, and expense categories.</p>
  </div>
  <div class="page-actions">
    <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export CSV</a>
    <?php if (can('expenses.create', $user)): ?>
      <button type="button" class="btn btn-outline btn-sm" data-open-modal="catModal"><?= icon('plus', 15) ?> Category</button>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="expModal"><?= icon('plus', 15) ?> Add Expense</button>
    <?php endif; ?>
  </div>
</div>

<div class="card mb-4"><div class="card-body flex items-center justify-between flex-wrap gap-3">
  <div><div class="text-xs text-muted font-semibold">TOTAL RECORDED EXPENSES (SHOWN)</div><div class="kpi-value text-danger"><?= e(format_money($totalExp)) ?></div></div>
  <div class="text-sm text-muted"><?= count($rows) ?> entries</div>
</div></div>

<div class="card">
  <form method="get" class="filter-bar">
    <select name="category_id" class="form-select form-control-sm">
      <option value="">All Categories</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $catFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm">
    <input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm">
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Filter</button>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Vendor</th><th>Method</th><th class="num">Amount</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="7" class="text-center text-muted" style="padding:28px;">No expenses recorded yet.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td><?= e(format_date($r['expense_date'])) ?></td>
            <td><span class="badge badge-neutral" style="border-left:3px solid <?= e($r['category_color'] ?: '#0EA5E9') ?>;border-radius:4px;"><?= e($r['category_name'] ?: 'General') ?></span></td>
            <td><div class="font-semibold"><?= e($r['description']) ?> <?php if (!empty($r['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></div><?php if ($r['reference_number']): ?><div class="text-xs text-muted font-mono">Ref: <?= e($r['reference_number']) ?></div><?php endif; ?></td>
            <td class="text-sm text-muted"><?= e($r['vendor'] ?: '—') ?></td>
            <td><?= e(label_from_slug((string)$r['method'])) ?></td>
            <td class="num font-semibold text-danger"><?= e(format_money($r['amount'])) ?></td>
            <td class="actions-cell">
              <?php if (!empty($r['receipt_file_id'])): ?>
                <a href="download.php?type=file&id=<?= (int)$r['receipt_file_id'] ?>" class="icon-btn icon-btn-sm" title="Download receipt"><?= icon('download', 15) ?></a>
              <?php endif; ?>
              <?php if (can('expenses.archive', $user)): ?>
                <form method="post" style="display:inline;" data-confirm="Archive this expense entry?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="archive">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button type="submit" class="icon-btn icon-btn-sm text-danger" title="Archive"><?= icon('archive', 15) ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (can('expenses.create', $user)): ?>
<div class="modal-overlay" id="expModal" <?= $openNewModal ? '' : 'hidden' ?>>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Add Expense</h3><button type="button" class="icon-btn" data-close-modal="expModal"><?= icon('x', 18) ?></button></div>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group span-full"><label class="form-label">Description *</label><input type="text" name="description" class="form-control" required placeholder="e.g., Office broadband monthly bill"></div>
          <div class="form-group"><label class="form-label">Amount *</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Date *</label><input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
          <div class="form-group"><label class="form-label">Category</label>
            <select name="category_id" class="form-select">
              <option value="">Uncategorized</option>
              <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Method</label>
            <select name="method" class="form-select">
              <option value="bank_transfer">Bank Transfer</option><option value="upi">UPI</option><option value="card">Card</option><option value="cash">Cash</option><option value="cheque">Cheque</option><option value="other">Other</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Vendor</label><input type="text" name="vendor" class="form-control"></div>
          <div class="form-group"><label class="form-label">Reference #</label><input type="text" name="reference_number" class="form-control"></div>
          <div class="form-group span-full"><label class="form-label">Receipt (PDF/JPG/PNG, max 5MB)</label><input type="file" name="receipt" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
          <div class="form-group span-full"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="expModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Expense</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="catModal" hidden>
  <div class="modal-box" style="max-width:400px;">
    <div class="modal-header"><h3 class="modal-title">Add Expense Category</h3><button type="button" class="icon-btn" data-close-modal="catModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_category">
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Category Name *</label><input type="text" name="name" class="form-control" required></div>
        <div class="form-group mb-0"><label class="form-label">Color</label><input type="color" name="color" class="form-control" value="#0EA5E9" style="height:38px;padding:2px;"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" data-close-modal="catModal">Cancel</button><button type="submit" class="btn btn-primary">Add</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
