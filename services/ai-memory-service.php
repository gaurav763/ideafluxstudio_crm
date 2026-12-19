<?php
/**
 * Scoped AI Memory Service (user preferences, business context, conversation summaries).
 * Never stores secrets, passwords, or API keys.
 */

declare(strict_types=1);

final class AiMemoryService
{
    public static function list(int $bizId, int $userId, bool $isOwner): array
    {
        if ($isOwner) {
            return DB::fetchAll(
                'SELECT m.*, u.full_name AS owner_name FROM ai_memory_entries m LEFT JOIN users u ON u.id = m.user_id
                 WHERE m.business_id = ? ORDER BY m.memory_type, m.updated_at DESC',
                [$bizId]
            );
        }
        return DB::fetchAll(
            'SELECT m.*, u.full_name AS owner_name FROM ai_memory_entries m LEFT JOIN users u ON u.id = m.user_id
             WHERE m.business_id = ? AND (m.memory_type = "business_context" OR m.user_id = ?)
             ORDER BY m.memory_type, m.updated_at DESC',
            [$bizId, $userId]
        );
    }

    public static function add(int $bizId, int $actorId, string $type, string $key, string $value): array
    {
        if (!in_array($type, ['user_preference', 'business_context', 'conversation_summary'], true)) {
            return ['ok' => false, 'error' => 'Invalid memory type.'];
        }
        $lk = strtolower($key . ' ' . $value);
        if (str_contains($lk, 'sk-') || str_contains($lk, 'api_key') || str_contains($lk, 'password')) {
            return ['ok' => false, 'error' => 'Security policy blocks storing credentials, API keys, or passwords in AI memory.'];
        }
        $userId = $type === 'business_context' ? null : $actorId;
        $id = DB::insert(
            'INSERT INTO ai_memory_entries (business_id, user_id, memory_type, memory_key, memory_value, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, 1, ?)',
            [$bizId, $userId, $type, substr(trim($key), 0, 120), trim($value), $actorId]
        );
        log_activity($bizId, $actorId, 'ai.memory_added', 'Added AI memory entry: ' . $key, 'ai_memory', $id);
        return ['ok' => true, 'id' => $id];
    }

    public static function buildContextString(int $bizId, int $userId, array $policy): string
    {
        if (empty($policy['memory_enabled'])) {
            return '';
        }
        $parts = [];
        if (!empty($policy['business_memory_enabled'])) {
            $bizRows = DB::fetchAll(
                'SELECT memory_key, memory_value FROM ai_memory_entries WHERE business_id = ? AND memory_type = "business_context" AND is_active = 1 LIMIT 20',
                [$bizId]
            );
            foreach ($bizRows as $r) {
                $parts[] = '- [Business] ' . $r['memory_key'] . ': ' . $r['memory_value'];
            }
        }
        if (!empty($policy['user_pref_memory_enabled'])) {
            $uRows = DB::fetchAll(
                'SELECT memory_key, memory_value FROM ai_memory_entries WHERE business_id = ? AND user_id = ? AND memory_type = "user_preference" AND is_active = 1 LIMIT 15',
                [$bizId, $userId]
            );
            foreach ($uRows as $r) {
                $parts[] = '- [User Pref] ' . $r['memory_key'] . ': ' . $r['memory_value'];
            }
        }
        return $parts ? "Approved Context Memory:\n" . implode("\n", $parts) : '';
    }
}
