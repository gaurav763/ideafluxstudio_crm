<?php
/**
 * Subscription / pay page for a workspace.
 *
 * Shows the plan, the amount, the workspace reference code and, once a UPI ID is
 * configured, a UPI payment intent. Activation is manual: the operator marks the
 * workspace as paid from the operator console when the money arrives.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/billing.php';

$user = auth_require();
if (!is_owner($user)) {
    redirect('dashboard.php');
}

$bizId = (int)$user['business_id'];
$plan = billing_plan();
$status = billing_status($bizId);
$paid = in_array($status['state'], ['paid', 'owner'], true);
$configured = billing_configured();
$ref = $status['ref'];
$upiUrl = $configured ? billing_upi_url($bizId) : '';
$rzpReady = razorpay_enabled();
$rzpPlanPaise = (int)round(((float)$plan['plan_price']) * 100);
$payError = '';
$payNotice = '';

// Coming back from Razorpay's hosted page: check the signature, then credit the month.
// The webhook does the same thing from Razorpay's side; both are idempotent on the payment id.
if (($_GET['rzp'] ?? '') === 'return') {
    $rzpPaymentId = (string)($_GET['razorpay_payment_id'] ?? '');
    $rzpSubId = (string)($_GET['razorpay_subscription_id'] ?? '');
    $rzpSignature = (string)($_GET['razorpay_signature'] ?? '');
    if ($rzpPaymentId !== '' && razorpay_verify_payment_signature($rzpPaymentId, $rzpSubId, $rzpSignature)) {
        razorpay_apply_charge($bizId, $rzpPaymentId, $rzpPlanPaise, $rzpSubId, 'razorpay checkout');
        redirect('pay.php?rzp=done');
    }
    if ($rzpPaymentId !== '') {
        redirect('pay.php?rzp=pending');
    }
    redirect('pay.php');
}
if (($_GET['rzp'] ?? '') === 'done') {
    $payNotice = 'Payment received. This workspace is open for another 30 days.';
} elseif (($_GET['rzp'] ?? '') === 'pending') {
    $payNotice = 'Razorpay is confirming the payment. This page shows the new state as soon as it lands, usually within a few seconds.';
}

// The subscribe button: open a monthly subscription and hand the owner to Razorpay.
if (is_post() && (string)($_POST['action'] ?? '') === 'subscribe') {
    csrf_require();
    $start = razorpay_start_subscription($bizId, $user);
    if (!empty($start['ok'])) {
        redirect((string)$start['short_url']);
    }
    $payError = (string)($start['error'] ?? 'Razorpay could not start the subscription.');
}
?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Subscription — <?= e(app_config('app.name')) ?></title>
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
    .pay-plan{display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap}
    .pay-plan h2{font-size:1.1rem;margin:0}
    .pay-price{font-size:1.6rem;font-weight:700;color:#0F172A}
    .pay-price small{font-size:.8rem;font-weight:500;color:#64748B}
    .pay-list{margin:14px 0 0;padding-left:18px;color:#334155;font-size:.88rem;line-height:1.6}
    .pay-ref{margin-top:16px;background:#F8FAFC;border:1px dashed #CBD5E1;border-radius:10px;padding:14px 16px;text-align:center}
    .pay-ref span{display:block;font-size:.72rem;letter-spacing:.08em;text-transform:uppercase;color:#64748B}
    .pay-ref strong{display:block;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:1.5rem;letter-spacing:.06em;color:#0F172A;margin-top:4px}
    .pay-cta{display:block;text-align:center;background:#0EA5E9;color:#fff;text-decoration:none;border-radius:10px;padding:14px;font-weight:600;font-size:1rem;margin-top:16px}
    .pay-cta:hover{background:#0284C7}
    .pay-steps{margin:14px 0 0;padding-left:18px;color:#475569;font-size:.85rem;line-height:1.7}
    .pay-upi{margin-top:12px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;background:#F1F5F9;border-radius:8px;padding:10px 12px;text-align:center;font-size:1rem;color:#0F172A;word-break:break-all}
    .pay-note{font-size:.78rem;color:#64748B;margin:10px 0 0}
    .pay-links{display:flex;justify-content:space-between;gap:12px;margin-top:18px;font-size:.85rem}
    .pay-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:.72rem;font-weight:600;margin-left:8px;vertical-align:middle}
    .pay-badge-ok{background:#DCFCE7;color:#166534}
    .pay-badge-wait{background:#FEF3C7;color:#92400E}
    .pay-badge-trial{background:#DBEAFE;color:#1E40AF}
  </style>
</head>
<body style="background:#F8FAFC;">
<div class="pay-wrap">
  <div class="pay-brand">
    <span class="brand-mark">IF</span>
    <div>
      <h1><?= e((string)($user['business_name'] ?? 'Your workspace')) ?></h1>
      <p>Subscription and payment</p>
    </div>
  </div>

  <?php if ($payNotice !== ''): ?>
    <div class="pay-card" style="border-color:#BAE6FD;background:#F0F9FF;">
      <p class="pay-note" style="margin:0;color:#075985;"><?= e($payNotice) ?></p>
    </div>
  <?php endif; ?>

  <?php if ($payError !== ''): ?>
    <div class="pay-card" style="border-color:#FECACA;background:#FEF2F2;">
      <p class="pay-note" style="margin:0;color:#991B1B;"><?= e($payError) ?></p>
    </div>
  <?php endif; ?>

  <?php if ($paid): ?>
    <div class="pay-card" style="border-color:#BBF7D0;background:#F0FDF4;">
      <h2 style="margin:0;font-size:1.05rem;color:#166534;">Subscription active</h2>
      <p class="pay-note" style="margin-top:6px;color:#166534;">
        Paid<?= $status['paid_until'] !== '' ? ' until ' . e(date('d M Y', strtotime($status['paid_until']))) : '' ?>. Nothing to do.
        <?php $rzpPaid = razorpay_payment_summary($bizId); ?>
        <?php if ($rzpPaid['source'] !== '' && str_contains($rzpPaid['source'], 'razorpay')): ?>
          Your subscription renews automatically through Razorpay.
        <?php endif; ?>
      </p>
    </div>
  <?php endif; ?>

  <?php if ($status['state'] === 'trial'): ?>
    <div class="pay-card" style="border-color:#BAE6FD;background:#F0F9FF;">
      <p class="pay-note" style="margin:0;color:#075985;">
        <strong>Free trial: <?= (int)$status['trial_days_left'] ?> day<?= (int)$status['trial_days_left'] === 1 ? '' : 's' ?> left.</strong>
        Everything is open until <?= e(date('d M Y', strtotime((string)$status['trial_ends_at']))) ?>. Pay before then and nothing stops.
      </p>
    </div>
  <?php elseif (!$paid): ?>
    <div class="pay-card" style="border-color:#FDE68A;background:#FFFBEB;">
      <p class="pay-note" style="margin:0;color:#92400E;">
        <strong>Your workspace is locked until this payment is received.</strong>
        You can sign in, but the app opens only after we confirm the money arrived.
      </p>
    </div>
  <?php endif; ?>

  <div class="pay-card">
    <div class="pay-plan">
      <h2>
        <?= e((string)$plan['plan_name']) ?>
        <?php if ($paid): ?>
          <span class="pay-badge pay-badge-ok">Paid</span>
        <?php elseif ($status['state'] === 'trial'): ?>
          <span class="pay-badge pay-badge-trial">Trial · <?= (int)$status['trial_days_left'] ?> day<?= (int)$status['trial_days_left'] === 1 ? '' : 's' ?> left</span>
        <?php else: ?>
          <span class="pay-badge pay-badge-wait">Not paid yet</span>
        <?php endif; ?>
      </h2>
      <div class="pay-price"><?= e(billing_price_label()) ?></div>
    </div>

    <?php if (!empty($plan['plan_benefits'])): ?>
      <ul class="pay-list">
        <?php foreach ($plan['plan_benefits'] as $benefit): ?>
          <li><?= e((string)$benefit) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="pay-ref">
      <span>Your payment reference</span>
      <strong><?= e($ref) ?></strong>
    </div>
  </div>

  <?php if (!$paid): ?>
    <div class="pay-card">
      <?php if ($rzpReady): ?>
        <h2 style="margin:0;font-size:1rem;">Pay <?= e(billing_price_label()) ?> and keep working</h2>
        <p class="pay-note" style="margin-top:6px;">
          Card, UPI, netbanking or wallet. It renews every month on its own until you cancel,
          and the workspace stays open the whole time.
        </p>
        <form method="post" action="<?= e(app_url('pay.php')) ?>" style="margin-top:14px;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="subscribe">
          <button type="submit" class="pay-cta" style="width:100%;border:0;cursor:pointer;font-family:inherit;">
            Subscribe — <?= e('₹' . number_format((float)$plan['plan_price'], 0)) ?> a month
          </button>
        </form>
        <p class="pay-note" style="text-align:center;">Secured by Razorpay. Cancel any month.</p>
        <?php $rzpInfo = razorpay_payment_summary($bizId); ?>
        <?php if (!$paid && $rzpInfo['subscription_id'] !== '' && $rzpInfo['status'] === 'created'): ?>
          <p class="pay-note" style="text-align:center;">
            A payment for this workspace is still waiting to be completed. Press the button again to finish it.
          </p>
        <?php endif; ?>
      <?php elseif (!$configured): ?>
        <h2 style="margin:0;font-size:1rem;">Payments are not open yet</h2>
        <p class="pay-note">
          Online payment is being switched on. Your reference code above is saved with this workspace
          for when it is.
        </p>
      <?php else: ?>
        <h2 style="margin:0;font-size:1rem;">Pay <?= e(billing_price_label()) ?> with UPI</h2>
        <a class="pay-cta" href="<?= e($upiUrl) ?>">Open UPI and pay <?= e('₹' . number_format((float)$plan['plan_price'], 0)) ?></a>
        <div class="pay-upi"><?= e(billing_upi_id()) ?></div>
        <ol class="pay-steps">
          <li>Tap the button on your phone, or pay to the UPI ID above from any UPI app.</li>
          <li>Enter the amount <?= e('₹' . number_format((float)$plan['plan_price'], 0)) ?>.</li>
          <li>In the note or remarks, type your reference <strong><?= e($ref) ?></strong>.</li>
          <li>We activate your workspace within a few hours of the payment landing.</li>
        </ol>
        <p class="pay-note">The reference code is how we match your payment to this workspace. Please do not skip it.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="pay-links">
    <a href="<?= e(app_url('dashboard.php')) ?>">← Go to my workspace</a>
    <a href="<?= e(app_url('logout.php')) ?>" onclick="event.preventDefault();document.getElementById('payLogout').submit();">Sign out</a>
  </div>
  <form id="payLogout" method="post" action="<?= e(app_url('logout.php')) ?>" style="display:none;"><?= csrf_field() ?></form>
</div>
<div style="text-align:center;font-size:.78rem;color:#64748B;padding:18px 12px 26px;display:flex;gap:14px;justify-content:center;flex-wrap:wrap;"><?= legal_footer_links() ?></div>
</body>
</html>
