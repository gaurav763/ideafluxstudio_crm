<?php
/**
 * Pending-payment holding page.
 *
 * A workspace can sign in before it has paid, but nothing else opens until the operator
 * confirms the subscription payment. This page says so, shows the reference code and
 * points the Owner at the pay page.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/billing.php';

$user = current_user();
if ($user === null) {
    redirect('login.php');
}

$bizId = (int)$user['business_id'];
if (billing_is_active($bizId)) {
    redirect('dashboard.php');
}

$status = billing_status($bizId);
$owner = is_owner($user);
$bizName = (string)($user['business_name'] ?? 'Your workspace');
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Payment pending — <?= e(app_config('app.name')) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
  <style>
    .pay-wrap{max-width:620px;margin:0 auto;padding:28px 18px 48px}
    .pay-brand{display:flex;align-items:center;gap:12px;margin-bottom:22px}
    .pay-brand .brand-mark{width:40px;height:40px;font-size:13px}
    .pay-brand h1{font-size:1.15rem;margin:0;line-height:1.2}
    .pay-brand p{margin:0;color:#64748B;font-size:.8rem}
    .pay-card{background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:22px;margin-bottom:16px}
    .pay-ref{margin-top:16px;background:#F8FAFC;border:1px dashed #CBD5E1;border-radius:10px;padding:14px 16px;text-align:center}
    .pay-ref span{display:block;font-size:.72rem;letter-spacing:.08em;text-transform:uppercase;color:#64748B}
    .pay-ref strong{display:block;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:1.5rem;letter-spacing:.06em;color:#0F172A;margin-top:4px}
    .pay-cta{display:block;text-align:center;background:#0EA5E9;color:#fff;text-decoration:none;border-radius:10px;padding:14px;font-weight:600;font-size:1rem;margin-top:16px}
    .pay-cta:hover{background:#0284C7}
    .pay-note{font-size:.8rem;color:#64748B;margin:10px 0 0;line-height:1.6}
    .pay-links{display:flex;justify-content:space-between;gap:12px;margin-top:18px;font-size:.85rem}
  </style>
</head>
<body style="background:#F8FAFC;">
<div class="pay-wrap">
  <div class="pay-brand">
    <span class="brand-mark">IF</span>
    <div>
      <h1><?= e($bizName) ?></h1>
      <p>Signed in as <?= e((string)($user['email'] ?? '')) ?></p>
    </div>
  </div>

  <div class="pay-card" style="border-color:#FDE68A;background:#FFFBEB;">
    <h2 style="margin:0;font-size:1.05rem;color:#92400E;">Payment pending</h2>
    <p class="pay-note" style="color:#92400E;">
      <?php if (!empty($status['expired']) && $status['paid_until'] !== ''): ?>
        The subscription for this workspace ended on <?= e(date('d M Y', strtotime($status['paid_until']))) ?>.
      <?php elseif ($status['trial_ends_at'] !== '' && strtotime((string)$status['trial_ends_at']) < time()): ?>
        The free trial for this workspace ended on <?= e(date('d M Y', strtotime((string)$status['trial_ends_at']))) ?>.
      <?php else: ?>
        We have not received the subscription payment for this workspace yet.
      <?php endif; ?>
      Nothing else opens until it is paid: no dashboard, no customers, no invoices.
    </p>
    <div class="pay-ref">
      <span>Your payment reference</span>
      <strong><?= e($status['ref']) ?></strong>
    </div>
    <p class="pay-note">
      Type that reference in the note of your UPI payment, so the payment can be matched to this workspace.
    </p>
    <?php if ($owner): ?>
      <a class="pay-cta" href="<?= e(app_url('pay.php')) ?>">Go to the payment page</a>
      <p class="pay-note"><?= e(billing_price_label()) ?>. The workspace opens as soon as the payment is confirmed.</p>
    <?php else: ?>
      <p class="pay-note" style="margin-top:14px;">
        Ask your workspace Owner to complete the payment. Your login works, but the workspace opens only after it is paid.
      </p>
    <?php endif; ?>
  </div>

  <div class="pay-links">
    <span></span>
    <a href="<?= e(app_url('logout.php')) ?>" onclick="event.preventDefault();document.getElementById('payLogout').submit();">Sign out</a>
  </div>
  <form id="payLogout" method="post" action="<?= e(app_url('logout.php')) ?>" style="display:none;"><?= csrf_field() ?></form>
</div>
</body>
</html>
