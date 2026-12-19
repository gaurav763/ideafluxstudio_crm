<?php
/**
 * Authenticated, permission-checked, path-safe download handler for protected /storage files.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$user = auth_require();
$bizId = (int)$user['business_id'];
$type = (string)($_GET['type'] ?? '');

if ($type === 'logo') {
    $file = sanitize_filename((string)($_GET['f'] ?? ''));
    $path = resolve_safe_storage_path((string)app_config('storage.uploads'), $file);
    if (!$path || !is_file($path)) {
        http_response_code(404);
        exit('Not found');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Cache-Control: private, max-age=3600');
    readfile($path);
    exit;
}

if ($type === 'backup') {
    require_permission('backup.create');
    $id = safe_int($_GET['id'] ?? 0);
    $rec = DB::fetchOne('SELECT * FROM backup_records WHERE id = ? AND business_id = ?', [$id, $bizId]);
    if (!$rec) {
        http_response_code(404);
        exit('Backup not found');
    }
    $path = resolve_safe_storage_path((string)app_config('storage.backups'), (string)$rec['filename']);
    if (!$path || !is_file($path)) {
        http_response_code(404);
        exit('Backup file missing');
    }
    log_activity($bizId, (int)$user['id'], 'backup.downloaded', 'Downloaded backup ' . $rec['filename'], 'backup', $id);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . sanitize_filename((string)$rec['filename']) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($type === 'file') {
    $id = safe_int($_GET['id'] ?? 0);
    $rec = DB::fetchOne('SELECT * FROM files WHERE id = ? AND business_id = ?', [$id, $bizId]);
    if (!$rec) {
        http_response_code(404);
        exit('File not found');
    }
    if ($rec['category'] === 'receipt') {
        require_permission('expenses.view');
    }
    $baseDir = match ($rec['category']) {
        'invoice_pdf' => (string)app_config('storage.invoices'),
        'export'      => (string)app_config('storage.exports'),
        'backup'      => (string)app_config('storage.backups'),
        default       => (string)app_config('storage.uploads'),
    };
    $path = resolve_safe_storage_path($baseDir, (string)$rec['stored_name']);
    if (!$path || !is_file($path)) {
        http_response_code(404);
        exit('File missing');
    }
    header('Content-Type: ' . ($rec['mime_type'] ?: 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . sanitize_filename((string)$rec['original_name']) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($type === 'invoice_pdf') {
    require_permission('invoices.print');
    load_service('invoice-service');
    load_service('pdf-service');
    $id = safe_int($_GET['id'] ?? 0);
    $inv = InvoiceService::get($bizId, $id);
    if (!$inv) {
        http_response_code(404);
        exit('Invoice not found');
    }
    $pdfBytes = PdfService::renderInvoicePdf($inv);
    $fname = sanitize_filename($inv['invoice_number'] . '.pdf');
    log_activity($bizId, (int)$user['id'], 'invoice.pdf_downloaded', 'Downloaded PDF for ' . $inv['invoice_number'], 'invoice', $id);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('X-Content-Type-Options: nosniff');
    echo $pdfBytes;
    exit;
}

if ($type === 'quotation_pdf') {
    require_permission('quotations.view');
    load_service('quotation-service');
    load_service('pdf-service');
    $id = safe_int($_GET['id'] ?? 0);
    $q = QuotationService::get($bizId, $id);
    if (!$q) {
        http_response_code(404);
        exit('Quotation not found');
    }
    $pdfBytes = PdfService::renderQuotationPdf($q);
    $fname = sanitize_filename($q['quotation_number'] . '.pdf');
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . strlen($pdfBytes));
    header('X-Content-Type-Options: nosniff');
    echo $pdfBytes;
    exit;
}

http_response_code(400);
exit('Invalid download request');
