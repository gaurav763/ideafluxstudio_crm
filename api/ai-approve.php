<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
load_service('approval-service');

$user = require_owner();
csrf_require();
$body = read_json_body();
$proposalId = safe_int($body['proposal_id'] ?? 0);
$decision = (string)($body['decision'] ?? '');
$note = (string)($body['note'] ?? '');

$res = ApprovalService::decide($user, $proposalId, $decision, $note);
json_response($res, $res['ok'] ? 200 : 400);
