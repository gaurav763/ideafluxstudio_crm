<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
load_service('notification-service');

$user = auth_require();
csrf_require();
$body = read_json_body();
if (($body['action'] ?? '') === 'mark_all_read') {
    NotificationService::markAllRead((int)$user['business_id'], (int)$user['id']);
    json_response(['ok' => true]);
}
json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
