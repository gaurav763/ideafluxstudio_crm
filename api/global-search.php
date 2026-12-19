<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = auth_require();
$bizId = (int)$user['business_id'];
$q = trim((string)($_GET['q'] ?? ''));

if (strlen($q) < 2) {
    json_response(['ok' => true, 'groups' => []]);
}

$like = '%' . $q . '%';
$groups = [];

if (can('customers.view', $user)) {
    $rows = DB::fetchAll(
        'SELECT id, full_name, company_name, city FROM customers WHERE business_id = ? AND archived_at IS NULL AND (full_name LIKE ? OR company_name LIKE ? OR email LIKE ? OR mobile LIKE ?) LIMIT 5',
        [$bizId, $like, $like, $like, $like]
    );
    if ($rows) {
        $groups[] = [
            'label' => 'Customers',
            'items' => array_map(static fn($r) => [
                'title' => $r['company_name'] ?: $r['full_name'],
                'meta'  => $r['city'] ?: 'Customer',
                'url'   => app_url('customer-view.php?id=' . $r['id']),
            ], $rows),
        ];
    }
}

if (can('invoices.view', $user)) {
    $rows = DB::fetchAll(
        'SELECT i.id, i.invoice_number, i.grand_total, i.status, c.full_name, c.company_name
         FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
         WHERE i.business_id = ? AND i.archived_at IS NULL AND (i.invoice_number LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?) LIMIT 5',
        [$bizId, $like, $like, $like]
    );
    if ($rows) {
        $groups[] = [
            'label' => 'Invoices',
            'items' => array_map(static fn($r) => [
                'title' => $r['invoice_number'] . ' — ' . ($r['company_name'] ?: $r['full_name']),
                'meta'  => format_money($r['grand_total']) . ' · ' . label_from_slug((string)$r['status']),
                'url'   => app_url('invoice-view.php?id=' . $r['id']),
            ], $rows),
        ];
    }
}

if (can('leads.view', $user)) {
    $rows = DB::fetchAll(
        'SELECT id, title, stage, deal_value FROM leads WHERE business_id = ? AND archived_at IS NULL AND (title LIKE ? OR contact_name LIKE ? OR company_name LIKE ?) LIMIT 4',
        [$bizId, $like, $like, $like]
    );
    if ($rows) {
        $groups[] = [
            'label' => 'Leads & Deals',
            'items' => array_map(static fn($r) => [
                'title' => $r['title'],
                'meta'  => ucfirst((string)$r['stage']) . ' · ' . format_money($r['deal_value']),
                'url'   => app_url('leads.php?view=list&q=' . urlencode($q)),
            ], $rows),
        ];
    }
}

if (can('products.view', $user)) {
    $rows = DB::fetchAll(
        'SELECT id, name, selling_price FROM products WHERE business_id = ? AND archived_at IS NULL AND (name LIKE ? OR sku LIKE ?) LIMIT 4',
        [$bizId, $like, $like]
    );
    if ($rows) {
        $groups[] = [
            'label' => 'Products & Services',
            'items' => array_map(static fn($r) => [
                'title' => $r['name'],
                'meta'  => format_money($r['selling_price']),
                'url'   => app_url('products.php?q=' . urlencode($q)),
            ], $rows),
        ];
    }
}

json_response(['ok' => true, 'groups' => $groups]);
