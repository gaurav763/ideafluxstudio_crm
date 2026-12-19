<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('customer-service');

$user = require_permission('leads.view');
$bizId = (int)$user['business_id'];
$stages = get_setting($bizId, 'pipeline', 'stages', app_defaults('pipeline_stages'));
if (!is_array($stages) || !$stages) {
    $stages = app_defaults('pipeline_stages');
}
$stageKeys = array_column($stages, 'key');

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        require_permission('leads.create');
        $title = trim((string)($_POST['title'] ?? ''));
        $contact = trim((string)($_POST['contact_name'] ?? ''));
        if ($title === '' || $contact === '') {
            flash('error', 'Deal title and contact name are required.');
        } else {
            $stage = in_array($_POST['stage'] ?? '', $stageKeys, true) ? $_POST['stage'] : 'new';
            $status = $stage === 'won' ? 'won' : ($stage === 'lost' ? 'lost' : 'open');
            $lid = DB::insert(
                'INSERT INTO leads (business_id, title, contact_name, company_name, email, phone, source, stage, status, deal_value, expected_close_date, follow_up_date, assigned_to, notes, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $bizId, $title, $contact,
                    trim((string)($_POST['company_name'] ?? '')) ?: null,
                    trim((string)($_POST['email'] ?? '')) ?: null,
                    trim((string)($_POST['phone'] ?? '')) ?: null,
                    trim((string)($_POST['source'] ?? '')) ?: null,
                    $stage, $status,
                    max(0, safe_float($_POST['deal_value'] ?? 0)),
                    trim((string)($_POST['expected_close_date'] ?? '')) ?: null,
                    trim((string)($_POST['follow_up_date'] ?? '')) ?: null,
                    safe_int($_POST['assigned_to'] ?? 0) ?: null,
                    trim((string)($_POST['notes'] ?? '')) ?: null,
                    (int)$user['id'],
                ]
            );
            log_activity($bizId, (int)$user['id'], 'lead.created', 'Created lead: ' . $title, 'lead', $lid);
            flash('success', 'Lead added to pipeline.');
        }
        redirect('leads.php?view=' . urlencode((string)($_POST['view'] ?? 'kanban')));
    } elseif ($action === 'move_stage') {
        require_permission('leads.stage');
        $id = safe_int($_POST['id'] ?? 0);
        $stage = (string)($_POST['stage'] ?? 'new');
        if (in_array($stage, $stageKeys, true)) {
            $status = $stage === 'won' ? 'won' : ($stage === 'lost' ? 'lost' : 'open');
            DB::query('UPDATE leads SET stage = ?, status = ? WHERE id = ? AND business_id = ?', [$stage, $status, $id, $bizId]);
            log_activity($bizId, (int)$user['id'], 'lead.stage_changed', 'Moved lead #' . $id . ' to ' . $stage, 'lead', $id);
            flash('success', 'Lead stage updated.');
        }
        redirect('leads.php?view=' . urlencode((string)($_POST['view'] ?? 'list')));
    } elseif ($action === 'convert') {
        require_permission('leads.stage');
        $id = safe_int($_POST['id'] ?? 0);
        $lead = DB::fetchOne('SELECT * FROM leads WHERE id = ? AND business_id = ?', [$id, $bizId]);
        if ($lead) {
            $linkExistingId = safe_int($_POST['link_customer_id'] ?? 0);
            if ($linkExistingId > 0) {
                $custId = $linkExistingId;
            } else {
                $dups = CustomerService::findDuplicates($bizId, $lead['email'], $lead['phone'], $lead['company_name']);
                if ($dups && empty($_POST['confirm_new'])) {
                    flash('warning', 'Potential duplicate customer found (' . $dups[0]['full_name'] . '). Choose Link Existing or Confirm Create New in the list view.');
                    redirect('leads.php?view=list&dup_lead=' . $id);
                }
                $created = CustomerService::create($bizId, (int)$user['id'], [
                    'customer_type' => $lead['company_name'] ? 'business' : 'individual',
                    'full_name'     => $lead['contact_name'],
                    'company_name'  => $lead['company_name'],
                    'email'         => $lead['email'],
                    'mobile'        => $lead['phone'],
                    'notes'         => 'Converted from lead: ' . $lead['title'],
                ]);
                if (!$created['ok']) {
                    flash('error', (string)$created['error']);
                    redirect('leads.php');
                }
                $custId = (int)$created['id'];
            }
            DB::query('UPDATE leads SET stage = "won", status = "won", converted_customer_id = ? WHERE id = ? AND business_id = ?', [$custId, $id, $bizId]);
            log_activity($bizId, (int)$user['id'], 'lead.converted', 'Converted lead ' . $lead['title'] . ' to customer #' . $custId, 'lead', $id);
            flash('success', 'Lead converted and linked to customer.');
            redirect('customer-view.php?id=' . $custId);
        }
    } elseif ($action === 'archive') {
        require_permission('leads.archive');
        $id = safe_int($_POST['id'] ?? 0);
        DB::query('UPDATE leads SET archived_at = NOW() WHERE id = ? AND business_id = ?', [$id, $bizId]);
        log_activity($bizId, (int)$user['id'], 'lead.archived', 'Archived lead #' . $id, 'lead', $id);
        flash('success', 'Lead archived.');
        redirect('leads.php');
    }
}

