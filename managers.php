<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_owner();
$bizId = (int)$user['business_id'];
sync_permissions_catalog();

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_manager') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $pw = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 8) {
            flash('error', 'Valid name, email, and password (min 8 chars) are required.');
            redirect('managers.php');
        }
        $exists = DB::fetchValue('SELECT COUNT(*) FROM users WHERE LOWER(email) = ?', [$email], 0);
        if ((int)$exists > 0) {
            flash('error', 'A user with that email already exists.');
            redirect('managers.php');
        }
        $mid = DB::insert(
            'INSERT INTO users (business_id, full_name, email, phone, password_hash, role_slug, job_title, is_active)
             VALUES (?, ?, ?, ?, ?, "manager", ?, 1)',
            [$bizId, $name, $email, trim((string)($_POST['phone'] ?? '')) ?: null, password_hash($pw, PASSWORD_DEFAULT), trim((string)($_POST['job_title'] ?? 'Manager'))]
        );
        $mgrRoleId = (int)DB::fetchValue('SELECT id FROM roles WHERE slug = "manager"', [], 0);
        if ($mgrRoleId > 0) {
            DB::query('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$mid, $mgrRoleId]);
        }
        log_activity($bizId, (int)$user['id'], 'manager.created', 'Created Manager account: ' . $email, 'user', $mid);
        flash('success', 'Manager account created. Configure their individual permissions below.');
        redirect('managers.php?edit=' . $mid);
    } elseif ($action === 'toggle_active') {
        $mid = safe_int($_POST['id'] ?? 0);
        $mgr = DB::fetchOne('SELECT id, email, is_active, role_slug FROM users WHERE id = ? AND business_id = ?', [$mid, $bizId]);
        if ($mgr && $mgr['role_slug'] === 'manager') {
            $next = (int)$mgr['is_active'] === 1 ? 0 : 1;
            DB::query('UPDATE users SET is_active = ? WHERE id = ?', [$next, $mid]);
            if ($next === 0) {
                auth_revoke_all_user_sessions($mid);
            }
            log_activity($bizId, (int)$user['id'], 'manager.status', ($next ? 'Activated' : 'Deactivated and revoked sessions for') . ' ' . $mgr['email'], 'user', $mid);
            flash('success', $next ? 'Manager account reactivated.' : 'Manager deactivated and all active sessions revoked immediately.');
        }
        redirect('managers.php');
    } elseif ($action === 'save_permissions') {
        $mid = safe_int($_POST['id'] ?? 0);
        $mgr = DB::fetchOne('SELECT id, email, role_slug FROM users WHERE id = ? AND business_id = ?', [$mid, $bizId]);
        if ($mgr && $mgr['role_slug'] === 'manager') {
            $grantedSlugs = is_array($_POST['perms'] ?? null) ? $_POST['perms'] : [];
            $allPerms = DB::fetchAll('SELECT id, slug FROM permissions');
            DB::transaction(function () use ($mid, $user, $allPerms, $grantedSlugs): void {
                DB::query('DELETE FROM user_permissions WHERE user_id = ?', [$mid]);
                foreach ($allPerms as $p) {
                    if (in_array($p['slug'], ['ai.approve', 'managers.manage'], true)) {
                        continue; // Owner-only always
                    }
                    $isGranted = in_array($p['slug'], $grantedSlugs, true) ? 1 : 0;
                    DB::insert(
                        'INSERT INTO user_permissions (user_id, permission_id, granted, granted_by) VALUES (?, ?, ?, ?)',
                        [$mid, (int)$p['id'], $isGranted, (int)$user['id']]
                    );
                }
            });
            log_activity($bizId, (int)$user['id'], 'manager.permissions_updated', 'Updated permissions for ' . $mgr['email'] . ' (' . count($grantedSlugs) . ' granted)', 'user', $mid);
            flash('success', 'Permissions saved and enforced immediately.');
        }
        redirect('managers.php?edit=' . $mid);
    }
}

$managers = DB::fetchAll('SELECT id, full_name, email, phone, job_title, is_active, last_login_at, is_demo FROM users WHERE business_id = ? AND role_slug = "manager" ORDER BY full_name', [$bizId]);
$editId = safe_int($_GET['edit'] ?? 0);
$editMgr = $editId > 0 ? DB::fetchOne('SELECT * FROM users WHERE id = ? AND business_id = ? AND role_slug = "manager"', [$editId, $bizId]) : null;
$catalog = app_defaults('permissions');
$groupedPerms = [];
foreach ($catalog as $slug => $meta) {
    if (in_array($slug, ['ai.approve', 'managers.manage'], true)) continue;
    $groupedPerms[$meta['group']][$slug] = $meta['label'];
}
$currentMap = $editMgr ? user_permissions_map((int)$editMgr['id'], 'manager') : [];

