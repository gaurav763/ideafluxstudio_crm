<?php
/**
 * Payment settings for the rental plan.
 *
 * The single line to change is "upi_id" below. Paste the UPI ID that should collect
 * the subscription (for example: ideaflux@okhdfcbank). While it is empty the pay page
 * tells customers that payments are not open yet, and nothing breaks.
 *
 * You can also set the same value in the hosting environment as YBT_UPI_ID, which wins
 * over the line below and needs no code change.
 */

declare(strict_types=1);

return [
    'upi_id'      => getenv('YBT_UPI_ID') ?: '',   // <-- paste the UPI ID between the quotes
    'owner_business_ids' => [1],   // workspaces that never pay: the platform owner's own workspace (#1)
    'trial_days'  => 7,             // free days every new workspace gets before the first payment
    'payee_name'  => 'IdeaFlux Studio',
    'plan_name'   => 'IdeaFlux CRM',
    'plan_price'  => 499.00,
    'plan_period' => 'month',
    // Razorpay online subscription. Keys come from the hosting environment only:
    // YBT_RAZORPAY_KEY_ID, YBT_RAZORPAY_KEY_SECRET, YBT_RAZORPAY_WEBHOOK_SECRET.
    // While they are empty the pay page keeps the manual route and nothing else changes.
    'razorpay'    => [
        'key_id'         => getenv('YBT_RAZORPAY_KEY_ID') ?: '',
        'key_secret'     => getenv('YBT_RAZORPAY_KEY_SECRET') ?: '',
        'webhook_secret' => getenv('YBT_RAZORPAY_WEBHOOK_SECRET') ?: '',
        'plan_id'        => getenv('YBT_RAZORPAY_PLAN_ID') ?: '',
        'currency'       => 'INR',
        'total_count'    => 120,   // monthly charges before Razorpay stops the mandate (10 years)
        'description'    => 'IdeaFlux CRM monthly subscription',
    ],
    'plan_benefits' => [
        'One workspace for your whole business: customers, leads, invoices, payments, expenses and reports',
        'GST invoices and quotations with PDF download',
        'Manager logins with per-person permissions',
        'Your data kept separate from every other business on the platform',
        'No setup fee, cancel any month',
    ],
];
