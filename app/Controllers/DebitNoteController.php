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

class DebitNoteController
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
        return Gate::can('debit_notes.approve') || Gate::can('bills.edit');
    }

    public function index(Request $req): Response
    {
        Gate::authorize('bills.view', $req);

        $companyId = $this->getCompanyId();
        $search = trim((string)$req->query('search', ''));
        $statusFilter = strtoupper(trim((string)$req->query('status', '')));

        $sql = "SELECT dn.*, s.name AS supplier_name, s.gstin AS supplier_gstin,
                       b.name AS branch_name,
                       COALESCE(NULLIF(dn.original_purchase_number, ''), p.purchase_number, 'Direct') AS purchase_number
                FROM `debit_notes` dn
                LEFT JOIN `suppliers` s ON dn.supplier_id = s.id
                LEFT JOIN `purchases` p ON dn.purchase_id = p.id
                LEFT JOIN `branches` b ON dn.branch_id = b.id
                WHERE dn.company_id = ?";
        $params = [$companyId];

        if ($search !== '') {
            $sql .= " AND (dn.debit_note_number LIKE ? OR dn.original_purchase_number LIKE ? OR s.name LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        if ($statusFilter !== '' && in_array($statusFilter, ['DRAFT', 'APPROVED', 'ISSUED', 'CANCELLED'], true)) {
            $sql .= " AND UPPER(dn.status) = ?";
            $params[] = $statusFilter;
        }
        $sql .= " ORDER BY dn.id DESC";

        $debitNotes = Database::select($sql, $params);

        if ($this->expectsJson($req)) {
            return Response::json(['success' => true, 'data' => $debitNotes]);
        }

        $suppliers = Database::select(
            "SELECT id, name, company_name FROM `suppliers` WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC",
            [$companyId]
        );

        $html = View::renderWithLayout('purchases/debit_notes/index', [
            'title' => 'Debit Notes & Purchase Returns',
            'currentUri' => '/purchases/debit-notes',
            'debitNotes' => $debitNotes,
            'suppliers' => $suppliers,
            'canApprove' => $this->canApprove(),
            'statusFilter' => $statusFilter,
        ], 'layouts/app');

        return Response::html($html);
    }

    public function create(Request $req): Response
    {
        Gate::authorize('bills.create', $req);

        $companyId = $this->getCompanyId();
        $suppliers = Database::select(
            "SELECT id, name, company_name FROM `suppliers` WHERE company_id = ? AND deleted_at IS NULL ORDER BY name ASC",
            [$companyId]
        );
        $purchases = Database::select(
            "SELECT p.id, p.purchase_number, p.purchase_date, p.supplier_id,
                    COALESCE(s.name, p.supplier_name) AS supplier_name,
                    p.grand_total, p.amount_paid, p.amount_due, p.payment_status, p.igst_amount,
                    COALESCE((SELECT SUM(dn.amount) FROM `debit_notes` dn WHERE dn.purchase_id = p.id AND UPPER(dn.status) != 'CANCELLED'), 0) AS already_debited
             FROM `purchases` p
             LEFT JOIN `suppliers` s ON p.supplier_id = s.id
             WHERE p.company_id = ? AND p.deleted_at IS NULL
             ORDER BY p.id DESC
             LIMIT 200",
            [$companyId]
        );

        $preselectedPurchaseId = (int)$req->query('purchase_id', 0);

        $html = View::renderWithLayout('purchases/debit_notes/create', [
            'title' => 'Create Debit Note',
            'currentUri' => '/purchases/debit-notes',
            'suppliers' => $suppliers,
            'purchases' => $purchases,
            'preselectedPurchaseId' => $preselectedPurchaseId,
            'canApprove' => $this->canApprove(),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function purchaseItemsApi(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $purchaseId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: $req->query('id') ?: 0));
        $purchase = $this->noteService->getPurchaseForDebitNote($companyId, $purchaseId);
        if (!$purchase) {
            return Response::json(['success' => false, 'message' => 'Purchase bill not found'], 404);
        }
        return Response::json(['success' => true, 'data' => $purchase]);
    }

    public function store(Request $req): Response
    {
        Gate::authorize('bills.create', $req);

        $companyId = $this->getCompanyId();
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        try {
            $dnId = $this->noteService->createDebitNote($companyId, $payload, $this->currentUserName(), $this->canApprove());
            if ($this->expectsJson($req)) {
                return Response::json(['success' => true, 'id' => $dnId, 'message' => 'Debit Note saved successfully.'], 201);
            }
            Session::flash('success', 'Debit Note saved successfully.');
            return Response::redirect('/purchases/debit-notes');
        } catch (ValidationException $ve) {
            $errParts = [];
            foreach ($ve->getErrors() as $errVal) {
                $errParts[] = is_array($errVal) ? implode(' ', $errVal) : (string)$errVal;
            }
            $errMsg = !empty($errParts) ? implode(' ', $errParts) : $ve->getMessage();
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => $errMsg, 'errors' => $ve->getErrors()], 422);
            }
            Session::flash('error', $errMsg);
            return Response::redirect('/purchases/debit-notes/create');
        } catch (\Throwable $e) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => $e->getMessage()], 500);
            }
            Session::flash('error', 'Failed to issue Debit Note: ' . $e->getMessage());
            return Response::redirect('/purchases/debit-notes/create');
        }
    }

    public function approve(Request $req, mixed $id = null): Response
    {
        if (!$this->canApprove()) {
            Session::flash('error', 'You do not have permission to approve Debit Notes.');
            return Response::redirect('/purchases/debit-notes');
        }
        $companyId = $this->getCompanyId();
        $dnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        try {
            $this->noteService->approveDebitNote($companyId, $dnId, $this->currentUserName());
            Session::flash('success', 'Debit Note approved.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/purchases/debit-notes');
    }

    public function issue(Request $req, mixed $id = null): Response
    {
        if (!$this->canApprove()) {
            Session::flash('error', 'You do not have permission to issue Debit Notes.');
            return Response::redirect('/purchases/debit-notes');
        }
        $companyId = $this->getCompanyId();
        $dnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        try {
            $this->noteService->issueDebitNote($companyId, $dnId, $this->currentUserName());
            Session::flash('success', 'Debit Note issued and posted to Ledger, Inventory, and GST.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/purchases/debit-notes');
    }

    public function cancel(Request $req, mixed $id = null): Response
    {
        if (!$this->canApprove()) {
            Session::flash('error', 'You do not have permission to cancel Debit Notes.');
            return Response::redirect('/purchases/debit-notes');
        }
        $companyId = $this->getCompanyId();
        $dnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        $reason = trim((string)$req->input('reason', 'Cancelled by administrator'));
        try {
            $this->noteService->cancelDebitNote($companyId, $dnId, $reason, $this->currentUserName());
            Session::flash('success', 'Debit Note cancelled and accounting/stock entries reversed.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return Response::redirect('/purchases/debit-notes');
    }

    public function print(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $dnId = (int)(is_array($id) ? ($id['id'] ?? 1) : ($id ?: $req->query('id') ?: 1));

        $dn = Database::selectOne(
            "SELECT dn.*, s.name AS supplier_name, s.company_name AS supplier_company,
                    COALESCE(s.address_line1, '') AS supplier_address,
                    COALESCE(s.city, '') AS supplier_city,
                    COALESCE(s.state, 'Maharashtra') AS supplier_state,
                    COALESCE(s.pincode, '') AS supplier_pincode,
                    s.gstin AS supplier_gstin, s.phone AS supplier_phone,
                    COALESCE(NULLIF(dn.original_purchase_number, ''), p.purchase_number, 'N/A') AS purchase_number
             FROM `debit_notes` dn
             LEFT JOIN `suppliers` s ON dn.supplier_id = s.id
             LEFT JOIN `purchases` p ON dn.purchase_id = p.id
             WHERE dn.id = ? AND dn.company_id = ?",
            [$dnId, $companyId]
        );

        if (!$dn) {
            return Response::html("<h1>Debit Note Not Found</h1>", 404);
        }

        $items = Database::select(
            "SELECT dni.*, pr.name AS product_name, pr.hsn_sac AS product_hsn
             FROM `debit_note_items` dni
             LEFT JOIN `products` pr ON dni.product_id = pr.id
             WHERE dni.debit_note_id = ?",
            [$dnId]
        );

        $company = Database::selectOne("SELECT * FROM `companies` WHERE id = ?", [$companyId]) ?: [];
        $branding = CompanyBrandingService::getCompanyBranding($companyId, (int)($dn['branch_id'] ?? 0) ?: null);

        AuditLogger::log(
            action: 'print',
            module: 'procurement',
            entityType: 'DEBIT_NOTE',
            entityId: $dnId,
            status: 'success',
            notes: "Printed Debit Note {$dn['debit_note_number']}"
        );

        $html = View::render('purchases/debit_notes/print', [
            'debitNote' => $dn,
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
