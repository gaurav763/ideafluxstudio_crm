<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('dashboard-service');
load_service('invoice-service');

$user = require_permission('dashboard.view');
$bizId = (int)$user['business_id'];
InvoiceService::syncOverdueStatuses($bizId);

$dashDefaults = app_defaults('dashboard');
$bizDash = get_business_settings_group($bizId, 'dashboard', $dashDefaults);
$widgets = array_merge($dashDefaults['widgets'], is_array($bizDash['widgets'] ?? null) ? $bizDash['widgets'] : []);

$preset = (string)($_GET['period'] ?? ($bizDash['default_period'] ?? 'this_month'));
$range = DashboardService::resolveDateRange($preset, (string)($_GET['from'] ?? ''), (string)($_GET['to'] ?? ''));
$kpis = DashboardService::getKpis($bizId, $range);
$charts = DashboardService::getCharts($bizId, $range);
$reg = regional_config($bizId);

$recentInvoices = DB::fetchAll(
    "SELECT i.id, i.invoice_number, i.invoice_date, i.grand_total, i.balance_due, i.status, c.full_name, c.company_name
     FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
     WHERE i.business_id = ? AND i.archived_at IS NULL ORDER BY i.invoice_date DESC, i.id DESC LIMIT 6",
    [$bizId]
);
$overdueInvoices = DB::fetchAll(
    "SELECT i.id, i.invoice_number, i.due_date, i.balance_due, c.full_name, c.company_name
     FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
     WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void') AND i.balance_due > 0 AND i.due_date < CURDATE()
     ORDER BY i.due_date ASC LIMIT 6",
    [$bizId]
);
$recentPayments = DB::fetchAll(
    "SELECT p.id, p.payment_number, p.payment_date, p.method, p.amount, c.full_name, c.company_name
     FROM payments p INNER JOIN customers c ON c.id = p.customer_id
     WHERE p.business_id = ? AND p.status = 'recorded' ORDER BY p.payment_date DESC, p.id DESC LIMIT 6",
    [$bizId]
);
$upcomingTasks = DB::fetchAll(
    "SELECT t.id, t.title, t.due_date, t.priority, t.status, u.full_name AS assignee
     FROM tasks t LEFT JOIN users u ON u.id = t.assigned_to
     WHERE t.business_id = ? AND t.status IN ('pending','in_progress') ORDER BY t.due_date ASC LIMIT 6",
    [$bizId]
);

function render_delta(?float $pct): string
{
    if ($pct === null) return '';
    $cls = $pct >= 0 ? 'up' : 'down';
    $arrow = $pct >= 0 ? '+' : '';
    return '<span class="kpi-delta ' . $cls . '">' . $arrow . number_format($pct, 1) . '% vs prev</span>';
}

$pageTitle = 'Dashboard';
$loadCharts = true;
$extraJs = ['assets/js/dashboard.js'];
require __DIR__ . '/includes/header.php';
?>
<?php
// One line reminder while the free trial is running.
$dashBilling = billing_status((int)$user['business_id']);
if ($dashBilling['state'] === 'trial'):
    $trialLeft = (int)$dashBilling['trial_days_left'];
?>
<div class="card" style="border-color:#BAE6FD;background:#F0F9FF;margin-bottom:16px;">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 16px;">
    <div style="color:#075985;font-size:0.9rem;">
      <strong>Free trial: ends in <?= $trialLeft ?> day<?= $trialLeft === 1 ? '' : 's' ?></strong>
      &middot; <?= e(date('d M Y', strtotime((string)$dashBilling['trial_ends_at']))) ?>
    </div>
    <a href="<?= e(app_url('pay.php')) ?>" class="btn btn-primary btn-sm">Pay <?= e(billing_price_label()) ?></a>
  </div>
</div>
<?php endif; ?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Dashboard</h1>
    <p class="page-subtitle">Analytics for <strong><?= e($range['label']) ?></strong> (<?= e(format_date($range['from'])) ?> – <?= e(format_date($range['to'])) ?>) compared with previous period.</p>
  </div>
  <div class="page-actions">
    <form method="get" class="flex items-center gap-2 flex-wrap">
      <select name="period" class="form-select form-control-sm" onchange="if(this.value!=='custom') this.form.submit();" style="width:auto;">
        <?php foreach ([
          'today' => 'Today', 'yesterday' => 'Yesterday', 'last_7' => 'Last 7 Days', 'last_30' => 'Last 30 Days',
          'this_month' => 'This Month', 'prev_month' => 'Previous Month', 'this_quarter' => 'This Quarter',
          'this_year' => 'This Year', 'prev_year' => 'Previous Year', 'custom' => 'Custom Range',
        ] as $k => $lbl): ?>
          <option value="<?= $k ?>" <?= $range['preset'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($range['preset'] === 'custom'): ?>
        <input type="date" name="from" value="<?= e($range['from']) ?>" class="form-control form-control-sm" style="width:auto;">
        <input type="date" name="to" value="<?= e($range['to']) ?>" class="form-control form-control-sm" style="width:auto;">
        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
      <?php endif; ?>
    </form>
    <?php if (can('reports.view', $user)): ?>
      <a href="reports.php" class="btn btn-outline btn-sm"><?= icon('chart-bar', 15) ?> Reports</a>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($widgets['kpi_financial'])): ?>
