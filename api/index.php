<?php
/**
 * Vercel Serverless Front Controller — Ideafluxstudio_crm
 *
 * Routes all PHP pages and /api/*.php endpoints safely via explicit allowlists.
 * Blocks direct HTTP access to config/, includes/, services/, database/, docs/, storage/, and dotfiles.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$uriPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$uriPath = str_replace("\0", '', $uriPath);

// Security headers (mirrors .htaccess for Vercel)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

// Block path traversal and protected internal directories / sensitive extensions
if (
    str_contains($uriPath, '..') ||
    preg_match('#^/(config|includes|services|database|docs|storage)(/|$)#i', $uriPath) ||
    preg_match('#/\.(?!well-known)#', $uriPath) ||
    preg_match('#\.(sql|md|log|key|ybtbackup|env|ini|htaccess)$#i', $uriPath)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

// Allowlisted /api/*.php endpoints
$apiRoutes = [
    '/api/global-search.php'    => 'api/global-search.php',
    '/api/preferences.php'      => 'api/preferences.php',
    '/api/notifications.php'    => 'api/notifications.php',
    '/api/lead-stage.php'       => 'api/lead-stage.php',
    '/api/ai-chat.php'          => 'api/ai-chat.php',
    '/api/ai-approve.php'       => 'api/ai-approve.php',
    '/api/ai-test-provider.php' => 'api/ai-test-provider.php',
];

if (isset($apiRoutes[$uriPath])) {
    $_SERVER['SCRIPT_NAME'] = $uriPath;
    chdir($root);
    require $root . '/' . $apiRoutes[$uriPath];
    exit;
}

// Allowlisted root PHP pages
$pageRoutes = [
    '/'                    => 'index.php',
    '/index.php'           => 'index.php',
    '/login.php'           => 'login.php',
    '/logout.php'          => 'logout.php',
    '/forgot-password.php' => 'forgot-password.php',
    '/reset-password.php'  => 'reset-password.php',
    '/signup.php'          => 'signup.php',
    '/pitch.php'           => 'pitch.php',
    '/dashboard.php'       => 'dashboard.php',
    '/customers.php'       => 'customers.php',
    '/customer-view.php'   => 'customer-view.php',
    '/leads.php'           => 'leads.php',
    '/products.php'        => 'products.php',
    '/tasks.php'           => 'tasks.php',
    '/quotations.php'      => 'quotations.php',
    '/quotation-create.php'=> 'quotation-create.php',
    '/quotation-view.php'  => 'quotation-view.php',
    '/invoices.php'        => 'invoices.php',
    '/invoice-create.php'  => 'invoice-create.php',
    '/invoice-view.php'    => 'invoice-view.php',
    '/payments.php'        => 'payments.php',
    '/expenses.php'        => 'expenses.php',
    '/reports.php'         => 'reports.php',
    '/ai-assistant.php'    => 'ai-assistant.php',
    '/managers.php'        => 'managers.php',
    '/profile.php'         => 'profile.php',
    '/settings.php'        => 'settings.php',
    '/download.php'        => 'download.php',
    '/admin.php'           => 'admin.php',
    '/admin-console.php'   => 'admin-console.php',
    '/pay.php'             => 'pay.php',
    '/pending.php'         => 'pending.php',
    '/razorpay-webhook.php' => 'razorpay-webhook.php',
    '/google-auth.php'      => 'google-auth.php',
    '/export.php'           => 'export.php',
    '/backup-cron.php'      => 'backup-cron.php',
    '/terms.php' => 'legal.php',
    '/privacy.php' => 'legal.php',
    '/refunds.php' => 'legal.php',
    '/cancellation.php' => 'legal.php',
    '/shipping.php' => 'legal.php',
    '/contact.php' => 'legal.php',
];

if (isset($pageRoutes[$uriPath])) {
    $targetFile = $pageRoutes[$uriPath];
    $_SERVER['SCRIPT_NAME'] = '/' . $targetFile;
    chdir($root);
    require $root . '/' . $targetFile;
    exit;
}

// Friendly fallback for clean routes without .php (e.g., /login -> /login.php)
$withPhp = rtrim($uriPath, '/') . '.php';
if (isset($pageRoutes[$withPhp])) {
    $targetFile = $pageRoutes[$withPhp];
    $_SERVER['SCRIPT_NAME'] = '/' . $targetFile;
    chdir($root);
    require $root . '/' . $targetFile;
    exit;
}

http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>404 — Ideafluxstudio_crm</title><style>body{font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F172A;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px}.box{max-width:440px;background:#fff;border:1px solid #E2E8F0;border-radius:8px;padding:32px;text-align:center}a{display:inline-block;margin-top:16px;padding:9px 16px;background:#0EA5E9;color:#fff;border-radius:6px;text-decoration:none;font-size:14px}</style></head><body><div class="box"><h1 style="margin:0 0 8px;">Page Not Found</h1><p style="color:#64748B;font-size:14px;margin:0;">The requested page does not exist.</p><a href="/">Go to Login</a></div></body></html>';
