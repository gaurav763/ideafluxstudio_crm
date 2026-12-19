<?php
/**
 * Backup Service — creates SHA-256 verified JSON/Gzip backups.
 * Strictly EXCLUDES production secrets, encryption keys, and encrypted API keys.
 */

declare(strict_types=1);

final class BackupService
{
    public const BUSINESS_TABLES = [
        'businesses', 'business_settings', 'customers', 'leads', 'products', 'tasks',
        'quotations', 'quotation_items', 'invoices', 'invoice_items',
        'payments', 'payment_allocations', 'expense_categories', 'expenses',
        'notifications', 'ai_access_policies', 'ai_prompt_versions', 'ai_memory_entries',
    ];

    public static function create(int $bizId, int $userId, string $type = 'full'): array
    {
        if (!in_array($type, ['full', 'database', 'files', 'invoices', 'recovery'], true)) {
            $type = 'full';
        }

        $tablesToDump = match ($type) {
            'invoices' => ['invoices', 'invoice_items', 'payments', 'payment_allocations'],
            'files'    => ['files'],
            default    => self::BUSINESS_TABLES,
        };

        $dump = [];
        $counts = [];
        foreach ($tablesToDump as $tbl) {
            if ($tbl === 'businesses') {
                $rows = DB::fetchAll('SELECT * FROM businesses WHERE id = ?', [$bizId]);
            } elseif (in_array($tbl, ['quotation_items', 'invoice_items', 'payment_allocations'], true)) {
                $parentJoin = match ($tbl) {
                    'quotation_items'     => 'INNER JOIN quotations p ON p.id = t.quotation_id WHERE p.business_id = ?',
                    'invoice_items'       => 'INNER JOIN invoices p ON p.id = t.invoice_id WHERE p.business_id = ?',
                    'payment_allocations' => 'INNER JOIN payments p ON p.id = t.payment_id WHERE p.business_id = ?',
                };
                $rows = DB::fetchAll("SELECT t.* FROM {$tbl} t {$parentJoin}", [$bizId]);
            } else {
                $rows = DB::fetchAll("SELECT * FROM {$tbl} WHERE business_id = ?", [$bizId]);
            }
            $dump[$tbl] = $rows;
            $counts[$tbl] = count($rows);
        }

        $payload = [
            'product'        => 'Ideafluxstudio_crm',
            'schema_version' => (string)app_config('app.version', '2.0.0'),
            'backup_type'    => $type,
            'business_id'    => $bizId,
            'created_at'     => date('c'),
            'secrets_note'   => 'API keys, passwords, and encryption keys are excluded by security policy.',
            'table_counts'   => $counts,
            'tables'         => $dump,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $useGz = function_exists('gzencode');
        $bytes = $useGz ? gzencode($json, 6) : $json;
        $ext = $useGz ? '.ybtbackup.gz' : '.ybtbackup.json';
        $filename = sprintf('ybt_%s_b%d_%s%s', $type, $bizId, date('Ymd_His'), $ext);
        $dir = (string)app_config('storage.backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $fullPath = $dir . '/' . $filename;
        if (file_put_contents($fullPath, $bytes, LOCK_EX) === false) {
            return ['ok' => false, 'error' => 'Could not write backup archive to protected storage.'];
        }
        $checksum = hash_file('sha256', $fullPath) ?: '';
        $size = (int)filesize($fullPath);

        $id = DB::insert(
            'INSERT INTO backup_records (business_id, backup_type, filename, relative_path, size_bytes, checksum_sha256, schema_version, summary_json, status, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "completed", ?)',
            [$bizId, $type, $filename, 'backups/' . $filename, $size, $checksum, (string)app_config('app.version', '2.0.0'), json_encode($counts), $userId]
        );

        log_activity($bizId, $userId, 'backup.created', "Created {$type} backup: {$filename} (" . format_bytes($size) . ')', 'backup', $id);
        return ['ok' => true, 'id' => $id, 'filename' => $filename, 'size' => $size, 'checksum' => $checksum];
    }

    public static function verify(int $bizId, int $id): array
    {
        $rec = DB::fetchOne('SELECT * FROM backup_records WHERE id = ? AND business_id = ?', [$id, $bizId]);
        if (!$rec) {
            return ['ok' => false, 'error' => 'Backup record not found.'];
        }
        $path = resolve_safe_storage_path((string)app_config('storage.backups'), (string)$rec['filename']);
        if (!$path || !is_file($path)) {
            return ['ok' => false, 'error' => 'Backup file is missing on disk.'];
        }
        $actual = hash_file('sha256', $path) ?: '';
        if (!hash_equals((string)$rec['checksum_sha256'], $actual)) {
            return ['ok' => false, 'error' => 'Integrity check FAILED: checksum mismatch.'];
        }
        return ['ok' => true, 'message' => 'Integrity verified (SHA-256 matches).', 'checksum' => $actual];
    }

    public static function deleteBackup(int $bizId, int $userId, int $id): array
    {
        $rec = DB::fetchOne('SELECT * FROM backup_records WHERE id = ? AND business_id = ?', [$id, $bizId]);
        if (!$rec) return ['ok' => false, 'error' => 'Backup not found.'];
        $path = resolve_safe_storage_path((string)app_config('storage.backups'), (string)$rec['filename']);
        if ($path && is_file($path)) @unlink($path);
        DB::query('DELETE FROM backup_records WHERE id = ? AND business_id = ?', [$id, $bizId]);
        log_activity($bizId, $userId, 'backup.deleted', 'Deleted backup ' . $rec['filename'], 'backup', $id);
        return ['ok' => true];
    }
}
