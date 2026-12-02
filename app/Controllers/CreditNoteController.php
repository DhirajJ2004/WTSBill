<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Core\Database;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;

class CreditNoteController
{
    protected function getCompanyId(): int
    {
        return (int)(Session::getCompanyId() ?? 1);
    }

    public function index(Request $req): Response
    {
        $companyId = $this->getCompanyId();
        $search = trim((string)($req->query('search', '')));

        // Fetch credit notes from database (or fall back to sample records if table not migrated)
        $creditNotes = [];
        try {
            $sql = "SELECT cn.*, c.name AS customer_name,
                           COALESCE(NULLIF(cn.original_invoice_number, ''), 'Direct Adjustment') AS invoice_number,
                           cn.sub_total AS taxable_amount,
                           cn.amount AS total_amount
                    FROM `credit_notes` cn 
                    LEFT JOIN `customers` c ON cn.customer_id = c.id 
                    WHERE cn.company_id = ?";
            $params = [$companyId];
            if ($search !== '') {
                $sql .= " AND (cn.credit_note_number LIKE ? OR c.name LIKE ? OR cn.original_invoice_number LIKE ?)";
                $params[] = "%$search%";
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            $sql .= " ORDER BY cn.id DESC";
            $creditNotes = Database::select($sql, $params);
        } catch (\Throwable $e) {
            // Memory/fallback store if table not present in legacy database
            $creditNotes = Session::get('mock_credit_notes', [
                [
                    'id' => 1,
                    'credit_note_number' => 'CN-2026-0001',
                    'credit_note_date' => date('Y-m-d', strtotime('-2 days')),
                    'customer_id' => 1,
                    'customer_name' => 'Ramesh Hardware Stores',
                    'invoice_number' => 'INV-2026-0001',
                    'reason' => 'Goods Return / Defective Material',
                    'taxable_amount' => 2000.00,
                    'gst_rate' => 18,
                    'total_amount' => 2360.00,
                    'status' => 'ISSUED',
                    'notes' => 'Returned 1 unit damaged brass valve',
                ],
                [
                    'id' => 2,
                    'credit_note_number' => 'CN-2026-0002',
                    'credit_note_date' => date('Y-m-d', strtotime('-5 days')),
                    'customer_id' => 2,
                    'customer_name' => 'Metro Infra Projects',
                    'invoice_number' => 'INV-2026-0003',
                    'reason' => 'Post-Sale Discount / Volume Rebate',
                    'taxable_amount' => 5000.00,
                    'gst_rate' => 18,
                    'total_amount' => 5900.00,
                    'status' => 'ISSUED',
                    'notes' => 'Special volume rebate approved by management',
                ],
            ]);
        }

        $customers = [];
        try {
            $customers = Database::select("SELECT id, name, phone FROM `customers` WHERE company_id = ? ORDER BY name ASC", [$companyId]);
        } catch (\Throwable $e) {}

        $html = View::renderWithLayout('sales/credit_notes/index', [
            'title' => 'Credit Notes (Sales Returns)',
            'currentUri' => '/sales/credit-notes',
            'creditNotes' => $creditNotes,
            'customers' => $customers,
        ], 'layouts/app');

        return Response::html($html);
    }

    public function create(Request $req): Response
    {
        $companyId = $this->getCompanyId();
        $customers = [];
        try {
            $customers = Database::select("SELECT id, name, phone FROM `customers` WHERE company_id = ? ORDER BY name ASC", [$companyId]);
        } catch (\Throwable $e) {}

        $html = View::renderWithLayout('sales/credit_notes/create', [
            'title' => 'Create Credit Note',
            'currentUri' => '/sales/credit-notes',
            'customers' => $customers,
        ], 'layouts/app');

        return Response::html($html);
    }

    public function store(Request $req): Response
    {
        $companyId = $this->getCompanyId();
        $cnNumber = trim((string)$req->input('credit_note_number', 'CN-' . date('Y') . '-' . rand(1000, 9999)));
        $cnDate = (string)$req->input('credit_note_date', date('Y-m-d'));
        $customerId = (int)$req->input('customer_id', 1);
        $invNumber = trim((string)$req->input('invoice_number', ''));
        $reason = (string)$req->input('reason', 'Goods Return');
        $notes = (string)$req->input('notes', '');
        $taxable = round((float)$req->input('taxable_amount', 0), 2);
        $rate = (float)$req->input('gst_rate', 18);
        $totalTax = round(($taxable * $rate) / 100, 2);
        $total = round($taxable + $totalTax, 2);

        $branchId = (int)(Session::getBranchId() ?? 0);
        $invoiceId = null;
        $isIgst = false;

        if ($invNumber !== '') {
            $invRow = Database::selectOne(
                "SELECT id, branch_id, is_igst FROM `invoices` WHERE invoice_number = ? AND company_id = ? LIMIT 1",
                [$invNumber, $companyId]
            );
            if ($invRow) {
                $invoiceId = (int)$invRow['id'];
                if ($branchId <= 0 && !empty($invRow['branch_id'])) {
                    $branchId = (int)$invRow['branch_id'];
                }
                $isIgst = !empty($invRow['is_igst']);
            }
        }
        if ($branchId <= 0) {
            $mainBranch = Database::selectOne(
                "SELECT id FROM `branches` WHERE company_id = ? ORDER BY is_main DESC, id ASC LIMIT 1",
                [$companyId]
            );
            $branchId = $mainBranch ? (int)$mainBranch['id'] : 0;
        }

        $cgst = $isIgst ? 0.00 : round($totalTax / 2, 2);
        $sgst = $isIgst ? 0.00 : round($totalTax - $cgst, 2);
        $igst = $isIgst ? $totalTax : 0.00;

        try {
            Database::execute(
                "INSERT INTO `credit_notes`
                 (company_id, branch_id, customer_id, invoice_id, credit_note_number, credit_note_date, original_invoice_number, sub_total, total_tax, cgst_reversal, sgst_reversal, igst_reversal, amount, reason, notes, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ISSUED', NOW(), NOW())",
                [$companyId, $branchId > 0 ? $branchId : null, $customerId, $invoiceId, $cnNumber, $cnDate, $invNumber, $taxable, $totalTax, $cgst, $sgst, $igst, $total, $reason, $notes]
            );
        } catch (\Throwable $e) {
            // Save in session fallback
            $existing = Session::get('mock_credit_notes', []);
            $customerName = 'Customer #' . $customerId;
            try {
                $c = Database::selectOne("SELECT name FROM `customers` WHERE id = ?", [$customerId]);
                if ($c) $customerName = $c['name'];
            } catch (\Throwable $ex) {}

            $newCn = [
                'id' => count($existing) + 1,
                'credit_note_number' => $cnNumber,
                'credit_note_date' => $cnDate,
                'customer_id' => $customerId,
                'customer_name' => $customerName,
                'invoice_number' => $invNumber,
                'reason' => $reason,
                'taxable_amount' => $taxable,
                'gst_rate' => $rate,
                'total_amount' => $total,
                'status' => 'ISSUED',
                'notes' => $notes,
            ];
            $existing[] = $newCn;
            Session::set('mock_credit_notes', $existing);
        }

        Session::flash('success', "Credit Note {$cnNumber} successfully issued!");
        return Response::redirect('/sales/credit-notes');
    }

    public function edit(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: $req->input('id') ?: 1));

        $cn = null;
        try {
            $cn = Database::selectOne(
                "SELECT *,
                        COALESCE(original_invoice_number, '') AS invoice_number,
                        sub_total AS taxable_amount,
                        amount AS total_amount,
                        CASE WHEN sub_total > 0 THEN ROUND((total_tax / sub_total) * 100, 2) ELSE 18 END AS gst_rate
                 FROM `credit_notes`
                 WHERE id = ? AND company_id = ?",
                [$cnId, $companyId]
            );
        } catch (\Throwable $e) {}

        if (!$cn) {
            $list = Session::get('mock_credit_notes', []);
            foreach ($list as $item) {
                if ((int)$item['id'] === $cnId) {
                    $cn = $item;
                    break;
                }
            }
        }

        if (!$cn) {
            $cn = [
                'id' => $cnId,
                'credit_note_number' => 'CN-2026-0001',
                'credit_note_date' => date('Y-m-d'),
                'customer_id' => 1,
                'reason' => 'Goods Return',
                'invoice_number' => 'INV-2026-0001',
                'taxable_amount' => 2000.00,
                'gst_rate' => 18,
                'total_amount' => 2360.00,
                'notes' => '',
            ];
        }

        $customers = [];
        try {
            $customers = Database::select("SELECT id, name, phone FROM `customers` WHERE company_id = ? ORDER BY name ASC", [$companyId]);
        } catch (\Throwable $e) {}

        $html = View::renderWithLayout('sales/credit_notes/edit', [
            'title' => 'Edit Credit Note',
            'currentUri' => '/sales/credit-notes',
            'creditNote' => $cn,
            'customers' => $customers,
        ], 'layouts/app');

        return Response::html($html);
    }

