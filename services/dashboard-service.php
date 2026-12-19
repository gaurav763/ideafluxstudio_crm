<?php
/**
 * Authoritative Dashboard & Analytics Query Service.
 * Every KPI and chart comes strictly from database queries scoped by business_id.
 */

declare(strict_types=1);

final class DashboardService
{
    public static function resolveDateRange(string $preset, string $customFrom = '', string $customTo = ''): array
    {
        $today = date('Y-m-d');
        switch ($preset) {
            case 'today':
                $from = $to = $today; $label = 'Today'; break;
            case 'yesterday':
                $from = $to = date('Y-m-d', strtotime('-1 day')); $label = 'Yesterday'; break;
            case 'last_7':
                $from = date('Y-m-d', strtotime('-6 days')); $to = $today; $label = 'Last 7 Days'; break;
            case 'last_30':
                $from = date('Y-m-d', strtotime('-29 days')); $to = $today; $label = 'Last 30 Days'; break;
            case 'prev_month':
                $from = date('Y-m-01', strtotime('first day of last month'));
                $to = date('Y-m-t', strtotime('last day of last month'));
                $label = 'Previous Month'; break;
            case 'this_quarter':
                $qMonth = (int)(floor(((int)date('n') - 1) / 3) * 3) + 1;
                $from = date('Y') . '-' . sprintf('%02d', $qMonth) . '-01';
                $to = date('Y-m-t', strtotime($from . ' +2 months'));
                $label = 'This Quarter'; break;
            case 'this_year':
                $from = date('Y-01-01'); $to = date('Y-12-31'); $label = 'This Year'; break;
            case 'prev_year':
                $py = (int)date('Y') - 1;
                $from = "{$py}-01-01"; $to = "{$py}-12-31"; $label = 'Previous Year'; break;
            case 'custom':
                $from = ($customFrom && validate_date_opt($customFrom) === null) ? $customFrom : date('Y-m-01');
                $to = ($customTo && validate_date_opt($customTo) === null) ? $customTo : $today;
                if ($from > $to) { [$from, $to] = [$to, $from]; }
                $label = format_date($from) . ' – ' . format_date($to);
                break;
            case 'this_month':
            default:
                $preset = 'this_month';
                $from = date('Y-m-01'); $to = date('Y-m-t'); $label = 'This Month'; break;
        }

        $days = max(1, (int)((strtotime($to) - strtotime($from)) / 86400) + 1);
        $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' days'));

        return [
            'preset'    => $preset,
            'from'      => $from,
            'to'        => $to,
            'prev_from' => $prevFrom,
            'prev_to'   => $prevTo,
            'days'      => $days,
            'label'     => $label,
        ];
    }

    public static function deltaPct(float $current, float $previous): ?float
    {
        if (abs($previous) < 0.009) {
            return abs($current) > 0.009 ? 100.0 : 0.0;
        }
        return round((($current - $previous) / abs($previous)) * 100, 1);
    }

    public static function getKpis(int $bizId, array $range): array
    {
        $f = $range['from']; $t = $range['to'];
        $pf = $range['prev_from']; $pt = $range['prev_to'];

        $invStats = DB::fetchOne(
            "SELECT
                COALESCE(SUM(CASE WHEN status NOT IN ('draft','void') THEN grand_total ELSE 0 END), 0) AS revenue,
                COUNT(CASE WHEN status NOT IN ('draft','void') THEN 1 END) AS total_invoices,
                COUNT(CASE WHEN status = 'paid' THEN 1 END) AS paid_invoices,
                COUNT(CASE WHEN status = 'partial' THEN 1 END) AS partial_invoices,
                COUNT(CASE WHEN status IN ('issued','overdue') THEN 1 END) AS unpaid_invoices,
                COALESCE(AVG(CASE WHEN status NOT IN ('draft','void') THEN grand_total END), 0) AS avg_invoice
             FROM invoices
             WHERE business_id = ? AND archived_at IS NULL AND invoice_date BETWEEN ? AND ?",
            [$bizId, $f, $t]
        );
        $prevRevenue = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(grand_total), 0) FROM invoices
             WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND invoice_date BETWEEN ? AND ?",
            [$bizId, $pf, $pt],
            0.0
        );

        $cashReceived = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM payments
             WHERE business_id = ? AND status = 'recorded' AND payment_date BETWEEN ? AND ?",
            [$bizId, $f, $t],
            0.0
        );
        $prevCash = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM payments
             WHERE business_id = ? AND status = 'recorded' AND payment_date BETWEEN ? AND ?",
            [$bizId, $pf, $pt],
            0.0
        );

        $receivables = DB::fetchOne(
            "SELECT
                COALESCE(SUM(balance_due), 0) AS outstanding,
                COALESCE(SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURDATE() THEN balance_due ELSE 0 END), 0) AS overdue,
                COUNT(DISTINCT CASE WHEN balance_due > 0 THEN customer_id END) AS customers_with_due
             FROM invoices
             WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND balance_due > 0",
            [$bizId]
        );

        $expenses = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ? AND archived_at IS NULL AND expense_date BETWEEN ? AND ?",
            [$bizId, $f, $t],
            0.0
        );
        $prevExpenses = (float)DB::fetchValue(
            "SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ? AND archived_at IS NULL AND expense_date BETWEEN ? AND ?",
            [$bizId, $pf, $pt],
            0.0
        );

        $custTotal = (int)DB::fetchValue('SELECT COUNT(*) FROM customers WHERE business_id = ? AND archived_at IS NULL', [$bizId], 0);
        $custNew = (int)DB::fetchValue('SELECT COUNT(*) FROM customers WHERE business_id = ? AND archived_at IS NULL AND DATE(created_at) BETWEEN ? AND ?', [$bizId, $f, $t], 0);
        $custReturning = (int)DB::fetchValue(
            "SELECT COUNT(*) FROM (SELECT customer_id FROM invoices WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') GROUP BY customer_id HAVING COUNT(*) >= 2) x",
            [$bizId],
            0
        );

        $leadStats = DB::fetchOne(
            "SELECT
                COUNT(*) AS total_leads,
                COUNT(CASE WHEN status = 'open' THEN 1 END) AS active_deals,
                COUNT(CASE WHEN status = 'won' THEN 1 END) AS won_deals,
                COUNT(CASE WHEN status = 'lost' THEN 1 END) AS lost_deals,
                COALESCE(SUM(CASE WHEN status = 'open' THEN deal_value ELSE 0 END), 0) AS pipeline_value,
                COALESCE(AVG(deal_value), 0) AS avg_deal
             FROM leads WHERE business_id = ? AND archived_at IS NULL",
            [$bizId]
        );
        $closedCount = (int)$leadStats['won_deals'] + (int)$leadStats['lost_deals'];
        $convRate = $closedCount > 0 ? round(((int)$leadStats['won_deals'] / $closedCount) * 100, 1) : 0.0;

        $taskStats = DB::fetchOne(
            "SELECT
                COUNT(CASE WHEN status IN ('pending','in_progress') THEN 1 END) AS pending_tasks,
                COUNT(CASE WHEN status IN ('pending','in_progress') AND due_date < CURDATE() THEN 1 END) AS overdue_tasks,
                COUNT(CASE WHEN status IN ('pending','in_progress') AND due_date = CURDATE() THEN 1 END) AS due_today
             FROM tasks WHERE business_id = ?",
            [$bizId]
        );
        $quotesAwaiting = (int)DB::fetchValue("SELECT COUNT(*) FROM quotations WHERE business_id = ? AND archived_at IS NULL AND status IN ('draft','sent')", [$bizId], 0);

        $rev = (float)$invStats['revenue'];
        $netCash = $cashReceived - $expenses;
        $prevNetCash = $prevCash - $prevExpenses;

        return [
            'financial' => [
                'revenue'          => $rev,
                'revenue_delta'    => self::deltaPct($rev, $prevRevenue),
                'cash_received'    => $cashReceived,
                'cash_delta'       => self::deltaPct($cashReceived, $prevCash),
                'outstanding'      => (float)$receivables['outstanding'],
                'overdue'          => (float)$receivables['overdue'],
                'expenses'         => $expenses,
                'expenses_delta'   => self::deltaPct($expenses, $prevExpenses),
                'net_cash_flow'    => $netCash,
                'net_cash_delta'   => self::deltaPct($netCash, $prevNetCash),
                'total_invoices'   => (int)$invStats['total_invoices'],
                'paid_invoices'    => (int)$invStats['paid_invoices'],
                'partial_invoices' => (int)$invStats['partial_invoices'],
                'unpaid_invoices'  => (int)$invStats['unpaid_invoices'],
                'avg_invoice'      => (float)$invStats['avg_invoice'],
            ],
            'customer' => [
                'total'       => $custTotal,
                'new'         => $custNew,
                'returning'   => $custReturning,
                'with_due'    => (int)$receivables['customers_with_due'],
            ],
            'sales' => [
                'total_leads'     => (int)$leadStats['total_leads'],
                'active_deals'    => (int)$leadStats['active_deals'],
                'won_deals'       => (int)$leadStats['won_deals'],
                'lost_deals'      => (int)$leadStats['lost_deals'],
                'conversion_rate' => $convRate,
                'pipeline_value'  => (float)$leadStats['pipeline_value'],
                'avg_deal'        => (float)$leadStats['avg_deal'],
            ],
            'activity' => [
                'pending_tasks'   => (int)$taskStats['pending_tasks'],
                'overdue_tasks'   => (int)$taskStats['overdue_tasks'],
                'due_today'       => (int)$taskStats['due_today'],
                'quotes_awaiting' => $quotesAwaiting,
            ],
        ];
    }

    public static function getCharts(int $bizId, array $range): array
    {
        // Monthly series for last 6 months (always rich for trend charts)
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $months[$ym] = ['label' => date('M Y', strtotime($ym . '-01')), 'revenue' => 0.0, 'expenses' => 0.0, 'cash_in' => 0.0, 'new_cust' => 0, 'ret_cust' => 0];
        }
        $sixStart = date('Y-m-01', strtotime('-5 months'));

        foreach (DB::fetchAll(
            "SELECT DATE_FORMAT(invoice_date, '%Y-%m') AS ym, SUM(grand_total) AS total
             FROM invoices WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND invoice_date >= ?
             GROUP BY ym",
            [$bizId, $sixStart]
        ) as $r) {
            if (isset($months[$r['ym']])) $months[$r['ym']]['revenue'] = (float)$r['total'];
        }
        foreach (DB::fetchAll(
            "SELECT DATE_FORMAT(expense_date, '%Y-%m') AS ym, SUM(amount) AS total
             FROM expenses WHERE business_id = ? AND archived_at IS NULL AND expense_date >= ?
             GROUP BY ym",
            [$bizId, $sixStart]
        ) as $r) {
            if (isset($months[$r['ym']])) $months[$r['ym']]['expenses'] = (float)$r['total'];
        }
        foreach (DB::fetchAll(
            "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS ym, SUM(amount) AS total
             FROM payments WHERE business_id = ? AND status = 'recorded' AND payment_date >= ?
             GROUP BY ym",
            [$bizId, $sixStart]
        ) as $r) {
            if (isset($months[$r['ym']])) $months[$r['ym']]['cash_in'] = (float)$r['total'];
        }
        foreach (DB::fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt
             FROM customers WHERE business_id = ? AND archived_at IS NULL AND created_at >= ?
             GROUP BY ym",
            [$bizId, $sixStart]
        ) as $r) {
            if (isset($months[$r['ym']])) $months[$r['ym']]['new_cust'] = (int)$r['cnt'];
        }
        foreach (DB::fetchAll(
            "SELECT DATE_FORMAT(i.invoice_date, '%Y-%m') AS ym, COUNT(DISTINCT i.customer_id) AS cnt
             FROM invoices i
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void') AND i.invoice_date >= ?
               AND EXISTS (SELECT 1 FROM invoices prev WHERE prev.customer_id = i.customer_id AND prev.business_id = i.business_id AND prev.invoice_date < i.invoice_date AND prev.status NOT IN ('draft','void'))
             GROUP BY ym",
            [$bizId, $sixStart]
        ) as $r) {
            if (isset($months[$r['ym']])) $months[$r['ym']]['ret_cust'] = (int)$r['cnt'];
        }

        // Invoice Status Distribution
        $statusRows = DB::fetchAll(
            "SELECT status, COUNT(*) AS cnt FROM invoices WHERE business_id = ? AND archived_at IS NULL GROUP BY status",
            [$bizId]
        );

        // Receivables Aging
        $aging = DB::fetchOne(
            "SELECT
                COALESCE(SUM(CASE WHEN due_date IS NULL OR due_date >= CURDATE() THEN balance_due ELSE 0 END), 0) AS not_due,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END), 0) AS d1_30,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END), 0) AS d31_60,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END), 0) AS d61_90,
                COALESCE(SUM(CASE WHEN DATEDIFF(CURDATE(), due_date) > 90 THEN balance_due ELSE 0 END), 0) AS d90_plus
             FROM invoices WHERE business_id = ? AND archived_at IS NULL AND status NOT IN ('draft','void') AND balance_due > 0",
            [$bizId]
        );

        // Sales pipeline by stage
        $stageMap = DB::fetchAll(
            "SELECT stage, COUNT(*) AS cnt, COALESCE(SUM(deal_value), 0) AS val
             FROM leads WHERE business_id = ? AND archived_at IS NULL GROUP BY stage",
            [$bizId]
        );
        $stageLookup = [];
        foreach ($stageMap as $sr) {
            $stageLookup[$sr['stage']] = ['cnt' => (int)$sr['cnt'], 'val' => (float)$sr['val']];
        }
        $stages = app_defaults('pipeline_stages');
        $pipelineLabels = []; $pipelineVals = []; $funnelCounts = [];
        foreach ($stages as $st) {
            $pipelineLabels[] = $st['label'];
            $pipelineVals[] = $stageLookup[$st['key']]['val'] ?? 0.0;
            $funnelCounts[] = $stageLookup[$st['key']]['cnt'] ?? 0;
        }

        // Top 6 customers by billed
        $topCust = DB::fetchAll(
            "SELECT COALESCE(NULLIF(c.company_name, ''), c.full_name) AS label, SUM(i.grand_total) AS val
             FROM invoices i INNER JOIN customers c ON c.id = i.customer_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void')
             GROUP BY i.customer_id, label ORDER BY val DESC LIMIT 6",
            [$bizId]
        );

        // Top 6 products/services
        $topProd = DB::fetchAll(
            "SELECT ii.item_name AS label, SUM(ii.line_total) AS val
             FROM invoice_items ii INNER JOIN invoices i ON i.id = ii.invoice_id
             WHERE i.business_id = ? AND i.archived_at IS NULL AND i.status NOT IN ('draft','void')
             GROUP BY ii.item_name ORDER BY val DESC LIMIT 6",
            [$bizId]
        );

        // Expenses by category
        $expCats = DB::fetchAll(
            "SELECT COALESCE(ec.name, 'Uncategorized') AS label, SUM(e.amount) AS val
             FROM expenses e LEFT JOIN expense_categories ec ON ec.id = e.category_id
             WHERE e.business_id = ? AND e.archived_at IS NULL
             GROUP BY label ORDER BY val DESC LIMIT 8",
            [$bizId]
        );

        // Quotation conversion
        $quoteRows = DB::fetchAll(
            "SELECT status, COUNT(*) AS cnt FROM quotations WHERE business_id = ? AND archived_at IS NULL GROUP BY status",
            [$bizId]
        );

        $mLabels = array_column($months, 'label');
        $mRev = array_column($months, 'revenue');
        $mExp = array_column($months, 'expenses');
        $mCash = array_column($months, 'cash_in');
        $mNewCust = array_column($months, 'new_cust');
        $mRetCust = array_column($months, 'ret_cust');

        return [
            'months'      => $mLabels,
            'revenue'     => $mRev,
            'expenses'    => $mExp,
            'cash_in'     => $mCash,
            'new_cust'    => $mNewCust,
            'ret_cust'    => $mRetCust,
            'inv_status'  => ['labels' => array_map(static fn($r) => label_from_slug((string)$r['status']), $statusRows), 'values' => array_map(static fn($r) => (int)$r['cnt'], $statusRows)],
            'aging'       => ['labels' => ['Not Due', '1–30 Days', '31–60 Days', '61–90 Days', '90+ Days'], 'values' => [(float)$aging['not_due'], (float)$aging['d1_30'], (float)$aging['d31_60'], (float)$aging['d61_90'], (float)$aging['d90_plus']]],
            'pipeline'    => ['labels' => $pipelineLabels, 'values' => $pipelineVals],
            'funnel'      => ['labels' => $pipelineLabels, 'values' => $funnelCounts],
            'top_cust'    => ['labels' => array_column($topCust, 'label'), 'values' => array_map('floatval', array_column($topCust, 'val'))],
            'top_prod'    => ['labels' => array_column($topProd, 'label'), 'values' => array_map('floatval', array_column($topProd, 'val'))],
            'exp_cats'    => ['labels' => array_column($expCats, 'label'), 'values' => array_map('floatval', array_column($expCats, 'val'))],
            'quotes'      => ['labels' => array_map(static fn($r) => ucfirst((string)$r['status']), $quoteRows), 'values' => array_map(static fn($r) => (int)$r['cnt'], $quoteRows)],
        ];
    }
}
