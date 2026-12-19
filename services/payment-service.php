<?php
/**
 * Payment Recording, Allocation, Idempotency, and Reversal Service.
 */

declare(strict_types=1);

final class PaymentService
{
    public static function record(int $bizId, int $userId, array $data): array
    {
        load_service('invoice-service');

        $customerId = (int)($data['customer_id'] ?? 0);
        $invoiceId = !empty($data['invoice_id']) ? (int)$data['invoice_id'] : 0;
        $amount = round((float)($data['amount'] ?? 0), 2);
        $date = trim((string)($data['payment_date'] ?? date('Y-m-d')));
        $method = in_array($data['method'] ?? '', ['cash', 'bank_transfer', 'upi', 'card', 'cheque', 'other'], true) ? $data['method'] : 'bank_transfer';
        $reference = trim((string)($data['reference_number'] ?? '')) ?: null;
        $notes = trim((string)($data['notes'] ?? '')) ?: null;
        $idemKey = trim((string)($data['idempotency_key'] ?? '')) ?: null;

        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Payment amount must be greater than zero.'];
        }
        if ($err = validate_date_opt($date, 'Payment date')) {
            return ['ok' => false, 'error' => $err];
        }

        // Duplicate-submission protection
        if ($idemKey) {
            $existing = DB::fetchOne('SELECT id, payment_number FROM payments WHERE business_id = ? AND idempotency_key = ?', [$bizId, $idemKey]);
            if ($existing) {
                return ['ok' => true, 'id' => (int)$existing['id'], 'payment_number' => $existing['payment_number'], 'duplicate' => true];
            }
        }

        if ($invoiceId > 0) {
            $inv = DB::fetchOne('SELECT * FROM invoices WHERE id = ? AND business_id = ?', [$invoiceId, $bizId]);
            if (!$inv) {
                return ['ok' => false, 'error' => 'Selected invoice was not found.'];
            }
            if (in_array($inv['status'], ['draft', 'void'], true)) {
                return ['ok' => false, 'error' => 'Payments cannot be applied to draft or void invoices.'];
            }
            $customerId = (int)$inv['customer_id'];
            if ($amount > ((float)$inv['balance_due'] + 0.01)) {
                return ['ok' => false, 'error' => 'Payment amount exceeds the invoice balance due (' . format_money($inv['balance_due'], null, $bizId) . ').'];
            }
        } else {
            $cust = DB::fetchOne('SELECT id FROM customers WHERE id = ? AND business_id = ?', [$customerId, $bizId]);
            if (!$cust) {
                return ['ok' => false, 'error' => 'Please select a valid customer.'];
            }
        }

        $result = DB::transaction(function () use ($bizId, $userId, $customerId, $invoiceId, $amount, $date, $method, $reference, $notes, $idemKey): array {
            $payNum = next_document_number($bizId, 'payment');
            $allocated = $invoiceId > 0 ? $amount : 0.0;

            $payId = DB::insert(
                'INSERT INTO payments (business_id, payment_number, customer_id, payment_date, amount, allocated_amount, method, reference_number, notes, status, idempotency_key, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "recorded", ?, ?)',
                [$bizId, $payNum, $customerId, $date, $amount, $allocated, $method, $reference, $notes, $idemKey, $userId]
            );

            if ($invoiceId > 0) {
                DB::insert(
                    'INSERT INTO payment_allocations (payment_id, invoice_id, amount) VALUES (?, ?, ?)',
                    [$payId, $invoiceId, $amount]
                );
                InvoiceService::refreshStatus($bizId, $invoiceId);
            }

            return ['id' => $payId, 'payment_number' => $payNum];
        });

        log_activity($bizId, $userId, 'payment.recorded', 'Recorded payment ' . $result['payment_number'] . ' of ' . format_money($amount, null, $bizId), 'payment', $result['id']);
        return ['ok' => true, 'id' => $result['id'], 'payment_number' => $result['payment_number']];
    }

    public static function reverse(int $bizId, int $userId, int $paymentId, string $reason): array
    {
        load_service('invoice-service');
        $pay = DB::fetchOne('SELECT * FROM payments WHERE id = ? AND business_id = ?', [$paymentId, $bizId]);
        if (!$pay) {
            return ['ok' => false, 'error' => 'Payment not found.'];
        }
        if ($pay['status'] === 'reversed') {
            return ['ok' => false, 'error' => 'Payment is already reversed.'];
        }
        $reason = trim($reason) ?: 'Reversed by authorized user';

        DB::transaction(function () use ($bizId, $userId, $paymentId, $reason): void {
            $allocs = DB::fetchAll('SELECT invoice_id FROM payment_allocations WHERE payment_id = ?', [$paymentId]);
            DB::query(
                'UPDATE payments SET status = "reversed", reversed_at = NOW(), reversed_by = ?, reversal_reason = ? WHERE id = ? AND business_id = ?',
                [$userId, $reason, $paymentId, $bizId]
            );
            foreach ($allocs as $a) {
                InvoiceService::refreshStatus($bizId, (int)$a['invoice_id']);
            }
        });

        log_activity($bizId, $userId, 'payment.reversed', 'Reversed payment ' . $pay['payment_number'] . ': ' . $reason, 'payment', $paymentId);
        return ['ok' => true];
    }
}
