<?php
/**
 * Ideafluxstudio_crm — Environment Configuration
 * Version: 2.0.0
 *
 * Production secrets should be supplied via server environment variables
 * or kept outside the public web root.
 */

declare(strict_types=1);

$isVercel = getenv('VERCEL') === '1' || getenv('VERCEL_ENV') !== false;
$vercelUrl = getenv('VERCEL_URL') ?: '';
$defaultUrl = $vercelUrl !== '' ? ('https://' . $vercelUrl) : 'http://localhost/ideafluxstudio_crm';
$defaultBasePath = $isVercel ? '/' : '/ideafluxstudio_crm';
$storageRoot = $isVercel ? (sys_get_temp_dir() . '/ideafluxstudio_storage') : (dirname(__DIR__) . '/storage');

return [
    'app' => [
        'name'      => 'Ideafluxstudio_crm',
        'short'     => 'IF',
        'version'   => '2.0.0',
        'env'       => getenv('YBT_ENV') ?: ($isVercel ? 'production' : 'development'),
        'debug'     => (getenv('YBT_DEBUG') ?: '0') === '1',
        'url'       => getenv('YBT_URL') ?: $defaultUrl,
        'base_path' => (getenv('YBT_BASE_PATH') !== false && getenv('YBT_BASE_PATH') !== '') ? getenv('YBT_BASE_PATH') : $defaultBasePath,
        'timezone'  => getenv('YBT_TIMEZONE') ?: 'Asia/Kolkata',
        'is_vercel' => $isVercel,
    ],
    'db' => [
        'host'    => getenv('YBT_DB_HOST') ?: '127.0.0.1',
        'port'    => (int)(getenv('YBT_DB_PORT') ?: 3306),
        'name'    => getenv('YBT_DB_NAME') ?: 'ybt_management',
        'user'    => getenv('YBT_DB_USER') ?: 'root',
        'pass'    => getenv('YBT_DB_PASS') !== false ? getenv('YBT_DB_PASS') : '',
        'charset' => 'utf8mb4',
        'ssl'     => (getenv('YBT_DB_SSL') ?: '0') === '1',
    ],
    'session' => [
        'name'     => 'YBTMGMT_SESSID',
        'lifetime' => 86400,      // 24 hours max
        'idle'     => 7200,       // 2 hours idle timeout
        'samesite' => 'Lax',
    ],
    'security' => [
        'max_login_attempts' => 5,
        'lockout_minutes'    => 15,
        'reset_token_ttl'    => 3600,
        'approval_token_ttl' => 86400,
        'key_file'           => $storageRoot . '/.app.key',
    ],
    'storage' => [
        'root'      => $storageRoot,
        'invoices'  => $storageRoot . '/invoices',
        'uploads'   => $storageRoot . '/uploads',
        'exports'   => $storageRoot . '/exports',
        'backups'   => $storageRoot . '/backups',
        'logs'      => $storageRoot . '/logs',
        'ai_cache'  => $storageRoot . '/ai-cache',
        'temp'      => $storageRoot . '/temp',
        'max_upload_bytes' => 5 * 1024 * 1024, // 5 MB
    ],
];
