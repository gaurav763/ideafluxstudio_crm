<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('ai-service');
load_service('approval-service');

$user = require_permission('ai.access');
$bizId = (int)$user['business_id'];
$userId = (int)$user['id'];

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'delete_conv') {
        $cid = safe_int($_POST['id'] ?? 0);
        DB::query('DELETE FROM ai_conversations WHERE id = ? AND business_id = ? AND user_id = ?', [$cid, $bizId, $userId]);
        flash('success', 'Conversation deleted.');
        redirect('ai-assistant.php');
    } elseif ($action === 'rename_conv') {
        $cid = safe_int($_POST['id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title !== '') {
            DB::query('UPDATE ai_conversations SET title = ? WHERE id = ? AND business_id = ? AND user_id = ?', [mb_substr($title, 0, 120), $cid, $bizId, $userId]);
        }
        redirect('ai-assistant.php?id=' . $cid);
    }
}

$convId = safe_int($_GET['id'] ?? 0);
$conversations = DB::fetchAll(
    'SELECT id, title, updated_at FROM ai_conversations WHERE business_id = ? AND user_id = ? ORDER BY updated_at DESC LIMIT 40',
    [$bizId, $userId]
);

$initialMessages = [];
if ($convId > 0) {
    $owned = DB::fetchOne('SELECT id FROM ai_conversations WHERE id = ? AND business_id = ? AND user_id = ?', [$convId, $bizId, $userId]);
    if ($owned) {
        $rows = DB::fetchAll('SELECT role, content, payload_json, provider_label, model_label FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC', [$convId]);
        foreach ($rows as $r) {
            $payload = $r['payload_json'] ? json_decode((string)$r['payload_json'], true) : null;
            $prop = (!empty($payload['proposal_id'])) ? ApprovalService::getForDisplay($bizId, (int)$payload['proposal_id']) : null;
            $initialMessages[] = [
                'role'     => $r['role'],
                'content'  => $r['content'],
                'payload'  => $payload,
                'proposal' => $prop,
                'meta'     => $r['role'] === 'assistant' ? trim(($r['provider_label'] ?? 'Local Engine') . ' · ' . ($r['model_label'] ?? '')) : '',
            ];
        }
    } else {
        $convId = 0;
    }
}

$pendingProps = [];
if (is_owner($user)) {
    $pIds = DB::fetchAll("SELECT id FROM ai_action_proposals WHERE business_id = ? AND status = 'pending' AND expires_at > NOW() ORDER BY created_at DESC LIMIT 10", [$bizId]);
    foreach ($pIds as $pRow) {
        $pd = ApprovalService::getForDisplay($bizId, (int)$pRow['id']);
        if ($pd) $pendingProps[] = $pd;
    }
}

$defaultProvider = AiService::getDefaultProvider($bizId);
$providerBadge = $defaultProvider ? ($defaultProvider['display_name'] . ' · ' . $defaultProvider['model_id']) : 'Ideafluxstudio_crm Local Engine (Tool-backed)';

