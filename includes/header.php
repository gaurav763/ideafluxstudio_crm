<?php
/**
 * Shared HTML head, theme CSS custom properties, and app shell open.
 */

declare(strict_types=1);

$layoutUser = current_user();
$bizId = $layoutUser ? (int)$layoutUser['business_id'] : 0;
$themeDefaults = app_defaults('theme');
$bizTheme = $bizId > 0 ? get_business_settings_group($bizId, 'theme', $themeDefaults) : $themeDefaults;
$userThemeMode = $layoutUser ? (string)get_user_pref((int)$layoutUser['id'], 'theme_mode', $bizTheme['mode'] ?? 'light') : 'light';
$sidebarCompact = $layoutUser ? (int)get_user_pref((int)$layoutUser['id'], 'sidebar_compact', (int)($bizTheme['sidebar_compact'] ?? 0)) : 0;
$reducedMotion = $layoutUser ? (int)get_user_pref((int)$layoutUser['id'], 'reduced_motion', (int)($bizTheme['reduced_motion'] ?? 0)) : 0;

$fontPresetMap = [
    'compact' => 12.5,
    'small'   => 13.25,
    'default' => 14,
    'large'   => 15,
    'xlarge'  => 16,
];
$baseSize = (float)($bizTheme['base_size'] ?? ($fontPresetMap[$bizTheme['font_preset'] ?? 'default'] ?? 14));
if ($baseSize < 12 || $baseSize > 18) {
    $baseSize = 14;
}
$sidebarWidth = max(200, min(320, (int)($bizTheme['sidebar_width'] ?? 248)));
$borderRadius = max(0, min(16, (int)($bizTheme['border_radius'] ?? 8)));
$cardSpacing = max(12, min(32, (int)($bizTheme['card_spacing'] ?? 20)));
$density = (string)($bizTheme['density'] ?? 'default');
$rowHeight = (string)($bizTheme['row_height'] ?? 'normal');
$contentWidth = (string)($bizTheme['content_width'] ?? 'fluid');

$effectiveTitle = ($pageTitle ?? 'Dashboard') . ' — ' . app_config('app.name');
$cssVars = sprintf(
    '--primary:%s;--primary-dark:%s;--accent:%s;--bg-page:%s;--bg-sidebar:%s;--bg-card:%s;--text-main:%s;--text-muted:%s;--border:%s;--success:%s;--warning:%s;--danger:%s;--neutral:%s;--font-family:%s;--base-size:%spx;--line-height:%s;--sidebar-w:%dpx;--radius:%dpx;--card-gap:%dpx;',
    e($bizTheme['primary'] ?? '#0EA5E9'),
    e($bizTheme['primary_dark'] ?? '#075985'),
    e($bizTheme['accent'] ?? '#0284C7'),
    e($bizTheme['bg_page'] ?? '#F8FAFC'),
    e($bizTheme['bg_sidebar'] ?? '#FFFFFF'),
    e($bizTheme['bg_card'] ?? '#FFFFFF'),
    e($bizTheme['text_main'] ?? '#0F172A'),
    e($bizTheme['text_muted'] ?? '#64748B'),
    e($bizTheme['border'] ?? '#E2E8F0'),
    e($bizTheme['success'] ?? '#16A34A'),
    e($bizTheme['warning'] ?? '#EAB308'),
    e($bizTheme['error'] ?? '#DC2626'),
    e($bizTheme['neutral'] ?? '#475569'),
    e($bizTheme['font_family'] ?? 'system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif'),
    number_format($baseSize, 2, '.', ''),
    e($bizTheme['line_height'] ?? '1.5'),
    $sidebarWidth,
    $borderRadius,
    $cardSpacing
);

$bodyClasses = ['app-body', 'density-' . $density, 'rows-' . $rowHeight];
if ($sidebarCompact) {
    $bodyClasses[] = 'sidebar-compact';
}
if ($reducedMotion) {
    $bodyClasses[] = 'reduced-motion';
}
if ($contentWidth === 'boxed') {
    $bodyClasses[] = 'content-boxed';
}
?><!DOCTYPE html>
<html lang="en" data-theme="<?= e($userThemeMode) ?>" style="<?= $cssVars ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="app-base" content="<?= e(app_url('')) ?>">
  <title><?= e($effectiveTitle) ?></title>
  <link rel="stylesheet" href="<?= e(app_url('assets/css/themes.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/global.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/layout.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/components.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/responsive.css')) ?>">
  <link rel="stylesheet" href="<?= e(app_url('assets/css/print.css')) ?>" media="print">
  <?php if (!empty($extraCss) && is_array($extraCss)): ?>
    <?php foreach ($extraCss as $cssFile): ?>
      <link rel="stylesheet" href="<?= e(app_url($cssFile)) ?>">
    <?php endforeach; ?>
  <?php endif; ?>
</head>
<body class="<?= e(implode(' ', $bodyClasses)) ?>">
<?php if ($layoutUser): ?>
<div class="app-shell">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="app-main">
    <?php require __DIR__ . '/topbar.php'; ?>
    <?php if (!empty($layoutUser['is_demo_mode'])): ?>
      <div class="demo-banner" role="status">
        <div class="demo-banner-inner">
          <?= icon('info-circle', 15) ?>
          <span><strong>Demo Mode Active</strong> — Sample records are clearly flagged and isolated. <?= is_owner($layoutUser) ? '<a href="' . e(app_url('settings.php?tab=demo')) . '">Manage or remove demo data</a>' : '' ?></span>
        </div>
      </div>
    <?php endif; ?>
    <main class="app-content" id="mainContent">
      <?php $flashes = flash_pull_all(); ?>
      <?php if ($flashes): ?>
        <div class="flash-stack" id="flashStack">
          <?php foreach ($flashes as $f): ?>
            <?php
              $fType = in_array($f['type'], ['success','error','warning','info'], true) ? $f['type'] : 'info';
              $fIcon = match ($fType) {
                  'success' => 'circle-check',
                  'error'   => 'alert-triangle',
                  'warning' => 'alert-triangle',
                  default   => 'info-circle',
              };
            ?>
            <div class="alert alert-<?= e($fType) ?>" role="alert">
              <?= icon($fIcon, 17) ?>
              <span><?= e($f['message']) ?></span>
              <button type="button" class="alert-close" aria-label="Dismiss" onclick="this.parentElement.remove()"><?= icon('x', 15) ?></button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
<?php endif; ?>
