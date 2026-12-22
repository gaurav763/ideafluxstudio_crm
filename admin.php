<?php
/**
 * Operator admin sign-in, plus the one-time setup of the first operator account.
 * Completely separate from every customer login.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/platform-admin.php';

if (pa_current() !== null) {
    redirect('admin-console.php');
}

$setupMode = !pa_configured();
$error = '';
$emailValue = '';
$tenantEmailValue = '';
$adminEmailValue = '';

if (is_post()) {
    csrf_require();

    if ($setupMode) {
        $tenantEmailValue = trim((string)($_POST['tenant_email'] ?? ''));
        $tenantPassword = (string)($_POST['tenant_password'] ?? '');
        $adminEmailValue = trim((string)($_POST['admin_email'] ?? ''));
        $adminPassword = (string)($_POST['admin_password'] ?? '');
        $adminConfirm = (string)($_POST['admin_confirm'] ?? '');

        if ($adminPassword !== $adminConfirm) {
            $error = 'The two admin passwords do not match.';
        } else {
            $res = pa_create_first_admin($adminEmailValue, $adminPassword, $tenantEmailValue, $tenantPassword);
            if ($res['ok']) {
                redirect('admin-console.php');
            }
            $error = (string)$res['error'];
        }
    } else {
        $emailValue = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $res = pa_attempt_login($emailValue, $password);
        if ($res['ok']) {
            redirect('admin-console.php');
        }
        $error = (string)$res['error'];
    }
}
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Operator sign in — <?= e(app_config('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
</head>
<body>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <span class="brand-mark" style="width:40px;height:40px;font-size:13px;background:#0F172A;">OP</span>
      <div>
        <h1 style="font-size:1.18rem;line-height:1.2;">Operator console</h1>
        <p class="text-xs text-muted mb-0"><?= $setupMode ? 'First-time setup' : 'Workspace administration' ?></p>
      </div>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error mb-3" role="alert">
        <?= icon('alert-triangle', 16) ?>
        <span><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($setupMode): ?>
      <p class="text-sm text-muted mb-3">
        Create the operator account. Confirm it is you by signing in once with your own workspace Owner login
        (<?= e((string)app_config('app.name')) ?> workspace #<?= pa_first_business_id() ?>), then choose the admin login you want to use from now on.
      </p>
      <form method="post" action="<?= e(app_url('admin.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="tenant_email">Your workspace owner email</label>
          <input type="email" id="tenant_email" name="tenant_email" class="form-control" value="<?= e($tenantEmailValue) ?>" required autocomplete="username">
        </div>
        <div class="form-group">
          <label class="form-label" for="tenant_password">Your workspace password</label>
          <input type="password" id="tenant_password" name="tenant_password" class="form-control" required autocomplete="current-password">
        </div>
        <div class="form-group">
          <label class="form-label" for="admin_email">Admin email for the console</label>
          <input type="email" id="admin_email" name="admin_email" class="form-control" value="<?= e($adminEmailValue) ?>" required autocomplete="off">
        </div>
        <div class="form-group">
          <label class="form-label" for="admin_password">Admin password (10+ characters)</label>
          <input type="password" id="admin_password" name="admin_password" class="form-control" required minlength="10" autocomplete="new-password">
        </div>
        <div class="form-group">
          <label class="form-label" for="admin_confirm">Repeat admin password</label>
          <input type="password" id="admin_confirm" name="admin_confirm" class="form-control" required minlength="10" autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-full">Create operator account</button>
      </form>
    <?php else: ?>
      <form method="post" action="<?= e(app_url('admin.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <label class="form-label" for="email">Admin email</label>
          <input type="email" id="email" name="email" class="form-control" value="<?= e($emailValue) ?>" required autofocus autocomplete="username">
        </div>
        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-full">Sign in to console</button>
      </form>
    <?php endif; ?>

    <p class="text-xs text-muted text-center mt-4 mb-0">
      This login is for the software operator only. Customers sign in at the normal login page.
    </p>
  </div>
</div>
</body>
</html>
