<?php
/**
 * The five public pages every payment provider asks a merchant website to show:
 * terms, privacy, refunds, cancellation and contact. They are plain, honest and
 * short, they work signed out, and the footer links on the login, signup, pay and
 * dashboard pages point here.
 *
 * One file serves all five; api/index.php maps each URL to this file and the page is
 * chosen from the request path.
 */

declare(strict_types=1);

function legal_pages(): array
{
    $updated = '23 December 2026';
    $appName = 'IdeaFlux CRM';
    $email   = 'gauravrajak763@gmail.com';
    $price   = '₹499 a month';
    $trial   = '7 days';

    return [
        'terms.php' => [
            'title' => 'Terms and Conditions',
            'body'  => '
<p>' . $appName . ' is a subscription software service for small businesses: customers, leads, quotations, GST invoices, payments and expenses in one workspace. It is operated by Gaurav Rajak, an individual, in India.</p>
<h2>Your workspace</h2>
<p>One workspace belongs to one business. The person who creates it is the Owner and can add manager logins with their own permissions. Everything you enter stays inside your workspace and is not visible to any other business using the service.</p>
<h2>Price and trial</h2>
<p>The subscription is ' . $price . ', billed monthly. Every new workspace gets ' . $trial . ' free from signup. After that the workspace opens only while the subscription is paid. The price includes the service; payment processing charges are Razorpay\'s own and are not added to what you pay us.</p>
<h2>Your responsibilities</h2>
<p>Keep your password to yourself, and make sure the information you put in is accurate, including the GST details on the invoices you issue. Do not use the service for anything illegal or for goods and services that payment providers prohibit. You are responsible for the invoices and tax filings you produce with it.</p>
<h2>Availability</h2>
<p>We work to keep the service running, but it is provided as it is, without a guarantee of uninterrupted service. Planned maintenance and outages of our hosting or database providers can make it unavailable for a while.</p>
<h2>Changes</h2>
<p>If the price or these terms change, we will tell you by email before the change applies to your next payment.</p>
<h2>Ending it</h2>
<p>You can stop at any time; see the cancellation page. We may close a workspace that breaks these terms or is used for fraud.</p>
<h2>Governing law</h2>
<p>These terms are governed by the laws of India.</p>
<p>Questions: <a href="mailto:' . $email . '">' . $email . '</a></p>',
        ],
        'privacy.php' => [
            'title' => 'Privacy Policy',
            'body'  => '
<p>This policy says what ' . $appName . ' keeps, why, and who can see it.</p>
<h2>What we collect</h2>
<p>When you sign up: your name, business name, email address and phone number, and a password we store only as a hash. While you use it: the records you create, such as customers, leads, quotations, invoices, payments and expenses. When you pay: Razorpay handles the payment, and we receive only the payment reference, amount and status. Card numbers and UPI details never reach our servers.</p>
<h2>Why we keep it</h2>
<p>To run your workspace, to send invoices you create, to remind you about your subscription, and to answer your support questions. Nothing else.</p>
<h2>Who can see it</h2>
<p>Only the people you add to your workspace. We do not sell your data and we do not share it for advertising. The services we use to run the product are our hosting provider (Vercel), our database provider (TiDB Cloud) and our payment provider (Razorpay), each of which processes the data needed for its part.</p>
<h2>How long we keep it</h2>
<p>While your workspace exists. You can ask for an export of your data at any time, and for the workspace to be deleted, by writing to us. Deletion removes your business records from the live database.</p>
<h2>Cookies</h2>
<p>One session cookie, to keep you signed in. No advertising or tracking cookies.</p>
<h2>Your choices</h2>
<p>Write to <a href="mailto:' . $email . '">' . $email . '</a> for a copy of your data, a correction, or deletion.</p>',
        ],
        'refunds.php' => [
            'title' => 'Refund Policy',
            'body'  => '
<p>The subscription is ' . $price . ', paid monthly, with ' . $trial . ' free before the first payment. You can see the whole product during the trial, so a payment is a decision you have already had time to test.</p>
<h2>What is refundable</h2>
<p>If you are charged twice for the same month, or charged after you cancelled, the extra amount is refunded in full. If a payment goes through for a workspace that cannot be used because of a fault on our side, we refund that month.</p>
<h2>What is not refundable</h2>
<p>A month that has already started is not refunded part-way through. If you cancel on the 10th, the workspace stays open until the end of the paid month and no refund is due for the unused days.</p>
<h2>How to ask</h2>
<p>Write to <a href="mailto:' . $email . '">' . $email . '</a> from the email on your workspace, with the payment reference. We answer within two working days and approved refunds go back to the same method you paid with, usually within 5 to 7 working days.</p>',
        ],
        'cancellation.php' => [
            'title' => 'Cancellation Policy',
            'body'  => '
<p>You can cancel your ' . $appName . ' subscription at any time. There is no cancellation fee and no notice period.</p>
<h2>How to cancel</h2>
<p>Write to <a href="mailto:' . $email . '">' . $email . '</a> from the email address on your workspace and say you want to cancel. We stop the subscription and confirm by email, usually the same day.</p>
<h2>What happens to your workspace</h2>
<p>You keep full access until the end of the month you have already paid for. After that the workspace locks: you can still sign in and see your data, but the working screens stay closed until you subscribe again. Nothing is deleted when you cancel, and subscribing again reopens everything as it was.</p>
<h2>Deleting your data</h2>
<p>Cancelling is not deletion. If you also want your data removed, ask us and we will delete the workspace and its records.</p>',
        ],
        'shipping.php' => [
            'title' => 'Shipping and Delivery',
            'body'  => '
<p>' . $appName . ' is software. Nothing is shipped and no physical goods are sold, so there are no shipping charges, no courier and no delivery address to collect.</p>
<h2>How delivery works</h2>
<p>Your workspace is created the moment you sign up and is usable immediately, on any browser, signed in with your email and password. There is nothing to install and nothing to wait for.</p>
<h2>Access after payment</h2>
<p>A payment does not deliver anything new: it keeps the workspace you already have open for another month. It reopens within seconds of the payment being confirmed, and the payment confirmation is emailed to you by Razorpay.</p>',
        ],
        'contact.php' => [
            'title' => 'Contact Us',
            'body'  => '
<p>' . $appName . ' is run by Gaurav Rajak, an individual proprietor based in India.</p>
<h2>Email</h2>
<p><a href="mailto:' . $email . '">' . $email . '</a> - for support, billing questions, cancellation and anything about your data. We answer within two working days.</p>
<h2>What to include</h2>
<p>Your workspace name and, for a payment question, the Razorpay payment reference. Please never send your password or card details by email.</p>
<h2>Product</h2>
<p>' . $appName . ' is a subscription CRM for small businesses at ' . $price . ', sold and supported online only.</p>',
        ],
    ];
}

