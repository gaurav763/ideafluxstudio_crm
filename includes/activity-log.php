<?php
/**
 * Audit trail / activity logging helper.
 * Never logs passwords, API keys, or session secrets.
 */

declare(strict_types=1);

function log_activity(
    int $businessId,
    ?int $userId,
    string $action,
    string $summary,
    ?string $entityType = null,
    ?int $entityId = null,
    array $details = [],
    bool $isDemo = false
): void {
    // Strip any accidental secret keys before persisting
    $redacted = [];
    foreach ($details as $k => $v) {
        $lk = strtolower((string)$k);
        if (str_contains($lk, 'password') || str_contains($lk, 'api_key') || str_contains($lk, 'secret') || str_contains($lk, 'token')) {
            $redacted[$k] = '[REDACTED]';
        } else {
            $redacted[$k] = $v;
        }
    }

    try {
        DB::insert(
            'INSERT INTO activity_logs (business_id, user_id, action, entity_type, entity_id, summary, details_json, ip_address, is_demo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $businessId,
                $userId,
                substr($action, 0, 100),
                $entityType !== null ? substr($entityType, 0, 60) : null,
                $entityId,
                substr($summary, 0, 255),
                $redacted ? json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                client_ip(),
                $isDemo ? 1 : 0,
            ]
        );
    } catch (Throwable $e) {
        app_log('warning', 'Failed to write activity log: ' . $e->getMessage());
    }
}
