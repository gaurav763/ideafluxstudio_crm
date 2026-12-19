<?php
/**
 * Allowlisted, permission-checked, business-scoped AI Backend Tools.
 * Strictly NO arbitrary SQL, NO direct DB credentials exposed to any model.
 */

declare(strict_types=1);

final class AiTools
{
    public static function definitions(): array
    {
        return [
            [
                'name' => 'search_customers',
                'description' => 'Search customers by name, company, email, mobile, or city within the current business.',
                'permission' => 'customers.view',
                'parameters' => ['query' => 'string', 'limit' => 'int (max 25)'],
            ],
            [
                'name' => 'search_invoices',
                'description' => 'Search invoices by invoice number, customer name, or status.',
                'permission' => 'invoices.view',
                'parameters' => ['query' => 'string', 'status' => 'draft|issued|partial|paid|overdue|void|', 'limit' => 'int (max 25)'],
            ],
            [
                'name' => 'get_sales_summary',
                'description' => 'Get authoritative invoiced revenue, cash received, expenses, and invoice counts for a date range.',
                'permission' => 'ai.financial',
                'parameters' => ['from' => 'YYYY-MM-DD', 'to' => 'YYYY-MM-DD'],
            ],
            [
                'name' => 'get_outstanding_balances',
                'description' => 'List customers and invoices with unpaid or overdue balances.',
                'permission' => 'ai.financial',
                'parameters' => ['overdue_only' => 'bool', 'limit' => 'int (max 25)'],
            ],
            [
                'name' => 'get_expense_summary',
                'description' => 'Get expenses grouped by category for a date range.',
                'permission' => 'ai.financial',
                'parameters' => ['from' => 'YYYY-MM-DD', 'to' => 'YYYY-MM-DD'],
            ],
            [
                'name' => 'get_product_performance',
                'description' => 'Rank top-selling products and services by billed line total.',
                'permission' => 'ai.financial',
                'parameters' => ['limit' => 'int (max 15)'],
            ],
            [
                'name' => 'get_pending_quotations',
                'description' => 'List quotations awaiting customer response (draft/sent).',
                'permission' => 'quotations.view',
                'parameters' => ['limit' => 'int (max 20)'],
            ],
            [
                'name' => 'generate_chart_data',
                'description' => 'Return trusted Chart.js series for daily_sales_this_month, revenue_vs_expenses, or expense_categories.',
                'permission' => 'ai.financial',
                'parameters' => ['metric' => 'daily_sales_this_month|revenue_vs_expenses|expense_categories'],
            ],
            [
                'name' => 'prepare_customer_update',
                'description' => 'Prepare an approval-gated proposal to update a customer field (phone, email, city).',
                'permission' => 'ai.propose',
                'parameters' => ['customer_id' => 'int', 'fields' => 'object'],
            ],
            [
                'name' => 'request_customer_archive',
                'description' => 'Prepare an approval-gated proposal to archive a duplicate customer.',
                'permission' => 'ai.propose',
                'parameters' => ['customer_id' => 'int', 'reason' => 'string'],
            ],
        ];
    }

    public static function execute(string $toolName, array $args, array $user, int $maxRows = 25, bool $maskSensitive = true): array
    {
        $bizId = (int)$user['business_id'];
        $defs = array_column(self::definitions(), null, 'name');
        if (!isset($defs[$toolName])) {
            return ['ok' => false, 'error' => 'Tool is not allowlisted.'];
        }
        $reqPerm = (string)$defs[$toolName]['permission'];
        if (!can($reqPerm, $user)) {
            return ['ok' => false, 'error' => 'Permission denied for tool: ' . $toolName];
        }

        $limit = max(1, min($maxRows, (int)($args['limit'] ?? 15)));

        return match ($toolName) {
            'search_customers'         => self::searchCustomers($bizId, (string)($args['query'] ?? ''), $limit, $maskSensitive),
            'search_invoices'          => self::searchInvoices($bizId, (string)($args['query'] ?? ''), (string)($args['status'] ?? ''), $limit),
            'get_sales_summary'        => self::getSalesSummary($bizId, (string)($args['from'] ?? date('Y-m-01')), (string)($args['to'] ?? date('Y-m-d'))),
            'get_outstanding_balances' => self::getOutstanding($bizId, !empty($args['overdue_only']), $limit),
            'get_expense_summary'      => self::getExpenseSummary($bizId, (string)($args['from'] ?? date('Y-m-01')), (string)($args['to'] ?? date('Y-m-d'))),
            'get_product_performance'  => self::getProductPerformance($bizId, $limit),
            'get_pending_quotations'   => self::getPendingQuotations($bizId, $limit),
            'generate_chart_data'      => self::generateChart($bizId, (string)($args['metric'] ?? 'daily_sales_this_month')),
            default                    => ['ok' => false, 'error' => 'Proposal tools must go through ApprovalService.'],
        };
    }

