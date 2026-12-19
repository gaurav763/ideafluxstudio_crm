<?php
/**
 * Demo Data Inspection, Safe Removal (is_demo = 1 ONLY), and Workspace Reset Service.
 */

declare(strict_types=1);

final class DemoService
{
    public static function previewCounts(int $bizId): array
    {
        $tables = [
            'customers'          => 'Demo Customers',
            'leads'              => 'Demo Leads',
            'products'           => 'Demo Products/Services',
            'tasks'              => 'Demo Tasks',
            'quotations'         => 'Demo Quotations',
            'invoices'           => 'Demo Invoices',
            'payments'           => 'Demo Payments',
            'expenses'           => 'Demo Expenses',
            'expense_categories' => 'Demo Expense Categories',
            'notifications'      => 'Demo Notifications',
            'ai_conversations'   => 'Demo AI Conversations',
            'activity_logs'      => 'Demo Activity Logs',
        ];
        $counts = [];
        foreach ($tables as $tbl => $label) {
            $counts[$tbl] = [
                'label' => $label,
                'count' => (int)DB::fetchValue("SELECT COUNT(*) FROM {$tbl} WHERE business_id = ? AND is_demo = 1", [$bizId], 0),
            ];
        }
        return $counts;
    }

    public static function removeDemoData(int $bizId, int $ownerId): array
    {
        $removed = DB::transaction(function () use ($bizId): int {
            $total = 0;
            // Delete child rows of demo parents first
            DB::query('DELETE pa FROM payment_allocations pa INNER JOIN payments p ON p.id = pa.payment_id WHERE p.business_id = ? AND p.is_demo = 1', [$bizId]);
            DB::query('DELETE ii FROM invoice_items ii INNER JOIN invoices i ON i.id = ii.invoice_id WHERE i.business_id = ? AND i.is_demo = 1', [$bizId]);
            DB::query('DELETE qi FROM quotation_items qi INNER JOIN quotations q ON q.id = qi.quotation_id WHERE q.business_id = ? AND q.is_demo = 1', [$bizId]);

            $order = ['payments', 'invoices', 'quotations', 'tasks', 'leads', 'expenses', 'expense_categories', 'products', 'customers', 'notifications', 'ai_conversations', 'activity_logs'];
            foreach ($order as $tbl) {
                $stmt = DB::query("DELETE FROM {$tbl} WHERE business_id = ? AND is_demo = 1", [$bizId]);
                $total += $stmt->rowCount();
            }

            // Turn off demo mode badge after cleanup
            DB::query('UPDATE businesses SET is_demo_mode = 0 WHERE id = ?', [$bizId]);
            return $total;
        });

        log_activity($bizId, $ownerId, 'demo.removed', "Removed {$removed} explicitly flagged demo records. Non-demo records preserved.");
        return ['ok' => true, 'removed' => $removed];
    }

    public static function freshWorkspaceReset(int $bizId, int $ownerId): array
    {
        load_service('backup-service');
        $recovery = BackupService::create($bizId, $ownerId, 'recovery');
        if (!$recovery['ok']) {
            return ['ok' => false, 'error' => 'Fresh reset aborted: mandatory recovery backup failed.'];
        }

        DB::transaction(function () use ($bizId): void {
            DB::query('DELETE pa FROM payment_allocations pa INNER JOIN payments p ON p.id = pa.payment_id WHERE p.business_id = ?', [$bizId]);
            DB::query('DELETE ii FROM invoice_items ii INNER JOIN invoices i ON i.id = ii.invoice_id WHERE i.business_id = ?', [$bizId]);
            DB::query('DELETE qi FROM quotation_items qi INNER JOIN quotations q ON q.id = qi.quotation_id WHERE q.business_id = ?', [$bizId]);
            foreach (['payments', 'invoices', 'quotations', 'tasks', 'leads', 'expenses', 'expense_categories', 'products', 'customers', 'notifications', 'ai_conversations', 'ai_action_proposals'] as $tbl) {
                DB::query("DELETE FROM {$tbl} WHERE business_id = ?", [$bizId]);
            }
            DB::query('UPDATE businesses SET is_demo_mode = 0 WHERE id = ?', [$bizId]);
            set_setting($bizId, 'invoice', 'next_invoice_no', 1);
            set_setting($bizId, 'invoice', 'next_quote_no', 1);
            set_setting($bizId, 'invoice', 'next_payment_no', 1);
        });

        log_activity($bizId, $ownerId, 'system.fresh_reset', 'Workspace reset to empty operational state (recovery backup: ' . $recovery['filename'] . ')');
        return ['ok' => true, 'recovery' => $recovery['filename']];
    }
}
