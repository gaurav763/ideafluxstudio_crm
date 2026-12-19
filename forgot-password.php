<?php
require_once __DIR__ . '/includes/bootstrap.php';

$message = '';
$demoResetLink = '';

if (is_post()) {
    csrf_require();
    $email = trim((string)($_POST['email'] ?? ''));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $token = auth_create_password_reset($email);
        // Generic response avoids account enumeration
        $message = 'If an active account matches that email, a single-use password reset link has been generated (valid for 1 hour).';
        if ($token && app_config('app.env') === 'development') {
            $demoResetLink = app_url('reset-password.php?token=' . rawurlencode($token));
        }
    } else {
        $message = 'Please enter a valid email address.';
    }
}
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Forgot Password — <?= e(app_config('app.name')) ?></title>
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
        <h1 style="font-size:1.15rem;">Reset Password</h1>
        <p class="text-xs text-muted mb-0">Request a single-use reset link</p>
      </div>
    </div>

    <?php if ($message !== ''): ?>
      <div class="alert alert-info mb-3">
        <?= icon('info-circle', 16) ?>
        <span><?= e($message) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($demoResetLink !== ''): ?>
      <div class="alert alert-warning mb-3" style="flex-direction:column;align-items:flex-start;">
        <strong>Local Development Reset Link:</strong>
        <a href="<?= e($demoResetLink) ?>" style="word-break:break-all;font-size:0.8rem;"><?= e($demoResetLink) ?></a>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(app_url('forgot-password.php')) ?>">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label" for="email">Account Email</label>
        <input type="email" id="email" name="email" class="form-control" required placeholder="you@company.com">
      </div>
      <button type="submit" class="btn btn-primary w-full mt-2">Send Reset Link</button>
    </form>

    <div class="text-center mt-4">
      <a href="<?= e(app_url('login.php')) ?>" class="text-sm"><?= icon('arrow-left', 14) ?> Back to Sign In</a>
    </div>
  </div>
</div>
</body>
</html>