    private static function maskPhone(?string $phone): string
    {
        if (!$phone) return '—';
        $len = strlen($phone);
        return $len > 4 ? str_repeat('*', $len - 4) . substr($phone, -4) : $phone;
    }

    public static function searchCustomers(int $bizId, string $q, int $limit, bool $maskSensitive): array
    {
        $like = '%' . trim($q) . '%';
        $rows = DB::fetchAll(
            "SELECT c.id, c.full_name, c.company_name, c.email, c.mobile, c.city, c.status,
                    COALESCE((SELECT SUM(i.balance_due) FROM invoices i WHERE i.customer_id = c.id AND i.business_id = c.business_id AND i.status NOT IN ('draft','void') AND i.archived_at IS NULL), 0) AS outstanding
             FROM customers c
             WHERE c.business_id = ? AND c.archived_at IS NULL
               AND (? = '%%' OR c.full_name LIKE ? OR c.company_name LIKE ? OR c.email LIKE ? OR c.mobile LIKE ? OR c.city LIKE ?)
             ORDER BY c.full_name ASC LIMIT {$limit}",
            [$bizId, $like, $like, $like, $like, $like, $like]
        );
        if ($maskSensitive) {
            foreach ($rows as &$r) {
                $r['mobile'] = self::maskPhone($r['mobile']);
            }
        }
        return ['ok' => true, 'data' => $rows, 'count' => count($rows)];
    }

