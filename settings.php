<?php
require_once __DIR__ . '/includes/bootstrap.php';
load_service('ai-service');
load_service('ai-memory-service');
load_service('backup-service');
load_service('restore-service');
load_service('demo-service');

$user = require_permission('settings.view');
$bizId = (int)$user['business_id'];
$uid = (int)$user['id'];

$tabs = [
    'business'      => ['label' => 'Business Profile',   'icon' => 'building'],
    'invoice'       => ['label' => 'Invoice & Billing',  'icon' => 'file-invoice'],
    'appearance'    => ['label' => 'Appearance',         'icon' => 'palette'],
    'roles'         => ['label' => 'Roles & Permissions','icon' => 'shield-lock'],
    'managers'      => ['label' => 'Managers',           'icon' => 'users'],
    'ai'            => ['label' => 'AI & Integrations',  'icon' => 'sparkles'],
    'regional'      => ['label' => 'Regional',           'icon' => 'world'],
    'notifications' => ['label' => 'Notifications',      'icon' => 'bell'],
    'data'          => ['label' => 'Data Management',    'icon' => 'file-spreadsheet'],
    'backup'        => ['label' => 'Backup & Restore',   'icon' => 'database'],
    'security'      => ['label' => 'Security',           'icon' => 'lock'],
    'logs'          => ['label' => 'Activity Logs',      'icon' => 'history'],
    'demo'          => ['label' => 'Demo Data & Reset',  'icon' => 'refresh'],
    'help'          => ['label' => 'Help & Manual',      'icon' => 'book'],
    'about'         => ['label' => 'About System',       'icon' => 'server'],
];

$tab = isset($tabs[$_GET['tab'] ?? '']) ? (string)$_GET['tab'] : 'business';

