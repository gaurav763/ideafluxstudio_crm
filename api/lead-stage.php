<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_permission('leads.stage');
csrf_require();
$body = read_json_body();
$id = safe_int($body['id'] ?? 0);
$stage = (string)($body['stage'] ?? '');

$stages = get_setting((int)$user['business_id'], 'pipeline', 'stages', app_defaults('pipeline_stages'));
$valid = array_column(is_array($stages) ? $stages : app_defaults('pipeline_stages'), 'key');
if ($id <= 0 || !in_array($stage, $valid, true)) {
    json_response(['ok' => false, 'error' => 'Invalid lead or stage.'], 400);
}

$status = $stage === 'won' ? 'won' : ($stage === 'lost' ? 'lost' : 'open');
DB::query('UPDATE leads SET stage = ?, status = ? WHERE id = ? AND business_id = ?', [$stage, $status, $id, (int)$user['business_id']]);
log_activity((int)$user['business_id'], (int)$user['id'], 'lead.stage_changed', "Moved lead #{$id} to {$stage}", 'lead', $id);
json_response(['ok' => true]);
