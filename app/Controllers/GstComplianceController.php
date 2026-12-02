<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Auth\Gate;
use WTSBill\Core\Database;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;
use WTSBill\Services\CaReportExportService;
use WTSBill\Services\GstComplianceService;

/**
 * GST Compliance Controller.
 * Handles GSTR-3B monthly return summaries, GST Sales Register,
 * and GST Purchase Register statements and statutory exports.
 */
class GstComplianceController
{
    protected GstComplianceService $gstService;

    public function __construct(?GstComplianceService $gstService = null)
    {
        $this->gstService = $gstService ?? new GstComplianceService();
    }

    /**
     * GSTR-3B Monthly Return Summary View.
     * Route: GET /reports/gstr-3b
     */
    public function gstr3b(Request $req): Response
    {
        Gate::authorize('reports.view', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $fromDate = (string)$req->get('from_date', date('Y-m-01'));
        $toDate = (string)$req->get('to_date', date('Y-m-d'));
        $branchId = (int)$req->get('branch_id', 0);

        $summary = $this->gstService->getGstr3bSummary($companyId, [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'branch_id' => $branchId,
        ]);

        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? ORDER BY name ASC", [$companyId]);

        $html = View::renderWithLayout('reports/gstr_3b', [
            'title' => 'GSTR-3B Monthly Return Summary',
            'currentUri' => '/reports/gstr-3b',
            'summary' => $summary,
            'branches' => $branches,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'selectedBranch' => $branchId,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * GSTR-3B JSON API.
     * Route: GET /api/reports/gstr-3b
     */
    public function gstr3bApi(Request $req): Response
    {
        Gate::authorize('reports.view', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $summary = $this->gstService->getGstr3bSummary($companyId, [
            'from_date' => (string)$req->get('from_date', date('Y-m-01')),
            'to_date' => (string)$req->get('to_date', date('Y-m-d')),
            'branch_id' => (int)$req->get('branch_id', 0),
        ]);

        return Response::json(['success' => true, 'data' => $summary]);
    }

    /**
     * Export GSTR-3B as JSON or CSV.
     * Route: GET /reports/gstr-3b/export
     */
    public function gstr3bExport(Request $req): Response
    {
        Gate::authorize('reports.export', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $format = strtolower(trim((string)$req->get('format', 'csv')));
        $filters = [
            'from_date' => (string)$req->get('from_date', date('Y-m-01')),
            'to_date' => (string)$req->get('to_date', date('Y-m-d')),
            'branch_id' => (int)$req->get('branch_id', 0),
        ];

        if ($format === 'json') {
            $data = $this->gstService->exportGstr3bJson($companyId, $filters);
            $filename = 'gstr3b_' . ($data['ret_period'] ?? date('mY')) . '.json';
            $resp = Response::json($data);
            return $resp->withHeader('Content-Disposition', "attachment; filename=\"{$filename}\"")
                        ->withHeader('Content-Type', 'application/json');
        }

        if ($format === 'pdf' || $format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            $gstr3b = $this->gstService->getGstr3bSummary($companyId, $filters);
            $out = $gstr3b['table_3_1']['outward_taxable'] ?? ['taxable_value' => 0, 'igst' => 0, 'cgst' => 0, 'sgst' => 0];
            $itc = $gstr3b['table_4']['eligible_itc'] ?? ['igst' => 0, 'cgst' => 0, 'sgst' => 0];
            $net = $gstr3b['table_6_1'] ?? ['net_igst_payable' => 0, 'net_cgst_payable' => 0, 'net_sgst_payable' => 0, 'total_net_payable' => 0];

            $config = [
                'title' => 'GSTR-3B Supporting Summary',
                'subtitle' => 'Outward Tax Liability, Eligible Input Tax Credit (ITC) & Net Tax Payable',
                'filename' => 'GSTR3B_Supporting_Summary',
                'orientation' => 'landscape',
                'company' => CaReportExportService::getCompanyContext($companyId, $filters['branch_id']),
                'period' => CaReportExportService::formatDate($filters['from_date']) . ' to ' . CaReportExportService::formatDate($filters['to_date']),
                'financial_year' => CaReportExportService::getFinancialYear($filters['from_date']),
                'summary' => [
                    ['label' => 'Outward Taxable', 'value' => '₹ ' . number_format((float)($out['taxable_value'] ?? 0), 2), 'raw' => (float)($out['taxable_value'] ?? 0)],
                    ['label' => 'Output Tax', 'value' => '₹ ' . number_format((float)(($out['igst'] ?? 0) + ($out['cgst'] ?? 0) + ($out['sgst'] ?? 0)), 2)],
                    ['label' => 'Eligible ITC', 'value' => '₹ ' . number_format((float)(($itc['igst'] ?? 0) + ($itc['cgst'] ?? 0) + ($itc['sgst'] ?? 0)), 2)],
                    ['label' => 'Net Tax Payable', 'value' => '₹ ' . number_format((float)($net['total_net_payable'] ?? 0), 2), 'raw' => (float)($net['total_net_payable'] ?? 0)],
                ],
                'columns' => [
                    ['label' => 'GSTR-3B Section', 'align' => 'left', 'width' => 260],
                    ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 115],
                    ['label' => 'IGST', 'align' => 'right', 'type' => 'number', 'width' => 100],
                    ['label' => 'CGST', 'align' => 'right', 'type' => 'number', 'width' => 100],
                    ['label' => 'SGST', 'align' => 'right', 'type' => 'number', 'width' => 100],
                ],
                'rows' => [
                    ['3.1(a) Outward Taxable Supplies', number_format((float)($out['taxable_value'] ?? 0), 2, '.', ','), number_format((float)($out['igst'] ?? 0), 2, '.', ','), number_format((float)($out['cgst'] ?? 0), 2, '.', ','), number_format((float)($out['sgst'] ?? 0), 2, '.', ',')],
                    ['4(A) Eligible Input Tax Credit (ITC)', '0.00', number_format((float)($itc['igst'] ?? 0), 2, '.', ','), number_format((float)($itc['cgst'] ?? 0), 2, '.', ','), number_format((float)($itc['sgst'] ?? 0), 2, '.', ',')],
                    ['6.1 Net GST Payable (Output - ITC)', '0.00', number_format((float)($net['net_igst_payable'] ?? 0), 2, '.', ','), number_format((float)($net['net_cgst_payable'] ?? 0), 2, '.', ','), number_format((float)($net['net_sgst_payable'] ?? 0), 2, '.', ',')],
                ],
                'disclaimer' => 'Internal GSTR-3B supporting summary generated from WTSBill ERP. Verify with GSTR-2B and GST portal before filing.',
            ];
            return $format === 'pdf'
                ? CaReportExportService::exportPdf($config)
                : CaReportExportService::exportExcel($config);
        }

        $csv = $this->gstService->exportGstr3bCsv($companyId, $filters);
        $filename = 'gstr3b_' . date('Ymd_His') . '.csv';

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * GST Sales Register View.
     * Route: GET /reports/gst-sales-register
     */
    public function salesRegister(Request $req): Response
    {
        Gate::authorize('reports.view', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $fromDate = (string)$req->get('from_date', date('Y-m-01'));
        $toDate = (string)$req->get('to_date', date('Y-m-d'));
        $branchId = (int)$req->get('branch_id', 0);
        $supplyType = (string)$req->get('supply_type', 'ALL');

        $register = $this->gstService->getSalesRegister($companyId, [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'branch_id' => $branchId,
            'supply_type' => $supplyType,
        ]);

        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? ORDER BY name ASC", [$companyId]);

        $html = View::renderWithLayout('reports/gst_sales_register', [
            'title' => 'GST Outward Sales Register',
            'currentUri' => '/reports/gst-sales-register',
            'register' => $register,
            'branches' => $branches,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'selectedBranch' => $branchId,
            'selectedSupplyType' => $supplyType,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Export GST Sales Register as PDF, Excel, or CSV.
     * Route: GET /reports/gst-sales-register/export
     */
    public function salesRegisterExport(Request $req): Response
    {
        Gate::authorize('reports.export', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $fromDate = (string)$req->get('from_date', date('Y-m-01'));
        $toDate = (string)$req->get('to_date', date('Y-m-d'));
        $branchId = (int)$req->get('branch_id', 0);
        $supplyType = (string)$req->get('supply_type', 'ALL');
        $format = strtolower(trim((string)$req->get('format', 'csv')));

        if ($format === 'pdf' || $format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            $reg = $this->gstService->getSalesRegister($companyId, [
                'from_date' => $fromDate, 'to_date' => $toDate, 'branch_id' => $branchId, 'supply_type' => $supplyType,
            ]);
            $rows = [];
            $sumTx = 0.0; $sumCg = 0.0; $sumSg = 0.0; $sumIg = 0.0; $sumGt = 0.0;
            foreach (($reg['invoices'] ?? []) as $idx => $inv) {
                $tx = (float)($inv['taxable_value'] ?? $inv['sub_total'] ?? 0);
                $cg = (float)($inv['cgst_amount'] ?? 0);
                $sg = (float)($inv['sgst_amount'] ?? 0);
                $ig = (float)($inv['igst_amount'] ?? 0);
                $gt = (float)($inv['grand_total'] ?? 0);
                $sumTx += $tx; $sumCg += $cg; $sumSg += $sg; $sumIg += $ig; $sumGt += $gt;
                $rows[] = [
                    $idx + 1,
                    (string)($inv['invoice_number'] ?? ''),
                    CaReportExportService::formatDate((string)($inv['invoice_date'] ?? '')),
                    (string)($inv['customer_name'] ?? ''),
                    (string)($inv['customer_gstin'] ?: 'URP'),
                    number_format($tx, 2, '.', ','),
                    number_format($cg, 2, '.', ','),
                    number_format($sg, 2, '.', ','),
                    number_format($ig, 2, '.', ','),
                    number_format($gt, 2, '.', ','),
                ];
            }
            $config = [
                'title' => 'GST Outward Sales Register',
                'subtitle' => 'B2B & B2C Tax Invoice Register (' . $supplyType . ')',
                'filename' => 'GST_Sales_Register',
                'orientation' => 'landscape',
                'company' => CaReportExportService::getCompanyContext($companyId, $branchId),
                'period' => CaReportExportService::formatDate($fromDate) . ' to ' . CaReportExportService::formatDate($toDate),
                'financial_year' => CaReportExportService::getFinancialYear($fromDate),
                'summary' => [
                    ['label' => 'Total Invoices', 'value' => (string)count($rows)],
                    ['label' => 'Taxable Value', 'value' => '₹ ' . number_format($sumTx, 2), 'raw' => $sumTx],
                    ['label' => 'Total Tax', 'value' => '₹ ' . number_format($sumCg + $sumSg + $sumIg, 2)],
                    ['label' => 'Grand Total', 'value' => '₹ ' . number_format($sumGt, 2), 'raw' => $sumGt],
                ],
                'columns' => [
                    ['label' => 'Sr.', 'align' => 'center', 'width' => 45],
                    ['label' => 'Invoice No', 'align' => 'left', 'width' => 115],
                    ['label' => 'Date', 'align' => 'left', 'width' => 85],
                    ['label' => 'Customer Name', 'align' => 'left', 'width' => 170],
                    ['label' => 'GSTIN', 'align' => 'left', 'width' => 120],
                    ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 100],
                    ['label' => 'CGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
                    ['label' => 'SGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
                    ['label' => 'IGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
                    ['label' => 'Total', 'align' => 'right', 'type' => 'number', 'width' => 105],
                ],
                'rows' => $rows,
                'totals' => ['', 'TOTAL', '', count($rows) . ' Invoices', '', number_format($sumTx, 2, '.', ','), number_format($sumCg, 2, '.', ','), number_format($sumSg, 2, '.', ','), number_format($sumIg, 2, '.', ','), number_format($sumGt, 2, '.', ',')],
                'disclaimer' => 'Internal GST outward sales register generated from WTSBill ERP.',
            ];
            return $format === 'pdf' ? CaReportExportService::exportPdf($config) : CaReportExportService::exportExcel($config);
        }

        $csv = $this->gstService->exportSalesRegisterCsv($companyId, [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'branch_id' => $branchId,
            'supply_type' => $supplyType,
        ]);

        $filename = 'gst_sales_register_' . date('Ymd_His') . '.csv';

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * GST Inward Purchase Register View.
     * Route: GET /reports/gst-purchase-register
     */
    public function purchaseRegister(Request $req): Response
    {
        Gate::authorize('reports.view', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $fromDate = (string)$req->get('from_date', date('Y-m-01'));
        $toDate = (string)$req->get('to_date', date('Y-m-d'));
        $branchId = (int)$req->get('branch_id', 0);

        $register = $this->gstService->getPurchaseRegister($companyId, [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'branch_id' => $branchId,
        ]);

        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? ORDER BY name ASC", [$companyId]);

        $html = View::renderWithLayout('reports/gst_purchase_register', [
            'title' => 'GST Inward Purchase Register',
            'currentUri' => '/reports/gst-purchase-register',
            'register' => $register,
            'branches' => $branches,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'selectedBranch' => $branchId,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Export GST Purchase Register as PDF, Excel, or CSV.
     * Route: GET /reports/gst-purchase-register/export
     */
    public function purchaseRegisterExport(Request $req): Response
    {
        Gate::authorize('reports.export', $req);

        $companyId = (int)(Session::getCompanyId() ?? 1);
        $fromDate = (string)$req->get('from_date', date('Y-m-01'));
        $toDate = (string)$req->get('to_date', date('Y-m-d'));
        $branchId = (int)$req->get('branch_id', 0);
        $format = strtolower(trim((string)$req->get('format', 'csv')));

        if ($format === 'pdf' || $format === 'excel' || $format === 'xls' || $format === 'xlsx') {
            $reg = $this->gstService->getPurchaseRegister($companyId, [
                'from_date' => $fromDate, 'to_date' => $toDate, 'branch_id' => $branchId,
            ]);
            $rows = [];
            $sumTx = 0.0; $sumCg = 0.0; $sumSg = 0.0; $sumIg = 0.0; $sumGt = 0.0;
            foreach (($reg['bills'] ?? []) as $idx => $b) {
                $tx = (float)($b['taxable_value'] ?? $b['sub_total'] ?? 0);
                $cg = (float)($b['cgst_amount'] ?? 0);
                $sg = (float)($b['sgst_amount'] ?? 0);
                $ig = (float)($b['igst_amount'] ?? 0);
                $gt = (float)($b['grand_total'] ?? 0);
                $sumTx += $tx; $sumCg += $cg; $sumSg += $sg; $sumIg += $ig; $sumGt += $gt;
                $rows[] = [
                    $idx + 1,
                    (string)($b['bill_number'] ?? $b['purchase_number'] ?? ''),
                    CaReportExportService::formatDate((string)($b['purchase_date'] ?? '')),
                    (string)($b['supplier_name'] ?? ''),
                    (string)($b['supplier_gstin'] ?: 'URP'),
                    number_format($tx, 2, '.', ','),
                    number_format($cg, 2, '.', ','),
                    number_format($sg, 2, '.', ','),
                    number_format($ig, 2, '.', ','),
                    number_format($gt, 2, '.', ','),
                ];
            }
            $config = [
                'title' => 'GST Inward Purchase Register (ITC)',
                'subtitle' => 'Vendor Purchase Bills & Input Tax Credit Register',
                'filename' => 'GST_Purchase_Register',
                'orientation' => 'landscape',
                'company' => CaReportExportService::getCompanyContext($companyId, $branchId),
                'period' => CaReportExportService::formatDate($fromDate) . ' to ' . CaReportExportService::formatDate($toDate),
                'financial_year' => CaReportExportService::getFinancialYear($fromDate),
                'summary' => [
                    ['label' => 'Total Bills', 'value' => (string)count($rows)],
                    ['label' => 'Taxable Purchases', 'value' => '₹ ' . number_format($sumTx, 2), 'raw' => $sumTx],
                    ['label' => 'Eligible ITC', 'value' => '₹ ' . number_format($sumCg + $sumSg + $sumIg, 2)],
                    ['label' => 'Grand Total', 'value' => '₹ ' . number_format($sumGt, 2), 'raw' => $sumGt],
                ],
                'columns' => [
                    ['label' => 'Sr.', 'align' => 'center', 'width' => 45],
                    ['label' => 'Bill No', 'align' => 'left', 'width' => 115],
                    ['label' => 'Date', 'align' => 'left', 'width' => 85],
                    ['label' => 'Supplier Name', 'align' => 'left', 'width' => 170],
                    ['label' => 'GSTIN', 'align' => 'left', 'width' => 120],
                    ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 100],
                    ['label' => 'CGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
                    ['label' => 'SGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
                    ['label' => 'IGST', 'align' => 'right', 'type' => 'number', 'width' => 85],
                    ['label' => 'Total', 'align' => 'right', 'type' => 'number', 'width' => 105],
                ],
                'rows' => $rows,
                'totals' => ['', 'TOTAL', '', count($rows) . ' Bills', '', number_format($sumTx, 2, '.', ','), number_format($sumCg, 2, '.', ','), number_format($sumSg, 2, '.', ','), number_format($sumIg, 2, '.', ','), number_format($sumGt, 2, '.', ',')],
                'disclaimer' => 'Internal GST inward purchase & ITC register generated from WTSBill ERP.',
            ];
            return $format === 'pdf' ? CaReportExportService::exportPdf($config) : CaReportExportService::exportExcel($config);
        }

        $csv = $this->gstService->exportPurchaseRegisterCsv($companyId, [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'branch_id' => $branchId,
        ]);

        $filename = 'gst_purchase_register_' . date('Ymd_His') . '.csv';

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}