<div class="text-xs font-semibold text-muted mb-2" style="letter-spacing:0.05em;">FINANCIAL OVERVIEW</div>
<div class="kpi-grid mb-4">
  <a href="invoices.php?from=<?= e($range['from']) ?>&to=<?= e($range['to']) ?>" class="kpi-card">
    <div class="kpi-top"><span class="kpi-label">Invoiced Revenue</span><span class="kpi-icon"><?= icon('receipt', 16) ?></span></div>
    <div class="kpi-value"><?= e(format_money($kpis['financial']['revenue'])) ?></div>
    <div class="kpi-meta"><span>Issued excl. void</span><?= render_delta($kpis['financial']['revenue_delta']) ?></div>
  </a>
  <a href="payments.php" class="kpi-card">
    <div class="kpi-top"><span class="kpi-label">Cash Received</span><span class="kpi-icon success"><?= icon('credit-card', 16) ?></span></div>
    <div class="kpi-value text-success"><?= e(format_money($kpis['financial']['cash_received'])) ?></div>
    <div class="kpi-meta"><span>Recorded receipts</span><?= render_delta($kpis['financial']['cash_delta']) ?></div>
  </a>
  <a href="invoices.php?status=overdue" class="kpi-card">
    <div class="kpi-top"><span class="kpi-label">Outstanding / Overdue</span><span class="kpi-icon danger"><?= icon('clock', 16) ?></span></div>
    <div class="kpi-value"><?= e(format_money($kpis['financial']['outstanding'])) ?></div>
    <div class="kpi-meta"><span class="text-danger">Overdue: <?= e(format_money($kpis['financial']['overdue'])) ?></span></div>
  </a>
  <a href="expenses.php" class="kpi-card">
    <div class="kpi-top"><span class="kpi-label">Expenses &amp; Net Cash</span><span class="kpi-icon warning"><?= icon('wallet', 16) ?></span></div>
    <div class="kpi-value"><?= e(format_money($kpis['financial']['net_cash_flow'])) ?></div>
    <div class="kpi-meta"><span>Outflow: <?= e(format_money($kpis['financial']['expenses'])) ?></span><?= render_delta($kpis['financial']['net_cash_delta']) ?></div>
  </a>
</div>
<?php endif; ?>

<?php if (!empty($widgets['kpi_customer']) || !empty($widgets['kpi_sales']) || !empty($widgets['kpi_activity'])): ?>
<div class="kpi-grid mb-4">
  <a href="invoices.php" class="kpi-card">
    <div class="kpi-label">Invoice Breakdown</div>
    <div class="kpi-value"><?= $kpis['financial']['total_invoices'] ?></div>
    <div class="kpi-meta"><span><?= $kpis['financial']['paid_invoices'] ?> paid &middot; <?= $kpis['financial']['partial_invoices'] ?> partial &middot; <?= $kpis['financial']['unpaid_invoices'] ?> unpaid</span></div>
  </a>
  <a href="customers.php" class="kpi-card">
    <div class="kpi-label">Customers</div>
    <div class="kpi-value"><?= $kpis['customer']['total'] ?></div>
    <div class="kpi-meta"><span><?= $kpis['customer']['new'] ?> new &middot; <?= $kpis['customer']['with_due'] ?> with due</span></div>
  </a>
  <a href="leads.php" class="kpi-card">
    <div class="kpi-label">Sales Pipeline</div>
    <div class="kpi-value"><?= e(format_money($kpis['sales']['pipeline_value'])) ?></div>
    <div class="kpi-meta"><span><?= $kpis['sales']['active_deals'] ?> active &middot; <?= $kpis['sales']['conversion_rate'] ?>% win rate</span></div>
  </a>
  <a href="tasks.php" class="kpi-card">
    <div class="kpi-label">Tasks &amp; Quotes</div>
    <div class="kpi-value"><?= $kpis['activity']['pending_tasks'] ?> open</div>
    <div class="kpi-meta"><span class="<?= $kpis['activity']['overdue_tasks'] > 0 ? 'text-danger' : '' ?>"><?= $kpis['activity']['overdue_tasks'] ?> overdue &middot; <?= $kpis['activity']['quotes_awaiting'] ?> quotes awaiting</span></div>
  </a>
