<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_permission('products.view');
$bizId = (int)$user['business_id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        require_permission('products.create');
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            flash('error', 'Product or service name is required.');
        } else {
            $id = DB::insert(
                'INSERT INTO products (business_id, item_type, name, sku, hsn_sac, category, description, unit, selling_price, cost_price, tax_rate, is_active, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $bizId,
                    in_array($_POST['item_type'] ?? '', ['product', 'service'], true) ? $_POST['item_type'] : 'service',
                    $name,
                    trim((string)($_POST['sku'] ?? '')) ?: null,
                    trim((string)($_POST['hsn_sac'] ?? '')) ?: null,
                    trim((string)($_POST['category'] ?? '')) ?: null,
                    trim((string)($_POST['description'] ?? '')) ?: null,
                    trim((string)($_POST['unit'] ?? 'Unit')) ?: 'Unit',
                    max(0, safe_float($_POST['selling_price'] ?? 0)),
                    ($_POST['cost_price'] ?? '') !== '' ? max(0, safe_float($_POST['cost_price'])) : null,
                    min(100, max(0, safe_float($_POST['tax_rate'] ?? 18))),
                    !empty($_POST['is_active']) ? 1 : 0,
                    (int)$user['id'],
                ]
            );
            log_activity($bizId, (int)$user['id'], 'product.created', 'Created product/service: ' . $name, 'product', $id);
            flash('success', 'Product/service added.');
        }
        redirect('products.php');
    } elseif ($action === 'update') {
        require_permission('products.edit');
        $id = safe_int($_POST['id'] ?? 0);
        $cur = DB::fetchOne('SELECT * FROM products WHERE id = ? AND business_id = ?', [$id, $bizId]);
        if ($cur) {
            $price = can('products.price', $user) ? max(0, safe_float($_POST['selling_price'] ?? $cur['selling_price'])) : (float)$cur['selling_price'];
            DB::query(
                'UPDATE products SET item_type=?, name=?, sku=?, hsn_sac=?, category=?, description=?, unit=?, selling_price=?, tax_rate=?, is_active=? WHERE id=? AND business_id=?',
                [
                    in_array($_POST['item_type'] ?? '', ['product', 'service'], true) ? $_POST['item_type'] : 'service',
                    trim((string)($_POST['name'] ?? $cur['name'])),
                    trim((string)($_POST['sku'] ?? '')) ?: null,
                    trim((string)($_POST['hsn_sac'] ?? '')) ?: null,
                    trim((string)($_POST['category'] ?? '')) ?: null,
                    trim((string)($_POST['description'] ?? '')) ?: null,
                    trim((string)($_POST['unit'] ?? 'Unit')) ?: 'Unit',
                    $price,
                    min(100, max(0, safe_float($_POST['tax_rate'] ?? 18))),
                    !empty($_POST['is_active']) ? 1 : 0,
                    $id, $bizId,
                ]
            );
            log_activity($bizId, (int)$user['id'], 'product.updated', 'Updated product/service #' . $id, 'product', $id);
            flash('success', 'Product/service updated.');
        }
        redirect('products.php');
    } elseif ($action === 'archive') {
        require_permission('products.archive');
        $id = safe_int($_POST['id'] ?? 0);
        DB::query('UPDATE products SET archived_at = NOW(), is_active = 0 WHERE id = ? AND business_id = ?', [$id, $bizId]);
        flash('success', 'Item archived.');
        redirect('products.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$type = (string)($_GET['type'] ?? '');
$where = ['business_id = ?', 'archived_at IS NULL'];
$params = [$bizId];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(name LIKE ? OR sku LIKE ? OR category LIKE ? OR hsn_sac LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($type, ['product', 'service'], true)) {
    $where[] = 'item_type = ?';
    $params[] = $type;
}
$items = DB::fetchAll('SELECT * FROM products WHERE ' . implode(' AND ', $where) . ' ORDER BY name ASC', $params);

$pageTitle = 'Products & Services';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Products &amp; Services</h1>
    <p class="page-subtitle">Catalog items auto-fill descriptions, rates, HSN/SAC codes, and tax rates during invoicing.</p>
  </div>
  <div class="page-actions">
    <?php if (can('products.create', $user)): ?>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="productModal"><?= icon('plus', 15) ?> Add Item</button>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <form method="get" class="filter-bar">
    <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm filter-search" placeholder="Search name, SKU, category, HSN/SAC...">
    <select name="type" class="form-select form-control-sm">
      <option value="">All Types</option>
      <option value="service" <?= $type === 'service' ? 'selected' : '' ?>>Services</option>
      <option value="product" <?= $type === 'product' ? 'selected' : '' ?>>Products</option>
    </select>
    <button type="submit" class="btn btn-outline btn-sm"><?= icon('filter', 14) ?> Filter</button>
  </form>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Type</th><th>SKU / HSN</th><th>Category</th><th class="num">Selling Price</th><th class="num">Tax %</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
        <?php if (!$items): ?>
          <tr><td colspan="8" class="text-center text-muted" style="padding:28px;">No products or services yet.</td></tr>
        <?php else: foreach ($items as $it): ?>
          <tr>
            <td>
              <div class="font-semibold"><?= e($it['name']) ?> <?php if (!empty($it['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></div>
              <?php if ($it['description']): ?><div class="text-xs text-muted truncate" style="max-width:280px;"><?= e($it['description']) ?></div><?php endif; ?>
            </td>
            <td><span class="badge badge-info"><?= e(ucfirst((string)$it['item_type'])) ?></span></td>
            <td class="text-sm font-mono"><?= e($it['sku'] ?: '—') ?><?= $it['hsn_sac'] ? '<div class="text-xs text-muted">HSN: ' . e($it['hsn_sac']) . '</div>' : '' ?></td>
            <td class="text-sm text-muted"><?= e($it['category'] ?: '—') ?></td>
            <td class="num font-semibold"><?= e(format_money($it['selling_price'])) ?> <span class="text-xs text-muted">/ <?= e($it['unit']) ?></span></td>
            <td class="num"><?= e(rtrim(rtrim((string)$it['tax_rate'], '0'), '.')) ?>%</td>
            <td><span class="badge <?= (int)$it['is_active'] === 1 ? 'badge-success' : 'badge-neutral' ?>"><?= (int)$it['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
            <td class="actions-cell">
              <?php if (can('products.archive', $user)): ?>
                <form method="post" style="display:inline;" data-confirm="Archive this item?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="archive">
                  <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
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

<?php if (can('products.create', $user)): ?>
<div class="modal-overlay" id="productModal" hidden>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Add Product / Service</h3><button type="button" class="icon-btn" data-close-modal="productModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Type</label><select name="item_type" class="form-select"><option value="service">Service</option><option value="product">Product</option></select></div>
          <div class="form-group"><label class="form-label">Name *</label><input type="text" name="name" class="form-control" required></div>
          <div class="form-group"><label class="form-label">SKU / Code</label><input type="text" name="sku" class="form-control"></div>
          <div class="form-group"><label class="form-label">HSN / SAC</label><input type="text" name="hsn_sac" class="form-control"></div>
          <div class="form-group"><label class="form-label">Category</label><input type="text" name="category" class="form-control"></div>
          <div class="form-group"><label class="form-label">Unit</label><input type="text" name="unit" class="form-control" value="Unit"></div>
          <div class="form-group"><label class="form-label">Selling Price *</label><input type="number" step="0.01" min="0" name="selling_price" class="form-control" value="0" required></div>
          <div class="form-group"><label class="form-label">Cost Price (optional)</label><input type="number" step="0.01" min="0" name="cost_price" class="form-control"></div>
          <div class="form-group"><label class="form-label">Default Tax Rate (%)</label><input type="number" step="0.01" min="0" max="100" name="tax_rate" class="form-control" value="18"></div>
          <div class="form-group" style="justify-content:flex-end;"><label class="checkbox-row"><input type="checkbox" name="is_active" value="1" checked><span>Active in catalog</span></label></div>
          <div class="form-group span-full"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="productModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Item</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
