<?php

declare(strict_types=1);

namespace WTSBill\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use WTSBill\Core\Database;
use WTSBill\Core\Response;
use WTSBill\Core\Session;

/**
 * Shared CA-Friendly Report Context, PDF (Dompdf), Excel (SpreadsheetML), and CSV Exporter.
 */
class CaReportExportService
{
    /**
     * Fetch company & branch header details from the database (never hardcoded).
     */
    public static function getCompanyContext(int $companyId, int $branchId = 0): array
    {
        $company = Database::selectOne(
            "SELECT id, name, legal_name, gstin, pan, email, phone, address_line1, address_line2, city, state, state_code, pincode, logo_url, financial_year_start
             FROM companies WHERE id = ? AND deleted_at IS NULL LIMIT 1",
            [$companyId]
        ) ?: [];

        $branch = [];
        if ($branchId > 0) {
            $branch = Database::selectOne(
                "SELECT id, name, code, gstin, address, city, state, state_code, pincode, phone, email
                 FROM branches WHERE id = ? AND company_id = ? AND deleted_at IS NULL LIMIT 1",
                [$branchId, $companyId]
            ) ?: [];
        }

        $addressParts = array_filter([
            $branch['address'] ?? $company['address_line1'] ?? '',
            $company['address_line2'] ?? '',
            $branch['city'] ?? $company['city'] ?? '',
            $branch['state'] ?? $company['state'] ?? '',
            $branch['pincode'] ?? $company['pincode'] ?? '',
        ], static fn($v) => trim((string)$v) !== '');

        return [
            'name' => (string)(!empty($company['legal_name']) ? $company['legal_name'] : ($company['name'] ?? 'WTSBill ERP')),
            'trade_name' => (string)($company['name'] ?? 'WTSBill ERP'),
            'gstin' => (string)(!empty($branch['gstin']) ? $branch['gstin'] : ($company['gstin'] ?? 'Not Registered')),
            'pan' => (string)($company['pan'] ?? ''),
            'email' => (string)(!empty($branch['email']) ? $branch['email'] : ($company['email'] ?? '')),
            'phone' => (string)(!empty($branch['phone']) ? $branch['phone'] : ($company['phone'] ?? '')),
            'address' => implode(', ', $addressParts),
            'logo_url' => (string)($company['logo_url'] ?? ''),
            'branch_name' => !empty($branch['name']) ? (string)$branch['name'] : 'All Branches (Consolidated)',
        ];
    }

    /**
     * Compute Indian Financial Year label (e.g. FY 2026-27) from a date.
     */
    public static function getFinancialYear(?string $date = null): string
    {
        $ts = $date ? strtotime($date) : time();
        if (!$ts) {
            $ts = time();
        }
        $month = (int)date('n', $ts);
        $year = (int)date('Y', $ts);
        $startYear = $month >= 4 ? $year : ($year - 1);
        $endShort = substr((string)($startYear + 1), -2);
        return "FY {$startYear}-{$endShort}";
    }

    /**
     * Format date strictly in DD-MM-YYYY for CA presentation.
     */
    public static function formatDate(?string $date): string
    {
        if (!$date || trim($date) === '') {
            return '-';
        }
        $ts = strtotime($date);
        return $ts ? date('d-m-Y', $ts) : '-';
    }

