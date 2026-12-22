<?php
/**
 * Main navigation sidebar (permission-based, compact/expanded, mobile drawer).
 */

declare(strict_types=1);

$navItems = [
    ['label' => 'Dashboard',           'href' => 'dashboard.php',    'icon' => 'layout-dashboard', 'perm' => 'dashboard.view',  'pages' => ['dashboard.php']],
    ['label' => 'Customers',           'href' => 'customers.php',    'icon' => 'users',            'perm' => 'customers.view',  'pages' => ['customers.php', 'customer-view.php']],
    ['label' => 'Leads & Deals',       'href' => 'leads.php',        'icon' => 'target-arrow',     'perm' => 'leads.view',      'pages' => ['leads.php']],
    ['label' => 'Products & Services', 'href' => 'products.php',     'icon' => 'package',          'perm' => 'products.view',   'pages' => ['products.php']],
    ['label' => 'Tasks & Reminders',   'href' => 'tasks.php',        'icon' => 'checklist',        'perm' => 'tasks.view',      'pages' => ['tasks.php']],
    ['label' => 'Quotations',          'href' => 'quotations.php',   'icon' => 'file-description', 'perm' => 'quotations.view', 'pages' => ['quotations.php', 'quotation-create.php', 'quotation-view.php']],
    ['label' => 'Billing & Invoices',  'href' => 'invoices.php',     'icon' => 'receipt',          'perm' => 'invoices.view',   'pages' => ['invoices.php', 'invoice-create.php', 'invoice-view.php']],
    ['label' => 'Payments',            'href' => 'payments.php',     'icon' => 'credit-card',      'perm' => 'payments.view',   'pages' => ['payments.php']],
    ['label' => 'Expenses',            'href' => 'expenses.php',     'icon' => 'wallet',           'perm' => 'expenses.view',   'pages' => ['expenses.php']],
    ['label' => 'Reports',             'href' => 'reports.php',      'icon' => 'chart-bar',        'perm' => 'reports.view',    'pages' => ['reports.php']],
    ['label' => 'AI Assistant',        'href' => 'ai-assistant.php', 'icon' => 'sparkles',         'perm' => 'ai.access',       'pages' => ['ai-assistant.php']],
    ['label' => 'Managers',            'href' => 'managers.php',     'icon' => 'shield-lock',      'perm' => 'managers.manage', 'pages' => ['managers.php']],
    ['label' => 'Settings',            'href' => 'settings.php',     'icon' => 'settings',         'perm' => 'settings.view',   'pages' => ['settings.php']],
];

$pendingApprovals = 0;
if (is_owner($layoutUser)) {
    $pendingApprovals = (int)DB::fetchValue(
        "SELECT COUNT(*) FROM ai_action_proposals WHERE business_id = ? AND status = 'pending' AND expires_at > NOW()",
        [(int)$layoutUser['business_id']],
        0
    );
}
?>
<aside class="sidebar" id="appSidebar" aria-label="Primary navigation">
  <div class="sidebar-brand">
    <a href="<?= e(app_url('dashboard.php')) ?>" class="brand-link">
      <?php if (!empty($layoutUser['business_logo'])): ?>
        <img src="<?= e(app_url('download.php?type=logo&f=' . rawurlencode((string)$layoutUser['business_logo']))) ?>" alt="Logo" class="brand-logo-img">
      <?php else: ?>
        <span class="brand-mark">IF</span>
      <?php endif; ?>
      <span class="brand-text">
        <span class="brand-title"><?= e($layoutUser['business_name'] ?: 'YBT Management') ?></span>
        <span class="brand-sub">Ideafluxstudio_crm v<?= e(app_config('app.version')) ?></span>
      </span>
    </a>
    <button type="button" class="sidebar-toggle-btn" id="sidebarCollapseBtn" title="Toggle compact sidebar" aria-label="Toggle compact sidebar">
      <?= icon('chevron-left', 16) ?>
    </button>
    <button type="button" class="sidebar-mobile-close" id="sidebarMobileClose" aria-label="Close menu">
      <?= icon('x', 18) ?>
    </button>
  </div>

  <nav class="sidebar-nav">
    <?php foreach ($navItems as $item): ?>
      <?php if (!can($item['perm'], $layoutUser)) continue; ?>
      <a href="<?= e(app_url($item['href'])) ?>" class="nav-item<?= active_nav($item['pages']) ?>" title="<?= e($item['label']) ?>">
        <span class="nav-icon"><?= icon($item['icon'], 18) ?></span>
        <span class="nav-label"><?= e($item['label']) ?></span>
        <?php if ($item['href'] === 'ai-assistant.php' && $pendingApprovals > 0): ?>
          <span class="nav-badge" title="<?= $pendingApprovals ?> pending AI approval(s)"><?= $pendingApprovals ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <a href="<?= e(app_url('pay.php')) ?>" class="nav-item<?= active_nav('pay.php') ?>" title="Subscription & Payment">
      <span class="nav-icon"><?= icon('credit-card', 18) ?></span>
      <span class="nav-label">Subscription</span>
    </a>
    <a href="<?= e(app_url('settings.php?tab=help')) ?>" class="nav-item" title="Help & User Manual">
      <span class="nav-icon"><?= icon('book', 18) ?></span>
      <span class="nav-label">Help Manual</span>
    </a>
    <a href="<?= e(app_url('profile.php')) ?>" class="nav-item<?= active_nav('profile.php') ?>" title="My Profile">
      <span class="nav-icon"><?= icon('user', 18) ?></span>
      <span class="nav-label"><?= e($layoutUser['full_name']) ?></span>
    </a>
  </div>
</aside>
