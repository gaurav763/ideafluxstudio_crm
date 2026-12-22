<?php
/**
 * Platform (operator) admin helpers.
 *
 * This is the login for the person who runs the CRM service, not for any customer.
 * It is deliberately separate from tenant accounts: its own table, its own session key,
 * and nothing in the customer-facing UI links to it.
 */

declare(strict_types=1);

function pa_ensure_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    DB::query(
        'CREATE TABLE IF NOT EXISTS `platform_admins` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `email` VARCHAR(180) NOT NULL,
            `full_name` VARCHAR(150) NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `last_login_at` DATETIME NULL,
            `last_login_ip` VARCHAR(64) NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_pa_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $done = true;
}

function pa_configured(): bool
{
    pa_ensure_table();
    return (int)DB::fetchValue('SELECT COUNT(*) FROM platform_admins', [], 0) > 0;
}

/** The first workspace is the operator's own (IdeaFlux Studio); only its Owner can create the first admin. */
function pa_first_business_id(): int
{
    return (int)DB::fetchValue('SELECT MIN(id) FROM businesses', [], 0);
}

/**
 * Create the first operator account.
 * Gated on a valid Owner sign-in of the first workspace, so the setup form cannot be
 * claimed by a stranger while the console is still empty.
 */
function pa_create_first_admin(string $adminEmail, string $adminPassword, string $tenantEmail, string $tenantPassword): array
{
    pa_ensure_table();
    if (pa_configured()) {
        return ['ok' => false, 'error' => 'An operator account already exists.'];
    }

    $ip = client_ip();
    $recent = (int)DB::fetchValue(
        "SELECT COUNT(*) FROM login_attempts
         WHERE reason = 'admin_setup' AND succeeded = 0
           AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)
           AND ip_address = ?",
        [$ip],
        0
    );
    if ($recent >= 5) {
        return ['ok' => false, 'error' => 'Too many attempts. Please wait 15 minutes.'];
    }

    $adminEmail = strtolower(trim($adminEmail));
    $tenantEmail = strtolower(trim($tenantEmail));

    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Enter a valid admin email address.'];
    }
    if (strlen($adminPassword) < 10) {
        return ['ok' => false, 'error' => 'The admin password must be at least 10 characters.'];
    }

    $bizId = pa_first_business_id();
    $tenant = $bizId > 0
        ? DB::fetchOne(
            'SELECT id, business_id, email, password_hash FROM users
             WHERE LOWER(email) = ? AND business_id = ? AND role_slug = \'owner\' AND is_active = 1',
            [$tenantEmail, $bizId]
        )
        : null;

    if (!$tenant || !password_verify($tenantPassword, (string)$tenant['password_hash'])) {
        DB::insert(
            "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 0, 'admin_setup')",
            [$tenantEmail, $ip]
        );
        return ['ok' => false, 'error' => 'The workspace owner email and password did not match.'];
    }

    DB::insert(
        'INSERT INTO platform_admins (email, full_name, password_hash, is_active) VALUES (?, ?, ?, 1)',
        [$adminEmail, 'Operator', password_hash($adminPassword, PASSWORD_DEFAULT)]
    );
    DB::insert(
        "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 1, 'admin_setup')",
        [$adminEmail, $ip]
    );
    app_log('info', 'First platform admin created: ' . $adminEmail . ' (authorised by workspace owner ' . $tenantEmail . ')');

    return pa_attempt_login($adminEmail, $adminPassword);
}

function pa_current(): ?array
{
    $id = (int)($_SESSION['platform_admin_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    pa_ensure_table();
    $row = DB::fetchOne('SELECT * FROM platform_admins WHERE id = ? AND is_active = 1', [$id]);
    return $row ?: null;
}

function pa_require(): array
{
    $admin = pa_current();
    if ($admin === null) {
        header('Location: ' . app_url('admin.php'));
        exit;
    }
    return $admin;
}

function pa_logout(): void
{
    unset($_SESSION['platform_admin_id']);
}

function pa_attempt_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    $ip = client_ip();

    $recent = (int)DB::fetchValue(
        "SELECT COUNT(*) FROM login_attempts
         WHERE reason = 'admin_login' AND succeeded = 0
           AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)
           AND (email = ? OR ip_address = ?)",
        [$email, $ip],
        0
    );
    if ($recent >= 5) {
        return ['ok' => false, 'error' => 'Too many failed attempts. Please wait 15 minutes.'];
    }

    $row = DB::fetchOne('SELECT * FROM platform_admins WHERE LOWER(email) = ?', [$email]);
    if (!$row || (int)$row['is_active'] !== 1 || !password_verify($password, (string)$row['password_hash'])) {
        DB::insert(
            "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 0, 'admin_login')",
            [$email, $ip]
        );
        return ['ok' => false, 'error' => 'Invalid admin email or password.'];
    }

    session_regenerate_id(true);
    $_SESSION['platform_admin_id'] = (int)$row['id'];
    DB::query('UPDATE platform_admins SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?', [$ip, (int)$row['id']]);
    DB::insert(
        "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 1, 'admin_login')",
        [$email, $ip]
    );
    app_log('info', 'Platform admin signed in: ' . $email);
    return ['ok' => true, 'admin' => $row];
}

/** Format a database UTC timestamp for display in IST. */
function pa_ist(?string $utcSql): string
{
    if ($utcSql === null || trim((string)$utcSql) === '' || str_starts_with((string)$utcSql, '0000')) {
        return '—';
    }
    try {
        $d = new DateTime((string)$utcSql, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone('Asia/Kolkata'));
        return $d->format('d M Y, h:i A');
    } catch (Throwable) {
        return (string)$utcSql;
    }
}

/** Start of today / this week / this month in IST, expressed as a UTC datetime for SQL comparisons. */
function pa_period_start(string $which): string
{
    $tz = new DateTimeZone('Asia/Kolkata');
    $now = new DateTime('now', $tz);
    if ($which === 'today') {
        $d = new DateTime('today', $tz);
    } elseif ($which === 'week') {
        $d = new DateTime('monday this week', $tz);
    } else {
        $d = new DateTime($now->format('Y-m-01') . ' 00:00:00', $tz);
    }
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Y-m-d H:i:s');
}

function pa_utc_ago(int $minutes): string
{
    $d = new DateTime('now', new DateTimeZone('UTC'));
    $d->modify('-' . $minutes . ' minutes');
    return $d->format('Y-m-d H:i:s');
}

/** Days since a UTC timestamp, or null when there is none. */
function pa_days_since(?string $utcSql): ?int
{
    if ($utcSql === null || trim((string)$utcSql) === '' || str_starts_with((string)$utcSql, '0000')) {
        return null;
    }
    try {
        $then = new DateTime((string)$utcSql, new DateTimeZone('UTC'));
        $now = new DateTime('now', new DateTimeZone('UTC'));
        return (int)floor(($now->getTimestamp() - $then->getTimestamp()) / 86400);
    } catch (Throwable) {
        return null;
    }
}
