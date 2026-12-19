<?php
/**
 * Shared utility functions.
 */

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_config(?string $key = null, mixed $default = null): mixed
{
    global $APP_CONFIG;
    if ($key === null) {
        return $APP_CONFIG;
    }
    $parts = explode('.', $key);
    $val = $APP_CONFIG;
    foreach ($parts as $p) {
        if (!is_array($val) || !array_key_exists($p, $val)) {
            return $default;
        }
        $val = $val[$p];
    }
    return $val;
}

function app_defaults(?string $key = null, mixed $default = null): mixed
{
    global $APP_DEFAULTS;
    if ($key === null) {
        return $APP_DEFAULTS;
    }
    $parts = explode('.', $key);
    $val = $APP_DEFAULTS;
    foreach ($parts as $p) {
        if (!is_array($val) || !array_key_exists($p, $val)) {
            return $default;
        }
        $val = $val[$p];
    }
    return $val;
}

function app_url(string $path = ''): string
{
    $base = rtrim((string)app_config('app.base_path', ''), '/');
    $clean = ltrim($path, '/');
    return $base . ($clean === '' ? '/' : '/' . $clean);
}

function redirect(string $url): never
{
    if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://') && !str_starts_with($url, '/')) {
        $url = app_url($url);
    }
    header('Location: ' . $url);
    exit;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_api_request(): bool
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return str_contains($uri, '/api/') || str_contains($accept, 'application/json') || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function app_log(string $level, string $message, array $context = []): void
{
    $dir = (string)app_config('storage.logs');
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $file = $dir . '/app-' . date('Y-m-d') . '.log';
    $line = sprintf(
        "[%s] [%s] %s%s\n",
        date('Y-m-d H:i:s'),
        strtoupper($level),
        $message,
        $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) : ''
    );
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    if (!empty(app_config('app.is_vercel'))) {
        @error_log(trim($line));
    }
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

function get_setting(int $businessId, string $category, string $key, mixed $default = null): mixed
{
    static $cache = [];
    if (!isset($cache[$businessId])) {
        $rows = DB::fetchAll('SELECT category, setting_key, setting_value FROM business_settings WHERE business_id = ?', [$businessId]);
        $cache[$businessId] = [];
        foreach ($rows as $r) {
            $val = $r['setting_value'];
            $decoded = is_string($val) ? json_decode($val, true) : null;
            $cache[$businessId][$r['category']][$r['setting_key']] = (json_last_error() === JSON_ERROR_NONE && is_string($val) && (str_starts_with(trim($val), '{') || str_starts_with(trim($val), '['))) ? $decoded : $val;
        }
    }
    return $cache[$businessId][$category][$key] ?? $default;
}

function set_setting(int $businessId, string $category, string $key, mixed $value, ?int $userId = null): void
{
    $encoded = is_array($value) || is_object($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string)$value;
    DB::query(
        'INSERT INTO business_settings (business_id, category, setting_key, setting_value, updated_by)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)',
        [$businessId, $category, $key, $encoded, $userId]
    );
}

function get_business_settings_group(int $businessId, string $category, array $defaults = []): array
{
    $rows = DB::fetchAll(
        'SELECT setting_key, setting_value FROM business_settings WHERE business_id = ? AND category = ?',
        [$businessId, $category]
    );
    $result = $defaults;
    foreach ($rows as $r) {
        $val = $r['setting_value'];
        if (is_string($val) && (str_starts_with(trim($val), '{') || str_starts_with(trim($val), '['))) {
            $decoded = json_decode($val, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $result[$r['setting_key']] = $decoded;
                continue;
            }
        }
        $result[$r['setting_key']] = $val;
    }
    return $result;
}

function get_user_pref(int $userId, string $key, mixed $default = null): mixed
{
    $val = DB::fetchValue('SELECT pref_value FROM user_preferences WHERE user_id = ? AND pref_key = ?', [$userId, $key], null);
    if ($val === null) {
        return $default;
    }
    if (is_string($val) && (str_starts_with(trim($val), '{') || str_starts_with(trim($val), '['))) {
        $decoded = json_decode($val, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }
    }
    return $val;
}

function set_user_pref(int $userId, string $key, mixed $value): void
{
    $encoded = is_array($value) || is_object($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string)$value;
    DB::query(
        'INSERT INTO user_preferences (user_id, pref_key, pref_value)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE pref_value = VALUES(pref_value)',
        [$userId, $key, $encoded]
    );
}

function current_page(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php');
}

function safe_int(mixed $v, int $default = 0): int
{
    return is_numeric($v) ? (int)$v : $default;
}

function safe_float(mixed $v, float $default = 0.0): float
{
    return is_numeric($v) ? (float)$v : $default;
}

function active_nav(string|array $pages): string
{
    $cur = current_page();
    $list = is_array($pages) ? $pages : [$pages];
    return in_array($cur, $list, true) ? ' active' : '';
}

function validate_safe_external_url(string $url): array
{
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return ['ok' => false, 'error' => 'Invalid URL format.'];
    }
    $scheme = strtolower($parts['scheme']);
    if (!in_array($scheme, ['https', 'http'], true)) {
        return ['ok' => false, 'error' => 'Only HTTP/HTTPS URLs are permitted.'];
    }
    $host = strtolower($parts['host']);
    if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0', 'metadata.google.internal'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
        return ['ok' => false, 'error' => 'Internal or local network endpoints are blocked for security.'];
    }
    $ip = gethostbyname($host);
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return ['ok' => false, 'error' => 'Private or reserved IP targets are blocked for security.'];
        }
    }
    return ['ok' => true, 'url' => $url];
}

