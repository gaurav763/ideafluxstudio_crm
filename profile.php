<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = auth_require();
$uid = (int)$user['id'];
$bizId = (int)$user['business_id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'update_profile') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        if ($name !== '') {
            DB::query('UPDATE users SET full_name = ?, phone = ?, job_title = ? WHERE id = ?', [$name, trim((string)($_POST['phone'] ?? '')) ?: null, trim((string)($_POST['job_title'] ?? '')) ?: null, $uid]);
            flash('success', 'Profile updated.');
        }
        redirect('profile.php');
    } elseif ($action === 'change_password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $n1 = (string)($_POST['new_password'] ?? '');
        $n2 = (string)($_POST['confirm_password'] ?? '');
        $hash = (string)DB::fetchValue('SELECT password_hash FROM users WHERE id = ?', [$uid], '');
        if (!password_verify($cur, $hash)) {
            flash('error', 'Current password is incorrect.');
        } elseif (strlen($n1) < 8) {
            flash('error', 'New password must be at least 8 characters.');
        } elseif ($n1 !== $n2) {
            flash('error', 'New passwords do not match.');
        } else {
            DB::query('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?', [password_hash($n1, PASSWORD_DEFAULT), $uid]);
            log_activity($bizId, $uid, 'auth.password_changed', 'User changed their account password', 'user', $uid);
            flash('success', 'Password changed successfully.');
        }
        redirect('profile.php');
    }
}

$sessions = DB::fetchAll('SELECT ip_address, user_agent, created_at, last_activity_at, revoked_at FROM user_sessions WHERE user_id = ? ORDER BY last_activity_at DESC LIMIT 8', [$uid]);
$failedAttempts = DB::fetchAll('SELECT ip_address, reason, attempted_at FROM login_attempts WHERE LOWER(email) = ? AND succeeded = 0 ORDER BY attempted_at DESC LIMIT 8', [strtolower((string)$user['email'])]);

$pageTitle = 'My Profile';
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>My Profile</h1>
    <p class="page-subtitle"><?= e($user['email']) ?> &middot; Role: <strong><?= e(ucfirst((string)$user['role_slug'])) ?></strong></p>
  </div>
</div>

<div class="grid grid-2 mb-4">
  <div class="card">
    <div class="card-header"><h3 class="card-title">Personal Details</h3></div>
    <form method="post" class="card-body">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">
      <div class="form-group"><label class="form-label">Full Name</label><input type="text" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required></div>
      <div class="form-group"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="<?= e($user['phone'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Job Title</label><input type="text" name="job_title" class="form-control" value="<?= e($user['job_title'] ?? '') ?>"></div>
      <button type="submit" class="btn btn-primary btn-sm">Save Profile</button>
    </form>
  </div>

  <div class="card">
    <div class="card-header"><h3 class="card-title">Change Password</h3></div>
    <form method="post" class="card-body">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="form-group"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control" required></div>
      <div class="form-group"><label class="form-label">New Password (min 8 chars)</label><input type="password" name="new_password" class="form-control" minlength="8" required></div>
      <div class="form-group"><label class="form-label">Confirm New Password</label><input type="password" name="confirm_password" class="form-control" minlength="8" required></div>
      <button type="submit" class="btn btn-dark btn-sm">Update Password</button>
    </form>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-header"><h3 class="card-title">Recent Sessions</h3></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>IP Address</th><th>Last Activity</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($sessions as $s): ?>
          <tr>
            <td class="font-mono text-sm"><?= e($s['ip_address']) ?></td>
            <td class="text-sm"><?= e(format_datetime($s['last_activity_at'])) ?></td>
            <td><span class="badge <?= $s['revoked_at'] ? 'badge-neutral' : 'badge-success' ?>"><?= $s['revoked_at'] ? 'Revoked' : 'Active' ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card">
    <div class="card-header"><h3 class="card-title">Failed Login History</h3></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>IP Address</th><th>Reason</th><th>Time</th></tr></thead>
      <tbody>
        <?php if (!$failedAttempts): ?><tr><td colspan="3" class="text-center text-muted" style="padding:20px;">No failed attempts recorded.</td></tr>
        <?php else: foreach ($failedAttempts as $fa): ?>
          <tr><td class="font-mono text-sm"><?= e($fa['ip_address']) ?></td><td><?= e($fa['reason']) ?></td><td class="text-sm"><?= e(format_datetime($fa['attempted_at'])) ?></td></tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
