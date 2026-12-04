<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Core\Database;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;
use WTSBill\Services\BalanceSheetService;
use WTSBill\Services\CaBusinessReportsService;
use WTSBill\Services\CaReportExportService;
use WTSBill\Services\InvoicePaymentStatusReportService;

/**
 * Report Controller.
 * Handles GSTR-1 Tax Compliance returns, JSON payload export for GST portal,
 * and accountant-grade Balance Sheet statements, APIs, and exports.
 */
class ReportController
{
    private BalanceSheetService $balanceSheetService;

    public function __construct(?BalanceSheetService $balanceSheetService = null)
    {
        $this->balanceSheetService = $balanceSheetService ?? new BalanceSheetService();
    }

    /**
     * GSTR-1 summary view (Database-driven, filterable by date & branch).
     */
    public function gstIndex(Request $req): Response
    {
        $gstr1 = $this->buildGstr1Data($req);
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC", [$companyId]);

        $html = View::renderWithLayout('reports/gst', [
            'title' => 'GSTR-1 Compliance',
            'currentUri' => '/reports/gst',
            'gstr1' => $gstr1,
            'branches' => $branches,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Build real database-driven GSTR-1 sections & invoice details.
     */
    private function buildGstr1Data(Request $req): array
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $branchId = (int)($req->query('branch_id') ?? 0);
        $from = trim((string)($req->query('from') ?? date('Y-m-01')));
        $to = trim((string)($req->query('to') ?? date('Y-m-d')));

        $where = "i.company_id = ? AND i.deleted_at IS NULL AND i.status != 'CANCELLED' AND i.invoice_date BETWEEN ? AND ?";
        $params = [$companyId, $from, $to];
        if ($branchId > 0) {
            $where .= " AND i.branch_id = ?";
            $params[] = $branchId;
        }

        $invoices = Database::select(
            "SELECT i.*, COALESCE(c.name, i.customer_name, 'Direct Client') as customer_name,
                    COALESCE(NULLIF(c.gstin, ''), NULLIF(i.customer_gstin, ''), '') as customer_gstin
             FROM invoices i
             LEFT JOIN customers c ON i.customer_id = c.id
             WHERE {$where}
             ORDER BY i.invoice_date DESC, i.id DESC",
            $params
        );

        $b2b = ['count' => 0, 'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total_tax' => 0.0];
        $b2c = ['count' => 0, 'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total_tax' => 0.0];
        $nonTaxable = ['count' => 0, 'taxable' => 0.0];

        foreach ($invoices as $inv) {
            $taxable = (float)($inv['sub_total'] ?? 0);
            $igst = (float)($inv['igst_amount'] ?? 0);
            $cgst = (float)($inv['cgst_amount'] ?? 0);
            $sgst = (float)($inv['sgst_amount'] ?? 0);
            $tax = $igst + $cgst + $sgst;
            $hasGstin = trim((string)($inv['customer_gstin'] ?? '')) !== '';

            if ($tax <= 0.0001) {
                $nonTaxable['count']++;
                $nonTaxable['taxable'] += $taxable;
            }
            if ($hasGstin) {
                $b2b['count']++;
                $b2b['taxable'] += $taxable;
                $b2b['igst'] += $igst;
                $b2b['cgst'] += $cgst;
                $b2b['sgst'] += $sgst;
                $b2b['total_tax'] += $tax;
            } else {
                $b2c['count']++;
                $b2c['taxable'] += $taxable;
                $b2c['igst'] += $igst;
                $b2c['cgst'] += $cgst;
                $b2c['sgst'] += $sgst;
                $b2c['total_tax'] += $tax;
            }
        }

        // Credit Notes (9B)
        $cnWhere = "cn.company_id = ? AND cn.credit_note_date BETWEEN ? AND ?";
        $cnParams = [$companyId, $from, $to];
        if ($branchId > 0) {
            $cnWhere .= " AND cn.branch_id = ?";
            $cnParams[] = $branchId;
        }
        $cnRow = Database::selectOne(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(cn.sub_total), 0) AS taxable,
                    COALESCE(SUM(cn.igst_reversal), 0) AS igst,
                    COALESCE(SUM(cn.cgst_reversal), 0) AS cgst,
                    COALESCE(SUM(cn.sgst_reversal), 0) AS sgst
             FROM credit_notes cn WHERE {$cnWhere}",
            $cnParams
        ) ?: [];
        $cn = [
            'count' => (int)($cnRow['cnt'] ?? 0),
            'taxable' => (float)($cnRow['taxable'] ?? 0),
            'igst' => (float)($cnRow['igst'] ?? 0),
            'cgst' => (float)($cnRow['cgst'] ?? 0),
            'sgst' => (float)($cnRow['sgst'] ?? 0),
            'total_tax' => (float)($cnRow['igst'] ?? 0) + (float)($cnRow['cgst'] ?? 0) + (float)($cnRow['sgst'] ?? 0),
        ];

        // HSN Summary (12)
        $hsnRows = Database::select(
            "SELECT COALESCE(NULLIF(ii.hsn_sac, ''), 'N/A') AS hsn,
                    COUNT(DISTINCT ii.invoice_id) AS inv_count,
                    COALESCE(SUM(ii.quantity), 0) AS total_qty,
                    COALESCE(SUM(ii.taxable_value), 0) AS taxable,
                    COALESCE(SUM(ii.igst_amount), 0) AS igst,
                    COALESCE(SUM(ii.cgst_amount), 0) AS cgst,
                    COALESCE(SUM(ii.sgst_amount), 0) AS sgst
             FROM invoice_items ii
             INNER JOIN invoices i ON ii.invoice_id = i.id
             WHERE {$where}
             GROUP BY COALESCE(NULLIF(ii.hsn_sac, ''), 'N/A')
             ORDER BY taxable DESC",
            $params
        );

        $company = CaReportExportService::getCompanyContext($companyId, $branchId);
        return [
            'company' => $company,
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'period_label' => CaReportExportService::formatDate($from) . ' to ' . CaReportExportService::formatDate($to),
            'financial_year' => CaReportExportService::getFinancialYear($from),
            'b2b' => $b2b,
            'b2c' => $b2c,
            'credit_notes' => $cn,
            'non_taxable' => $nonTaxable,
            'hsn_rows' => $hsnRows,
            'invoices' => $invoices,
            'totals' => [
                'count' => $b2b['count'] + $b2c['count'],
                'taxable' => $b2b['taxable'] + $b2c['taxable'] - $cn['taxable'],
                'igst' => $b2b['igst'] + $b2c['igst'] - $cn['igst'],
                'cgst' => $b2b['cgst'] + $b2c['cgst'] - $cn['cgst'],
                'sgst' => $b2b['sgst'] + $b2c['sgst'] - $cn['sgst'],
                'total_tax' => $b2b['total_tax'] + $b2c['total_tax'] - $cn['total_tax'],
            ],
        ];
    }

    /**
     * Export GSTR-1 data as PDF, Excel, CSV, or GSTN JSON.
     */
    public function gstExport(Request $req): Response
    {
        $gstr1 = $this->buildGstr1Data($req);
        $format = strtolower(trim((string)($req->query('format') ?? 'pdf')));
        $invoices = $gstr1['invoices'];

        if ($format === 'json') {
            $b2bInvoices = array_values(array_filter($invoices, static fn($i) => trim((string)($i['customer_gstin'] ?? '')) !== ''));
            $gstPayload = [
                'gstin' => $gstr1['company']['gstin'],
                'fp' => date('mY', strtotime($gstr1['from']) ?: time()),
                'cur_gt' => array_sum(array_map(static fn($i) => (float)($i['grand_total'] ?? 0), $invoices)),
                'b2b' => array_map(static function ($inv) {
                    return [
                        'ctin' => $inv['customer_gstin'],
                        'inv' => [[
                            'inum' => $inv['invoice_number'],
                            'idt' => date('d-m-Y', strtotime((string)$inv['invoice_date'])),
                            'val' => (float)$inv['grand_total'],
                            'pos' => $inv['place_of_supply'] ?: '27',
                            'rchrg' => 'N',
                            'inv_typ' => 'R',
                            'itms' => [[
                                'num' => 1,
                                'itm_det' => [
                                    'txval' => (float)$inv['sub_total'],
                                    'iamt' => (float)$inv['igst_amount'],
                                    'camt' => (float)$inv['cgst_amount'],
                                    'samt' => (float)$inv['sgst_amount'],
                                    'csamt' => 0.0,
                                ],
                            ]],
                        ]],
                    ];
                }, $b2bInvoices),
            ];

            return Response::json($gstPayload)
                ->withHeader('Content-Disposition', 'attachment; filename="GSTR1_' . date('Ymd_His') . '.json"')
                ->withHeader('Content-Type', 'application/json');
        }

        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 45],
            ['label' => 'Invoice No', 'align' => 'left', 'width' => 115],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Customer Name', 'align' => 'left', 'width' => 170],
            ['label' => 'GSTIN', 'align' => 'left', 'width' => 120],
            ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'CGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
            ['label' => 'SGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
            ['label' => 'IGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
            ['label' => 'Invoice Total', 'align' => 'right', 'type' => 'number', 'width' => 105],
        ];

        $rows = [];
        $sumTaxable = 0.0; $sumCgst = 0.0; $sumSgst = 0.0; $sumIgst = 0.0; $sumTotal = 0.0;
        foreach ($invoices as $idx => $inv) {
            $tx = (float)($inv['sub_total'] ?? 0);
            $cg = (float)($inv['cgst_amount'] ?? 0);
            $sg = (float)($inv['sgst_amount'] ?? 0);
            $ig = (float)($inv['igst_amount'] ?? 0);
            $gt = (float)($inv['grand_total'] ?? 0);
            $sumTaxable += $tx; $sumCgst += $cg; $sumSgst += $sg; $sumIgst += $ig; $sumTotal += $gt;
            $rows[] = [
                $idx + 1,
                (string)$inv['invoice_number'],
                CaReportExportService::formatDate((string)$inv['invoice_date']),
                (string)$inv['customer_name'],
                trim((string)$inv['customer_gstin']) !== '' ? $inv['customer_gstin'] : 'URP (B2C)',
                number_format($tx, 2, '.', ','),
                number_format($cg, 2, '.', ','),
                number_format($sg, 2, '.', ','),
                number_format($ig, 2, '.', ','),
                number_format($gt, 2, '.', ','),
            ];
        }

        $exportConfig = [
            'title' => 'GSTR-1 Outward Supplies Statement',
            'subtitle' => 'B2B, B2C & HSN-wise outward supply register (Internal accounting summary; verify on GST portal before filing)',
            'filename' => 'GSTR1_Outward_Supplies',
            'orientation' => 'landscape',
            'company' => $gstr1['company'],
            'period' => $gstr1['period_label'],
            'financial_year' => $gstr1['financial_year'],
            'summary' => [
                ['label' => 'Total Invoices', 'value' => (string)$gstr1['totals']['count']],
                ['label' => 'Net Taxable Value', 'value' => '₹ ' . number_format($gstr1['totals']['taxable'], 2), 'raw' => $gstr1['totals']['taxable']],
                ['label' => 'CGST + SGST', 'value' => '₹ ' . number_format($gstr1['totals']['cgst'] + $gstr1['totals']['sgst'], 2)],
                ['label' => 'IGST', 'value' => '₹ ' . number_format($gstr1['totals']['igst'], 2), 'raw' => $gstr1['totals']['igst']],
                ['label' => 'Net Output Tax', 'value' => '₹ ' . number_format($gstr1['totals']['total_tax'], 2), 'raw' => $gstr1['totals']['total_tax']],
            ],
            'columns' => $columns,
            'rows' => $rows,
            'totals' => ['', 'TOTAL', '', count($rows) . ' Invoices', '', number_format($sumTaxable, 2, '.', ','), number_format($sumCgst, 2, '.', ','), number_format($sumSgst, 2, '.', ','), number_format($sumIgst, 2, '.', ','), number_format($sumTotal, 2, '.', ',')],
            'disclaimer' => 'Internal GSTR-1 supporting summary generated from BillPro records. Not an officially filed or validated GST return.',
        ];

        if ($format === 'pdf') {
            return CaReportExportService::exportPdf($exportConfig);
        }
        if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            return CaReportExportService::exportExcel($exportConfig);
        }
        return CaReportExportService::exportCsv($exportConfig);
    }

