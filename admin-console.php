<?php
/**
 * Operator console: every workspace on the platform, signup and activity numbers,
 * and controls to suspend or delete a workspace.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/platform-admin.php';
require_once __DIR__ . '/includes/billing.php';

$admin = pa_require();

$notice = '';
$noticeType = 'success';

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'logout') {
        pa_logout();
        redirect('admin.php');
    }

    if ($action === 'change_password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($current, (string)$admin['password_hash'])) {
            $notice = 'Your current password is not correct.';
            $noticeType = 'error';
        } elseif (strlen($new) < 8) {
            $notice = 'The new password must be at least 8 characters.';
            $noticeType = 'error';
        } elseif ($new !== $confirm) {
            $notice = 'The two new passwords do not match.';
            $noticeType = 'error';
        } else {
            DB::query('UPDATE platform_admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int)$admin['id']]);
            app_log('info', 'Platform admin password changed: ' . $admin['email']);
            $notice = 'Admin password updated.';
        }
    }

    if ($action === 'clear_lockout') {
        $id = safe_int($_POST['business_id'] ?? 0);
        $owner = DB::fetchOne("SELECT id, email FROM users WHERE business_id = ? AND role_slug = 'owner' ORDER BY id LIMIT 1", [$id]);
        if (!$owner) {
            $notice = 'That workspace has no owner account.';
            $noticeType = 'error';
        } else {
            // The limiter counts failures by email and by IP, so clear both: every
            // failed attempt for this workspace's people, and the addresses those
            // attempts came from.
            $emails = array_map(static fn(array $r): string => strtolower((string)$r['email']), DB::fetchAll('SELECT email FROM users WHERE business_id = ?', [$id]));
            $emails = array_values(array_filter($emails));
            $ips = [];
            if ($emails) {
                $in = implode(',', array_fill(0, count($emails), '?'));
                $rows = DB::fetchAll("SELECT DISTINCT ip_address FROM login_attempts WHERE succeeded = 0 AND email IN ({$in})", $emails);
                foreach ($rows as $r) {
                    if ((string)$r['ip_address'] !== '') {
                        $ips[] = (string)$r['ip_address'];
                    }
                }
            }
            if ($emails) {
                $in = implode(',', array_fill(0, count($emails), '?'));
                $sql = "DELETE FROM login_attempts WHERE succeeded = 0 AND email IN ({$in})";
                DB::query($sql, $emails);
            }
            if ($ips) {
                $in = implode(',', array_fill(0, count($ips), '?'));
                DB::query("DELETE FROM login_attempts WHERE succeeded = 0 AND ip_address IN ({$in})", $ips);
            }
            app_log('info', 'Operator cleared login lockout for ' . $owner['email']);
            log_activity($id, null, 'auth.lockout_cleared', 'Login lockout cleared by the operator console', 'user', (int)$owner['id']);
            $notice = 'Failed-attempt records cleared for ' . $owner['email'] . '. They can sign in now.';
        }
    }

    if ($action === 'set_owner_password') {
        $id = safe_int($_POST['business_id'] ?? 0);
        $newPass = (string)($_POST['owner_password'] ?? '');
        $newPass2 = (string)($_POST['owner_password_confirm'] ?? '');
        $owner = DB::fetchOne("SELECT id, email FROM users WHERE business_id = ? AND role_slug = 'owner' ORDER BY id LIMIT 1", [$id]);
        if (!$owner) {
            $notice = 'That workspace has no owner account to set a password for.';
            $noticeType = 'error';
        } elseif (strlen($newPass) < 10) {
            $notice = 'The new owner password must be at least 10 characters.';
            $noticeType = 'error';
        } elseif ($newPass !== $newPass2) {
            $notice = 'The two owner passwords do not match.';
            $noticeType = 'error';
        } else {
            DB::query('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?', [password_hash($newPass, PASSWORD_DEFAULT), (int)$owner['id']]);
            DB::query('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [(int)$owner['id']]);
            app_log('info', 'Operator set a new owner password for ' . $owner['email']);
            log_activity($id, null, 'auth.password_set_by_operator', 'Owner password set by the operator console', 'user', (int)$owner['id']);
            $notice = 'New password set for ' . $owner['email'] . '. They will need to sign in again with it.';
        }
    }

    if ($action === 'mark_paid' || $action === 'mark_unpaid') {
        $id = safe_int($_POST['business_id'] ?? 0);
        $biz = DB::fetchOne('SELECT id, name FROM businesses WHERE id = ?', [$id]);
        if ($biz) {
            if ($action === 'mark_paid') {
                billing_set_paid((int)$biz['id'], (string)$admin['email']);
                log_activity((int)$biz['id'], null, 'billing.marked_paid', 'Subscription marked paid by operator: ' . $biz['name'], 'business', (int)$biz['id']);
                app_log('info', 'Operator ' . $admin['email'] . ' marked workspace ' . $biz['name'] . ' as paid');
                $notice = 'Marked "' . $biz['name'] . '" as paid for 30 days.';
            } else {
                billing_set_unpaid((int)$biz['id'], (string)$admin['email']);
                log_activity((int)$biz['id'], null, 'billing.marked_unpaid', 'Subscription marked unpaid by operator: ' . $biz['name'], 'business', (int)$biz['id']);
                app_log('info', 'Operator ' . $admin['email'] . ' marked workspace ' . $biz['name'] . ' as unpaid');
                $notice = 'Marked "' . $biz['name'] . '" as unpaid.';
            }
        }
    }

    if ($action === 'end_trial') {
        $id = safe_int($_POST['business_id'] ?? 0);
        $biz = DB::fetchOne('SELECT id, name FROM businesses WHERE id = ?', [$id]);
        if ($biz) {
            billing_end_trial_now((int)$biz['id']);
            log_activity((int)$biz['id'], null, 'billing.trial_ended', 'Free trial ended by operator: ' . $biz['name'], 'business', (int)$biz['id']);
            app_log('info', 'Operator ' . $admin['email'] . ' ended the free trial for workspace ' . $biz['name']);
            $notice = 'Ended the free trial for "' . $biz['name'] . '". The workspace is locked until it is marked paid.';
        }
    }

    if ($action === 'suspend' || $action === 'activate') {
        $id = safe_int($_POST['business_id'] ?? 0);
        $biz = DB::fetchOne('SELECT id, name FROM businesses WHERE id = ?', [$id]);
        if ($biz) {
            $active = $action === 'activate' ? 1 : 0;
            DB::query('UPDATE businesses SET is_active = ? WHERE id = ?', [$active, $id]);
            if ($active === 0) {
                DB::query('UPDATE user_sessions SET revoked_at = NOW() WHERE business_id = ? AND revoked_at IS NULL', [$id]);
            }
            log_activity((int)$biz['id'], null, 'platform.workspace_status', ($active ? 'Workspace reactivated by operator: ' : 'Workspace suspended by operator: ') . $biz['name'], 'business', (int)$biz['id']);
            app_log('info', 'Platform admin ' . $admin['email'] . ' set workspace ' . $biz['name'] . ' active=' . $active);
            $notice = $active ? 'Workspace reactivated.' : 'Workspace suspended and its sessions were signed out.';
        }
    }

    if ($action === 'delete') {
        $id = safe_int($_POST['business_id'] ?? 0);
        $confirm = trim((string)($_POST['confirm_name'] ?? ''));
        $biz = DB::fetchOne('SELECT id, name FROM businesses WHERE id = ?', [$id]);
        if (!$biz) {
            $notice = 'That workspace no longer exists.';
            $noticeType = 'error';
        } elseif ($confirm !== (string)$biz['name']) {
            $notice = 'The typed business name did not match, so nothing was deleted.';
            $noticeType = 'error';
        } else {
            DB::query('DELETE FROM businesses WHERE id = ?', [$id]);
            app_log('warning', 'Platform admin ' . $admin['email'] . ' deleted workspace #' . $id . ' (' . $biz['name'] . ')');
            log_activity((int)$biz['id'], null, 'platform.workspace_deleted', 'Workspace deleted by operator: ' . $biz['name'], 'business', (int)$biz['id']);
            $notice = 'Workspace "' . $biz['name'] . '" deleted with all of its data.';
        }
    }
}

$workspaces = DB::fetchAll(
    "SELECT b.id, b.name, b.owner_name, b.email AS business_email, b.created_at, b.is_active, b.is_demo_mode,
            (SELECT COUNT(*) FROM users u WHERE u.business_id = b.id AND u.is_active = 1) AS user_count,
            (SELECT u2.email FROM users u2 WHERE u2.business_id = b.id AND u2.role_slug = 'owner' ORDER BY u2.id LIMIT 1) AS owner_email,
            (SELECT u3.full_name FROM users u3 WHERE u3.business_id = b.id AND u3.role_slug = 'owner' ORDER BY u3.id LIMIT 1) AS owner_full_name,
            (SELECT COUNT(*) FROM customers c WHERE c.business_id = b.id AND c.archived_at IS NULL) AS customer_count,
            (SELECT COUNT(*) FROM leads l WHERE l.business_id = b.id AND l.archived_at IS NULL) AS lead_count,
            (SELECT COUNT(*) FROM invoices i WHERE i.business_id = b.id AND i.archived_at IS NULL) AS invoice_count,
            (SELECT MAX(u4.last_login_at) FROM users u4 WHERE u4.business_id = b.id) AS last_login,
            (SELECT MAX(s.last_activity_at) FROM user_sessions s WHERE s.business_id = b.id AND s.revoked_at IS NULL) AS last_activity
     FROM businesses b
     ORDER BY b.created_at DESC, b.id DESC"
);

$totalWorkspaces = count($workspaces);
$activeWorkspaces = 0;
$neverLoggedIn = 0;
$idle7 = 0;
$idle30 = 0;
$totalCustomers = 0;
$totalInvoices = 0;
foreach ($workspaces as $w) {
    if ((int)$w['is_active'] === 1) {
        $activeWorkspaces++;
    }
    $totalCustomers += (int)$w['customer_count'];
    $totalInvoices += (int)$w['invoice_count'];
    $days = pa_days_since($w['last_login']);
    if ($days === null) {
        $neverLoggedIn++;
    } else {
        if ($days >= 7) {
            $idle7++;
        }
        if ($days >= 30) {
            $idle30++;
        }
    }
}

$signupsToday = (int)DB::fetchValue('SELECT COUNT(*) FROM businesses WHERE created_at >= ?', [pa_period_start('today')], 0);
$signupsWeek = (int)DB::fetchValue('SELECT COUNT(*) FROM businesses WHERE created_at >= ?', [pa_period_start('week')], 0);
$signupsMonth = (int)DB::fetchValue('SELECT COUNT(*) FROM businesses WHERE created_at >= ?', [pa_period_start('month')], 0);
$loginsToday = (int)DB::fetchValue("SELECT COUNT(*) FROM activity_logs WHERE action = 'auth.login' AND created_at >= ?", [pa_period_start('today')], 0);
$peopleToday = (int)DB::fetchValue("SELECT COUNT(DISTINCT user_id) FROM activity_logs WHERE action = 'auth.login' AND user_id IS NOT NULL AND created_at >= ?", [pa_period_start('today')], 0);
$activeNow = (int)DB::fetchValue('SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE revoked_at IS NULL AND last_activity_at >= ?', [pa_utc_ago(15)], 0);
$activeHour = (int)DB::fetchValue('SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE revoked_at IS NULL AND last_activity_at >= ?', [pa_utc_ago(60)], 0);

function pc_card(string $label, string $value, string $sub = ''): void
{
    echo '<div class="pc-card"><div class="pc-card-label">' . e($label) . '</div><div class="pc-card-value">' . e($value) . '</div>';
    if ($sub !== '') {
        echo '<div class="pc-card-sub">' . e($sub) . '</div>';
    }
    echo '</div>';
}
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Operator console — <?= e(app_config('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
  <style>
    .pc-wrap{max-width:1240px;margin:0 auto;padding:24px}
    .pc-top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:20px;flex-wrap:wrap}
    .pc-title{font-size:1.4rem;font-weight:700;margin:0}
    .pc-sub{color:#64748B;font-size:.85rem;margin:2px 0 0}
    .pc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin-bottom:22px}
    .pc-card{background:#fff;border:1px solid #E2E8F0;border-radius:10px;padding:14px 16px}
    .pc-card-label{font-size:.7rem;letter-spacing:.06em;text-transform:uppercase;color:#64748B;font-weight:600}
    .pc-card-value{font-size:1.5rem;font-weight:700;color:#0F172A;line-height:1.25;margin-top:4px}
    .pc-card-sub{font-size:.75rem;color:#64748B;margin-top:2px}
    .pc-panel{background:#fff;border:1px solid #E2E8F0;border-radius:10px;padding:18px;margin-bottom:20px}
    .pc-panel h2{font-size:1rem;margin:0 0 12px}
    table.pc-table{width:100%;border-collapse:collapse;font-size:.84rem}
    table.pc-table th{text-align:left;font-size:.68rem;text-transform:uppercase;letter-spacing:.05em;color:#64748B;border-bottom:1px solid #E2E8F0;padding:8px 10px;white-space:nowrap}
    table.pc-table td{border-bottom:1px solid #F1F5F9;padding:10px;vertical-align:top}
    table.pc-table tr:last-child td{border-bottom:none}
    .pc-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:.7rem;font-weight:600}
    .pc-ok{background:#DCFCE7;color:#166534}
    .pc-off{background:#FEE2E2;color:#991B1B}
    .pc-warn{background:#FEF3C7;color:#92400E}
    .pc-trial{background:#DBEAFE;color:#1E40AF}
    .pc-muted{color:#94A3B8;font-size:.78rem}
    .pc-actions{display:flex;gap:6px;flex-wrap:wrap}
    .pc-btn{border:1px solid #CBD5E1;background:#fff;border-radius:6px;padding:4px 10px;font-size:.75rem;cursor:pointer}
    .pc-btn:hover{background:#F8FAFC}
    .pc-btn-danger{border-color:#FCA5A5;color:#B91C1C}
    .pc-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:8px}
    .pc-input{border:1px solid #CBD5E1;border-radius:6px;padding:6px 9px;font-size:.8rem}
    .pc-note{font-size:.78rem;color:#64748B;margin:6px 0 0}
  </style>
</head>
<body style="background:#F8FAFC;">
<div class="pc-wrap">
  <div class="pc-top">
    <div>
      <h1 class="pc-title">Operator console</h1>
      <p class="pc-sub">Every workspace on <?= e(app_config('app.name')) ?>, signed in as <?= e((string)$admin['email']) ?></p>
    </div>
    <form method="post" action="<?= e(app_url('admin-console.php')) ?>" style="margin:0;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="logout">
      <button type="submit" class="pc-btn">Sign out</button>
    </form>
  </div>

  <?php if ($notice !== ''): ?>
    <div class="alert alert-<?= $noticeType === 'error' ? 'error' : 'success' ?> mb-3" role="alert">
      <span><?= e($notice) ?></span>
    </div>
  <?php endif; ?>

  <div class="pc-grid">
    <?php
    pc_card('Workspaces', (string)$totalWorkspaces, $activeWorkspaces . ' active');
    pc_card('Signups today', (string)$signupsToday, 'This week ' . $signupsWeek . ' · This month ' . $signupsMonth);
    pc_card('Logins today', (string)$loginsToday, $peopleToday . ' distinct people');
    pc_card('Active now', (string)$activeNow, 'Last 15 min · ' . $activeHour . ' in the last hour');
    pc_card('Never signed in', (string)$neverLoggedIn, 'Workspaces with no login yet');
    pc_card('Idle 7+ days', (string)$idle7, '30+ days: ' . $idle30);
    pc_card('Customers', (string)$totalCustomers, 'Across all workspaces');
    pc_card('Invoices', (string)$totalInvoices, 'Across all workspaces');
    ?>
  </div>

  <div class="pc-panel">
    <h2>Workspaces</h2>
    <p class="pc-note" style="margin-top:-6px;margin-bottom:12px;">Every new workspace gets a 7-day free trial with full access. When the trial ends it locks and the customer lands on the pay page until you press "Mark as paid"; each payment then runs 30 days. Signup and login times are shown in IST.</p>
    <table class="pc-table">
      <thead>
        <tr>
          <th>Workspace</th>
          <th>Owner</th>
          <th>Signed up</th>
          <th>Plan</th>
          <th>Users</th>
          <th>Customers</th>
          <th>Leads</th>
          <th>Invoices</th>
          <th>Last login</th>
          <th>Status</th>
          <th>Controls</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($workspaces as $w): ?>
        <?php
        $days = pa_days_since($w['last_login']);
        $idleLabel = '—';
        if ($days === null) {
            $idleLabel = 'Never';
        } elseif ($days === 0) {
            $idleLabel = 'Today';
        } else {
            $idleLabel = $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
        }
        ?>
        <tr>
          <td>
            <strong><?= e((string)$w['name']) ?></strong>
            <div class="pc-muted">#<?= (int)$w['id'] ?> · <?= e(billing_ref_code((int)$w['id'])) ?><?= (int)$w['is_demo_mode'] === 1 ? ' · demo mode' : '' ?></div>
          </td>
          <td>
            <?= e((string)($w['owner_full_name'] ?: $w['owner_name'] ?: '—')) ?>
            <div class="pc-muted"><?= e((string)($w['owner_email'] ?: $w['business_email'] ?: '—')) ?></div>
          </td>
          <td><?= e(pa_ist((string)$w['created_at'])) ?></td>
          <td>
            <?php $billing = billing_status((int)$w['id']); ?>
            <?php if ($billing['state'] === 'owner'): ?>
              <span class="pc-badge pc-ok">Owner</span>
              <div class="pc-muted">always active</div>
            <?php elseif ($billing['state'] === 'paid'): ?>
              <span class="pc-badge pc-ok">Paid</span>
              <div class="pc-muted">until <?= e(date('d M Y', strtotime($billing['paid_until']))) ?></div>
              <?php $rzp = razorpay_payment_summary((int)$w['id']); ?>
              <?php if ($rzp['last_payment_id'] !== ''): ?>
                <div class="pc-muted" style="font-size:.72rem;">Razorpay <?= e($rzp['last_payment_id']) ?></div>
              <?php endif; ?>
              <?php if ($rzp['subscription_id'] !== '' && $rzp['status'] !== ''): ?>
                <div class="pc-muted" style="font-size:.72rem;">auto-renew · <?= e($rzp['status']) ?></div>
              <?php endif; ?>
            <?php elseif ($billing['state'] === 'trial'): ?>
              <span class="pc-badge pc-trial">Trial</span>
              <div class="pc-muted"><?= (int)$billing['trial_days_left'] ?> day<?= (int)$billing['trial_days_left'] === 1 ? '' : 's' ?> left</div>
              <div class="pc-muted">ends <?= e(date('d M Y', strtotime((string)$billing['trial_ends_at']))) ?></div>
            <?php elseif ($billing['state'] === 'expired'): ?>
              <span class="pc-badge pc-off">Expired</span>
              <div class="pc-muted">on <?= e(date('d M Y', strtotime($billing['paid_until']))) ?></div>
            <?php else: ?>
              <span class="pc-badge pc-warn">Locked</span>
              <div class="pc-muted">trial ended <?= e(date('d M Y', strtotime((string)$billing['trial_ends_at']))) ?></div>
            <?php endif; ?>
          </td>
          <td><?= (int)$w['user_count'] ?></td>
          <td><?= (int)$w['customer_count'] ?></td>
          <td><?= (int)$w['lead_count'] ?></td>
          <td><?= (int)$w['invoice_count'] ?></td>
          <td>
            <?= e(pa_ist($w['last_login'])) ?>
            <div class="pc-muted"><?= e($idleLabel) ?><?= $days !== null && $days >= 7 ? ' · idle' : '' ?></div>
          </td>
          <td>
            <?php if ((int)$w['is_active'] === 1): ?>
              <span class="pc-badge pc-ok">Active</span>
            <?php else: ?>
              <span class="pc-badge pc-off">Suspended</span>
            <?php endif; ?>
          </td>
          <td>
            <div class="pc-actions">
              <form method="post" action="<?= e(app_url('admin-console.php')) ?>" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="business_id" value="<?= (int)$w['id'] ?>">
                <?php if ($billing['state'] !== 'owner'): ?>
                  <?php if ($billing['state'] === 'paid'): ?>
                    <input type="hidden" name="action" value="mark_unpaid">
                    <button type="submit" class="pc-btn">Mark unpaid</button>
                  <?php else: ?>
                    <input type="hidden" name="action" value="mark_paid">
                    <button type="submit" class="pc-btn" style="border-color:#86EFAC;color:#166534;font-weight:600;">Mark as paid</button>
                  <?php endif; ?>
                <?php endif; ?>
              </form>
              <?php if ($billing['state'] === 'trial'): ?>
                <form method="post" action="<?= e(app_url('admin-console.php')) ?>" style="margin:0;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="business_id" value="<?= (int)$w['id'] ?>">
                  <input type="hidden" name="action" value="end_trial">
                  <button type="submit" class="pc-btn">End trial now</button>
                </form>
              <?php endif; ?>
              <form method="post" action="<?= e(app_url('admin-console.php')) ?>" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="business_id" value="<?= (int)$w['id'] ?>">
                <?php if ((int)$w['is_active'] === 1): ?>
                  <input type="hidden" name="action" value="suspend">
                  <button type="submit" class="pc-btn">Suspend</button>
                <?php else: ?>
                  <input type="hidden" name="action" value="activate">
                  <button type="submit" class="pc-btn">Reactivate</button>
                <?php endif; ?>
              </form>
            </div>
            <details style="margin-top:8px;">
              <summary class="pc-muted" style="cursor:pointer;">Clear login lockout</summary>
              <form method="post" action="<?= e(app_url('admin-console.php')) ?>" class="pc-inline" style="margin-top:6px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="clear_lockout">
                <input type="hidden" name="business_id" value="<?= (int)$w['id'] ?>">
                <button type="submit" class="pc-btn">Clear failed attempts</button>
              </form>
              <p class="pc-note">Lets this workspace's owner sign in immediately after a lockout. Their password is not changed.</p>
            </details>
            <details style="margin-top:8px;">
              <summary class="pc-muted" style="cursor:pointer;">Set owner password</summary>
              <form method="post" action="<?= e(app_url('admin-console.php')) ?>" class="pc-inline" style="margin-top:6px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_owner_password">
                <input type="hidden" name="business_id" value="<?= (int)$w['id'] ?>">
                <input type="password" name="owner_password" class="pc-input" placeholder="New password (10+ characters)" minlength="10" required autocomplete="new-password">
                <input type="password" name="owner_password_confirm" class="pc-input" placeholder="Repeat new password" minlength="10" required autocomplete="new-password">
                <button type="submit" class="pc-btn">Set password</button>
              </form>
              <p class="pc-note">Sets the workspace owner's password and signs their open sessions out. Use when a customer is locked out.</p>
            </details>
            <details style="margin-top:8px;">
              <summary class="pc-muted" style="cursor:pointer;">Delete workspace</summary>
              <form method="post" action="<?= e(app_url('admin-console.php')) ?>" class="pc-inline" style="margin-top:6px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="business_id" value="<?= (int)$w['id'] ?>">
                <input type="text" name="confirm_name" class="pc-input" placeholder="Type the business name" required>
                <button type="submit" class="pc-btn pc-btn-danger">Delete permanently</button>
              </form>
              <p class="pc-note">Deletes the workspace, its logins and all of its records. This cannot be undone.</p>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$workspaces): ?>
        <tr><td colspan="11" class="pc-muted">No workspaces yet.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="pc-panel">
    <h2>Admin password</h2>
    <form method="post" action="<?= e(app_url('admin-console.php')) ?>" class="pc-inline">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <input type="password" name="current_password" class="pc-input" placeholder="Current password" required autocomplete="current-password">
      <input type="password" name="new_password" class="pc-input" placeholder="New password (10+ characters)" required autocomplete="new-password">
      <input type="password" name="confirm_password" class="pc-input" placeholder="Repeat new password" required autocomplete="new-password">
      <button type="submit" class="pc-btn">Update password</button>
    </form>
  </div>
</div>
</body>
</html>