$pageTitle = 'AI Assistant';
$loadCharts = true;
$extraJs = ['assets/js/ai-chat.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header" style="margin-bottom:14px;">
  <div class="page-header-left">
    <h1>AI Assistant</h1>
    <p class="page-subtitle">Permission-controlled digital business manager &middot; Active engine: <strong><?= e($providerBadge) ?></strong></p>
  </div>
  <div class="page-actions">
    <a href="ai-assistant.php" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> New Chat</a>
    <?php if (can('settings.ai', $user)): ?>
      <a href="settings.php?tab=ai" class="btn btn-outline btn-sm"><?= icon('plug', 15) ?> AI Settings</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($pendingProps): ?>
  <div class="alert alert-warning mb-3" style="flex-direction:column;align-items:stretch;">
    <strong><?= count($pendingProps) ?> Pending AI Action Proposal(s) Awaiting Your Owner Approval</strong>
    <div class="flex flex-col gap-2 mt-2">
      <?php foreach ($pendingProps as $pp): ?>
        <div class="flex items-center justify-between flex-wrap gap-2" style="background:var(--bg-card);padding:8px 12px;border-radius:6px;border:1px solid var(--border);">
          <div><strong><?= e($pp['title']) ?></strong> <span class="text-xs text-muted">by <?= e($pp['requester_name']) ?> &middot; Risk: <?= e($pp['risk_level']) ?></span></div>
          <div class="flex gap-2">
            <?php if ($pp['conversation_id']): ?>
              <a href="?id=<?= (int)$pp['conversation_id'] ?>" class="btn btn-sm btn-primary">Review in Chat</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<div class="ai-workspace">
  <aside class="ai-sidebar">
    <div class="card-header" style="padding:11px 12px;">
      <span class="text-sm font-semibold">Conversations</span>
      <a href="ai-assistant.php" class="icon-btn icon-btn-sm" title="New conversation"><?= icon('plus', 15) ?></a>
    </div>
    <div class="ai-conv-list">
      <?php if (!$conversations): ?>
        <div class="text-xs text-muted text-center" style="padding:18px 8px;">No history yet. Start a conversation!</div>
      <?php else: foreach ($conversations as $c): ?>
        <div class="ai-conv-item<?= $convId === (int)$c['id'] ? ' active' : '' ?>">
          <a href="?id=<?= (int)$c['id'] ?>" class="truncate" style="flex:1;color:inherit;text-decoration:none;"><?= e($c['title']) ?></a>
          <form method="post" style="margin:0;" data-confirm="Delete this conversation?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_conv">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button type="submit" class="icon-btn icon-btn-sm text-muted" style="width:24px;height:24px;" title="Delete"><?= icon('trash', 13) ?></button>
          </form>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </aside>

  <section class="ai-main">
    <div class="ai-messages" id="aiMessages">
      <?php if (!$initialMessages): ?>
        <div class="empty-state" id="aiEmptyState" style="margin:auto;">
          <div class="empty-state-icon" style="background:var(--primary-soft);color:var(--primary-dark);"><?= icon('sparkles', 24) ?></div>
          <h3>Ask your Digital Business Manager</h3>
          <p>Search authorized records, calculate verified metrics, render Chart.js visualizations, or prepare Owner-approved action proposals.</p>
          <div class="ai-suggestions">
            <button type="button" class="ai-chip">How much did we sell today?</button>
            <button type="button" class="ai-chip">Show sales for each day this month.</button>
            <button type="button" class="ai-chip">Which customers have overdue payments?</button>
            <button type="button" class="ai-chip">Show expenses by category.</button>
            <button type="button" class="ai-chip">Which products generated the highest sales?</button>
            <button type="button" class="ai-chip">Compare this month with last month.</button>
            <button type="button" class="ai-chip">List quotations awaiting response.</button>
            <button type="button" class="ai-chip">Create task: Follow up with overdue accounts</button>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div class="ai-composer">
      <form id="aiForm" class="ai-composer-row">
        <input type="text" id="aiInput" class="form-control" placeholder="Ask about sales, overdue invoices, expenses, top products, or propose an action..." autocomplete="off" required>
        <button type="button" class="btn btn-outline" id="aiStopBtn" hidden><?= icon('player-stop', 16) ?> Stop</button>
        <button type="submit" class="btn btn-primary" id="aiSendBtn"><?= icon('send', 16) ?> Send</button>
      </form>
      <div class="text-xs text-muted mt-2">
        Read queries use trusted backend tools scoped to your role. Mutations always require explicit Owner approval.
        <?= $defaultProvider ? ' External provider requests transmit only minimized relevant context.' : ' Running in private Local Tool Engine mode (no data leaves this server).' ?>
      </div>
    </div>
  </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  YBTAiChat({
    conversationId: <?= (int)$convId ?>,
    isOwner: <?= is_owner($user) ? 'true' : 'false' ?>,
    initialMessages: <?= json_encode($initialMessages, JSON_UNESCAPED_UNICODE) ?>
  });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
