<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = auth_require();
csrf_require();
$body = read_json_body();
$key = (string)($body['key'] ?? '');
$val = $body['value'] ?? '';

$allowed = ['theme_mode', 'sidebar_compact', 'reduced_motion', 'default_period'];
if (!in_array($key, $allowed, true)) {
    json_response(['ok' => false, 'error' => 'Unsupported preference key.'], 400);
}
if ($key === 'theme_mode' && !in_array((string)$val, ['light', 'dark', 'system'], true)) {
    $val = 'light';
}
set_user_pref((int)$user['id'], $key, $val);
json_response(['ok' => true]);
