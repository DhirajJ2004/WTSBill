<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Auth\Gate;
use WTSBill\Core\Database;
use WTSBill\Core\Exceptions\ValidationException;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;
use WTSBill\Services\AuditLogger;
use WTSBill\Services\CompanyBrandingService;
use WTSBill\Services\CreditDebitNoteService;

class CreditNoteController
{
    private CreditDebitNoteService $noteService;

    public function __construct(?CreditDebitNoteService $noteService = null)
    {
        $this->noteService = $noteService ?? new CreditDebitNoteService();
    }

    private function getCompanyId(): int
    {
        return (int)(Session::getCompanyId() ?: 1);
    }

    private function currentUserName(): string
    {
        $u = Gate::user();
        return $u ? (string)($u['name'] ?? 'Admin') : (string)(Session::get('user_name') ?? 'Admin');
    }

    private function canApprove(): bool
    {
        return Gate::can('credit_notes.approve') || Gate::can('invoices.edit');
    }

    public function index(Request $req): Response
    {
        $companyId = $this->getCompanyId();
        $search = trim((string)$req->query('search', ''));
        $statusFilter = strtoupper(trim((string)$req->query('status', '')));

        $sql = "SELECT cn.*, c.name AS customer_name,
                       COALESCE(NULLIF(cn.original_invoice_number, ''), inv.invoice_number, 'Direct Adjustment') AS invoice_number,
                       cn.sub_total AS taxable_amount,
                       cn.amount AS total_amount
                FROM `credit_notes` cn
                LEFT JOIN `customers` c ON cn.customer_id = c.id
                LEFT JOIN `invoices` inv ON cn.invoice_id = inv.id
                WHERE cn.company_id = ?";
        $params = [$companyId];

        if ($search !== '') {
            $sql .= " AND (cn.credit_note_number LIKE ? OR c.name LIKE ? OR cn.original_invoice_number LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        if ($statusFilter !== '' && in_array($statusFilter, ['DRAFT', 'APPROVED', 'ISSUED', 'CANCELLED'], true)) {
            $sql .= " AND UPPER(cn.status) = ?";
            $params[] = $statusFilter;
        }
        $sql .= " ORDER BY cn.id DESC";

        $creditNotes = Database::select($sql, $params);
        $customers = Database::select(
            "SELECT id, name, phone FROM `customers` WHERE company_id = ? ORDER BY name ASC",
            [$companyId]
        );

        $html = View::renderWithLayout('sales/credit_notes/index', [
            'title' => 'Credit Notes & Sales Returns',
            'currentUri' => '/sales/credit-notes',
            'creditNotes' => $creditNotes,
            'customers' => $customers,
            'canApprove' => $this->canApprove(),
            'statusFilter' => $statusFilter,
        ], 'layouts/app');

        return Response::html($html);
    }

