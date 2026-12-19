<?php
/**
 * Server-side role and per-Manager permission authorization engine.
 */

declare(strict_types=1);

function is_owner(?array $user = null): bool
{
    $u = $user ?? current_user();
    return $u !== null && ($u['role_slug'] ?? '') === 'owner';
}

function user_permissions_map(int $userId, string $roleSlug): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }

    if ($roleSlug === 'owner') {
        $all = array_keys(app_defaults('permissions', []));
        $cache[$userId] = array_fill_keys($all, true);
        return $cache[$userId];
    }

    $map = [];
    // Base role permissions
    $roleRows = DB::fetchAll(
        'SELECT p.slug
         FROM user_roles ur
         INNER JOIN role_permissions rp ON rp.role_id = ur.role_id
         INNER JOIN permissions p ON p.id = rp.permission_id
         WHERE ur.user_id = ?',
        [$userId]
    );
    foreach ($roleRows as $r) {
        $map[$r['slug']] = true;
    }

    // Individual overrides
    $overrideRows = DB::fetchAll(
        'SELECT p.slug, up.granted
         FROM user_permissions up
         INNER JOIN permissions p ON p.id = up.permission_id
         WHERE up.user_id = ?',
        [$userId]
    );
    foreach ($overrideRows as $r) {
        // Owner-only high-risk permissions can never be granted to a Manager
        if (in_array($r['slug'], ['ai.approve', 'managers.manage'], true)) {
            $map[$r['slug']] = false;
            continue;
        }
        $map[$r['slug']] = ((int)$r['granted'] === 1);
    }

    $cache[$userId] = $map;
    return $map;
}

function can(string $permission, ?array $user = null): bool
{
    $u = $user ?? current_user();
    if ($u === null) {
        return false;
    }
    if (($u['role_slug'] ?? '') === 'owner') {
        return true;
    }
    // Owner-only safety guard
    if (in_array($permission, ['ai.approve', 'managers.manage'], true)) {
        return false;
    }
    $map = user_permissions_map((int)$u['id'], (string)$u['role_slug']);
    return !empty($map[$permission]);
}

function can_any(array $permissions, ?array $user = null): bool
{
    foreach ($permissions as $p) {
        if (can($p, $user)) {
            return true;
        }
    }
    return false;
}

function require_permission(string $permission, ?string $message = null): array
{
    $user = auth_require();
    if (!can($permission, $user)) {
        $msg = $message ?? 'You do not have permission to perform this action.';
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => $msg], 403);
        }
        http_response_code(403);
        $pageTitle = 'Access Denied';
        require __DIR__ . '/header.php';
        echo '<div class="card" style="max-width:560px;margin:60px auto;text-align:center;padding:40px 28px;">';
        echo '<div style="display:inline-flex;width:48px;height:48px;border-radius:50%;background:var(--danger-soft);color:var(--danger);align-items:center;justify-content:center;margin-bottom:14px;">' . icon('shield-off', 24) . '</div>';
        echo '<h2 style="margin:0 0 8px;">Access Denied</h2>';
        echo '<p class="text-muted" style="margin:0 0 20px;">' . e($msg) . '</p>';
        echo '<a href="' . e(app_url('dashboard.php')) . '" class="btn btn-primary">' . icon('arrow-left', 16) . ' Back to Dashboard</a>';
        echo '</div>';
        require __DIR__ . '/footer.php';
        exit;
    }
    return $user;
}

function require_owner(): array
{
    $user = auth_require();
    if (!is_owner($user)) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Only the business Owner can perform this action.'], 403);
        }
        require_permission('ai.approve', 'Only the business Owner can access this section.');
    }
    return $user;
}

function sync_permissions_catalog(): void
{
    $catalog = app_defaults('permissions', []);
    foreach ($catalog as $slug => $meta) {
        DB::query(
            'INSERT INTO permissions (slug, group_name, label) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE group_name = VALUES(group_name), label = VALUES(label)',
            [$slug, $meta['group'], $meta['label']]
        );
    }
}
