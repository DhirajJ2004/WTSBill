<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Core\Database;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;

/**
 * Expense Controller.
 * Manages operational expense vouchers, categories, payment methods, and expenditure logs.
 */
class ExpenseController
{
    /**
     * Expense vouchers log view.
     */
    public function index(Request $req): Response
    {
        $companyId = Session::getCompanyId() ?? 1;
        $branchId = Session::getBranchId() ?? 1;

        $expenses = Database::select(
            "SELECT id, expense_number, category, payee, expense_date, amount, tax_amount, payment_mode, description 
             FROM expenses 
             WHERE company_id = ? AND (branch_id = ? OR branch_id IS NULL)
             ORDER BY id DESC",
            [$companyId, $branchId]
        );

        $categories = $this->getActiveCategories($companyId);

        $html = View::renderWithLayout('expenses/index', [
            'title' => 'Direct & Indirect Expenses',
            'currentUri' => '/expenses',
            'expenses' => $expenses,
            'categories' => $categories,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Show expense creation form / view (with auto-open create modal).
     */
    public function createForm(Request $req): Response
    {
        $companyId = Session::getCompanyId() ?? 1;
        $branchId = Session::getBranchId() ?? 1;

        $expenses = Database::select(
            "SELECT id, expense_number, category, payee, expense_date, amount, tax_amount, payment_mode, description 
             FROM expenses 
             WHERE company_id = ? AND (branch_id = ? OR branch_id IS NULL)
             ORDER BY id DESC",
            [$companyId, $branchId]
        );

        $categories = $this->getActiveCategories($companyId);

        $html = View::renderWithLayout('expenses/index', [
            'title' => 'Record Expense Voucher — BillPro',
            'currentUri' => '/expenses',
            'expenses' => $expenses,
            'categories' => $categories,
            'autoOpenCreateModal' => true,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Fetch active categories for the company so newly added categories appear in Expense Category.
     */
    private function getActiveCategories(int $companyId): array
    {
        return Database::select(
            "SELECT id, name FROM categories WHERE company_id = ? AND status = 'ACTIVE' ORDER BY name ASC",
            [$companyId]
        );
    }

    /**
     * Store new expense voucher.
     */
    public function store(Request $req): Response
    {
        $companyId = Session::getCompanyId() ?? 1;
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        $category = trim((string)($payload['category'] ?? 'Operations & Office'));
        $payee = trim((string)($payload['payee'] ?? ''));
        $amount = (float)($payload['amount'] ?? 0);
        $date = trim((string)($payload['expense_date'] ?? date('Y-m-d')));
        $mode = trim((string)($payload['payment_mode'] ?? 'Bank Transfer'));
        $desc = trim((string)($payload['description'] ?? ''));

        if (empty($payee)) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Payee / Beneficiary name is required.'], 422);
            }
            Session::flash('error', 'Payee / Beneficiary name is required.');
            return Response::redirect('/expenses');
        }

        if ($amount <= 0) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Expense amount must be greater than zero.'], 422);
            }
            Session::flash('error', 'Expense amount must be greater than zero.');
            return Response::redirect('/expenses');
        }

        $voucherNumber = 'EXP-' . date('Y') . '-' . rand(1000, 9999);

        try {
            $id = Database::insert('expenses', [
                'company_id' => $companyId,
                'branch_id' => (int)(Session::getBranchId() ?? 1),
                'expense_number' => $voucherNumber,
                'category' => $category,
                'payee' => $payee,
                'expense_date' => $date,
                'amount' => $amount,
                'tax_amount' => 0.0,
                'payment_mode' => $mode,
                'description' => $desc ?: 'Operational expenditure voucher',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            if ($this->expectsJson($req)) {
                return Response::json([
                    'success' => true,
                    'message' => "Expense voucher '{$voucherNumber}' recorded successfully.",
                ], 201);
            }

            Session::flash('success', "Expense voucher '{$voucherNumber}' recorded successfully.");
            return Response::redirect('/expenses');
        } catch (\Throwable $e) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => $e->getMessage()], 500);
            }
            Session::flash('error', 'Failed to record expense: ' . $e->getMessage());
            return Response::redirect('/expenses');
        }
    }

