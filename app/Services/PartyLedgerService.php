<?php

declare(strict_types=1);

namespace WTSBill\Services;

use WTSBill\Core\Database;
use PDO;

/**
 * PartyLedgerService
 *
 * Read-only accounting ledger service for:
 *  - Debtor Ledger (Customer-wise Receivable Ledger & All-Customer Summary)
 *  - Creditor Ledger (Supplier-wise Payable Ledger & All-Supplier Summary)
 *
 * Uses transactional records (invoices/purchases, credit/debit notes, payments &
 * payment_allocations) and party opening balances as the source of truth, and
 * provides reconciliation against General Ledger control accounts (100300 AR, 200100 AP).
 * Never creates or mutates journal entries.
 */
class PartyLedgerService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    /**
     * Get Debtor Ledger for a single customer or all customers combined, plus summary.
     */
    public function getDebtorLedger(int $companyId, array $filters): array
    {
        $customerId = (int)($filters['customer_id'] ?? 0);
        $branchId   = !empty($filters['branch_id']) ? (int)$filters['branch_id'] : null;
        $fromDate   = !empty($filters['from_date']) ? $filters['from_date'] : date('Y-m-01');
        $toDate     = !empty($filters['to_date']) ? $filters['to_date'] : date('Y-m-d');
        $search     = trim((string)($filters['search'] ?? ''));

        $customers = $this->getCustomers($companyId);
        $selectedCustomer = null;
        if ($customerId > 0) {
            foreach ($customers as $c) {
                if ((int)$c['id'] === $customerId) {
                    $selectedCustomer = $c;
                    break;
                }
            }
        }

        // Compute opening balance (Master Opening Balance + transactions before $fromDate)
        $openingBalance = $this->computeDebtorOpeningBalance($companyId, $customerId, $branchId, $fromDate);

        // Fetch period transactions [$fromDate, $toDate]
        $rawEntries = $this->fetchDebtorTransactions($companyId, $customerId, $branchId, $fromDate, $toDate);

        // Apply text search filter if provided (filtering rows while keeping opening balance intact, or recalculating running balance on visible rows)
        $entries = [];
        $running = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($rawEntries as $row) {
            $debit = (float)$row['debit'];
            $credit = (float)$row['credit'];
            $running += ($debit - $credit);
            $row['running_balance'] = round($running, 2);

            if ($search !== '') {
                $haystack = strtolower(
                    ($row['voucher_number'] ?? '') . ' ' .
                    ($row['transaction_type'] ?? '') . ' ' .
                    ($row['particulars'] ?? '') . ' ' .
                    ($row['party_name'] ?? '')
                );
                if (strpos($haystack, strtolower($search)) === false) {
                    continue;
                }
            }

            $totalDebit += $debit;
            $totalCredit += $credit;
            $entries[] = $row;
        }

        $closingBalance = $search === '' ? round($running, 2) : round($openingBalance + $totalDebit - $totalCredit, 2);
        $summary = $this->getDebtorSummary($companyId, $branchId, $fromDate, $toDate, $search);
        $glReconciliation = $this->getControlAccountBalance($companyId, $branchId, '100300', $toDate, 'ASSET');

        return [
            'customers'         => $customers,
            'selected_customer' => $selectedCustomer,
            'customer_id'       => $customerId,
            'from_date'         => $fromDate,
            'to_date'           => $toDate,
            'branch_id'         => $branchId,
            'search'            => $search,
            'opening_balance'   => round($openingBalance, 2),
            'total_debit'       => round($totalDebit, 2),
            'total_credit'      => round($totalCredit, 2),
            'closing_balance'   => $closingBalance,
            'entries'           => $entries,
            'summary'           => $summary,
            'gl_reconciliation' => $glReconciliation,
        ];
    }

    /**
     * All-Customer Summary for Debtor Ledger.
     */
    public function getDebtorSummary(int $companyId, ?int $branchId, string $fromDate, string $toDate, string $search = ''): array
    {
        $customers = $this->getCustomers($companyId);
        $rows = [];
        $totals = [
            'opening_balance' => 0.0,
            'total_debit'     => 0.0,
            'total_credit'    => 0.0,
            'closing_balance' => 0.0,
        ];

        foreach ($customers as $c) {
            $cid = (int)$c['id'];
            if ($search !== '') {
                $hay = strtolower(($c['name'] ?? '') . ' ' . ($c['company_name'] ?? '') . ' ' . ($c['gstin'] ?? ''));
                if (strpos($hay, strtolower($search)) === false) {
                    continue;
                }
            }

            $open = $this->computeDebtorOpeningBalance($companyId, $cid, $branchId, $fromDate);
            $txns = $this->fetchDebtorTransactions($companyId, $cid, $branchId, $fromDate, $toDate);

            $dr = 0.0;
            $cr = 0.0;
            foreach ($txns as $t) {
                $dr += (float)$t['debit'];
                $cr += (float)$t['credit'];
            }
            $close = round($open + $dr - $cr, 2);

            if (abs($open) < 0.005 && abs($dr) < 0.005 && abs($cr) < 0.005 && abs($close) < 0.005) {
                continue;
            }

            $rows[] = [
                'customer_id'     => $cid,
                'name'            => $c['name'],
                'company_name'    => $c['company_name'] ?? '',
                'gstin'           => $c['gstin'] ?? '',
                'phone'           => $c['phone'] ?? '',
                'opening_balance' => round($open, 2),
                'total_debit'     => round($dr, 2),
                'total_credit'    => round($cr, 2),
                'closing_balance' => $close,
            ];

            $totals['opening_balance'] += $open;
            $totals['total_debit']     += $dr;
            $totals['total_credit']    += $cr;
            $totals['closing_balance'] += $close;
        }

        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }

        return [
            'rows'   => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Get Creditor Ledger for a single supplier or all suppliers combined, plus summary.
     */
    public function getCreditorLedger(int $companyId, array $filters): array
    {
        $supplierId = (int)($filters['supplier_id'] ?? 0);
        $branchId   = !empty($filters['branch_id']) ? (int)$filters['branch_id'] : null;
        $fromDate   = !empty($filters['from_date']) ? $filters['from_date'] : date('Y-m-01');
        $toDate     = !empty($filters['to_date']) ? $filters['to_date'] : date('Y-m-d');
        $search     = trim((string)($filters['search'] ?? ''));

        $suppliers = $this->getSuppliers($companyId);
        $selectedSupplier = null;
        if ($supplierId > 0) {
            foreach ($suppliers as $s) {
                if ((int)$s['id'] === $supplierId) {
                    $selectedSupplier = $s;
                    break;
                }
            }
        }

        // Opening payable balance (Credit-nature: positive = payable to supplier)
        $openingBalance = $this->computeCreditorOpeningBalance($companyId, $supplierId, $branchId, $fromDate);

        $rawEntries = $this->fetchCreditorTransactions($companyId, $supplierId, $branchId, $fromDate, $toDate);

        $entries = [];
        $running = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($rawEntries as $row) {
            $debit = (float)$row['debit'];
            $credit = (float)$row['credit'];
            // Liability/Payable increases on Credit, decreases on Debit
            $running += ($credit - $debit);
            $row['running_balance'] = round($running, 2);

            if ($search !== '') {
                $haystack = strtolower(
                    ($row['voucher_number'] ?? '') . ' ' .
                    ($row['transaction_type'] ?? '') . ' ' .
                    ($row['particulars'] ?? '') . ' ' .
                    ($row['party_name'] ?? '')
                );
                if (strpos($haystack, strtolower($search)) === false) {
                    continue;
                }
            }

            $totalDebit += $debit;
            $totalCredit += $credit;
            $entries[] = $row;
        }

        $closingBalance = $search === '' ? round($running, 2) : round($openingBalance + $totalCredit - $totalDebit, 2);
        $summary = $this->getCreditorSummary($companyId, $branchId, $fromDate, $toDate, $search);
        $glReconciliation = $this->getControlAccountBalance($companyId, $branchId, '200100', $toDate, 'LIABILITY');

        return [
            'suppliers'         => $suppliers,
            'selected_supplier' => $selectedSupplier,
            'supplier_id'       => $supplierId,
            'from_date'         => $fromDate,
            'to_date'           => $toDate,
            'branch_id'         => $branchId,
            'search'            => $search,
            'opening_balance'   => round($openingBalance, 2),
            'total_debit'       => round($totalDebit, 2),
            'total_credit'      => round($totalCredit, 2),
            'closing_balance'   => $closingBalance,
            'entries'           => $entries,
            'summary'           => $summary,
            'gl_reconciliation' => $glReconciliation,
        ];
    }

    /**
     * All-Supplier Summary for Creditor Ledger.
     */
    public function getCreditorSummary(int $companyId, ?int $branchId, string $fromDate, string $toDate, string $search = ''): array
    {
        $suppliers = $this->getSuppliers($companyId);
        $rows = [];
        $totals = [
            'opening_balance' => 0.0,
            'total_debit'     => 0.0,
            'total_credit'    => 0.0,
            'closing_balance' => 0.0,
        ];

        foreach ($suppliers as $s) {
            $sid = (int)$s['id'];
            if ($search !== '') {
                $hay = strtolower(($s['name'] ?? '') . ' ' . ($s['company_name'] ?? '') . ' ' . ($s['gstin'] ?? ''));
                if (strpos($hay, strtolower($search)) === false) {
                    continue;
                }
            }

            $open = $this->computeCreditorOpeningBalance($companyId, $sid, $branchId, $fromDate);
            $txns = $this->fetchCreditorTransactions($companyId, $sid, $branchId, $fromDate, $toDate);

            $dr = 0.0;
            $cr = 0.0;
            foreach ($txns as $t) {
                $dr += (float)$t['debit'];
                $cr += (float)$t['credit'];
            }
            $close = round($open + $cr - $dr, 2);

            if (abs($open) < 0.005 && abs($dr) < 0.005 && abs($cr) < 0.005 && abs($close) < 0.005) {
                continue;
            }

            $rows[] = [
                'supplier_id'     => $sid,
                'name'            => $s['name'],
                'company_name'    => $s['company_name'] ?? '',
                'gstin'           => $s['gstin'] ?? '',
                'phone'           => $s['phone'] ?? '',
                'opening_balance' => round($open, 2),
                'total_debit'     => round($dr, 2),
                'total_credit'    => round($cr, 2),
                'closing_balance' => $close,
            ];

            $totals['opening_balance'] += $open;
            $totals['total_debit']     += $dr;
            $totals['total_credit']    += $cr;
            $totals['closing_balance'] += $close;
        }

        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }

        return [
            'rows'   => $rows,
            'totals' => $totals,
        ];
    }

    // -------------------------------------------------------------------------
    // Internal Data Fetchers
    // -------------------------------------------------------------------------

    private function getCustomers(int $companyId): array
    {
        $stmt = $this->db->prepare("
            SELECT id, name, company_name, gstin, phone, email, address_line1, city, state, pincode, contact_person, tax_type, opening_balance, opening_balance_type, current_balance
            FROM customers
            WHERE company_id = :cid AND deleted_at IS NULL AND is_active = 1
            ORDER BY name ASC
        ");
        $stmt->execute([':cid' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getSuppliers(int $companyId): array
    {
        $stmt = $this->db->prepare("
            SELECT id, name, company_name, gstin, phone, email, address_line1, city, state, pincode, contact_person, tax_type, opening_balance, current_balance
            FROM suppliers
            WHERE company_id = :cid AND deleted_at IS NULL AND is_active = 1
            ORDER BY name ASC
        ");
        $stmt->execute([':cid' => $companyId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function computeDebtorOpeningBalance(int $companyId, int $customerId, ?int $branchId, string $fromDate): float
    {
        // Master opening balance (only when no branch filter or when branch is null, or include for customer)
        $openSql = "SELECT opening_balance, opening_balance_type FROM customers WHERE company_id = :cid AND deleted_at IS NULL";
        $openParams = [':cid' => $companyId];
        if ($customerId > 0) {
            $openSql .= " AND id = :cust_id";
            $openParams[':cust_id'] = $customerId;
        }
        $stmt = $this->db->prepare($openSql);
        $stmt->execute($openParams);
        $masterOpen = 0.0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $amt = (float)($c['opening_balance'] ?? 0);
            $type = strtoupper((string)($c['opening_balance_type'] ?? 'DEBIT'));
            $masterOpen += ($type === 'CREDIT') ? -$amt : $amt;
        }

        // Prior invoices (< $fromDate)
        $invSql = "SELECT COALESCE(SUM(grand_total), 0) FROM invoices
                   WHERE company_id = :cid AND deleted_at IS NULL AND cancelled_at IS NULL
                   AND UPPER(status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND invoice_date < :from_date";
        $invParams = [':cid' => $companyId, ':from_date' => $fromDate];
        if ($customerId > 0) {
            $invSql .= " AND customer_id = :cust_id";
            $invParams[':cust_id'] = $customerId;
        }
        if ($branchId !== null) {
            $invSql .= " AND branch_id = :bid";
            $invParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($invSql);
        $stmt->execute($invParams);
        $priorInvoices = (float)$stmt->fetchColumn();

        // Prior credit notes (< $fromDate)
        $cnSql = "SELECT COALESCE(SUM(amount), 0) FROM credit_notes
                  WHERE company_id = :cid AND cancelled_at IS NULL
                  AND UPPER(status) NOT IN ('CANCELLED','VOID','DRAFT')
                  AND credit_note_date < :from_date";
        $cnParams = [':cid' => $companyId, ':from_date' => $fromDate];
        if ($customerId > 0) {
            $cnSql .= " AND customer_id = :cust_id";
            $cnParams[':cust_id'] = $customerId;
        }
        if ($branchId !== null) {
            $cnSql .= " AND branch_id = :bid";
            $cnParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($cnSql);
        $stmt->execute($cnParams);
        $priorCreditNotes = (float)$stmt->fetchColumn();

        // Prior customer payments (< $fromDate)
        $paySql = "SELECT
                    COALESCE(SUM(CASE WHEN UPPER(payment_type) = 'RECEIPT' THEN amount ELSE 0 END), 0) AS total_receipts,
                    COALESCE(SUM(CASE WHEN UPPER(payment_type) IN ('REFUND','PAYMENT') THEN amount ELSE 0 END), 0) AS total_refunds
                   FROM payments
                   WHERE company_id = :cid AND deleted_at IS NULL
                   AND UPPER(party_type) = 'CUSTOMER'
                   AND UPPER(status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND payment_date < :from_date";
        $payParams = [':cid' => $companyId, ':from_date' => $fromDate];
        if ($customerId > 0) {
            $paySql .= " AND party_id = :cust_id";
            $payParams[':cust_id'] = $customerId;
        }
        if ($branchId !== null) {
            $paySql .= " AND branch_id = :bid";
            $payParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($paySql);
        $stmt->execute($payParams);
        $payRow = $stmt->fetch(PDO::FETCH_ASSOC);
        $priorReceipts = (float)($payRow['total_receipts'] ?? 0);
        $priorRefunds  = (float)($payRow['total_refunds'] ?? 0);

        return round($masterOpen + $priorInvoices + $priorRefunds - $priorCreditNotes - $priorReceipts, 2);
    }

    private function fetchDebtorTransactions(int $companyId, int $customerId, ?int $branchId, string $fromDate, string $toDate): array
    {
        $entries = [];

        // 1. Sales Invoices (Debit)
        $invSql = "SELECT i.id, i.invoice_date AS txn_date, i.invoice_number AS voucher_number,
                          i.grand_total, i.amount_paid, i.amount_due, i.payment_status, i.reference_po_number,
                          c.name AS party_name, i.created_at
                   FROM invoices i
                   LEFT JOIN customers c ON c.id = i.customer_id
                   WHERE i.company_id = :cid AND i.deleted_at IS NULL AND i.cancelled_at IS NULL
                   AND UPPER(i.status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND i.invoice_date BETWEEN :from_date AND :to_date";
        $invParams = [':cid' => $companyId, ':from_date' => $fromDate, ':to_date' => $toDate];
        if ($customerId > 0) {
            $invSql .= " AND i.customer_id = :cust_id";
            $invParams[':cust_id'] = $customerId;
        }
        if ($branchId !== null) {
            $invSql .= " AND i.branch_id = :bid";
            $invParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($invSql);
        $stmt->execute($invParams);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $part = 'Sales Invoice';
            if (!empty($r['party_name']) && $customerId === 0) {
                $part .= ' - ' . $r['party_name'];
            }
            if (!empty($r['payment_status'])) {
                $part .= ' [' . $r['payment_status'] . ']';
            }
            if (!empty($r['reference_po_number'])) {
                $part .= ' (Ref: ' . $r['reference_po_number'] . ')';
            }
            $entries[] = [
                'date'             => $r['txn_date'],
                'sort_order'       => 1,
                'created_at'       => $r['created_at'] ?? ($r['txn_date'] . ' 00:00:00'),
                'transaction_type' => 'Sales Invoice',
                'voucher_number'   => $r['voucher_number'],
                'particulars'      => $part,
                'party_name'       => $r['party_name'] ?? '',
                'debit'            => (float)$r['grand_total'],
                'credit'           => 0.0,
                'doc_url'          => '/sales/invoices/show?id=' . (int)$r['id'],
            ];
        }

        // 2. Credit Notes (Credit)
        $cnSql = "SELECT cn.id, cn.credit_note_date AS txn_date, cn.credit_note_number AS voucher_number,
                         cn.amount, cn.original_invoice_number, cn.reason, cn.settlement_type,
                         c.name AS party_name, cn.created_at
                  FROM credit_notes cn
                  LEFT JOIN customers c ON c.id = cn.customer_id
                  WHERE cn.company_id = :cid AND cn.cancelled_at IS NULL
                  AND UPPER(cn.status) NOT IN ('CANCELLED','VOID','DRAFT')
                  AND cn.credit_note_date BETWEEN :from_date AND :to_date";
        $cnParams = [':cid' => $companyId, ':from_date' => $fromDate, ':to_date' => $toDate];
        if ($customerId > 0) {
            $cnSql .= " AND cn.customer_id = :cust_id";
            $cnParams[':cust_id'] = $customerId;
        }
        if ($branchId !== null) {
            $cnSql .= " AND cn.branch_id = :bid";
            $cnParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($cnSql);
        $stmt->execute($cnParams);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $part = 'Credit Note';
            if (!empty($r['party_name']) && $customerId === 0) {
                $part .= ' - ' . $r['party_name'];
            }
            if (!empty($r['original_invoice_number'])) {
                $part .= ' (Against ' . $r['original_invoice_number'] . ')';
            }
            if (!empty($r['reason'])) {
                $part .= ' - ' . $r['reason'];
            }
            $entries[] = [
                'date'             => $r['txn_date'],
                'sort_order'       => 2,
                'created_at'       => $r['created_at'] ?? ($r['txn_date'] . ' 12:00:00'),
                'transaction_type' => 'Credit Note',
                'voucher_number'   => $r['voucher_number'],
                'particulars'      => $part,
                'party_name'       => $r['party_name'] ?? '',
                'debit'            => 0.0,
                'credit'           => (float)$r['amount'],
                'doc_url'          => '/sales/credit-notes',
            ];
        }

        // 3. Customer Payments / Receipts / Refunds
        $paySql = "SELECT p.id, p.payment_date AS txn_date,
                          COALESCE(NULLIF(p.receipt_number, ''), p.payment_number) AS voucher_number,
                          p.payment_type, p.amount, p.payment_mode,
                          COALESCE(NULLIF(p.reference_no, ''), p.reference_number) AS ref_no,
                          c.name AS party_name, p.created_at,
                          (SELECT GROUP_CONCAT(CONCAT(COALESCE(inv.invoice_number, CONCAT('#', pa.document_id)), ': Rs.', FORMAT(pa.allocated_amount, 2)) SEPARATOR ', ')
                           FROM payment_allocations pa
                           LEFT JOIN invoices inv ON pa.document_type = 'INVOICE' AND inv.id = pa.document_id
                           WHERE pa.payment_id = p.id) AS alloc_summary
                   FROM payments p
                   LEFT JOIN customers c ON c.id = p.party_id
                   WHERE p.company_id = :cid AND p.deleted_at IS NULL
                   AND UPPER(p.party_type) = 'CUSTOMER'
                   AND UPPER(p.status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND p.payment_date BETWEEN :from_date AND :to_date";
        $payParams = [':cid' => $companyId, ':from_date' => $fromDate, ':to_date' => $toDate];
        if ($customerId > 0) {
            $paySql .= " AND p.party_id = :cust_id";
            $payParams[':cust_id'] = $customerId;
        }
        if ($branchId !== null) {
            $paySql .= " AND p.branch_id = :bid";
            $payParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($paySql);
        $stmt->execute($payParams);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $isRefund = in_array(strtoupper((string)$r['payment_type']), ['REFUND', 'PAYMENT'], true);
            $typeLabel = $isRefund ? 'Customer Refund / Reversal' : 'Receipt';
            $part = ($isRefund ? 'Refund via ' : 'Receipt via ') . ($r['payment_mode'] ?? 'Cash/Bank');
            if (!empty($r['party_name']) && $customerId === 0) {
                $part .= ' - ' . $r['party_name'];
            }
            if (!empty($r['ref_no'])) {
                $part .= ' (Ref: ' . $r['ref_no'] . ')';
            }
            if (!empty($r['alloc_summary'])) {
                $part .= ' [Alloc: ' . $r['alloc_summary'] . ']';
            }
            $entries[] = [
                'date'             => $r['txn_date'],
                'sort_order'       => $isRefund ? 4 : 3,
                'created_at'       => $r['created_at'] ?? ($r['txn_date'] . ' 18:00:00'),
                'transaction_type' => $typeLabel,
                'voucher_number'   => $r['voucher_number'],
                'particulars'      => $part,
                'party_name'       => $r['party_name'] ?? '',
                'debit'            => $isRefund ? (float)$r['amount'] : 0.0,
                'credit'           => $isRefund ? 0.0 : (float)$r['amount'],
                'doc_url'          => '/finance/payments',
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            $cmp = strcmp($a['date'], $b['date']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmpOrder = $a['sort_order'] <=> $b['sort_order'];
            if ($cmpOrder !== 0) {
                return $cmpOrder;
            }
            return strcmp((string)$a['created_at'], (string)$b['created_at']);
        });

        return $entries;
    }

    private function computeCreditorOpeningBalance(int $companyId, int $supplierId, ?int $branchId, string $fromDate): float
    {
        $openSql = "SELECT COALESCE(SUM(opening_balance), 0) FROM suppliers WHERE company_id = :cid AND deleted_at IS NULL";
        $openParams = [':cid' => $companyId];
        if ($supplierId > 0) {
            $openSql .= " AND id = :sup_id";
            $openParams[':sup_id'] = $supplierId;
        }
        $stmt = $this->db->prepare($openSql);
        $stmt->execute($openParams);
        $masterOpen = (float)$stmt->fetchColumn();

        // Prior purchase bills (< $fromDate) -> Credit (payable increases)
        $purSql = "SELECT COALESCE(SUM(grand_total), 0) FROM purchases
                   WHERE company_id = :cid AND deleted_at IS NULL
                   AND UPPER(status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND purchase_date < :from_date";
        $purParams = [':cid' => $companyId, ':from_date' => $fromDate];
        if ($supplierId > 0) {
            $purSql .= " AND supplier_id = :sup_id";
            $purParams[':sup_id'] = $supplierId;
        }
        if ($branchId !== null) {
            $purSql .= " AND branch_id = :bid";
            $purParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($purSql);
        $stmt->execute($purParams);
        $priorPurchases = (float)$stmt->fetchColumn();

        // Prior debit notes (< $fromDate) -> Debit (payable decreases)
        $dnSql = "SELECT COALESCE(SUM(amount), 0) FROM debit_notes
                  WHERE company_id = :cid AND cancelled_at IS NULL
                  AND UPPER(status) NOT IN ('CANCELLED','VOID','DRAFT')
                  AND debit_note_date < :from_date";
        $dnParams = [':cid' => $companyId, ':from_date' => $fromDate];
        if ($supplierId > 0) {
            $dnSql .= " AND supplier_id = :sup_id";
            $dnParams[':sup_id'] = $supplierId;
        }
        if ($branchId !== null) {
            $dnSql .= " AND branch_id = :bid";
            $dnParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($dnSql);
        $stmt->execute($dnParams);
        $priorDebitNotes = (float)$stmt->fetchColumn();

        // Prior supplier payments (< $fromDate)
        $paySql = "SELECT
                    COALESCE(SUM(CASE WHEN UPPER(payment_type) IN ('PAYMENT','RECEIPT') THEN amount ELSE 0 END), 0) AS total_paid,
                    COALESCE(SUM(CASE WHEN UPPER(payment_type) IN ('REFUND','SUPPLIER_REFUND','REVERSAL') THEN amount ELSE 0 END), 0) AS total_refunds
                   FROM payments
                   WHERE company_id = :cid AND deleted_at IS NULL
                   AND UPPER(party_type) = 'SUPPLIER'
                   AND UPPER(status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND payment_date < :from_date";
        $payParams = [':cid' => $companyId, ':from_date' => $fromDate];
        if ($supplierId > 0) {
            $paySql .= " AND party_id = :sup_id";
            $payParams[':sup_id'] = $supplierId;
        }
        if ($branchId !== null) {
            $paySql .= " AND branch_id = :bid";
            $payParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($paySql);
        $stmt->execute($payParams);
        $payRow = $stmt->fetch(PDO::FETCH_ASSOC);
        $priorPaid    = (float)($payRow['total_paid'] ?? 0);
        $priorRefunds = (float)($payRow['total_refunds'] ?? 0);

        return round($masterOpen + $priorPurchases + $priorRefunds - $priorDebitNotes - $priorPaid, 2);
    }

    private function fetchCreditorTransactions(int $companyId, int $supplierId, ?int $branchId, string $fromDate, string $toDate): array
    {
        $entries = [];

        // 1. Purchase Bills (Credit)
        $purSql = "SELECT p.id, p.purchase_date AS txn_date, p.purchase_number AS voucher_number,
                          p.vendor_invoice_number, p.grand_total, p.payment_status,
                          s.name AS party_name, p.created_at
                   FROM purchases p
                   LEFT JOIN suppliers s ON s.id = p.supplier_id
                   WHERE p.company_id = :cid AND p.deleted_at IS NULL
                   AND UPPER(p.status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND p.purchase_date BETWEEN :from_date AND :to_date";
        $purParams = [':cid' => $companyId, ':from_date' => $fromDate, ':to_date' => $toDate];
        if ($supplierId > 0) {
            $purSql .= " AND p.supplier_id = :sup_id";
            $purParams[':sup_id'] = $supplierId;
        }
        if ($branchId !== null) {
            $purSql .= " AND p.branch_id = :bid";
            $purParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($purSql);
        $stmt->execute($purParams);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $part = 'Purchase Bill';
            if (!empty($r['party_name']) && $supplierId === 0) {
                $part .= ' - ' . $r['party_name'];
            }
            if (!empty($r['vendor_invoice_number'])) {
                $part .= ' (Vendor Inv: ' . $r['vendor_invoice_number'] . ')';
            }
            if (!empty($r['payment_status'])) {
                $part .= ' [' . $r['payment_status'] . ']';
            }
            $entries[] = [
                'date'             => $r['txn_date'],
                'sort_order'       => 1,
                'created_at'       => $r['created_at'] ?? ($r['txn_date'] . ' 00:00:00'),
                'transaction_type' => 'Purchase Bill',
                'voucher_number'   => $r['voucher_number'],
                'particulars'      => $part,
                'party_name'       => $r['party_name'] ?? '',
                'debit'            => 0.0,
                'credit'           => (float)$r['grand_total'],
                'doc_url'          => '/purchases/bills/show?id=' . (int)$r['id'],
            ];
        }

        // 2. Debit Notes (Debit)
        $dnSql = "SELECT dn.id, dn.debit_note_date AS txn_date, dn.debit_note_number AS voucher_number,
                         dn.amount, dn.original_purchase_number, dn.reason,
                         s.name AS party_name, dn.created_at
                  FROM debit_notes dn
                  LEFT JOIN suppliers s ON s.id = dn.supplier_id
                  WHERE dn.company_id = :cid AND dn.cancelled_at IS NULL
                  AND UPPER(dn.status) NOT IN ('CANCELLED','VOID','DRAFT')
                  AND dn.debit_note_date BETWEEN :from_date AND :to_date";
        $dnParams = [':cid' => $companyId, ':from_date' => $fromDate, ':to_date' => $toDate];
        if ($supplierId > 0) {
            $dnSql .= " AND dn.supplier_id = :sup_id";
            $dnParams[':sup_id'] = $supplierId;
        }
        if ($branchId !== null) {
            $dnSql .= " AND dn.branch_id = :bid";
            $dnParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($dnSql);
        $stmt->execute($dnParams);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $part = 'Debit Note';
            if (!empty($r['party_name']) && $supplierId === 0) {
                $part .= ' - ' . $r['party_name'];
            }
            if (!empty($r['original_purchase_number'])) {
                $part .= ' (Against ' . $r['original_purchase_number'] . ')';
            }
            if (!empty($r['reason'])) {
                $part .= ' - ' . $r['reason'];
            }
            $entries[] = [
                'date'             => $r['txn_date'],
                'sort_order'       => 2,
                'created_at'       => $r['created_at'] ?? ($r['txn_date'] . ' 12:00:00'),
                'transaction_type' => 'Debit Note',
                'voucher_number'   => $r['voucher_number'],
                'particulars'      => $part,
                'party_name'       => $r['party_name'] ?? '',
                'debit'            => (float)$r['amount'],
                'credit'           => 0.0,
                'doc_url'          => '/purchases/debit-notes',
            ];
        }

        // 3. Supplier Payments / Refunds
        $paySql = "SELECT p.id, p.payment_date AS txn_date,
                          p.payment_number AS voucher_number,
                          p.payment_type, p.amount, p.payment_mode,
                          COALESCE(NULLIF(p.reference_no, ''), p.reference_number) AS ref_no,
                          s.name AS party_name, p.created_at,
                          (SELECT GROUP_CONCAT(CONCAT(COALESCE(pur.purchase_number, CONCAT('#', pa.document_id)), ': Rs.', FORMAT(pa.allocated_amount, 2)) SEPARATOR ', ')
                           FROM payment_allocations pa
                           LEFT JOIN purchases pur ON pa.document_type = 'PURCHASE' AND pur.id = pa.document_id
                           WHERE pa.payment_id = p.id) AS alloc_summary
                   FROM payments p
                   LEFT JOIN suppliers s ON s.id = p.party_id
                   WHERE p.company_id = :cid AND p.deleted_at IS NULL
                   AND UPPER(p.party_type) = 'SUPPLIER'
                   AND UPPER(p.status) NOT IN ('CANCELLED','VOID','DRAFT')
                   AND p.payment_date BETWEEN :from_date AND :to_date";
        $payParams = [':cid' => $companyId, ':from_date' => $fromDate, ':to_date' => $toDate];
        if ($supplierId > 0) {
            $paySql .= " AND p.party_id = :sup_id";
            $payParams[':sup_id'] = $supplierId;
        }
        if ($branchId !== null) {
            $paySql .= " AND p.branch_id = :bid";
            $payParams[':bid'] = $branchId;
        }
        $stmt = $this->db->prepare($paySql);
        $stmt->execute($payParams);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $isRefund = in_array(strtoupper((string)$r['payment_type']), ['REFUND', 'SUPPLIER_REFUND', 'REVERSAL'], true);
            $typeLabel = $isRefund ? 'Supplier Refund / Reversal' : 'Supplier Payment';
            $part = ($isRefund ? 'Supplier Refund via ' : 'Payment via ') . ($r['payment_mode'] ?? 'Bank');
            if (!empty($r['party_name']) && $supplierId === 0) {
                $part .= ' - ' . $r['party_name'];
            }
            if (!empty($r['ref_no'])) {
                $part .= ' (Ref: ' . $r['ref_no'] . ')';
            }
            if (!empty($r['alloc_summary'])) {
                $part .= ' [Alloc: ' . $r['alloc_summary'] . ']';
            }
            $entries[] = [
                'date'             => $r['txn_date'],
                'sort_order'       => $isRefund ? 4 : 3,
                'created_at'       => $r['created_at'] ?? ($r['txn_date'] . ' 18:00:00'),
                'transaction_type' => $typeLabel,
                'voucher_number'   => $r['voucher_number'],
                'particulars'      => $part,
                'party_name'       => $r['party_name'] ?? '',
                'debit'            => $isRefund ? 0.0 : (float)$r['amount'],
                'credit'           => $isRefund ? (float)$r['amount'] : 0.0,
                'doc_url'          => '/finance/payments',
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            $cmp = strcmp($a['date'], $b['date']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmpOrder = $a['sort_order'] <=> $b['sort_order'];
            if ($cmpOrder !== 0) {
                return $cmpOrder;
            }
            return strcmp((string)$a['created_at'], (string)$b['created_at']);
        });

        return $entries;
    }

    /**
     * Fetch General Ledger control account balance (100300 AR / 200100 AP) up to $toDate.
     */
    private function getControlAccountBalance(int $companyId, ?int $branchId, string $code, string $toDate, string $nature): array
    {
        $stmt = $this->db->prepare("
            SELECT id, account_code, account_name, opening_balance
            FROM chart_of_accounts
            WHERE company_id = :cid AND account_code = :code AND deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([':cid' => $companyId, ':code' => $code]);
        $acc = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$acc) {
            return [
                'account_code' => $code,
                'account_name' => $nature === 'ASSET' ? 'Accounts Receivable' : 'Accounts Payable',
                'gl_balance'   => 0.0,
                'total_debit'  => 0.0,
                'total_credit' => 0.0,
            ];
        }

        $sql = "SELECT COALESCE(SUM(jel.debit_amount), 0) AS dr, COALESCE(SUM(jel.credit_amount), 0) AS cr
                FROM journal_entry_lines jel
                INNER JOIN journal_entries je ON je.id = jel.journal_entry_id
                WHERE je.company_id = :cid
                  AND jel.account_id = :aid
                  AND je.status = 'POSTED'
                  AND je.deleted_at IS NULL
                  AND je.entry_date <= :to_date";
        $params = [
            ':cid'     => $companyId,
            ':aid'     => (int)$acc['id'],
            ':to_date' => $toDate,
        ];
        if ($branchId !== null) {
            $sql .= " AND je.branch_id = :bid";
            $params[':bid'] = $branchId;
        }
        $stmt2 = $this->db->prepare($sql);
        $stmt2->execute($params);
        $row = $stmt2->fetch(PDO::FETCH_ASSOC);

        $open = (float)($acc['opening_balance'] ?? 0);
        $dr = (float)($row['dr'] ?? 0);
        $cr = (float)($row['cr'] ?? 0);
        $bal = ($nature === 'ASSET') ? ($open + $dr - $cr) : ($open + $cr - $dr);

        return [
            'account_code' => $acc['account_code'],
            'account_name' => $acc['account_name'],
            'gl_balance'   => round($bal, 2),
            'total_debit'  => round($dr, 2),
            'total_credit' => round($cr, 2),
        ];
    }

    /**
     * CSS for the classic Tally/Busy-style Debtor/Creditor Ledger Account print & PDF layout.
     */
    public function getClassicLedgerCss(): string
    {
        return '
            .classic-ledger-doc { font-family: Arial, "DejaVu Sans", Helvetica, sans-serif; font-size: 9pt; color: #000; line-height: 1.3; }
            .classic-comp-header { border-bottom: 1.5px solid #000; padding-bottom: 5px; margin-bottom: 8px; }
            .classic-comp-name { font-size: 13.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; margin: 0 0 2px 0; color: #000; }
            .classic-comp-meta { font-size: 8.5pt; color: #111; line-height: 1.35; }
            .classic-doc-title { text-align: center; font-size: 11.5pt; font-weight: bold; text-decoration: underline; margin: 6px 0 8px 0; color: #000; }
            .classic-party-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 8.8pt; }
            .classic-party-table td { padding: 1.5px 2px; vertical-align: top; }
            .classic-party-lbl { width: 12%; font-weight: bold; white-space: nowrap; }
            .classic-party-colon { width: 2%; font-weight: bold; text-align: center; }
            .classic-party-val { width: 70%; }
            .classic-party-val.bold { font-weight: bold; }
            .classic-ledger-table { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-top: 4px; }
            .classic-ledger-table thead th {
                border-top: 1.5px solid #000; border-bottom: 1.5px solid #000;
                padding: 4px 5px; text-align: left; font-weight: bold; background: transparent; color: #000;
            }
            .classic-ledger-table thead th.num,
            .classic-ledger-table tbody td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
            .classic-ledger-table tbody td {
                padding: 4px 5px; border-bottom: 0.75px solid #666; vertical-align: top; color: #000;
            }
            .classic-ledger-table tbody tr.open-row td { border-bottom: 0.75px solid #666; }
            .classic-ledger-table tbody tr.no-border td { border-bottom: none; padding-top: 4px; padding-bottom: 2px; }
            .classic-subline { font-size: 8pt; color: #222; margin-top: 1px; }
            .classic-total-rule { border-top: 1.25px solid #000 !important; }
            .classic-closing-box { border-top: 1px solid #000 !important; border-bottom: 1.5px solid #000 !important; font-weight: bold; }
            .classic-page-footer { text-align: center; font-size: 8.5pt; font-style: italic; margin-top: 24px; color: #000; }
        ';
    }

    /**
     * Build the inner HTML for the classic Debtor/Creditor Ledger Account (reused by both PDF & Browser Print).
     */
    public function buildClassicLedgerBodyHtml(string $kind, array $data, array $company): string
    {
        $isDebtor = ($kind === 'debtor');
        $docTitle = $isDebtor ? 'Debtor Ledger Account' : 'Creditor Ledger Account';
        $party = $isDebtor ? ($data['selected_customer'] ?? null) : ($data['selected_supplier'] ?? null);

        $compName = strtoupper(trim((string)(($company['legal_name'] ?? '') ?: ($company['name'] ?? 'WTSBill ERP'))));
        $addrParts = array_filter([
            trim((string)($company['address_line1'] ?? '')),
            trim((string)($company['address_line2'] ?? '')),
            trim((string)($company['city'] ?? '')),
            trim((string)($company['state'] ?? '') . (!empty($company['pincode']) ? ' ' . $company['pincode'] : '')),
        ]);
        $compAddrLine = implode(', ', $addrParts);
        $compPhone = trim((string)($company['phone'] ?? ''));
        $compEmail = trim((string)($company['email'] ?? ''));
        $compWeb   = trim((string)($company['website'] ?? ''));

        $fromFmt = $this->fmtClassicDate((string)$data['from_date']);
        $toFmt   = $this->fmtClassicDate((string)$data['to_date']);

        if ($party) {
            $partyName = (string)($party['company_name'] ?: $party['name']);
            $pAddr1 = trim((string)($party['address_line1'] ?? ''));
            $pCityState = trim(implode(' - ', array_filter([trim((string)($party['city'] ?? '')), trim((string)($party['state'] ?? ''))])));
            $pPin = trim((string)($party['pincode'] ?? ''));
            $pContact = trim((string)(($party['contact_person'] ?? '') ?: ($party['name'] ?? '')));
            $pGstin = trim((string)($party['gstin'] ?? ''));
            $pTaxType = trim((string)($party['tax_type'] ?? ($pGstin !== '' ? 'Registered' : 'Unregistered')));
            $pTypeLabel = ($isDebtor ? 'Customer, ' : 'Supplier, ') . $pTaxType;
        } else {
            $partyName = $isDebtor ? 'All Customers (Consolidated)' : 'All Suppliers (Consolidated)';
            $pAddr1 = '';
            $pCityState = '';
            $pPin = '';
            $pContact = $compPhone;
            $pGstin = '';
            $pTypeLabel = $isDebtor ? 'Debtor Accounts' : 'Creditor Accounts';
        }

        $fmtAmt = static function (float $v): string {
            return number_format(abs($v), 2);
        };
        $fmtBal = static function (float $v) use ($isDebtor, $fmtAmt): string {
            if ($isDebtor) {
                $prefix = ($v >= 0) ? 'Dr.' : 'Cr.';
            } else {
                $prefix = ($v >= 0) ? 'Cr.' : 'Dr.';
            }
            return $prefix . $fmtAmt($v);
        };

        $openBal = (float)$data['opening_balance'];
        $openDr = 0.0;
        $openCr = 0.0;
        if ($isDebtor) {
            if ($openBal >= 0) {
                $openDr = abs($openBal);
            } else {
                $openCr = abs($openBal);
            }
        } else {
            if ($openBal >= 0) {
                $openCr = abs($openBal);
            } else {
                $openDr = abs($openBal);
            }
        }

        $rowsHtml = '<tr class="open-row">
            <td></td>
            <td></td>
            <td style="font-weight:bold;">Opening Balance</td>
            <td></td>
            <td class="num" style="font-weight:bold;">' . ($openDr > 0 ? $fmtAmt($openDr) : '') . '</td>
            <td class="num" style="font-weight:bold;">' . ($openCr > 0 ? $fmtAmt($openCr) : '') . '</td>
            <td class="num">' . $fmtBal($openBal) . '</td>
        </tr>';

        foreach ($data['entries'] as $e) {
            $dr = (float)$e['debit'];
            $cr = (float)$e['credit'];
            $rb = (float)$e['running_balance'];
            $txnType = (string)$e['transaction_type'];

            $vchShort = match ($txnType) {
                'Sales Invoice' => 'Sales',
                'Purchase Bill' => 'Purchase',
                'Receipt' => 'Receipt',
                'Supplier Payment' => 'Payment',
                'Credit Note' => 'Credit Note',
                'Debit Note' => 'Debit Note',
                'Customer Refund / Reversal' => 'Payment',
                'Supplier Refund / Reversal' => 'Receipt',
                default => $txnType,
            };

            if ($dr > 0 && $cr == 0.0) {
                $prefix = 'To, ';
            } else {
                $prefix = 'By, ';
            }
            $mainParticular = $prefix . $vchShort;
            if (!$party && !empty($e['party_name'])) {
                $mainParticular .= ' - ' . $e['party_name'];
            }
            $subParticular = trim((string)($e['particulars'] ?? ''));

            $rowsHtml .= '<tr>
                <td style="white-space:nowrap;">' . htmlspecialchars($this->fmtClassicDate((string)$e['date'])) . '</td>
                <td>
                    <div>' . htmlspecialchars($mainParticular) . '</div>' .
                    ($subParticular !== '' ? '<div class="classic-subline">' . htmlspecialchars($subParticular) . '</div>' : '') . '
                </td>
                <td>' . htmlspecialchars($vchShort) . '</td>
                <td style="white-space:nowrap;">' . htmlspecialchars((string)$e['voucher_number']) . '</td>
                <td class="num">' . ($dr > 0 ? $fmtAmt($dr) : '') . '</td>
                <td class="num">' . ($cr > 0 ? $fmtAmt($cr) : '') . '</td>
                <td class="num">' . $fmtBal($rb) . '</td>
            </tr>';
        }

        $periodDr = (float)$data['total_debit'];
        $periodCr = (float)$data['total_credit'];
        $periodNet = $isDebtor ? ($periodDr - $periodCr) : ($periodCr - $periodDr);
        $grandDr = $openDr + $periodDr;
        $grandCr = $openCr + $periodCr;
        $closingBal = (float)$data['closing_balance'];

        $closeDrCell = '';
        $closeCrCell = '';
        if ($isDebtor) {
            if ($closingBal >= 0) {
                $closeDrCell = $fmtBal($closingBal);
            } else {
                $closeCrCell = $fmtBal($closingBal);
            }
        } else {
            if ($closingBal < 0) {
                $closeDrCell = $fmtBal($closingBal);
            } else {
                $closeCrCell = $fmtBal($closingBal);
            }
        }

        $totalsHtml = '
            <tr class="no-border">
                <td colspan="4" class="classic-total-rule" style="text-align:right;font-weight:bold;">Sub-Total of From ' . htmlspecialchars($fromFmt) . ' To ' . htmlspecialchars($toFmt) . '</td>
                <td class="num classic-total-rule" style="font-weight:bold;">' . $fmtAmt($periodDr) . '</td>
                <td class="num classic-total-rule" style="font-weight:bold;">' . $fmtAmt($periodCr) . '</td>
                <td class="num classic-total-rule">' . $fmtBal($periodNet) . '</td>
            </tr>
            <tr class="no-border">
                <td colspan="4" style="text-align:right;font-weight:bold;">Total</td>
                <td class="num classic-total-rule">' . $fmtAmt($grandDr) . '</td>
                <td class="num classic-total-rule">' . $fmtAmt($grandCr) . '</td>
                <td></td>
            </tr>
            <tr class="no-border">
                <td colspan="4" style="text-align:right;font-weight:bold;">Closing Balance</td>
                <td class="num ' . ($closeDrCell !== '' ? 'classic-closing-box' : '') . '">' . $closeDrCell . '</td>
                <td class="num ' . ($closeCrCell !== '' ? 'classic-closing-box' : '') . '">' . $closeCrCell . '</td>
                <td></td>
            </tr>
        ';

        $addressBlock = '';
        if ($pAddr1 !== '' || $pCityState !== '' || $pPin !== '') {
            $addrLines = [];
            if ($pAddr1 !== '') $addrLines[] = htmlspecialchars($pAddr1);
            if ($pCityState !== '') $addrLines[] = htmlspecialchars($pCityState);
            if ($pPin !== '') $addrLines[] = 'PIN : ' . htmlspecialchars($pPin);
            $addressBlock = '<tr><td class="classic-party-lbl">Address</td><td class="classic-party-colon">:</td><td colspan="2" class="classic-party-val bold">' . implode('<br>', $addrLines) . '</td></tr>';
        }

        return '<div class="classic-ledger-doc">
            <div class="classic-comp-header">
                <div class="classic-comp-name">' . htmlspecialchars($compName) . '</div>
                <div class="classic-comp-meta">' .
                    ($compAddrLine !== '' ? htmlspecialchars($compAddrLine) . ($compPhone !== '' ? ', Tel:' . htmlspecialchars($compPhone) : '') . '<br>' : '') .
                    ($compEmail !== '' ? 'Email:' . htmlspecialchars($compEmail) . '<br>' : '') .
                    ($compWeb !== '' ? 'Web: ' . htmlspecialchars($compWeb) : '') . '
                </div>
            </div>
            <div class="classic-doc-title">' . $docTitle . '</div>
            <table class="classic-party-table">
                <tr>
                    <td class="classic-party-lbl">Name</td>
                    <td class="classic-party-colon">:</td>
                    <td colspan="2" class="classic-party-val bold">' . htmlspecialchars($partyName) . '</td>
                </tr>
                ' . $addressBlock . '
                ' . ($pContact !== '' ? '<tr><td class="classic-party-lbl">Contact</td><td class="classic-party-colon">:</td><td colspan="2" class="classic-party-val">' . htmlspecialchars($pContact) . '</td></tr>' : '') . '
                ' . ($pGstin !== '' ? '<tr><td class="classic-party-lbl">GSTIN</td><td class="classic-party-colon">:</td><td colspan="2" class="classic-party-val">' . htmlspecialchars($pGstin) . '</td></tr>' : '') . '
                <tr>
                    <td class="classic-party-lbl">Type</td>
                    <td class="classic-party-colon">:</td>
                    <td colspan="2" class="classic-party-val">' . htmlspecialchars($pTypeLabel) . '</td>
                </tr>
                <tr>
                    <td class="classic-party-lbl">Ledger Date</td>
                    <td class="classic-party-colon">:</td>
                    <td class="classic-party-val bold">From ' . htmlspecialchars($fromFmt) . ' To ' . htmlspecialchars($toFmt) . '</td>
                    <td style="text-align:right;font-style:italic;white-space:nowrap;">Page 1/1</td>
                </tr>
            </table>
            <table class="classic-ledger-table">
                <thead>
                    <tr>
                        <th style="width:11%;">Date</th>
                        <th style="width:27%;">Particulars</th>
                        <th style="width:12%;">Vch type</th>
                        <th style="width:16%;">Vch No</th>
                        <th class="num" style="width:11%;">Debit</th>
                        <th class="num" style="width:11%;">Credit</th>
                        <th class="num" style="width:12%;">Closing Bal.</th>
                    </tr>
                </thead>
                <tbody>' . $rowsHtml . $totalsHtml . '</tbody>
            </table>
            <div class="classic-page-footer">Page 1/1</div>
        </div>';
    }

    private function fmtClassicDate(string $date): string
    {
        $ts = strtotime($date);
        return $ts ? date('d-m-Y', $ts) : $date;
    }

    /**
     * Build clean printable / Dompdf-safe HTML for Debtor or Creditor Ledger.
     */
    public function buildPdfHtml(string $kind, array $data, array $company): string
    {
        return '<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
@page { size: A4 portrait; margin: 10mm; }
body { margin: 0; padding: 0; background: #fff; }
' . $this->getClassicLedgerCss() . '
</style>
</head>
<body>' . $this->buildClassicLedgerBodyHtml($kind, $data, $company) . '</body>
</html>';
    }
}
