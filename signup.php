<?php
/**
 * Public workspace signup.
 *
 * Creates a brand-new business (tenant) with its own Owner account. Every record in the
 * app is scoped by business_id, so a workspace created here can only ever see its own data.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (auth_check()) {
    redirect('dashboard.php');
}

$errors = [];
$old = [
    'full_name'     => '',
    'business_name' => '',
    'email'         => '',
    'phone'         => '',
];

if (is_post()) {
    csrf_require();

    foreach ($old as $key => $unused) {
        $old[$key] = trim((string)($_POST[$key] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password_confirm'] ?? '');
    $email    = strtolower($old['email']);
    $ip       = client_ip();

    if (mb_strlen($old['full_name']) < 2) {
        $errors[] = 'Please enter your full name.';
    }
    if (mb_strlen($old['business_name']) < 2) {
        $errors[] = 'Please enter your business name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Your password must be at least 8 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }

    if (!$errors) {
        $recent = (int)DB::fetchValue(
            "SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND reason = 'signup' AND attempted_at >= (NOW() - INTERVAL 60 MINUTE)",
            [$ip],
            0
        );
        if ($recent >= 5) {
            $errors[] = 'Too many workspaces were created from this network in the last hour. Please try again later.';
        }
    }

    if (!$errors && (int)DB::fetchValue('SELECT COUNT(*) FROM users WHERE LOWER(email) = ?', [$email], 0) > 0) {
        $errors[] = 'An account with that email already exists. Please sign in instead.';
    }

    if ($errors) {
        DB::insert(
            "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 0, 'signup')",
            [$email, $ip]
        );
    } else {
        try {
            $newBizId = DB::transaction(static function () use ($old, $email, $password): int {
                sync_permissions_catalog();

                DB::query("INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('owner', 'Owner', 'Full administrative & approval access', 1)");
                DB::query("INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('manager', 'Manager', 'Permission-controlled staff role', 1)");

                $phone = $old['phone'] !== '' ? $old['phone'] : null;

                $bizId = DB::insert(
                    "INSERT INTO businesses (name, owner_name, email, phone, country, gst_status, is_demo_mode, is_active)
                     VALUES (?, ?, ?, ?, 'India', 'unregistered', 0, 1)",
                    [$old['business_name'], $old['full_name'], $email, $phone]
                );

                $userId = DB::insert(
                    "INSERT INTO users (business_id, full_name, email, phone, password_hash, role_slug, is_active, is_demo, password_changed_at)
                     VALUES (?, ?, ?, ?, ?, 'owner', 1, 0, NOW())",
                    [$bizId, $old['full_name'], $email, $phone, password_hash($password, PASSWORD_DEFAULT)]
                );

                $ownerRoleId = (int)DB::fetchValue("SELECT id FROM roles WHERE slug = 'owner'", [], 0);
                if ($ownerRoleId > 0) {
                    DB::query('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $ownerRoleId]);
                }

                // Starter expense categories so the Expenses screen is usable on day one.
                $categories = [
                    ['Office Rent', '#075985'],
                    ['Software & Cloud', '#0EA5E9'],
                    ['Salaries & Contractors', '#16A34A'],
                    ['Marketing & Ads', '#EAB308'],
                    ['Travel & Operations', '#DC2626'],
                ];
                foreach ($categories as $cat) {
                    DB::insert(
                        'INSERT INTO expense_categories (business_id, name, color, is_demo) VALUES (?, ?, ?, 0)',
                        [$bizId, $cat[0], $cat[1]]
                    );
                }

                log_activity(
                    $bizId,
                    $userId,
                    'business.created',
                    'New workspace created: ' . $old['business_name'] . ' (' . $email . ')',
                    'business',
                    $bizId
                );

                return $bizId;
            });

            // Every new workspace starts its free trial from the moment it is created.
            if ($newBizId > 0) {
                billing_start_trial($newBizId);
            }

            DB::insert(
                "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 1, 'signup')",
                [$email, $ip]
            );

            $login = auth_attempt_login($email, $password, false);
            if ($login['ok']) {
                flash('success', 'Workspace created. ' . billing_trial_days() . ' days free, then pay to keep it.');
                redirect('pay.php');
            }
            flash('success', 'Workspace created. Please sign in.');
            redirect('login.php');
        } catch (Throwable $ex) {
            app_log('error', 'Signup failed: ' . $ex->getMessage());
            DB::insert(
                "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 0, 'signup')",
                [$email, $ip]
            );
            $errors[] = 'We could not create your workspace just now. Please try again in a moment.';
        }
    }
}
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create your workspace — <?= e(app_config('app.name')) ?></title>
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
        <p class="text-xs text-muted mb-0">Create your workspace</p>
      </div>
    </div>

    <?php if ($errors): ?>
      <div class="alert alert-error mb-3" role="alert">
        <?= icon('alert-triangle', 16) ?>
        <span>
          <?php foreach ($errors as $i => $msg): ?>
            <?= $i > 0 ? '<br>' : '' ?><?= e($msg) ?>
          <?php endforeach; ?>
        </span>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(app_url('signup.php')) ?>" novalidate>
      <?= csrf_field() ?>

      <div class="form-group">
        <label class="form-label" for="full_name">Your name</label>
        <input type="text" id="full_name" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" placeholder="Gaurav Rajak" required autofocus autocomplete="name">
      </div>

      <div class="form-group">
        <label class="form-label" for="business_name">Business name</label>
        <input type="text" id="business_name" name="business_name" class="form-control" value="<?= e($old['business_name']) ?>" placeholder="IdeaFlux Studio" required autocomplete="organization">
      </div>

      <div class="form-group">
        <label class="form-label" for="email">Email address</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= e($old['email']) ?>" placeholder="you@company.com" required autocomplete="email">
      </div>

      <div class="form-group">
        <label class="form-label" for="phone">Mobile <span class="text-muted text-xs">(optional)</span></label>
        <input type="tel" id="phone" name="phone" class="form-control" value="<?= e($old['phone']) ?>" placeholder="+91 98765 43210" autocomplete="tel">
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" class="form-control" placeholder="At least 8 characters" required minlength="8" autocomplete="new-password">
          <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show or hide password">
            <?= icon('eye', 17) ?>
          </button>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="password_confirm">Confirm password</label>
        <div class="pw-wrap">
          <input type="password" id="password_confirm" name="password_confirm" class="form-control" placeholder="Repeat your password" required minlength="8" autocomplete="new-password">
          <button type="button" class="pw-toggle" data-pw-toggle="password_confirm" aria-label="Show or hide password">
            <?= icon('eye', 17) ?>
          </button>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg w-full mt-2">Create workspace</button>
    </form>

    <?= google_signin_block() ?>

    <p class="text-sm text-center mt-4 mb-0">
      Already have an account? <a href="<?= e(app_url('login.php')) ?>">Sign in</a>
    </p>
  </div>
</div>
<script src="<?= e(app_url('assets/js/theme.js')) ?>"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>"></script>
<div style="text-align:center;font-size:.78rem;color:#64748B;padding:18px 12px 26px;display:flex;gap:14px;justify-content:center;flex-wrap:wrap;"><?= legal_footer_links() ?></div>
</body>
</html>