if (is_post()) {
    csrf_require();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_business') {
        require_permission('settings.business');
        $fields = [
            'name', 'legal_name', 'owner_name', 'business_type', 'industry', 'registration_number',
            'tagline', 'website', 'description', 'email', 'alt_email', 'phone', 'alt_phone',
            'whatsapp', 'landline', 'support_contact', 'address_line1', 'address_line2', 'landmark',
            'city', 'district', 'state', 'postal_code', 'country', 'gstin', 'pan',
            'tax_registration_type', 'place_of_business', 'bank_name', 'bank_account_holder',
            'bank_account_number', 'bank_ifsc', 'bank_branch', 'upi_id', 'payment_instructions',
        ];
        $sets = []; $vals = [];
        foreach ($fields as $f) {
            $sets[] = "`{$f}` = ?";
            $v = trim((string)($_POST[$f] ?? ''));
            $vals[] = ($f === 'gstin' || $f === 'pan' || $f === 'bank_ifsc') ? (strtoupper($v) ?: null) : ($v !== '' ? $v : null);
        }
        $gstStatus = in_array($_POST['gst_status'] ?? '', ['registered', 'unregistered', 'composition'], true) ? $_POST['gst_status'] : 'registered';
        $sets[] = '`gst_status` = ?'; $vals[] = $gstStatus;
        $vals[] = $bizId;
        DB::query('UPDATE businesses SET ' . implode(', ', $sets) . ' WHERE id = ?', $vals);

        if (!empty($_FILES['logo']['name'])) {
            $chk = validate_upload($_FILES['logo'], ['png', 'jpg', 'jpeg', 'webp'], ['image/png', 'image/jpeg', 'image/webp'], 2 * 1024 * 1024);
            if ($chk['ok']) {
                $stored = 'logo_b' . $bizId . '_' . bin2hex(random_bytes(6)) . '.' . $chk['ext'];
                if (move_uploaded_file($_FILES['logo']['tmp_name'], (string)app_config('storage.uploads') . '/' . $stored)) {
                    DB::query('UPDATE businesses SET logo_path = ? WHERE id = ?', [$stored, $bizId]);
                }
            } else {
                flash('warning', 'Logo rejected: ' . $chk['error']);
            }
        }
        log_activity($bizId, $uid, 'settings.business_updated', 'Updated business profile');
        flash('success', 'Business profile saved. Existing issued invoices retain their original snapshots.');
        redirect('settings.php?tab=business');
    }

    if ($action === 'save_invoice') {
        require_permission('settings.business');
        foreach (['prefix', 'quotation_prefix', 'payment_prefix', 'next_invoice_no', 'next_quote_no', 'next_payment_no', 'due_days', 'default_type', 'default_tax_rate', 'payment_terms', 'default_notes', 'footer_text', 'signature_label', 'template'] as $k) {
            if (array_key_exists($k, $_POST)) {
                set_setting($bizId, 'invoice', $k, trim((string)$_POST[$k]), $uid);
            }
        }
        set_setting($bizId, 'invoice', 'show_logo', !empty($_POST['show_logo']) ? 1 : 0, $uid);
        set_setting($bizId, 'invoice', 'show_amount_words', !empty($_POST['show_amount_words']) ? 1 : 0, $uid);
        log_activity($bizId, $uid, 'settings.invoice_updated', 'Updated invoice & billing defaults');
        flash('success', 'Invoice defaults saved.');
        redirect('settings.php?tab=invoice');
    }

    if ($action === 'save_appearance') {
        require_permission('settings.appearance');
        $mode = in_array($_POST['mode'] ?? '', ['light', 'dark', 'system'], true) ? $_POST['mode'] : 'light';
        set_setting($bizId, 'theme', 'mode', $mode, $uid);
        set_user_pref($uid, 'theme_mode', $mode);
        foreach (['primary', 'primary_dark', 'accent', 'bg_page', 'bg_sidebar', 'bg_card', 'text_main', 'text_muted', 'border', 'success', 'warning', 'error'] as $ck) {
            $hex = trim((string)($_POST[$ck] ?? ''));
            if (preg_match('/^#[0-9A-Fa-f]{6}$/', $hex)) {
                set_setting($bizId, 'theme', $ck, $hex, $uid);
            }
        }
        foreach (['base_size', 'sidebar_width', 'card_spacing', 'border_radius', 'line_height', 'font_preset', 'density', 'row_height', 'content_width', 'font_family'] as $tk) {
            if (isset($_POST[$tk])) set_setting($bizId, 'theme', $tk, trim((string)$_POST[$tk]), $uid);
        }
        set_user_pref($uid, 'reduced_motion', !empty($_POST['reduced_motion']) ? 1 : 0);
        log_activity($bizId, $uid, 'settings.appearance_updated', 'Updated appearance & theme settings');
        flash('success', 'Appearance settings saved.');
        redirect('settings.php?tab=appearance');
    }

    if ($action === 'reset_appearance') {
        require_permission('settings.appearance');
        DB::query('DELETE FROM business_settings WHERE business_id = ? AND category = "theme"', [$bizId]);
        set_user_pref($uid, 'theme_mode', 'light');
        flash('success', 'Appearance restored to Sky Blue, White & Black defaults.');
        redirect('settings.php?tab=appearance');
    }

    if ($action === 'save_regional') {
        require_permission('settings.business');
        foreach (['country', 'timezone', 'currency_code', 'currency_symbol', 'decimals', 'number_format', 'date_format', 'time_format', 'week_start'] as $rk) {
            if (isset($_POST[$rk])) set_setting($bizId, 'regional', $rk, trim((string)$_POST[$rk]), $uid);
        }
        log_activity($bizId, $uid, 'settings.regional_updated', 'Updated regional preferences');
        flash('success', 'Regional preferences saved.');
        redirect('settings.php?tab=regional');
    }

    if ($action === 'save_ai_policy') {
        require_permission('settings.ai');
        DB::query(
            'UPDATE ai_access_policies SET ai_enabled=?, allow_managers=?, allow_financial_data=?, mask_sensitive_fields=?, allow_action_proposals=?, allow_bulk_proposals=?, memory_enabled=?, conversation_history_enabled=?, user_pref_memory_enabled=?, business_memory_enabled=?, retention_days=?, daily_request_limit_per_user=?, updated_by=? WHERE business_id=?',
            [
                !empty($_POST['ai_enabled']) ? 1 : 0,
                !empty($_POST['allow_managers']) ? 1 : 0,
                !empty($_POST['allow_financial_data']) ? 1 : 0,
                !empty($_POST['mask_sensitive_fields']) ? 1 : 0,
                !empty($_POST['allow_action_proposals']) ? 1 : 0,
                !empty($_POST['allow_bulk_proposals']) ? 1 : 0,
                !empty($_POST['memory_enabled']) ? 1 : 0,
                !empty($_POST['conversation_history_enabled']) ? 1 : 0,
                !empty($_POST['user_pref_memory_enabled']) ? 1 : 0,
                !empty($_POST['business_memory_enabled']) ? 1 : 0,
                max(7, min(365, safe_int($_POST['retention_days'] ?? 90))),
                max(5, min(1000, safe_int($_POST['daily_request_limit_per_user'] ?? 100))),
                $uid, $bizId,
            ]
        );
        log_activity($bizId, $uid, 'ai.policy_updated', 'Updated AI access & memory policies');
        flash('success', 'AI access policies updated.');
        redirect('settings.php?tab=ai');
    }

    if ($action === 'add_ai_provider') {
        require_permission('settings.ai');
        $type = in_array($_POST['provider_type'] ?? '', ['openai', 'openrouter', 'anthropic', 'gemini', 'custom'], true) ? $_POST['provider_type'] : 'openai';
        $baseUrl = trim((string)($_POST['base_url'] ?? ''));
        $urlCheck = validate_safe_external_url($baseUrl);
        if (!$urlCheck['ok']) {
            flash('error', (string)$urlCheck['error']);
            redirect('settings.php?tab=ai');
        }
        $apiKeyRaw = trim((string)($_POST['api_key'] ?? ''));
        $enc = $apiKeyRaw !== '' ? Crypto::encrypt($apiKeyRaw) : null;
        $last4 = $apiKeyRaw !== '' ? substr($apiKeyRaw, -4) : null;
        $isDefault = !empty($_POST['is_default']) ? 1 : 0;
        if ($isDefault) {
            DB::query('UPDATE ai_provider_configs SET is_default = 0 WHERE business_id = ?', [$bizId]);
        }
        DB::insert(
            'INSERT INTO ai_provider_configs (business_id, provider_type, display_name, base_url, api_key_encrypted, api_key_last4, model_id, org_project_id, protocol, max_tokens, temperature, is_enabled, is_default, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
            [
                $bizId, $type,
                trim((string)($_POST['display_name'] ?? ucfirst($type))),
                $baseUrl, $enc, $last4,
                trim((string)($_POST['model_id'] ?? '')),
                trim((string)($_POST['org_project_id'] ?? '')) ?: null,
                in_array($_POST['protocol'] ?? '', ['openai_chat', 'anthropic_messages', 'gemini_generate'], true) ? $_POST['protocol'] : 'openai_chat',
                max(100, min(4096, safe_int($_POST['max_tokens'] ?? 1500))),
                min(2.0, max(0.0, safe_float($_POST['temperature'] ?? 0.2))),
                $isDefault, $uid,
            ]
        );
        log_activity($bizId, $uid, 'ai.provider_added', 'Added AI provider configuration (' . $type . ')');
        flash('success', 'AI provider saved. API key encrypted at rest (never exposed to browser).');
        redirect('settings.php?tab=ai');
    }

    if ($action === 'delete_ai_provider') {
        require_permission('settings.ai');
        DB::query('DELETE FROM ai_provider_configs WHERE id = ? AND business_id = ?', [safe_int($_POST['id'] ?? 0), $bizId]);
        log_activity($bizId, $uid, 'ai.provider_deleted', 'Removed AI provider configuration');
        flash('success', 'AI provider removed.');
        redirect('settings.php?tab=ai');
    }

    if ($action === 'save_prompt') {
        require_permission('settings.ai');
        $ver = (int)DB::fetchValue('SELECT COALESCE(MAX(version_number), 0) + 1 FROM ai_prompt_versions WHERE business_id = ?', [$bizId], 1);
        DB::query('UPDATE ai_prompt_versions SET is_active = 0 WHERE business_id = ?', [$bizId]);
        DB::insert(
            'INSERT INTO ai_prompt_versions (business_id, version_number, assistant_role, tone, language, system_prompt, business_instructions, reporting_conventions, custom_instructions, is_active, edited_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
            [
                $bizId, $ver,
                trim((string)($_POST['assistant_role'] ?? 'Digital Business Manager')),
                trim((string)($_POST['tone'] ?? 'concise_professional')),
                trim((string)($_POST['language'] ?? 'English')),
                trim((string)($_POST['system_prompt'] ?? app_defaults('ai_default_system_prompt'))),
                trim((string)($_POST['business_instructions'] ?? '')) ?: null,
                trim((string)($_POST['reporting_conventions'] ?? '')) ?: null,
                trim((string)($_POST['custom_instructions'] ?? '')) ?: null,
                $uid,
            ]
        );
        log_activity($bizId, $uid, 'ai.prompt_updated', 'Saved AI system prompt version v' . $ver);
        flash('success', 'System prompt saved as version v' . $ver . '.');
        redirect('settings.php?tab=ai');
    }

    if ($action === 'add_memory') {
        require_permission('settings.ai');
        $res = AiMemoryService::add($bizId, $uid, (string)($_POST['memory_type'] ?? 'business_context'), (string)($_POST['memory_key'] ?? ''), (string)($_POST['memory_value'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Memory entry added.' : (string)$res['error']);
        redirect('settings.php?tab=ai');
    }

    if ($action === 'delete_memory') {
        require_permission('settings.ai');
        DB::query('DELETE FROM ai_memory_entries WHERE id = ? AND business_id = ?', [safe_int($_POST['id'] ?? 0), $bizId]);
        flash('success', 'Memory entry deleted.');
        redirect('settings.php?tab=ai');
    }

    if ($action === 'create_backup') {
        require_permission('backup.create');
        $res = BackupService::create($bizId, $uid, (string)($_POST['backup_type'] ?? 'full'));
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Backup created: ' . $res['filename'] . ' (' . format_bytes((int)$res['size']) . ')' : (string)$res['error']);
        redirect('settings.php?tab=backup');
    }

    if ($action === 'restore_backup') {
        require_permission('backup.restore');
        $res = RestoreService::restoreFromRecord($bizId, $uid, safe_int($_POST['id'] ?? 0));
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? (string)$res['message'] : (string)$res['error']);
        redirect('settings.php?tab=backup');
    }

    if ($action === 'delete_backup') {
        require_permission('backup.create');
        BackupService::deleteBackup($bizId, $uid, safe_int($_POST['id'] ?? 0));
        flash('success', 'Backup deleted.');
        redirect('settings.php?tab=backup');
    }

    if ($action === 'remove_demo') {
        require_owner();
        $res = DemoService::removeDemoData($bizId, $uid);
        flash('success', 'Removed ' . $res['removed'] . ' demo records. Non-demo data and Owner account preserved.');
        redirect('settings.php?tab=demo');
    }

    if ($action === 'fresh_reset') {
        require_owner();
        if (strtoupper(trim((string)($_POST['confirm_phrase'] ?? ''))) !== 'RESET') {
            flash('error', 'Please type RESET to confirm a full workspace reset.');
            redirect('settings.php?tab=demo');
        }
        $res = DemoService::freshWorkspaceReset($bizId, $uid);
        flash($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Workspace cleared. Recovery backup saved: ' . $res['recovery'] : (string)$res['error']);
        redirect('settings.php?tab=demo');
    }
}

$biz = DB::fetchOne('SELECT * FROM businesses WHERE id = ?', [$bizId]) ?: [];
$invSet = get_business_settings_group($bizId, 'invoice', app_defaults('invoice'));
$themeSet = get_business_settings_group($bizId, 'theme', app_defaults('theme'));
$regSet = regional_config($bizId);
$aiPolicy = AiService::getPolicy($bizId);
$aiProviders = DB::fetchAll('SELECT id, provider_type, display_name, base_url, api_key_last4, model_id, protocol, is_enabled, is_default, last_test_status, last_test_message, last_tested_at FROM ai_provider_configs WHERE business_id = ? ORDER BY id DESC', [$bizId]);
$promptVersions = DB::fetchAll('SELECT pv.*, u.full_name AS editor_name FROM ai_prompt_versions pv LEFT JOIN users u ON u.id = pv.edited_by WHERE pv.business_id = ? ORDER BY pv.version_number DESC LIMIT 10', [$bizId]);
$activePrompt = $promptVersions[0] ?? null;
$memoryEntries = AiMemoryService::list($bizId, $uid, is_owner($user));
$backups = DB::fetchAll('SELECT * FROM backup_records WHERE business_id = ? ORDER BY created_at DESC LIMIT 30', [$bizId]);
$logs = DB::fetchAll('SELECT a.*, u.full_name AS actor_name FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.business_id = ? ORDER BY a.created_at DESC LIMIT 100', [$bizId]);
$demoCounts = DemoService::previewCounts($bizId);

$helpTopics = [
    ['Getting Started', 'Sign in with your Owner account, configure Business Profile & Tax settings, add products/services, and review or clear the demo workspace when ready for production.'],
    ['Dashboard', 'Use the top date selector to compare Today, 7/30 days, This Month, Quarter, Year, or Custom ranges. All 14 Chart.js visualizations and KPIs pull from live database queries.'],
    ['Customer Management', 'Add business or individual customers with optional GSTIN/PAN, addresses, and tags. Open any customer to inspect Overview, Invoices, Payments, Quotations, Activities, and Notes.'],
    ['Leads & Sales', 'Switch between Kanban drag-and-drop and List views. Converting a lead automatically checks for duplicate customers before creating or linking a customer record.'],
    ['Products & Services', 'Maintain reusable catalog items with SKU, HSN/SAC, default selling price, and tax rate. Selecting a product on an invoice or quotation auto-fills line item defaults.'],
    ['Quotations', 'Create itemized quotations, print or download real vector PDFs, and convert accepted quotes into draft invoices while preserving the original quotation record.'],
    ['Customer Bills and Invoices', 'Supports Standard, GST (CGST+SGST or IGST), Non-GST, Proforma, and Credit Notes. Issued invoices lock historical business/customer snapshots so later profile changes never rewrite past bills.'],
    ['Payments', 'Record full or partial payments via UPI, Bank Transfer, Cash, Card, or Cheque with idempotency tokens preventing duplicate submission. Use Reverse instead of deleting records.'],
    ['Expenses', 'Track operating expenses by category with optional validated receipt uploads (PDF/JPG/PNG up to 5 MB). Expenses feed the Dashboard cash-flow charts and Reports.'],
    ['Reports and Analytics', 'Access 12 filterable reports (Revenue, Invoices, Payments, Outstanding, Overdue Aging, Expenses, Customers, Products, Leads, Quotations, Manager Activity, AI Summaries) with CSV export and Print.'],
    ['Manager Permissions', 'Go to Managers to create Manager accounts and toggle granular per-module permissions. Owner-only actions (approving AI mutations, managing Managers) can never be granted to Managers.'],
    ['AI Assistant', 'Ask natural-language questions about sales, overdue invoices, expenses, products, and quotations. Visualizations use trusted backend data. Any proposed mutation creates an Owner approval card.'],
    ['AI Provider Setup', 'Open Settings -> AI & Integrations. Choose OpenAI, OpenRouter, Anthropic Claude, Google Gemini, or a Custom OpenAI-compatible URL. Enter your model ID and API key, then click Test Connection.'],
    ['AI Approvals and Security', 'AI tools never receive DB credentials and cannot execute arbitrary SQL. Read queries obey user permissions. Write proposals require explicit Owner approval with server-side revalidation.'],
    ['AI Memory and System Prompts', 'Edit the versioned System Prompt, add approved Business Context or User Preference memory (never store keys/passwords), and restore previous prompt versions anytime.'],
    ['Theme and Customization', 'Choose Light, Dark, or System theme, adjust Sky Blue/custom colors, typography scale, sidebar width, border radius, and density with live preview.'],
    ['Backup and Restore', 'Create SHA-256 verified Full, Database, or Invoice backups (secrets/API keys excluded). Restoring verifies integrity and automatically creates a recovery backup first.'],
    ['Demo Data and Reset', 'Remove Demo Data deletes only records flagged is_demo = 1, preserving real records and the Owner account. Full Fresh Reset requires typing RESET and creates a recovery backup first.'],
    ['Troubleshooting', 'If charts do not appear, verify assets/vendor/chart.umd.min.js is readable. If AI provider connection fails, verify HTTPS URL, model ID, API key validity, and outbound server connectivity.'],
    ['Security Best Practices', 'Use strong unique passwords, keep HTTPS enabled in production, rotate API keys periodically, review Activity Logs regularly, and store automated backups off-site.'],
];

$pageTitle = 'Settings — ' . $tabs[$tab]['label'];
$extraJs = ['assets/js/settings.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div class="page-header-left">
    <h1>Settings Center</h1>
    <p class="page-subtitle">Configure your business profile, billing, appearance, AI providers, security, backups, and help manual.</p>
  </div>
</div>

<div class="settings-layout">
  <nav class="settings-nav" aria-label="Settings categories">
    <?php foreach ($tabs as $k => $meta): ?>
      <a href="?tab=<?= e($k) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= icon($meta['icon'], 16) ?><span><?= e($meta['label']) ?></span></a>
    <?php endforeach; ?>
  </nav>

  <div>
    <?php if ($tab === 'business'): ?>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Business Profile</h3><span class="text-xs text-muted">Optional fields may stay blank; snapshots protect issued invoices</span></div>
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_business">
          <div class="card-body">
            <h4 class="mb-2">Identity &amp; Branding</h4>
            <div class="form-grid mb-4">
              <div class="form-group"><label class="form-label">Business / Trading Name *</label><input type="text" name="name" class="form-control" value="<?= e($biz['name'] ?? '') ?>" required></div>
              <div class="form-group"><label class="form-label">Legal Name</label><input type="text" name="legal_name" class="form-control" value="<?= e($biz['legal_name'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Owner Name</label><input type="text" name="owner_name" class="form-control" value="<?= e($biz['owner_name'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Tagline</label><input type="text" name="tagline" class="form-control" value="<?= e($biz['tagline'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Industry</label><input type="text" name="industry" class="form-control" value="<?= e($biz['industry'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Website</label><input type="text" name="website" class="form-control" value="<?= e($biz['website'] ?? '') ?>"></div>
              <div class="form-group span-full"><label class="form-label">Business Logo (PNG/JPG/WebP, max 2MB)</label><input type="file" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp"></div>
            </div>
            <h4 class="mb-2">Contact &amp; Address</h4>
            <div class="form-grid mb-4">
              <div class="form-group"><label class="form-label">Primary Email</label><input type="email" name="email" class="form-control" value="<?= e($biz['email'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Primary Phone</label><input type="text" name="phone" class="form-control" value="<?= e($biz['phone'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">WhatsApp</label><input type="text" name="whatsapp" class="form-control" value="<?= e($biz['whatsapp'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Address Line 1</label><input type="text" name="address_line1" class="form-control" value="<?= e($biz['address_line1'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">City</label><input type="text" name="city" class="form-control" value="<?= e($biz['city'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">State</label><input type="text" name="state" class="form-control" value="<?= e($biz['state'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Postal Code</label><input type="text" name="postal_code" class="form-control" value="<?= e($biz['postal_code'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Country</label><input type="text" name="country" class="form-control" value="<?= e($biz['country'] ?? 'India') ?>"></div>
            </div>
            <h4 class="mb-2">Tax &amp; Banking Details</h4>
            <div class="form-grid">
              <div class="form-group"><label class="form-label">GST Status</label>
                <select name="gst_status" class="form-select">
                  <option value="registered" <?= ($biz['gst_status'] ?? '') === 'registered' ? 'selected' : '' ?>>Registered</option>
                  <option value="composition" <?= ($biz['gst_status'] ?? '') === 'composition' ? 'selected' : '' ?>>Composition</option>
                  <option value="unregistered" <?= ($biz['gst_status'] ?? '') === 'unregistered' ? 'selected' : '' ?>>Unregistered</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">GSTIN</label><input type="text" name="gstin" class="form-control font-mono" value="<?= e($biz['gstin'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">PAN</label><input type="text" name="pan" class="form-control font-mono" value="<?= e($biz['pan'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Bank Name</label><input type="text" name="bank_name" class="form-control" value="<?= e($biz['bank_name'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Account Holder</label><input type="text" name="bank_account_holder" class="form-control" value="<?= e($biz['bank_account_holder'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">Account Number (masked on invoices)</label><input type="text" name="bank_account_number" class="form-control" value="<?= e($biz['bank_account_number'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">IFSC Code</label><input type="text" name="bank_ifsc" class="form-control font-mono" value="<?= e($biz['bank_ifsc'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">UPI ID</label><input type="text" name="upi_id" class="form-control" value="<?= e($biz['upi_id'] ?? '') ?>"></div>
              <div class="form-group span-full"><label class="form-label">Payment Instructions</label><textarea name="payment_instructions" class="form-control" rows="2"><?= e($biz['payment_instructions'] ?? '') ?></textarea></div>
            </div>
          </div>
          <div class="card-footer flex justify-end"><button type="submit" class="btn btn-primary">Save Business Profile</button></div>
        </form>
      </div>

    <?php elseif ($tab === 'invoice'): ?>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Invoice &amp; Billing Defaults</h3></div>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_invoice">
          <div class="card-body">
            <div class="form-grid-3 mb-3">
              <div class="form-group"><label class="form-label">Invoice Prefix</label><input type="text" name="prefix" class="form-control" value="<?= e($invSet['prefix']) ?>"></div>
              <div class="form-group"><label class="form-label">Quotation Prefix</label><input type="text" name="quotation_prefix" class="form-control" value="<?= e($invSet['quotation_prefix']) ?>"></div>
              <div class="form-group"><label class="form-label">Payment Prefix</label><input type="text" name="payment_prefix" class="form-control" value="<?= e($invSet['payment_prefix']) ?>"></div>
              <div class="form-group"><label class="form-label">Next Invoice #</label><input type="number" name="next_invoice_no" class="form-control" value="<?= e($invSet['next_invoice_no']) ?>"></div>
              <div class="form-group"><label class="form-label">Default Due Days</label><input type="number" name="due_days" class="form-control" value="<?= e($invSet['due_days']) ?>"></div>
              <div class="form-group"><label class="form-label">Default Tax Rate (%)</label><input type="number" step="0.01" name="default_tax_rate" class="form-control" value="<?= e($invSet['default_tax_rate']) ?>"></div>
            </div>
            <div class="form-group"><label class="form-label">Default Payment Terms</label><textarea name="payment_terms" class="form-control" rows="2"><?= e($invSet['payment_terms']) ?></textarea></div>
            <div class="form-group"><label class="form-label">Default Notes</label><textarea name="default_notes" class="form-control" rows="2"><?= e($invSet['default_notes']) ?></textarea></div>
            <div class="form-group"><label class="form-label">Footer Text</label><input type="text" name="footer_text" class="form-control" value="<?= e($invSet['footer_text']) ?>"></div>
            <div class="flex gap-4 mt-2">
              <label class="checkbox-row"><input type="checkbox" name="show_logo" value="1" <?= !empty($invSet['show_logo']) ? 'checked' : '' ?>><span>Show logo on invoices</span></label>
              <label class="checkbox-row"><input type="checkbox" name="show_amount_words" value="1" <?= !empty($invSet['show_amount_words']) ? 'checked' : '' ?>><span>Show amount in words</span></label>
            </div>
          </div>
          <div class="card-footer flex justify-end"><button type="submit" class="btn btn-primary">Save Invoice Defaults</button></div>
        </form>
      </div>

    <?php elseif ($tab === 'appearance'): ?>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Appearance &amp; Customization</h3><span class="text-xs text-muted">Live preview active — no gradients or neon effects</span></div>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_appearance">
          <div class="card-body">
            <div class="form-grid-3 mb-4">
              <div class="form-group"><label class="form-label">Theme Mode</label>
                <select name="mode" class="form-select">
                  <option value="light" <?= ($themeSet['mode'] ?? 'light') === 'light' ? 'selected' : '' ?>>Light</option>
                  <option value="dark" <?= ($themeSet['mode'] ?? '') === 'dark' ? 'selected' : '' ?>>Dark</option>
                  <option value="system" <?= ($themeSet['mode'] ?? '') === 'system' ? 'selected' : '' ?>>System Default</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">Primary Color</label><input type="color" name="primary" class="form-control" style="height:38px;padding:2px;" value="<?= e($themeSet['primary'] ?? '#0EA5E9') ?>" data-live-var="--primary"></div>
              <div class="form-group"><label class="form-label">Primary Dark</label><input type="color" name="primary_dark" class="form-control" style="height:38px;padding:2px;" value="<?= e($themeSet['primary_dark'] ?? '#075985') ?>" data-live-var="--primary-dark"></div>
              <div class="form-group"><label class="form-label">Accent Color</label><input type="color" name="accent" class="form-control" style="height:38px;padding:2px;" value="<?= e($themeSet['accent'] ?? '#0284C7') ?>" data-live-var="--accent"></div>
              <div class="form-group"><label class="form-label">Success Color</label><input type="color" name="success" class="form-control" style="height:38px;padding:2px;" value="<?= e($themeSet['success'] ?? '#16A34A') ?>" data-live-var="--success"></div>
              <div class="form-group"><label class="form-label">Danger Color</label><input type="color" name="error" class="form-control" style="height:38px;padding:2px;" value="<?= e($themeSet['error'] ?? '#DC2626') ?>" data-live-var="--danger"></div>
              <div class="form-group"><label class="form-label">Base Font Size (px)</label><input type="number" step="0.5" min="12" max="18" name="base_size" class="form-control" value="<?= e($themeSet['base_size'] ?? 14) ?>" data-live-var="--base-size" data-live-unit="px"></div>
              <div class="form-group"><label class="form-label">Sidebar Width (px)</label><input type="number" min="200" max="320" name="sidebar_width" class="form-control" value="<?= e($themeSet['sidebar_width'] ?? 248) ?>" data-live-var="--sidebar-w" data-live-unit="px"></div>
              <div class="form-group"><label class="form-label">Border Radius (px)</label><input type="number" min="0" max="16" name="border_radius" class="form-control" value="<?= e($themeSet['border_radius'] ?? 8) ?>" data-live-var="--radius" data-live-unit="px"></div>
              <div class="form-group"><label class="form-label">Layout Density</label>
                <select name="density" class="form-select">
                  <option value="compact" <?= ($themeSet['density'] ?? '') === 'compact' ? 'selected' : '' ?>>Compact</option>
                  <option value="default" <?= ($themeSet['density'] ?? 'default') === 'default' ? 'selected' : '' ?>>Default</option>
                  <option value="spacious" <?= ($themeSet['density'] ?? '') === 'spacious' ? 'selected' : '' ?>>Spacious</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">Table Row Height</label>
                <select name="row_height" class="form-select">
                  <option value="compact" <?= ($themeSet['row_height'] ?? '') === 'compact' ? 'selected' : '' ?>>Compact</option>
                  <option value="normal" <?= ($themeSet['row_height'] ?? 'normal') === 'normal' ? 'selected' : '' ?>>Normal</option>
                  <option value="comfortable" <?= ($themeSet['row_height'] ?? '') === 'comfortable' ? 'selected' : '' ?>>Comfortable</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">Content Width</label>
                <select name="content_width" class="form-select">
                  <option value="fluid" <?= ($themeSet['content_width'] ?? 'fluid') === 'fluid' ? 'selected' : '' ?>>Fluid</option>
                  <option value="boxed" <?= ($themeSet['content_width'] ?? '') === 'boxed' ? 'selected' : '' ?>>Boxed (1360px)</option>
                </select>
              </div>
            </div>
            <label class="checkbox-row"><input type="checkbox" name="reduced_motion" value="1"><span>Enable reduced motion</span></label>
          </div>
          <div class="card-footer flex justify-between">
            <button type="submit" name="action" value="reset_appearance" class="btn btn-outline">Restore Defaults</button>
            <button type="submit" class="btn btn-primary">Save Appearance</button>
          </div>
        </form>
      </div>

    <?php elseif ($tab === 'roles' || $tab === 'managers'): ?>
      <div class="card"><div class="card-body">
        <h3 class="mb-2">Roles &amp; Manager Permissions</h3>
        <p class="text-muted">The <strong>Owner</strong> has full unrestricted access including approving AI proposals, managing Managers, backups, restores, and resets. <strong>Managers</strong> have individually configured permissions stored in the database and enforced server-side.</p>
        <?php if (is_owner($user)): ?>
          <a href="managers.php" class="btn btn-primary btn-sm"><?= icon('shield-lock', 15) ?> Open Manager Accounts &amp; Permission Matrix</a>
        <?php else: ?>
          <div class="alert alert-info">Only the business Owner can manage roles and Manager permissions.</div>
        <?php endif; ?>
      </div></div>

    <?php elseif ($tab === 'ai'): ?>
      <?php $presets = AiService::providerPresets(); ?>
      <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">AI Provider Configurations</h3><span class="text-xs text-muted">Keys encrypted via AES-256-GCM; excluded from browser &amp; backups</span></div>
        <div class="card-body">
          <?php if ($aiProviders): ?>
            <div class="table-wrap mb-4"><table class="data-table">
              <thead><tr><th>Name</th><th>Provider</th><th>Model</th><th>API Key</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
              <tbody>
                <?php foreach ($aiProviders as $p): ?>
                  <tr>
                    <td class="font-semibold"><?= e($p['display_name']) ?> <?= $p['is_default'] ? '<span class="badge badge-info">Default</span>' : '' ?></td>
                    <td><?= e(ucfirst((string)$p['provider_type'])) ?></td>
                    <td class="font-mono text-xs"><?= e($p['model_id']) ?></td>
                    <td class="font-mono text-xs"><?= e(Crypto::maskKey((string)($p['api_key_last4'] ?? ''))) ?></td>
                    <td><span class="badge <?= $p['last_test_status'] === 'connected' ? 'badge-success' : ($p['last_test_status'] === 'failed' ? 'badge-danger' : 'badge-neutral') ?>"><?= e($p['last_test_status'] ?: 'Untested') ?></span></td>
                    <td class="actions-cell">
                      <button type="button" class="btn btn-sm btn-outline" data-test-provider="<?= (int)$p['id'] ?>">Test Connection</button>
                      <form method="post" style="display:inline;" data-confirm="Remove this AI provider configuration?">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_ai_provider"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <button type="submit" class="icon-btn icon-btn-sm text-danger"><?= icon('trash', 15) ?></button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>

          <h4 class="mb-2">Add New Provider</h4>
          <form method="post" class="form-grid">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_ai_provider">
            <div class="form-group"><label class="form-label">Provider</label>
              <select name="provider_type" id="aiProviderType" class="form-select">
                <?php foreach ($presets as $pk => $pv): ?>
                  <option value="<?= e($pk) ?>" data-url="<?= e($pv['base_url']) ?>" data-proto="<?= e($pv['protocol']) ?>" data-model="<?= e($pv['model_hint']) ?>"><?= e($pv['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label class="form-label">Display Name *</label><input type="text" name="display_name" class="form-control" value="OpenAI Primary" required></div>
            <div class="form-group"><label class="form-label">Endpoint URL *</label><input type="url" name="base_url" id="aiBaseUrl" class="form-control" value="https://api.openai.com/v1/chat/completions" required></div>
            <div class="form-group"><label class="form-label">Protocol</label>
              <select name="protocol" id="aiProtocol" class="form-select">
                <option value="openai_chat">OpenAI Chat Completions</option>
                <option value="anthropic_messages">Anthropic Messages</option>
                <option value="gemini_generate">Google Gemini GenerateContent</option>
              </select>
            </div>
            <div class="form-group"><label class="form-label">Model ID *</label><input type="text" name="model_id" id="aiModelId" class="form-control" placeholder="e.g., gpt-4o-mini" required></div>
            <div class="form-group"><label class="form-label">API Key *</label><input type="password" name="api_key" class="form-control" placeholder="sk-..." autocomplete="new-password" required></div>
            <div class="form-group"><label class="form-label">Max Output Tokens</label><input type="number" name="max_tokens" class="form-control" value="1500"></div>
            <div class="form-group"><label class="form-label">Temperature</label><input type="number" step="0.1" min="0" max="2" name="temperature" class="form-control" value="0.2"></div>
            <div class="form-group span-full flex items-center justify-between flex-wrap gap-2">
              <label class="checkbox-row"><input type="checkbox" name="is_default" value="1" checked><span>Set as default provider</span></label>
              <button type="submit" class="btn btn-primary btn-sm">Save Provider</button>
            </div>
          </form>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">AI Access &amp; Memory Policies</h3></div>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_ai_policy">
          <div class="card-body">
            <div class="form-grid mb-3">
              <label class="checkbox-row"><input type="checkbox" name="ai_enabled" value="1" <?= !empty($aiPolicy['ai_enabled']) ? 'checked' : '' ?>><span>Enable AI Assistant globally</span></label>
              <label class="checkbox-row"><input type="checkbox" name="allow_managers" value="1" <?= !empty($aiPolicy['allow_managers']) ? 'checked' : '' ?>><span>Allow permitted Managers to use AI</span></label>
              <label class="checkbox-row"><input type="checkbox" name="allow_financial_data" value="1" <?= !empty($aiPolicy['allow_financial_data']) ? 'checked' : '' ?>><span>Allow AI access to financial metrics</span></label>
              <label class="checkbox-row"><input type="checkbox" name="mask_sensitive_fields" value="1" <?= !empty($aiPolicy['mask_sensitive_fields']) ? 'checked' : '' ?>><span>Mask customer phone numbers for Managers</span></label>
              <label class="checkbox-row"><input type="checkbox" name="allow_action_proposals" value="1" <?= !empty($aiPolicy['allow_action_proposals']) ? 'checked' : '' ?>><span>Allow AI action proposals (approval-gated)</span></label>
              <label class="checkbox-row"><input type="checkbox" name="memory_enabled" value="1" <?= !empty($aiPolicy['memory_enabled']) ? 'checked' : '' ?>><span>Enable scoped AI memory</span></label>
              <label class="checkbox-row"><input type="checkbox" name="conversation_history_enabled" value="1" <?= !empty($aiPolicy['conversation_history_enabled']) ? 'checked' : '' ?>><span>Retain conversation history</span></label>
              <label class="checkbox-row"><input type="checkbox" name="business_memory_enabled" value="1" <?= !empty($aiPolicy['business_memory_enabled']) ? 'checked' : '' ?>><span>Enable business context memory</span></label>
              <label class="checkbox-row"><input type="checkbox" name="user_pref_memory_enabled" value="1" <?= !empty($aiPolicy['user_pref_memory_enabled']) ? 'checked' : '' ?>><span>Enable user preference memory</span></label>
              <div class="form-group"><label class="form-label">Daily Request Limit / User</label><input type="number" name="daily_request_limit_per_user" class="form-control" value="<?= e($aiPolicy['daily_request_limit_per_user'] ?? 100) ?>"></div>
              <div class="form-group"><label class="form-label">Retention (days)</label><input type="number" name="retention_days" class="form-control" value="<?= e($aiPolicy['retention_days'] ?? 90) ?>"></div>
            </div>
            <div class="alert alert-info text-xs"><?= icon('info-circle', 15) ?><span>External provider disclosure: when an external provider is enabled, only the prompt and minimized relevant tool output leave this server. All write operations require explicit Owner approval.</span></div>
          </div>
          <div class="card-footer flex justify-end"><button type="submit" class="btn btn-primary btn-sm">Save AI Policy</button></div>
        </form>
      </div>

      <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">System Prompt Management</h3><span class="text-xs text-muted">Versioned — prompt is not a security boundary</span></div>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_prompt">
          <div class="card-body">
            <div class="form-grid mb-2">
              <div class="form-group"><label class="form-label">Assistant Role</label><input type="text" name="assistant_role" class="form-control" value="<?= e($activePrompt['assistant_role'] ?? 'Digital Business Manager') ?>"></div>
              <div class="form-group"><label class="form-label">Tone</label><input type="text" name="tone" class="form-control" value="<?= e($activePrompt['tone'] ?? 'concise_professional') ?>"></div>
            </div>
            <div class="form-group"><label class="form-label">System Prompt</label><textarea name="system_prompt" class="form-control font-mono" rows="7"><?= e($activePrompt['system_prompt'] ?? app_defaults('ai_default_system_prompt')) ?></textarea></div>
            <div class="form-group"><label class="form-label">Business-Specific Instructions</label><textarea name="business_instructions" class="form-control" rows="2"><?= e($activePrompt['business_instructions'] ?? '') ?></textarea></div>
          </div>
          <div class="card-footer flex justify-between items-center">
            <span class="text-xs text-muted"><?= count($promptVersions) ?> saved version(s)</span>
            <button type="submit" class="btn btn-primary btn-sm">Save New Prompt Version</button>
          </div>
        </form>
      </div>

      <div class="card">
        <div class="card-header"><h3 class="card-title">AI Scoped Memory Entries</h3></div>
        <div class="card-body">
          <form method="post" class="form-grid-3 mb-3">
            <?= csrf_field() ?><input type="hidden" name="action" value="add_memory">
            <select name="memory_type" class="form-select"><option value="business_context">Business Context</option><option value="user_preference">User Preference</option></select>
            <input type="text" name="memory_key" class="form-control" placeholder="Key (e.g., Fiscal Year)" required>
            <div class="flex gap-2"><input type="text" name="memory_value" class="form-control" placeholder="Value (no secrets!)" required><button type="submit" class="btn btn-primary btn-sm">Add</button></div>
          </form>
          <?php if (!$memoryEntries): ?><p class="text-muted text-sm mb-0">No memory entries stored.</p><?php else: ?>
            <?php foreach ($memoryEntries as $me): ?>
              <div class="stat-row">
                <div><span class="badge badge-neutral"><?= e($me['memory_type']) ?></span> <strong><?= e($me['memory_key']) ?>:</strong> <?= e($me['memory_value']) ?></div>
                <form method="post" style="margin:0;"><?= csrf_field() ?><input type="hidden" name="action" value="delete_memory"><input type="hidden" name="id" value="<?= (int)$me['id'] ?>"><button type="submit" class="icon-btn icon-btn-sm text-danger"><?= icon('trash', 14) ?></button></form>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($tab === 'regional'): ?>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Regional Preferences</h3></div>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_regional">
          <div class="card-body form-grid">
            <div class="form-group"><label class="form-label">Country</label><input type="text" name="country" class="form-control" value="<?= e($regSet['country']) ?>"></div>
            <div class="form-group"><label class="form-label">Timezone</label><input type="text" name="timezone" class="form-control" value="<?= e($regSet['timezone']) ?>"></div>
            <div class="form-group"><label class="form-label">Currency Code</label><input type="text" name="currency_code" class="form-control" value="<?= e($regSet['currency_code']) ?>"></div>
            <div class="form-group"><label class="form-label">Currency Symbol</label><input type="text" name="currency_symbol" class="form-control" value="<?= e($regSet['currency_symbol']) ?>"></div>
            <div class="form-group"><label class="form-label">Number Format</label>
              <select name="number_format" class="form-select">
                <option value="indian" <?= $regSet['number_format'] === 'indian' ? 'selected' : '' ?>>Indian (1,25,000.00)</option>
                <option value="international" <?= $regSet['number_format'] === 'international' ? 'selected' : '' ?>>International (125,000.00)</option>
              </select>
            </div>
            <div class="form-group"><label class="form-label">Date Format</label>
              <select name="date_format" class="form-select">
                <option value="d M Y" <?= $regSet['date_format'] === 'd M Y' ? 'selected' : '' ?>>19 Dec 2026</option>
                <option value="d/m/Y" <?= $regSet['date_format'] === 'd/m/Y' ? 'selected' : '' ?>>19/12/2026</option>
                <option value="Y-m-d" <?= $regSet['date_format'] === 'Y-m-d' ? 'selected' : '' ?>>2026-12-19</option>
              </select>
            </div>
          </div>
          <div class="card-footer flex justify-end"><button type="submit" class="btn btn-primary">Save Regional Settings</button></div>
        </form>
      </div>

    <?php elseif ($tab === 'notifications'): ?>
      <div class="card"><div class="card-body">
        <h3 class="mb-2">Notifications</h3>
        <p class="text-muted">In-app notifications are active for overdue invoices, task reminders, backup completions, and AI approval requests. External email/SMS/WhatsApp delivery requires configuring an outbound provider module.</p>
      </div></div>

    <?php elseif ($tab === 'data'): ?>
      <div class="card mb-4"><div class="card-header"><h3 class="card-title">Download my data</h3><span class="text-xs text-muted">One zip, CSV files, this workspace only</span></div>
        <div class="card-body">
          <p class="text-sm text-muted" style="margin:0 0 10px;">Every record this workspace holds - customers, leads, quotations, invoices, payments, expenses, products and tasks - as CSV files in a single zip. Your data stays yours; take a copy whenever you like.</p>
          <?php if ((string)($user['role_slug'] ?? '') === 'owner'): ?>
            <a href="<?= e(app_url('export.php')) ?>" class="btn btn-primary btn-sm"><?= icon('download', 15) ?> Download my data (.zip)</a>
          <?php else: ?>
            <span class="text-xs text-muted">Only the workspace Owner can download the full export.</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="card"><div class="card-header"><h3 class="card-title">Authorized Data Exports</h3></div>
        <div class="card-body flex flex-wrap gap-2">
          <a href="customers.php?export=csv" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export Customers CSV</a>
          <a href="invoices.php?export=csv" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export Invoices CSV</a>
          <a href="payments.php?export=csv" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export Payments CSV</a>
          <a href="expenses.php?export=csv" class="btn btn-outline btn-sm"><?= icon('download', 15) ?> Export Expenses CSV</a>
        </div>
      </div>

    <?php elseif ($tab === 'backup'): ?>
      <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">Create New Backup</h3><span class="text-xs text-muted">SHA-256 verified · API keys &amp; secrets excluded</span></div>
        <div class="card-body flex flex-wrap gap-2">
          <?php if (can('backup.create', $user)): ?>
            <?php foreach (['full' => 'Full Business Backup', 'database' => 'Database Backup', 'invoices' => 'Invoices & Payments Backup'] as $bt => $blbl): ?>
              <form method="post" style="margin:0;">
                <?= csrf_field() ?><input type="hidden" name="action" value="create_backup"><input type="hidden" name="backup_type" value="<?= e($bt) ?>">
                <button type="submit" class="btn btn-primary btn-sm"><?= icon('database', 15) ?> <?= e($blbl) ?></button>
              </form>
            <?php endforeach; ?>
          <?php else: ?><p class="text-muted mb-0">You do not have permission to create backups.</p><?php endif; ?>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Backup History</h3></div>
        <div class="table-wrap"><table class="data-table">
          <thead><tr><th>Filename</th><th>Type</th><th>Size</th><th>Created</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
          <tbody>
            <?php if (!$backups): ?><tr><td colspan="6" class="text-center text-muted" style="padding:24px;">No backups created yet.</td></tr>
            <?php else: foreach ($backups as $b): ?>
              <tr>
                <td class="font-mono text-xs"><?= e($b['filename']) ?></td>
                <td><span class="badge badge-info"><?= e(ucfirst((string)$b['backup_type'])) ?></span></td>
                <td><?= e(format_bytes((int)$b['size_bytes'])) ?></td>
                <td class="text-sm"><?= e(format_datetime($b['created_at'])) ?></td>
                <td><span class="badge <?= status_badge_class((string)$b['status']) ?>"><?= e(ucfirst((string)$b['status'])) ?></span></td>
                <td class="actions-cell">
                  <?php if (can('backup.create', $user)): ?>
                    <a href="download.php?type=backup&id=<?= (int)$b['id'] ?>" class="btn btn-sm btn-outline">Download</a>
                  <?php endif; ?>
                  <?php if (can('backup.restore', $user)): ?>
                    <form method="post" style="display:inline;" data-confirm="Restore this backup? A fresh recovery backup will be created automatically before restoring.">
                      <?= csrf_field() ?><input type="hidden" name="action" value="restore_backup"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-dark">Restore</button>
                    </form>
                  <?php endif; ?>
                  <?php if (can('backup.create', $user)): ?>
                    <form method="post" style="display:inline;" data-confirm="Delete this backup archive permanently?">
                      <?= csrf_field() ?><input type="hidden" name="action" value="delete_backup"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                      <button type="submit" class="icon-btn icon-btn-sm text-danger"><?= icon('trash', 14) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table></div>
      </div>

    <?php elseif ($tab === 'security'): ?>
      <div class="card"><div class="card-body">
        <h3 class="mb-3">Security Posture</h3>
        <div class="stat-row"><span>Password Hashing</span><span class="badge badge-success">password_hash() / Argon/Bcrypt</span></div>
        <div class="stat-row"><span>SQL Injection Defense</span><span class="badge badge-success">PDO Prepared Statements (EMULATE_PREPARES=false)</span></div>
        <div class="stat-row"><span>CSRF Protection</span><span class="badge badge-success">Enabled on all forms &amp; JSON APIs</span></div>
        <div class="stat-row"><span>Login Rate Limiting</span><span class="badge badge-success"><?= (int)app_config('security.max_login_attempts') ?> attempts / <?= (int)app_config('security.lockout_minutes') ?> min</span></div>
        <div class="stat-row"><span>AI API Key Encryption</span><span class="badge badge-success">AES-256-GCM at rest</span></div>
        <div class="stat-row"><span>Protected Storage</span><span class="badge badge-success">.htaccess Deny + auth download.php</span></div>
        <div class="stat-row"><span>AI Mutation Gate</span><span class="badge badge-success">Owner Approval Required</span></div>
      </div></div>

    <?php elseif ($tab === 'logs'): ?>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Activity &amp; Audit Logs (Latest 100)</h3></div>
        <div class="table-wrap"><table class="data-table">
          <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Summary</th><th>IP</th></tr></thead>
          <tbody>
            <?php foreach ($logs as $lg): ?>
              <tr>
                <td class="text-xs nowrap"><?= e(format_datetime($lg['created_at'])) ?></td>
                <td class="text-sm"><?= e($lg['actor_name'] ?: 'System') ?></td>
                <td class="font-mono text-xs"><?= e($lg['action']) ?></td>
                <td class="text-sm"><?= e($lg['summary']) ?></td>
                <td class="font-mono text-xs text-muted"><?= e($lg['ip_address']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>

    <?php elseif ($tab === 'demo'): ?>
      <div class="card mb-4">
        <div class="card-header"><h3 class="card-title">Remove Demo Data Only</h3><span class="badge badge-warning">Uses reliable is_demo = 1 flag</span></div>
        <div class="card-body">
          <p class="text-sm text-muted">Preview of explicitly flagged demo records currently in this workspace. Non-demo records, settings, and your Owner account are preserved.</p>
          <div class="grid grid-3 mb-4">
            <?php foreach ($demoCounts as $dc): ?>
              <div class="stat-row" style="border:1px solid var(--border);padding:8px 12px;border-radius:6px;">
                <span class="text-sm"><?= e($dc['label']) ?></span><strong><?= (int)$dc['count'] ?></strong>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if (is_owner($user)): ?>
            <form method="post" data-confirm="Remove all explicitly flagged demo records? Real business data and your Owner account will be preserved." data-confirm-title="Remove Demo Data" data-confirm-ok="Remove Demo Records">
              <?= csrf_field() ?><input type="hidden" name="action" value="remove_demo">
              <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash', 15) ?> Remove Demo Data</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <?php if (is_owner($user)): ?>
      <div class="card">
        <div class="card-header"><h3 class="card-title text-danger">Fresh Start / Workspace Reset</h3></div>
        <form method="post" class="card-body">
          <?= csrf_field() ?><input type="hidden" name="action" value="fresh_reset">
          <p class="text-sm text-muted">Clears all operational records (customers, leads, invoices, payments, expenses, tasks, quotations) while preserving your schema, settings, and Owner account. A recovery backup is automatically created first.</p>
          <div class="flex gap-2 items-center flex-wrap">
            <input type="text" name="confirm_phrase" class="form-control" style="max-width:220px;" placeholder="Type RESET to confirm" required>
            <button type="submit" class="btn btn-danger btn-sm">Execute Fresh Reset</button>
          </div>
        </form>
      </div>
      <?php endif; ?>

    <?php elseif ($tab === 'help'): ?>
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Help &amp; User Manual (20 Topics)</h3>
          <input type="search" id="helpSearchInput" class="form-control form-control-sm" style="max-width:260px;" placeholder="Search documentation...">
        </div>
        <div class="card-body flex flex-col gap-3">
          <?php foreach ($helpTopics as $idx => $ht): ?>
            <div class="help-doc-item" style="padding:12px 14px;border:1px solid var(--border);border-radius:var(--radius-sm);background:var(--bg-page);">
              <div class="font-semibold mb-1"><?= ($idx + 1) ?>. <?= e($ht[0]) ?></div>
              <p class="text-sm text-muted mb-0"><?= e($ht[1]) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

    <?php elseif ($tab === 'about'): ?>
      <div class="card"><div class="card-body">
        <h3 class="mb-3">About &amp; System Information</h3>
        <div class="stat-row"><span>Application</span><strong>Ideafluxstudio_crm v<?= e(app_config('app.version')) ?></strong></div>
        <div class="stat-row"><span>PHP Version</span><span class="font-mono"><?= e(PHP_VERSION) ?></span></div>
        <div class="stat-row"><span>Database</span><span class="font-mono"><?= e((string)DB::fetchValue('SELECT VERSION()', [], 'Unknown')) ?></span></div>
        <div class="stat-row"><span>Environment</span><span><?= e(app_config('app.env')) ?></span></div>
        <div class="stat-row"><span>Timezone</span><span><?= e(date_default_timezone_get()) ?></span></div>
        <div class="stat-row"><span>cURL / OpenSSL / Zlib</span><span><?= extension_loaded('curl') ? 'OK' : 'No' ?> / <?= extension_loaded('openssl') ? 'OK' : 'No' ?> / <?= extension_loaded('zlib') ? 'OK' : 'No' ?></span></div>
      </div></div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
