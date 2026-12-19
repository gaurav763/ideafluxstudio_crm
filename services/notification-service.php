<?php
/**
 * In-app notifications service.
 */

declare(strict_types=1);

final class NotificationService
{
    public static function notify(int $bizId, ?int $userId, string $type, string $title, string $message = '', string $linkUrl = ''): void
    {
        try {
            DB::insert(
                'INSERT INTO notifications (business_id, user_id, type, title, message, link_url) VALUES (?, ?, ?, ?, ?, ?)',
                [$bizId, $userId, $type, substr($title, 0, 180), $message ?: null, $linkUrl ?: null]
            );
        } catch (Throwable $e) {
            app_log('warning', 'Notification write failed: ' . $e->getMessage());
        }
    }

    public static function markAllRead(int $bizId, int $userId): void
    {
        DB::query(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE business_id = ? AND (user_id IS NULL OR user_id = ?) AND is_read = 0',
            [$bizId, $userId]
        );
    }
}
