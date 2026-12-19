<?php
/**
 * Pure-PHP Vector PDF 1.4 Generator for Invoices & Quotations.
 * Requires zero external Composer packages or binaries.
 */

declare(strict_types=1);

final class PdfService
{
    private array $ops = [];
    private float $pageW = 595.28; // A4 pt
    private float $pageH = 841.89;

    private static function esc(string $text): string
    {
        // Replace common non-ASCII symbols cleanly for WinAnsi Helvetica
        $text = str_replace(['₹', '–', '—', '’', '‘', '“', '”', '•'], ['Rs. ', '-', '-', "'", "'", '"', '"', '-'], $text);
        $conv = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $text);
        if ($conv !== false) {
            $text = $conv;
        }
        $text = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $text);
        return $text;
    }

    private function setStrokeColor(float $r, float $g, float $b): void
    {
        $this->ops[] = sprintf('%.3f %.3f %.3f RG', $r, $g, $b);
    }

    private function setFillColor(float $r, float $g, float $b): void
    {
        $this->ops[] = sprintf('%.3f %.3f %.3f rg', $r, $g, $b);
    }

    private function rect(float $x, float $y, float $w, float $h, bool $fill = false, bool $stroke = false): void
    {
        $op = ($fill && $stroke) ? 'B' : ($fill ? 'f' : 'S');
        $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re %s', $x, $y, $w, $h, $op);
    }

    private function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.6): void
    {
        $this->ops[] = sprintf('%.2f w %.2f %.2f m %.2f %.2f l S', $w, $x1, $y1, $x2, $y2);
    }

    private function text(float $x, float $y, string $str, float $size = 9.5, bool $bold = false, float $r = 0.06, float $g = 0.09, float $b = 0.16): void
    {
        $font = $bold ? '/F2' : '/F1';
        $this->ops[] = sprintf('%.3f %.3f %.3f rg BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET', $r, $g, $b, $font, $size, $x, $y, self::esc($str));
    }

    private function textRight(float $xRight, float $y, string $str, float $size = 9.5, bool $bold = false, float $r = 0.06, float $g = 0.09, float $b = 0.16): void
    {
        // Approximate Helvetica char width for right alignment
        $clean = str_replace(['₹'], ['Rs. '], $str);
        $avgW = $size * ($bold ? 0.56 : 0.52);
        $est = strlen($clean) * $avgW;
        $this->text($xRight - $est, $y, $str, $size, $bold, $r, $g, $b);
    }

    private function buildDocument(): string
    {
        $stream = implode("\n", $this->ops);
        $objs = [];
        $objs[] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
        $objs[] = '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj';
        $objs[] = sprintf('3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >> endobj', $this->pageW, $this->pageH);
        $objs[] = '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >> endobj';
        $objs[] = '5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >> endobj';
        $objs[] = sprintf("6 0 obj << /Length %d >> stream\n%s\nendstream endobj", strlen($stream), $stream);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objs as $o) {
            $offsets[] = strlen($pdf);
            $pdf .= $o . "\n";
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size " . (count($objs) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF";
        return $pdf;
    }

    private static function moneyPlain(float|int|string $v): string
    {
        return 'Rs. ' . format_number_indian((float)$v, 2);
    }

    public static function renderInvoicePdf(array $inv): string
    {
        return self::renderDocPdf($inv, 'INVOICE', (string)$inv['invoice_number'], (string)$inv['invoice_date'], (string)($inv['due_date'] ?? ''));
    }

    public static function renderQuotationPdf(array $q): string
    {
        return self::renderDocPdf($q, 'QUOTATION', (string)$q['quotation_number'], (string)$q['quotation_date'], (string)($q['valid_until'] ?? ''));
    }

    private static function renderDocPdf(array $doc, string $docLabel, string $docNo, string $docDate, string $dueDate): string
    {
        $p = new self();
        $biz = is_array($doc['business_snapshot'] ?? null) ? $doc['business_snapshot'] : [];
        $cust = is_array($doc['customer_snapshot'] ?? null) ? $doc['customer_snapshot'] : [];
        $items = is_array($doc['items'] ?? null) ? $doc['items'] : [];

        // Top sky blue accent bar
        $p->setFillColor(0.055, 0.647, 0.914);
        $p->rect(0, 826, 595.28, 16, true, false);

        // Business block
        $bizName = (string)($biz['name'] ?? 'Ideafluxstudio_crm');
        $p->text(40, 790, $bizName, 16, true, 0.03, 0.35, 0.52);
        $by = 774;
        foreach ([$biz['address_line1'] ?? '', trim(($biz['city'] ?? '') . ' ' . ($biz['state'] ?? '') . ' ' . ($biz['postal_code'] ?? '')), $biz['phone'] ? 'Phone: ' . $biz['phone'] : '', $biz['email'] ? 'Email: ' . $biz['email'] : '', !empty($biz['gstin']) ? 'GSTIN: ' . $biz['gstin'] : ''] as $line) {
            if (trim((string)$line) !== '') {
                $p->text(40, $by, substr((string)$line, 0, 62), 8.5, false, 0.39, 0.45, 0.55);
                $by -= 12;
            }
        }

        // Document heading
        $p->textRight(555, 790, $docLabel, 18, true, 0.06, 0.09, 0.16);
        $p->textRight(555, 772, '#' . $docNo, 10.5, true, 0.055, 0.647, 0.914);
        $p->textRight(555, 756, 'Date: ' . format_date($docDate), 9, false, 0.39, 0.45, 0.55);
        if ($dueDate !== '') {
            $p->textRight(555, 743, ($docLabel === 'QUOTATION' ? 'Valid Until: ' : 'Due Date: ') . format_date($dueDate), 9, false, 0.39, 0.45, 0.55);
        }
        $p->textRight(555, 730, 'Status: ' . strtoupper((string)($doc['status'] ?? '')), 8.5, true, 0.06, 0.09, 0.16);

        // Divider
        $p->setStrokeColor(0.89, 0.91, 0.94);
        $p->line(40, 702, 555, 702, 1.0);

        // Bill To
        $p->text(40, 684, 'BILL TO', 8, true, 0.39, 0.45, 0.55);
        $custTitle = (string)(($cust['company_name'] ?? '') ?: ($cust['full_name'] ?? $doc['customer_name'] ?? 'Customer'));
        $p->text(40, 669, substr($custTitle, 0, 50), 11, true);
        $cy = 655;
        if (!empty($cust['company_name']) && !empty($cust['full_name'])) {
            $p->text(40, $cy, 'Attn: ' . $cust['full_name'], 8.5, false, 0.39, 0.45, 0.55);
            $cy -= 12;
        }
        foreach ([$cust['billing_address'] ?? '', trim(($cust['city'] ?? '') . ' ' . ($cust['state'] ?? '') . ' ' . ($cust['postal_code'] ?? '')), !empty($cust['mobile']) ? 'Phone: ' . $cust['mobile'] : '', !empty($cust['gstin']) ? 'GSTIN: ' . $cust['gstin'] : ''] as $line) {
            if (trim((string)$line) !== '') {
                $p->text(40, $cy, substr((string)$line, 0, 58), 8.5, false, 0.39, 0.45, 0.55);
                $cy -= 12;
            }
        }

        // Table Header
        $ty = 588;
        $p->setFillColor(0.945, 0.961, 0.976);
        $p->rect(40, $ty - 6, 515, 22, true, false);
        $p->text(48, $ty + 2, 'Item / Description', 8.5, true);
        $p->text(260, $ty + 2, 'HSN', 8.5, true);
        $p->textRight(345, $ty + 2, 'Qty', 8.5, true);
        $p->textRight(420, $ty + 2, 'Rate', 8.5, true);
        $p->textRight(475, $ty + 2, 'Tax %', 8.5, true);
        $p->textRight(548, $ty + 2, 'Total', 8.5, true);

        $ry = $ty - 24;
        foreach (array_slice($items, 0, 14) as $it) {
            $p->text(48, $ry, substr((string)$it['item_name'], 0, 42), 8.8, true);
            $p->text(260, $ry, substr((string)($it['hsn_sac'] ?? '-'), 0, 10), 8.2, false, 0.39, 0.45, 0.55);
            $p->textRight(345, $ry, rtrim(rtrim((string)$it['quantity'], '0'), '.'), 8.5);
            $p->textRight(420, $ry, format_number_indian((float)$it['unit_price'], 2), 8.5);
            $p->textRight(475, $ry, format_number_indian((float)$it['tax_rate'], 1) . '%', 8.5);
            $p->textRight(548, $ry, format_number_indian((float)$it['line_total'], 2), 8.8, true);

            $p->setStrokeColor(0.91, 0.93, 0.96);
            $p->line(40, $ry - 8, 555, $ry - 8, 0.4);
            $ry -= 22;
        }

        // Totals Box
        $sumY = max(180, $ry - 18);
        $p->text(340, $sumY, 'Subtotal:', 9, false, 0.39, 0.45, 0.55);
        $p->textRight(548, $sumY, self::moneyPlain($doc['subtotal'] ?? 0), 9);
        $sumY -= 15;
        if ((float)($doc['discount_total'] ?? 0) > 0) {
            $p->text(340, $sumY, 'Discount:', 9, false, 0.39, 0.45, 0.55);
            $p->textRight(548, $sumY, '-' . self::moneyPlain($doc['discount_total']), 9);
            $sumY -= 15;
        }
        if ((float)($doc['cgst_total'] ?? 0) > 0) {
            $p->text(340, $sumY, 'CGST:', 9, false, 0.39, 0.45, 0.55);
            $p->textRight(548, $sumY, self::moneyPlain($doc['cgst_total']), 9);
            $sumY -= 15;
            $p->text(340, $sumY, 'SGST:', 9, false, 0.39, 0.45, 0.55);
            $p->textRight(548, $sumY, self::moneyPlain($doc['sgst_total']), 9);
            $sumY -= 15;
        }
        if ((float)($doc['igst_total'] ?? 0) > 0) {
            $p->text(340, $sumY, 'IGST:', 9, false, 0.39, 0.45, 0.55);
            $p->textRight(548, $sumY, self::moneyPlain($doc['igst_total']), 9);
            $sumY -= 15;
        }

        $p->setStrokeColor(0.06, 0.09, 0.16);
        $p->line(338, $sumY + 5, 555, $sumY + 5, 1.0);
        $sumY -= 10;
        $p->text(340, $sumY, 'GRAND TOTAL:', 10.5, true);
        $p->textRight(548, $sumY, self::moneyPlain($doc['grand_total'] ?? 0), 10.5, true, 0.03, 0.35, 0.52);

        if ($docLabel === 'INVOICE') {
            $sumY -= 16;
            $p->text(340, $sumY, 'Amount Paid:', 9, false, 0.09, 0.64, 0.29);
            $p->textRight(548, $sumY, self::moneyPlain($doc['amount_paid'] ?? 0), 9, false, 0.09, 0.64, 0.29);
            $sumY -= 15;
            $p->text(340, $sumY, 'Balance Due:', 9.5, true, 0.86, 0.15, 0.15);
            $p->textRight(548, $sumY, self::moneyPlain($doc['balance_due'] ?? 0), 9.5, true, 0.86, 0.15, 0.15);
        }

        // Amount in words
        $wordsY = max(120, $sumY - 26);
        $p->text(40, $wordsY, 'Amount in Words: ' . substr(amount_in_words_inr((float)($doc['grand_total'] ?? 0)), 0, 88), 8.2, false, 0.39, 0.45, 0.55);

        // Bank details & notes
        if (!empty($biz['bank_name']) || !empty($biz['upi_id'])) {
            $p->text(40, 108, 'PAYMENT DETAILS', 8, true, 0.39, 0.45, 0.55);
            $bankLine = trim(($biz['bank_name'] ?? '') . (!empty($biz['bank_ifsc']) ? ' | IFSC: ' . $biz['bank_ifsc'] : '') . (!empty($biz['upi_id']) ? ' | UPI: ' . $biz['upi_id'] : ''));
            $p->text(40, 95, substr($bankLine, 0, 92), 8, false, 0.39, 0.45, 0.55);
        }
        if (!empty($doc['notes'])) {
            $p->text(40, 74, 'Notes: ' . substr((string)$doc['notes'], 0, 92), 8, false, 0.39, 0.45, 0.55);
        }

        $p->setStrokeColor(0.89, 0.91, 0.94);
        $p->line(40, 52, 555, 52, 0.6);
        $p->text(40, 38, 'Generated by Ideafluxstudio_crm — ' . ($doc['footer_text'] ?? 'Thank you for your business.'), 7.5, false, 0.58, 0.64, 0.72);
        $p->textRight(555, 38, 'Authorized Signatory', 8, true, 0.39, 0.45, 0.55);

        return $p->buildDocument();
    }
}
