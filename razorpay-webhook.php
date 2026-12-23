<?php
/**
 * Razorpay webhook — the server-to-server confirmation that a subscription was
 * authorised, charged, halted or cancelled.
 *
 * Rules this endpoint keeps:
 *  - The signature is checked against the raw body before anything is read from it.
 *  - Every event is handled once: the event id is claimed in the database first, and a
 *    repeat delivery answers 200 and changes nothing.
 *  - A charge is credited once per payment id, so a browser return, a webhook and a
 *    Razorpay retry can all arrive without paying the workspace twice.
 *  - Nothing here is behind a login: Razorpay calls it with its own signature.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/razorpay.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$respond = static function (array $body, int $status = 200): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (!razorpay_enabled()) {
    $respond(['ok' => false, 'error' => 'Razorpay is not configured on this deployment.'], 503);
}
if (razorpay_webhook_secret() === '') {
    $respond(['ok' => false, 'error' => 'No webhook secret is configured.'], 503);
}

$raw       = (string)file_get_contents('php://input');
$signature = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
if ($raw === '' || !razorpay_verify_webhook($raw, $signature)) {
    app_log('warning', 'Razorpay webhook rejected: bad or missing signature', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
    $respond(['ok' => false, 'error' => 'Invalid signature.'], 400);
}

$event = json_decode($raw, true);
if (!is_array($event)) {
    $respond(['ok' => false, 'error' => 'Body is not JSON.'], 400);
}

$type    = (string)($event['event'] ?? '');
$eventId = (string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? ($event['id'] ?? ($event['event_id'] ?? '')));
$payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];

$businessId = razorpay_business_from_payload($payload);
$ledgerId   = $businessId > 0 ? $businessId : razorpay_store_business_id();

if ($ledgerId > 0 && razorpay_event_seen($ledgerId, $eventId, $type)) {
    $respond(['ok' => true, 'status' => 'already handled', 'event' => $type, 'event_id' => $eventId]);
}

if ($businessId <= 0) {
    app_log('info', 'Razorpay webhook with no matching workspace: ' . $type . ' ' . $eventId);
    $respond(['ok' => true, 'status' => 'ignored', 'event' => $type, 'reason' => 'no workspace in payload']);
}

$subEntity = is_array($payload['subscription']['entity'] ?? null) ? $payload['subscription']['entity'] : [];
$payEntity = is_array($payload['payment']['entity'] ?? null) ? $payload['payment']['entity'] : [];
$subId     = (string)($subEntity['id'] ?? ($payEntity['subscription_id'] ?? ''));
$result    = 'recorded';

switch ($type) {
    case 'subscription.activated':
    case 'subscription.authenticated':
        if ($subId !== '') {
            set_setting($businessId, 'billing', 'razorpay_subscription_id', $subId);
        }
        set_setting($businessId, 'billing', 'razorpay_status', 'active');
        $result = 'authorised';
        break;

    case 'subscription.charged':
    case 'subscription.pending':
        $paymentId = (string)($payEntity['id'] ?? ($subEntity['payment_id'] ?? ''));
        $amount    = (int)($payEntity['amount'] ?? ($subEntity['amount'] ?? 0));
        if ($paymentId === '') {
            $paymentId = 'sub-' . $subId . '-' . (string)($subEntity['paid_count'] ?? '');
        }
        if ($type === 'subscription.charged') {
            $applied = razorpay_apply_charge($businessId, $paymentId, $amount, $subId, 'razorpay webhook ' . $type);
            $result  = $applied ? 'workspace marked paid' : 'charge already credited';
        } else {
            set_setting($businessId, 'billing', 'razorpay_status', 'pending');
            $result = 'pending recorded';
        }
        break;

    case 'payment.captured':
        $paymentId  = (string)($payEntity['id'] ?? '');
        $amount     = (int)($payEntity['amount'] ?? 0);
        $isRecurring = $subId !== '';
        if ($isRecurring) {
            $applied = razorpay_apply_charge($businessId, $paymentId, $amount, $subId, 'razorpay webhook payment.captured');
            $result  = $applied ? 'workspace marked paid' : 'charge already credited';
        } else {
            set_setting($businessId, 'billing', 'last_payment_id', $paymentId);
            set_setting($businessId, 'billing', 'last_amount', number_format($amount / 100, 2, '.', ''));
            set_setting($businessId, 'billing', 'last_payment_at', date('Y-m-d H:i:s'));
            $result = 'one-off payment recorded';
        }
        break;

    case 'payment.failed':
        set_setting($businessId, 'billing', 'razorpay_status', 'payment_failed');
        app_log('info', 'Razorpay payment failed for workspace ' . $businessId . ': ' . (string)($payEntity['error_description'] ?? ''));
        $result = 'failure recorded';
        break;

    case 'subscription.halted':
    case 'subscription.cancelled':
    case 'subscription.paused':
    case 'subscription.completed':
        $state = str_replace('subscription.', '', $type);
        set_setting($businessId, 'billing', 'razorpay_status', $state);
        set_setting($businessId, 'billing', 'razorpay_' . $state . '_at', date('Y-m-d H:i:s'));
        log_activity($businessId, null, 'billing.razorpay_' . $state, 'Razorpay subscription ' . $state . ': ' . $subId, 'business', $businessId);
        $result = 'subscription ' . $state;
        break;

    default:
        $result = 'event noted';
        break;
}

$respond(['ok' => true, 'status' => $result, 'event' => $type, 'event_id' => $eventId, 'workspace' => $businessId]);