function next_document_number(int $businessId, string $type): string
{
    $defaults = app_defaults('invoice');
    $settings = get_business_settings_group($businessId, 'invoice', $defaults);
    $prefixKey = match ($type) {
        'quotation' => 'quotation_prefix',
        'payment'   => 'payment_prefix',
        default     => 'prefix',
    };
    $seqKey = match ($type) {
        'quotation' => 'next_quote_no',
        'payment'   => 'next_payment_no',
        default     => 'next_invoice_no',
    };
    $prefix = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', (string)($settings[$prefixKey] ?? 'DOC')) ?: 'DOC');
    $seq = max(1, (int)($settings[$seqKey] ?? 1));
    $table = match ($type) {
        'quotation' => 'quotations',
        'payment'   => 'payments',
        default     => 'invoices',
    };
    $col = match ($type) {
        'quotation' => 'quotation_number',
        'payment'   => 'payment_number',
        default     => 'invoice_number',
    };
    $year = date('y');
    $month = date('m');
    do {
        $candidate = sprintf('%s-%s%s-%04d', $prefix, $year, $month, $seq);
        $exists = (int)DB::fetchValue("SELECT COUNT(*) FROM {$table} WHERE business_id = ? AND {$col} = ?", [$businessId, $candidate], 0);
        $seq++;
    } while ($exists > 0);
    set_setting($businessId, 'invoice', $seqKey, $seq);
    return $candidate;
}

function status_badge_class(string $status): string
{
    return match (strtolower($status)) {
        'paid', 'accepted', 'completed', 'won', 'active', 'recorded', 'executed', 'ok', 'converted' => 'badge-success',
        'partial', 'partially paid', 'sent', 'in_progress', 'pending', 'proposal', 'negotiation', 'approved' => 'badge-warning',
        'overdue', 'void', 'cancelled', 'rejected', 'lost', 'reversed', 'failed', 'error', 'inactive', 'expired', 'denied' => 'badge-danger',
        'issued', 'new', 'contacted', 'qualified' => 'badge-info',
        default => 'badge-neutral',
    };
}

function sanitize_filename(string $name): string
{
    $name = basename($name);
    $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'file';
    return ltrim($name, '.');
}

function resolve_safe_storage_path(string $baseDir, string $relative): ?string
{
    $baseReal = realpath($baseDir);
    if ($baseReal === false) {
        return null;
    }
    $clean = str_replace(['\\', "\0"], ['/', ''], $relative);
    if (str_contains($clean, '..')) {
        return null;
    }
    $full = $baseReal . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $clean), DIRECTORY_SEPARATOR);
    $real = realpath($full);
    if ($real === false) {
        return null;
    }
    if (!str_starts_with(strtolower($real), strtolower($baseReal . DIRECTORY_SEPARATOR))) {
        return null;
    }
    return $real;
}

function generate_pagination(int $total, int $page, int $perPage, array $queryOverrides = []): array
{
    $perPage = max(1, min(100, $perPage));
    $pages = max(1, (int)ceil($total / $perPage));
    $page = max(1, min($pages, $page));
    $offset = ($page - 1) * $perPage;
    return [
        'total'    => $total,
        'page'     => $page,
        'per_page' => $perPage,
        'pages'    => $pages,
        'offset'   => $offset,
        'from'     => $total > 0 ? $offset + 1 : 0,
        'to'       => min($total, $offset + $perPage),
        'query'    => $queryOverrides,
    ];
}

function render_pagination(array $pg): string
{
    if ($pg['pages'] <= 1 && $pg['total'] <= $pg['per_page']) {
        return $pg['total'] > 0 ? '<div class="pagination-bar"><span class="text-muted text-sm">Showing ' . $pg['from'] . '–' . $pg['to'] . ' of ' . $pg['total'] . ' records</span></div>' : '';
    }
    $params = array_merge($_GET, $pg['query']);
    $buildUrl = static function (int $p) use ($params): string {
        $params['page'] = $p;
        return '?' . http_build_query($params);
    };
    $html = '<div class="pagination-bar">';
    $html .= '<span class="text-muted text-sm">Showing ' . $pg['from'] . '–' . $pg['to'] . ' of ' . $pg['total'] . '</span>';
    $html .= '<div class="pagination-links">';
    if ($pg['page'] > 1) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e($buildUrl($pg['page'] - 1)) . '">Prev</a>';
    }
    $start = max(1, $pg['page'] - 2);
    $end = min($pg['pages'], $pg['page'] + 2);
    for ($i = $start; $i <= $end; $i++) {
        $cls = $i === $pg['page'] ? 'btn btn-sm btn-primary' : 'btn btn-sm btn-outline';
        $html .= '<a class="' . $cls . '" href="' . e($buildUrl($i)) . '">' . $i . '</a>';
    }
    if ($pg['page'] < $pg['pages']) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e($buildUrl($pg['page'] + 1)) . '">Next</a>';
    }
    $html .= '</div></div>';
    return $html;
}