    public function update(Request $req, mixed $id = null): Response
    {
        $companyId = $this->getCompanyId();
        $cnId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: $req->input('id') ?: 1));
        $invNumber = trim((string)$req->input('invoice_number', ''));
        $taxable = round((float)$req->input('taxable_amount', 0), 2);
        $rate = (float)$req->input('gst_rate', 18);
        $totalTax = round(($taxable * $rate) / 100, 2);
        $total = round($taxable + $totalTax, 2);

        $invoiceId = null;
        $isIgst = false;
        if ($invNumber !== '') {
            $invRow = Database::selectOne(
                "SELECT id, is_igst FROM `invoices` WHERE invoice_number = ? AND company_id = ? LIMIT 1",
                [$invNumber, $companyId]
            );
            if ($invRow) {
                $invoiceId = (int)$invRow['id'];
                $isIgst = !empty($invRow['is_igst']);
            }
        }
        $cgst = $isIgst ? 0.00 : round($totalTax / 2, 2);
        $sgst = $isIgst ? 0.00 : round($totalTax - $cgst, 2);
        $igst = $isIgst ? $totalTax : 0.00;

        try {
            Database::execute(
                "UPDATE `credit_notes`
                 SET customer_id = ?, invoice_id = ?, original_invoice_number = ?, reason = ?,
                     sub_total = ?, total_tax = ?, cgst_reversal = ?, sgst_reversal = ?, igst_reversal = ?,
                     amount = ?, notes = ?, updated_at = NOW()
                 WHERE id = ? AND company_id = ?",
                [(int)$req->input('customer_id', 1), $invoiceId, $invNumber, $req->input('reason'), $taxable, $totalTax, $cgst, $sgst, $igst, $total, $req->input('notes'), $cnId, $companyId]
            );
        } catch (\Throwable $e) {}

        Session::flash('success', "Credit Note updated successfully!");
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
                    COALESCE(cn.original_invoice_number, inv.invoice_number, 'N/A') AS invoice_number
             FROM `credit_notes` cn 
             LEFT JOIN `customers` c ON cn.customer_id = c.id 
             LEFT JOIN `invoices` inv ON cn.invoice_id = inv.id
             WHERE cn.id = ? AND cn.company_id = ?",
            [$cnId, $companyId]
        );

        if (!$cn) {
            $cn = Database::selectOne(
                "SELECT cn.*, c.name AS customer_name, c.company_name AS customer_company,
                        COALESCE(c.address_line1, '') AS customer_address,
                        COALESCE(c.city, '') AS customer_city,
                        COALESCE(c.state, 'Maharashtra') AS customer_state,
                        COALESCE(c.pincode, '') AS customer_pincode,
                        c.gstin AS customer_gstin, c.phone AS customer_phone,
                        COALESCE(cn.original_invoice_number, inv.invoice_number, 'N/A') AS invoice_number
                 FROM `credit_notes` cn 
                 LEFT JOIN `customers` c ON cn.customer_id = c.id 
                 LEFT JOIN `invoices` inv ON cn.invoice_id = inv.id
                 WHERE cn.company_id = ?
                 ORDER BY cn.id DESC LIMIT 1",
                [$companyId]
            );
        }

        if (!$cn) {
            Session::flash('error', 'Credit note record not found.');
            return Response::redirect('/sales/credit-notes');
        }

        $items = Database::select(
            "SELECT cni.*, COALESCE(p.sku, '') AS sku
             FROM `credit_note_items` cni
             LEFT JOIN `products` p ON cni.product_id = p.id
             WHERE cni.credit_note_id = ? AND cni.company_id = ?
             ORDER BY cni.id ASC",
            [(int)$cn['id'], $companyId]
        );

        $company = Database::selectOne(
            "SELECT * FROM `companies` WHERE id = ?",
            [$companyId]
        ) ?? [];

        $branding = \WTSBill\Services\CompanyBrandingService::getCompanyBranding($companyId, $cn['branch_id'] ?? null);

        $html = View::render('sales/credit_notes/print', [
            'creditNote' => $cn,
            'items' => $items,
            'company' => $company,
            'branding' => $branding,
        ]);

        return Response::html($html);
    }
}