$pageTitle = 'Managers & Permissions';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Managers &amp; Permissions</h1>
    <p class="page-subtitle">Owner-controlled Manager accounts with server-enforced granular permissions.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary btn-sm" data-open-modal="mgrModal"><?= icon('user-plus', 15) ?> Add Manager</button>
  </div>
</div>

<div class="card mb-4">
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Email</th><th>Job Title</th><th>Last Login</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
        <?php if (!$managers): ?>
          <tr><td colspan="6" class="text-center text-muted" style="padding:28px;">No Manager accounts yet. Click "Add Manager" to create one.</td></tr>
        <?php else: foreach ($managers as $m): ?>
          <tr>
            <td class="font-semibold"><?= e($m['full_name']) ?> <?php if (!empty($m['is_demo'])): ?><span class="badge-demo">DEMO</span><?php endif; ?></td>
            <td><?= e($m['email']) ?></td>
            <td class="text-sm text-muted"><?= e($m['job_title'] ?: 'Manager') ?></td>
            <td class="text-sm text-muted"><?= $m['last_login_at'] ? e(format_datetime($m['last_login_at'])) : 'Never' ?></td>
            <td><span class="badge <?= (int)$m['is_active'] === 1 ? 'badge-success' : 'badge-danger' ?>"><?= (int)$m['is_active'] === 1 ? 'Active' : 'Deactivated' ?></span></td>
            <td class="actions-cell">
              <a href="?edit=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline"><?= icon('shield-lock', 14) ?> Permissions</a>
              <form method="post" style="display:inline;" data-confirm="<?= (int)$m['is_active'] === 1 ? 'Deactivate this Manager and immediately revoke all active sessions?' : 'Reactivate this Manager account?' ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <button type="submit" class="btn btn-sm <?= (int)$m['is_active'] === 1 ? 'btn-danger' : 'btn-success' ?>"><?= (int)$m['is_active'] === 1 ? 'Deactivate' : 'Activate' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($editMgr): ?>
<div class="card">
  <div class="card-header">
    <h3 class="card-title">Permission Matrix — <?= e($editMgr['full_name']) ?> (<?= e($editMgr['email']) ?>)</h3>
    <a href="managers.php" class="btn btn-ghost btn-sm">Close</a>
  </div>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_permissions">
    <input type="hidden" name="id" value="<?= (int)$editMgr['id'] ?>">
    <div class="card-body">
      <div class="alert alert-info mb-3"><?= icon('info-circle', 16) ?><span>Owner-exclusive permissions (Approve AI proposals, Manage Managers) are permanently restricted to the Owner account.</span></div>
      <?php foreach ($groupedPerms as $group => $items): ?>
        <div class="perm-group">
          <div class="perm-group-title"><?= e($group) ?></div>
          <div class="perm-group-grid">
            <?php foreach ($items as $slug => $lbl): ?>
              <label class="checkbox-row text-sm">
                <input type="checkbox" name="perms[]" value="<?= e($slug) ?>" <?= !empty($currentMap[$slug]) ? 'checked' : '' ?>>
                <span><?= e($lbl) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="card-footer flex justify-end gap-2">
      <a href="managers.php" class="btn btn-outline">Cancel</a>
      <button type="submit" class="btn btn-primary"><?= icon('check', 15) ?> Save Permissions</button>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="modal-overlay" id="mgrModal" hidden>
  <div class="modal-box">
    <div class="modal-header"><h3 class="modal-title">Create Manager Account</h3><button type="button" class="icon-btn" data-close-modal="mgrModal"><?= icon('x', 18) ?></button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_manager">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Full Name *</label><input type="text" name="full_name" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Job Title</label><input type="text" name="job_title" class="form-control" value="Sales Manager"></div>
          <div class="form-group"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
          <div class="form-group span-full"><label class="form-label">Initial Password (min 8 characters) *</label><input type="password" name="password" class="form-control" minlength="8" required></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close-modal="mgrModal">Cancel</button>
        <button type="submit" class="btn btn-primary">Create Manager</button>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
