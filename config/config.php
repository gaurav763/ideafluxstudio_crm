<?php
/**
 * Ideafluxstudio_crm — Environment Configuration
 * Version: 2.0.0
 *
 * Production secrets should be supplied via server environment variables
 * or kept outside the public web root.
 */

declare(strict_types=1);

return [
    'app' => [
        'name'      => 'Ideafluxstudio_crm',
        'short'     => 'IF',
        'version'   => '2.0.0',
        'env'       => getenv('YBT_ENV') ?: 'development',
        'debug'     => (getenv('YBT_DEBUG') ?: '0') === '1',
        'url'       => getenv('YBT_URL') ?: 'http://localhost/ideafluxstudio_crm',
        'base_path' => getenv('YBT_BASE_PATH') ?: '/ideafluxstudio_crm',
        'timezone'  => getenv('YBT_TIMEZONE') ?: 'Asia/Kolkata',
    ],
    'db' => [
        'host'    => getenv('YBT_DB_HOST') ?: '127.0.0.1',
        'port'    => (int)(getenv('YBT_DB_PORT') ?: 3306),
        'name'    => getenv('YBT_DB_NAME') ?: 'ybt_management',
        'user'    => getenv('YBT_DB_USER') ?: 'root',
        'pass'    => getenv('YBT_DB_PASS') !== false ? getenv('YBT_DB_PASS') : '',
        'charset' => 'utf8mb4',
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
        'key_file'           => dirname(__DIR__) . '/storage/.app.key',
    ],
    'storage' => [
        'root'      => dirname(__DIR__) . '/storage',
        'invoices'  => dirname(__DIR__) . '/storage/invoices',
        'uploads'   => dirname(__DIR__) . '/storage/uploads',
        'exports'   => dirname(__DIR__) . '/storage/exports',
        'backups'   => dirname(__DIR__) . '/storage/backups',
        'logs'      => dirname(__DIR__) . '/storage/logs',
        'ai_cache'  => dirname(__DIR__) . '/storage/ai-cache',
        'temp'      => dirname(__DIR__) . '/storage/temp',
        'max_upload_bytes' => 5 * 1024 * 1024, // 5 MB
    ],
];
