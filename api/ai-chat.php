<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
load_service('ai-service');
load_service('approval-service');

$user = require_permission('ai.access');
csrf_require();
$body = read_json_body();

$bizId = (int)$user['business_id'];
$userId = (int)$user['id'];
$convId = safe_int($body['conversation_id'] ?? 0);
$prompt = trim((string)($body['message'] ?? ''));

if ($prompt === '') {
    json_response(['ok' => false, 'error' => 'Please enter a message.'], 400);
}

if ($convId <= 0) {
    $title = mb_substr($prompt, 0, 52);
    $convId = DB::insert(
        'INSERT INTO ai_conversations (business_id, user_id, title) VALUES (?, ?, ?)',
        [$bizId, $userId, $title]
    );
} else {
    $conv = DB::fetchOne('SELECT id FROM ai_conversations WHERE id = ? AND business_id = ? AND user_id = ?', [$convId, $bizId, $userId]);
    if (!$conv) {
        json_response(['ok' => false, 'error' => 'Conversation not found.'], 404);
    }
}

DB::insert(
    'INSERT INTO ai_messages (conversation_id, business_id, role, content) VALUES (?, ?, "user", ?)',
    [$convId, $bizId, $prompt]
);

$res = AiService::handleMessage($user, $convId, $prompt);
if (!$res['ok']) {
    json_response(['ok' => false, 'error' => $res['error'], 'conversation_id' => $convId], 400);
}

$payload = $res['payload'] ?? [];
DB::insert(
    'INSERT INTO ai_messages (conversation_id, business_id, role, content, payload_json, provider_label, model_label)
     VALUES (?, ?, "assistant", ?, ?, ?, ?)',
    [$convId, $bizId, $res['content'], $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null, $res['provider_label'], $res['model_label']]
);
DB::query('UPDATE ai_conversations SET updated_at = NOW() WHERE id = ?', [$convId]);

$proposal = null;
if (!empty($payload['proposal_id'])) {
    $proposal = ApprovalService::getForDisplay($bizId, (int)$payload['proposal_id']);
}

json_response([
    'ok'              => true,
    'conversation_id' => $convId,
    'content'         => $res['content'],
    'payload'         => $payload,
    'proposal'        => $proposal,
    'provider_label'  => $res['provider_label'],
    'model_label'     => $res['model_label'],
]);
