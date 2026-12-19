<?php
/**
 * Safe CSV export helper (prevents CSV formula injection).
 */

declare(strict_types=1);

final class ExportService
{
    public static function sanitizeCell(mixed $val): string
    {
        $s = (string)($val ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    public static function streamCsv(string $filename, array $headers, array $rows): never
    {
        $safeName = sanitize_filename($filename);
        if (!str_ends_with(strtolower($safeName), '.csv')) {
            $safeName .= '.csv';
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            $clean = [];
            foreach ($row as $cell) {
                $clean[] = self::sanitizeCell($cell);
            }
            fputcsv($out, $clean);
        }
        fclose($out);
        exit;
    }
}
