<?php
/**
 * Subscription helpers: the plan, the per-workspace reference code, the UPI payment
 * intent, and whether a workspace is active.
 *
 * Payment comes before use: a workspace can sign in, but every app screen stays closed
 * until the operator marks the subscription paid in the operator console. Confirmation
 * is manual for now, and each payment runs for 30 days.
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

/**
 * Everything the pay page, the console and the access gate need to know.
 * "active" is the flag that decides whether the workspace can be used.
 */
function billing_status(int $businessId): array
{
    $status    = (string)get_setting($businessId, 'billing', 'status', 'unpaid');
    $paidUntil = (string)get_setting($businessId, 'billing', 'paid_until', '');
    $permanent = billing_is_owner_business($businessId);

    $active  = false;
    $expired = false;
    if ($permanent) {
        $active = true;
    } elseif ($status === 'paid') {
        if ($paidUntil === '') {
            $active = true;
        } else {
            $active  = strtotime($paidUntil) > time();
            $expired = !$active;
        }
    }

    return [
        'status'     => $permanent ? 'paid' : $status,
        'active'     => $active,
        'expired'    => $expired,
        'permanent'  => $permanent,
        'paid_at'    => (string)get_setting($businessId, 'billing', 'paid_at', ''),
        'paid_until' => $paidUntil,
        'marked_by'  => (string)get_setting($businessId, 'billing', 'marked_by', ''),
        'ref'        => billing_ref_code($businessId),
    ];
}

/** The one question the whole app asks: may this workspace be used right now? */
function billing_is_active(int $businessId): bool
{
    return billing_status($businessId)['active'] === true;
}

function billing_is_paid(int $businessId): bool
{
    return billing_is_active($businessId);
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

/** Pages a workspace may still open before it has paid. */
function billing_gate_exempt_pages(): array
{
    return [
        'pay.php', 'pending.php', 'logout.php', 'login.php', 'signup.php',
        'forgot-password.php', 'reset-password.php', 'index.php',
        'admin.php', 'admin-console.php',
    ];
}

/**
 * Access gate: signed in but unpaid means the pending and pay pages and nothing else.
 * Called from auth_require(), so it covers every page and API endpoint behind a login.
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

    redirect('pending.php');
}