    public static function searchInvoices(int $bizId, string $q, string $status, int $limit): array
    {
        $where = ['i.business_id = ?', 'i.archived_at IS NULL'];
        $params = [$bizId];
        if (trim($q) !== '') {
            $like = '%' . trim($q) . '%';
            $where[] = '(i.invoice_number LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (in_array($status, ['draft', 'issued', 'partial', 'paid', 'overdue', 'void'], true)) {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }
        $rows = DB::fetchAll(
            "SELECT i.id, i.invoice_number, i.invoice_date, i.due_date, COALESCE(NULLIF(c.company_name,''), c.full_name) AS customer,
                    i.grand_total, i.amount_paid, i.balance_due, i.status
             FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
             WHERE " . implode(' AND ', $where) . " ORDER BY i.invoice_date DESC LIMIT {$limit}",
            $params
        );
        return ['ok' => true, 'data' => $rows, 'count' => count($rows)];
    }

    public static function getSalesSummary(int $bizId, string $from, string $to): array
    {
        if (validate_date_opt($from) !== null) $from = date('Y-m-01');
        if (validate_date_opt($to) !== null) $to = date('Y-m-d');
        $inv = DB::fetchOne(
            "SELECT COUNT(*) AS count, COALESCE(SUM(grand_total), 0) AS revenue, COALESCE(AVG(grand_total), 0) AS avg_value
             FROM invoices WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND invoice_date BETWEEN ? AND ?",
            [$bizId, $from, $to]
        );
        $cash = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE business_id = ? AND status = 'recorded' AND payment_date BETWEEN ? AND ?",
            [$bizId, $from, $to],
            0.0
        );
        $exp = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ? AND archived_at IS NULL AND expense_date BETWEEN ? AND ?",
            [$bizId, $from, $to],
            0.0
        );
        return [
            'ok' => true,
            'period' => ['from' => $from, 'to' => $to],
            'data' => [
                'invoiced_revenue' => round((float)$inv['revenue'], 2),
                'invoice_count'    => (int)$inv['count'],
                'avg_invoice_value'=> round((float)$inv['avg_value'], 2),
                'cash_received'    => round($cash, 2),
                'expenses'         => round($exp, 2),
                'net_cash_flow'    => round($cash - $exp, 2),
            ],
        ];
    }

    public static function getOutstanding(int $bizId, bool $overdueOnly, int $limit): array
    {
        $cond = $overdueOnly ? 'AND i.due_date < CURDATE()' : '';
        $rows = DB::fetchAll(
            "SELECT i.id, i.invoice_number, COALESCE(NULLIF(c.company_name,''), c.full_name) AS customer,
                    i.due_date, i.grand_total, i.balance_due,
                    GREATEST(0, DATEDIFF(CURDATE(), i.due_date)) AS days_overdue
             FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void') AND i.balance_due > 0 {$cond}
             ORDER BY i.due_date ASC LIMIT {$limit}",
            [$bizId]
        );
        $total = array_sum(array_map(static fn($r) => (float)$r['balance_due'], $rows));
        return ['ok' => true, 'data' => $rows, 'total_balance' => round($total, 2), 'count' => count($rows)];
    }

    public static function getExpenseSummary(int $bizId, string $from, string $to): array
    {
        $rows = DB::fetchAll(
            "SELECT COALESCE(ec.name, 'Uncategorized') AS category, COUNT(*) AS entries, SUM(e.amount) AS total
             FROM expenses e LEFT JOIN expense_categories ec ON ec.id = e.category_id
             WHERE e.business_id = ? AND e.archived_at IS NULL AND e.expense_date BETWEEN ? AND ?
             GROUP BY category ORDER BY total DESC",
            [$bizId, $from, $to]
        );
        $total = array_sum(array_map(static fn($r) => (float)$r['total'], $rows));
        return ['ok' => true, 'period' => ['from' => $from, 'to' => $to], 'data' => $rows, 'total_expenses' => round($total, 2)];
    }

    public static function getProductPerformance(int $bizId, int $limit): array
    {
        $rows = DB::fetchAll(
            "SELECT ii.item_name, SUM(ii.quantity) AS units_sold, SUM(ii.line_total) AS revenue
             FROM invoice_items ii INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void')
             GROUP BY ii.item_name ORDER BY revenue DESC LIMIT {$limit}",
            [$bizId]
        );
        return ['ok' => true, 'data' => $rows];
    }

    public static function getPendingQuotations(int $bizId, int $limit): array
    {
        $rows = DB::fetchAll(
            "SELECT q.id, q.quotation_number, COALESCE(NULLIF(c.company_name,''), c.full_name) AS customer,
                    q.quotation_date, q.valid_until, q.grand_total, q.status
             FROM quotations q INNER JOIN customers c ON c.id = q.customer_id
             WHERE q.business_id = ? AND q.archived_at IS NULL AND q.status IN ('draft','sent')
             ORDER BY q.quotation_date DESC LIMIT {$limit}",
            [$bizId]
        );
        return ['ok' => true, 'data' => $rows, 'count' => count($rows)];
    }

    public static function generateChart(int $bizId, string $metric): array
    {
        $sym = (string)(regional_config($bizId)['currency_symbol'] ?? '₹');
        if ($metric === 'expense_categories') {
            $rows = DB::fetchAll(
                "SELECT COALESCE(ec.name, 'Uncategorized') AS label, SUM(e.amount) AS val
                 FROM expenses e LEFT JOIN expense_categories ec ON ec.id = e.category_id
                 WHERE e.business_id = ? AND e.archived_at IS NULL GROUP BY label ORDER BY val DESC LIMIT 8",
                [$bizId]
            );
            return [
                'ok' => true,
                'chart' => [
                    'type' => 'doughnut',
                    'title' => 'Expenses by Category',
                    'metric' => 'Recorded Business Expenses',
                    'date_range' => 'All Active Records',
                    'currency' => $sym,
                    'labels' => array_column($rows, 'label'),
                    'series_label' => 'Expenses',
                    'values' => array_map('floatval', array_column($rows, 'val')),
                ],
            ];
        }
        if ($metric === 'revenue_vs_expenses') {
            load_service('dashboard-service');
            $c = DashboardService::getCharts($bizId, DashboardService::resolveDateRange('this_month'));
            return [
                'ok' => true,
                'chart' => [
                    'type' => 'bar',
                    'title' => 'Revenue vs Expenses (Last 6 Months)',
                    'metric' => 'Invoiced Revenue vs Recorded Expenses',
                    'date_range' => 'Last 6 Months',
                    'currency' => $sym,
                    'labels' => $c['months'],
                    'datasets' => [
                        ['label' => 'Invoiced Revenue', 'data' => $c['revenue'], 'backgroundColor' => '#0EA5E9'],
                        ['label' => 'Expenses', 'data' => $c['expenses'], 'backgroundColor' => '#DC2626'],
                    ],
                ],
            ];
        }
        // Default: daily_sales_this_month
        $from = date('Y-m-01');
        $to = date('Y-m-t');
        $rows = DB::fetchAll(
            "SELECT invoice_date AS dt, SUM(grand_total) AS total
             FROM invoices WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND invoice_date BETWEEN ? AND ?
             GROUP BY invoice_date ORDER BY invoice_date ASC",
            [$bizId, $from, $to]
        );
        return [
            'ok' => true,
            'chart' => [
                'type' => 'bar',
                'title' => 'Daily Invoiced Sales — ' . date('F Y'),
                'metric' => 'Issued Invoices (excl. void)',
                'date_range' => format_date($from) . ' – ' . format_date($to),
                'currency' => $sym,
                'labels' => array_map(static fn($r) => date('d M', strtotime((string)$r['dt'])), $rows),
                'series_label' => 'Invoiced Sales',
                'values' => array_map('floatval', array_column($rows, 'total')),
            ],
        ];
    }
}
