<?php
/**
 * Ideafluxstudio_crm — Realistic Demo Seed Script (CLI or one-time setup).
 * All demo records are explicitly flagged is_demo = 1 and internally reconciled.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/includes/bootstrap.php';
load_service('invoice-service');
load_service('payment-service');
load_service('quotation-service');
load_service('ai-service');
load_service('approval-service');

echo "Seeding Ideafluxstudio_crm v2.0...\n";

sync_permissions_catalog();

// Roles
DB::query("INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('owner', 'Owner', 'Full administrative & approval access', 1)");
DB::query("INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('manager', 'Manager', 'Permission-controlled staff role', 1)");
$ownerRoleId = (int)DB::fetchValue("SELECT id FROM roles WHERE slug = 'owner'");
$mgrRoleId = (int)DB::fetchValue("SELECT id FROM roles WHERE slug = 'manager'");

// Check if business already exists
$existingBiz = DB::fetchOne('SELECT id FROM businesses LIMIT 1');
if ($existingBiz) {
    echo "Database already initialized (business_id=" . $existingBiz['id'] . "). Skipping seed.\n";
    exit(0);
}

// 1. Demo Business Profile
$bizId = DB::insert(
    "INSERT INTO businesses (name, legal_name, owner_name, business_type, industry, tagline, website, email, phone, whatsapp,
        address_line1, city, state, postal_code, country, gst_status, gstin, pan,
        bank_name, bank_account_holder, bank_account_number, bank_ifsc, bank_branch, upi_id, payment_instructions, is_demo_mode, is_active)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'India', 'registered', ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)",
    [
        'Ideafluxstudio_crm (Demo)', 'Ideafluxstudio_crm', 'Aarav Mehta',
        'Private Limited', 'Digital Services & Consulting',
        'Smart CRM, Billing & Business Operations', 'https://ybt.example.com',
        'billing@ybt.demo', '+91 98200 11223', '+91 98200 11223',
        '402 Skyline Business Park, Andheri East', 'Mumbai', 'Maharashtra', '400069',
        '27AABCU9603R1ZM', 'AABCU9603R',
        'HDFC Bank', 'Ideafluxstudio_crm', '50200012345678', 'HDFC0000412', 'Andheri East', 'ybt@hdfcbank',
        'Please mention the invoice number in the NEFT/UPI remarks.',
    ]
);

// 2. Owner & Sample Manager Accounts
$ownerId = DB::insert(
    "INSERT INTO users (business_id, full_name, email, phone, password_hash, role_slug, job_title, is_active, is_demo)
     VALUES (?, 'Aarav Mehta', 'owner@ybt.demo', '+91 98200 11223', ?, 'owner', 'Managing Director', 1, 0)",
    [$bizId, password_hash('Owner@12345', PASSWORD_DEFAULT)]
);
DB::insert('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$ownerId, $ownerRoleId]);

$mgrId = DB::insert(
    "INSERT INTO users (business_id, full_name, email, phone, password_hash, role_slug, job_title, is_active, is_demo)
     VALUES (?, 'Priya Nair', 'manager@ybt.demo', '+91 98201 44556', ?, 'manager', 'Sales & Ops Manager', 1, 0)",
    [$bizId, password_hash('Manager@12345', PASSWORD_DEFAULT)]
);
DB::insert('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$mgrId, $mgrRoleId]);

// Grant safe operational permissions to demo Manager
$mgrPerms = [
    'dashboard.view', 'customers.view', 'customers.create', 'customers.edit',
    'leads.view', 'leads.create', 'leads.edit', 'leads.stage',
    'products.view', 'tasks.view', 'tasks.create', 'tasks.complete',
    'quotations.view', 'quotations.create', 'invoices.view', 'invoices.create', 'invoices.print',
    'payments.view', 'payments.record', 'expenses.view', 'reports.view',
    'ai.access', 'ai.search', 'ai.financial', 'ai.propose', 'settings.view',
];
foreach ($mgrPerms as $slug) {
    $pid = (int)DB::fetchValue('SELECT id FROM permissions WHERE slug = ?', [$slug], 0);
    if ($pid > 0) {
        DB::insert('INSERT IGNORE INTO user_permissions (user_id, permission_id, granted, granted_by) VALUES (?, ?, 1, ?)', [$mgrId, $pid, $ownerId]);
    }
}

// Initialize AI Policy & Default Prompt v1
AiService::getPolicy($bizId);
DB::insert(
    'INSERT INTO ai_prompt_versions (business_id, version_number, assistant_role, tone, language, system_prompt, is_active, edited_by)
     VALUES (?, 1, "Digital Business Manager", "concise_professional", "English", ?, 1, ?)',
    [$bizId, (string)app_defaults('ai_default_system_prompt'), $ownerId]
);

// 3. Customers (6 realistic Indian B2B/B2C accounts spanning 6 months)
$custData = [
    ['business', 'Rajesh Kulkarni', 'ABC Traders Pvt Ltd', 'rajesh@abctraders.demo', '+91 98111 22334', 'Pune', 'Maharashtra', '27AAECA1234F1Z5', 'Enterprise', '-150 days'],
    ['business', 'Sneha Deshmukh', 'Orion Retail Solutions', 'sneha@orionretail.demo', '+91 98222 33445', 'Mumbai', 'Maharashtra', '27AABCO5678G1Z2', 'Retail', '-120 days'],
    ['business', 'Vikram Sharma', 'Vertex Logistics', 'vikram@vertexlog.demo', '+91 98333 44556', 'Bengaluru', 'Karnataka', '29AABCV9012H1Z9', 'Logistics', '-95 days'],
    ['business', 'Ananya Patel', 'BrightPath Consulting', 'ananya@brightpath.demo', '+91 98444 55667', 'Ahmedabad', 'Gujarat', '24AABCB3456J1Z1', 'Consulting', '-65 days'],
    ['business', 'Karan Verma', 'Apex Digital Media', 'karan@apexmedia.demo', '+91 98555 66778', 'New Delhi', 'Delhi', '07AABCA7890K1Z8', 'Agency', '-35 days'],
    ['individual', 'Meera Iyer', null, 'meera.iyer@personal.demo', '+91 98666 77889', 'Chennai', 'Tamil Nadu', null, 'Freelance', '-12 days'],
];
$custIds = [];
foreach ($custData as $c) {
    $cid = DB::insert(
        "INSERT INTO customers (business_id, customer_type, full_name, company_name, email, mobile, billing_address, city, state, country, gstin, category, status, is_demo, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'India', ?, ?, 'active', 1, ?, ?)",
        [$bizId, $c[0], $c[1], $c[2], $c[3], $c[4], 'Commercial Complex, ' . $c[5], $c[5], $c[6], $c[7], $c[8], $ownerId, date('Y-m-d H:i:s', strtotime($c[9]))]
    );
    $custIds[] = $cid;
}

// 4. Products & Services
$prodData = [
    ['service', 'Website Design & Development', 'SRV-WEB', '998314', 'Web Services', 'Project', 45000.00, 18.00],
    ['service', 'Monthly SEO & Growth Retainer', 'SRV-SEO', '998311', 'Marketing', 'Month', 18000.00, 18.00],
    ['service', 'Brand Identity Package', 'SRV-BRD', '998391', 'Design', 'Package', 25000.00, 18.00],
    ['service', 'Business CRM Setup & Training', 'SRV-CRM', '998313', 'Software', 'Setup', 32000.00, 18.00],
    ['product', 'Managed Cloud Hosting (Annual)', 'PRD-HST', '998315', 'Hosting', 'Year', 12000.00, 18.00],
    ['service', 'Social Media Video Editing Pack', 'SRV-VID', '998392', 'Media', 'Pack', 15000.00, 18.00],
];
$prodIds = [];
foreach ($prodData as $p) {
    $prodIds[] = DB::insert(
        "INSERT INTO products (business_id, item_type, name, sku, hsn_sac, category, unit, selling_price, tax_rate, is_active, is_demo, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, ?)",
        [$bizId, $p[0], $p[1], $p[2], $p[3], $p[4], $p[5], $p[6], $p[7], $ownerId]
    );
}

// 5. Expense Categories & Multi-month Expenses
$catDefs = [
    ['Office Rent', '#075985'],
    ['Software & Cloud', '#0EA5E9'],
    ['Salaries & Contractors', '#16A34A'],
    ['Marketing & Ads', '#EAB308'],
    ['Travel & Operations', '#DC2626'],
];
$catIds = [];
foreach ($catDefs as $cd) {
    $catIds[] = DB::insert('INSERT INTO expense_categories (business_id, name, color, is_demo) VALUES (?, ?, ?, 1)', [$bizId, $cd[0], $cd[1]]);
}
for ($m = 5; $m >= 0; $m--) {
    $dt1 = date('Y-m-05', strtotime("-{$m} months"));
    $dt2 = date('Y-m-12', strtotime("-{$m} months"));
    $dt3 = date('Y-m-18', strtotime("-{$m} months"));
    DB::insert("INSERT INTO expenses (business_id, category_id, expense_date, description, vendor, amount, method, is_demo, created_by) VALUES (?, ?, ?, ?, 'Skyline Properties', 28000.00, 'bank_transfer', 1, ?)", [$bizId, $catIds[0], $dt1, 'Office Rent — ' . date('M Y', strtotime($dt1)), $ownerId]);
    DB::insert("INSERT INTO expenses (business_id, category_id, expense_date, description, vendor, amount, method, is_demo, created_by) VALUES (?, ?, ?, ?, 'AWS / Workspace', ?, 'card', 1, ?)", [$bizId, $catIds[1], $dt2, 'Cloud & SaaS Subscriptions', 6500 + ($m * 400), $ownerId]);
    DB::insert("INSERT INTO expenses (business_id, category_id, expense_date, description, vendor, amount, method, is_demo, created_by) VALUES (?, ?, ?, ?, 'Meta / Google Ads', ?, 'upi', 1, ?)", [$bizId, $catIds[3], $dt3, 'Lead Generation Campaigns', 11000 + ((5 - $m) * 1800), $ownerId]);
}

// 6. Invoices (spanning 6 months, fully reconciled payments, partial & overdue)
$invoicePlans = [
    [$custIds[0], date('Y-m-10', strtotime('-5 months')), date('Y-m-25', strtotime('-5 months')), 'gst_intra', [[$prodIds[0], 'Website Design & Development', 1, 45000, 18]], 'full'],
    [$custIds[1], date('Y-m-14', strtotime('-4 months')), date('Y-m-29', strtotime('-4 months')), 'gst_intra', [[$prodIds[2], 'Brand Identity Package', 1, 25000, 18], [$prodIds[4], 'Managed Cloud Hosting (Annual)', 1, 12000, 18]], 'full'],
    [$custIds[2], date('Y-m-08', strtotime('-3 months')), date('Y-m-23', strtotime('-3 months')), 'gst_inter', [[$prodIds[3], 'Business CRM Setup & Training', 1, 32000, 18], [$prodIds[1], 'Monthly SEO & Growth Retainer', 2, 18000, 18]], 'full'],
    [$custIds[0], date('Y-m-15', strtotime('-2 months')), date('Y-m-30', strtotime('-2 months')), 'gst_intra', [[$prodIds[1], 'Monthly SEO & Growth Retainer', 3, 18000, 18]], 'full'],
    [$custIds[3], date('Y-m-10', strtotime('-1 month')),  date('Y-m-25', strtotime('-1 month')),  'gst_inter', [[$prodIds[0], 'Website Design & Development', 1, 45000, 18], [$prodIds[5], 'Social Media Video Editing Pack', 2, 15000, 18]], 'partial'],
    [$custIds[4], date('Y-m-02', strtotime('-1 month')),  date('Y-m-17', strtotime('-1 month')),  'gst_inter', [[$prodIds[3], 'Business CRM Setup & Training', 1, 32000, 18]], 'unpaid'],
    [$custIds[1], date('Y-m-03'),                         date('Y-m-18'),                         'gst_intra', [[$prodIds[5], 'Social Media Video Editing Pack', 3, 15000, 18]], 'full'],
    [$custIds[2], date('Y-m-07'),                         date('Y-m-28'),                         'gst_inter', [[$prodIds[2], 'Brand Identity Package', 1, 25000, 18], [$prodIds[1], 'Monthly SEO & Growth Retainer', 1, 18000, 18]], 'partial'],
    [$custIds[5], date('Y-m-d'),                          date('Y-m-d', strtotime('+15 days')),   'gst_inter', [[$prodIds[4], 'Managed Cloud Hosting (Annual)', 1, 12000, 18]], 'unpaid'],
];

foreach ($invoicePlans as $ip) {
    $res = InvoiceService::save($bizId, $ownerId, [
        'invoice_type' => 'gst',
        'tax_mode'     => $ip[3],
        'customer_id'  => $ip[0],
        'invoice_date' => $ip[1],
        'due_date'     => $ip[2],
        'issue_now'    => 1,
        'payment_terms'=> 'Payment due within 15 days from invoice date.',
        'notes'        => 'Thank you for partnering with Ideafluxstudio_crm.',
        'is_demo'      => 1,
    ], array_map(static fn($ln) => [
        'product_id' => $ln[0], 'item_name' => $ln[1], 'quantity' => $ln[2], 'unit_price' => $ln[3], 'tax_rate' => $ln[4], 'unit' => 'Unit', 'discount_percent' => 0,
    ], $ip[4]));

    if ($res['ok']) {
        $inv = InvoiceService::get($bizId, (int)$res['id']);
        $grand = (float)$inv['grand_total'];
        if ($ip[5] === 'full') {
            $pRes = PaymentService::record($bizId, $ownerId, [
                'invoice_id' => (int)$inv['id'], 'customer_id' => $ip[0], 'amount' => $grand,
                'payment_date' => $ip[1], 'method' => 'bank_transfer', 'reference_number' => 'NEFT' . rand(100000, 999999),
            ]);
            if ($pRes['ok']) DB::query('UPDATE payments SET is_demo = 1 WHERE id = ?', [(int)$pRes['id']]);
        } elseif ($ip[5] === 'partial') {
            $part = round($grand * 0.45, 2);
            $pRes = PaymentService::record($bizId, $ownerId, [
                'invoice_id' => (int)$inv['id'], 'customer_id' => $ip[0], 'amount' => $part,
                'payment_date' => date('Y-m-d', strtotime($ip[1] . ' +5 days')), 'method' => 'upi', 'reference_number' => 'UPI' . rand(100000, 999999),
            ]);
            if ($pRes['ok']) DB::query('UPDATE payments SET is_demo = 1 WHERE id = ?', [(int)$pRes['id']]);
        }
    }
}
InvoiceService::syncOverdueStatuses($bizId);

// 7. Leads across pipeline stages
$leadDefs = [
    ['E-Commerce Redesign', 'Rohit Joshi', 'Kala Crafts', 'new', 'open', 85000, 'Website'],
    ['Annual Video Retainer', 'Neha Kapoor', 'FreshKart Foods', 'contacted', 'open', 120000, 'Referral'],
    ['CRM Implementation', 'Siddharth Rao', 'Metro Pharma', 'qualified', 'open', 65000, 'LinkedIn'],
    ['Brand Refresh Q1', 'Divya Menon', 'Solstice Homes', 'proposal', 'open', 95000, 'Google Ads'],
    ['Cloud Migration Package', 'Arjun Singh', 'FinEdge Advisory', 'negotiation', 'open', 150000, 'Partner'],
    ['Corporate Website Build', 'Rajesh Kulkarni', 'ABC Traders Pvt Ltd', 'won', 'won', 53100, 'Existing Client'],
    ['Legacy App Maintenance', 'Pooja Bhat', 'OldLine Corp', 'lost', 'lost', 40000, 'Cold Call'],
];
foreach ($leadDefs as $ld) {
    DB::insert(
        "INSERT INTO leads (business_id, title, contact_name, company_name, stage, status, deal_value, source, assigned_to, follow_up_date, is_demo, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 3 DAY), 1, ?)",
        [$bizId, $ld[0], $ld[1], $ld[2], $ld[3], $ld[4], $ld[5], $ld[6], $mgrId, $ownerId]
    );
}

// 8. Quotations
QuotationService::save($bizId, $ownerId, [
    'customer_id' => $custIds[3], 'quotation_date' => date('Y-m-d', strtotime('-10 days')),
    'valid_until' => date('Y-m-d', strtotime('+20 days')), 'tax_mode' => 'gst_inter', 'status' => 'sent',
], [['product_id' => $prodIds[3], 'item_name' => 'Business CRM Setup & Training', 'quantity' => 1, 'unit_price' => 32000, 'tax_rate' => 18]]);
DB::query('UPDATE quotations SET is_demo = 1 WHERE business_id = ?', [$bizId]);

QuotationService::save($bizId, $ownerId, [
    'customer_id' => $custIds[4], 'quotation_date' => date('Y-m-d', strtotime('-4 days')),
    'valid_until' => date('Y-m-d', strtotime('+26 days')), 'tax_mode' => 'gst_inter', 'status' => 'draft',
], [['product_id' => $prodIds[1], 'item_name' => 'Monthly SEO & Growth Retainer', 'quantity' => 3, 'unit_price' => 18000, 'tax_rate' => 18]]);
DB::query('UPDATE quotations SET is_demo = 1 WHERE business_id = ?', [$bizId]);

// 9. Tasks
$tasks = [
    ['Follow up on overdue invoice with Apex Digital Media', 'high', 'pending', date('Y-m-d', strtotime('-1 day')), $custIds[4]],
    ['Send final proposal to Solstice Homes', 'urgent', 'in_progress', date('Y-m-d'), $custIds[1]],
    ['Quarterly GST reconciliation review', 'medium', 'pending', date('Y-m-d', strtotime('+5 days')), null],
    ['Onboarding call with Meera Iyer', 'low', 'completed', date('Y-m-d', strtotime('-3 days')), $custIds[5]],
];
foreach ($tasks as $t) {
    DB::insert(
        "INSERT INTO tasks (business_id, title, priority, status, due_date, assigned_to, customer_id, is_demo, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)",
        [$bizId, $t[0], $t[1], $t[2], $t[3], $mgrId, $t[4], $ownerId]
    );
}

// 10. Notifications
DB::insert("INSERT INTO notifications (business_id, user_id, type, title, message, link_url, is_demo) VALUES (?, NULL, 'overdue', 'Overdue Invoice Alert', 'Apex Digital Media has an unpaid invoice past due date.', 'invoices.php?status=overdue', 1)", [$bizId]);
DB::insert("INSERT INTO notifications (business_id, user_id, type, title, message, link_url, is_demo) VALUES (?, NULL, 'info', 'Welcome to Ideafluxstudio_crm', 'Your demo workspace is ready. Review Settings -> Help & Manual anytime.', 'settings.php?tab=help', 1)", [$bizId]);

echo "Seed complete!\n";
echo "Owner login:   owner@ybt.demo / Owner@12345\n";
echo "Manager login: manager@ybt.demo / Manager@12345\n";
