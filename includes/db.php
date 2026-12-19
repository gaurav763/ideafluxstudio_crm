<?php
/**
 * Centralized PDO database connection manager.
 */

declare(strict_types=1);

final class DB
{
    private static ?PDO $pdo = null;

    public static function conn(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $cfg = app_config('db');
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            (int)$cfg['port'],
            $cfg['name'],
            $cfg['charset']
        );

        try {
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
                PDO::ATTR_TIMEOUT            => 8,
            ];
            if (!empty($cfg['ssl'])) {
                $caCandidates = [
                    getenv('YBT_DB_SSL_CA') ?: '',
                    '/etc/ssl/certs/ca-certificates.crt',
                    '/etc/pki/tls/certs/ca-bundle.crt',
                    '/etc/ssl/cert.pem',
                ];
                if (defined('PDO::MYSQL_ATTR_SSL_CA')) {
                    foreach ($caCandidates as $ca) {
                        if ($ca !== '' && is_file($ca)) {
                            $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
                            break;
                        }
                    }
                }
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }
            self::$pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        } catch (PDOException $e) {
            app_log('error', 'Database connection failed: ' . $e->getMessage());
            http_response_code(503);
            $isVercel = !empty(app_config('app.is_vercel'));
            $hostUnset = in_array((string)($cfg['host'] ?? ''), ['', '127.0.0.1', 'localhost'], true);
            $safeDetail = $isVercel && $hostUnset
                ? 'No external MySQL/MariaDB host is configured yet on Vercel. Add YBT_DB_HOST, YBT_DB_PORT, YBT_DB_NAME, YBT_DB_USER, YBT_DB_PASS, and YBT_DB_SSL=1 in Vercel Project Settings → Environment Variables, then redeploy.'
                : 'Ideafluxstudio_crm could not connect to the database. Please verify MySQL/MariaDB is running and check your credentials, port, and SSL setting (YBT_DB_SSL=1 for cloud databases).';
            if (is_api_request()) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => $safeDetail]);
            } else {
                echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Service Unavailable — Ideafluxstudio_crm</title><style>body{font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F172A;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px}.box{max-width:520px;background:#fff;border:1px solid #E2E8F0;border-radius:8px;padding:32px;text-align:center}h1{font-size:20px;margin:0 0 10px}p{color:#64748B;font-size:14px;line-height:1.6;margin:0}</style></head><body><div class="box"><h1>Database Unavailable</h1><p>' . e($safeDetail) . '</p></div></body></html>';
            }
            exit;
        }

        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::conn()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchValue(string $sql, array $params = [], mixed $default = null): mixed
    {
        $val = self::query($sql, $params)->fetchColumn();
        return $val === false ? $default : $val;
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int)self::conn()->lastInsertId();
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::conn();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        try {
            $result = $fn($pdo);
            if ($started) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
