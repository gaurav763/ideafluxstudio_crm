<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('export-service');

$user = require_permission('reports.view');
$bizId = (int)$user['business_id'];

$reportTabs = [
    'revenue'     => 'Revenue',
    'invoices'    => 'Invoices',
    'payments'    => 'Payments',
    'receivables' => 'Outstanding',
    'aging'       => 'Overdue Aging',
    'expenses'    => 'Expenses',
    'customers'   => 'Customers',
    'products'    => 'Products/Services',
    'leads'       => 'Lead Conversion',
    'quotations'  => 'Quotations',
    'managers'    => 'Manager Activity',
    'ai'          => 'AI Summaries',
];

$tab = isset($reportTabs[$_GET['type'] ?? '']) ? (string)$_GET['type'] : 'revenue';
$from = trim((string)($_GET['from'] ?? date('Y-m-01', strtotime('-5 months'))));
$to = trim((string)($_GET['to'] ?? date('Y-m-d')));

$headers = [];
$rows = [];
$totalLabel = '';
$totalValue = null;

switch ($tab) {
    case 'revenue':
        $headers = ['Month', 'Invoice Count', 'Taxable Value', 'Tax Total', 'Invoiced Revenue'];
        $data = DB::fetchAll(
            "SELECT DATE_FORMAT(invoice_date, '%Y-%m') AS ym, COUNT(*) AS cnt, SUM(taxable_total) AS taxable, SUM(tax_total) AS tax, SUM(grand_total) AS total
             FROM invoices WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND invoice_date BETWEEN ? AND ?
             GROUP BY ym ORDER BY ym DESC",
            [$bizId, $from, $to]
        );
        $sum = 0;
        foreach ($data as $r) {
            $sum += (float)$r['total'];
            $rows[] = [$r['ym'], $r['cnt'], format_money($r['taxable']), format_money($r['tax']), format_money($r['total'])];
        }
        $totalLabel = 'Total Invoiced Revenue'; $totalValue = format_money($sum);
        break;
    case 'invoices':
        $headers = ['Invoice #', 'Date', 'Customer', 'Status', 'Grand Total', 'Paid', 'Balance'];
        $data = DB::fetchAll(
            "SELECT i.invoice_number, i.invoice_date, COALESCE(NULLIF(c.company_name,''), c.full_name) AS cust, i.status, i.grand_total, i.amount_paid, i.balance_due
             FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.invoice_date BETWEEN ? AND ? ORDER BY i.invoice_date DESC",
            [$bizId, $from, $to]
        );
        foreach ($data as $r) $rows[] = [$r['invoice_number'], format_date($r['invoice_date']), $r['cust'], label_from_slug((string)$r['status']), format_money($r['grand_total']), format_money($r['amount_paid']), format_money($r['balance_due'])];
        break;
    case 'payments':
        $headers = ['Receipt #', 'Date', 'Customer', 'Method', 'Reference', 'Status', 'Amount'];
        $data = DB::fetchAll(
            "SELECT p.payment_number, p.payment_date, COALESCE(NULLIF(c.company_name,''), c.full_name) AS cust, p.method, p.reference_number, p.status, p.amount
             FROM payments p INNER JOIN customers c ON c.id = p.customer_id
             WHERE p.business_id = ? AND p.payment_date BETWEEN ? AND ? ORDER BY p.payment_date DESC",
            [$bizId, $from, $to]
        );
        $sum = 0;
        foreach ($data as $r) {
            if ($r['status'] === 'recorded') $sum += (float)$r['amount'];
            $rows[] = [$r['payment_number'], format_date($r['payment_date']), $r['cust'], label_from_slug((string)$r['method']), $r['reference_number'] ?: '—', ucfirst((string)$r['status']), format_money($r['amount'])];
        }
        $totalLabel = 'Recorded Cash Collected'; $totalValue = format_money($sum);
        break;
    case 'receivables':
        $headers = ['Invoice #', 'Customer', 'Due Date', 'Grand Total', 'Paid', 'Balance Due'];
        $data = DB::fetchAll(
            "SELECT i.invoice_number, COALESCE(NULLIF(c.company_name,''), c.full_name) AS cust, i.due_date, i.grand_total, i.amount_paid, i.balance_due
             FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void') AND i.balance_due > 0 ORDER BY i.due_date ASC",
            [$bizId]
        );
        $sum = 0;
        foreach ($data as $r) { $sum += (float)$r['balance_due']; $rows[] = [$r['invoice_number'], $r['cust'], format_date($r['due_date']), format_money($r['grand_total']), format_money($r['amount_paid']), format_money($r['balance_due'])]; }
        $totalLabel = 'Total Receivables'; $totalValue = format_money($sum);
        break;
    case 'aging':
        $headers = ['Invoice #', 'Customer', 'Due Date', 'Days Overdue', 'Bucket', 'Balance Due'];
        $data = DB::fetchAll(
            "SELECT i.invoice_number, COALESCE(NULLIF(c.company_name,''), c.full_name) AS cust, i.due_date,
                    GREATEST(0, DATEDIFF(CURDATE(), i.due_date)) AS days_past, i.balance_due
             FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void') AND i.balance_due > 0 ORDER BY days_past DESC",
            [$bizId]
        );
        foreach ($data as $r) {
            $d = (int)$r['days_past'];
            $bucket = $d === 0 ? 'Not Due' : ($d <= 30 ? '1–30 Days' : ($d <= 60 ? '31–60 Days' : ($d <= 90 ? '61–90 Days' : '90+ Days')));
            $rows[] = [$r['invoice_number'], $r['cust'], format_date($r['due_date']), $d, $bucket, format_money($r['balance_due'])];
        }
        break;
    case 'expenses':
        $headers = ['Date', 'Category', 'Description', 'Vendor', 'Method', 'Amount'];
        $data = DB::fetchAll(
            "SELECT e.expense_date, COALESCE(ec.name, 'Uncategorized') AS cat, e.description, e.vendor, e.method, e.amount
             FROM expenses e LEFT JOIN expense_categories ec ON ec.id = e.category_id
             WHERE e.business_id = ? AND e.archived_at IS NULL AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC",
            [$bizId, $from, $to]
        );
        $sum = 0;
        foreach ($data as $r) { $sum += (float)$r['amount']; $rows[] = [format_date($r['expense_date']), $r['cat'], $r['description'], $r['vendor'] ?: '—', label_from_slug((string)$r['method']), format_money($r['amount'])]; }
        $totalLabel = 'Total Expenses'; $totalValue = format_money($sum);
        break;
    case 'customers':
        $headers = ['Customer', 'City', 'Invoices', 'Billed', 'Received', 'Outstanding'];
        $data = DB::fetchAll(
            "SELECT COALESCE(NULLIF(c.company_name,''), c.full_name) AS cust, c.city,
                    COUNT(DISTINCT CASE WHEN i.status NOT IN ('draft','void') THEN i.id END) AS inv_cnt,
                    COALESCE(SUM(CASE WHEN i.status NOT IN ('draft','void') THEN i.grand_total ELSE 0 END), 0) AS billed,
                    COALESCE(SUM(CASE WHEN i.status NOT IN ('draft','void') THEN i.amount_paid ELSE 0 END), 0) AS paid,
                    COALESCE(SUM(CASE WHEN i.status NOT IN ('draft','void') THEN i.balance_due ELSE 0 END), 0) AS due
             FROM customers c LEFT JOIN invoices i ON i.customer_id = c.id AND i.archived_at IS NULL
             WHERE c.business_id = ? AND c.archived_at IS NULL GROUP BY c.id ORDER BY billed DESC",
            [$bizId]
        );
        foreach ($data as $r) $rows[] = [$r['cust'], $r['city'] ?: '—', $r['inv_cnt'], format_money($r['billed']), format_money($r['paid']), format_money($r['due'])];
        break;
    case 'products':
        $headers = ['Item Name', 'Units Sold', 'Revenue (excl. void)'];
        $data = DB::fetchAll(
            "SELECT ii.item_name, SUM(ii.quantity) AS qty, SUM(ii.line_total) AS total
             FROM invoice_items ii INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void') AND i.invoice_date BETWEEN ? AND ?
             GROUP BY ii.item_name ORDER BY total DESC",
            [$bizId, $from, $to]
        );
        foreach ($data as $r) $rows[] = [$r['item_name'], rtrim(rtrim((string)$r['qty'], '0'), '.'), format_money($r['total'])];
        break;
    case 'leads':
        $headers = ['Stage', 'Status', 'Leads Count', 'Pipeline Value'];
        $data = DB::fetchAll(
            "SELECT stage, status, COUNT(*) AS cnt, SUM(deal_value) AS val
             FROM leads WHERE business_id = ? AND archived_at IS NULL GROUP BY stage, status ORDER BY val DESC",
            [$bizId]
        );
        foreach ($data as $r) $rows[] = [ucfirst((string)$r['stage']), ucfirst((string)$r['status']), $r['cnt'], format_money($r['val'])];
        break;
    case 'quotations':
        $headers = ['Status', 'Count', 'Total Value'];
        $data = DB::fetchAll(
            "SELECT status, COUNT(*) AS cnt, SUM(grand_total) AS val
             FROM quotations WHERE business_id = ? AND archived_at IS NULL GROUP BY status",
            [$bizId]
        );
        foreach ($data as $r) $rows[] = [ucfirst((string)$r['status']), $r['cnt'], format_money($r['val'])];
        break;
    case 'managers':
        $headers = ['User', 'Role', 'Actions Logged', 'Last Activity'];
        $data = DB::fetchAll(
            "SELECT u.full_name, u.role_slug, COUNT(a.id) AS actions, MAX(a.created_at) AS last_act
             FROM users u LEFT JOIN activity_logs a ON a.user_id = u.id AND a.business_id = u.business_id
             WHERE u.business_id = ? GROUP BY u.id ORDER BY actions DESC",
            [$bizId]
        );
        foreach ($data as $r) $rows[] = [$r['full_name'], ucfirst((string)$r['role_slug']), $r['actions'], $r['last_act'] ? format_datetime($r['last_act']) : '—'];
        break;
    case 'ai':
        $headers = ['Date', 'Provider / Model', 'Summary Excerpt'];
        $data = DB::fetchAll(
            "SELECT m.created_at, CONCAT(COALESCE(m.provider_label,'Local'), ' / ', COALESCE(m.model_label,'Built-in')) AS mdl, LEFT(m.content, 160) AS excerpt
             FROM ai_messages m WHERE m.business_id = ? AND m.role = 'assistant' ORDER BY m.created_at DESC LIMIT 30",
            [$bizId]
        );
        foreach ($data as $r) $rows[] = [format_datetime($r['created_at']), $r['mdl'], $r['excerpt']];
        break;
}