    /**
     * Update an existing expense voucher.
     */
    public function update(Request $req, mixed $id = null): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $expId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        $existing = Database::selectOne(
            "SELECT id, expense_number FROM expenses WHERE id = ? AND company_id = ?",
            [$expId, $companyId]
        );
        if (!$existing) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Expense voucher not found.'], 404);
            }
            Session::flash('error', 'Expense voucher not found.');
            return Response::redirect('/expenses');
        }

        $category = trim((string)($payload['category'] ?? ''));
        $payee = trim((string)($payload['payee'] ?? ''));
        $amount = (float)($payload['amount'] ?? 0);
        $date = trim((string)($payload['expense_date'] ?? date('Y-m-d')));
        $mode = trim((string)($payload['payment_mode'] ?? 'Bank Transfer'));
        $desc = trim((string)($payload['description'] ?? ''));

        if ($payee === '') {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Payee / Beneficiary name is required.'], 422);
            }
            Session::flash('error', 'Payee / Beneficiary name is required.');
            return Response::redirect('/expenses');
        }
        if ($amount <= 0) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Expense amount must be greater than zero.'], 422);
            }
            Session::flash('error', 'Expense amount must be greater than zero.');
            return Response::redirect('/expenses');
        }

        Database::execute(
            "UPDATE expenses
             SET category = ?, payee = ?, expense_date = ?, amount = ?, payment_mode = ?, description = ?, updated_at = ?
             WHERE id = ? AND company_id = ?",
            [$category, $payee, $date, $amount, $mode, $desc ?: 'Operational expenditure voucher', date('Y-m-d H:i:s'), $expId, $companyId]
        );

        if ($this->expectsJson($req)) {
            return Response::json([
                'success' => true,
                'message' => "Expense voucher '{$existing['expense_number']}' updated successfully.",
            ]);
        }
        Session::flash('success', "Expense voucher '{$existing['expense_number']}' updated successfully.");
        return Response::redirect('/expenses');
    }

    /**
     * Delete an expense voucher.
     */
    public function delete(Request $req, mixed $id = null): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $expId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $existing = Database::selectOne(
            "SELECT id, expense_number FROM expenses WHERE id = ? AND company_id = ?",
            [$expId, $companyId]
        );
        if (!$existing) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Expense voucher not found.'], 404);
            }
            Session::flash('error', 'Expense voucher not found.');
            return Response::redirect('/expenses');
        }

        Database::execute("DELETE FROM expenses WHERE id = ? AND company_id = ?", [$expId, $companyId]);

        if ($this->expectsJson($req)) {
            return Response::json([
                'success' => true,
                'message' => "Expense voucher '{$existing['expense_number']}' deleted successfully.",
            ]);
        }
        Session::flash('success', "Expense voucher '{$existing['expense_number']}' deleted successfully.");
        return Response::redirect('/expenses');
    }

    /**
     * Printable A4 Expense Voucher view.
     */
    public function printVoucher(Request $req, mixed $id = null): Response
    {
        $companyId = (int)(Session::getCompanyId() ?? 1);
        $expId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $expense = Database::selectOne(
            "SELECT * FROM expenses WHERE id = ? AND company_id = ?",
            [$expId, $companyId]
        );
        if (!$expense) {
            return Response::html('<div style="font-family:sans-serif;padding:2rem;text-align:center;"><h2>Expense Voucher Not Found</h2><p><a href="/expenses">&larr; Back to Expenses</a></p></div>', 404);
        }

        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?? [];
        $html = View::render('expenses/print', [
            'expense' => $expense,
            'company' => $company,
        ]);

        return Response::html($html);
    }

    protected function expectsJson(Request $req): bool
    {
        $accept = (string)($req->header('accept') ?? '');
        $contentType = (string)($req->header('content-type') ?? '');
        $xRequestedWith = (string)($req->header('x-requested-with') ?? '');

        return str_contains($accept, 'application/json') ||
               str_contains($contentType, 'application/json') ||
               strtolower($xRequestedWith) === 'xmlhttprequest';
    }
}
