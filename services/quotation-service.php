<?php
/**
 * Quotation calculation, CRUD, and conversion-to-invoice service.
 */

declare(strict_types=1);

final class QuotationService
{
    public static function get(int $bizId, int $id): ?array
    {
        $q = DB::fetchOne(
            'SELECT q.*, c.full_name AS customer_name, c.company_name AS customer_company, c.email AS customer_email, c.mobile AS customer_mobile
             FROM quotations q
             INNER JOIN customers c ON c.id = q.customer_id
             WHERE q.id = ? AND q.business_id = ?',
            [$id, $bizId]
        );
        if (!$q) {
            return null;
        }
        $q['items'] = DB::fetchAll('SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order ASC, id ASC', [$id]);
        $q['business_snapshot'] = $q['business_snapshot_json'] ? json_decode((string)$q['business_snapshot_json'], true) : [];
        $q['customer_snapshot'] = $q['customer_snapshot_json'] ? json_decode((string)$q['customer_snapshot_json'], true) : [];
        return $q;
    }

    public static function save(int $bizId, int $userId, array $header, array $items, ?int $existingId = null): array
    {
        load_service('invoice-service');
        $customerId = (int)($header['customer_id'] ?? 0);
        $customer = DB::fetchOne('SELECT * FROM customers WHERE id = ? AND business_id = ?', [$customerId, $bizId]);
        if (!$customer) {
            return ['ok' => false, 'error' => 'Please select a valid customer.'];
        }
        $biz = DB::fetchOne('SELECT * FROM businesses WHERE id = ?', [$bizId]);
        if (!$biz) {
            return ['ok' => false, 'error' => 'Business profile not found.'];
        }

        $taxMode = in_array($header['tax_mode'] ?? '', ['gst_intra', 'gst_inter', 'non_gst'], true) ? $header['tax_mode'] : 'gst_intra';
        $calc = InvoiceService::calculateLines($items, $taxMode);
        if (!$calc['ok']) {
            return $calc;
        }

        $quoteDate = trim((string)($header['quotation_date'] ?? date('Y-m-d')));
        $validUntil = trim((string)($header['valid_until'] ?? '')) ?: null;
        $status = in_array($header['status'] ?? '', ['draft', 'sent', 'accepted', 'rejected', 'expired'], true) ? $header['status'] : 'draft';
        $reg = regional_config($bizId);
        $bizSnap = json_encode(InvoiceService::snapshotBusiness($biz), JSON_UNESCAPED_UNICODE);
        $custSnap = json_encode(InvoiceService::snapshotCustomer($customer), JSON_UNESCAPED_UNICODE);

        $id = DB::transaction(function () use ($bizId, $userId, $existingId, $customerId, $quoteDate, $validUntil, $taxMode, $header, $reg, $calc, $status, $bizSnap, $custSnap): int {
            if ($existingId && $existingId > 0) {
                DB::query(
                    'UPDATE quotations SET customer_id=?, quotation_date=?, valid_until=?, tax_mode=?, place_of_supply=?,
                        subtotal=?, discount_total=?, taxable_total=?, cgst_total=?, sgst_total=?, igst_total=?, tax_total=?, grand_total=?,
                        status=?, notes=?, terms=?, business_snapshot_json=?, customer_snapshot_json=?
                     WHERE id=? AND business_id=?',
                    [
                        $customerId, $quoteDate, $validUntil, $taxMode, trim((string)($header['place_of_supply'] ?? '')) ?: null,
                        $calc['subtotal'], $calc['discount_total'], $calc['taxable_total'], $calc['cgst_total'], $calc['sgst_total'], $calc['igst_total'], $calc['tax_total'], $calc['grand_total'],
                        $status, trim((string)($header['notes'] ?? '')) ?: null, trim((string)($header['terms'] ?? '')) ?: null,
                        $bizSnap, $custSnap, $existingId, $bizId,
                    ]
                );
                DB::query('DELETE FROM quotation_items WHERE quotation_id = ?', [$existingId]);
                $qid = $existingId;
            } else {
                $qNum = trim((string)($header['quotation_number'] ?? '')) ?: next_document_number($bizId, 'quotation');
                $qid = DB::insert(
                    'INSERT INTO quotations (business_id, quotation_number, customer_id, quotation_date, valid_until, tax_mode, place_of_supply, currency_code,
                        subtotal, discount_total, taxable_total, cgst_total, sgst_total, igst_total, tax_total, grand_total,
                        status, notes, terms, business_snapshot_json, customer_snapshot_json, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $bizId, $qNum, $customerId, $quoteDate, $validUntil, $taxMode, trim((string)($header['place_of_supply'] ?? '')) ?: null, (string)($reg['currency_code'] ?? 'INR'),
                        $calc['subtotal'], $calc['discount_total'], $calc['taxable_total'], $calc['cgst_total'], $calc['sgst_total'], $calc['igst_total'], $calc['tax_total'], $calc['grand_total'],
                        $status, trim((string)($header['notes'] ?? '')) ?: null, trim((string)($header['terms'] ?? '')) ?: null,
                        $bizSnap, $custSnap, $userId,
                    ]
                );
            }

            foreach ($calc['lines'] as $idx => $ln) {
                DB::insert(
                    'INSERT INTO quotation_items (quotation_id, product_id, item_name, description, hsn_sac, quantity, unit, unit_price,
                        discount_percent, discount_amount, taxable_amount, tax_rate, cgst_amount, sgst_amount, igst_amount, tax_amount, line_total, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $qid, $ln['product_id'], $ln['item_name'], $ln['description'], $ln['hsn_sac'],
                        $ln['quantity'], $ln['unit'], $ln['unit_price'],
                        $ln['discount_percent'], $ln['discount_amount'], $ln['taxable_amount'], $ln['tax_rate'],
                        $ln['cgst_amount'], $ln['sgst_amount'], $ln['igst_amount'], $ln['tax_amount'], $ln['line_total'], $idx,
                    ]
                );
            }

            return $qid;
        });

        log_activity($bizId, $userId, $existingId ? 'quotation.updated' : 'quotation.created', ($existingId ? 'Updated' : 'Created') . ' quotation #' . $id, 'quotation', $id);
        return ['ok' => true, 'id' => $id];
    }

    public static function convertToInvoice(int $bizId, int $userId, int $quoteId): array
    {
        load_service('invoice-service');
        $q = self::get($bizId, $quoteId);
        if (!$q) {
            return ['ok' => false, 'error' => 'Quotation not found.'];
        }
        if ($q['status'] === 'converted' && !empty($q['converted_invoice_id'])) {
            return ['ok' => false, 'error' => 'This quotation has already been converted to an invoice.'];
        }

        $invSettings = get_business_settings_group($bizId, 'invoice', app_defaults('invoice'));
        $dueDays = max(0, (int)($invSettings['due_days'] ?? 15));

        $invHeader = [
            'invoice_type'    => $q['tax_mode'] === 'non_gst' ? 'non_gst' : 'gst',
            'tax_mode'        => $q['tax_mode'],
            'customer_id'     => (int)$q['customer_id'],
            'quotation_id'    => $quoteId,
            'invoice_date'    => date('Y-m-d'),
            'due_date'        => date('Y-m-d', strtotime("+{$dueDays} days")),
            'place_of_supply' => $q['place_of_supply'],
            'payment_terms'   => $q['terms'] ?: ($invSettings['payment_terms'] ?? ''),
            'notes'           => $q['notes'] ?: ($invSettings['default_notes'] ?? ''),
            'footer_text'     => $invSettings['footer_text'] ?? '',
            'status'          => 'draft',
        ];

        $res = InvoiceService::save($bizId, $userId, $invHeader, $q['items']);
        if (!$res['ok']) {
            return $res;
        }

        DB::query('UPDATE quotations SET status = "converted", converted_invoice_id = ? WHERE id = ? AND business_id = ?', [(int)$res['id'], $quoteId, $bizId]);
        log_activity($bizId, $userId, 'quotation.converted', 'Converted quotation ' . $q['quotation_number'] . ' to invoice #' . $res['id'], 'quotation', $quoteId);
        return ['ok' => true, 'invoice_id' => (int)$res['id']];
    }
}
