<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('invoice-service');
load_service('export-service');

$user = require_permission('invoices.view');
$bizId = (int)$user['business_id'];
InvoiceService::syncOverdueStatuses($bizId);

$where = ['i.business_id = ?', 'i.archived_at IS NULL'];
$params = [$bizId];

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(i.invoice_number LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)';
    array_push($params, $like, $like, $like);
}
$status = (string)($_GET['status'] ?? '');
if (in_array($status, ['draft', 'issued', 'partial', 'paid', 'overdue', 'void'], true)) {
    $where[] = 'i.status = ?';
    $params[] = $status;
} elseif ($status === 'unpaid') {
    $where[] = "i.status IN ('issued','overdue')";
}
$from = trim((string)($_GET['from'] ?? ''));
$to = trim((string)($_GET['to'] ?? ''));
if ($from !== '') { $where[] = 'i.invoice_date >= ?'; $params[] = $from; }
if ($to !== '') { $where[] = 'i.invoice_date <= ?'; $params[] = $to; }

$whereSql = implode(' AND ', $where);

if (($_GET['export'] ?? '') === 'csv') {
    require_permission('invoices.export');
    $exportRows = DB::fetchAll(
        "SELECT i.invoice_number, i.invoice_type, i.invoice_date, i.due_date, c.full_name, c.company_name,
                i.subtotal, i.discount_total, i.tax_total, i.grand_total, i.amount_paid, i.balance_due, i.status
         FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
         WHERE {$whereSql} ORDER BY i.invoice_date DESC",
        $params
    );
    $csv = array_map(static fn($r) => array_values($r), $exportRows);
    log_activity($bizId, (int)$user['id'], 'invoice.exported', 'Exported ' . count($csv) . ' invoices to CSV');
    ExportService::streamCsv('invoices-' . date('Ymd') . '.csv', ['Invoice #', 'Type', 'Date', 'Due Date', 'Customer', 'Company', 'Subtotal', 'Discount', 'Tax', 'Grand Total', 'Paid', 'Balance', 'Status'], $csv);
}

$total = (int)DB::fetchValue("SELECT COUNT(*) FROM invoices i INNER JOIN customers c ON c.id = i.customer_id WHERE {$whereSql}", $params, 0);
$pg = generate_pagination($total, max(1, safe_int($_GET['page'] ?? 1)), 20);
$rows = DB::fetchAll(
    "SELECT i.*, c.full_name AS customer_name, c.company_name AS customer_company
     FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
     WHERE {$whereSql}
     ORDER BY i.invoice_date DESC, i.id DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
    $params
);

$summary = DB::fetchOne(
    "SELECT
        COALESCE(SUM(CASE WHEN i.status NOT IN ('draft','void') THEN i.grand_total ELSE 0 END), 0) AS total_invoiced,
        COALESCE(SUM(CASE WHEN i.status NOT IN ('draft','void') THEN i.amount_paid ELSE 0 END), 0) AS total_paid,
        COALESCE(SUM(CASE WHEN i.status NOT IN ('draft','void') THEN i.balance_due ELSE 0 END), 0) AS total_due
     FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
     WHERE {$whereSql}",
    $params
);

$pageTitle = 'Billing & Invoices';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Billing &amp; Invoices</h1>
    <p class="page-subtitle">Create GST/non-GST invoices, preserve historical snapshots, download PDFs, and track collections.</p>
  </div>
  <div class="page-actions">
    <?php if (can('invoices.export', $user)): ?>
      <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export CSV</a>
    <?php endif; ?>
    <?php if (can('invoices.create', $user)): ?>
      <a href="invoice-create.php" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> Create Invoice</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-3 mb-4">
  <div class="kpi-card"><div class="kpi-label">Filtered Invoiced Revenue</div><div class="kpi-value"><?= e(format_money($summary['total_invoiced'] ?? 0)) ?></div><div class="kpi-meta"><span>Excludes draft &amp; void</span></div></div>
  <div class="kpi-card"><div class="kpi-label">Applied Payments</div><div class="kpi-value text-success"><?= e(format_money($summary['total_paid'] ?? 0)) ?></div><div class="kpi-meta"><span>Reconciled receipts</span></div></div>
  <div class="kpi-card"><div class="kpi-label">Outstanding Balance</div><div class="kpi-value text-danger"><?= e(format_money($summary['total_due'] ?? 0)) ?></div><div class="kpi-meta"><span>Due from customers</span></div></div>
</div>

<div class="card">
  <form method="get" class="filter-bar">
    <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm filter-search" placeholder="Search invoice # or customer...">
    <select name="status" class="form-select form-control-sm">
      <option value="">All Statuses</option>
      <?php foreach (['draft', 'issued', 'partial', 'paid', 'overdue', 'void'] as $st): ?>
        <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(label_from_slug($st)) ?></option>
      <?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm" title="From date">
    <input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm" title="To date">
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Filter</button>
    <?php if ($q || $status || $from || $to): ?><a href="invoices.php" class="btn btn-ghost btn-sm">Clear</a><?php endif; ?>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Invoice #</th><th>Customer</th><th>Type</th><th>Date</th><th>Due</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="10" class="text-center text-muted" style="padding:28px;">No invoices found.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td><a href="invoice-view.php?id=<?= (int)$r['id'] ?>" class="font-mono font-semibold"><?= e($r['invoice_number']) ?></a> <?php if (!empty($r['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></td>
            <td><a href="customer-view.php?id=<?= (int)$r['customer_id'] ?>"><?= e($r['customer_company'] ?: $r['customer_name']) ?></a></td>
            <td class="text-xs text-muted"><?= e(label_from_slug((string)$r['invoice_type'])) ?></td>
            <td><?= e(format_date($r['invoice_date'])) ?></td>
            <td class="<?= $r['status'] === 'overdue' ? 'text-danger font-semibold' : '' ?>"><?= e(format_date($r['due_date'])) ?></td>
            <td class="num font-semibold"><?= e(format_money($r['grand_total'])) ?></td>
            <td class="num text-success"><?= e(format_money($r['amount_paid'])) ?></td>
            <td class="num <?= (float)$r['balance_due'] > 0 ? 'text-danger font-semibold' : 'text-muted' ?>"><?= e(format_money($r['balance_due'])) ?></td>
            <td><span class="badge <?= status_badge_class((string)$r['status']) ?>"><?= e(label_from_slug((string)$r['status'])) ?></span></td>
            <td class="actions-cell">
              <a href="invoice-view.php?id=<?= (int)$r['id'] ?>" class="icon-btn icon-btn-sm" title="View"><?= icon('eye', 15) ?></a>
              <?php if (can('invoices.print', $user)): ?>
                <a href="download.php?type=invoice_pdf&id=<?= (int)$r['id'] ?>" class="icon-btn icon-btn-sm" title="PDF"><?= icon('download', 15) ?></a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($pg) ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
