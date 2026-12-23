<?php
/**
 * Subscription helpers: the plan, the per-workspace reference code, the UPI payment
 * intent, the free trial, and whether a workspace is open.
 *
 * A workspace starts with a 7-day free trial. While the trial runs, or after the
 * operator marks a payment received, every screen is open. Once the trial ends or a
 * paid run expires, the workspace locks and the owner is sent to the pay page until
 * the next payment is confirmed.
 */

declare(strict_types=1);

function billing_plan(): array
{
    static $plan = null;
    if ($plan === null) {
        $file = YBT_ROOT . '/config/payments.php';
        $loaded = is_file($file) ? require $file : [];
        $plan = array_merge([
            'upi_id'             => '',
            'payee_name'         => 'IdeaFlux Studio',
            'plan_name'          => 'IdeaFlux CRM',
            'plan_price'         => 499.00,
            'plan_period'        => 'month',
            'plan_benefits'      => [],
            'owner_business_ids' => [1],
            'trial_days'         => 7,
        ], is_array($loaded) ? $loaded : []);
    }
    return $plan;
}

function billing_upi_id(): string
{
    return trim((string)(billing_plan()['upi_id'] ?? ''));
}

function billing_configured(): bool
{
    return billing_upi_id() !== '';
}

function billing_price_label(): string
{
    $plan = billing_plan();
    return '₹' . number_format((float)$plan['plan_price'], 0) . ' / ' . (string)$plan['plan_period'];
}

/** Short code the customer types into the UPI note, so a payment can be matched to a workspace. */
function billing_ref_code(int $businessId): string
{
    return 'IFS-' . str_pad((string)$businessId, 5, '0', STR_PAD_LEFT);
}

/** Workspaces that never pay: the platform owner's own workspace. */
function billing_owner_business_ids(): array
{
    $out = [];
    foreach ((array)(billing_plan()['owner_business_ids'] ?? [1]) as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $out[] = $id;
        }
    }
    return $out;
}

function billing_is_owner_business(int $businessId): bool
{
    return in_array($businessId, billing_owner_business_ids(), true);
}

function billing_trial_days(): int
{
    $days = (int)(billing_plan()['trial_days'] ?? 7);
    return $days > 0 ? $days : 7;
}

/** When the free trial ends. Created on first use so older workspaces get one too. */
function billing_trial_end(int $businessId): string
{
    $end = (string)get_setting($businessId, 'billing', 'trial_ends_at', '');
    if ($end === '') {
        $end = date('Y-m-d H:i:s', strtotime('+' . billing_trial_days() . ' days'));
        set_setting($businessId, 'billing', 'trial_ends_at', $end);
    }
    return $end;
}

function billing_start_trial(int $businessId): void
{
    set_setting($businessId, 'billing', 'trial_ends_at', date('Y-m-d H:i:s', strtotime('+' . billing_trial_days() . ' days')));
}

/** Operator control: cut a trial short so the workspace locks straight away. */
function billing_end_trial_now(int $businessId): void
{
    set_setting($businessId, 'billing', 'trial_ends_at', date('Y-m-d H:i:s', strtotime('-1 minute')));
}

/** Whole days left in the trial, counting a part day as one. 0 means the trial is over. */
function billing_trial_days_left(string $trialEnd): int
{
    $ts = strtotime($trialEnd);
    if ($ts === false) {
        return 0;
    }
    $left = $ts - time();
    return $left > 0 ? (int)ceil($left / 86400) : 0;
}

/**
 * Everything the pay page, the dashboard, the console and the access gate need.
 * "state" is one of owner, trial, paid, expired, locked; "active" decides access.
 */
