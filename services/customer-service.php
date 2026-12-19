<?php
/**
 * Customer business logic service.
 */

declare(strict_types=1);

final class CustomerService
{
    public static function list(int $bizId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where = ['c.business_id = ?', 'c.archived_at IS NULL'];
        $params = [$bizId];

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(c.full_name LIKE ? OR c.company_name LIKE ? OR c.email LIKE ? OR c.mobile LIKE ? OR c.gstin LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['active', 'inactive'], true)) {
            $where[] = 'c.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['type']) && in_array($filters['type'], ['individual', 'business'], true)) {
            $where[] = 'c.customer_type = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['outstanding_only'])) {
            $where[] = 'EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.status NOT IN ("draft","void") AND i.balance_due > 0 AND i.archived_at IS NULL)';
        }

        $whereSql = implode(' AND ', $where);
        $total = (int)DB::fetchValue("SELECT COUNT(*) FROM customers c WHERE {$whereSql}", $params, 0);
        $pg = generate_pagination($total, $page, $perPage);

        $sortMap = [
            'name'        => 'c.full_name',
            'created'     => 'c.created_at',
            'billed'      => 'total_billed',
            'outstanding' => 'total_outstanding',
        ];
        $sortCol = $sortMap[$filters['sort'] ?? 'created'] ?? 'c.created_at';
        $sortDir = strtoupper((string)($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $rows = DB::fetchAll(
            "SELECT c.*,
                COALESCE((SELECT SUM(i.grand_total) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.status NOT IN ('draft','void') AND i.archived_at IS NULL), 0) AS total_billed,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.customer_id = c.id AND p.business_id = c.business_id AND p.status = 'recorded'), 0) AS total_received,
                COALESCE((SELECT SUM(i.balance_due) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.status NOT IN ('draft','void') AND i.archived_at IS NULL), 0) AS total_outstanding,
                (SELECT MAX(i.invoice_date) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.archived_at IS NULL) AS last_invoice_date
             FROM customers c
             WHERE {$whereSql}
             ORDER BY {$sortCol} {$sortDir}
             LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
            $params
        );

