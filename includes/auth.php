<?php
/**
 * Authentication, session hardening, DB-backed revocation, and login rate limiting.
 */

declare(strict_types=1);

function current_user(): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $uid = (int)($_SESSION['user_id'] ?? 0);
    $sessToken = (string)($_SESSION['session_token'] ?? '');

    if ($uid <= 0 || $sessToken === '') {
        return null;
    }

    // Idle timeout check
    $idleLimit = (int)app_config('session.idle', 7200);
    $lastAct = (int)($_SESSION['last_activity'] ?? time());
    if ((time() - $lastAct) > $idleLimit) {
        auth_destroy_session();
        return null;
    }

    $tokenHash = hash('sha256', $sessToken);
    $row = DB::fetchOne(
        'SELECT u.id, u.business_id, u.full_name, u.email, u.phone, u.role_slug, u.job_title,
                u.is_active, u.is_demo, u.last_login_at, u.last_login_ip, u.password_changed_at,
                b.name AS business_name, b.logo_path AS business_logo, b.is_demo_mode, b.is_active AS business_active,
                s.id AS db_session_id, s.revoked_at
         FROM users u
         INNER JOIN businesses b ON b.id = u.business_id
         INNER JOIN user_sessions s ON s.user_id = u.id AND s.session_token_hash = ?
         WHERE u.id = ?',
        [$tokenHash, $uid]
    );

    if (!$row || (int)$row['is_active'] !== 1 || (int)$row['business_active'] !== 1 || $row['revoked_at'] !== null) {
        auth_destroy_session();
        return null;
    }

    $_SESSION['last_activity'] = time();
    DB::query('UPDATE user_sessions SET last_activity_at = NOW() WHERE id = ?', [(int)$row['db_session_id']]);
    $user = $row;
    return $user;
}

function current_business_id(): int
{
    $u = current_user();
    return $u ? (int)$u['business_id'] : 0;
}

function auth_check(): bool
{
    return current_user() !== null;
}

function auth_require(): array
{
    $user = current_user();
    if ($user === null) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        $_SESSION['intended_url'] = $_SERVER['REQUEST_URI'] ?? app_url('dashboard.php');
        redirect('login.php');
    }

    // Payment comes before use: an unpaid or expired workspace only reaches the pay pages.
    if (function_exists('billing_gate')) {
        billing_gate($user);
    }

    return $user;
}

function auth_is_rate_limited(string $email, string $ip): bool
{
    $maxAttempts = (int)app_config('security.max_login_attempts', 5);
    $windowMin = (int)app_config('security.lockout_minutes', 15);
    $email = strtolower(trim($email));

    $count = (int)DB::fetchValue(
        'SELECT COUNT(*) FROM login_attempts
         WHERE succeeded = 0
           AND attempted_at >= (NOW() - INTERVAL ? MINUTE)
           AND (email = ? OR ip_address = ?)',
        [$windowMin, $email, $ip],
        0
    );
    return $count >= $maxAttempts;
}

function auth_attempt_login(string $email, string $password, bool $remember = false): array
{
    $email = strtolower(trim($email));
    $ip = client_ip();

    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both your email address and password.'];
    }

    $user = DB::fetchOne(
        'SELECT u.*, b.is_active AS business_active
         FROM users u
         INNER JOIN businesses b ON b.id = u.business_id
         WHERE LOWER(u.email) = ?',
        [$email]
    );

    // Say what is actually wrong: an address no workspace uses is not a wrong password,
    // and it should not cost the person a 15 minute lockout to find that out.
    if (!$user) {
        return ['ok' => false, 'error' => 'No workspace uses this email address. Check the address, or create a workspace.'];
    }

    if (auth_is_rate_limited($email, $ip)) {
        return ['ok' => false, 'error' => 'Too many failed attempts for this email. Please wait 15 minutes and try again.'];
    }

    if (!password_verify($password, (string)$user['password_hash'])) {
        DB::insert(
            'INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 0, ?)',
            [$email, $ip, 'invalid_credentials']
        );
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }

    if ((int)$user['is_active'] !== 1 || (int)$user['business_active'] !== 1) {
        DB::insert(
            'INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 0, ?)',
            [$email, $ip, 'account_inactive']
        );
        return ['ok' => false, 'error' => 'Your account has been deactivated. Contact the business Owner.'];
    }

    // Rehash password if algorithm improved
    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        DB::query('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
    }

    auth_start_session_for_user($user, $remember, 'auth.login');
    return ['ok' => true, 'user' => $user];
}

/**
 * Open a signed-in session for a user row that has already been authenticated, by a
 * password or by a verified Google token. Everything that makes a session (id rotation,
 * the database row, the CSRF token, the optional remember cookie) lives here once.
 */
