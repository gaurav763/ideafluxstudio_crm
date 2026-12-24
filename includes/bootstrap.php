<?php
/**
 * Application bootstrap — loaded at the top of every PHP page and API endpoint.
 */

declare(strict_types=1);

define('YBT_ROOT', dirname(__DIR__));
define('YBT_BOOTED', true);

$APP_CONFIG = require YBT_ROOT . '/config/config.php';
$APP_DEFAULTS = require YBT_ROOT . '/config/defaults.php';

date_default_timezone_set((string)($APP_CONFIG['app']['timezone'] ?? 'Asia/Kolkata'));

if (!empty($APP_CONFIG['app']['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require_once YBT_ROOT . '/includes/functions.php';
require_once YBT_ROOT . '/includes/db.php';
require_once YBT_ROOT . '/includes/crypto.php';
require_once YBT_ROOT . '/includes/csrf.php';
require_once YBT_ROOT . '/includes/flash.php';
require_once YBT_ROOT . '/includes/formatting.php';
require_once YBT_ROOT . '/includes/validation.php';
require_once YBT_ROOT . '/includes/activity-log.php';
require_once YBT_ROOT . '/includes/icons.php';
require_once YBT_ROOT . '/includes/auth.php';
require_once YBT_ROOT . '/includes/permissions.php';
require_once YBT_ROOT . '/includes/billing.php';
require_once YBT_ROOT . '/includes/razorpay.php';
require_once YBT_ROOT . '/includes/legal.php';
require_once YBT_ROOT . '/includes/google.php';

// Safe global exception handler (no raw stack traces in production UI)
set_exception_handler(static function (Throwable $ex): void {
    app_log('error', $ex->getMessage(), ['file' => $ex->getFile(), 'line' => $ex->getLine()]);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (is_api_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => !empty(app_config('app.debug')) ? $ex->getMessage() : 'An unexpected error occurred. Please try again.',
        ]);
        exit;
    }
    $msg = !empty(app_config('app.debug')) ? e($ex->getMessage()) : 'An unexpected error occurred while processing your request.';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Error — Ideafluxstudio_crm</title><style>body{font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F172A;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px}.box{max-width:480px;background:#fff;border:1px solid #E2E8F0;border-radius:8px;padding:32px;text-align:center}a{display:inline-block;margin-top:16px;padding:9px 16px;background:#0EA5E9;color:#fff;border-radius:6px;text-decoration:none;font-size:14px}</style></head><body><div class="box"><h2 style="margin:0 0 8px;">Something went wrong</h2><p style="color:#64748B;font-size:14px;margin:0;">' . $msg . '</p><a href="' . e(app_url('dashboard.php')) . '">Return to Dashboard</a></div></body></html>';
    exit;
});

// Ensure writable storage directories exist (especially on serverless /tmp)
foreach (['root', 'invoices', 'uploads', 'exports', 'backups', 'logs', 'ai_cache', 'temp'] as $sKey) {
    $sDir = (string)app_config('storage.' . $sKey, '');
    if ($sDir !== '' && !is_dir($sDir)) {
        @mkdir($sDir, 0750, true);
    }
}

// Secure session initialization (use DB-backed sessions on Vercel serverless for persistence across instances)
if (session_status() === PHP_SESSION_NONE) {
    $sessName = (string)app_config('session.name', 'YBTMGMT_SESSID');
    session_name($sessName);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => app_config('app.base_path', '/') ?: '/',
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => (string)app_config('session.samesite', 'Lax'),
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    if (!empty(app_config('app.is_vercel'))) {
        try {
            $pdo = DB::conn();
            $pdo->exec('CREATE TABLE IF NOT EXISTS `php_sessions` (`id` VARCHAR(128) NOT NULL PRIMARY KEY, `data` MEDIUMTEXT NOT NULL, `updated_at` INT UNSIGNED NOT NULL, KEY `idx_ps_upd` (`updated_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            session_set_save_handler(
                static fn(string $path, string $name): bool => true,
                static fn(): bool => true,
                static function (string $id) use ($pdo): string {
                    $st = $pdo->prepare('SELECT `data` FROM `php_sessions` WHERE `id` = ?');
                    $st->execute([$id]);
                    $val = $st->fetchColumn();
                    return is_string($val) ? $val : '';
                },
                static function (string $id, string $data) use ($pdo): bool {
                    $st = $pdo->prepare('INSERT INTO `php_sessions` (`id`, `data`, `updated_at`) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `updated_at` = VALUES(`updated_at`)');
                    return $st->execute([$id, $data, time()]);
                },
                static function (string $id) use ($pdo): bool {
                    $st = $pdo->prepare('DELETE FROM `php_sessions` WHERE `id` = ?');
                    return $st->execute([$id]);
                },
                static function (int $maxLife) use ($pdo): int|false {
                    $st = $pdo->prepare('DELETE FROM `php_sessions` WHERE `updated_at` < ?');
                    $st->execute([time() - $maxLife]);
                    return $st->rowCount();
                }
            );
        } catch (Throwable $e) {
            app_log('warning', 'DB session handler unavailable, falling back to /tmp: ' . $e->getMessage());
            @session_save_path(sys_get_temp_dir());
        }
    }
    session_start();
}

auth_try_remember_cookie();

// Apply business regional timezone if logged in
$bootUser = current_user();
if ($bootUser) {
    $tz = (string)get_setting((int)$bootUser['business_id'], 'regional', 'timezone', 'Asia/Kolkata');
    if ($tz && in_array($tz, DateTimeZone::listIdentifiers(), true)) {
        date_default_timezone_set($tz);
    }
}

// Helper to load a service cleanly
function load_service(string $name): void
{
    $path = YBT_ROOT . '/services/' . $name . '.php';
    if (is_file($path)) {
        require_once $path;
    }
}
