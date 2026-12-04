<?php

declare(strict_types=1);

namespace WTSBill\Services;

use WTSBill\Core\Database;

/**
 * Unified CA Business Reports Service (Sales, Purchase, Accounting, Inventory).
 * All figures are queried directly from WTSBill database tables without fabrication.
 */
class CaBusinessReportsService
{
    /**
     * Catalog of all CA Business Reports organized by module.
     */
    public static function getCatalog(): array
    {
        return [
            'Sales Reports' => [
                'sales_register' => 'Sales & Tax Invoice Register',
                'customer_sales' => 'Customer-wise Sales Summary',
                'credit_notes' => 'Credit Note Register',
                'challans' => 'Delivery Challan Register',
            ],
            'Purchase Reports' => [
                'purchase_register' => 'Purchase Bill & Tax Register',
                'supplier_purchases' => 'Supplier-wise Purchase Summary',
                'debit_notes' => 'Debit Note Register',
                'outstanding_payables' => 'Outstanding Payables & Aging',
            ],
            'Accounting Reports' => [
                'journal_register' => 'Journal Entry Register',
                'expense_summary' => 'Operating Expense Summary',
                'day_book' => 'Daily Transaction Day Book',
            ],
            'Inventory Reports' => [
                'stock_summary' => 'Stock Summary & Closing Valuation',
                'stock_movement' => 'Stock Movement Register',
                'item_sales' => 'Item-wise Sales Report',
                'item_purchase' => 'Item-wise Purchase Report',
                'low_stock' => 'Low Stock & Reorder Alert Report',
            ],
        ];
    }

    /**
     * Build report structure (title, subtitle, summary cards, columns, rows, totals) for any catalog key.
     */
    public static function getReport(string $type, int $companyId, array $filters): array
    {
        $from = trim((string)($filters['from'] ?? date('Y-m-01')));
        $to = trim((string)($filters['to'] ?? date('Y-m-d')));
        $branchId = (int)($filters['branch_id'] ?? 0);
        $search = trim((string)($filters['search'] ?? ''));
        $rawIncludeHsn = $filters['include_hsn'] ?? '1';
        $includeHsn = !in_array(strtolower(trim((string)$rawIncludeHsn)), ['0', 'false', 'no', 'off'], true);
        $supportsHsnOption = in_array($type, ['sales_register', 'purchase_register', 'stock_summary', 'low_stock', 'stock_movement', 'item_sales', 'item_purchase'], true);

        $company = CaReportExportService::getCompanyContext($companyId, $branchId);
        $periodLabel = CaReportExportService::formatDate($from) . ' to ' . CaReportExportService::formatDate($to);
        $fy = CaReportExportService::getFinancialYear($from);

        $base = [
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'search' => $search,
            'include_hsn' => $includeHsn,
            'supports_hsn_option' => $supportsHsnOption,
            'company' => $company,
            'period' => $periodLabel,
            'financial_year' => $fy,
            'orientation' => 'landscape',
            'summary' => [],
            'columns' => [],
            'rows' => [],
            'totals' => null,
            'disclaimer' => 'Generated directly from BillPro transactional records.',
        ];

        return match ($type) {
            'customer_sales' => self::customerSales($base, $companyId, $branchId, $from, $to, $search),
            'credit_notes' => self::creditNotes($base, $companyId, $branchId, $from, $to, $search),
            'challans' => self::challans($base, $companyId, $branchId, $from, $to, $search),
            'purchase_register' => self::purchaseRegister($base, $companyId, $branchId, $from, $to, $search, $includeHsn),
            'supplier_purchases' => self::supplierPurchases($base, $companyId, $branchId, $from, $to, $search),
            'debit_notes' => self::debitNotes($base, $companyId, $branchId, $from, $to, $search),
            'outstanding_payables' => self::outstandingPayables($base, $companyId, $branchId, $search),
            'journal_register' => self::journalRegister($base, $companyId, $branchId, $from, $to, $search),
            'expense_summary' => self::expenseSummary($base, $companyId, $branchId, $from, $to, $search),
            'day_book' => self::dayBook($base, $companyId, $branchId, $from, $to),
            'stock_summary' => self::stockSummary($base, $companyId, $search, false, $includeHsn),
            'low_stock' => self::stockSummary($base, $companyId, $search, true, $includeHsn),
            'stock_movement' => self::stockMovement($base, $companyId, $branchId, $from, $to, $search, $includeHsn),
            'item_sales' => self::itemSales($base, $companyId, $branchId, $from, $to, $search, $includeHsn),
            'item_purchase' => self::itemPurchase($base, $companyId, $branchId, $from, $to, $search, $includeHsn),
            default => self::salesRegister($base, $companyId, $branchId, $from, $to, $search, $includeHsn),
        };
    }

    private static function salesRegister(array $base, int $cid, int $bid, string $from, string $to, string $q, bool $includeHsn = true): array
    {
        $w = "i.company_id = ? AND i.deleted_at IS NULL AND i.status != 'CANCELLED' AND i.invoice_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND i.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (i.invoice_number LIKE ? OR COALESCE(c.name, i.customer_name) LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT i.invoice_number, i.invoice_date, COALESCE(c.name, i.customer_name, 'Direct Client') AS customer_name,
                    COALESCE(NULLIF(c.gstin, ''), NULLIF(i.customer_gstin, ''), 'URP') AS gstin,
                    COALESCE((SELECT GROUP_CONCAT(DISTINCT NULLIF(TRIM(ii.hsn_sac), '') ORDER BY ii.id SEPARATOR ', ') FROM invoice_items ii WHERE ii.invoice_id = i.id), '-') AS hsn_codes,
                    i.sub_total, i.cgst_amount, i.sgst_amount, i.igst_amount, i.grand_total,
                    COALESCE(i.amount_paid, 0) AS paid_amount, COALESCE(i.amount_due, i.grand_total - COALESCE(i.amount_paid, 0)) AS balance_due,
                    COALESCE(i.payment_status, 'UNPAID') AS payment_status
             FROM invoices i LEFT JOIN customers c ON i.customer_id = c.id
             WHERE {$w} ORDER BY i.invoice_date DESC, i.id DESC",
            $p
        );