$view = ($_GET['view'] ?? 'kanban') === 'list' ? 'list' : 'kanban';
$q = trim((string)($_GET['q'] ?? ''));
$where = ['l.business_id = ?', 'l.archived_at IS NULL'];
$params = [$bizId];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(l.title LIKE ? OR l.contact_name LIKE ? OR l.company_name LIKE ? OR l.source LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$leads = DB::fetchAll(
    'SELECT l.*, u.full_name AS assignee_name
     FROM leads l LEFT JOIN users u ON u.id = l.assigned_to
     WHERE ' . implode(' AND ', $where) . ' ORDER BY l.updated_at DESC',
    $params
);
$managers = DB::fetchAll('SELECT id, full_name FROM users WHERE business_id = ? AND is_active = 1 ORDER BY full_name', [$bizId]);
$dupLeadId = safe_int($_GET['dup_lead'] ?? 0);
$dupLead = $dupLeadId ? DB::fetchOne('SELECT * FROM leads WHERE id = ? AND business_id = ?', [$dupLeadId, $bizId]) : null;
$dupCandidates = $dupLead ? CustomerService::findDuplicates($bizId, $dupLead['email'], $dupLead['phone'], $dupLead['company_name']) : [];

$grouped = [];
foreach ($stages as $s) {
    $grouped[$s['key']] = [];
}
foreach ($leads as $l) {
    $k = isset($grouped[$l['stage']]) ? $l['stage'] : $stageKeys[0];
    $grouped[$k][] = $l;
}
$openNewModal = ($_GET['action'] ?? '') === 'new' && can('leads.create', $user);

$pageTitle = 'Leads & Sales Pipeline';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Leads &amp; Deals</h1>
    <p class="page-subtitle">Track opportunities across your sales pipeline and convert won deals to customers.</p>
  </div>
  <div class="page-actions">
    <a href="?view=kanban" class="btn btn-sm <?= $view === 'kanban' ? 'btn-primary' : 'btn-outline' ?>"><?= icon('layout-kanban', 15) ?> Kanban</a>
    <a href="?view=list" class="btn btn-sm <?= $view === 'list' ? 'btn-primary' : 'btn-outline' ?>"><?= icon('list', 15) ?> List</a>
    <?php if (can('leads.create', $user)): ?>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="leadModal"><?= icon('plus', 15) ?> Add Lead</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($dupLead && $dupCandidates): ?>
  <div class="alert alert-warning mb-4" style="flex-direction:column;align-items:flex-start;">
    <strong>Duplicate Customer Detected for "<?= e($dupLead['title']) ?>"</strong>
    <p class="text-sm mb-2">Link this lead to an existing customer or confirm creating a new customer record:</p>
    <div class="flex flex-wrap gap-2">
      <?php foreach ($dupCandidates as $dc): ?>
        <form method="post" style="display:inline;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="convert">
          <input type="hidden" name="id" value="<?= (int)$dupLead['id'] ?>">
          <input type="hidden" name="link_customer_id" value="<?= (int)$dc['id'] ?>">
          <button type="submit" class="btn btn-primary btn-sm">Link to <?= e($dc['company_name'] ?: $dc['full_name']) ?></button>
        </form>
      <?php endforeach; ?>
      <form method="post" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="convert">
        <input type="hidden" name="id" value="<?= (int)$dupLead['id'] ?>">
        <input type="hidden" name="confirm_new" value="1">
        <button type="submit" class="btn btn-outline btn-sm">Create New Customer Anyway</button>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if ($view === 'kanban'): ?>
  <div class="kanban-board" id="kanbanBoard">
    <?php foreach ($stages as $s): ?>
      <?php
        $items = $grouped[$s['key']] ?? [];
        $colVal = array_sum(array_map(static fn($r) => (float)$r['deal_value'], $items));
      ?>
      <div class="kanban-col" data-stage="<?= e($s['key']) ?>">
        <div class="kanban-col-header">
          <span><span class="kanban-col-dot" style="background:<?= e($s['color']) ?>;"></span><?= e($s['label']) ?> (<?= count($items) ?>)</span>
          <span class="text-xs text-muted"><?= e(format_money($colVal)) ?></span>
        </div>
        <div class="kanban-col-body">
          <?php foreach ($items as $l): ?>
            <div class="kanban-card" draggable="<?= can('leads.stage', $user) ? 'true' : 'false' ?>" data-lead-id="<?= (int)$l['id'] ?>">
              <div class="font-semibold text-sm"><?= e($l['title']) ?> <?php if (!empty($l['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></div>
              <div class="text-xs text-muted mt-1"><?= e($l['company_name'] ?: $l['contact_name']) ?></div>
              <div class="flex items-center justify-between mt-2">
                <strong class="text-sm" style="color:var(--primary-dark);"><?= e(format_money($l['deal_value'])) ?></strong>
                <span class="text-xs text-muted"><?= e($l['follow_up_date'] ? format_date($l['follow_up_date']) : '') ?></span>
              </div>
              <?php if (can('leads.stage', $user) && empty($l['converted_customer_id'])): ?>
                <div class="mt-2 pt-2 flex gap-1" style="border-top:1px solid var(--border);">
                  <form method="post" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="convert">
                    <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                    <button type="submit" class="btn btn-outline btn-sm" style="padding:3px 7px;font-size:0.72rem;">Convert</button>
                  </form>
                </div>
              <?php elseif (!empty($l['converted_customer_id'])): ?>
                <div class="mt-2"><a href="customer-view.php?id=<?= (int)$l['converted_customer_id'] ?>" class="text-xs">View Customer &rarr;</a></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="card">
    <form method="get" class="filter-bar">
      <input type="hidden" name="view" value="list">
      <input type="search" name="q" value="<?= e($q) ?>" class="form-control form-control-sm filter-search" placeholder="Search title, contact, company, source...">
      <button type="submit" class="btn btn-outline btn-sm"><?= icon('search', 14) ?> Search</button>
    </form>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Deal Title</th><th>Contact / Company</th><th>Stage</th><th class="num">Value</th><th>Follow-up</th><th>Assigned</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
          <?php if (!$leads): ?>
            <tr><td colspan="7" class="text-center text-muted" style="padding:28px;">No leads found.</td></tr>
          <?php else: foreach ($leads as $l): ?>
            <tr>
              <td class="font-semibold"><?= e($l['title']) ?> <?php if (!empty($l['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></td>
              <td><div><?= e($l['contact_name']) ?></div><div class="text-xs text-muted"><?= e($l['company_name'] ?: $l['phone'] ?: '') ?></div></td>
              <td>
                <?php if (can('leads.stage', $user)): ?>
                  <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="move_stage">
                    <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                    <input type="hidden" name="view" value="list">
                    <select name="stage" class="form-select form-control-sm" onchange="this.form.submit()" style="width:auto;">
                      <?php foreach ($stages as $s): ?>
                        <option value="<?= e($s['key']) ?>" <?= $l['stage'] === $s['key'] ? 'selected' : '' ?>><?= e($s['label']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                <?php else: ?>
                  <span class="badge <?= status_badge_class((string)$l['stage']) ?>"><?= e(ucfirst((string)$l['stage'])) ?></span>
                <?php endif; ?>
              </td>
              <td class="num font-semibold"><?= e(format_money($l['deal_value'])) ?></td>
              <td><?= e(format_date($l['follow_up_date'])) ?></td>
              <td class="text-sm text-muted"><?= e($l['assignee_name'] ?: '—') ?></td>
              <td class="actions-cell">
                <?php if (can('leads.stage', $user) && empty($l['converted_customer_id'])): ?>
                  <form method="post" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="convert">
                    <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline">Convert</button>
                  </form>
                <?php elseif (!empty($l['converted_customer_id'])): ?>
                  <a href="customer-view.php?id=<?= (int)$l['converted_customer_id'] ?>" class="btn btn-sm btn-ghost">Customer</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php if (can('leads.create', $user)): ?>
<div class="modal-overlay" id="leadModal" <?= $openNewModal ? '' : 'hidden' ?>>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Add New Lead</h3><button type="button" class="icon-btn" data-close-modal="leadModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group span-full"><label class="form-label">Deal Title *</label><input type="text" name="title" class="form-control" required placeholder="e.g., Annual Website Retainer"></div>
          <div class="form-group"><label class="form-label">Contact Name *</label><input type="text" name="contact_name" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Company</label><input type="text" name="company_name" class="form-control"></div>
          <div class="form-group"><label class="form-label">Email</label><input type="email" name="email" class="form-control"></div>
          <div class="form-group"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
          <div class="form-group"><label class="form-label">Deal Value</label><input type="number" step="0.01" min="0" name="deal_value" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label">Stage</label>
            <select name="stage" class="form-select">
              <?php foreach ($stages as $s): ?><option value="<?= e($s['key']) ?>"><?= e($s['label']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Source</label><input type="text" name="source" class="form-control" placeholder="Referral, Website, LinkedIn"></div>
          <div class="form-group"><label class="form-label">Assign To</label>
            <select name="assigned_to" class="form-select">
              <option value="">Unassigned</option>
              <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['full_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Follow-up Date</label><input type="date" name="follow_up_date" class="form-control"></div>
          <div class="form-group"><label class="form-label">Expected Close</label><input type="date" name="expected_close_date" class="form-control"></div>
          <div class="form-group span-full"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="leadModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Lead</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($view === 'kanban' && can('leads.stage', $user)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  let dragged = null;
  document.querySelectorAll('.kanban-card[draggable="true"]').forEach(function (card) {
    card.addEventListener('dragstart', function () { dragged = card; card.classList.add('dragging'); });
    card.addEventListener('dragend', function () { card.classList.remove('dragging'); dragged = null; });
  });
  document.querySelectorAll('.kanban-col').forEach(function (col) {
    col.addEventListener('dragover', function (e) { e.preventDefault(); col.classList.add('drag-over'); });
    col.addEventListener('dragleave', function () { col.classList.remove('drag-over'); });
    col.addEventListener('drop', async function (e) {
      e.preventDefault();
      col.classList.remove('drag-over');
      if (!dragged) return;
      const body = col.querySelector('.kanban-col-body');
      body.appendChild(dragged);
      const res = await YBT.postJson('api/lead-stage.php', {
        id: Number(dragged.dataset.leadId),
        stage: col.dataset.stage
      });
      if (res.ok) {
        YBT.toast('Lead moved to ' + col.dataset.stage, 'success');
      } else {
        YBT.toast(res.error || 'Failed to move lead', 'error');
        setTimeout(function () { location.reload(); }, 900);
      }
    });
  });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