function auth_start_session_for_user(array $user, bool $remember = false, string $reason = 'auth.login'): void
{
    $ip = client_ip();

    // Regenerate session ID to prevent session fixation
    session_regenerate_id(true);
    $sessToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $sessToken);

    DB::insert(
        'INSERT INTO user_sessions (session_token_hash, user_id, business_id, ip_address, user_agent)
         VALUES (?, ?, ?, ?, ?)',
        [$tokenHash, (int)$user['id'], (int)$user['business_id'], $ip, substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)]
    );

    DB::insert(
        'INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 1, ?)',
        [strtolower((string)$user['email']), $ip, 'ok']
    );

    DB::query(
        'UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?',
        [$ip, (int)$user['id']]
    );

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['business_id'] = (int)$user['business_id'];
    $_SESSION['session_token'] = $sessToken;
    $_SESSION['last_activity'] = time();
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    if ($remember) {
        $remToken = bin2hex(random_bytes(32));
        DB::query('UPDATE users SET remember_token_hash = ? WHERE id = ?', [hash('sha256', $remToken), (int)$user['id']]);
        setcookie('YBT_REM', $user['id'] . ':' . $remToken, [
            'expires'  => time() + (86400 * 14),
            'path'     => app_config('app.base_path', '/') ?: '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    log_activity((int)$user['business_id'], (int)$user['id'], $reason, $user['full_name'] . ' signed in', 'user', (int)$user['id']);
}

function auth_destroy_session(): void
{
    $sessToken = (string)($_SESSION['session_token'] ?? '');
    if ($sessToken !== '') {
        try {
            DB::query('UPDATE user_sessions SET revoked_at = NOW() WHERE session_token_hash = ?', [hash('sha256', $sessToken)]);
        } catch (Throwable) {
        }
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    setcookie('YBT_REM', '', [
        'expires'  => time() - 3600,
        'path'     => app_config('app.base_path', '/') ?: '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_destroy();
    }
}

function auth_revoke_all_user_sessions(int $userId): void
{
    DB::query('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
    DB::query('UPDATE users SET remember_token_hash = NULL WHERE id = ?', [$userId]);
}

function auth_try_remember_cookie(): void
{
    if (!empty($_SESSION['user_id']) || empty($_COOKIE['YBT_REM'])) {
        return;
    }
    $parts = explode(':', (string)$_COOKIE['YBT_REM'], 2);
    if (count($parts) !== 2) {
        return;
    }
    [$uid, $token] = $parts;
    $uid = (int)$uid;
    if ($uid <= 0 || strlen($token) < 32) {
        return;
    }
    $user = DB::fetchOne(
        'SELECT u.*, b.is_active AS business_active FROM users u INNER JOIN businesses b ON b.id = u.business_id WHERE u.id = ?',
        [$uid]
    );
    if (!$user || (int)$user['is_active'] !== 1 || (int)$user['business_active'] !== 1 || empty($user['remember_token_hash'])) {
        return;
    }
    if (!hash_equals((string)$user['remember_token_hash'], hash('sha256', $token))) {
        return;
    }
    session_regenerate_id(true);
    $sessToken = bin2hex(random_bytes(32));
    DB::insert(
        'INSERT INTO user_sessions (session_token_hash, user_id, business_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)',
        [hash('sha256', $sessToken), $uid, (int)$user['business_id'], client_ip(), substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)]
    );
    $_SESSION['user_id'] = $uid;
    $_SESSION['business_id'] = (int)$user['business_id'];
    $_SESSION['session_token'] = $sessToken;
    $_SESSION['last_activity'] = time();
}

function auth_create_password_reset(string $email): ?string
{
    $email = strtolower(trim($email));
    $user = DB::fetchOne('SELECT id, business_id, email, is_active FROM users WHERE LOWER(email) = ? AND is_active = 1', [$email]);
    if (!$user) {
        return null;
    }
    $rawToken = bin2hex(random_bytes(32));
    $ttl = (int)app_config('security.reset_token_ttl', 3600);
    DB::query('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [(int)$user['id']]);
    DB::insert(
        'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))',
        [(int)$user['id'], hash('sha256', $rawToken), $ttl]
    );
    log_activity((int)$user['business_id'], (int)$user['id'], 'auth.reset_requested', 'Password reset token generated for ' . $user['email'], 'user', (int)$user['id']);
    return $rawToken;
}

function auth_consume_password_reset(string $rawToken, string $newPassword): array
{
    if (strlen($newPassword) < 8) {
        return ['ok' => false, 'error' => 'Password must be at least 8 characters long.'];
    }
    $row = DB::fetchOne(
        'SELECT prt.id, prt.user_id, u.business_id, u.email
         FROM password_reset_tokens prt
         INNER JOIN users u ON u.id = prt.user_id
         WHERE prt.token_hash = ? AND prt.used_at IS NULL AND prt.expires_at > NOW() AND u.is_active = 1',
        [hash('sha256', $rawToken)]
    );
    if (!$row) {
        return ['ok' => false, 'error' => 'This password reset link is invalid or has expired.'];
    }
    DB::transaction(function () use ($row, $newPassword): void {
        DB::query('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?', [(int)$row['id']]);
        DB::query('UPDATE users SET password_hash = ?, password_changed_at = NOW(), remember_token_hash = NULL WHERE id = ?', [password_hash($newPassword, PASSWORD_DEFAULT), (int)$row['user_id']]);
        DB::query('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL', [(int)$row['user_id']]);
    });
    log_activity((int)$row['business_id'], (int)$row['user_id'], 'auth.password_reset', 'Password was reset successfully for ' . $row['email'], 'user', (int)$row['user_id']);
    return ['ok' => true];
}