/** The page requested, by the filename api/index.php mapped to this file. */
function legal_current_slug(): string
{
    // The front controller rewrites SCRIPT_NAME to legal.php, so the requested page is
    // read from the URL instead.
    $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
    $slug = basename($path);
    if ($slug !== '' && !str_contains($slug, '.')) {
        $slug .= '.php';
    }
    return isset(legal_pages()[$slug]) ? $slug : '';
}

/** Renders the whole page for the requested legal document. */
function legal_render(): void
{
    $pages = legal_pages();
    $slug  = legal_current_slug();
    if ($slug === '') {
        http_response_code(404);
        echo 'Not found';
        return;
    }
    $page    = $pages[$slug];
    $appName = 'IdeaFlux CRM';
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e((string)$page['title']) ?> — <?= e($appName) ?></title>
  <style>
    body{margin:0;background:#F8FAFC;color:#0F172A;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.65}
    .wrap{max-width:720px;margin:0 auto;padding:32px 18px 56px}
    .brand{display:flex;align-items:center;gap:10px;margin-bottom:20px}
    .mark{width:36px;height:36px;border-radius:9px;background:#0EA5E9;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px}
    .brand strong{font-size:1rem}
    .card{background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:26px}
    h1{font-size:1.4rem;margin:0 0 4px}
    .updated{color:#64748B;font-size:.8rem;margin:0 0 18px}
    h2{font-size:1rem;margin:22px 0 6px}
    p{margin:0 0 12px;color:#334155;font-size:.94rem}
    a{color:#0284C7}
    .legal-links{display:flex;flex-wrap:wrap;gap:14px;margin-top:20px;font-size:.82rem}
    .legal-links a{color:#64748B;text-decoration:none}
    .legal-links a:hover{color:#0F172A;text-decoration:underline}
    .back{margin-top:22px;font-size:.85rem}
  </style>
</head>
<body>
<div class="wrap">
  <div class="brand">
    <span class="mark">IF</span>
    <strong><?= e($appName) ?></strong>
  </div>
  <div class="card">
    <h1><?= e((string)$page['title']) ?></h1>
    <p class="updated">Last updated <?= e('23 December 2026') ?></p>
    <?= $page['body'] ?>
    <div class="legal-links"><?= legal_footer_links() ?></div>
    <p class="back"><a href="<?= e(app_url('login.php')) ?>">← Back to <?= e($appName) ?></a></p>
  </div>
</div>
</body>
</html>
    <?php
}

/** Footer links, for the login, signup, pay and dashboard pages. */
function legal_footer_links(): string
{
    $items = [
        'terms.php'        => 'Terms',
        'privacy.php'      => 'Privacy',
        'refunds.php'      => 'Refunds',
        'cancellation.php' => 'Cancellation',
        'shipping.php'     => 'Shipping',
        'contact.php'      => 'Contact',
    ];
    $out = '';
    foreach ($items as $file => $label) {
        $out .= '<a href="' . e(app_url($file)) . '">' . e($label) . '</a>';
    }
    return $out;
}