    /**
     * Export a structured CA-grade A4 PDF using Dompdf.
     *
     * Expected $config keys:
     * - title: string
     * - subtitle?: string
     * - filename: string (without .pdf)
     * - orientation?: 'portrait'|'landscape'
     * - company: array (from getCompanyContext)
     * - period: string
     * - financial_year?: string
     * - reference?: string
     * - summary?: array of ['label' => string, 'value' => string]
     * - columns: array of ['label' => string, 'align' => 'left'|'right'|'center']
     * - rows: array of array of scalar/string cell values
     * - totals?: array of scalar/string cell values matching columns
     * - disclaimer?: string
     * - show_authorization?: bool
     */
    public static function exportPdf(array $config): Response
    {
        $title = (string)($config['title'] ?? 'Financial Report');
        $subtitle = (string)($config['subtitle'] ?? '');
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($config['filename'] ?? 'WTSBill_Report'));
        $orientation = ($config['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
        $company = $config['company'] ?? self::getCompanyContext((int)(Session::getCompanyId() ?? 1));
        $period = (string)($config['period'] ?? date('d-m-Y'));
        $fy = (string)($config['financial_year'] ?? self::getFinancialYear());
        $reference = (string)($config['reference'] ?? ('REF-' . date('Ymd-His')));
        $summary = $config['summary'] ?? [];
        $columns = $config['columns'] ?? [];
        $rows = $config['rows'] ?? [];
        $totals = $config['totals'] ?? null;
        $disclaimer = (string)($config['disclaimer'] ?? '');
        $showAuth = (bool)($config['show_authorization'] ?? true);
        $generatedAt = date('d-m-Y H:i:s');

        $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $summaryHtml = '';
        if (!empty($summary)) {
            $summaryHtml .= '<table class="summary-grid"><tr>';
            foreach ($summary as $item) {
                $summaryHtml .= '<td class="summary-cell"><div class="sum-lbl">' . $esc($item['label'] ?? '') . '</div><div class="sum-val">' . $esc($item['value'] ?? '') . '</div></td>';
            }
            $summaryHtml .= '</tr></table>';
        }

        $theadHtml = '<tr>';
        foreach ($columns as $col) {
            $align = $col['align'] ?? 'left';
            $theadHtml .= '<th style="text-align:' . $esc($align) . ';">' . $esc($col['label'] ?? '') . '</th>';
        }
        $theadHtml .= '</tr>';

        $tbodyHtml = '';
        if (empty($rows)) {
            $tbodyHtml = '<tr><td colspan="' . max(1, count($columns)) . '" style="text-align:center;color:#64748B;padding:18px;">No records found for the selected reporting period and filters.</td></tr>';
        } else {
            foreach ($rows as $row) {
                $tbodyHtml .= '<tr>';
                foreach ($columns as $idx => $col) {
                    $align = $col['align'] ?? 'left';
                    $val = $row[$idx] ?? '';
                    $cls = $align === 'right' ? ' class="num"' : '';
                    $tbodyHtml .= '<td' . $cls . ' style="text-align:' . $esc($align) . ';">' . $esc($val) . '</td>';
                }
                $tbodyHtml .= '</tr>';
            }
        }

        $tfootHtml = '';
        if (!empty($totals)) {
            $tfootHtml = '<tfoot><tr class="totals-row">';
            foreach ($columns as $idx => $col) {
                $align = $col['align'] ?? 'left';
                $val = $totals[$idx] ?? '';
                $tfootHtml .= '<td style="text-align:' . $esc($align) . ';">' . $esc($val) . '</td>';
            }
            $tfootHtml .= '</tr></tfoot>';
        }

        $disclaimerHtml = $disclaimer !== ''
            ? '<div class="disclaimer">' . $esc($disclaimer) . '</div>'
            : '';

        $authHtml = $showAuth
            ? '<table class="auth-table"><tr>
                    <td><div class="auth-line">Prepared By</div></td>
                    <td><div class="auth-line">Checked By</div></td>
                    <td><div class="auth-line">Authorized Signature</div></td>
                    <td><div class="auth-line">Company Stamp</div></td>
               </tr></table>'
            : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$esc($title)}</title>
<style>
    @page { size: A4 {$orientation}; margin: 14mm 11mm 16mm 11mm; }
    body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 8.8pt; color: #0F172A; margin: 0; padding: 0; line-height: 1.35; }
    .header-box { border-bottom: 2px solid #355872; padding-bottom: 8px; margin-bottom: 10px; }
    .header-top { width: 100%; border-collapse: collapse; }
    .company-name { font-size: 13pt; font-weight: bold; color: #355872; text-transform: uppercase; }
    .company-meta { font-size: 7.8pt; color: #475569; margin-top: 2px; }
    .report-title-bar { background: #EBF5FC; border-left: 4px solid #355872; padding: 6px 10px; margin-bottom: 10px; }
    .report-title { font-size: 11.5pt; font-weight: bold; color: #355872; margin: 0; }
    .report-sub { font-size: 8pt; color: #334155; margin-top: 2px; }
    .summary-grid { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-bottom: 10px; }
    .summary-cell { background: #F7F8F0; border: 1px solid #7AAACE; border-top: 3px solid #355872; padding: 6px 8px; }
    .sum-lbl { font-size: 7pt; text-transform: uppercase; color: #475569; font-weight: bold; }
    .sum-val { font-size: 10pt; font-weight: bold; color: #0F172A; margin-top: 2px; }
    table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    table.data-table thead { display: table-header-group; }
    table.data-table tr { page-break-inside: avoid; }
    table.data-table th { background: #355872; color: #FFFFFF; font-size: 7.6pt; font-weight: bold; text-transform: uppercase; padding: 6px 6px; border: 1px solid #2A485E; }
    table.data-table td { padding: 5px 6px; border: 1px solid #E2E8F0; font-size: 8pt; }
    table.data-table tbody tr:nth-child(even) { background: #F8FAFC; }
    table.data-table td.num { font-family: DejaVu Sans, monospace; }
    table.data-table tr.totals-row td { background: #EBF5FC; color: #355872; font-weight: bold; border-top: 2px solid #355872; border-bottom: 2px solid #355872; }
    .disclaimer { background: #FEFCE8; border: 1px solid #EAB308; color: #713F12; font-size: 7.5pt; padding: 5px 8px; margin-bottom: 10px; }
    .auth-table { width: 100%; border-collapse: separate; border-spacing: 14px 0; margin-top: 24px; page-break-inside: avoid; }
    .auth-table td { width: 25%; text-align: center; vertical-align: bottom; padding-top: 26px; }
    .auth-line { border-top: 1px dashed #64748B; padding-top: 4px; font-size: 7.5pt; font-weight: bold; color: #334155; }
</style>
</head>
<body>
    <div class="header-box">
        <table class="header-top">
            <tr>
                <td style="width:65%; vertical-align:top;">
                    <div class="company-name">{$esc($company['name'])}</div>
                    <div class="company-meta">
                        GSTIN: {$esc($company['gstin'])} | Branch: {$esc($company['branch_name'])}<br>
                        {$esc($company['address'])}
                    </div>
                </td>
                <td style="width:35%; text-align:right; vertical-align:top; font-size:7.8pt; color:#334155;">
                    <strong>Financial Year:</strong> {$esc($fy)}<br>
                    <strong>Period:</strong> {$esc($period)}<br>
                    <strong>Generated:</strong> {$esc($generatedAt)}<br>
                    <strong>Ref:</strong> {$esc($reference)}
                </td>
            </tr>
        </table>
    </div>

    <div class="report-title-bar">
        <div class="report-title">{$esc($title)}</div>
        <div class="report-sub">{$esc($subtitle)}</div>
    </div>

    {$summaryHtml}

    <table class="data-table">
        <thead>{$theadHtml}</thead>
        <tbody>{$tbodyHtml}</tbody>
        {$tfootHtml}
    </table>

    {$disclaimerHtml}
    {$authHtml}
</body>
</html>
HTML;

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        // Add footer page numbers on every page
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $w = $canvas->get_width();
        $h = $canvas->get_height();
        $canvas->page_text(32, $h - 24, "WTSBill ERP | {$title} | Generated: {$generatedAt}", $font, 7.5, [0.39, 0.45, 0.55]);
        $canvas->page_text($w - 95, $h - 24, "Page {PAGE_NUM} of {PAGE_COUNT}", $font, 7.5, [0.21, 0.35, 0.45]);

        $pdfBytes = $dompdf->output();
        return new Response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '_' . date('Ymd_His') . '.pdf"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * Export a structured Excel workbook (SpreadsheetML .xls) with Summary + Filterable Transactions.
     *
     * Supports $col['type'] => 'number'|'string' (auto-detects numeric when 'align' === 'right').
     */
    public static function exportExcel(array $config): Response
    {
        $title = (string)($config['title'] ?? 'Financial Report');
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($config['filename'] ?? 'WTSBill_Report'));
        $company = $config['company'] ?? self::getCompanyContext((int)(Session::getCompanyId() ?? 1));
        $period = (string)($config['period'] ?? date('d-m-Y'));
        $fy = (string)($config['financial_year'] ?? self::getFinancialYear());
        $summary = $config['summary'] ?? [];
        $columns = $config['columns'] ?? [];
        $rows = $config['rows'] ?? [];
        $totals = $config['totals'] ?? null;

        $esc = static fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
        $xml .= '<Styles>'
            . '<Style ss:ID="Default" ss:Name="Normal"><Font ss:FontName="Calibri" ss:Size="10" ss:Color="#0F172A"/></Style>'
            . '<Style ss:ID="Title"><Font ss:FontName="Calibri" ss:Size="13" ss:Bold="1" ss:Color="#355872"/></Style>'
            . '<Style ss:ID="Meta"><Font ss:FontName="Calibri" ss:Size="9" ss:Color="#475569"/></Style>'
            . '<Style ss:ID="Header"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#355872" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="Num"><NumberFormat ss:Format="#,##0.00"/></Style>'
            . '<Style ss:ID="Total"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#355872"/><Interior ss:Color="#EBF5FC" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="TotalNum"><Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#355872"/><Interior ss:Color="#EBF5FC" ss:Pattern="Solid"/><NumberFormat ss:Format="#,##0.00"/></Style>'
            . '</Styles>' . "\n";

        // Sheet 1: Summary
        $xml .= '<Worksheet ss:Name="Report Summary"><Table>';
        $xml .= '<Column ss:Width="200"/><Column ss:Width="260"/>';
        $xml .= '<Row><Cell ss:StyleID="Title"><Data ss:Type="String">' . $esc($title) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell ss:StyleID="Meta"><Data ss:Type="String">Company</Data></Cell><Cell><Data ss:Type="String">' . $esc($company['name']) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell ss:StyleID="Meta"><Data ss:Type="String">GSTIN</Data></Cell><Cell><Data ss:Type="String">' . $esc($company['gstin']) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell ss:StyleID="Meta"><Data ss:Type="String">Branch</Data></Cell><Cell><Data ss:Type="String">' . $esc($company['branch_name']) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell ss:StyleID="Meta"><Data ss:Type="String">Financial Year</Data></Cell><Cell><Data ss:Type="String">' . $esc($fy) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell ss:StyleID="Meta"><Data ss:Type="String">Reporting Period</Data></Cell><Cell><Data ss:Type="String">' . $esc($period) . '</Data></Cell></Row>';
        $xml .= '<Row><Cell ss:StyleID="Meta"><Data ss:Type="String">Generated On</Data></Cell><Cell><Data ss:Type="String">' . $esc(date('d-m-Y H:i:s')) . '</Data></Cell></Row>';
        $xml .= '<Row/>';
        if (!empty($summary)) {
            $xml .= '<Row><Cell ss:StyleID="Header"><Data ss:Type="String">Summary Metric</Data></Cell><Cell ss:StyleID="Header"><Data ss:Type="String">Value</Data></Cell></Row>';
            foreach ($summary as $item) {
                $rawVal = (string)($item['raw'] ?? $item['value'] ?? '');
                $cleanNum = str_replace(['₹', ',', ' '], '', $rawVal);
                if ($cleanNum !== '' && is_numeric($cleanNum)) {
                    $xml .= '<Row><Cell><Data ss:Type="String">' . $esc($item['label'] ?? '') . '</Data></Cell><Cell ss:StyleID="Num"><Data ss:Type="Number">' . $esc($cleanNum) . '</Data></Cell></Row>';
                } else {
                    $xml .= '<Row><Cell><Data ss:Type="String">' . $esc($item['label'] ?? '') . '</Data></Cell><Cell><Data ss:Type="String">' . $esc($item['value'] ?? '') . '</Data></Cell></Row>';
                }
            }
        }
        $xml .= '</Table></Worksheet>' . "\n";

        // Sheet 2: Detailed Data (no merged cells, AutoFilter enabled)
        $colCount = max(1, count($columns));
        $xml .= '<Worksheet ss:Name="Detailed Report"><Table>';
        foreach ($columns as $col) {
            $width = (int)($col['width'] ?? (($col['align'] ?? 'left') === 'right' ? 110 : 140));
            $xml .= '<Column ss:Width="' . $width . '"/>';
        }

        // Header row (Row 1)
        $xml .= '<Row>';
        foreach ($columns as $col) {
            $xml .= '<Cell ss:StyleID="Header"><Data ss:Type="String">' . $esc($col['label'] ?? '') . '</Data></Cell>';
        }
        $xml .= '</Row>' . "\n";

        // Data rows
        foreach ($rows as $row) {
            $xml .= '<Row>';
            foreach ($columns as $idx => $col) {
                $val = $row[$idx] ?? '';
                $isNumCol = ($col['type'] ?? null) === 'number' || (($col['align'] ?? 'left') === 'right');
                $cleanNum = is_string($val) ? str_replace(['₹', ',', ' '], '', trim($val)) : (string)$val;
                if ($isNumCol && $cleanNum !== '' && is_numeric($cleanNum)) {
                    $xml .= '<Cell ss:StyleID="Num"><Data ss:Type="Number">' . $esc($cleanNum) . '</Data></Cell>';
                } else {
                    $xml .= '<Cell><Data ss:Type="String">' . $esc($val) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>' . "\n";
        }

        // Totals row with =SUM() formulas where numeric
        $rowCount = count($rows);
        if (!empty($totals)) {
            $xml .= '<Row>';
            foreach ($columns as $idx => $col) {
                $val = $totals[$idx] ?? '';
                $isNumCol = ($col['type'] ?? null) === 'number' || (($col['align'] ?? 'left') === 'right');
                $cleanNum = is_string($val) ? str_replace(['₹', ',', ' '], '', trim($val)) : (string)$val;
                if ($isNumCol && $cleanNum !== '' && is_numeric($cleanNum) && $rowCount > 0) {
                    $formula = '=SUM(R[-' . $rowCount . ']C:R[-1]C)';
                    $xml .= '<Cell ss:StyleID="TotalNum" ss:Formula="' . $esc($formula) . '"><Data ss:Type="Number">' . $esc($cleanNum) . '</Data></Cell>';
                } else {
                    $xml .= '<Cell ss:StyleID="Total"><Data ss:Type="String">' . $esc($val) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>' . "\n";
        }

        $xml .= '</Table>';
        $xml .= '<AutoFilter x:Range="R1C1:R1C' . $colCount . '" xmlns="urn:schemas-microsoft-com:office:excel"/>';
        $xml .= '</Worksheet>' . "\n</Workbook>";

        return new Response($xml, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '_' . date('Ymd_His') . '.xls"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * Export clean UTF-8 BOM CSV.
     */
    public static function exportCsv(array $config): Response
    {
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($config['filename'] ?? 'WTSBill_Report'));
        $columns = $config['columns'] ?? [];
        $rows = $config['rows'] ?? [];
        $totals = $config['totals'] ?? null;

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map(static fn($c) => (string)($c['label'] ?? ''), $columns));
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $idx => $col) {
                $line[] = (string)($row[$idx] ?? '');
            }
            fputcsv($out, $line);
        }
        if (!empty($totals)) {
            $line = [];
            foreach ($columns as $idx => $col) {
                $line[] = (string)($totals[$idx] ?? '');
            }
            fputcsv($out, $line);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return new Response($csv ?: '', 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '_' . date('Ymd_His') . '.csv"',
        ]);
    }
}
