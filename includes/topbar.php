<?php
/**
 * Top bar: menu toggle, global search, quick create, notifications, theme toggle, user menu.
 */

declare(strict_types=1);

$unreadNotifs = (int)DB::fetchValue(
    'SELECT COUNT(*) FROM notifications WHERE business_id = ? AND (user_id IS NULL OR user_id = ?) AND is_read = 0',
    [(int)$layoutUser['business_id'], (int)$layoutUser['id']],
    0
);
$recentNotifs = DB::fetchAll(
    'SELECT id, type, title, message, link_url, is_read, created_at
     FROM notifications
     WHERE business_id = ? AND (user_id IS NULL OR user_id = ?)
     ORDER BY created_at DESC LIMIT 8',
    [(int)$layoutUser['business_id'], (int)$layoutUser['id']]
);
$initials = '';
foreach (explode(' ', trim((string)$layoutUser['full_name'])) as $part) {
    if ($part !== '') {
        $initials .= strtoupper($part[0]);
    }
    if (strlen($initials) >= 2) break;
}
if ($initials === '') $initials = 'U';
?>
<header class="topbar">
  <div class="topbar-left">
    <button type="button" class="icon-btn mobile-menu-btn" id="mobileMenuBtn" aria-label="Open menu">
      <?= icon('menu-2', 20) ?>
    </button>
    <div class="global-search-wrap" id="globalSearchWrap">
      <span class="search-icon"><?= icon('search', 16) ?></span>
      <input type="search" id="globalSearchInput" class="global-search-input" placeholder="Search customers, invoices, leads, products..." autocomplete="off" aria-label="Global search">
      <div class="search-results-dropdown" id="globalSearchResults" hidden></div>
    </div>
  </div>

  <div class="topbar-right">
    <span class="topbar-biz-pill" title="Current business">
      <?= icon('building', 14) ?>
      <span><?= e($layoutUser['business_name']) ?></span>
    </span>

    <div class="dropdown">
      <button type="button" class="btn btn-primary btn-sm dropdown-trigger" aria-haspopup="true" aria-expanded="false">
        <?= icon('plus', 15) ?>
        <span class="hide-sm">Quick Create</span>
      </button>
      <div class="dropdown-menu dropdown-right">
        <?php if (can('invoices.create', $layoutUser)): ?>
          <a href="<?= e(app_url('invoice-create.php')) ?>" class="dropdown-item"><?= icon('receipt', 16) ?> New Invoice</a>
        <?php endif; ?>
        <?php if (can('quotations.create', $layoutUser)): ?>
          <a href="<?= e(app_url('quotation-create.php')) ?>" class="dropdown-item"><?= icon('file-description', 16) ?> New Quotation</a>
        <?php endif; ?>
        <?php if (can('customers.create', $layoutUser)): ?>
          <a href="<?= e(app_url('customers.php?action=new')) ?>" class="dropdown-item"><?= icon('user-plus', 16) ?> New Customer</a>
        <?php endif; ?>
        <?php if (can('leads.create', $layoutUser)): ?>
          <a href="<?= e(app_url('leads.php?action=new')) ?>" class="dropdown-item"><?= icon('target-arrow', 16) ?> New Lead</a>
        <?php endif; ?>
        <?php if (can('payments.record', $layoutUser)): ?>
          <a href="<?= e(app_url('payments.php?action=new')) ?>" class="dropdown-item"><?= icon('credit-card', 16) ?> Record Payment</a>
        <?php endif; ?>
        <?php if (can('expenses.create', $layoutUser)): ?>
          <a href="<?= e(app_url('expenses.php?action=new')) ?>" class="dropdown-item"><?= icon('wallet', 16) ?> Add Expense</a>
        <?php endif; ?>
        <?php if (can('tasks.create', $layoutUser)): ?>
          <a href="<?= e(app_url('tasks.php?action=new')) ?>" class="dropdown-item"><?= icon('checklist', 16) ?> Add Task</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="dropdown">
      <button type="button" class="icon-btn dropdown-trigger" aria-label="Notifications" title="Notifications">
        <?= icon('bell', 18) ?>
        <?php if ($unreadNotifs > 0): ?>
          <span class="dot-badge" id="notifBadge"><?= $unreadNotifs > 9 ? '9+' : $unreadNotifs ?></span>
        <?php endif; ?>
      </button>
      <div class="dropdown-menu dropdown-right notif-menu">
        <div class="dropdown-header">
          <span>Notifications</span>
          <?php if ($unreadNotifs > 0): ?>
            <button type="button" class="btn-link text-xs" id="markAllNotifsRead">Mark all read</button>
          <?php endif; ?>
        </div>
        <div class="notif-list">
          <?php if (!$recentNotifs): ?>
            <div class="dropdown-empty">No notifications yet.</div>
          <?php else: ?>
            <?php foreach ($recentNotifs as $n): ?>
              <a href="<?= e($n['link_url'] ? app_url($n['link_url']) : '#') ?>" class="notif-item<?= (int)$n['is_read'] === 0 ? ' unread' : '' ?>" data-notif-id="<?= (int)$n['id'] ?>">
                <div class="notif-title"><?= e($n['title']) ?></div>
                <?php if ($n['message']): ?><div class="notif-msg"><?= e($n['message']) ?></div><?php endif; ?>
                <div class="notif-time"><?= e(format_datetime($n['created_at'])) ?></div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <button type="button" class="icon-btn" id="themeToggleBtn" title="Switch light / dark theme" aria-label="Switch light or dark theme">
      <span class="icon-light"><?= icon('moon', 18) ?></span>
      <span class="icon-dark"><?= icon('sun', 18) ?></span>
    </button>

    <div class="dropdown">
      <button type="button" class="user-menu-btn dropdown-trigger" aria-haspopup="true" aria-expanded="false">
        <span class="avatar-sm"><?= e($initials) ?></span>
        <span class="user-meta hide-sm">
          <span class="user-name"><?= e($layoutUser['full_name']) ?></span>
          <span class="user-role"><?= e(ucfirst((string)$layoutUser['role_slug'])) ?></span>
        </span>
        <?= icon('chevron-down', 14) ?>
      </button>
      <div class="dropdown-menu dropdown-right">
        <div class="dropdown-header-stack">
          <strong><?= e($layoutUser['full_name']) ?></strong>
          <span class="text-xs text-muted"><?= e($layoutUser['email']) ?></span>
        </div>
        <div class="dropdown-divider"></div>
        <a href="<?= e(app_url('profile.php')) ?>" class="dropdown-item"><?= icon('user', 16) ?> My Profile</a>
        <?php if (can('settings.view', $layoutUser)): ?>
          <a href="<?= e(app_url('settings.php')) ?>" class="dropdown-item"><?= icon('settings', 16) ?> Settings</a>
        <?php endif; ?>
        <?php if (can('settings.view', $layoutUser)): ?>
          <a href="<?= e(app_url('settings.php?tab=help')) ?>" class="dropdown-item"><?= icon('book', 16) ?> Help Manual</a>
        <?php endif; ?>
        <div class="dropdown-divider"></div>
        <form method="post" action="<?= e(app_url('logout.php')) ?>" style="margin:0;">
          <?= csrf_field() ?>
          <button type="submit" class="dropdown-item dropdown-item-danger" style="width:100%;text-align:left;background:none;border:0;cursor:pointer;">
            <?= icon('logout', 16) ?> Sign Out
          </button>
        </form>
      </div>
    </div>
  </div>
</header>
