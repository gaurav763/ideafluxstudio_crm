<?php
/**
 * "Download my data": one zip with this workspace's records as CSV files.
 *
 * Owner only, and only ever the signed-in workspace's own rows: every query is scoped
 * by business_id, so a workspace can never download another tenant's data. Nothing here
 * writes to the database.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = auth_require();
if ((string)($user['role_slug'] ?? '') !== 'owner') {
    http_response_code(403);
    exit('Only the workspace Owner can download the workspace data.');
}

$bizId = (int)$user['business_id'];

/** table => [file name, columns in a sensible reading order] */
$tables = [
    'customers' => ['customers.csv', ['id', 'customer_type', 'full_name', 'company_name', 'primary_contact', 'email', 'mobile', 'alt_phone', 'billing_address', 'shipping_address', 'city', 'state', 'postal_code', 'country', 'gstin', 'pan', 'category', 'tags', 'notes', 'status', 'created_at', 'updated_at']],
    'leads' => ['leads.csv', ['id', 'title', 'contact_name', 'company_name', 'email', 'phone', 'source', 'stage', 'status', 'deal_value', 'expected_close_date', 'follow_up_date', 'lost_reason', 'notes', 'created_at', 'updated_at']],
    'quotations' => ['quotations.csv', ['id', 'quotation_number', 'customer_id', 'quotation_date', 'valid_until', 'tax_mode', 'place_of_supply', 'subtotal', 'discount_total', 'taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'tax_total', 'grand_total', 'status', 'notes', 'terms', 'created_at', 'updated_at']],
    'invoices' => ['invoices.csv', ['id', 'invoice_number', 'invoice_type', 'customer_id', 'quotation_id', 'invoice_date', 'due_date', 'place_of_supply', 'subtotal', 'discount_total', 'taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'tax_total', 'round_off', 'grand_total', 'amount_paid', 'balance_due', 'status', 'payment_terms', 'notes', 'created_at', 'updated_at']],
    'payments' => ['payments.csv', ['id', 'payment_number', 'customer_id', 'payment_date', 'amount', 'allocated_amount', 'method', 'reference_number', 'notes', 'status', 'created_at']],
    'expenses' => ['expenses.csv', ['id', 'category_id', 'expense_date', 'description', 'vendor', 'amount', 'method', 'reference_number', 'notes', 'created_at']],
    'products' => ['products.csv', ['id', 'item_type', 'name', 'sku', 'hsn_sac', 'category', 'description', 'unit', 'selling_price', 'cost_price', 'tax_rate', 'is_active', 'created_at', 'updated_at']],
    'tasks' => ['tasks.csv', ['id', 'title', 'description', 'priority', 'status', 'due_date', 'completed_at', 'customer_id', 'lead_id', 'created_at', 'updated_at']],
];

/** Build a zip (deflate) from [name => contents]; no extension needed. */
function export_zip(array $files): string
{
    $local = '';
    $central = '';
    $offset = 0;
    $count = 0;

    foreach ($files as $name => $data) {
        $crc = crc32($data);
        $compressed = gzdeflate($data, 6);
        if ($compressed === false) {
            $compressed = $data;
            $method = 0;
        } else {
            $method = 8;
        }
        $size = strlen($data);
        $csize = strlen($compressed);
        $nameLen = strlen($name);

        $header = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, 0, 0, $crc, $csize, $size, $nameLen, 0);
        $local .= $header . $name . $compressed;

        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $method, 0, 0, $crc, $csize, $size, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;

        $offset += strlen($header) + $nameLen + $csize;
        $count++;
    }

    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0);
    return $local . $central . $end;
}

$files = [];
foreach ($tables as $table => [$fileName, $columns]) {
    $select = implode(', ', array_map(static fn(string $c): string => '`' . $c . '`', $columns));
    $rows = DB::fetchAll("SELECT {$select} FROM `{$table}` WHERE business_id = ? ORDER BY id ASC", [$bizId]);

    $fh = fopen('php://temp', 'r+');
    fputcsv($fh, $columns, ',', '"', '\\');
    foreach ($rows as $row) {
        $line = [];
        foreach ($columns as $c) {
            $value = $row[$c] ?? '';
            $line[] = is_string($value) ? $value : (string)$value;
        }
        fputcsv($fh, $line, ',', '"', '\\');
    }
    rewind($fh);
    $files[$fileName] = (string)stream_get_contents($fh);
    fclose($fh);
}

$businessName = (string)DB::fetchValue('SELECT name FROM businesses WHERE id = ?', [$bizId], 'workspace');
$slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $businessName) ?: 'workspace');
$slug = trim($slug, '-') ?: 'workspace';
$stamp = date('Y-m-d');

$readme = "IdeaFlux CRM - workspace data export\n"
    . "Workspace: {$businessName}\n"
    . "Exported: " . date('Y-m-d H:i') . " (server time)\n"
    . "Exported by: " . (string)($user['email'] ?? '') . "\n\n"
    . "Each CSV is one table from this workspace only. Open them in Excel, Google Sheets\n"
    . "or any spreadsheet app. Amounts are in the currency the workspace records them in.\n";
$files['README.txt'] = $readme;

$zip = export_zip($files);

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="ideaflux-' . $slug . '-' . $stamp . '.zip"');
header('Content-Length: ' . strlen($zip));
header('Cache-Control: no-store');
echo $zip;
exit;