    /**
     * Professional Balance Sheet statement page view.
     * Route: GET /reports/balance-sheet
     */
    public function balanceSheet(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $reqBranch = $req->query('branch_id');
        $branchId = ($reqBranch !== null && $reqBranch !== '') ? (int)$reqBranch : (int)(Session::getBranchId() ?? 0);
        $asOf = (string)($req->query('as_of') ?? date('Y-m-d'));
        $compare = (string)($req->query('compare') ?? 'none');

        $statement = $this->balanceSheetService->getStatement($companyId, $branchId, $asOf, $compare);

        $branches = Database::select(
            "SELECT id, name, branch_code FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY id ASC",
            [$companyId]
        );

        $html = View::renderWithLayout('reports/balance-sheet', [
            'title' => 'Balance Sheet',
            'currentUri' => '/reports/balance-sheet',
            'statement' => $statement,
            'asOf' => $statement['as_of'],
            'compare' => $statement['compare'],
            'branches' => $branches,
            'activeBranchId' => $branchId,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Balance Sheet live JSON API endpoint.
     * Route: GET /api/reports/balance-sheet
     */
    public function balanceSheetApi(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $reqBranch = $req->query('branch_id');
        $branchId = ($reqBranch !== null && $reqBranch !== '') ? (int)$reqBranch : (int)(Session::getBranchId() ?? 0);
        $asOf = (string)($req->query('as_of') ?? date('Y-m-d'));
        $compare = (string)($req->query('compare') ?? 'none');

        $statement = $this->balanceSheetService->getStatement($companyId, $branchId, $asOf, $compare);

        return Response::json($statement);
    }

    /**
     * Export Balance Sheet as CSV, Excel (.xlsx/.xls), or Printable PDF.
     * Route: GET /reports/balance-sheet/export
     */
    public function balanceSheetExport(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $reqBranch = $req->query('branch_id');
        $branchId = ($reqBranch !== null && $reqBranch !== '') ? (int)$reqBranch : (int)(Session::getBranchId() ?? 0);
        $asOf = (string)($req->query('as_of') ?? date('Y-m-d'));
        $compare = (string)($req->query('compare') ?? 'none');
        $format = strtolower(trim((string)($req->query('format') ?? 'csv')));

        $statement = $this->balanceSheetService->getStatement($companyId, $branchId, $asOf, $compare);

        if ($format === 'csv') {
            return $this->exportBalanceSheetCsv($statement);
        }

        if ($format === 'xlsx' || $format === 'excel' || $format === 'xls') {
            return $this->exportBalanceSheetExcel($statement);
        }

        if ($format === 'pdf') {
            return $this->exportBalanceSheetPdf($statement);
        }

        return $this->exportBalanceSheetCsv($statement);
    }

    /**
     * Generate structured CSV export for Balance Sheet.
     */
    private function exportBalanceSheetCsv(array $data): Response
    {
        $hasCompare = ($data['compare'] !== 'none');
        $lines = [];

        // Meta Header Block
        $lines[] = '"BillPro — Financial Balance Sheet Statement"';
        $lines[] = '"Company: ' . str_replace('"', '""', $data['company']['name']) . '","GSTIN: ' . $data['company']['gstin'] . '","Financial Year: ' . $data['financial_year'] . '"';
        $lines[] = '"Operating Branch: ' . str_replace('"', '""', $data['branch']['name']) . '","As of Date: ' . $data['as_of_formatted'] . '","Comparison: ' . strtoupper($data['compare']) . ($data['compare_formatted'] ? ' (' . $data['compare_formatted'] . ')' : '') . '"';
        $lines[] = '"Generated on: ' . $data['generated_at'] . '","Status: ' . ($data['balanced'] ? 'BALANCED' : 'UNBALANCED (Diff: ' . $data['difference_formatted'] . ')') . '"';
        $lines[] = '""';

        // Column Titles
        if ($hasCompare) {
            $lines[] = '"Account Group / Ledger Name","Code","Current Amount (' . $data['as_of_formatted'] . ')","Previous Amount (' . $data['compare_formatted'] . ')","Change (₹)","Change (%)"';
        } else {
            $lines[] = '"Account Group / Ledger Name","Code","Amount (INR)"';
        }

        // Section 1: ASSETS
        $lines[] = '"--- TOTAL ASSETS ---","","' . ($hasCompare ? '","","","' : '') . '"';
        foreach ($data['assets']['groups'] as $grp) {
            $lines[] = '"[ ' . str_replace('"', '""', $grp['title']) . ' ]","","' . ($hasCompare ? '","","","' : '') . '"';
            foreach ($grp['accounts'] as $acc) {
                if ($hasCompare) {
                    $lines[] = sprintf(
                        '"  %s","%s",%.2f,%.2f,%.2f,%.1f%%',
                        str_replace('"', '""', $acc['name']),
                        $acc['code'],
                        (float)$acc['amount'],
                        (float)$acc['previous_amount'],
                        (float)$acc['change_amount'],
                        (float)$acc['change_percent']
                    );
                } else {
                    $lines[] = sprintf(
                        '"  %s","%s",%.2f',
                        str_replace('"', '""', $acc['name']),
                        $acc['code'],
                        (float)$acc['amount']
                    );
                }
            }
            if ($hasCompare) {
                $lines[] = sprintf(
                    '"Subtotal %s","",%.2f,%.2f,%.2f,%.1f%%',
                    str_replace('"', '""', $grp['title']),
                    (float)$grp['subtotal'],
                    (float)$grp['previous_subtotal'],
                    (float)$grp['change_amount'],
                    (float)$grp['change_percent']
                );
            } else {
                $lines[] = sprintf('"Subtotal %s","",%.2f', str_replace('"', '""', $grp['title']), (float)$grp['subtotal']);
            }
            $lines[] = '""';
        }

        if ($hasCompare) {
            $lines[] = sprintf('"TOTAL ASSETS","",%.2f,%.2f,%.2f,%.1f%%', (float)$data['assets']['total'], (float)$data['assets']['previous_total'], (float)$data['assets']['change_amount'], (float)$data['assets']['change_percent']);
        } else {
            $lines[] = sprintf('"TOTAL ASSETS","",%.2f', (float)$data['assets']['total']);
        }
        $lines[] = '""';

        // Section 2: LIABILITIES & EQUITY
        $lines[] = '"--- LIABILITIES & EQUITY ---","","' . ($hasCompare ? '","","","' : '') . '"';
        foreach ($data['liabilities_equity']['groups'] as $grp) {
            $lines[] = '"[ ' . str_replace('"', '""', $grp['title']) . ' ]","","' . ($hasCompare ? '","","","' : '') . '"';
            foreach ($grp['accounts'] as $acc) {
                if ($hasCompare) {
                    $lines[] = sprintf(
                        '"  %s","%s",%.2f,%.2f,%.2f,%.1f%%',
                        str_replace('"', '""', $acc['name']),
                        $acc['code'],
                        (float)$acc['amount'],
                        (float)$acc['previous_amount'],
                        (float)$acc['change_amount'],
                        (float)$acc['change_percent']
                    );
                } else {
                    $lines[] = sprintf(
                        '"  %s","%s",%.2f',
                        str_replace('"', '""', $acc['name']),
                        $acc['code'],
                        (float)$acc['amount']
                    );
                }
            }
            if ($hasCompare) {
                $lines[] = sprintf(
                    '"Subtotal %s","",%.2f,%.2f,%.2f,%.1f%%',
                    str_replace('"', '""', $grp['title']),
                    (float)$grp['subtotal'],
                    (float)$grp['previous_subtotal'],
                    (float)$grp['change_amount'],
                    (float)$grp['change_percent']
                );
            } else {
                $lines[] = sprintf('"Subtotal %s","",%.2f', str_replace('"', '""', $grp['title']), (float)$grp['subtotal']);
            }
            $lines[] = '""';
        }

        if ($hasCompare) {
            $lines[] = sprintf('"TOTAL LIABILITIES & EQUITY","",%.2f,%.2f,%.2f,%.1f%%', (float)$data['liabilities_equity']['total'], (float)$data['liabilities_equity']['previous_total'], (float)$data['liabilities_equity']['change_amount'], (float)$data['liabilities_equity']['change_percent']);
        } else {
            $lines[] = sprintf('"TOTAL LIABILITIES & EQUITY","",%.2f', (float)$data['liabilities_equity']['total']);
        }

        $lines[] = '""';
        $lines[] = sprintf('"Accounting Balance Check: %s","Difference: %.2f"', $data['balanced'] ? 'BALANCED' : 'OUT OF BALANCE', (float)$data['difference']);

        $csv = "\xEF\xBB\xBF" . implode("\r\n", $lines);
        $filename = 'Balance_Sheet_' . $data['as_of'] . '_' . date('His') . '.csv';

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Generate Excel XML spreadsheet export with formatting, bold headers, and numbers.
     */
    private function exportBalanceSheetExcel(array $data): Response
    {
        $hasCompare = ($data['compare'] !== 'none');
        $filename = 'Balance_Sheet_' . $data['as_of'] . '_' . date('His') . '.xls';

        ob_start();
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
        ?>
        <Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
                  xmlns:o="urn:schemas-microsoft-com:office:office"
                  xmlns:x="urn:schemas-microsoft-com:office:excel"
                  xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
                  xmlns:html="http://www.w3.org/TR/REC-html40">
            <Styles>
                <Style ss:ID="Default" ss:Name="Normal">
                    <Alignment ss:Vertical="Center"/>
                    <Font ss:FontName="Calibri" ss:Size="11" ss:Color="#000000"/>
                </Style>
                <Style ss:ID="Title">
                    <Font ss:FontName="Calibri" ss:Size="16" ss:Bold="1" ss:Color="#1e3a8a"/>
                </Style>
                <Style ss:ID="Subtitle">
                    <Font ss:FontName="Calibri" ss:Size="10" ss:Color="#475569"/>
                </Style>
                <Style ss:ID="SectionHeader">
                    <Font ss:FontName="Calibri" ss:Size="12" ss:Bold="1" ss:Color="#ffffff"/>
                    <Interior ss:Color="#1e293b" ss:Pattern="Solid"/>
                </Style>
                <Style ss:ID="ColHeader">
                    <Font ss:FontName="Calibri" ss:Size="10" ss:Bold="1" ss:Color="#ffffff"/>
                    <Interior ss:Color="#334155" ss:Pattern="Solid"/>
                    <Alignment ss:Horizontal="Center"/>
                </Style>
                <Style ss:ID="GroupHeader">
                    <Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#0f172a"/>
                    <Interior ss:Color="#f1f5f9" ss:Pattern="Solid"/>
                </Style>
                <Style ss:ID="TextLeft">
                    <Alignment ss:Horizontal="Left"/>
                </Style>
                <Style ss:ID="NumRight">
                    <Alignment ss:Horizontal="Right"/>
                    <NumberFormat ss:Format="#,##0.00"/>
                </Style>
                <Style ss:ID="SubtotalRow">
                    <Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#0f172a"/>
                    <Interior ss:Color="#f8fafc" ss:Pattern="Solid"/>
                    <Borders>
                        <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/>
                        <Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1"/>
                    </Borders>
                </Style>
                <Style ss:ID="TotalRow">
                    <Font ss:FontName="Calibri" ss:Size="12" ss:Bold="1" ss:Color="#1e3a8a"/>
                    <Interior ss:Color="#e2e8f0" ss:Pattern="Solid"/>
                    <Borders>
                        <Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1"/>
                        <Border ss:Position="Bottom" ss:LineStyle="Double" ss:Weight="3"/>
                    </Borders>
                </Style>
            </Styles>
            <Worksheet ss:Name="Balance Sheet">
                <Table>
                    <Column ss:Width="260"/>
                    <Column ss:Width="80"/>
                    <Column ss:Width="130"/>
                    <?php if ($hasCompare): ?>
                        <Column ss:Width="130"/>
                        <Column ss:Width="110"/>
                        <Column ss:Width="90"/>
                    <?php endif; ?>

                    <Row ss:Height="26">
                        <Cell ss:StyleID="Title"><Data ss:Type="String"><?= htmlspecialchars($data['company']['name']) ?> — Balance Sheet</Data></Cell>
                    </Row>
                    <Row>
                        <Cell ss:StyleID="Subtitle"><Data ss:Type="String">GSTIN: <?= htmlspecialchars($data['company']['gstin']) ?> | <?= htmlspecialchars($data['financial_year']) ?> | As of <?= htmlspecialchars($data['as_of_formatted']) ?></Data></Cell>
                    </Row>
                    <Row>
                        <Cell ss:StyleID="Subtitle"><Data ss:Type="String">Status: <?= $data['balanced'] ? 'BALANCED (Assets = Liabilities + Equity)' : 'OUT OF BALANCE: Diff ' . $data['difference_formatted'] ?></Data></Cell>
                    </Row>
                    <Row></Row>

                    <!-- Header Row -->
                    <Row ss:Height="22">
                        <Cell ss:StyleID="ColHeader"><Data ss:Type="String">Account Name</Data></Cell>
                        <Cell ss:StyleID="ColHeader"><Data ss:Type="String">Code</Data></Cell>
                        <Cell ss:StyleID="ColHeader"><Data ss:Type="String">Current (INR)</Data></Cell>
                        <?php if ($hasCompare): ?>
                            <Cell ss:StyleID="ColHeader"><Data ss:Type="String">Previous (INR)</Data></Cell>
                            <Cell ss:StyleID="ColHeader"><Data ss:Type="String">Change (₹)</Data></Cell>
                            <Cell ss:StyleID="ColHeader"><Data ss:Type="String">Change (%)</Data></Cell>
                        <?php endif; ?>
                    </Row>

                    <!-- ASSETS -->
                    <Row ss:Height="20">
                        <Cell ss:StyleID="SectionHeader"><Data ss:Type="String">TOTAL ASSETS</Data></Cell>
                        <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                        <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                        <?php if ($hasCompare): ?>
                            <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                        <?php endif; ?>
                    </Row>

                    <?php foreach ($data['assets']['groups'] as $grp): ?>
                        <Row>
                            <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"><?= htmlspecialchars($grp['title']) ?></Data></Cell>
                            <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                            <?php if ($hasCompare): ?>
                                <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                                <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                                <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                            <?php endif; ?>
                        </Row>
                        <?php foreach ($grp['accounts'] as $acc): ?>
                            <Row>
                                <Cell ss:StyleID="TextLeft"><Data ss:Type="String">   <?= htmlspecialchars($acc['name']) ?></Data></Cell>
                                <Cell ss:StyleID="TextLeft"><Data ss:Type="String"><?= htmlspecialchars($acc['code']) ?></Data></Cell>
                                <Cell ss:StyleID="NumRight"><Data ss:Type="Number"><?= (float)$acc['amount'] ?></Data></Cell>
                                <?php if ($hasCompare): ?>
                                    <Cell ss:StyleID="NumRight"><Data ss:Type="Number"><?= (float)$acc['previous_amount'] ?></Data></Cell>
                                    <Cell ss:StyleID="NumRight"><Data ss:Type="Number"><?= (float)$acc['change_amount'] ?></Data></Cell>
                                    <Cell ss:StyleID="TextLeft"><Data ss:Type="String"><?= sprintf('%.1f%%', (float)$acc['change_percent']) ?></Data></Cell>
                                <?php endif; ?>
                            </Row>
                        <?php endforeach; ?>
                        <Row>
                            <Cell ss:StyleID="SubtotalRow"><Data ss:Type="String">Subtotal <?= htmlspecialchars($grp['title']) ?></Data></Cell>
                            <Cell ss:StyleID="SubtotalRow"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="SubtotalRow"><Data ss:Type="Number"><?= (float)$grp['subtotal'] ?></Data></Cell>
                            <?php if ($hasCompare): ?>
                                <Cell ss:StyleID="SubtotalRow"><Data ss:Type="Number"><?= (float)$grp['previous_subtotal'] ?></Data></Cell>
                                <Cell ss:StyleID="SubtotalRow"><Data ss:Type="Number"><?= (float)$grp['change_amount'] ?></Data></Cell>
                                <Cell ss:StyleID="SubtotalRow"><Data ss:Type="String"><?= sprintf('%.1f%%', (float)$grp['change_percent']) ?></Data></Cell>
                            <?php endif; ?>
                        </Row>
                    <?php endforeach; ?>

                    <Row ss:Height="22">
                        <Cell ss:StyleID="TotalRow"><Data ss:Type="String">TOTAL ASSETS</Data></Cell>
                        <Cell ss:StyleID="TotalRow"><Data ss:Type="String"></Data></Cell>
                        <Cell ss:StyleID="TotalRow"><Data ss:Type="Number"><?= (float)$data['assets']['total'] ?></Data></Cell>
                        <?php if ($hasCompare): ?>
                            <Cell ss:StyleID="TotalRow"><Data ss:Type="Number"><?= (float)$data['assets']['previous_total'] ?></Data></Cell>
                            <Cell ss:StyleID="TotalRow"><Data ss:Type="Number"><?= (float)$data['assets']['change_amount'] ?></Data></Cell>
                            <Cell ss:StyleID="TotalRow"><Data ss:Type="String"><?= sprintf('%.1f%%', (float)$data['assets']['change_percent']) ?></Data></Cell>
                        <?php endif; ?>
                    </Row>
                    <Row></Row>

                    <!-- LIABILITIES & EQUITY -->
                    <Row ss:Height="20">
                        <Cell ss:StyleID="SectionHeader"><Data ss:Type="String">LIABILITIES &amp; EQUITY</Data></Cell>
                        <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                        <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                        <?php if ($hasCompare): ?>
                            <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="SectionHeader"><Data ss:Type="String"></Data></Cell>
                        <?php endif; ?>
                    </Row>

                    <?php foreach ($data['liabilities_equity']['groups'] as $grp): ?>
                        <Row>
                            <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"><?= htmlspecialchars($grp['title']) ?></Data></Cell>
                            <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                            <?php if ($hasCompare): ?>
                                <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                                <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                                <Cell ss:StyleID="GroupHeader"><Data ss:Type="String"></Data></Cell>
                            <?php endif; ?>
                        </Row>
                        <?php foreach ($grp['accounts'] as $acc): ?>
                            <Row>
                                <Cell ss:StyleID="TextLeft"><Data ss:Type="String">   <?= htmlspecialchars($acc['name']) ?></Data></Cell>
                                <Cell ss:StyleID="TextLeft"><Data ss:Type="String"><?= htmlspecialchars($acc['code']) ?></Data></Cell>
                                <Cell ss:StyleID="NumRight"><Data ss:Type="Number"><?= (float)$acc['amount'] ?></Data></Cell>
                                <?php if ($hasCompare): ?>
                                    <Cell ss:StyleID="NumRight"><Data ss:Type="Number"><?= (float)$acc['previous_amount'] ?></Data></Cell>
                                    <Cell ss:StyleID="NumRight"><Data ss:Type="Number"><?= (float)$acc['change_amount'] ?></Data></Cell>
                                    <Cell ss:StyleID="TextLeft"><Data ss:Type="String"><?= sprintf('%.1f%%', (float)$acc['change_percent']) ?></Data></Cell>
                                <?php endif; ?>
                            </Row>
                        <?php endforeach; ?>
                        <Row>
                            <Cell ss:StyleID="SubtotalRow"><Data ss:Type="String">Subtotal <?= htmlspecialchars($grp['title']) ?></Data></Cell>
                            <Cell ss:StyleID="SubtotalRow"><Data ss:Type="String"></Data></Cell>
                            <Cell ss:StyleID="SubtotalRow"><Data ss:Type="Number"><?= (float)$grp['subtotal'] ?></Data></Cell>
                            <?php if ($hasCompare): ?>
                                <Cell ss:StyleID="SubtotalRow"><Data ss:Type="Number"><?= (float)$grp['previous_subtotal'] ?></Data></Cell>
                                <Cell ss:StyleID="SubtotalRow"><Data ss:Type="Number"><?= (float)$grp['change_amount'] ?></Data></Cell>
                                <Cell ss:StyleID="SubtotalRow"><Data ss:Type="String"><?= sprintf('%.1f%%', (float)$grp['change_percent']) ?></Data></Cell>
                            <?php endif; ?>
                        </Row>
                    <?php endforeach; ?>

                    <Row ss:Height="22">
                        <Cell ss:StyleID="TotalRow"><Data ss:Type="String">TOTAL LIABILITIES &amp; EQUITY</Data></Cell>
                        <Cell ss:StyleID="TotalRow"><Data ss:Type="String"></Data></Cell>
                        <Cell ss:StyleID="TotalRow"><Data ss:Type="Number"><?= (float)$data['liabilities_equity']['total'] ?></Data></Cell>
                        <?php if ($hasCompare): ?>
                            <Cell ss:StyleID="TotalRow"><Data ss:Type="Number"><?= (float)$data['liabilities_equity']['previous_total'] ?></Data></Cell>
                            <Cell ss:StyleID="TotalRow"><Data ss:Type="Number"><?= (float)$data['liabilities_equity']['change_amount'] ?></Data></Cell>
                            <Cell ss:StyleID="TotalRow"><Data ss:Type="String"><?= sprintf('%.1f%%', (float)$data['liabilities_equity']['change_percent']) ?></Data></Cell>
                        <?php endif; ?>
                    </Row>
                </Table>
            </Worksheet>
        </Workbook>
        <?php
        $xml = ob_get_clean();

        return new Response($xml, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Render clean, high-contrast, accountant-grade printable PDF view.
     */
    private function exportBalanceSheetPdf(array $data): Response
    {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Balance Sheet — <?= htmlspecialchars($data['company']['name']) ?> (<?= htmlspecialchars($data['as_of_formatted']) ?>)</title>
            <style>
                @page { size: A4 portrait; margin: 15mm 12mm 15mm 12mm; }
                body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #0f172a; background: #ffffff; margin: 0; padding: 20px; font-size: 11pt; line-height: 1.4; }
                .report-header { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
                .company-name { font-size: 18pt; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.5px; }
                .report-meta { font-size: 9.5pt; color: #475569; margin-top: 4px; }
                .report-title { font-size: 15pt; font-weight: 700; color: #1e3a8a; margin: 10px 0 4px 0; letter-spacing: 1px; }
                .report-asof { font-size: 10.5pt; font-weight: 600; color: #0f172a; }
                .badge-status { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 8.5pt; font-weight: 700; margin-top: 6px; }
                .badge-balanced { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
                .badge-diff { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
                .statement-table { width: 100%; border-collapse: collapse; margin-bottom: 25px; page-break-inside: avoid; }
                .statement-table th { background: #f1f5f9; color: #0f172a; font-size: 9pt; font-weight: 700; text-transform: uppercase; border-top: 1px solid #cbd5e1; border-bottom: 2px solid #0f172a; padding: 6px 10px; }
                .statement-table td { padding: 6px 10px; border-bottom: 1px solid #e2e8f0; font-size: 10pt; }
                .section-banner { background: #0f172a; color: #ffffff; font-weight: 700; font-size: 10.5pt; padding: 6px 10px; border-top: 1px solid #0f172a; }
                .group-row { background: #f8fafc; font-weight: 600; color: #334155; font-size: 9.5pt; text-transform: uppercase; }
                .amount-col { text-align: right; font-variant-numeric: tabular-nums; font-family: 'Courier New', Courier, monospace; }
                .subtotal-row td { font-weight: 700; border-top: 1px solid #94a3b8; border-bottom: 1px solid #94a3b8; background: #f8fafc; }
                .total-row td { font-weight: 700; font-size: 11.5pt; border-top: 2px solid #0f172a; border-bottom: 3px double #0f172a; background: #f1f5f9; color: #0f172a; }
                .footer-meta { margin-top: 30px; border-top: 1px solid #e2e8f0; padding-top: 8px; font-size: 8.5pt; color: #64748b; display: flex; justify-content: space-between; }
                .print-actions { margin-bottom: 20px; display: flex; justify-content: flex-end; gap: 10px; }
                .print-btn { background: #2563eb; color: #ffffff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; }
                @media print { .print-actions { display: none !important; } }
            </style>
        </head>
        <body onload="window.print()">
            <div class="print-actions">
                <button class="print-btn" onclick="window.print()">Print Statement</button>
            </div>

            <div class="report-header">
                <div class="company-name"><?= htmlspecialchars($data['company']['name']) ?></div>
                <div class="report-meta">GSTIN: <?= htmlspecialchars($data['company']['gstin']) ?> &bull; <?= htmlspecialchars($data['financial_year']) ?> &bull; Branch: <?= htmlspecialchars($data['branch']['name']) ?></div>
                <div class="report-title">BALANCE SHEET STATEMENT</div>
                <div class="report-asof">As of <?= htmlspecialchars($data['as_of_formatted']) ?></div>
                <?php if ($data['balanced']): ?>
                    <span class="badge-status badge-balanced">&check; BALANCED &bull; Assets = Liabilities + Equity</span>
                <?php else: ?>
                    <span class="badge-status badge-diff">&times; UNBALANCED &bull; Difference: <?= htmlspecialchars($data['difference_formatted']) ?></span>
                <?php endif; ?>
            </div>

            <!-- Two-Column Statement Layout for Print -->
            <table style="width: 100%; border-collapse: separate; border-spacing: 15px 0;">
                <tr style="vertical-align: top;">
                    <!-- Left: Assets -->
                    <td style="width: 50%;">
                        <table class="statement-table">
                            <thead>
                                <tr>
                                    <th colspan="2" class="section-banner">TOTAL ASSETS</th>
                                </tr>
                                <tr>
                                    <th>Particulars</th>
                                    <th style="text-align: right;">Amount (INR)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['assets']['groups'] as $grp): ?>
                                    <tr class="group-row">
                                        <td colspan="2"><?= htmlspecialchars($grp['title']) ?></td>
                                    </tr>
                                    <?php foreach ($grp['accounts'] as $acc): ?>
                                        <tr>
                                            <td style="padding-left: 20px;"><?= htmlspecialchars($acc['name']) ?></td>
                                            <td class="amount-col"><?= htmlspecialchars($acc['amount_formatted']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="subtotal-row">
                                        <td>Subtotal <?= htmlspecialchars($grp['title']) ?></td>
                                        <td class="amount-col"><?= $this->balanceSheetService->formatCurrency((float)$grp['subtotal']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="total-row">
                                    <td>TOTAL ASSETS</td>
                                    <td class="amount-col"><?= htmlspecialchars($data['assets']['total_formatted']) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </td>

                    <!-- Right: Liabilities & Equity -->
                    <td style="width: 50%;">
                        <table class="statement-table">
                            <thead>
                                <tr>
                                    <th colspan="2" class="section-banner">LIABILITIES &amp; EQUITY</th>
                                </tr>
                                <tr>
                                    <th>Particulars</th>
                                    <th style="text-align: right;">Amount (INR)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['liabilities_equity']['groups'] as $grp): ?>
                                    <tr class="group-row">
                                        <td colspan="2"><?= htmlspecialchars($grp['title']) ?></td>
                                    </tr>
                                    <?php foreach ($grp['accounts'] as $acc): ?>
                                        <tr>
                                            <td style="padding-left: 20px;"><?= htmlspecialchars($acc['name']) ?></td>
                                            <td class="amount-col"><?= htmlspecialchars($acc['amount_formatted']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="subtotal-row">
                                        <td>Subtotal <?= htmlspecialchars($grp['title']) ?></td>
                                        <td class="amount-col"><?= $this->balanceSheetService->formatCurrency((float)$grp['subtotal']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="total-row">
                                    <td>TOTAL LIABILITIES &amp; EQUITY</td>
                                    <td class="amount-col"><?= htmlspecialchars($data['liabilities_equity']['total_formatted']) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            <div class="footer-meta">
                <div>Generated by BillPro &bull; Verified Double-Entry Ledger</div>
                <div>Statement Timestamp: <?= htmlspecialchars($data['generated_at']) ?></div>
            </div>
        </body>
        </html>
        <?php
        $html = ob_get_clean();

        return new Response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * Display Invoice Payment Status Report with summary cards, filters, and paginated records.
     */
    public function invoicePaymentStatus(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);

        $filters = [
            'date_from' => $req->query('date_from'),
            'date_to' => $req->query('date_to'),
            'invoice_number' => $req->query('invoice_number'),
            'customer_name' => $req->query('customer_name'),
            'mobile' => $req->query('mobile'),
            'payment_status' => $req->query('payment_status', 'all'),
            'due_date_from' => $req->query('due_date_from'),
            'due_date_to' => $req->query('due_date_to'),
            'branch_id' => $req->query('branch_id'),
            'overdue' => $req->query('overdue', 'all'),
            'search' => $req->query('search'),
            'sort' => $req->query('sort', 'invoice_date'),
            'dir' => $req->query('dir', 'desc'),
            'page' => $req->query('page', 1),
            'per_page' => $req->query('per_page', 25),
        ];

        // Fetch active operating branches for company
        $branches = Database::select(
            "SELECT id, name FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY is_main_branch DESC, name ASC",
            [$companyId]
        );

        $service = new InvoicePaymentStatusReportService();
        $report = $service->getReport($companyId, $filters);

        $exportQuery = array_filter($filters, fn($v) => $v !== null && $v !== '' && $v !== 'all');
        $exportUrl = '/reports/invoice-payment-status/export' . (!empty($exportQuery) ? '?' . http_build_query($exportQuery) : '');

        $html = View::renderWithLayout('reports/invoice_payment_status', [
            'title' => 'Invoice Payment Status Report',
            'currentUri' => '/reports/invoice-payment-status',
            'report' => $report,
            'branches' => $branches,
            'filters' => $filters,
            'exportUrl' => $exportUrl,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Download Invoice Payment Status Report as genuine Office Open XML (.xlsx) workbook.
     */
    public function invoicePaymentStatusExport(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);

        $filters = [
            'date_from' => $req->query('date_from'),
            'date_to' => $req->query('date_to'),
            'invoice_number' => $req->query('invoice_number'),
            'customer_name' => $req->query('customer_name'),
            'mobile' => $req->query('mobile'),
            'payment_status' => $req->query('payment_status', 'all'),
            'due_date_from' => $req->query('due_date_from'),
            'due_date_to' => $req->query('due_date_to'),
            'branch_id' => $req->query('branch_id'),
            'overdue' => $req->query('overdue', 'all'),
            'search' => $req->query('search'),
            'sort' => $req->query('sort', 'invoice_date'),
            'dir' => $req->query('dir', 'desc'),
        ];

        $service = new InvoicePaymentStatusReportService();
        $format = strtolower(trim((string)($req->query('format') ?? 'xlsx')));

        if ($format === 'pdf') {
            $report = $service->getReport($companyId, array_merge($filters, ['page' => 1, 'per_page' => 2000]));
            $records = $report['records'] ?? [];
            $rows = [];
            $sumInv = 0.0; $sumPaid = 0.0; $sumBal = 0.0;
            foreach ($records as $idx => $rec) {
                $amt = (float)($rec['grand_total'] ?? 0);
                $paid = (float)($rec['paid_amount'] ?? 0);
                $bal = (float)($rec['balance_due'] ?? 0);
                $sumInv += $amt; $sumPaid += $paid; $sumBal += $bal;
                $rows[] = [
                    $idx + 1,
                    (string)($rec['invoice_number'] ?? ''),
                    CaReportExportService::formatDate((string)($rec['invoice_date'] ?? '')),
                    (string)($rec['customer_name'] ?? ''),
                    number_format($amt, 2, '.', ','),
                    number_format($paid, 2, '.', ','),
                    number_format($bal, 2, '.', ','),
                    strtoupper((string)($rec['payment_status'] ?? 'UNPAID')),
                ];
            }
            $branchId = (int)($filters['branch_id'] ?? 0);
            return CaReportExportService::exportPdf([
                'title' => 'Invoice Payment Status & Receivables Report',
                'subtitle' => 'Paid, Unpaid & Partially Paid Invoices with Remaining Balances',
                'filename' => 'Invoice_Payment_Status',
                'orientation' => 'landscape',
                'company' => CaReportExportService::getCompanyContext($companyId, $branchId),
                'period' => (!empty($filters['date_from']) || !empty($filters['date_to']))
                    ? (CaReportExportService::formatDate($filters['date_from'] ?: null) . ' to ' . CaReportExportService::formatDate($filters['date_to'] ?: null))
                    : 'All Dates',
                'summary' => [
                    ['label' => 'Total Invoices', 'value' => (string)count($rows)],
                    ['label' => 'Total Billed', 'value' => '₹ ' . number_format($sumInv, 2)],
                    ['label' => 'Total Received', 'value' => '₹ ' . number_format($sumPaid, 2)],
                    ['label' => 'Total Outstanding', 'value' => '₹ ' . number_format($sumBal, 2)],
                ],
                'columns' => [
                    ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
                    ['label' => 'Invoice No', 'align' => 'left', 'width' => 115],
                    ['label' => 'Date', 'align' => 'left', 'width' => 85],
                    ['label' => 'Customer Name', 'align' => 'left', 'width' => 190],
                    ['label' => 'Invoice Total', 'align' => 'right', 'type' => 'number', 'width' => 105],
                    ['label' => 'Paid Amount', 'align' => 'right', 'type' => 'number', 'width' => 105],
                    ['label' => 'Balance Due', 'align' => 'right', 'type' => 'number', 'width' => 105],
                    ['label' => 'Status', 'align' => 'center', 'width' => 95],
                ],
                'rows' => $rows,
                'totals' => ['', 'TOTAL', '', count($rows) . ' Invoices', number_format($sumInv, 2, '.', ','), number_format($sumPaid, 2, '.', ','), number_format($sumBal, 2, '.', ','), ''],
            ]);
        }

        $excelBinary = $service->generateExcelWorkbook($companyId, $filters);

        $filename = 'Invoice_Payment_Status_Report_' . date('Y-m-d') . '.xlsx';

        return new Response($excelBinary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string)strlen($excelBinary),
            'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * CA-Grade Profit & Loss Statement View.
     * Route: GET /reports/profit-loss
     */
    public function profitLoss(Request $req): Response
    {
        $pl = $this->buildProfitLossData($req);
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC", [$companyId]);

        $html = View::renderWithLayout('reports/profit-loss', [
            'title' => 'Profit & Loss Statement',
            'currentUri' => '/reports/profit-loss',
            'pl' => $pl,
            'branches' => $branches,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Export Profit & Loss Statement as PDF, Excel, or CSV.
     * Route: GET /reports/profit-loss/export
     */
    public function profitLossExport(Request $req): Response
    {
        $pl = $this->buildProfitLossData($req);
        $format = strtolower(trim((string)($req->query('format') ?? 'pdf')));

        $rows = [
            ['1.', 'Revenue from Operations (Taxable Sales)', number_format($pl['revenue'], 2, '.', ',')],
            ['', '   Less: Credit Notes / Sales Returns', number_format(-$pl['credit_notes'], 2, '.', ',')],
            ['', '   Net Revenue from Operations', number_format($pl['net_revenue'], 2, '.', ',')],
            ['2.', 'Cost of Goods Sold (Purchases & Direct Cost)', number_format($pl['cogs'], 2, '.', ',')],
            ['', 'GROSS PROFIT (1 - 2)', number_format($pl['gross_profit'], 2, '.', ',')],
            ['3.', 'Operating & Administrative Expenses', number_format($pl['total_expenses'], 2, '.', ',')],
        ];
        foreach ($pl['exp_rows'] as $er) {
            $rows[] = ['', '   • ' . (string)$er['category'], number_format((float)$er['total'], 2, '.', ',')];
        }

        $config = [
            'title' => 'Statement of Profit & Loss',
            'subtitle' => 'Operating Revenue, Cost of Goods Sold (COGS), Operating Expenses & Net Profit',
            'filename' => 'Profit_and_Loss_Statement',
            'orientation' => 'portrait',
            'company' => $pl['company'],
            'period' => $pl['period_label'],
            'financial_year' => $pl['financial_year'],
            'summary' => [
                ['label' => 'Net Revenue', 'value' => '₹ ' . number_format($pl['net_revenue'], 2), 'raw' => $pl['net_revenue']],
                ['label' => 'Cost of Goods Sold', 'value' => '₹ ' . number_format($pl['cogs'], 2), 'raw' => $pl['cogs']],
                ['label' => 'Gross Profit', 'value' => '₹ ' . number_format($pl['gross_profit'], 2), 'raw' => $pl['gross_profit']],
                ['label' => 'Operating Expenses', 'value' => '₹ ' . number_format($pl['total_expenses'], 2), 'raw' => $pl['total_expenses']],
                ['label' => 'Net Profit (Before Tax)', 'value' => '₹ ' . number_format($pl['net_profit'], 2), 'raw' => $pl['net_profit']],
            ],
            'columns' => [
                ['label' => 'Sch.', 'align' => 'center', 'width' => 50],
                ['label' => 'Particulars / Account Category', 'align' => 'left', 'width' => 360],
                ['label' => 'Amount (INR)', 'align' => 'right', 'type' => 'number', 'width' => 140],
            ],
            'rows' => $rows,
            'totals' => ['', 'NET PROFIT / (LOSS) BEFORE TAX', number_format($pl['net_profit'], 2, '.', ',')],
        ];

        if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            return CaReportExportService::exportExcel($config);
        }
        if ($format === 'csv') {
            return CaReportExportService::exportCsv($config);
        }
        return CaReportExportService::exportPdf($config);
    }

    private function buildProfitLossData(Request $req): array
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $branchId = (int)($req->query('branch_id') ?? 0);
        $fyMonth = (int)date('n');
        $fyStartYear = $fyMonth >= 4 ? (int)date('Y') : ((int)date('Y') - 1);
        $from = trim((string)($req->query('from') ?? ($fyStartYear . '-04-01')));
        $to = trim((string)($req->query('to') ?? date('Y-m-d')));

        $invWhere = "company_id = ? AND deleted_at IS NULL AND status != 'CANCELLED' AND invoice_date BETWEEN ? AND ?";
        $invParams = [$companyId, $from, $to];
        $purWhere = "company_id = ? AND deleted_at IS NULL AND purchase_date BETWEEN ? AND ?";
        $purParams = [$companyId, $from, $to];
        $expWhere = "company_id = ? AND expense_date BETWEEN ? AND ?";
        $expParams = [$companyId, $from, $to];
        $cnWhere = "company_id = ? AND credit_note_date BETWEEN ? AND ?";
        $cnParams = [$companyId, $from, $to];

        if ($branchId > 0) {
            $invWhere .= " AND branch_id = ?";
            $invParams[] = $branchId;
            $purWhere .= " AND branch_id = ?";
            $purParams[] = $branchId;
            $expWhere .= " AND branch_id = ?";
            $expParams[] = $branchId;
            $cnWhere .= " AND branch_id = ?";
            $cnParams[] = $branchId;
        }

        $revRow = Database::selectOne("SELECT COALESCE(SUM(sub_total), 0) AS revenue, COUNT(*) AS cnt FROM `invoices` WHERE {$invWhere}", $invParams) ?: [];
        $cnRow = Database::selectOne("SELECT COALESCE(SUM(sub_total), 0) AS cn_total FROM `credit_notes` WHERE {$cnWhere}", $cnParams) ?: [];
        $cogsRow = Database::selectOne("SELECT COALESCE(SUM(sub_total), 0) AS cogs FROM `purchases` WHERE {$purWhere}", $purParams) ?: [];
        $expRows = Database::select("SELECT COALESCE(NULLIF(category, ''), 'General') AS category, COALESCE(SUM(amount), 0) AS total FROM `expenses` WHERE {$expWhere} GROUP BY category ORDER BY total DESC", $expParams);

        $revenue = (float)($revRow['revenue'] ?? 0);
        $creditNotes = (float)($cnRow['cn_total'] ?? 0);
        $netRevenue = $revenue - $creditNotes;
        $cogs = (float)($cogsRow['cogs'] ?? 0);
        $grossProfit = $netRevenue - $cogs;
        $totalExpenses = array_sum(array_map(static fn($r) => (float)$r['total'], $expRows));
        $netProfit = $grossProfit - $totalExpenses;

        return [
            'company' => CaReportExportService::getCompanyContext($companyId, $branchId),
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'period_label' => CaReportExportService::formatDate($from) . ' to ' . CaReportExportService::formatDate($to),
            'financial_year' => CaReportExportService::getFinancialYear($from),
            'invoice_count' => (int)($revRow['cnt'] ?? 0),
            'revenue' => $revenue,
            'credit_notes' => $creditNotes,
            'net_revenue' => $netRevenue,
            'cogs' => $cogs,
            'gross_profit' => $grossProfit,
            'exp_rows' => $expRows,
            'total_expenses' => $totalExpenses,
            'net_profit' => $netProfit,
        ];
    }

    /**
     * Unified CA Business Reports Hub (Sales, Purchase, Accounting, Inventory).
     * Route: GET /reports/hub
     */
    public function caHub(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $type = trim((string)($req->query('type') ?? 'sales_register'));
        $rawHsn = $req->query('include_hsn');
        if ($rawHsn !== null) {
            $includeHsn = !in_array(strtolower(trim((string)$rawHsn)), ['0', 'false', 'no', 'off'], true) ? '1' : '0';
            Session::set('report_include_hsn', $includeHsn);
        } else {
            $includeHsn = (string)(Session::get('report_include_hsn') ?? '1');
        }

        $filters = [
            'from' => (string)($req->query('from') ?? date('Y-m-01')),
            'to' => (string)($req->query('to') ?? date('Y-m-d')),
            'branch_id' => (int)($req->query('branch_id') ?? 0),
            'search' => (string)($req->query('search') ?? ''),
            'include_hsn' => $includeHsn,
        ];

        $report = CaBusinessReportsService::getReport($type, $companyId, $filters);
        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC", [$companyId]);

        $html = View::renderWithLayout('reports/ca_hub', [
            'title' => $report['title'] ?? 'CA Business Reports',
            'currentUri' => '/reports/hub',
            'report' => $report,
            'catalog' => CaBusinessReportsService::getCatalog(),
            'branches' => $branches,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Export any CA Business Report (PDF, Excel, CSV).
     * Route: GET /reports/hub/export
     */
    public function caHubExport(Request $req): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $type = trim((string)($req->query('type') ?? 'sales_register'));
        $format = strtolower(trim((string)($req->query('format') ?? 'pdf')));
        $rawHsn = $req->query('include_hsn');
        if ($rawHsn !== null) {
            $includeHsn = !in_array(strtolower(trim((string)$rawHsn)), ['0', 'false', 'no', 'off'], true) ? '1' : '0';
            Session::set('report_include_hsn', $includeHsn);
        } else {
            $includeHsn = (string)(Session::get('report_include_hsn') ?? '1');
        }

        $filters = [
            'from' => (string)($req->query('from') ?? date('Y-m-01')),
            'to' => (string)($req->query('to') ?? date('Y-m-d')),
            'branch_id' => (int)($req->query('branch_id') ?? 0),
            'search' => (string)($req->query('search') ?? ''),
            'include_hsn' => $includeHsn,
        ];

        $report = CaBusinessReportsService::getReport($type, $companyId, $filters);

        if ($format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            return CaReportExportService::exportExcel($report);
        }
        if ($format === 'csv') {
            return CaReportExportService::exportCsv($report);
        }
        return CaReportExportService::exportPdf($report);
    }
}