if (($_GET['export'] ?? '') === 'csv') {
    require_permission('reports.export');
    log_activity($bizId, (int)$user['id'], 'report.exported', 'Exported report: ' . $reportTabs[$tab]);
    ExportService::streamCsv('report-' . $tab . '-' . date('Ymd') . '.csv', $headers, $rows);
}

$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header no-print">
  <div class="page-header-left">
    <h1>Reports &amp; Analytics</h1>
    <p class="page-subtitle">Filter, print, and export authoritative business reports.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()"><?= icon('printer', 15) ?> Print</button>
    <?php if (can('reports.export', $user)): ?>
      <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-primary btn-sm"><?= icon('download', 15) ?> Export CSV</a>
    <?php endif; ?>
  </div>
</div>

<div class="tabs no-print">
  <?php foreach ($reportTabs as $k => $lbl): ?>
    <a href="?type=<?= e($k) ?>&from=<?= e($from) ?>&to=<?= e($to) ?>" class="tab-link<?= $tab === $k ? ' active' : '' ?>"><?= e($lbl) ?></a>
  <?php endforeach; ?>
</div>

<div class="card">
  <form method="get" class="filter-bar no-print">
    <input type="hidden" name="type" value="<?= e($tab) ?>">
    <span class="text-sm font-semibold">Date Range:</span>
    <input type="date" name="from" value="<?= e($from) ?>" class="form-control form-control-sm">
    <span class="text-muted">to</span>
    <input type="date" name="to" value="<?= e($to) ?>" class="form-control form-control-sm">
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Apply</button>
    <?php if ($totalLabel && $totalValue !== null): ?>
      <span style="margin-left:auto;" class="text-sm"><strong><?= e($totalLabel) ?>:</strong> <span class="font-bold text-primary"><?= e($totalValue) ?></span></span>
    <?php endif; ?>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="<?= count($headers) ?>" class="text-center text-muted" style="padding:28px;">No records found for this report and date range.</td></tr>
        <?php else: foreach ($rows as $row): ?>
          <tr><?php foreach ($row as $cell): ?><td><?= e($cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
