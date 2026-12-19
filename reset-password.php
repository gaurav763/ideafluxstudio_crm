<?php
require_once __DIR__ . '/includes/bootstrap.php';

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$error = '';

if (is_post()) {
    csrf_require();
    $pw1 = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password_confirm'] ?? '');
    if ($pw1 !== $pw2) {
        $error = 'Passwords do not match.';
    } else {
        $res = auth_consume_password_reset($token, $pw1);
        if ($res['ok']) {
            flash('success', 'Your password has been updated. Please sign in with your new password.');
            redirect('login.php');
        }
        $error = (string)$res['error'];
    }
}
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Set New Password — <?= e(app_config('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
</head>
<body>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <span class="brand-mark" style="width:38px;height:38px;font-size:12px;">IF</span>
      <div>
        <h1 style="font-size:1.15rem;">Set New Password</h1>
        <p class="text-xs text-muted mb-0">Minimum 8 characters</p>
      </div>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error mb-3"><?= icon('alert-triangle', 16) ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <?php if ($token === ''): ?>
      <div class="alert alert-error">Missing reset token. Please request a new reset link.</div>
    <?php else: ?>
      <form method="post" action="<?= e(app_url('reset-password.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="form-group">
          <label class="form-label" for="password">New Password</label>
          <input type="password" id="password" name="password" class="form-control" minlength="8" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="password_confirm">Confirm New Password</label>
          <input type="password" id="password_confirm" name="password_confirm" class="form-control" minlength="8" required>
        </div>
        <button type="submit" class="btn btn-primary w-full mt-2">Update Password</button>
      </form>
    <?php endif; ?>

    <div class="text-center mt-4">
      <a href="<?= e(app_url('login.php')) ?>" class="text-sm">Back to Sign In</a>
    </div>
  </div>
</div>
</body>
</html>
