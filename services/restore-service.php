<?php
/**
 * Restore Service — validates integrity & schema, creates a recovery backup first,
 * and restores inside a controlled transaction.
 */

declare(strict_types=1);

final class RestoreService
{
    public static function parseArchive(string $filePath): array
    {
        $raw = @file_get_contents($filePath);
        if ($raw === false || $raw === '') {
            return ['ok' => false, 'error' => 'Archive is empty or unreadable.'];
        }
        if (str_ends_with(strtolower($filePath), '.gz')) {
            $decoded = @gzdecode($raw);
            if ($decoded === false) {
                return ['ok' => false, 'error' => 'Gzip archive could not be decompressed.'];
            }
            $raw = $decoded;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['product'] ?? '') !== 'Ideafluxstudio_crm' || empty($data['tables'])) {
            return ['ok' => false, 'error' => 'Invalid YBT backup archive format.'];
        }
        return ['ok' => true, 'data' => $data];
    }

    public static function restoreFromRecord(int $bizId, int $userId, int $backupId): array
    {
        load_service('backup-service');
        $ver = BackupService::verify($bizId, $backupId);
        if (!$ver['ok']) {
            return $ver;
        }
        $rec = DB::fetchOne('SELECT * FROM backup_records WHERE id = ? AND business_id = ?', [$backupId, $bizId]);
        $path = resolve_safe_storage_path((string)app_config('storage.backups'), (string)$rec['filename']);
        $parsed = self::parseArchive($path);
        if (!$parsed['ok']) {
            return $parsed;
        }
        $tables = $parsed['data']['tables'];

        // Step 1: Always create a fresh recovery backup before restoring
        $recovery = BackupService::create($bizId, $userId, 'recovery');
        if (!$recovery['ok']) {
            return ['ok' => false, 'error' => 'Could not create mandatory pre-restore recovery backup. Restore aborted.'];
        }

        // Step 2: Controlled restore inside transaction
        $pdo = DB::conn();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            DB::transaction(function () use ($bizId, $tables, $pdo): void {
                $deleteOrder = [
                    'payment_allocations', 'payments', 'invoice_items', 'invoices',
                    'quotation_items', 'quotations', 'tasks', 'leads', 'expenses',
                    'expense_categories', 'products', 'customers',
                ];
                foreach ($deleteOrder as $tbl) {
                    if (!isset($tables[$tbl])) continue;
                    if (in_array($tbl, ['payment_allocations', 'invoice_items', 'quotation_items'], true)) {
                        continue;
                    }
                    $pdo->prepare("DELETE FROM {$tbl} WHERE business_id = ?")->execute([$bizId]);
                }

                // Clear child item rows for restored tables
                if (isset($tables['invoices'])) $pdo->exec('DELETE FROM invoice_items WHERE invoice_id NOT IN (SELECT id FROM invoices)');
                if (isset($tables['quotations'])) $pdo->exec('DELETE FROM quotation_items WHERE quotation_id NOT IN (SELECT id FROM quotations)');
                if (isset($tables['payments'])) $pdo->exec('DELETE FROM payment_allocations WHERE payment_id NOT IN (SELECT id FROM payments)');

                $insertOrder = [
                    'customers', 'products', 'expense_categories', 'expenses', 'leads', 'tasks',
                    'quotations', 'quotation_items', 'invoices', 'invoice_items', 'payments', 'payment_allocations',
                ];
                foreach ($insertOrder as $tbl) {
                    if (empty($tables[$tbl]) || !is_array($tables[$tbl])) continue;
                    foreach ($tables[$tbl] as $row) {
                        if (!is_array($row) || !$row) continue;
                        if (array_key_exists('business_id', $row)) {
                            $row['business_id'] = $bizId;
                        }
                        $cols = array_keys($row);
                        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                        $colSql = implode(', ', array_map(static fn($c) => '`' . preg_replace('/[^a-zA-Z0-9_]/', '', $c) . '`', $cols));
                        $stmt = $pdo->prepare("INSERT INTO `{$tbl}` ({$colSql}) VALUES ({$placeholders})");
                        $stmt->execute(array_values($row));
                    }
                }
            });
        } catch (Throwable $e) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            app_log('error', 'Restore failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Restore failed and was rolled back safely. Recovery backup created: ' . $recovery['filename']];
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        DB::query('UPDATE backup_records SET status = "restored" WHERE id = ?', [$backupId]);
        log_activity($bizId, $userId, 'backup.restored', 'Restored backup ' . $rec['filename'] . ' (recovery: ' . $recovery['filename'] . ')', 'backup', $backupId);
        return ['ok' => true, 'message' => 'Backup restored successfully. Recovery backup saved as ' . $recovery['filename'] . '.'];
    }
}
