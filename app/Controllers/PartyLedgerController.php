<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Auth\Gate;
use WTSBill\Core\Database;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;
use WTSBill\Services\PartyLedgerService;
use WTSBill\Services\PdfGenerator;
use PDO;

/**
 * PartyLedgerController
 *
 * Handles Debtor Ledger (Customer Receivables) and Creditor Ledger (Supplier Payables)
 * views, PDF exports, and Excel (CSV) exports.
 */
class PartyLedgerController
{
    private PartyLedgerService $service;
    private PDO $db;

    public function __construct()
    {
        $this->service = new PartyLedgerService();
        $this->db = Database::pdo();
    }

    private function companyId(Request $req): int
    {
        return (int)(Session::getCompanyId() ?: ($req->query('company_id') ?? 1));
    }

    public function debtorLedger(Request $req): Response
    {
        Gate::authorize('ledger.debtors.view', $req);

        $companyId = $this->companyId($req);
        $filters = $this->extractDebtorFilters($req);
        $data = $this->service->getDebtorLedger($companyId, $filters);
        $branches = $this->getBranches($companyId);
        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?: ['name' => 'WTSBill ERP'];

        $html = View::renderWithLayout('accounting/debtor_ledger', [
            'title'            => 'Debtor Ledger',
            'pageTitle'        => 'Debtor Ledger (Accounts Receivable)',
            'currentUri'       => '/accounting/debtor-ledger',
            'ledgerData'       => $data,
            'filters'          => $filters,
            'branches'         => $branches,
            'classicPrintCss'  => $this->service->getClassicLedgerCss(),
            'classicPrintHtml' => $this->service->buildClassicLedgerBodyHtml('debtor', $data, $company),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function debtorExport(Request $req): Response
    {
        Gate::authorize('ledger.debtors.view', $req);
        if (!Gate::can('reports.export') && !Gate::can('ledger.debtors.view')) {
            return new Response('Forbidden', 403);
        }

        $companyId = $this->companyId($req);
        $filters = $this->extractDebtorFilters($req);
        $format = strtolower((string)$req->query('format', 'pdf'));
        $data = $this->service->getDebtorLedger($companyId, $filters);
        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?: ['name' => 'WTSBill ERP'];

        if ($format === 'excel' || $format === 'csv') {
            $csv = $this->buildCsv('debtor', $data);
            $filename = 'Debtor_Ledger_' . date('Ymd_His') . '.csv';
            return new Response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $html = $this->service->buildPdfHtml('debtor', $data, $company);
        $pdfBytes = PdfGenerator::renderHtmlToPdf($html, 'Debtor Ledger', 'DEBTOR-LEDGER-' . date('Ymd'));
        $filename = 'Debtor_Ledger_' . date('Ymd_His') . '.pdf';

        return new Response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function creditorLedger(Request $req): Response
    {
        Gate::authorize('ledger.creditors.view', $req);

        $companyId = $this->companyId($req);
        $filters = $this->extractCreditorFilters($req);
        $data = $this->service->getCreditorLedger($companyId, $filters);
        $branches = $this->getBranches($companyId);
        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?: ['name' => 'WTSBill ERP'];

        $html = View::renderWithLayout('accounting/creditor_ledger', [
            'title'            => 'Creditor Ledger',
            'pageTitle'        => 'Creditor Ledger (Accounts Payable)',
            'currentUri'       => '/accounting/creditor-ledger',
            'ledgerData'       => $data,
            'filters'          => $filters,
            'branches'         => $branches,
            'classicPrintCss'  => $this->service->getClassicLedgerCss(),
            'classicPrintHtml' => $this->service->buildClassicLedgerBodyHtml('creditor', $data, $company),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function creditorExport(Request $req): Response
    {
        Gate::authorize('ledger.creditors.view', $req);
        if (!Gate::can('reports.export') && !Gate::can('ledger.creditors.view')) {
            return new Response('Forbidden', 403);
        }

        $companyId = $this->companyId($req);
        $filters = $this->extractCreditorFilters($req);
        $format = strtolower((string)$req->query('format', 'pdf'));
        $data = $this->service->getCreditorLedger($companyId, $filters);
        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?: ['name' => 'WTSBill ERP'];

        if ($format === 'excel' || $format === 'csv') {
            $csv = $this->buildCsv('creditor', $data);
            $filename = 'Creditor_Ledger_' . date('Ymd_His') . '.csv';
            return new Response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $html = $this->service->buildPdfHtml('creditor', $data, $company);
        $pdfBytes = PdfGenerator::renderHtmlToPdf($html, 'Creditor Ledger', 'CREDITOR-LEDGER-' . date('Ymd'));
        $filename = 'Creditor_Ledger_' . date('Ymd_His') . '.pdf';

        return new Response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    private function extractDebtorFilters(Request $req): array
    {
        $branchSession = Session::getBranchId();
        $branchParam = (string)$req->query('branch_id', '');
        $branchId = ($branchParam !== '' && $branchParam !== 'all')
            ? (int)$branchParam
            : ($branchParam === 'all' ? null : ($branchSession ?: null));

        return [
            'customer_id' => (int)$req->query('customer_id', 0),
            'branch_id'   => $branchId,
            'from_date'   => (string)$req->query('from_date', date('Y-01-01')),
            'to_date'     => (string)$req->query('to_date', date('Y-m-d')),
            'search'      => (string)$req->query('search', ''),
            'view_mode'   => (string)$req->query('view_mode', 'ledger'),
        ];
    }

    private function extractCreditorFilters(Request $req): array
    {
        $branchSession = Session::getBranchId();
        $branchParam = (string)$req->query('branch_id', '');
        $branchId = ($branchParam !== '' && $branchParam !== 'all')
            ? (int)$branchParam
            : ($branchParam === 'all' ? null : ($branchSession ?: null));

        return [
            'supplier_id' => (int)$req->query('supplier_id', 0),
            'branch_id'   => $branchId,
            'from_date'   => (string)$req->query('from_date', date('Y-01-01')),
            'to_date'     => (string)$req->query('to_date', date('Y-m-d')),
            'search'      => (string)$req->query('search', ''),
            'view_mode'   => (string)$req->query('view_mode', 'ledger'),
        ];
    }

    private function getBranches(int $companyId): array
    {
        $stmt = $this->db->prepare("SELECT id, name, code FROM branches WHERE company_id = :cid AND deleted_at IS NULL ORDER BY id ASC");
        $stmt->execute([':cid' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function buildCsv(string $kind, array $data): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");

        $isDebtor = ($kind === 'debtor');
        fputcsv($out, [$isDebtor ? 'WTSBill ERP - Debtor Ledger' : 'WTSBill ERP - Creditor Ledger']);
        fputcsv($out, ['Period', $data['from_date'] . ' to ' . $data['to_date']]);
        fputcsv($out, ['Opening Balance', number_format((float)$data['opening_balance'], 2, '.', '')]);
        fputcsv($out, ['Total Debit', number_format((float)$data['total_debit'], 2, '.', '')]);
        fputcsv($out, ['Total Credit', number_format((float)$data['total_credit'], 2, '.', '')]);
        fputcsv($out, ['Closing Balance', number_format((float)$data['closing_balance'], 2, '.', '')]);
        fputcsv($out, []);

        fputcsv($out, [
            'Date',
            'Transaction Type',
            $isDebtor ? 'Voucher / Invoice Number' : 'Voucher / Bill Number',
            'Particulars',
            'Debit',
            'Credit',
            'Running Balance',
        ]);

        fputcsv($out, [
            $data['from_date'],
            'Opening Balance',
            '-',
            'Brought Forward',
            '0.00',
            '0.00',
            number_format((float)$data['opening_balance'], 2, '.', ''),
        ]);

        foreach ($data['entries'] as $e) {
            fputcsv($out, [
                $e['date'],
                $e['transaction_type'],
                $e['voucher_number'],
                $e['particulars'],
                number_format((float)$e['debit'], 2, '.', ''),
                number_format((float)$e['credit'], 2, '.', ''),
                number_format((float)$e['running_balance'], 2, '.', ''),
            ]);
        }

        fputcsv($out, []);
        fputcsv($out, [$isDebtor ? 'All-Customer Summary' : 'All-Supplier Summary']);
        fputcsv($out, ['Party Name', 'GSTIN', 'Opening Balance', 'Total Debit', 'Total Credit', 'Closing Balance']);
        foreach ($data['summary']['rows'] as $sr) {
            fputcsv($out, [
                $sr['company_name'] ?: $sr['name'],
                $sr['gstin'],
                number_format((float)$sr['opening_balance'], 2, '.', ''),
                number_format((float)$sr['total_debit'], 2, '.', ''),
                number_format((float)$sr['total_credit'], 2, '.', ''),
                number_format((float)$sr['closing_balance'], 2, '.', ''),
            ]);
        }

        rewind($out);
        $csv = (string)stream_get_contents($out);
        fclose($out);
        return $csv;
    }
}