        return ['rows' => $rows, 'pagination' => $pg];
    }

    public static function get(int $bizId, int $id): ?array
    {
        return DB::fetchOne(
            "SELECT c.*,
                COALESCE((SELECT SUM(i.grand_total) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.status NOT IN ('draft','void') AND i.archived_at IS NULL), 0) AS total_billed,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.customer_id = c.id AND p.business_id = c.business_id AND p.status = 'recorded'), 0) AS total_received,
                COALESCE((SELECT SUM(i.balance_due) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.status NOT IN ('draft','void') AND i.archived_at IS NULL), 0) AS total_outstanding,
                (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.archived_at IS NULL) AS invoice_count
             FROM customers c
             WHERE c.id = ? AND c.business_id = ?",
            [$id, $bizId]
        );
    }

    public static function findDuplicates(int $bizId, ?string $email, ?string $mobile, ?string $companyName = null, int $excludeId = 0): array
    {
        $conds = [];
        $params = [$bizId, $excludeId];
        if ($email && trim($email) !== '') {
            $conds[] = 'LOWER(email) = ?';
            $params[] = strtolower(trim($email));
        }
        if ($mobile && trim($mobile) !== '') {
            $conds[] = 'REPLACE(REPLACE(mobile," ",""),"-","") = ?';
            $params[] = preg_replace('/[^0-9]/', '', $mobile);
        }
        if ($companyName && trim($companyName) !== '') {
            $conds[] = 'LOWER(company_name) = ?';
            $params[] = strtolower(trim($companyName));
        }
        if (!$conds) {
            return [];
        }
        return DB::fetchAll(
            'SELECT id, full_name, company_name, email, mobile FROM customers WHERE business_id = ? AND id != ? AND archived_at IS NULL AND (' . implode(' OR ', $conds) . ') LIMIT 5',
            $params
        );
    }

    public static function create(int $bizId, int $userId, array $data, bool $isDemo = false): array
    {
        $name = trim((string)($data['full_name'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'error' => 'Customer full name is required.'];
        }
        if ($err = validate_email_opt($data['email'] ?? null)) {
            return ['ok' => false, 'error' => $err];
        }

        $type = in_array($data['customer_type'] ?? '', ['individual', 'business'], true) ? $data['customer_type'] : 'business';
        $status = in_array($data['status'] ?? '', ['active', 'inactive'], true) ? $data['status'] : 'active';

        $id = DB::insert(
            'INSERT INTO customers (business_id, customer_type, full_name, company_name, primary_contact, email, mobile, alt_phone,
                billing_address, shipping_address, city, state, postal_code, country, gstin, pan, category, tags, notes, status, is_demo, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $bizId, $type, $name,
                trim((string)($data['company_name'] ?? '')) ?: null,
                trim((string)($data['primary_contact'] ?? '')) ?: null,
                trim((string)($data['email'] ?? '')) ?: null,
                trim((string)($data['mobile'] ?? '')) ?: null,
                trim((string)($data['alt_phone'] ?? '')) ?: null,
                trim((string)($data['billing_address'] ?? '')) ?: null,
                trim((string)($data['shipping_address'] ?? '')) ?: null,
                trim((string)($data['city'] ?? '')) ?: null,
                trim((string)($data['state'] ?? '')) ?: null,
                trim((string)($data['postal_code'] ?? '')) ?: null,
                trim((string)($data['country'] ?? 'India')) ?: 'India',
                strtoupper(trim((string)($data['gstin'] ?? ''))) ?: null,
                strtoupper(trim((string)($data['pan'] ?? ''))) ?: null,
                trim((string)($data['category'] ?? '')) ?: null,
                trim((string)($data['tags'] ?? '')) ?: null,
                trim((string)($data['notes'] ?? '')) ?: null,
                $status,
                $isDemo ? 1 : 0,
                $userId,
            ]
        );

        log_activity($bizId, $userId, 'customer.created', 'Created customer: ' . $name, 'customer', $id);
        return ['ok' => true, 'id' => $id];
    }

    public static function update(int $bizId, int $userId, int $id, array $data): array
    {
        $existing = self::get($bizId, $id);
        if (!$existing) {
            return ['ok' => false, 'error' => 'Customer not found.'];
        }
        $name = trim((string)($data['full_name'] ?? $existing['full_name']));
        if ($name === '') {
            return ['ok' => false, 'error' => 'Customer full name is required.'];
        }
        if ($err = validate_email_opt($data['email'] ?? $existing['email'])) {
            return ['ok' => false, 'error' => $err];
        }

        $type = in_array($data['customer_type'] ?? $existing['customer_type'], ['individual', 'business'], true)
            ? ($data['customer_type'] ?? $existing['customer_type'])
            : 'business';
        $status = in_array($data['status'] ?? $existing['status'], ['active', 'inactive'], true)
            ? ($data['status'] ?? $existing['status'])
            : 'active';

        DB::query(
            'UPDATE customers SET customer_type=?, full_name=?, company_name=?, primary_contact=?, email=?, mobile=?, alt_phone=?,
                billing_address=?, shipping_address=?, city=?, state=?, postal_code=?, country=?, gstin=?, pan=?, category=?, tags=?, notes=?, status=?
             WHERE id=? AND business_id=?',
            [
                $type, $name,
                array_key_exists('company_name', $data) ? (trim((string)$data['company_name']) ?: null) : $existing['company_name'],
                array_key_exists('primary_contact', $data) ? (trim((string)$data['primary_contact']) ?: null) : $existing['primary_contact'],
                array_key_exists('email', $data) ? (trim((string)$data['email']) ?: null) : $existing['email'],
                array_key_exists('mobile', $data) ? (trim((string)$data['mobile']) ?: null) : $existing['mobile'],
                array_key_exists('alt_phone', $data) ? (trim((string)$data['alt_phone']) ?: null) : $existing['alt_phone'],
                array_key_exists('billing_address', $data) ? (trim((string)$data['billing_address']) ?: null) : $existing['billing_address'],
                array_key_exists('shipping_address', $data) ? (trim((string)$data['shipping_address']) ?: null) : $existing['shipping_address'],
                array_key_exists('city', $data) ? (trim((string)$data['city']) ?: null) : $existing['city'],
                array_key_exists('state', $data) ? (trim((string)$data['state']) ?: null) : $existing['state'],
                array_key_exists('postal_code', $data) ? (trim((string)$data['postal_code']) ?: null) : $existing['postal_code'],
                array_key_exists('country', $data) ? (trim((string)$data['country']) ?: 'India') : $existing['country'],
                array_key_exists('gstin', $data) ? (strtoupper(trim((string)$data['gstin'])) ?: null) : $existing['gstin'],
                array_key_exists('pan', $data) ? (strtoupper(trim((string)$data['pan'])) ?: null) : $existing['pan'],
                array_key_exists('category', $data) ? (trim((string)$data['category']) ?: null) : $existing['category'],
                array_key_exists('tags', $data) ? (trim((string)$data['tags']) ?: null) : $existing['tags'],
                array_key_exists('notes', $data) ? (trim((string)$data['notes']) ?: null) : $existing['notes'],
                $status,
                $id, $bizId,
            ]
        );

        log_activity($bizId, $userId, 'customer.updated', 'Updated customer: ' . $name, 'customer', $id);
        return ['ok' => true, 'id' => $id];
    }

    public static function archive(int $bizId, int $userId, int $id): array
    {
        $existing = self::get($bizId, $id);
        if (!$existing) {
            return ['ok' => false, 'error' => 'Customer not found.'];
        }
        DB::query('UPDATE customers SET archived_at = NOW(), status = "inactive" WHERE id = ? AND business_id = ?', [$id, $bizId]);
        log_activity($bizId, $userId, 'customer.archived', 'Archived customer: ' . $existing['full_name'], 'customer', $id);
        return ['ok' => true];
    }
}