        $rows = []; $sTx = 0.0; $sTax = 0.0; $sGt = 0.0; $sPd = 0.0; $sDue = 0.0;
        foreach ($list as $idx => $r) {
            $tx = (float)$r['sub_total'];
            $tax = (float)$r['cgst_amount'] + (float)$r['sgst_amount'] + (float)$r['igst_amount'];
            $gt = (float)$r['grand_total'];
            $pd = (float)$r['paid_amount'];
            $due = max(0.0, (float)$r['balance_due']);
            $sTx += $tx; $sTax += $tax; $sGt += $gt; $sPd += $pd; $sDue += $due;
            $row = [$idx + 1, $r['invoice_number'], CaReportExportService::formatDate($r['invoice_date']), $r['customer_name'], $r['gstin']];
            if ($includeHsn) {
                $row[] = $r['hsn_codes'] !== '' ? $r['hsn_codes'] : '-';
            }
            array_push($row, self::n($tx), self::n($tax), self::n($gt), self::n($pd), self::n($due), strtoupper((string)$r['payment_status']));
            $rows[] = $row;
        }

        $base['title'] = 'Sales & Tax Invoice Register';
        $base['subtitle'] = 'Complete outward tax invoice register with GST breakup and payment settlement status';
        $base['filename'] = 'Sales_Tax_Invoice_Register';
        $base['summary'] = [
            ['label' => 'Total Invoices', 'value' => (string)count($rows)],
            ['label' => 'Taxable Value', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'Total GST', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
            ['label' => 'Grand Total', 'value' => '₹ ' . self::n($sGt), 'raw' => $sGt],
            ['label' => 'Outstanding', 'value' => '₹ ' . self::n($sDue), 'raw' => $sDue],
        ];
        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Invoice No', 'align' => 'left', 'width' => 110],
            ['label' => 'Date', 'align' => 'left', 'width' => 80],
            ['label' => 'Customer Name', 'align' => 'left', 'width' => $includeHsn ? 140 : 160],
            ['label' => 'GSTIN', 'align' => 'left', 'width' => 115],
        ];
        if ($includeHsn) {
            $columns[] = ['label' => 'HSN / SAC', 'align' => 'left', 'width' => 95];
        }
        array_push(
            $columns,
            ['label' => 'Taxable', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Total Tax', 'align' => 'right', 'type' => 'number', 'width' => 85],
            ['label' => 'Grand Total', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Paid', 'align' => 'right', 'type' => 'number', 'width' => 85],
            ['label' => 'Balance Due', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Status', 'align' => 'center', 'width' => 80]
        );
        $base['columns'] = $columns;
        $base['rows'] = $rows;
        $totals = ['', 'TOTAL', '', count($rows) . ' Invoices', ''];
        if ($includeHsn) {
            $totals[] = '';
        }
        array_push($totals, self::n($sTx), self::n($sTax), self::n($sGt), self::n($sPd), self::n($sDue), '');
        $base['totals'] = $totals;
        return $base;
    }

    private static function customerSales(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "i.company_id = ? AND i.deleted_at IS NULL AND i.status != 'CANCELLED' AND i.invoice_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND i.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND COALESCE(c.name, i.customer_name) LIKE ?"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT COALESCE(c.name, i.customer_name, 'Direct Client') AS customer_name,
                    COALESCE(NULLIF(c.gstin, ''), 'URP') AS gstin,
                    COUNT(*) AS inv_cnt,
                    COALESCE(SUM(i.sub_total), 0) AS taxable,
                    COALESCE(SUM(i.cgst_amount + i.sgst_amount + i.igst_amount), 0) AS tax,
                    COALESCE(SUM(i.grand_total), 0) AS grand_total,
                    COALESCE(SUM(COALESCE(i.amount_paid, 0)), 0) AS paid,
                    COALESCE(SUM(GREATEST(0, i.grand_total - COALESCE(i.amount_paid, 0))), 0) AS outstanding
             FROM invoices i LEFT JOIN customers c ON i.customer_id = c.id
             WHERE {$w} GROUP BY customer_name, gstin ORDER BY grand_total DESC",
            $p
        );

        $rows = []; $sTx = 0.0; $sTax = 0.0; $sGt = 0.0; $sPd = 0.0; $sOut = 0.0;
        foreach ($list as $idx => $r) {
            $sTx += (float)$r['taxable']; $sTax += (float)$r['tax']; $sGt += (float)$r['grand_total']; $sPd += (float)$r['paid']; $sOut += (float)$r['outstanding'];
            $rows[] = [$idx + 1, $r['customer_name'], $r['gstin'], (int)$r['inv_cnt'], self::n((float)$r['taxable']), self::n((float)$r['tax']), self::n((float)$r['grand_total']), self::n((float)$r['paid']), self::n((float)$r['outstanding'])];
        }

        $base['title'] = 'Customer-wise Sales Summary';
        $base['subtitle'] = 'Party-level turnover, GST contribution, collections & receivable balances';
        $base['filename'] = 'Customer_Wise_Sales';
        $base['summary'] = [
            ['label' => 'Customers', 'value' => (string)count($rows)],
            ['label' => 'Total Taxable', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'Total GST', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
            ['label' => 'Total Billed', 'value' => '₹ ' . self::n($sGt), 'raw' => $sGt],
            ['label' => 'Outstanding', 'value' => '₹ ' . self::n($sOut), 'raw' => $sOut],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Customer Name', 'align' => 'left', 'width' => 190],
            ['label' => 'GSTIN', 'align' => 'left', 'width' => 120],
            ['label' => 'Invoices', 'align' => 'right', 'type' => 'number', 'width' => 65],
            ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Total Tax', 'align' => 'right', 'type' => 'number', 'width' => 90],
            ['label' => 'Total Sales', 'align' => 'right', 'type' => 'number', 'width' => 105],
            ['label' => 'Received', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Receivable', 'align' => 'right', 'type' => 'number', 'width' => 100],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', '', self::n($sTx), self::n($sTax), self::n($sGt), self::n($sPd), self::n($sOut)];
        return $base;
    }

    private static function creditNotes(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "cn.company_id = ? AND cn.credit_note_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND cn.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (cn.credit_note_number LIKE ? OR c.name LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT cn.credit_note_number, cn.credit_note_date, COALESCE(c.name, 'Customer') AS customer_name,
                    COALESCE(cn.original_invoice_number, '-') AS orig_inv, cn.sub_total, cn.total_tax, cn.amount, cn.status
             FROM credit_notes cn LEFT JOIN customers c ON cn.customer_id = c.id
             WHERE {$w} ORDER BY cn.credit_note_date DESC, cn.id DESC",
            $p
        );
        $rows = []; $sTx = 0.0; $sTax = 0.0; $sAmt = 0.0;
        foreach ($list as $idx => $r) {
            $st = strtoupper((string)$r['status']);
            if ($st !== 'CANCELLED' && $st !== 'DRAFT') {
                $sTx += (float)$r['sub_total']; $sTax += (float)$r['total_tax']; $sAmt += (float)$r['amount'];
            }
            $rows[] = [$idx + 1, $r['credit_note_number'], CaReportExportService::formatDate($r['credit_note_date']), $r['customer_name'], $r['orig_inv'], self::n((float)$r['sub_total']), self::n((float)$r['total_tax']), self::n((float)$r['amount']), $st];
        }
        $base['title'] = 'Credit Note Register';
        $base['subtitle'] = 'Sales returns & credit adjustments with GST tax reversals';
        $base['filename'] = 'Credit_Note_Register';
        $base['summary'] = [
            ['label' => 'Credit Notes', 'value' => (string)count($rows)],
            ['label' => 'Taxable Reversal', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'GST Reversal', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
            ['label' => 'Total Credit Value', 'value' => '₹ ' . self::n($sAmt), 'raw' => $sAmt],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Credit Note No', 'align' => 'left', 'width' => 120],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Customer', 'align' => 'left', 'width' => 170],
            ['label' => 'Original Invoice', 'align' => 'left', 'width' => 115],
            ['label' => 'Taxable', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Tax Reversal', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Total Amount', 'align' => 'right', 'type' => 'number', 'width' => 105],
            ['label' => 'Status', 'align' => 'center', 'width' => 85],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', count($rows) . ' Notes', '', self::n($sTx), self::n($sTax), self::n($sAmt), ''];
        return $base;
    }

    private static function challans(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "dc.company_id = ? AND dc.challan_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND dc.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (dc.challan_number LIKE ? OR c.name LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT dc.challan_number, dc.challan_date, COALESCE(c.name, 'Customer') AS customer_name,
                    COALESCE(dc.invoice_number, '-') AS invoice_number, COALESCE(dc.transport_details, '-') AS transport, dc.status
             FROM delivery_challans dc LEFT JOIN customers c ON dc.customer_id = c.id
             WHERE {$w} ORDER BY dc.challan_date DESC, dc.id DESC",
            $p
        );
        $rows = [];
        foreach ($list as $idx => $r) {
            $rows[] = [$idx + 1, $r['challan_number'], CaReportExportService::formatDate($r['challan_date']), $r['customer_name'], $r['invoice_number'], $r['transport'], strtoupper((string)$r['status'])];
        }
        $base['title'] = 'Delivery Challan Register';
        $base['subtitle'] = 'Material dispatch & delivery challan tracking register';
        $base['filename'] = 'Delivery_Challan_Register';
        $base['summary'] = [['label' => 'Total Challans', 'value' => (string)count($rows)]];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 45],
            ['label' => 'Challan No', 'align' => 'left', 'width' => 125],
            ['label' => 'Date', 'align' => 'left', 'width' => 90],
            ['label' => 'Customer', 'align' => 'left', 'width' => 200],
            ['label' => 'Linked Invoice', 'align' => 'left', 'width' => 125],
            ['label' => 'Transport Details', 'align' => 'left', 'width' => 180],
            ['label' => 'Status', 'align' => 'center', 'width' => 95],
        ];
        $base['rows'] = $rows;
        return $base;
    }