function billing_status(int $businessId): array
{
    $status    = (string)get_setting($businessId, 'billing', 'status', 'unpaid');
    $paidUntil = (string)get_setting($businessId, 'billing', 'paid_until', '');
    $permanent = billing_is_owner_business($businessId);
    $trialEnd  = $permanent ? '' : billing_trial_end($businessId);
    $trialLeft = $trialEnd !== '' ? billing_trial_days_left($trialEnd) : 0;

    if ($permanent) {
        $state  = 'owner';
        $active = true;
    } elseif ($status === 'paid' && ($paidUntil === '' || strtotime($paidUntil) > time())) {
        $state  = 'paid';
        $active = true;
    } elseif ($trialLeft > 0) {
        $state  = 'trial';
        $active = true;
    } elseif ($status === 'paid') {
        $state  = 'expired';
        $active = false;
    } else {
        $state  = 'locked';
        $active = false;
    }

    return [
        'status'          => $status,
        'state'           => $state,
        'active'          => $active,
        'permanent'       => $permanent,
        'expired'         => $state === 'expired',
        'trial_ends_at'   => $trialEnd,
        'trial_days_left' => $trialLeft,
        'paid_at'         => (string)get_setting($businessId, 'billing', 'paid_at', ''),
        'paid_until'      => $paidUntil,
        'marked_by'       => (string)get_setting($businessId, 'billing', 'marked_by', ''),
        'ref'             => billing_ref_code($businessId),
    ];
}

/** The one question the whole app asks: may this workspace be used right now? */
function billing_is_active(int $businessId): bool
{
    return billing_status($businessId)['active'] === true;
}

function billing_is_paid(int $businessId): bool
{
    return billing_status($businessId)['state'] === 'paid';
}

function billing_set_paid(int $businessId, string $markedBy, ?string $note = null): void
{
    set_setting($businessId, 'billing', 'status', 'paid');
    set_setting($businessId, 'billing', 'paid_at', date('Y-m-d H:i:s'));
    set_setting($businessId, 'billing', 'paid_until', date('Y-m-d H:i:s', strtotime('+30 days')));
    set_setting($businessId, 'billing', 'marked_by', $markedBy);
    if ($note !== null) {
        set_setting($businessId, 'billing', 'note', $note);
    }
}

function billing_set_unpaid(int $businessId, string $markedBy): void
{
    set_setting($businessId, 'billing', 'status', 'unpaid');
    set_setting($businessId, 'billing', 'paid_at', '');
    set_setting($businessId, 'billing', 'paid_until', '');
    set_setting($businessId, 'billing', 'marked_by', $markedBy);
}

/** upi:// intent for the plan amount, carrying the workspace reference in the note. */
function billing_upi_url(int $businessId): string
{
    $plan = billing_plan();
    $params = [
        'pa' => billing_upi_id(),
        'pn' => (string)$plan['payee_name'],
        'am' => number_format((float)$plan['plan_price'], 2, '.', ''),
        'cu' => 'INR',
        'tn' => billing_ref_code($businessId) . ' ' . (string)$plan['plan_name'] . ' subscription',
    ];
    return 'upi://pay?' . http_build_query($params);
}

/** Pages a workspace may still open when it is locked. */
function billing_gate_exempt_pages(): array
{
    return [
        'pay.php', 'pending.php', 'razorpay-webhook.php', 'logout.php', 'login.php', 'signup.php',
        'forgot-password.php', 'reset-password.php', 'index.php',
        'admin.php', 'admin-console.php',
    ];
}

/**
 * Access gate: a locked or expired workspace reaches the pay page (owner) or the
 * pending page (manager) and nothing else. Called from auth_require(), so it covers
 * every page and API endpoint behind a login.
 */
function billing_gate(array $user): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($script, billing_gate_exempt_pages(), true)) {
        return;
    }

    $bizId = (int)($user['business_id'] ?? 0);
    if ($bizId <= 0 || billing_is_active($bizId)) {
        return;
    }

    if (is_api_request()) {
        json_response([
            'ok'              => false,
            'error'           => 'This workspace is waiting for its subscription payment.',
            'payment_pending' => true,
        ], 402);
    }

    if (is_owner($user)) {
        redirect('pay.php');
    }
    redirect('pending.php');
}
