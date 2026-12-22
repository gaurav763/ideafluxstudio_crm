<?php
/**
 * Subscription helpers: the plan, the per-workspace reference code, the UPI payment
 * intent, and whether a workspace has been marked as paid.
 *
 * Payment confirmation is manual for now: the operator marks a workspace paid from the
 * operator console after the money arrives.
 */

declare(strict_types=1);

function billing_plan(): array
{
    static $plan = null;
    if ($plan === null) {
        $file = YBT_ROOT . '/config/payments.php';
        $loaded = is_file($file) ? require $file : [];
        $plan = array_merge([
            'upi_id'        => '',
            'payee_name'    => 'IdeaFlux Studio',
            'plan_name'     => 'IdeaFlux CRM',
            'plan_price'    => 499.00,
            'plan_period'   => 'month',
            'plan_benefits' => [],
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

function billing_status(int $businessId): array
{
    return [
        'status'     => (string)get_setting($businessId, 'billing', 'status', 'unpaid'),
        'paid_at'    => (string)get_setting($businessId, 'billing', 'paid_at', ''),
        'paid_until' => (string)get_setting($businessId, 'billing', 'paid_until', ''),
        'marked_by'  => (string)get_setting($businessId, 'billing', 'marked_by', ''),
        'ref'        => billing_ref_code($businessId),
    ];
}

function billing_is_paid(int $businessId): bool
{
    return billing_status($businessId)['status'] === 'paid';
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
