<?php
/**
 * Currency, Indian/International numbering, date, and amount-in-words formatting.
 * Zero dependency on intl extension.
 */

declare(strict_types=1);

function regional_config(?int $businessId = null): array
{
    $defaults = app_defaults('regional');
    if ($businessId === null) {
        $user = current_user();
        $businessId = $user ? (int)$user['business_id'] : 0;
    }
    if ($businessId <= 0) {
        return $defaults;
    }
    return get_business_settings_group($businessId, 'regional', $defaults);
}

function format_number_indian(float $num, int $decimals = 2): string
{
    $negative = $num < 0;
    $abs = abs($num);
    $formatted = number_format($abs, $decimals, '.', '');
    $parts = explode('.', $formatted);
    $intPart = $parts[0];
    $decPart = $parts[1] ?? '';

    if (strlen($intPart) > 3) {
        $last3 = substr($intPart, -3);
        $rest = substr($intPart, 0, -3);
        $rest = (string)preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $intPart = $rest . ',' . $last3;
    }

    $out = $decimals > 0 ? ($intPart . '.' . $decPart) : $intPart;
    return $negative ? '-' . $out : $out;
}

function format_money(float|int|string|null $amount, ?string $currencySymbol = null, ?int $businessId = null): string
{
    $val = (float)($amount ?? 0);
    $reg = regional_config($businessId);
    $symbol = $currencySymbol ?? (string)($reg['currency_symbol'] ?? '₹');
    $decimals = (int)($reg['decimals'] ?? 2);
    $mode = (string)($reg['number_format'] ?? 'indian');
    $negative = $val < 0;
    $formatted = $mode === 'indian'
        ? format_number_indian(abs($val), $decimals)
        : number_format(abs($val), $decimals, '.', ',');
    return ($negative ? '-' : '') . $symbol . $formatted;
}

function format_date(?string $date, ?int $businessId = null): string
{
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    $reg = regional_config($businessId);
    $fmt = (string)($reg['date_format'] ?? 'd M Y');
    return date($fmt, $ts);
}

function format_datetime(?string $datetime, ?int $businessId = null): string
{
    if (!$datetime || $datetime === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return e($datetime);
    }
    $reg = regional_config($businessId);
    $fmt = (string)($reg['date_format'] ?? 'd M Y') . ', ' . (string)($reg['time_format'] ?? 'h:i A');
    return date($fmt, $ts);
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $val = $bytes / 1024;
    foreach ($units as $u) {
        if ($val < 1024) {
            return number_format($val, 1) . ' ' . $u;
        }
        $val /= 1024;
    }
    return number_format($val, 1) . ' PB';
}

function amount_in_words_inr(float $amount): string
{
    $amount = round(abs($amount), 2);
    $rupees = (int)floor($amount);
    $paise = (int)round(($amount - $rupees) * 100);

    $ones = [
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
        6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
        11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
        16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
    ];
    $tens = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
    ];

    $twoDigit = static function (int $n) use ($ones, $tens): string {
        if ($n < 20) {
            return $ones[$n];
        }
        return trim($tens[(int)floor($n / 10)] . ' ' . $ones[$n % 10]);
    };

    $convert = static function (int $n) use ($twoDigit, $ones): string {
        if ($n === 0) {
            return 'Zero';
        }
        $parts = [];
        if ($n >= 10000000) {
            $crores = (int)floor($n / 10000000);
            $parts[] = ($crores >= 100 ? $ones[(int)floor($crores / 100)] . ' Hundred ' : '') . $twoDigit($crores % 100) . ' Crore';
            $n %= 10000000;
        }
        if ($n >= 100000) {
            $parts[] = $twoDigit((int)floor($n / 100000)) . ' Lakh';
            $n %= 100000;
        }
        if ($n >= 1000) {
            $parts[] = $twoDigit((int)floor($n / 1000)) . ' Thousand';
            $n %= 1000;
        }
        if ($n >= 100) {
            $parts[] = $ones[(int)floor($n / 100)] . ' Hundred';
            $n %= 100;
        }
        if ($n > 0) {
            $parts[] = $twoDigit($n);
        }
        return trim(implode(' ', array_filter($parts)));
    };

    $text = 'Rupees ' . $convert($rupees);
    if ($paise > 0) {
        $text .= ' and ' . $twoDigit($paise) . ' Paise';
    }
    return $text . ' Only';
}

function label_from_slug(string $slug): string
{
    $map = [
        'bank_transfer' => 'Bank Transfer',
        'upi'           => 'UPI',
        'non_gst'       => 'Non-GST',
        'gst'           => 'GST Invoice',
        'gst_intra'     => 'Intra-State GST (CGST + SGST)',
        'gst_inter'     => 'Inter-State GST (IGST)',
        'credit_note'   => 'Credit Note',
        'in_progress'   => 'In Progress',
        'partial'       => 'Partially Paid',
    ];
    return $map[strtolower($slug)] ?? ucwords(str_replace('_', ' ', $slug));
}
