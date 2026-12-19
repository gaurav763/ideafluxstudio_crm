<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('quotation-service');

$user = require_permission('quotations.view');
$bizId = (int)$user['business_id'];
$id = safe_int($_GET['id'] ?? 0);
$q = QuotationService::get($bizId, $id);
if (!$q) {
    flash('error', 'Quotation not found.');
    redirect('quotations.php');
}

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'convert') {
        require_permission('quotations.approve');
        $res = QuotationService::convertToInvoice($bizId, (int)$user['id'], $id);
        if ($res['ok']) {
            flash('success', 'Quotation converted into draft invoice.');
            redirect('invoice-view.php?id=' . $res['invoice_id']);
        }
        flash('error', (string)$res['error']);
    } elseif ($action === 'status') {
        require_permission('quotations.edit');
        $st = (string)($_POST['status'] ?? 'sent');
        if (in_array($st, ['draft', 'sent', 'accepted', 'rejected', 'expired'], true)) {
            DB::query('UPDATE quotations SET status = ? WHERE id = ? AND business_id = ?', [$st, $id, $bizId]);
            flash('success', 'Quotation status updated.');
        }
    }
    redirect('quotation-view.php?id=' . $id);
}

$biz = $q['business_snapshot'] ?: [];
$cust = $q['customer_snapshot'] ?: [];
$pageTitle = 'Quotation ' . $q['quotation_number'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header no-print">
  <div class="page-header-left">
    <div class="breadcrumb"><a href="quotations.php">Quotations</a><span>/</span><span><?= e($q['quotation_number']) ?></span></div>
    <h1>Quotation <?= e($q['quotation_number']) ?> <span class="badge <?= status_badge_class((string)$q['status']) ?>"><?= e(ucfirst((string)$q['status'])) ?></span></h1>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()"><?= icon('printer', 15) ?> Print</button>
    <a href="download.php?type=quotation_pdf&id=<?= $id ?>" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Download PDF</a>
    <?php if ($q['status'] !== 'converted' && can('quotations.edit', $user)): ?>
      <a href="quotation-create.php?id=<?= $id ?>" class="btn btn-outline btn-sm"><?= icon('edit', 15) ?> Edit</a>
    <?php endif; ?>
    <?php if ($q['status'] !== 'converted' && can('quotations.approve', $user)): ?>
      <form method="post" style="display:inline;" data-confirm="Convert this quotation to a draft invoice? The original quotation will be preserved.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="convert">
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('receipt', 15) ?> Convert to Invoice</button>
      </form>
    <?php elseif (!empty($q['converted_invoice_id'])): ?>
      <a href="invoice-view.php?id=<?= (int)$q['converted_invoice_id'] ?>" class="btn btn-success btn-sm">View Invoice &rarr;</a>
    <?php endif; ?>
  </div>
</div>

<div class="doc-sheet">
  <div class="doc-header">
    <div>
      <h2 style="color:#075985;font-size:1.35rem;margin-bottom:4px;"><?= e($biz['name'] ?? 'Ideafluxstudio_crm') ?></h2>
      <div class="text-sm text-muted"><?= e($biz['address_line1'] ?? '') ?> <?= e(trim(($biz['city'] ?? '') . ' ' . ($biz['state'] ?? '') . ' ' . ($biz['postal_code'] ?? ''))) ?></div>
      <?php if (!empty($biz['email']) || !empty($biz['phone'])): ?><div class="text-sm text-muted"><?= e($biz['phone'] ?? '') ?> <?= !empty($biz['email']) ? '&middot; ' . e($biz['email']) : '' ?></div><?php endif; ?>
      <?php if (!empty($biz['gstin'])): ?><div class="text-xs font-mono mt-1">GSTIN: <?= e($biz['gstin']) ?></div><?php endif; ?>
    </div>
    <div class="text-right">
      <div style="font-size:1.5rem;font-weight:700;letter-spacing:0.04em;">QUOTATION</div>
      <div class="font-mono font-semibold" style="color:#0EA5E9;"><?= e($q['quotation_number']) ?></div>
      <div class="text-sm text-muted mt-1">Date: <?= e(format_date($q['quotation_date'])) ?></div>
      <?php if ($q['valid_until']): ?><div class="text-sm text-muted">Valid Until: <?= e(format_date($q['valid_until'])) ?></div><?php endif; ?>
    </div>
  </div>

  <div class="mb-4">
    <div class="text-xs font-semibold text-muted mb-1">PREPARED FOR</div>
    <strong><?= e(($cust['company_name'] ?? '') ?: ($cust['full_name'] ?? $q['customer_name'])) ?></strong>
    <?php if (!empty($cust['company_name']) && !empty($cust['full_name'])): ?><div class="text-sm">Attn: <?= e($cust['full_name']) ?></div><?php endif; ?>
    <?php if (!empty($cust['billing_address'])): ?><div class="text-sm text-muted"><?= e($cust['billing_address']) ?></div><?php endif; ?>
    <?php if (!empty($cust['gstin'])): ?><div class="text-xs font-mono">GSTIN: <?= e($cust['gstin']) ?></div><?php endif; ?>
  </div>

  <table class="data-table mb-4">
    <thead><tr><th>Item</th><th>HSN/SAC</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Disc</th><th class="num">Tax</th><th class="num">Total</th></tr></thead>
    <tbody>
      <?php foreach ($q['items'] as $it): ?>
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
    <div class="doc-totals-row"><span>Subtotal</span><span><?= e(format_money($q['subtotal'])) ?></span></div>
    <?php if ((float)$q['discount_total'] > 0): ?><div class="doc-totals-row"><span>Discount</span><span>-<?= e(format_money($q['discount_total'])) ?></span></div><?php endif; ?>
    <?php if ((float)$q['cgst_total'] > 0): ?>
      <div class="doc-totals-row"><span>CGST</span><span><?= e(format_money($q['cgst_total'])) ?></span></div>
      <div class="doc-totals-row"><span>SGST</span><span><?= e(format_money($q['sgst_total'])) ?></span></div>
    <?php endif; ?>
    <?php if ((float)$q['igst_total'] > 0): ?><div class="doc-totals-row"><span>IGST</span><span><?= e(format_money($q['igst_total'])) ?></span></div><?php endif; ?>
    <div class="doc-totals-row grand"><span>Grand Total</span><span><?= e(format_money($q['grand_total'])) ?></span></div>
  </div>

  <p class="text-xs text-muted mt-3"><strong>Amount in words:</strong> <?= e(amount_in_words_inr((float)$q['grand_total'])) ?></p>
  <?php if ($q['notes']): ?><div class="mt-3 text-sm"><strong>Notes:</strong> <?= nl2br(e($q['notes'])) ?></div><?php endif; ?>
  <?php if ($q['terms']): ?><div class="mt-2 text-sm text-muted"><strong>Terms:</strong> <?= nl2br(e($q['terms'])) ?></div><?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