    private static function purchaseRegister(array $base, int $cid, int $bid, string $from, string $to, string $q, bool $includeHsn = true): array
    {
        $w = "p.company_id = ? AND p.deleted_at IS NULL AND p.purchase_date BETWEEN ? AND ?";
        $params = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND p.branch_id = ?"; $params[] = $bid; }
        if ($q !== '') { $w .= " AND (p.purchase_number LIKE ? OR COALESCE(s.name, p.supplier_name) LIKE ?)"; $params[] = "%{$q}%"; $params[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT p.purchase_number, COALESCE(p.vendor_invoice_number, '-') AS vendor_inv, p.purchase_date,
                    COALESCE(s.name, p.supplier_name, 'Supplier') AS supplier_name,
                    COALESCE(NULLIF(s.gstin, ''), NULLIF(p.supplier_gstin, ''), 'URP') AS gstin,
                    COALESCE((SELECT GROUP_CONCAT(DISTINCT NULLIF(TRIM(pi.hsn_sac), '') ORDER BY pi.id SEPARATOR ', ') FROM purchase_items pi WHERE pi.purchase_id = p.id), '-') AS hsn_codes,
                    p.sub_total, p.cgst_amount, p.sgst_amount, p.igst_amount, p.grand_total,
                    p.amount_paid, p.amount_due, p.payment_status
             FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id
             WHERE {$w} ORDER BY p.purchase_date DESC, p.id DESC",
            $params
        );
        $rows = []; $sTx = 0.0; $sTax = 0.0; $sGt = 0.0; $sDue = 0.0;
        foreach ($list as $idx => $r) {
            $tax = (float)$r['cgst_amount'] + (float)$r['sgst_amount'] + (float)$r['igst_amount'];
            $sTx += (float)$r['sub_total']; $sTax += $tax; $sGt += (float)$r['grand_total']; $sDue += (float)$r['amount_due'];
            $row = [$idx + 1, $r['purchase_number'], $r['vendor_inv'], CaReportExportService::formatDate($r['purchase_date']), $r['supplier_name'], $r['gstin']];
            if ($includeHsn) {
                $row[] = $r['hsn_codes'] !== '' ? $r['hsn_codes'] : '-';
            }
            array_push($row, self::n((float)$r['sub_total']), self::n($tax), self::n((float)$r['grand_total']), self::n((float)$r['amount_due']), strtoupper((string)$r['payment_status']));
            $rows[] = $row;
        }
        $base['title'] = 'Purchase Bill & Tax Register';
        $base['subtitle'] = 'Vendor purchase bills, input GST credit & payable balances';
        $base['filename'] = 'Purchase_Bill_Register';
        $base['summary'] = [
            ['label' => 'Purchase Bills', 'value' => (string)count($rows)],
            ['label' => 'Taxable Value', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'Input GST (ITC)', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
            ['label' => 'Grand Total', 'value' => '₹ ' . self::n($sGt), 'raw' => $sGt],
            ['label' => 'Payable Due', 'value' => '₹ ' . self::n($sDue), 'raw' => $sDue],
        ];
        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 38],
            ['label' => 'Bill No', 'align' => 'left', 'width' => 100],
            ['label' => 'Vendor Inv', 'align' => 'left', 'width' => 95],
            ['label' => 'Date', 'align' => 'left', 'width' => 80],
            ['label' => 'Supplier Name', 'align' => 'left', 'width' => $includeHsn ? 130 : 150],
            ['label' => 'GSTIN', 'align' => 'left', 'width' => 110],
        ];
        if ($includeHsn) {
            $columns[] = ['label' => 'HSN / SAC', 'align' => 'left', 'width' => 90];
        }
        array_push(
            $columns,
            ['label' => 'Taxable', 'align' => 'right', 'type' => 'number', 'width' => 90],
            ['label' => 'Input Tax', 'align' => 'right', 'type' => 'number', 'width' => 85],
            ['label' => 'Grand Total', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Amount Due', 'align' => 'right', 'type' => 'number', 'width' => 90],
            ['label' => 'Status', 'align' => 'center', 'width' => 80]
        );
        $base['columns'] = $columns;
        $base['rows'] = $rows;
        $totals = ['', 'TOTAL', '', '', count($rows) . ' Bills', ''];
        if ($includeHsn) {
            $totals[] = '';
        }
        array_push($totals, self::n($sTx), self::n($sTax), self::n($sGt), self::n($sDue), '');
        $base['totals'] = $totals;
        return $base;
    }

    private static function supplierPurchases(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "p.company_id = ? AND p.deleted_at IS NULL AND p.purchase_date BETWEEN ? AND ?";
        $params = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND p.branch_id = ?"; $params[] = $bid; }
        if ($q !== '') { $w .= " AND COALESCE(s.name, p.supplier_name) LIKE ?"; $params[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT COALESCE(s.name, p.supplier_name, 'Supplier') AS supplier_name,
                    COALESCE(NULLIF(s.gstin, ''), 'URP') AS gstin,
                    COUNT(*) AS bill_cnt,
                    COALESCE(SUM(p.sub_total), 0) AS taxable,
                    COALESCE(SUM(p.cgst_amount + p.sgst_amount + p.igst_amount), 0) AS tax,
                    COALESCE(SUM(p.grand_total), 0) AS grand_total,
                    COALESCE(SUM(p.amount_paid), 0) AS paid,
                    COALESCE(SUM(p.amount_due), 0) AS due
             FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id
             WHERE {$w} GROUP BY supplier_name, gstin ORDER BY grand_total DESC",
            $params
        );
        $rows = []; $sTx = 0.0; $sTax = 0.0; $sGt = 0.0; $sPd = 0.0; $sDue = 0.0;
        foreach ($list as $idx => $r) {
            $sTx += (float)$r['taxable']; $sTax += (float)$r['tax']; $sGt += (float)$r['grand_total']; $sPd += (float)$r['paid']; $sDue += (float)$r['due'];
            $rows[] = [$idx + 1, $r['supplier_name'], $r['gstin'], (int)$r['bill_cnt'], self::n((float)$r['taxable']), self::n((float)$r['tax']), self::n((float)$r['grand_total']), self::n((float)$r['paid']), self::n((float)$r['due'])];
        }
        $base['title'] = 'Supplier-wise Purchase Summary';
        $base['subtitle'] = 'Vendor-wise procurement turnover, ITC & outstanding payables';
        $base['filename'] = 'Supplier_Wise_Purchases';
        $base['summary'] = [
            ['label' => 'Suppliers', 'value' => (string)count($rows)],
            ['label' => 'Taxable Value', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'Input Tax', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
            ['label' => 'Total Purchases', 'value' => '₹ ' . self::n($sGt), 'raw' => $sGt],
            ['label' => 'Payable Due', 'value' => '₹ ' . self::n($sDue), 'raw' => $sDue],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Supplier Name', 'align' => 'left', 'width' => 190],
            ['label' => 'GSTIN', 'align' => 'left', 'width' => 120],
            ['label' => 'Bills', 'align' => 'right', 'type' => 'number', 'width' => 60],
            ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Input Tax', 'align' => 'right', 'type' => 'number', 'width' => 90],
            ['label' => 'Total Purchases', 'align' => 'right', 'type' => 'number', 'width' => 105],
            ['label' => 'Paid', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Payable Due', 'align' => 'right', 'type' => 'number', 'width' => 100],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', '', self::n($sTx), self::n($sTax), self::n($sGt), self::n($sPd), self::n($sDue)];
        return $base;
    }

    private static function debitNotes(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "dn.company_id = ? AND dn.debit_note_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND dn.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (dn.debit_note_number LIKE ? OR s.name LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT dn.debit_note_number, dn.debit_note_date, COALESCE(s.name, 'Supplier') AS supplier_name,
                    COALESCE(dn.original_purchase_number, '-') AS orig_bill, dn.sub_total, dn.total_tax, dn.amount, dn.status
             FROM debit_notes dn LEFT JOIN suppliers s ON dn.supplier_id = s.id
             WHERE {$w} ORDER BY dn.debit_note_date DESC, dn.id DESC",
            $p
        );
        $rows = []; $sTx = 0.0; $sTax = 0.0; $sAmt = 0.0;
        foreach ($list as $idx => $r) {
            $st = strtoupper((string)$r['status']);
            if ($st !== 'CANCELLED' && $st !== 'DRAFT') {
                $sTx += (float)$r['sub_total']; $sTax += (float)$r['total_tax']; $sAmt += (float)$r['amount'];
            }
            $rows[] = [$idx + 1, $r['debit_note_number'], CaReportExportService::formatDate($r['debit_note_date']), $r['supplier_name'], $r['orig_bill'], self::n((float)$r['sub_total']), self::n((float)$r['total_tax']), self::n((float)$r['amount']), $st];
        }
        $base['title'] = 'Debit Note Register';
        $base['subtitle'] = 'Purchase returns & vendor debit notes with ITC reversals';
        $base['filename'] = 'Debit_Note_Register';
        $base['summary'] = [
            ['label' => 'Debit Notes', 'value' => (string)count($rows)],
            ['label' => 'Taxable Value', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'ITC Reversal', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
            ['label' => 'Total Debit Value', 'value' => '₹ ' . self::n($sAmt), 'raw' => $sAmt],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Debit Note No', 'align' => 'left', 'width' => 120],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Supplier', 'align' => 'left', 'width' => 170],
            ['label' => 'Original Bill', 'align' => 'left', 'width' => 115],
            ['label' => 'Taxable', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Tax Reversal', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Total Amount', 'align' => 'right', 'type' => 'number', 'width' => 105],
            ['label' => 'Status', 'align' => 'center', 'width' => 85],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', count($rows) . ' Notes', '', self::n($sTx), self::n($sTax), self::n($sAmt), ''];
        return $base;
    }

    private static function outstandingPayables(array $base, int $cid, int $bid, string $q): array
    {
        $w = "p.company_id = ? AND p.deleted_at IS NULL AND p.amount_due > 0.01";
        $p = [$cid];
        if ($bid > 0) { $w .= " AND p.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (p.purchase_number LIKE ? OR COALESCE(s.name, p.supplier_name) LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT p.purchase_number, p.purchase_date, p.due_date, COALESCE(s.name, p.supplier_name, 'Supplier') AS supplier_name,
                    p.grand_total, p.amount_paid, p.amount_due, DATEDIFF(CURDATE(), COALESCE(p.due_date, p.purchase_date)) AS overdue_days
             FROM purchases p LEFT JOIN suppliers s ON p.supplier_id = s.id
             WHERE {$w} ORDER BY overdue_days DESC, p.amount_due DESC",
            $p
        );
        $rows = []; $sGt = 0.0; $sPd = 0.0; $sDue = 0.0;
        foreach ($list as $idx => $r) {
            $sGt += (float)$r['grand_total']; $sPd += (float)$r['amount_paid']; $sDue += (float)$r['amount_due'];
            $days = (int)($r['overdue_days'] ?? 0);
            $bucket = $days <= 0 ? 'Current' : ($days <= 30 ? '1-30 Days' : ($days <= 60 ? '31-60 Days' : ($days <= 90 ? '61-90 Days' : '90+ Days')));
            $rows[] = [$idx + 1, $r['purchase_number'], CaReportExportService::formatDate($r['purchase_date']), CaReportExportService::formatDate($r['due_date']), $r['supplier_name'], self::n((float)$r['grand_total']), self::n((float)$r['amount_paid']), self::n((float)$r['amount_due']), $bucket];
        }
        $base['title'] = 'Outstanding Payables & Aging';
        $base['subtitle'] = 'Unpaid & partially paid vendor bills with aging buckets';
        $base['filename'] = 'Outstanding_Payables_Aging';
        $base['period'] = 'As of ' . date('d-m-Y');
        $base['summary'] = [
            ['label' => 'Pending Bills', 'value' => (string)count($rows)],
            ['label' => 'Total Billed', 'value' => '₹ ' . self::n($sGt), 'raw' => $sGt],
            ['label' => 'Total Paid', 'value' => '₹ ' . self::n($sPd), 'raw' => $sPd],
            ['label' => 'Total Payable', 'value' => '₹ ' . self::n($sDue), 'raw' => $sDue],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Bill No', 'align' => 'left', 'width' => 110],
            ['label' => 'Bill Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Due Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Supplier Name', 'align' => 'left', 'width' => 180],
            ['label' => 'Bill Total', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Paid', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Balance Due', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Aging Bucket', 'align' => 'center', 'width' => 90],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', '', count($rows) . ' Bills', self::n($sGt), self::n($sPd), self::n($sDue), ''];
        return $base;
    }

    private static function journalRegister(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "je.company_id = ? AND je.deleted_at IS NULL AND je.entry_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND je.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (je.entry_number LIKE ? OR je.narration LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT je.entry_number, je.entry_date, je.reference_type, je.narration,
                    je.total_debit, je.total_credit, je.status
             FROM journal_entries je
             WHERE {$w} ORDER BY je.entry_date DESC, je.id DESC",
            $p
        );
        $rows = []; $sDr = 0.0; $sCr = 0.0;
        foreach ($list as $idx => $r) {
            $sDr += (float)$r['total_debit']; $sCr += (float)$r['total_credit'];
            $rows[] = [$idx + 1, $r['entry_number'], CaReportExportService::formatDate($r['entry_date']), (string)($r['reference_type'] ?? 'MANUAL'), (string)($r['narration'] ?? '-'), self::n((float)$r['total_debit']), self::n((float)$r['total_credit']), strtoupper((string)($r['status'] ?? 'POSTED'))];
        }
        $base['title'] = 'Journal Entry Register';
        $base['subtitle'] = 'Chronological double-entry journal vouchers with debit & credit totals';
        $base['filename'] = 'Journal_Entry_Register';
        $base['summary'] = [
            ['label' => 'Vouchers', 'value' => (string)count($rows)],
            ['label' => 'Total Debits', 'value' => '₹ ' . self::n($sDr), 'raw' => $sDr],
            ['label' => 'Total Credits', 'value' => '₹ ' . self::n($sCr), 'raw' => $sCr],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Voucher No', 'align' => 'left', 'width' => 115],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Type', 'align' => 'left', 'width' => 95],
            ['label' => 'Narration', 'align' => 'left', 'width' => 240],
            ['label' => 'Debit (INR)', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Credit (INR)', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Status', 'align' => 'center', 'width' => 80],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', '', count($rows) . ' Vouchers', self::n($sDr), self::n($sCr), ''];
        return $base;
    }

    private static function expenseSummary(array $base, int $cid, int $bid, string $from, string $to, string $q): array
    {
        $w = "company_id = ? AND expense_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (expense_number LIKE ? OR category LIKE ? OR payee LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select("SELECT expense_number, expense_date, category, COALESCE(payee, '-') AS payee, payment_mode, amount, tax_amount FROM expenses WHERE {$w} ORDER BY expense_date DESC, id DESC", $p);
        $rows = []; $sAmt = 0.0; $sTax = 0.0;
        foreach ($list as $idx => $r) {
            $sAmt += (float)$r['amount']; $sTax += (float)$r['tax_amount'];
            $rows[] = [$idx + 1, $r['expense_number'], CaReportExportService::formatDate($r['expense_date']), $r['category'], $r['payee'], $r['payment_mode'], self::n((float)$r['amount']), self::n((float)$r['tax_amount'])];
        }
        $base['title'] = 'Operating Expense Summary';
        $base['subtitle'] = 'Category-wise operating & administrative expenditure register';
        $base['filename'] = 'Operating_Expense_Summary';
        $base['summary'] = [
            ['label' => 'Expense Entries', 'value' => (string)count($rows)],
            ['label' => 'Total Expense', 'value' => '₹ ' . self::n($sAmt), 'raw' => $sAmt],
            ['label' => 'GST / Tax', 'value' => '₹ ' . self::n($sTax), 'raw' => $sTax],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Voucher No', 'align' => 'left', 'width' => 115],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Category', 'align' => 'left', 'width' => 150],
            ['label' => 'Payee / Vendor', 'align' => 'left', 'width' => 160],
            ['label' => 'Mode', 'align' => 'left', 'width' => 100],
            ['label' => 'Amount', 'align' => 'right', 'type' => 'number', 'width' => 105],
            ['label' => 'Tax', 'align' => 'right', 'type' => 'number', 'width' => 85],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', count($rows) . ' Entries', '', '', self::n($sAmt), self::n($sTax)];
        return $base;
    }

    private static function dayBook(array $base, int $cid, int $bid, string $from, string $to): array
    {
        $bClause = $bid > 0 ? " AND branch_id = " . $bid : "";
        $list = Database::select(
            "SELECT 'SALES INVOICE' AS doc_type, invoice_number AS doc_no, invoice_date AS doc_date, COALESCE(customer_name, 'Customer') AS party, grand_total AS debit_amt, 0.00 AS credit_amt FROM invoices WHERE company_id = ? AND deleted_at IS NULL AND status != 'CANCELLED' AND invoice_date BETWEEN ? AND ? {$bClause}
             UNION ALL
             SELECT 'PURCHASE BILL' AS doc_type, purchase_number AS doc_no, purchase_date AS doc_date, COALESCE(supplier_name, 'Supplier') AS party, 0.00 AS debit_amt, grand_total AS credit_amt FROM purchases WHERE company_id = ? AND deleted_at IS NULL AND purchase_date BETWEEN ? AND ? {$bClause}
             UNION ALL
             SELECT 'EXPENSE' AS doc_type, expense_number AS doc_no, expense_date AS doc_date, COALESCE(payee, category) AS party, 0.00 AS debit_amt, amount AS credit_amt FROM expenses WHERE company_id = ? AND expense_date BETWEEN ? AND ? {$bClause}
             ORDER BY doc_date DESC, doc_no DESC",
            [$cid, $from, $to, $cid, $from, $to, $cid, $from, $to]
        );
        $rows = []; $sDr = 0.0; $sCr = 0.0;
        foreach ($list as $idx => $r) {
            $sDr += (float)$r['debit_amt']; $sCr += (float)$r['credit_amt'];
            $rows[] = [$idx + 1, CaReportExportService::formatDate($r['doc_date']), $r['doc_type'], $r['doc_no'], $r['party'], self::n((float)$r['debit_amt']), self::n((float)$r['credit_amt'])];
        }
        $base['title'] = 'Day Book (Daily Transactions)';
        $base['subtitle'] = 'Chronological register of Sales Invoices, Purchase Bills & Expenses';
        $base['filename'] = 'Day_Book';
        $base['summary'] = [
            ['label' => 'Transactions', 'value' => (string)count($rows)],
            ['label' => 'Inflow / Sales', 'value' => '₹ ' . self::n($sDr), 'raw' => $sDr],
            ['label' => 'Outflow / Purchases & Exp', 'value' => '₹ ' . self::n($sCr), 'raw' => $sCr],
        ];
        $base['columns'] = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Voucher Type', 'align' => 'left', 'width' => 115],
            ['label' => 'Document No', 'align' => 'left', 'width' => 120],
            ['label' => 'Party / Account', 'align' => 'left', 'width' => 210],
            ['label' => 'Inflow / Sales', 'align' => 'right', 'type' => 'number', 'width' => 110],
            ['label' => 'Outflow / Cost', 'align' => 'right', 'type' => 'number', 'width' => 110],
        ];
        $base['rows'] = $rows;
        $base['totals'] = ['', 'TOTAL', '', count($rows) . ' Entries', '', self::n($sDr), self::n($sCr)];
        return $base;
    }

    private static function stockSummary(array $base, int $cid, string $q, bool $lowOnly, bool $includeHsn = true): array
    {
        $w = "p.company_id = ? AND p.deleted_at IS NULL";
        $p = [$cid];
        if ($lowOnly) { $w .= " AND p.current_stock <= p.min_stock_alert"; }
        if ($q !== '') { $w .= " AND (p.name LIKE ? OR p.sku LIKE ? OR COALESCE(c.name, '') LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT p.sku, p.name, COALESCE(c.name, 'General') AS category_name, COALESCE(NULLIF(TRIM(p.hsn_sac), ''), '-') AS hsn,
                    p.unit, p.current_stock, p.min_stock_alert, p.purchase_price, p.sales_price
             FROM products p LEFT JOIN categories c ON p.category_id = c.id
             WHERE {$w} ORDER BY p.name ASC",
            $p
        );
        $rows = []; $sQty = 0.0; $sVal = 0.0;
        foreach ($list as $idx => $r) {
            $qty = (float)$r['current_stock'];
            $cost = (float)$r['purchase_price'];
            $val = $qty * $cost;
            $sQty += $qty; $sVal += $val;
            $row = [$idx + 1, $r['sku'], $r['name'], $r['category_name']];
            if ($includeHsn) {
                $row[] = $r['hsn'];
            }
            $row[] = $r['unit'];
            $row[] = number_format($qty, 2, '.', '');
            $row[] = number_format((float)$r['min_stock_alert'], 2, '.', '');
            $row[] = self::n($cost);
            $row[] = self::n((float)$r['sales_price']);
            $row[] = self::n($val);
            $rows[] = $row;
        }
        $base['title'] = $lowOnly ? 'Low Stock & Reorder Alert Report' : 'Stock Summary & Closing Stock Valuation';
        $base['subtitle'] = $lowOnly ? 'Items at or below minimum stock alert threshold' : 'Item-wise closing quantity and inventory valuation at purchase cost';
        $base['filename'] = $lowOnly ? 'Low_Stock_Report' : 'Stock_Summary_Valuation';
        $base['period'] = 'As of ' . date('d-m-Y');
        $base['summary'] = [
            ['label' => 'Total SKUs', 'value' => (string)count($rows)],
            ['label' => 'Total Units', 'value' => number_format($sQty, 2), 'raw' => $sQty],
            ['label' => 'Closing Stock Value', 'value' => '₹ ' . self::n($sVal), 'raw' => $sVal],
        ];
        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 38],
            ['label' => 'SKU', 'align' => 'left', 'width' => 85],
            ['label' => 'Item Name', 'align' => 'left', 'width' => $includeHsn ? 170 : 240],
            ['label' => 'Category', 'align' => 'left', 'width' => 100],
        ];
        if ($includeHsn) {
            $columns[] = ['label' => 'HSN / SAC', 'align' => 'left', 'width' => 70];
        }
        $columns[] = ['label' => 'Unit', 'align' => 'center', 'width' => 55];
        $columns[] = ['label' => 'Stock Qty', 'align' => 'right', 'type' => 'number', 'width' => 80];
        $columns[] = ['label' => 'Min Alert', 'align' => 'right', 'type' => 'number', 'width' => 75];
        $columns[] = ['label' => 'Cost Rate', 'align' => 'right', 'type' => 'number', 'width' => 85];
        $columns[] = ['label' => 'Sale Rate', 'align' => 'right', 'type' => 'number', 'width' => 85];
        $columns[] = ['label' => 'Stock Value', 'align' => 'right', 'type' => 'number', 'width' => 105];
        $base['columns'] = $columns;
        $base['rows'] = $rows;
        $totals = ['', 'TOTAL', count($rows) . ' Items', ''];
        if ($includeHsn) {
            $totals[] = '';
        }
        array_push($totals, '', number_format($sQty, 2, '.', ''), '', '', '', self::n($sVal));
        $base['totals'] = $totals;
        return $base;
    }

    private static function stockMovement(array $base, int $cid, int $bid, string $from, string $to, string $q, bool $includeHsn = true): array
    {
        $w = "sm.company_id = ? AND sm.movement_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND sm.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND (p.name LIKE ? OR COALESCE(sm.reference_number, '') LIKE ?)"; $p[] = "%{$q}%"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT sm.movement_date, p.name AS product_name, COALESCE(NULLIF(TRIM(p.hsn_sac), ''), '-') AS hsn,
                    sm.movement_type, sm.direction, sm.quantity, sm.balance_after, COALESCE(sm.reference_number, '-') AS ref_no, sm.total_cost
             FROM stock_movements sm LEFT JOIN products p ON sm.product_id = p.id
             WHERE {$w} ORDER BY sm.movement_date DESC, sm.id DESC",
            $p
        );
        $rows = []; $sCost = 0.0;
        foreach ($list as $idx => $r) {
            $sCost += (float)$r['total_cost'];
            $row = [$idx + 1, CaReportExportService::formatDate($r['movement_date']), (string)$r['product_name']];
            if ($includeHsn) {
                $row[] = $r['hsn'];
            }
            array_push($row, $r['movement_type'], $r['direction'], number_format((float)$r['quantity'], 2, '.', ''), number_format((float)$r['balance_after'], 2, '.', ''), $r['ref_no'], self::n((float)$r['total_cost']));
            $rows[] = $row;
        }
        $base['title'] = 'Stock Movement Register';
        $base['subtitle'] = 'Inward, outward, adjustment & transfer inventory ledger';
        $base['filename'] = 'Stock_Movement_Register';
        $base['summary'] = [
            ['label' => 'Movements', 'value' => (string)count($rows)],
            ['label' => 'Total Cost Value', 'value' => '₹ ' . self::n($sCost), 'raw' => $sCost],
        ];
        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Date', 'align' => 'left', 'width' => 85],
            ['label' => 'Item Name', 'align' => 'left', 'width' => $includeHsn ? 160 : 245],
        ];
        if ($includeHsn) {
            $columns[] = ['label' => 'HSN / SAC', 'align' => 'left', 'width' => 85];
        }
        array_push(
            $columns,
            ['label' => 'Movement Type', 'align' => 'left', 'width' => 120],
            ['label' => 'Dir', 'align' => 'center', 'width' => 55],
            ['label' => 'Qty', 'align' => 'right', 'type' => 'number', 'width' => 80],
            ['label' => 'Balance After', 'align' => 'right', 'type' => 'number', 'width' => 90],
            ['label' => 'Reference', 'align' => 'left', 'width' => 110],
            ['label' => 'Cost Value', 'align' => 'right', 'type' => 'number', 'width' => 95]
        );
        $base['columns'] = $columns;
        $base['rows'] = $rows;
        $totals = ['', 'TOTAL', count($rows) . ' Movements'];
        if ($includeHsn) {
            $totals[] = '';
        }
        array_push($totals, '', '', '', '', '', self::n($sCost));
        $base['totals'] = $totals;
        return $base;
    }

    private static function itemSales(array $base, int $cid, int $bid, string $from, string $to, string $q, bool $includeHsn = true): array
    {
        $w = "i.company_id = ? AND i.deleted_at IS NULL AND i.status != 'CANCELLED' AND i.invoice_date BETWEEN ? AND ?";
        $p = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND i.branch_id = ?"; $p[] = $bid; }
        if ($q !== '') { $w .= " AND ii.item_name LIKE ?"; $p[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT ii.item_name, COALESCE(NULLIF(TRIM(ii.hsn_sac), ''), '-') AS hsn,
                    COALESCE(SUM(ii.quantity), 0) AS qty,
                    COALESCE(SUM(ii.taxable_value), 0) AS taxable,
                    COALESCE(SUM(ii.cgst_amount + ii.sgst_amount + ii.igst_amount), 0) AS tax,
                    COALESCE(SUM(ii.total_amount), 0) AS total
             FROM invoice_items ii INNER JOIN invoices i ON ii.invoice_id = i.id
             WHERE {$w} GROUP BY ii.item_name, hsn ORDER BY total DESC",
            $p
        );
        $rows = []; $sQty = 0.0; $sTx = 0.0; $sTax = 0.0; $sTot = 0.0;
        foreach ($list as $idx => $r) {
            $sQty += (float)$r['qty']; $sTx += (float)$r['taxable']; $sTax += (float)$r['tax']; $sTot += (float)$r['total'];
            $row = [$idx + 1, $r['item_name']];
            if ($includeHsn) {
                $row[] = $r['hsn'];
            }
            array_push($row, number_format((float)$r['qty'], 2, '.', ''), self::n((float)$r['taxable']), self::n((float)$r['tax']), self::n((float)$r['total']));
            $rows[] = $row;
        }
        $base['title'] = 'Item-wise Sales Report';
        $base['subtitle'] = 'Product-level outward sales quantities, taxable value & GST';
        $base['filename'] = 'Item_Wise_Sales';
        $base['summary'] = [
            ['label' => 'Items Sold', 'value' => (string)count($rows)],
            ['label' => 'Total Qty', 'value' => number_format($sQty, 2), 'raw' => $sQty],
            ['label' => 'Taxable Sales', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'Total Sales', 'value' => '₹ ' . self::n($sTot), 'raw' => $sTot],
        ];
        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Item Name', 'align' => 'left', 'width' => $includeHsn ? 230 : 325],
        ];
        if ($includeHsn) {
            $columns[] = ['label' => 'HSN / SAC', 'align' => 'left', 'width' => 95];
        }
        array_push(
            $columns,
            ['label' => 'Sold Qty', 'align' => 'right', 'type' => 'number', 'width' => 90],
            ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 115],
            ['label' => 'GST', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Total Value', 'align' => 'right', 'type' => 'number', 'width' => 115]
        );
        $base['columns'] = $columns;
        $base['rows'] = $rows;
        $totals = ['', 'TOTAL'];
        if ($includeHsn) {
            $totals[] = '';
        }
        array_push($totals, number_format($sQty, 2, '.', ''), self::n($sTx), self::n($sTax), self::n($sTot));
        $base['totals'] = $totals;
        return $base;
    }

    private static function itemPurchase(array $base, int $cid, int $bid, string $from, string $to, string $q, bool $includeHsn = true): array
    {
        $w = "p.company_id = ? AND p.deleted_at IS NULL AND p.purchase_date BETWEEN ? AND ?";
        $params = [$cid, $from, $to];
        if ($bid > 0) { $w .= " AND p.branch_id = ?"; $params[] = $bid; }
        if ($q !== '') { $w .= " AND pi.item_name LIKE ?"; $params[] = "%{$q}%"; }

        $list = Database::select(
            "SELECT pi.item_name, COALESCE(NULLIF(TRIM(pi.hsn_sac), ''), '-') AS hsn,
                    COALESCE(SUM(pi.quantity), 0) AS qty,
                    COALESCE(SUM(pi.taxable_value), 0) AS taxable,
                    COALESCE(SUM(pi.tax_amount), 0) AS tax,
                    COALESCE(SUM(pi.total_amount), 0) AS total
             FROM purchase_items pi INNER JOIN purchases p ON pi.purchase_id = p.id
             WHERE {$w} GROUP BY pi.item_name, hsn ORDER BY total DESC",
            $params
        );
        $rows = []; $sQty = 0.0; $sTx = 0.0; $sTax = 0.0; $sTot = 0.0;
        foreach ($list as $idx => $r) {
            $sQty += (float)$r['qty']; $sTx += (float)$r['taxable']; $sTax += (float)$r['tax']; $sTot += (float)$r['total'];
            $row = [$idx + 1, $r['item_name']];
            if ($includeHsn) {
                $row[] = $r['hsn'];
            }
            array_push($row, number_format((float)$r['qty'], 2, '.', ''), self::n((float)$r['taxable']), self::n((float)$r['tax']), self::n((float)$r['total']));
            $rows[] = $row;
        }
        $base['title'] = 'Item-wise Purchase Report';
        $base['subtitle'] = 'Product-level inward procurement quantities, taxable value & ITC';
        $base['filename'] = 'Item_Wise_Purchases';
        $base['summary'] = [
            ['label' => 'Items Purchased', 'value' => (string)count($rows)],
            ['label' => 'Total Qty', 'value' => number_format($sQty, 2), 'raw' => $sQty],
            ['label' => 'Taxable Cost', 'value' => '₹ ' . self::n($sTx), 'raw' => $sTx],
            ['label' => 'Total Purchase', 'value' => '₹ ' . self::n($sTot), 'raw' => $sTot],
        ];
        $columns = [
            ['label' => 'Sr.', 'align' => 'center', 'width' => 40],
            ['label' => 'Item Name', 'align' => 'left', 'width' => $includeHsn ? 230 : 325],
        ];
        if ($includeHsn) {
            $columns[] = ['label' => 'HSN / SAC', 'align' => 'left', 'width' => 95];
        }
        array_push(
            $columns,
            ['label' => 'Purchased Qty', 'align' => 'right', 'type' => 'number', 'width' => 95],
            ['label' => 'Taxable Value', 'align' => 'right', 'type' => 'number', 'width' => 115],
            ['label' => 'Input Tax', 'align' => 'right', 'type' => 'number', 'width' => 100],
            ['label' => 'Total Value', 'align' => 'right', 'type' => 'number', 'width' => 115]
        );
        $base['columns'] = $columns;
        $base['rows'] = $rows;
        $totals = ['', 'TOTAL'];
        if ($includeHsn) {
            $totals[] = '';
        }
        array_push($totals, number_format($sQty, 2, '.', ''), self::n($sTx), self::n($sTax), self::n($sTot));
        $base['totals'] = $totals;
        return $base;
    }

    private static function n(float $v): string
    {
        return number_format($v, 2, '.', ',');
    }
}