    public function create(Request $req): Response
    {
        $companyId = $this->getCompanyId();
        $customers = Database::select(
            "SELECT id, name, phone FROM `customers` WHERE company_id = ? ORDER BY name ASC",
            [$companyId]
        );
        $invoices = Database::select(
            "SELECT i.id, i.invoice_number, i.invoice_date, i.customer_id,
                    COALESCE(c.name, i.customer_name) AS customer_name,
                    i.grand_total, i.amount_paid, i.amount_due, i.payment_status, i.is_igst,
                    COALESCE((SELECT SUM(cn.amount) FROM `credit_notes` cn WHERE cn.invoice_id = i.id AND UPPER(cn.status) != 'CANCELLED'), 0) AS already_credited
             FROM `invoices` i
             LEFT JOIN `customers` c ON i.customer_id = c.id
             WHERE i.company_id = ? AND i.deleted_at IS NULL AND UPPER(i.status) != 'CANCELLED'
             ORDER BY i.id DESC
             LIMIT 200",
            [$companyId]
        );

        $preselectedInvoiceId = (int)$req->query('invoice_id', 0);

        $html = View::renderWithLayout('sales/credit_notes/create', [
            'title' => 'Create Credit Note',
            'currentUri' => '/sales/credit-notes',
            'customers' => $customers,
            'invoices' => $invoices,
            'preselectedInvoiceId' => $preselectedInvoiceId,
            'canApprove' => $this->canApprove(),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function invoiceItemsApi(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $invoiceId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: $req->query('id') ?: 0));
        $invoice = $this->noteService->getInvoiceForCreditNote($companyId, $invoiceId);
        if (!$invoice) {
            return Response::json(['success' => false, 'message' => 'Invoice not found'], 404);
        }
        return Response::json(['success' => true, 'data' => $invoice]);
    }

    public function store(Request $req): Response
    {
        $companyId = $this->getCompanyId();
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        try {
            $cnId = $this->noteService->createCreditNote($companyId, $payload, $this->currentUserName(), $this->canApprove());
            if ($this->expectsJson($req)) {
                return Response::json(['success' => true, 'id' => $cnId, 'message' => 'Credit Note saved successfully.'], 201);
            }
            Session::flash('success', 'Credit Note saved successfully.');
            return Response::redirect('/sales/credit-notes');
        } catch (ValidationException $ve) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => $ve->getMessage(), 'errors' => $ve->getErrors()], 422);
            }
            Session::flash('error', $ve->getMessage());
            return Response::redirect('/sales/credit-notes/create');
        } catch (\Throwable $e) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => $e->getMessage()], 500);
            }
            Session::flash('error', 'Failed to create Credit Note: ' . $e->getMessage());
            return Response::redirect('/sales/credit-notes/create');
        }
    }

    public function edit(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: $req->input('id') ?: 0));

        $cn = Database::selectOne(
            "SELECT cn.*,
                    COALESCE(NULLIF(cn.original_invoice_number, ''), inv.invoice_number, '') AS invoice_number,
                    cn.sub_total AS taxable_amount,
                    cn.amount AS total_amount,
                    CASE WHEN cn.sub_total > 0 THEN ROUND((cn.total_tax / cn.sub_total) * 100, 2) ELSE 18 END AS gst_rate,
                    c.name AS customer_name
             FROM `credit_notes` cn
             LEFT JOIN `invoices` inv ON cn.invoice_id = inv.id
             LEFT JOIN `customers` c ON cn.customer_id = c.id
             WHERE cn.id = ? AND cn.company_id = ?",
            [$cnId, $companyId]
        );
        if (!$cn) {
            Session::flash('error', 'Credit Note not found.');
            return Response::redirect('/sales/credit-notes');
        }

        $items = Database::select(
            "SELECT * FROM `credit_note_items` WHERE credit_note_id = ? AND company_id = ? ORDER BY id ASC",
            [$cnId, $companyId]
        );
        $customers = Database::select(
            "SELECT id, name, phone FROM `customers` WHERE company_id = ? ORDER BY name ASC",
            [$companyId]
        );
        $invoice = !empty($cn['invoice_id'])
            ? $this->noteService->getInvoiceForCreditNote($companyId, (int)$cn['invoice_id'], $cnId)
            : null;

        $html = View::renderWithLayout('sales/credit_notes/edit', [
            'title' => 'Credit Note ' . ($cn['credit_note_number'] ?? ''),
            'currentUri' => '/sales/credit-notes',
            'creditNote' => $cn,
            'items' => $items,
            'invoice' => $invoice,
            'customers' => $customers,
            'canApprove' => $this->canApprove(),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function update(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: $req->input('id') ?: 0));
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        try {
            $this->noteService->updateCreditNote($companyId, $cnId, $payload, $this->currentUserName());
            Session::flash('success', 'Credit Note updated successfully.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/sales/credit-notes');
    }

    public function approve(Request $req, mixed $id = null): Response
    {
        if (!$this->canApprove()) {
            Session::flash('error', 'You do not have permission to approve Credit Notes.');
            return Response::redirect('/sales/credit-notes');
        }
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        try {
            $this->noteService->approveCreditNote($companyId, $cnId, $this->currentUserName());
            Session::flash('success', 'Credit Note approved.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/sales/credit-notes');
    }

    public function issue(Request $req, mixed $id = null): Response
    {
        if (!$this->canApprove()) {
            Session::flash('error', 'You do not have permission to issue Credit Notes.');
            return Response::redirect('/sales/credit-notes');
        }
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        try {
            $this->noteService->issueCreditNote($companyId, $cnId, $this->currentUserName());
            Session::flash('success', 'Credit Note issued and posted to Ledger, Inventory, and GST.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/sales/credit-notes');
    }

    public function cancel(Request $req, mixed $id = null): Response
    {
        if (!$this->canApprove()) {
            Session::flash('error', 'You do not have permission to cancel Credit Notes.');
            return Response::redirect('/sales/credit-notes');
        }
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        $reason = trim((string)$req->input('reason', 'Cancelled by administrator'));
        try {
            $this->noteService->cancelCreditNote($companyId, $cnId, $reason, $this->currentUserName());
            Session::flash('success', 'Credit Note cancelled and accounting/stock entries reversed.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/sales/credit-notes');
    }

    public function print(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 1) : ($id ?: $req->query('id') ?: 1));

        $cn = Database::selectOne(
            "SELECT cn.*, c.name AS customer_name, c.company_name AS customer_company,
                    COALESCE(c.address_line1, '') AS customer_address,
                    COALESCE(c.city, '') AS customer_city,
                    COALESCE(c.state, 'Maharashtra') AS customer_state,
                    COALESCE(c.pincode, '') AS customer_pincode,
                    c.gstin AS customer_gstin, c.phone AS customer_phone,
                    COALESCE(NULLIF(cn.original_invoice_number, ''), inv.invoice_number, 'N/A') AS invoice_number
             FROM `credit_notes` cn
             LEFT JOIN `customers` c ON cn.customer_id = c.id
             LEFT JOIN `invoices` inv ON cn.invoice_id = inv.id
             WHERE cn.id = ? AND cn.company_id = ?",
            [$cnId, $companyId]
        );

        if (!$cn) {
            return Response::html("<h1>Credit Note Not Found</h1>", 404);
        }

        $items = Database::select(
            "SELECT cni.*, p.name AS product_name, p.hsn_sac AS product_hsn
             FROM `credit_note_items` cni
             LEFT JOIN `products` p ON cni.product_id = p.id
             WHERE cni.credit_note_id = ?",
            [$cnId]
        );

        $company = Database::selectOne("SELECT * FROM `companies` WHERE id = ?", [$companyId]) ?: [];
        $branding = CompanyBrandingService::getCompanyBranding($companyId, (int)($cn['branch_id'] ?? 0) ?: null);

        AuditLogger::log(
            action: 'print',
            module: 'sales',
            entityType: 'CREDIT_NOTE',
            entityId: $cnId,
            status: 'success',
            notes: "Printed Credit Note {$cn['credit_note_number']}"
        );

        $html = View::render('sales/credit_notes/print', [
            'creditNote' => $cn,
            'items' => $items,
            'company' => $company,
            'branding' => $branding,
        ]);

        return Response::html($html);
    }

    protected function expectsJson(Request $req): bool
    {
        $accept = (string)($req->header('accept') ?? '');
        $contentType = (string)($req->header('content-type') ?? '');
        return str_contains($accept, 'application/json') || str_contains($contentType, 'application/json');
    }
}
