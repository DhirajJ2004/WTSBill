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
        $sessionBranchId = Session::getBranchId() ?? 1;

        $activeMode = strtoupper(trim((string)$req->query('payment_mode', 'ALL')));
        $search = trim((string)$req->query('search', ''));
        $categoryFilter = trim((string)$req->query('category', ''));
        $branchParam = (string)$req->query('branch_id', (string)$sessionBranchId);
        $fromDate = trim((string)$req->query('from_date', ''));
        $toDate = trim((string)$req->query('to_date', ''));
        $minAmount = $req->query('min_amount', '');
        $maxAmount = $req->query('max_amount', '');

        $where = ['company_id = ?'];
        $params = [$companyId];

        if ($branchParam !== 'ALL' && $branchParam !== '') {
            $where[] = '(branch_id = ? OR branch_id IS NULL)';
            $params[] = (int)$branchParam;
        }

        // Compute payment mode counts before mode/search narrowing
        $countWhereSql = implode(' AND ', $where);
        $countRows = Database::select(
            "SELECT UPPER(COALESCE(payment_mode, 'Bank Transfer')) AS pm, COUNT(*) AS cnt FROM expenses WHERE {$countWhereSql} GROUP BY pm",
            $params
        );
        $modeCounts = ['total' => 0, 'cash' => 0, 'bank_transfer' => 0, 'upi' => 0, 'cheque' => 0, 'card' => 0];
        foreach ($countRows as $cr) {
            $pm = (string)$cr['pm'];
            $cnt = (int)$cr['cnt'];
            $modeCounts['total'] += $cnt;
            if ($pm === 'CASH') $modeCounts['cash'] += $cnt;
            elseif ($pm === 'BANK TRANSFER' || $pm === 'NEFT/RTGS' || $pm === 'BANK') $modeCounts['bank_transfer'] += $cnt;
            elseif ($pm === 'UPI') $modeCounts['upi'] += $cnt;
            elseif ($pm === 'CHEQUE') $modeCounts['cheque'] += $cnt;
            elseif ($pm === 'CARD') $modeCounts['card'] += $cnt;
        }

        if ($activeMode !== '' && $activeMode !== 'ALL') {
            if ($activeMode === 'BANK TRANSFER') {
                $where[] = "UPPER(COALESCE(payment_mode, '')) IN ('BANK TRANSFER', 'NEFT/RTGS', 'BANK')";
            } else {
                $where[] = "UPPER(COALESCE(payment_mode, '')) = ?";
                $params[] = $activeMode;
            }
        }
        if ($search !== '') {
            $where[] = "(expense_number LIKE ? OR payee LIKE ? OR category LIKE ? OR COALESCE(description, '') LIKE ?)";
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($categoryFilter !== '') {
            $where[] = "category = ?";
            $params[] = $categoryFilter;
        }
        if ($fromDate !== '') {
            $where[] = "expense_date >= ?";
            $params[] = $fromDate;
        }
        if ($toDate !== '') {
            $where[] = "expense_date <= ?";
            $params[] = $toDate;
        }
        if ($minAmount !== '' && is_numeric($minAmount)) {
            $where[] = "amount >= ?";
            $params[] = (float)$minAmount;
        }
        if ($maxAmount !== '' && is_numeric($maxAmount)) {
            $where[] = "amount <= ?";
            $params[] = (float)$maxAmount;
        }

        $whereSql = implode(' AND ', $where);
        $expenses = Database::select(
            "SELECT id, expense_number, category, payee, expense_date, amount, tax_amount, payment_mode, description 
             FROM expenses 
             WHERE {$whereSql}
             ORDER BY id DESC",
            $params
        );

        $categories = $this->getActiveCategories($companyId);
        $branches = Database::select("SELECT id, name FROM branches WHERE company_id = ? AND deleted_at IS NULL ORDER BY id ASC", [$companyId]);

        $html = View::renderWithLayout('expenses/index', [
            'title' => 'Direct & Indirect Expenses',
            'currentUri' => '/expenses',
            'expenses' => $expenses,
            'categories' => $categories,
            'branches' => $branches,
            'modeCounts' => $modeCounts,
            'activeMode' => $activeMode,
            'search' => $search,
            'selectedCategory' => $categoryFilter,
            'selectedBranch' => $branchParam,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'minAmount' => $minAmount,
            'maxAmount' => $maxAmount,
        ], 'layouts/app');

        return Response::html($html);
    }

    /**
     * Show expense creation form / view (with auto-open create modal).
     */
    public function createForm(Request $req): Response
    {
        $companyId = Session::getCompanyId() ?? 1;
        $categories = $this->getActiveCategories($companyId);

        $html = View::renderWithLayout('expenses/create', [
            'title' => 'Record Expense Voucher',
            'currentUri' => '/expenses/create',
            'categories' => $categories,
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
        $date = trim((string)($payload['expense_date'] ?? date('Y-m-d')));
        $mode = trim((string)($payload['payment_mode'] ?? 'Bank Transfer'));
        $refNo = trim((string)($payload['reference_no'] ?? ''));
        $gstin = strtoupper(trim((string)($payload['gstin'] ?? '')));
        $desc = trim((string)($payload['description'] ?? ''));

        $rawItems = $payload['items'] ?? null;
        $amount = 0.0;
        $taxAmount = 0.0;
        $itemSummaries = [];

        if (is_array($rawItems) && !empty($rawItems)) {
            foreach ($rawItems as $it) {
                if (!is_array($it)) continue;
                $itemName = trim((string)($it['item_name'] ?? ''));
                if ($itemName === '') continue;
                $qty = max(1.0, (float)($it['quantity'] ?? 1));
                $rate = max(0.0, (float)($it['rate'] ?? 0));
                $gstRate = max(0.0, (float)($it['gst_rate'] ?? 0));
                $lineSub = round($qty * $rate, 2);
                $lineTax = round($lineSub * ($gstRate / 100), 2);
                $amount += $lineSub + $lineTax;
                $taxAmount += $lineTax;
                $itemSummaries[] = $itemName . ' (Qty ' . (int)$qty . ' x Rs.' . number_format($rate, 2) . ')';
            }
            $amount = round($amount, 2);
            $taxAmount = round($taxAmount, 2);
            if ($desc === '' && !empty($itemSummaries)) {
                $desc = implode(', ', $itemSummaries);
            }
        } else {
            $amount = (float)($payload['amount'] ?? 0);
            $taxAmount = (float)($payload['tax_amount'] ?? 0);
        }

        if (empty($payee)) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Payee / Beneficiary name is required.'], 422);
            }
            Session::flash('error', 'Payee / Beneficiary name is required.');
            return Response::redirect('/expenses/create');
        }

        if ($amount <= 0) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Expense amount must be greater than zero.'], 422);
            }
            Session::flash('error', 'Expense amount must be greater than zero.');
            return Response::redirect('/expenses/create');
        }

        $voucherNumber = 'EXP-' . date('Y') . '-' . rand(1000, 9999);

        try {
            $id = Database::insert('expenses', [
                'company_id' => $companyId,
                'branch_id' => (int)(Session::getBranchId() ?? 1),
                'expense_number' => $voucherNumber,
                'category' => $category ?: 'Operations & Office',
                'payee' => $payee,
                'expense_date' => $date,
                'amount' => $amount,
                'tax_amount' => $taxAmount,
                'payment_mode' => $mode,
                'gstin' => $gstin ?: null,
                'reference_no' => $refNo ?: null,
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
