<?php
/**
 * Razorpay subscriptions: the monthly plan, the subscription a workspace opens,
 * signature checks, and turning a successful charge into an active workspace.
 *
 * The keys live in the hosting environment, never in this file:
 *   YBT_RAZORPAY_KEY_ID, YBT_RAZORPAY_KEY_SECRET, YBT_RAZORPAY_WEBHOOK_SECRET
 * and optionally YBT_RAZORPAY_PLAN_ID. While the keys are missing the pay page simply
 * keeps offering the manual route and nothing here is called.
 *
 * Two things activate a workspace from a payment: the return trip from Razorpay's
 * hosted page (the customer's browser, signature checked) and the webhook (Razorpay's
 * server, signature checked, deduplicated on the event id). Both land on the same
 * idempotent "apply this charge" function, keyed on the payment id, so a workspace can
 * never be credited twice for one payment.
 */

declare(strict_types=1);

/** Razorpay settings, read from the environment at call time. */
function razorpay_config(): array
{
    $plan = billing_plan();
    $rzp  = is_array($plan['razorpay'] ?? null) ? $plan['razorpay'] : [];
    return array_merge([
        'key_id'         => '',
        'key_secret'     => '',
        'webhook_secret' => '',
        'plan_id'        => '',
        'currency'       => 'INR',
        'total_count'    => 120,
        'description'    => '',
    ], $rzp);
}

function razorpay_key_id(): string
{
    return trim((string)(razorpay_config()['key_id'] ?? ''));
}

function razorpay_key_secret(): string
{
    return trim((string)(razorpay_config()['key_secret'] ?? ''));
}

function razorpay_webhook_secret(): string
{
    return trim((string)(razorpay_config()['webhook_secret'] ?? ''));
}

/** True when both API keys are present, i.e. the pay page may offer Razorpay. */
function razorpay_enabled(): bool
{
    return razorpay_key_id() !== '' && razorpay_key_secret() !== '';
}

/** The workspace row used to remember platform-wide values (the owner workspace). */
function razorpay_store_business_id(): int
{
    $ids = billing_owner_business_ids();
    return $ids !== [] ? (int)$ids[0] : 0;
}

/**
 * The public origin this request came in on, so the return trip lands on whichever
 * domain the customer is using (both the old and the new domain stay alive).
 */
function razorpay_public_base(): string
{
    $basePath = rtrim((string)app_config('app.base_path', ''), '/');
    $host     = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host !== '' && !preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', $host)) {
        return (is_https() ? 'https://' : 'http://') . $host . $basePath;
    }
    return rtrim((string)app_config('app.url', ''), '/') . $basePath;
}

/** One call to the Razorpay REST API. Never throws; returns ok/status/error/data. */
function razorpay_api(string $method, string $path, ?array $body = null): array
{
    $key    = razorpay_key_id();
    $secret = razorpay_key_secret();
    if ($key === '' || $secret === '') {
        return ['ok' => false, 'status' => 0, 'error' => 'Razorpay keys are not configured.', 'data' => []];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 0, 'error' => 'The PHP curl extension is not available.', 'data' => []];
    }

    $url = 'https://api.razorpay.com/v1/' . ltrim($path, '/');
    $ch  = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => $key . ':' . $secret,
        CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $raw    = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = (string)curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        app_log('error', 'Razorpay request failed: ' . $err, ['path' => $path]);
        return ['ok' => false, 'status' => $status, 'error' => $err !== '' ? $err : 'Could not reach Razorpay.', 'data' => []];
    }
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = [];
    }
    if ($status < 200 || $status >= 300) {
        $msg = (string)($data['error']['description'] ?? $data['error']['reason'] ?? ('Razorpay returned HTTP ' . $status));
        app_log('error', 'Razorpay API error: ' . $msg, ['path' => $path, 'status' => $status]);
        return ['ok' => false, 'status' => $status, 'error' => $msg, 'data' => $data];
    }
    return ['ok' => true, 'status' => $status, 'error' => '', 'data' => $data];
}

/**
 * The Rs 499 monthly plan id: from the environment when it is set, otherwise created
 * once and remembered, so the first customer never has to wait for an operator.
 */
