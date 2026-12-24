<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (auth_check()) {
    $signedIn = current_user();
    redirect(($signedIn !== null && billing_is_active((int)$signedIn['business_id'])) ? 'dashboard.php' : 'pending.php');
}

$error = '';
$emailValue = '';

if (is_post()) {
    csrf_require();
    $emailValue = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $remember = !empty($_POST['remember']);

    $res = auth_attempt_login($emailValue, $password, $remember);
    if ($res['ok']) {
        // Payment comes before use: an unpaid workspace goes to the pending page, not the app.
        if (!billing_is_active((int)$res['user']['business_id'])) {
            unset($_SESSION['intended_url']);
            redirect('pending.php');
        }
        $intended = (string)($_SESSION['intended_url'] ?? '');
        unset($_SESSION['intended_url']);
        if ($intended !== '' && str_starts_with($intended, '/') && !str_contains($intended, 'login.php') && !str_contains($intended, 'logout.php')) {
            header('Location: ' . $intended);
            exit;
        }
        redirect('dashboard.php');
    }
    $error = (string)$res['error'];
}

$demoEnabled = (int)DB::fetchValue('SELECT COUNT(*) FROM businesses WHERE is_demo_mode = 1', [], 0) > 0;
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In — <?= e(app_config('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
</head>
<body>
<div class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <span class="brand-mark" style="width:40px;height:40px;font-size:13px;">IF</span>
      <div>
        <h1 style="font-size:1.18rem;line-height:1.2;">Ideafluxstudio_crm</h1>
        <p class="text-xs text-muted mb-0">Owner &amp; Manager Sign In</p>
      </div>
    </div>

    <?php $flashes = flash_pull_all(); ?>
    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= e($f['type'] === 'error' ? 'error' : $f['type']) ?> mb-3">
        <?= icon($f['type'] === 'success' ? 'circle-check' : 'info-circle', 16) ?>
        <span><?= e($f['message']) ?></span>
      </div>
    <?php endforeach; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error mb-3" role="alert">
        <?= icon('alert-triangle', 16) ?>
        <span><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(app_url('login.php')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label" for="email">Email Address</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= e($emailValue) ?>" placeholder="you@company.com" required autofocus autocomplete="email">
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required autocomplete="current-password">
          <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show or hide password">
            <?= icon('eye', 17) ?>
          </button>
        </div>
      </div>

      <div class="flex items-center justify-between mb-4 mt-2">
        <label class="checkbox-row text-sm">
          <input type="checkbox" name="remember" value="1">
          <span>Keep me signed in</span>
        </label>
        <span class="text-sm text-muted">Forgot your password? Ask your workspace provider to set a new one.</span>
      </div>

      <button type="submit" class="btn btn-primary btn-lg w-full">Sign In</button>
    </form>

    <?= google_signin_block() ?>

    <?php if ($demoEnabled): ?>
      <div class="mt-4" style="padding:12px 14px;background:var(--bg-page);border:1px solid var(--border);border-radius:var(--radius-sm);font-size:0.8rem;">
        <div class="font-semibold mb-1" style="color:var(--primary-dark);">Demo Workspace Accounts</div>
        <div class="text-muted">Owner: <code class="font-mono">owner@ybt.demo</code> / <code class="font-mono">Owner@12345</code></div>
        <div class="text-muted">Manager: <code class="font-mono">manager@ybt.demo</code> / <code class="font-mono">Manager@12345</code></div>
      </div>
    <?php endif; ?>

    <p class="text-sm text-center mt-4 mb-0">
      New here? <a href="<?= e(app_url('signup.php')) ?>">Create a workspace</a>
    </p>
    <p class="text-xs text-muted text-center mt-2 mb-0">
      Manager accounts are created by the business Owner.
    </p>
  </div>
</div>
<script src="<?= e(app_url('assets/js/theme.js')) ?>"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<div style="text-align:center;font-size:.78rem;color:#64748B;padding:18px 12px 26px;display:flex;gap:14px;justify-content:center;flex-wrap:wrap;"><?= legal_footer_links() ?></div>
</body>
</html>
