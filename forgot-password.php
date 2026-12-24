<?php
/**
 * Password resets are handled by the workspace provider, not by email.
 *
 * This page used to mint a reset token nobody ever received. Until there is a mailer
 * that actually delivers a link, it says plainly what to do instead of pretending.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Password help — <?= e(app_config('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
</head>
<body>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <span class="brand-mark" style="width:38px;height:40px;font-size:13px;">IF</span>
      <div>
        <h1 style="font-size:1.15rem;">Password help</h1>
        <p class="text-xs text-muted mb-0">How to get back in</p>
      </div>
    </div>

    <div class="alert alert-info mb-3">
      <?= icon('info-circle', 16) ?>
      <span>Passwords are set by whoever runs your workspace. Ask them to set a new one for you — they can do it in a moment and you can change it yourself afterwards from your Profile page.</span>
    </div>

    <p class="text-sm text-muted">Once your provider sets a new password, sign in with your email address and that password, then change it at <code class="font-mono">Profile</code> so only you know it.</p>

    <a href="<?= e(app_url('login.php')) ?>" class="btn btn-primary btn-lg w-full mt-2">Back to sign in</a>
  </div>
</div>
<div style="text-align:center;font-size:.78rem;color:#64748B;padding:18px 12px 26px;display:flex;gap:14px;justify-content:center;flex-wrap:wrap;"><?= legal_footer_links() ?></div>
</body>
</html>