</div>
<?php endif; ?>

<!-- Charts Grid (14 interactive Chart.js charts) -->
<div class="grid grid-2 mb-4">
  <div class="card"><div class="card-header"><h3 class="card-title">1. Revenue Trend (6 Months)</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartRevenue"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">2. Revenue vs Expenses</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartRevExp"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">3. Cash Inflows vs Outflows</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartCashflow"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">4. Invoice Status Distribution</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartInvStatus"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">5. Receivables Aging</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartAging"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">6. Sales Pipeline by Stage</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartPipeline"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">7. Lead Conversion Funnel</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartFunnel"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">8. Customer Acquisition Trend</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartAcq"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">9. Top Customers by Billed Amount</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartTopCust"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">10. Product / Service Sales</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartTopProd"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">11. Expense Categories</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartExpCats"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">12. Quotation Conversion</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartQuotes"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">13. Payment Collection Trend</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartPayments"></canvas></div></div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">14. New vs Returning Customers</h3></div><div class="card-body"><div class="chart-box"><canvas id="chartNewRet"></canvas></div></div></div>
</div>

<!-- Recent Operational Tables -->
<div class="grid grid-2">
  <div class="card">
    <div class="card-header"><h3 class="card-title">Recent Invoices</h3><a href="invoices.php" class="text-sm">View all</a></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Invoice</th><th>Customer</th><th class="num">Total</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (!$recentInvoices): ?><tr><td colspan="4" class="text-center text-muted" style="padding:20px;">No invoices yet.</td></tr>
        <?php else: foreach ($recentInvoices as $inv): ?>
          <tr>
            <td><a href="invoice-view.php?id=<?= (int)$inv['id'] ?>" class="font-mono font-semibold"><?= e($inv['invoice_number']) ?></a></td>
            <td><?= e($inv['company_name'] ?: $inv['full_name']) ?></td>
            <td class="num"><?= e(format_money($inv['grand_total'])) ?></td>
            <td><span class="badge <?= status_badge_class((string)$inv['status']) ?>"><?= e(label_from_slug((string)$inv['status'])) ?></span></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header"><h3 class="card-title">Overdue Invoices</h3><a href="invoices.php?status=overdue" class="text-sm">View all</a></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="num">Balance</th></tr></thead>
      <tbody>
        <?php if (!$overdueInvoices): ?><tr><td colspan="4" class="text-center text-muted" style="padding:20px;">No overdue invoices.</td></tr>
        <?php else: foreach ($overdueInvoices as $inv): ?>
          <tr>
            <td><a href="invoice-view.php?id=<?= (int)$inv['id'] ?>" class="font-mono font-semibold"><?= e($inv['invoice_number']) ?></a></td>
            <td><?= e($inv['company_name'] ?: $inv['full_name']) ?></td>
            <td class="text-danger"><?= e(format_date($inv['due_date'])) ?></td>
            <td class="num text-danger font-semibold"><?= e(format_money($inv['balance_due'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header"><h3 class="card-title">Recent Payments</h3><a href="payments.php" class="text-sm">View all</a></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Receipt</th><th>Customer</th><th>Method</th><th class="num">Amount</th></tr></thead>
      <tbody>
        <?php if (!$recentPayments): ?><tr><td colspan="4" class="text-center text-muted" style="padding:20px;">No payments yet.</td></tr>
        <?php else: foreach ($recentPayments as $p): ?>
          <tr>
            <td class="font-mono font-semibold"><?= e($p['payment_number']) ?></td>
            <td><?= e($p['company_name'] ?: $p['full_name']) ?></td>
            <td><?= e(label_from_slug((string)$p['method'])) ?></td>
            <td class="num text-success font-semibold"><?= e(format_money($p['amount'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>

  <div class="card">
    <div class="card-header"><h3 class="card-title">Upcoming Tasks</h3><a href="tasks.php" class="text-sm">View all</a></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Task</th><th>Due</th><th>Priority</th><th>Assignee</th></tr></thead>
      <tbody>
        <?php if (!$upcomingTasks): ?><tr><td colspan="4" class="text-center text-muted" style="padding:20px;">All caught up!</td></tr>
        <?php else: foreach ($upcomingTasks as $t): ?>
          <tr>
            <td class="font-semibold"><?= e($t['title']) ?></td>
            <td><?= e(format_date($t['due_date'])) ?></td>
            <td><span class="badge <?= in_array($t['priority'], ['high','urgent'], true) ? 'badge-danger' : 'badge-warning' ?>"><?= e(ucfirst((string)$t['priority'])) ?></span></td>
            <td class="text-sm text-muted"><?= e($t['assignee'] ?: '—') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  YBTDashboard(<?= json_encode($charts, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode((string)($reg['currency_symbol'] ?? '₹')) ?>);
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