function razorpay_plan_id(): string
{
    $configured = trim((string)(razorpay_config()['plan_id'] ?? ''));
    if ($configured !== '') {
        return $configured;
    }
    $storeId = razorpay_store_business_id();
    if ($storeId <= 0) {
        return '';
    }
    $cached = trim((string)get_setting($storeId, 'platform', 'razorpay_plan_id', ''));
    if ($cached !== '') {
        return $cached;
    }
    if (!razorpay_enabled()) {
        return '';
    }

    $plan  = billing_plan();
    $rzp   = razorpay_config();
    $res   = razorpay_api('POST', 'plans', [
        'period'   => 'monthly',
        'interval' => 1,
        'item'     => [
            'name'        => (string)$plan['plan_name'] . ' — monthly',
            'amount'      => (int)round(((float)$plan['plan_price']) * 100),
            'currency'    => (string)$rzp['currency'],
            'description' => (string)($rzp['description'] !== '' ? $rzp['description'] : ($plan['plan_name'] . ' subscription')),
        ],
        'notes'    => ['app' => 'ideaflux-crm', 'price' => number_format((float)$plan['plan_price'], 2, '.', '')],
    ]);
    if (!$res['ok']) {
        return '';
    }
    $id = (string)($res['data']['id'] ?? '');
    if ($id !== '') {
        set_setting($storeId, 'platform', 'razorpay_plan_id', $id);
        app_log('info', 'Razorpay plan created: ' . $id);
    }
    return $id;
}

/**
 * Open (or reopen) the monthly subscription for one workspace and hand back the
 * hosted payment page to send the owner to.
 */
function razorpay_start_subscription(int $businessId, array $owner = []): array
{
    if (!razorpay_enabled()) {
        return ['ok' => false, 'error' => 'Online payment is not switched on yet.'];
    }
    $planId = razorpay_plan_id();
    if ($planId === '') {
        return ['ok' => false, 'error' => 'The monthly plan could not be set up. Please try again in a moment.'];
    }

    $rzp  = razorpay_config();
    $body = [
        'plan_id'         => $planId,
        'total_count'     => max(1, (int)$rzp['total_count']),
        'quantity'        => 1,
        'customer_notify' => 1,
        'notes'           => [
            'business_id' => (string)$businessId,
            'ref'         => billing_ref_code($businessId),
        ],
        'callback_url'    => razorpay_public_base() . '/pay.php?rzp=return',
        'callback_method' => 'get',
    ];
    $res = razorpay_api('POST', 'subscriptions', $body);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => 'Razorpay could not start the subscription: ' . $res['error']];
    }

    $subId    = (string)($res['data']['id'] ?? '');
    $shortUrl = (string)($res['data']['short_url'] ?? '');
    if ($subId === '' || $shortUrl === '') {
        return ['ok' => false, 'error' => 'Razorpay did not return a payment page. Please try again.'];
    }

    set_setting($businessId, 'billing', 'razorpay_subscription_id', $subId);
    set_setting($businessId, 'billing', 'razorpay_status', (string)($res['data']['status'] ?? 'created'));
    set_setting($businessId, 'billing', 'razorpay_started_at', date('Y-m-d H:i:s'));
    log_activity($businessId, null, 'billing.razorpay_started', 'Razorpay subscription started: ' . $subId, 'business', $businessId);

    return ['ok' => true, 'subscription_id' => $subId, 'short_url' => $shortUrl, 'error' => ''];
}

/** HMAC of the payment signature Razorpay's hosted page sends back to us. */
function razorpay_verify_payment_signature(string $paymentId, string $subscriptionId, string $signature): bool
{
    $secret = razorpay_key_secret();
    if ($secret === '' || $paymentId === '' || $signature === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $paymentId . '|' . $subscriptionId, $secret);
    return hash_equals($expected, strtolower($signature));
}

/** HMAC of the raw webhook body, exactly as Razorpay sent it. */
function razorpay_verify_webhook(string $rawBody, string $signature): bool
{
    $secret = razorpay_webhook_secret();
    if ($secret === '' || $signature === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $rawBody, $secret);
    return hash_equals($expected, strtolower(trim($signature)));
}

/**
 * Remember an event id once. Returns true when this event was already handled, so the
 * caller can answer 200 and do nothing. The unique key on
 * (business_id, category, setting_key) is what makes the check race-proof.
 */
function razorpay_event_seen(int $businessId, string $eventId, string $eventType): bool
{
    if ($eventId === '') {
        return false;
    }
    $key = substr($eventId, 0, 80);
    try {
        DB::query(
            'INSERT INTO business_settings (business_id, category, setting_key, setting_value) VALUES (?, ?, ?, ?)',
            [$businessId, 'payment_events', $key, json_encode(['type' => $eventType, 'at' => date('c')])]
        );
        return false;
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') {
            return true;
        }
        throw $e;
    }
}

