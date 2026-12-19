<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
load_service('ai-service');

$user = require_permission('settings.ai');
csrf_require();
$body = read_json_body();
$id = safe_int($body['id'] ?? 0);
$prov = DB::fetchOne('SELECT * FROM ai_provider_configs WHERE id = ? AND business_id = ?', [$id, (int)$user['business_id']]);
if (!$prov) {
    json_response(['ok' => false, 'error' => 'Provider configuration not found.'], 404);
}
$res = AiService::testConnection($prov);
json_response($res, $res['ok'] ? 200 : 400);
