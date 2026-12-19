<?php
/**
 * Invoice Engine — server-side calculations, GST handling, snapshots, issue/void workflows.
 * Browser-supplied totals are never trusted.
 */

declare(strict_types=1);

final class InvoiceService
{
    public static function snapshotBusiness(array $biz): array
    {
        return [
            'name'                => $biz['name'] ?? '',
            'legal_name'          => $biz['legal_name'] ?? '',
            'tagline'             => $biz['tagline'] ?? '',
            'logo_path'           => $biz['logo_path'] ?? '',
            'email'               => $biz['email'] ?? '',
            'phone'               => $biz['phone'] ?? '',
            'website'             => $biz['website'] ?? '',
            'address_line1'       => $biz['address_line1'] ?? '',
            'address_line2'       => $biz['address_line2'] ?? '',
            'city'                => $biz['city'] ?? '',
            'state'               => $biz['state'] ?? '',
            'postal_code'         => $biz['postal_code'] ?? '',
            'country'             => $biz['country'] ?? 'India',
            'gstin'               => $biz['gstin'] ?? '',
            'pan'                 => $biz['pan'] ?? '',
            'bank_name'           => $biz['bank_name'] ?? '',
            'bank_account_holder' => $biz['bank_account_holder'] ?? '',
            'bank_account_number' => $biz['bank_account_number'] ?? '',
            'bank_ifsc'           => $biz['bank_ifsc'] ?? '',
            'bank_branch'         => $biz['bank_branch'] ?? '',
            'upi_id'              => $biz['upi_id'] ?? '',
            'payment_instructions'=> $biz['payment_instructions'] ?? '',
        ];
    }

    public static function snapshotCustomer(array $cust): array
    {
        return [
            'full_name'       => $cust['full_name'] ?? '',
            'company_name'    => $cust['company_name'] ?? '',
            'email'           => $cust['email'] ?? '',
            'mobile'          => $cust['mobile'] ?? '',
            'billing_address' => $cust['billing_address'] ?? '',
            'city'            => $cust['city'] ?? '',
            'state'           => $cust['state'] ?? '',
            'postal_code'     => $cust['postal_code'] ?? '',
            'country'         => $cust['country'] ?? 'India',
            'gstin'           => $cust['gstin'] ?? '',
            'pan'             => $cust['pan'] ?? '',
        ];
    }