/** True when this payment id was already credited to the workspace. */
function razorpay_payment_credited(int $businessId, string $paymentId): bool
{
    if ($paymentId === '') {
        return false;
    }
    $key = substr($paymentId, 0, 80);
    try {
        DB::query(
            'INSERT INTO business_settings (business_id, category, setting_key, setting_value) VALUES (?, ?, ?, ?)',
            [$businessId, 'payments_seen', $key, date('Y-m-d H:i:s')]
        );
        return false;
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') {
            return true;
        }
        throw $e;
    }
}

/**
 * Apply one successful charge: 30 more days from whichever is later, today or the end
 * of the run already paid for. Idempotent on the payment id, so the browser return and
 * the webhook (and any Razorpay retry) can all call it safely.
 */
function razorpay_apply_charge(int $businessId, string $paymentId, int $amountPaise, string $subscriptionId, string $source): bool
{
    if ($businessId <= 0) {
        return false;
    }
    if (razorpay_payment_credited($businessId, $paymentId)) {
        return false;
    }

    $current = (string)get_setting($businessId, 'billing', 'paid_until', '');
    $base    = time();
    if ($current !== '' && strtotime($current) !== false && strtotime($current) > $base) {
        $base = strtotime($current);
    }
    $until = date('Y-m-d H:i:s', strtotime('+30 days', $base));

    set_setting($businessId, 'billing', 'status', 'paid');
    set_setting($businessId, 'billing', 'paid_at', date('Y-m-d H:i:s'));
    set_setting($businessId, 'billing', 'paid_until', $until);
    set_setting($businessId, 'billing', 'marked_by', 'razorpay');
    set_setting($businessId, 'billing', 'source', $source);
    if ($subscriptionId !== '') {
        set_setting($businessId, 'billing', 'razorpay_subscription_id', $subscriptionId);
        set_setting($businessId, 'billing', 'razorpay_status', 'active');
    }
    set_setting($businessId, 'billing', 'last_payment_id', $paymentId);
    set_setting($businessId, 'billing', 'last_payment_at', date('Y-m-d H:i:s'));
    set_setting($businessId, 'billing', 'last_amount', number_format($amountPaise / 100, 2, '.', ''));
    set_setting($businessId, 'billing', 'note', 'Paid online via Razorpay.');

    log_activity($businessId, null, 'billing.paid_online', 'Subscription paid online (' . $source . '): ' . $paymentId, 'business', $businessId);
    app_log('info', 'Razorpay charge applied to workspace ' . $businessId . ' payment ' . $paymentId . ' via ' . $source);
    return true;
}

/** Find the workspace a Razorpay payload belongs to: its notes first, then the stored subscription. */
function razorpay_business_from_payload(array $payload): int
{
    foreach (['subscription', 'payment', 'order', 'invoice'] as $entityKey) {
        $notes = $payload[$entityKey]['entity']['notes'] ?? null;
        if (is_array($notes) && !empty($notes['business_id'])) {
            $id = (int)$notes['business_id'];
            if ($id > 0) {
                return $id;
            }
        }
    }
    $subId = (string)($payload['subscription']['entity']['id'] ?? ($payload['payment']['entity']['subscription_id'] ?? ''));
    if ($subId !== '') {
        $row = DB::fetchOne(
            "SELECT business_id FROM business_settings WHERE category = 'billing' AND setting_key = 'razorpay_subscription_id' AND setting_value = ? LIMIT 1",
            [$subId]
        );
        if ($row && (int)$row['business_id'] > 0) {
            return (int)$row['business_id'];
        }
    }
    return 0;
}

/** The workspace's current subscription id, if it has one. */
function razorpay_subscription_of(int $businessId): string
{
    return trim((string)get_setting($businessId, 'billing', 'razorpay_subscription_id', ''));
}

/** Human summary for the console and the pay page. */
function razorpay_payment_summary(int $businessId): array
{
    return [
        'subscription_id' => razorpay_subscription_of($businessId),
        'status'          => (string)get_setting($businessId, 'billing', 'razorpay_status', ''),
        'last_payment_id' => (string)get_setting($businessId, 'billing', 'last_payment_id', ''),
        'last_payment_at' => (string)get_setting($businessId, 'billing', 'last_payment_at', ''),
        'last_amount'     => (string)get_setting($businessId, 'billing', 'last_amount', ''),
        'source'          => (string)get_setting($businessId, 'billing', 'source', ''),
    ];
}
