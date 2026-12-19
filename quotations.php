<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('quotation-service');

$user = require_permission('quotations.view');
$bizId = (int)$user['business_id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'convert') {
        require_permission('quotations.approve');
        $res = QuotationService::convertToInvoice($bizId, (int)$user['id'], safe_int($_POST['id'] ?? 0));
        if ($res['ok']) {
            flash('success', 'Quotation converted to draft invoice.');
            redirect('invoice-view.php?id=' . $res['invoice_id']);
        }
        flash('error', (string)$res['error']);
        redirect('quotations.php');
    } elseif ($action === 'archive') {
        require_permission('quotations.archive');
        DB::query('UPDATE quotations SET archived_at = NOW() WHERE id = ? AND business_id = ?', [safe_int($_POST['id'] ?? 0), $bizId]);
        flash('success', 'Quotation archived.');
        redirect('quotations.php');
    }
}

$status = (string)($_GET['status'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));
$where = ['qt.business_id = ?', 'qt.archived_at IS NULL'];
$params = [$bizId];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(qt.quotation_number LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)';
    array_push($params, $like, $like, $like);
}
if (in_array($status, ['draft', 'sent', 'accepted', 'rejected', 'expired', 'converted'], true)) {
    $where[] = 'qt.status = ?';
    $params[] = $status;
}

$rows = DB::fetchAll(
    'SELECT qt.*, c.full_name AS customer_name, c.company_name AS customer_company
     FROM quotations qt INNER JOIN customers c ON c.id = qt.customer_id
     WHERE ' . implode(' AND ', $where) . ' ORDER BY qt.quotation_date DESC, qt.id DESC',
    $params
);

$pageTitle = 'Quotations';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Quotations &amp; Estimates</h1>
    <p class="page-subtitle">Send itemized proposals and convert accepted quotes directly into invoices.</p>
  </div>
  <div class="page-actions">
    <?php if (can('quotations.create', $user)): ?>
      <a href="quotation-create.php" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> New Quotation</a>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <form method="get" class="filter-bar">
    <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm filter-search" placeholder="Search quotation # or customer...">
    <select name="status" class="form-select form-control-sm">
      <option value="">All Statuses</option>
      <?php foreach (['draft', 'sent', 'accepted', 'rejected', 'expired', 'converted'] as $st): ?>
        <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Filter</button>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Quotation #</th><th>Customer</th><th>Date</th><th>Valid Until</th><th class="num">Total</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="7" class="text-center text-muted" style="padding:28px;">No quotations found.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr>
            <td><a href="quotation-view.php?id=<?= (int)$r['id'] ?>" class="font-mono font-semibold"><?= e($r['quotation_number']) ?></a> <?php if (!empty($r['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></td>
            <td><?= e($r['customer_company'] ?: $r['customer_name']) ?></td>
            <td><?= e(format_date($r['quotation_date'])) ?></td>
            <td><?= e(format_date($r['valid_until'])) ?></td>
            <td class="num font-semibold"><?= e(format_money($r['grand_total'])) ?></td>
            <td><span class="badge <?= status_badge_class((string)$r['status']) ?>"><?= e(ucfirst((string)$r['status'])) ?></span></td>
            <td class="actions-cell">
              <a href="quotation-view.php?id=<?= (int)$r['id'] ?>" class="icon-btn icon-btn-sm" title="View"><?= icon('eye', 15) ?></a>
              <a href="download.php?type=quotation_pdf&id=<?= (int)$r['id'] ?>" class="icon-btn icon-btn-sm" title="Download PDF"><?= icon('download', 15) ?></a>
              <?php if (can('quotations.approve', $user) && $r['status'] !== 'converted'): ?>
                <form method="post" style="display:inline;" data-confirm="Convert this quotation into a draft invoice?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="convert">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline">To Invoice</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
