<?php
/**
 * Nightly database backup.
 *
 * Vercel's cron calls this once a day. It dumps every table with its CREATE TABLE and
 * rows, gzips it, and stores the file in a private GitHub repository so a bad delete can
 * be recovered. Nothing here touches the running app's data.
 *
 * Environment:
 *   YBT_BACKUP_CRON_SECRET    shared secret the cron URL must carry
 *   YBT_BACKUP_GITHUB_TOKEN   token that may write to the backup repository only
 *   YBT_BACKUP_REPO           owner/name of the private backup repository
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$expected = (string)(getenv('YBT_BACKUP_CRON_SECRET') ?: (getenv('CRON_SECRET') ?: ''));
$given    = (string)($_GET['secret'] ?? ($_SERVER['HTTP_X_BACKUP_SECRET'] ?? ''));
if ($given === '') {
    // Vercel's scheduler sends the value of CRON_SECRET as a bearer token.
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (stripos($auth, 'bearer ') === 0) {
        $given = trim(substr($auth, 7));
    }
}
if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
    http_response_code(403);
    exit('forbidden');
}

$token = (string)(getenv('YBT_BACKUP_GITHUB_TOKEN') ?: '');
$repo  = (string)(getenv('YBT_BACKUP_REPO') ?: '');
if ($token === '' || $repo === '') {
    http_response_code(500);
    exit('backup destination is not configured');
}

/** One request to the GitHub contents API. */
function backup_github(string $method, string $repo, string $token, string $path, ?array $body = null): array
{
    $url = 'https://api.github.com/repos/' . $repo . '/contents/' . ltrim($path, '/');
    $ch  = curl_init($url);
    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: application/vnd.github+json',
        'Content-Type: application/json',
        'User-Agent: ideaflux-backup',
    ];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $code, 'data' => is_array($data) ? $data : []];
}

try {
    $pdo = DB::conn();
    $dump = "-- IdeaFlux CRM backup\n-- Generated: " . date('c') . "\n-- Server: " . gethostname() . "\n\n";
    $dump .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    $tables = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
        $tables[] = (string)$row[0];
    }

    $rowTotal = 0;
    foreach ($tables as $table) {
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')->fetch(PDO::FETCH_NUM);
        $dump  .= "DROP TABLE IF EXISTS `{$table}`;\n" . (string)($create[1] ?? '') . ";\n\n";

        $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '', $table) . '`')->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) {
            continue;
        }
        $columns = array_keys($rows[0]);
        $colList = '`' . implode('`,`', $columns) . '`';
        $chunks  = array_chunk($rows, 100);
        foreach ($chunks as $chunk) {
            $values = [];
            foreach ($chunk as $r) {
                $vals = [];
                foreach ($columns as $c) {
                    $v = $r[$c];
                    $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
                }
                $values[] = '(' . implode(',', $vals) . ')';
            }
            $dump .= "INSERT INTO `{$table}` ({$colList}) VALUES\n" . implode(",\n", $values) . ";\n";
            $rowTotal += count($chunk);
        }
        $dump .= "\n";
    }
    $dump .= "SET FOREIGN_KEY_CHECKS=1;\n";

    $gz    = gzencode($dump, 9);
    $path  = 'backups/ideaflux-' . date('Y-m-d') . '.sql.gz';
    $saved = backup_github('PUT', $repo, $token, $path, [
        'message' => 'Nightly backup ' . date('Y-m-d H:i'),
        'content' => base64_encode((string)$gz),
    ]);

    if ($saved['status'] >= 300) {
        app_log('error', 'Nightly backup upload failed: HTTP ' . $saved['status']);
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'upload failed', 'status' => $saved['status']]);
        exit;
    }

    // Keep the last 30 nightly files so the repository stays small.
    $list = backup_github('GET', $repo, $token, 'backups');
    $kept = 0;
    $removed = 0;
    if ($list['status'] === 200 && is_array($list['data'])) {
        $files = array_values(array_filter($list['data'], static fn($f): bool => is_array($f) && ($f['type'] ?? '') === 'file' && str_ends_with((string)($f['name'] ?? ''), '.sql.gz')));
        usort($files, static fn($a, $b): int => strcmp((string)$b['name'], (string)$a['name']));
        foreach ($files as $i => $f) {
            if ($i < 30) {
                $kept++;
                continue;
            }
            $del = backup_github('DELETE', $repo, $token, 'backups/' . $f['name'], [
                'message' => 'Prune old backup ' . $f['name'],
                'sha'     => (string)$f['sha'],
            ]);
            if ($del['status'] < 300) {
                $removed++;
            }
        }
    }

    app_log('info', 'Nightly backup stored: ' . $path . ' (' . strlen((string)$gz) . ' bytes, ' . count($tables) . ' tables, ' . $rowTotal . ' rows)');

    header('Content-Type: application/json');
    echo json_encode([
        'ok'      => true,
        'file'    => $path,
        'bytes'   => strlen((string)$gz),
        'tables'  => count($tables),
        'rows'    => $rowTotal,
        'kept'    => $kept,
        'removed' => $removed,
    ]);
} catch (Throwable $ex) {
    app_log('error', 'Nightly backup failed: ' . $ex->getMessage());
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => $ex->getMessage()]);
}