    public static function calculateLines(array $rawItems, string $taxMode): array
    {
        $lines = [];
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxableTotal = 0.0;
        $cgstTotal = 0.0;
        $sgstTotal = 0.0;
        $igstTotal = 0.0;

        foreach ($rawItems as $row) {
            $name = trim((string)($row['item_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = max(0.0, (float)($row['quantity'] ?? 0));
            $price = max(0.0, (float)($row['unit_price'] ?? 0));
            if ($qty <= 0) {
                continue;
            }
            $discPct = min(100.0, max(0.0, (float)($row['discount_percent'] ?? 0)));
            $taxRate = $taxMode === 'non_gst' ? 0.0 : min(100.0, max(0.0, (float)($row['tax_rate'] ?? 0)));

            $gross = round($qty * $price, 2);
            $discAmt = round($gross * ($discPct / 100.0), 2);
            $taxable = round($gross - $discAmt, 2);

            $cgst = 0.0;
            $sgst = 0.0;
            $igst = 0.0;
            if ($taxMode === 'gst_intra') {
                $cgst = round($taxable * ($taxRate / 200.0), 2);
                $sgst = round($taxable * ($taxRate / 200.0), 2);
            } elseif ($taxMode === 'gst_inter') {
                $igst = round($taxable * ($taxRate / 100.0), 2);
            }
            $taxAmt = round($cgst + $sgst + $igst, 2);
            $lineTotal = round($taxable + $taxAmt, 2);

            $subtotal += $gross;
            $discountTotal += $discAmt;
            $taxableTotal += $taxable;
            $cgstTotal += $cgst;
            $sgstTotal += $sgst;
            $igstTotal += $igst;

            $lines[] = [
                'product_id'       => !empty($row['product_id']) ? (int)$row['product_id'] : null,
                'item_name'        => $name,
                'description'      => trim((string)($row['description'] ?? '')) ?: null,
                'hsn_sac'          => trim((string)($row['hsn_sac'] ?? '')) ?: null,
                'quantity'         => round($qty, 3),
                'unit'             => trim((string)($row['unit'] ?? 'Unit')) ?: 'Unit',
                'unit_price'       => round($price, 2),
                'discount_percent' => round($discPct, 2),
                'discount_amount'  => $discAmt,
                'taxable_amount'   => $taxable,
                'tax_rate'         => round($taxRate, 2),
                'cgst_amount'      => $cgst,
                'sgst_amount'      => $sgst,
                'igst_amount'      => $igst,
                'tax_amount'       => $taxAmt,
                'line_total'       => $lineTotal,
            ];
        }

        if (!$lines) {
            return ['ok' => false, 'error' => 'Please add at least one valid line item with quantity greater than 0.'];
        }

        $taxTotal = round($cgstTotal + $sgstTotal + $igstTotal, 2);
        $rawGrand = round($taxableTotal + $taxTotal, 2);
        $grand = round($rawGrand, 2);

        return [
            'ok'             => true,
            'lines'          => $lines,
            'subtotal'       => round($subtotal, 2),
            'discount_total' => round($discountTotal, 2),
            'taxable_total'  => round($taxableTotal, 2),
            'cgst_total'     => round($cgstTotal, 2),
            'sgst_total'     => round($sgstTotal, 2),
            'igst_total'     => round($igstTotal, 2),
            'tax_total'      => $taxTotal,
            'round_off'      => round($grand - $rawGrand, 2),
            'grand_total'    => $grand,
        ];
    }

    public static function get(int $bizId, int $id): ?array
    {
        $inv = DB::fetchOne(
            'SELECT i.*, c.full_name AS customer_name, c.company_name AS customer_company, c.email AS customer_email, c.mobile AS customer_mobile
             FROM invoices i
             INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.id = ? AND i.business_id = ?',
            [$id, $bizId]
        );
        if (!$inv) {
            return null;
        }
        $inv['items'] = DB::fetchAll('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order ASC, id ASC', [$id]);
        $inv['payments'] = DB::fetchAll(
            'SELECT pa.id AS allocation_id, pa.amount AS allocated_amount, p.id AS payment_id, p.payment_number, p.payment_date, p.method, p.reference_number, p.status
             FROM payment_allocations pa
             INNER JOIN payments p ON p.id = pa.payment_id
             WHERE pa.invoice_id = ?
             ORDER BY p.payment_date DESC, p.id DESC',
            [$id]
        );
        $inv['business_snapshot'] = $inv['business_snapshot_json'] ? json_decode((string)$inv['business_snapshot_json'], true) : [];
        $inv['customer_snapshot'] = $inv['customer_snapshot_json'] ? json_decode((string)$inv['customer_snapshot_json'], true) : [];
        return $inv;
    }

    public static function save(int $bizId, int $userId, array $header, array $rawItems, ?int $existingId = null): array
    {
        if ($existingId && $existingId > 0) {
            $cur = DB::fetchOne('SELECT status FROM invoices WHERE id = ? AND business_id = ?', [$existingId, $bizId]);
            if (!$cur) {
                return ['ok' => false, 'error' => 'Invoice not found.'];
            }
            if ($cur['status'] !== 'draft') {
                return ['ok' => false, 'error' => 'Issued invoices cannot be edited directly. Use void or create a credit note instead.'];
            }
        }

        $customerId = (int)($header['customer_id'] ?? 0);
        $customer = DB::fetchOne('SELECT * FROM customers WHERE id = ? AND business_id = ?', [$customerId, $bizId]);
        if (!$customer) {
            return ['ok' => false, 'error' => 'Please select a valid customer.'];
        }
        $biz = DB::fetchOne('SELECT * FROM businesses WHERE id = ?', [$bizId]);
        if (!$biz) {
            return ['ok' => false, 'error' => 'Business profile not found.'];
        }

        $invType = in_array($header['invoice_type'] ?? '', ['standard', 'gst', 'non_gst', 'proforma', 'credit_note'], true) ? $header['invoice_type'] : 'gst';
        $taxMode = $invType === 'non_gst' ? 'non_gst' : (in_array($header['tax_mode'] ?? '', ['gst_intra', 'gst_inter', 'non_gst'], true) ? $header['tax_mode'] : 'gst_intra');

        $calc = self::calculateLines($rawItems, $taxMode);
        if (!$calc['ok']) {
            return $calc;
        }

        $invDate = trim((string)($header['invoice_date'] ?? date('Y-m-d')));
        $dueDate = trim((string)($header['due_date'] ?? '')) ?: null;
        $issueNow = !empty($header['issue_now']) || ($header['status'] ?? '') === 'issued';
        $status = $issueNow ? 'issued' : 'draft';
        $reg = regional_config($bizId);
        $bizSnap = json_encode(self::snapshotBusiness($biz), JSON_UNESCAPED_UNICODE);
        $custSnap = json_encode(self::snapshotCustomer($customer), JSON_UNESCAPED_UNICODE);

        $id = DB::transaction(function () use ($bizId, $userId, $existingId, $invType, $taxMode, $customerId, $invDate, $dueDate, $header, $reg, $calc, $status, $issueNow, $bizSnap, $custSnap): int {
            if ($existingId && $existingId > 0) {
                DB::query(
                    'UPDATE invoices SET invoice_type=?, tax_mode=?, customer_id=?, invoice_date=?, due_date=?, place_of_supply=?,
                        subtotal=?, discount_total=?, taxable_total=?, cgst_total=?, sgst_total=?, igst_total=?, tax_total=?, round_off=?, grand_total=?,
                        balance_due=?, status=?, issued_at=?, payment_terms=?, notes=?, footer_text=?, business_snapshot_json=?, customer_snapshot_json=?
                     WHERE id=? AND business_id=?',
                    [
                        $invType, $taxMode, $customerId, $invDate, $dueDate, trim((string)($header['place_of_supply'] ?? '')) ?: null,
                        $calc['subtotal'], $calc['discount_total'], $calc['taxable_total'], $calc['cgst_total'], $calc['sgst_total'], $calc['igst_total'], $calc['tax_total'], $calc['round_off'], $calc['grand_total'],
                        $calc['grand_total'], $status, $issueNow ? date('Y-m-d H:i:s') : null,
                        trim((string)($header['payment_terms'] ?? '')) ?: null, trim((string)($header['notes'] ?? '')) ?: null, trim((string)($header['footer_text'] ?? '')) ?: null,
                        $bizSnap, $custSnap, $existingId, $bizId,
                    ]
                );
                DB::query('DELETE FROM invoice_items WHERE invoice_id = ?', [$existingId]);
                $invId = $existingId;
            } else {
                $prefixType = $invType === 'credit_note' ? 'invoice' : 'invoice';
                $invNum = trim((string)($header['invoice_number'] ?? '')) ?: next_document_number($bizId, $prefixType);
                $invId = DB::insert(
                    'INSERT INTO invoices (business_id, invoice_number, invoice_type, tax_mode, customer_id, quotation_id, parent_invoice_id,
                        invoice_date, due_date, place_of_supply, currency_code,
                        subtotal, discount_total, taxable_total, cgst_total, sgst_total, igst_total, tax_total, round_off, grand_total,
                        amount_paid, credit_applied, balance_due, status, issued_at, payment_terms, notes, footer_text,
                        business_snapshot_json, customer_snapshot_json, is_demo, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, 0.00, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $bizId, $invNum, $invType, $taxMode, $customerId,
                        !empty($header['quotation_id']) ? (int)$header['quotation_id'] : null,
                        !empty($header['parent_invoice_id']) ? (int)$header['parent_invoice_id'] : null,
                        $invDate, $dueDate, trim((string)($header['place_of_supply'] ?? '')) ?: null, (string)($reg['currency_code'] ?? 'INR'),
                        $calc['subtotal'], $calc['discount_total'], $calc['taxable_total'], $calc['cgst_total'], $calc['sgst_total'], $calc['igst_total'], $calc['tax_total'], $calc['round_off'], $calc['grand_total'],
                        $calc['grand_total'], $status, $issueNow ? date('Y-m-d H:i:s') : null,
                        trim((string)($header['payment_terms'] ?? '')) ?: null, trim((string)($header['notes'] ?? '')) ?: null, trim((string)($header['footer_text'] ?? '')) ?: null,
                        $bizSnap, $custSnap, !empty($header['is_demo']) ? 1 : 0, $userId,
                    ]
                );
            }

            foreach ($calc['lines'] as $idx => $ln) {
                DB::insert(
                    'INSERT INTO invoice_items (invoice_id, product_id, item_name, description, hsn_sac, quantity, unit, unit_price,
                        discount_percent, discount_amount, taxable_amount, tax_rate, cgst_amount, sgst_amount, igst_amount, tax_amount, line_total, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $invId, $ln['product_id'], $ln['item_name'], $ln['description'], $ln['hsn_sac'],
                        $ln['quantity'], $ln['unit'], $ln['unit_price'],
                        $ln['discount_percent'], $ln['discount_amount'], $ln['taxable_amount'], $ln['tax_rate'],
                        $ln['cgst_amount'], $ln['sgst_amount'], $ln['igst_amount'], $ln['tax_amount'], $ln['line_total'], $idx,
                    ]
                );
            }

            return $invId;
        });

        self::refreshStatus($bizId, $id);
        log_activity($bizId, $userId, $issueNow ? 'invoice.issued' : ($existingId ? 'invoice.updated' : 'invoice.created'), ($issueNow ? 'Issued' : 'Saved draft') . ' invoice #' . $id, 'invoice', $id);
        return ['ok' => true, 'id' => $id];
    }

    public static function issue(int $bizId, int $userId, int $id): array
    {
        $inv = DB::fetchOne('SELECT i.* FROM invoices i WHERE i.id = ? AND i.business_id = ?', [$id, $bizId]);
        if (!$inv) {
            return ['ok' => false, 'error' => 'Invoice not found.'];
        }
        if ($inv['status'] !== 'draft') {
            return ['ok' => false, 'error' => 'Only draft invoices can be issued.'];
        }
        $biz = DB::fetchOne('SELECT * FROM businesses WHERE id = ?', [$bizId]);
        $cust = DB::fetchOne('SELECT * FROM customers WHERE id = ? AND business_id = ?', [(int)$inv['customer_id'], $bizId]);
        DB::query(
            'UPDATE invoices SET status = "issued", issued_at = NOW(), business_snapshot_json = ?, customer_snapshot_json = ? WHERE id = ? AND business_id = ?',
            [json_encode(self::snapshotBusiness($biz ?: []), JSON_UNESCAPED_UNICODE), json_encode(self::snapshotCustomer($cust ?: []), JSON_UNESCAPED_UNICODE), $id, $bizId]
        );
        self::refreshStatus($bizId, $id);
        log_activity($bizId, $userId, 'invoice.issued', 'Issued invoice ' . $inv['invoice_number'], 'invoice', $id);
        return ['ok' => true];
    }

    public static function voidInvoice(int $bizId, int $userId, int $id, string $reason): array
    {
        $inv = DB::fetchOne('SELECT * FROM invoices WHERE id = ? AND business_id = ?', [$id, $bizId]);
        if (!$inv) {
            return ['ok' => false, 'error' => 'Invoice not found.'];
        }
        if ($inv['status'] === 'void') {
            return ['ok' => false, 'error' => 'Invoice is already void.'];
        }
        if ((float)$inv['amount_paid'] > 0.009) {
            return ['ok' => false, 'error' => 'Cannot void an invoice with recorded payments. Please reverse the payment(s) first.'];
        }
        DB::query(
            'UPDATE invoices SET status = "void", balance_due = 0.00, voided_at = NOW(), void_reason = ? WHERE id = ? AND business_id = ?',
            [trim($reason) ?: 'Voided by user', $id, $bizId]
        );
        log_activity($bizId, $userId, 'invoice.voided', 'Voided invoice ' . $inv['invoice_number'] . ': ' . $reason, 'invoice', $id);
        return ['ok' => true];
    }

    public static function refreshStatus(int $bizId, int $invoiceId): void
    {
        $inv = DB::fetchOne('SELECT id, grand_total, credit_applied, due_date, status FROM invoices WHERE id = ? AND business_id = ?', [$invoiceId, $bizId]);
        if (!$inv || in_array($inv['status'], ['draft', 'void'], true)) {
            return;
        }
        $paid = (float)DB::fetchValue(
            'SELECT COALESCE(SUM(pa.amount), 0)
             FROM payment_allocations pa
             INNER JOIN payments p ON p.id = pa.payment_id
             WHERE pa.invoice_id = ? AND p.status = "recorded"',
            [$invoiceId],
            0.0
        );
        $grand = (float)$inv['grand_total'];
        $credit = (float)$inv['credit_applied'];
        $balance = max(0.0, round($grand - $paid - $credit, 2));

        if ($balance <= 0.009 && $grand > 0) {
            $newStatus = 'paid';
        } elseif ($paid > 0.009) {
            $newStatus = 'partial';
        } elseif ($inv['due_date'] && strtotime((string)$inv['due_date']) < strtotime(date('Y-m-d'))) {
            $newStatus = 'overdue';
        } else {
            $newStatus = 'issued';
        }

        DB::query(
            'UPDATE invoices SET amount_paid = ?, balance_due = ?, status = ? WHERE id = ? AND business_id = ?',
            [round($paid, 2), $balance, $newStatus, $invoiceId, $bizId]
        );
    }

    public static function syncOverdueStatuses(int $bizId): void
    {
        DB::query(
            "UPDATE invoices SET status = 'overdue'
             WHERE business_id = ? AND status = 'issued' AND balance_due > 0 AND due_date IS NOT NULL AND due_date < CURDATE() AND archived_at IS NULL",
            [$bizId]
        );
    }
}
