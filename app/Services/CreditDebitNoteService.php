<?php

declare(strict_types=1);

namespace WTSBill\Services;

use WTSBill\Core\Database;
use WTSBill\Core\Exceptions\ValidationException;
use WTSBill\Core\Session;

class CreditDebitNoteService
{
    // =========================================================================
    // 1. ORIGINAL DOCUMENT LOOKUPS (WITH REMAINING LIMITS)
    // =========================================================================

    public function getInvoiceForCreditNote(int $companyId, int $invoiceId, ?int $excludeCnId = null): ?array
    {
        $inv = Database::selectOne(
            "SELECT i.*, COALESCE(c.name, i.customer_name) AS customer_name,
                    COALESCE(c.gstin, i.customer_gstin) AS customer_gstin,
                    c.phone AS customer_phone, c.state AS customer_state
             FROM `invoices` i
             LEFT JOIN `customers` c ON i.customer_id = c.id
             WHERE i.id = ? AND i.company_id = ? AND i.deleted_at IS NULL",
            [$invoiceId, $companyId]
        );
        if (!$inv) {
            return null;
        }

        $items = Database::select(
            "SELECT ii.*, COALESCE(p.sku, '') AS sku
             FROM `invoice_items` ii
             LEFT JOIN `products` p ON ii.product_id = p.id
             WHERE ii.invoice_id = ? AND ii.company_id = ?
             ORDER BY ii.id ASC",
            [$invoiceId, $companyId]
        );

        $excludeSql = $excludeCnId ? " AND cn.id != ?" : "";
        $params = [$invoiceId, $companyId];
        if ($excludeCnId) {
            $params[] = $excludeCnId;
        }

        $existingCreditedRow = Database::selectOne(
            "SELECT COALESCE(SUM(cn.amount), 0) AS credited_total
             FROM `credit_notes` cn
             WHERE cn.invoice_id = ? AND cn.company_id = ?
               AND UPPER(COALESCE(cn.status, 'ISSUED')) != 'CANCELLED' {$excludeSql}",
            $params
        );
        $alreadyCredited = round((float)($existingCreditedRow['credited_total'] ?? 0), 2);
        $grandTotal = round((float)$inv['grand_total'], 2);
        $remainingAmountLimit = round(max(0.0, $grandTotal - $alreadyCredited), 2);

        $returnedByItemRows = Database::select(
            "SELECT cni.invoice_item_id, cni.product_id, COALESCE(SUM(cni.quantity), 0) AS returned_qty
             FROM `credit_note_items` cni
             INNER JOIN `credit_notes` cn ON cni.credit_note_id = cn.id
             WHERE cn.invoice_id = ? AND cn.company_id = ?
               AND UPPER(COALESCE(cn.status, 'ISSUED')) != 'CANCELLED' {$excludeSql}
             GROUP BY cni.invoice_item_id, cni.product_id",
            $params
        );

        $returnedByInvItem = [];
        $returnedByProduct = [];
        foreach ($returnedByItemRows as $r) {
            if (!empty($r['invoice_item_id'])) {
                $iid = (int)$r['invoice_item_id'];
                $returnedByInvItem[$iid] = ($returnedByInvItem[$iid] ?? 0.0) + (float)$r['returned_qty'];
            } else {
                $pid = (int)$r['product_id'];
                $returnedByProduct[$pid] = ($returnedByProduct[$pid] ?? 0.0) + (float)$r['returned_qty'];
            }
        }

        foreach ($items as &$item) {
            $iid = (int)$item['id'];
            $pid = (int)$item['product_id'];
            $origQty = (float)$item['quantity'];
            $alreadyQty = $returnedByInvItem[$iid] ?? ($returnedByProduct[$pid] ?? 0.0);
            $item['already_returned_qty'] = round($alreadyQty, 3);
            $item['remaining_qty'] = round(max(0.0, $origQty - $alreadyQty), 3);
        }
        unset($item);

        $inv['is_igst'] = (!empty($inv['is_igst']) || (float)($inv['igst_amount'] ?? 0) > 0.001) ? 1 : 0;
        $inv['already_credited_amount'] = $alreadyCredited;
        $inv['remaining_credit_limit'] = $remainingAmountLimit;
        $inv['items'] = $items;

        return $inv;
    }

    public function getPurchaseForDebitNote(int $companyId, int $purchaseId, ?int $excludeDnId = null): ?array
    {
        $purch = Database::selectOne(
            "SELECT p.*, COALESCE(s.name, p.supplier_name) AS supplier_name,
                    COALESCE(s.gstin, p.supplier_gstin) AS supplier_gstin,
                    s.phone AS supplier_phone, s.state AS supplier_state
             FROM `purchases` p
             LEFT JOIN `suppliers` s ON p.supplier_id = s.id
             WHERE p.id = ? AND p.company_id = ? AND p.deleted_at IS NULL",
            [$purchaseId, $companyId]
        );
        if (!$purch) {
            return null;
        }

        $items = Database::select(
            "SELECT pi.*, COALESCE(pr.sku, '') AS sku
             FROM `purchase_items` pi
             LEFT JOIN `products` pr ON pi.product_id = pr.id
             WHERE pi.purchase_id = ? AND pi.company_id = ?
             ORDER BY pi.id ASC",
            [$purchaseId, $companyId]
        );

        if (empty($items) && (float)($purch['grand_total'] ?? 0) > 0) {
            $subTot = (float)($purch['sub_total'] ?? 0) > 0 ? (float)$purch['sub_total'] : (float)$purch['grand_total'];
            $totTax = (float)($purch['total_tax'] ?? ((float)($purch['cgst_amount'] ?? 0) + (float)($purch['sgst_amount'] ?? 0) + (float)($purch['igst_amount'] ?? 0)));
            $effGst = ($subTot > 0 && $totTax > 0) ? round(($totTax / $subTot) * 100, 2) : 0.0;
            $items[] = [
                'id' => 0,
                'purchase_id' => $purchaseId,
                'product_id' => 0,
                'item_name' => 'Vendor Inward Materials (' . ($purch['purchase_number'] ?? ('PB-' . $purchaseId)) . ')',
                'sku' => '',
                'hsn_sac' => '',
                'quantity' => 1.0,
                'unit' => 'Pcs',
                'unit_price' => round($subTot, 2),
                'unit_cost' => round($subTot, 2),
                'gst_rate' => $effGst,
                'total_amount' => round((float)$purch['grand_total'], 2),
            ];
        }

        $excludeSql = $excludeDnId ? " AND dn.id != ?" : "";
        $params = [$purchaseId, $companyId];
        if ($excludeDnId) {
            $params[] = $excludeDnId;
        }

        $existingDebitedRow = Database::selectOne(
            "SELECT COALESCE(SUM(dn.amount), 0) AS debited_total
             FROM `debit_notes` dn
             WHERE dn.purchase_id = ? AND dn.company_id = ?
               AND UPPER(COALESCE(dn.status, 'ISSUED')) != 'CANCELLED' {$excludeSql}",
            $params
        );
        $alreadyDebited = round((float)($existingDebitedRow['debited_total'] ?? 0), 2);
        $grandTotal = round((float)$purch['grand_total'], 2);
        $remainingAmountLimit = round(max(0.0, $grandTotal - $alreadyDebited), 2);

        $returnedByItemRows = Database::select(
            "SELECT dni.purchase_item_id, dni.product_id, COALESCE(SUM(dni.quantity), 0) AS returned_qty
             FROM `debit_note_items` dni
             INNER JOIN `debit_notes` dn ON dni.debit_note_id = dn.id
             WHERE dn.purchase_id = ? AND dn.company_id = ?
               AND UPPER(COALESCE(dn.status, 'ISSUED')) != 'CANCELLED' {$excludeSql}
             GROUP BY dni.purchase_item_id, dni.product_id",
            $params
        );

        $returnedByPurchItem = [];
        $returnedByProduct = [];
        foreach ($returnedByItemRows as $r) {
            if (!empty($r['purchase_item_id'])) {
                $piid = (int)$r['purchase_item_id'];
                $returnedByPurchItem[$piid] = ($returnedByPurchItem[$piid] ?? 0.0) + (float)$r['returned_qty'];
            } else {
                $pid = (int)$r['product_id'];
                $returnedByProduct[$pid] = ($returnedByProduct[$pid] ?? 0.0) + (float)$r['returned_qty'];
            }
        }

        foreach ($items as &$item) {
            $piid = (int)$item['id'];
            $pid = (int)$item['product_id'];
            $origQty = (float)$item['quantity'];
            $alreadyQty = $returnedByPurchItem[$piid] ?? ($returnedByProduct[$pid] ?? 0.0);
            $item['already_returned_qty'] = round($alreadyQty, 3);
            $item['remaining_qty'] = round(max(0.0, $origQty - $alreadyQty), 3);
        }
        unset($item);

        $purch['is_igst'] = ((float)($purch['igst_amount'] ?? 0) > 0.001) ? 1 : 0;
        $purch['already_debited_amount'] = $alreadyDebited;
        $purch['remaining_debit_limit'] = $remainingAmountLimit;
        $purch['items'] = $items;

        return $purch;
    }

    // =========================================================================
    // 2. CREDIT NOTE LIFECYCLE (SALES RETURNS & ADJUSTMENTS)
    // =========================================================================

    public function createCreditNote(int $companyId, array $data, string $userName, bool $canApprove = true): int
    {
        $invoiceId = (int)($data['invoice_id'] ?? 0);
        if ($invoiceId <= 0 && !empty($data['invoice_number'])) {
            $invLookup = Database::selectOne(
                "SELECT id FROM `invoices` WHERE invoice_number = ? AND company_id = ? AND deleted_at IS NULL LIMIT 1",
                [trim((string)$data['invoice_number']), $companyId]
            );
            $invoiceId = $invLookup ? (int)$invLookup['id'] : 0;
        }
        if ($invoiceId <= 0) {
            throw new ValidationException(['invoice_id' => 'Every Credit Note must be linked to an original Sales Invoice.']);
        }

        $invoice = $this->getInvoiceForCreditNote($companyId, $invoiceId);
        if (!$invoice) {
            throw new ValidationException(['invoice_id' => 'Original Sales Invoice not found.']);
        }
        if (strtoupper((string)$invoice['status']) === 'CANCELLED') {
            throw new ValidationException(['invoice_id' => 'Cannot issue a Credit Note against a cancelled invoice.']);
        }

        $noteType = strtoupper(trim((string)($data['note_type'] ?? 'RETURN')));
        if (!in_array($noteType, ['RETURN', 'DISCOUNT', 'PRICE_ADJUSTMENT'], true)) {
            $noteType = 'RETURN';
        }

        $requestedStatus = strtoupper(trim((string)($data['status'] ?? ($canApprove ? 'ISSUED' : 'DRAFT'))));
        if (!in_array($requestedStatus, ['DRAFT', 'APPROVED', 'ISSUED'], true)) {
            $requestedStatus = $canApprove ? 'ISSUED' : 'DRAFT';
        }
        if (!$canApprove && $requestedStatus !== 'DRAFT') {
            $requestedStatus = 'DRAFT';
        }

        $settlementType = strtoupper(trim((string)($data['settlement_type'] ?? 'RECEIVABLE_ADJUSTMENT')));
        if (!in_array($settlementType, ['RECEIVABLE_ADJUSTMENT', 'CUSTOMER_CREDIT', 'REFUND'], true)) {
            $settlementType = 'RECEIVABLE_ADJUSTMENT';
        }

        $computed = $this->computeCreditNoteTotals($invoice, $noteType, $data);
        if ($computed['amount'] <= 0.001) {
            throw new ValidationException(['amount' => 'Credit Note total amount must be greater than zero.']);
        }
        if ($computed['amount'] > ($invoice['remaining_credit_limit'] + 0.01)) {
            throw new ValidationException([
                'amount' => sprintf(
                    'Credit Note amount (₹%s) exceeds remaining permitted invoice limit (₹%s).',
                    number_format($computed['amount'], 2),
                    number_format($invoice['remaining_credit_limit'], 2)
                )
            ]);
        }

        $branchId = !empty($data['branch_id']) ? (int)$data['branch_id'] : (int)($invoice['branch_id'] ?? Session::getBranchId() ?? 1);
        $warehouseId = !empty($data['warehouse_id']) ? (int)$data['warehouse_id'] : $this->resolveWarehouseId($companyId, $branchId, (int)($invoice['warehouse_id'] ?? 0));
        $cnDate = !empty($data['credit_note_date']) ? (string)$data['credit_note_date'] : date('Y-m-d');
        $cnNumber = trim((string)($data['credit_note_number'] ?? ''));
        if ($cnNumber === '') {
            $cnNumber = $this->generateNoteNumber($companyId, 'credit_notes', 'credit_note_number', 'CN');
        }
        $reason = trim((string)($data['reason'] ?? ($noteType === 'RETURN' ? 'Goods Return / Defective Material' : 'Post-Invoice Price / Discount Adjustment')));
        $notes = trim((string)($data['notes'] ?? ''));

        $cnId = Database::transaction(function () use (
            $companyId, $branchId, $warehouseId, $invoice, $cnNumber, $cnDate,
            $noteType, $settlementType, $data, $computed, $reason, $notes, $requestedStatus, $userName
        ) {
            $now = date('Y-m-d H:i:s');
            $cnId = (int)Database::insert('credit_notes', [
                'company_id' => $companyId,
                'branch_id' => $branchId > 0 ? $branchId : null,
                'warehouse_id' => $warehouseId > 0 ? $warehouseId : null,
                'customer_id' => (int)$invoice['customer_id'],
                'invoice_id' => (int)$invoice['id'],
                'credit_note_number' => $cnNumber,
                'credit_note_date' => $cnDate,
                'original_invoice_number' => $invoice['invoice_number'],
                'note_type' => $noteType,
                'sub_total' => $computed['sub_total'],
                'total_tax' => $computed['total_tax'],
                'cgst_reversal' => $computed['cgst_reversal'],
                'sgst_reversal' => $computed['sgst_reversal'],
                'igst_reversal' => $computed['igst_reversal'],
                'amount' => $computed['amount'],
                'reason' => $reason,
                'status' => $requestedStatus === 'ISSUED' ? 'APPROVED' : $requestedStatus,
                'settlement_type' => $settlementType,
                'refund_mode' => $settlementType === 'REFUND' ? trim((string)($data['refund_mode'] ?? 'BANK_TRANSFER')) : null,
                'refund_reference' => $settlementType === 'REFUND' ? trim((string)($data['refund_reference'] ?? '')) : null,
                'refund_amount' => 0.00,
                'notes' => $notes,
                'approved_by' => in_array($requestedStatus, ['APPROVED', 'ISSUED'], true) ? $userName : null,
                'approved_at' => in_array($requestedStatus, ['APPROVED', 'ISSUED'], true) ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($computed['items'] as $item) {
                Database::insert('credit_note_items', [
                    'company_id' => $companyId,
                    'credit_note_id' => $cnId,
                    'invoice_item_id' => $item['invoice_item_id'],
                    'product_id' => $item['product_id'],
                    'item_name' => $item['item_name'],
                    'hsn_sac' => $item['hsn_sac'],
                    'quantity' => $item['quantity'],
                    'return_condition' => $item['return_condition'],
                    'restock_qty' => 0.000,
                    'unit' => $item['unit'],
                    'unit_price' => $item['unit_price'],
                    'discount_rate' => $item['discount_rate'],
                    'discount_amount' => $item['discount_amount'],
                    'taxable_value' => $item['taxable_value'],
                    'gst_rate' => $item['gst_rate'],
                    'cgst_rate' => $item['cgst_rate'],
                    'cgst_amount' => $item['cgst_amount'],
                    'sgst_rate' => $item['sgst_rate'],
                    'sgst_amount' => $item['sgst_amount'],
                    'igst_rate' => $item['igst_rate'],
                    'igst_amount' => $item['igst_amount'],
                    'amount' => $item['amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($requestedStatus === 'ISSUED') {
                $this->postCreditNoteEffects($companyId, $cnId, $userName);
            }

            AuditLogger::log(
                action: 'create',
                module: 'sales',
                entityType: 'CREDIT_NOTE',
                entityId: $cnId,
                newValues: [
                    'credit_note_number' => $cnNumber,
                    'invoice_id' => $invoice['id'],
                    'amount' => $computed['amount'],
                    'status' => $requestedStatus,
                    'note_type' => $noteType,
                    'settlement_type' => $settlementType,
                ],
                status: 'success',
                notes: "Created Credit Note {$cnNumber} ({$requestedStatus}) against Invoice {$invoice['invoice_number']}"
            );

            return $cnId;
        });

        return $cnId;
    }

    public function updateCreditNote(int $companyId, int $cnId, array $data, string $userName): bool
    {
        $existing = Database::selectOne(
            "SELECT * FROM `credit_notes` WHERE id = ? AND company_id = ?",
            [$cnId, $companyId]
        );
        if (!$existing) {
            throw new ValidationException(['id' => 'Credit Note not found.']);
        }
        if (in_array(strtoupper((string)$existing['status']), ['ISSUED', 'CANCELLED'], true) || !empty($existing['journal_entry_id'])) {
            throw new ValidationException(['status' => 'Issued or Cancelled Credit Notes cannot be edited. Create a new note or cancel first.']);
        }

        $invoiceId = (int)($data['invoice_id'] ?? $existing['invoice_id']);
        $invoice = $this->getInvoiceForCreditNote($companyId, $invoiceId, $cnId);
        if (!$invoice) {
            throw new ValidationException(['invoice_id' => 'Original Sales Invoice not found.']);
        }

        $noteType = strtoupper(trim((string)($data['note_type'] ?? $existing['note_type'] ?? 'RETURN')));
        $settlementType = strtoupper(trim((string)($data['settlement_type'] ?? $existing['settlement_type'] ?? 'RECEIVABLE_ADJUSTMENT')));
        $computed = $this->computeCreditNoteTotals($invoice, $noteType, $data);

        if ($computed['amount'] <= 0.001) {
            throw new ValidationException(['amount' => 'Credit Note total amount must be greater than zero.']);
        }
        if ($computed['amount'] > ($invoice['remaining_credit_limit'] + 0.01)) {
            throw new ValidationException(['amount' => 'Credit Note amount exceeds remaining permitted invoice limit.']);
        }

        return Database::transaction(function () use ($companyId, $cnId, $existing, $invoice, $noteType, $settlementType, $data, $computed, $userName) {
            $now = date('Y-m-d H:i:s');
            Database::update('credit_notes', [
                'credit_note_date' => !empty($data['credit_note_date']) ? (string)$data['credit_note_date'] : $existing['credit_note_date'],
                'note_type' => $noteType,
                'sub_total' => $computed['sub_total'],
                'total_tax' => $computed['total_tax'],
                'cgst_reversal' => $computed['cgst_reversal'],
                'sgst_reversal' => $computed['sgst_reversal'],
                'igst_reversal' => $computed['igst_reversal'],
                'amount' => $computed['amount'],
                'reason' => trim((string)($data['reason'] ?? $existing['reason'])),
                'settlement_type' => $settlementType,
                'refund_mode' => $settlementType === 'REFUND' ? trim((string)($data['refund_mode'] ?? 'BANK_TRANSFER')) : null,
                'refund_reference' => $settlementType === 'REFUND' ? trim((string)($data['refund_reference'] ?? '')) : null,
                'notes' => trim((string)($data['notes'] ?? $existing['notes'])),
                'updated_at' => $now,
            ], 'id = ? AND company_id = ?', [$cnId, $companyId]);

            if (!empty($computed['items'])) {
                Database::execute("DELETE FROM `credit_note_items` WHERE credit_note_id = ? AND company_id = ?", [$cnId, $companyId]);
                foreach ($computed['items'] as $item) {
                    Database::insert('credit_note_items', [
                        'company_id' => $companyId,
                        'credit_note_id' => $cnId,
                        'invoice_item_id' => $item['invoice_item_id'],
                        'product_id' => $item['product_id'],
                        'item_name' => $item['item_name'],
                        'hsn_sac' => $item['hsn_sac'],
                        'quantity' => $item['quantity'],
                        'return_condition' => $item['return_condition'],
                        'restock_qty' => 0.000,
                        'unit' => $item['unit'],
                        'unit_price' => $item['unit_price'],
                        'discount_rate' => $item['discount_rate'],
                        'discount_amount' => $item['discount_amount'],
                        'taxable_value' => $item['taxable_value'],
                        'gst_rate' => $item['gst_rate'],
                        'cgst_rate' => $item['cgst_rate'],
                        'cgst_amount' => $item['cgst_amount'],
                        'sgst_rate' => $item['sgst_rate'],
                        'sgst_amount' => $item['sgst_amount'],
                        'igst_rate' => $item['igst_rate'],
                        'igst_amount' => $item['igst_amount'],
                        'amount' => $item['amount'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            AuditLogger::log(
                action: 'update',
                module: 'sales',
                entityType: 'CREDIT_NOTE',
                entityId: $cnId,
                oldValues: ['amount' => $existing['amount']],
                newValues: ['amount' => $computed['amount']],
                status: 'success',
                notes: "Updated draft Credit Note {$existing['credit_note_number']}"
            );

            return true;
        });
    }

    public function approveCreditNote(int $companyId, int $cnId, string $userName): bool
    {
        $cn = Database::selectOne("SELECT * FROM `credit_notes` WHERE id = ? AND company_id = ?", [$cnId, $companyId]);
        if (!$cn) {
            throw new ValidationException(['id' => 'Credit Note not found.']);
        }
        if (strtoupper((string)$cn['status']) !== 'DRAFT') {
            throw new ValidationException(['status' => 'Only DRAFT Credit Notes can be approved.']);
        }

        $now = date('Y-m-d H:i:s');
        Database::update('credit_notes', [
            'status' => 'APPROVED',
            'approved_by' => $userName,
            'approved_at' => $now,
            'updated_at' => $now,
        ], 'id = ? AND company_id = ?', [$cnId, $companyId]);

        AuditLogger::log(
            action: 'approve',
            module: 'sales',
            entityType: 'CREDIT_NOTE',
            entityId: $cnId,
            newValues: ['status' => 'APPROVED', 'approved_by' => $userName],
            status: 'success',
            notes: "Approved Credit Note {$cn['credit_note_number']}"
        );

        return true;
    }

    public function issueCreditNote(int $companyId, int $cnId, string $userName): bool
    {
        return Database::transaction(function () use ($companyId, $cnId, $userName) {
            $cn = Database::selectOne(
                "SELECT * FROM `credit_notes` WHERE id = ? AND company_id = ? FOR UPDATE",
                [$cnId, $companyId]
            );
            if (!$cn) {
                throw new ValidationException(['id' => 'Credit Note not found.']);
            }
            $st = strtoupper((string)$cn['status']);
            if ($st === 'ISSUED' || !empty($cn['journal_entry_id'])) {
                throw new ValidationException(['status' => 'Credit Note is already issued/posted. Duplicate posting is blocked.']);
            }
            if ($st === 'CANCELLED') {
                throw new ValidationException(['status' => 'Cancelled Credit Note cannot be issued.']);
            }

            $this->postCreditNoteEffects($companyId, $cnId, $userName);
            return true;
        });
    }

    protected function postCreditNoteEffects(int $companyId, int $cnId, string $userName): void
    {
        $cn = Database::selectOne("SELECT * FROM `credit_notes` WHERE id = ? AND company_id = ? FOR UPDATE", [$cnId, $companyId]);
        if (!$cn || !empty($cn['journal_entry_id'])) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $cnAmount = round((float)$cn['amount'], 2);
        $subTotal = round((float)$cn['sub_total'], 2);
        $totalTax = round((float)$cn['total_tax'], 2);
        $branchId = (int)($cn['branch_id'] ?? 1);
        $warehouseId = $this->resolveWarehouseId($companyId, $branchId, (int)($cn['warehouse_id'] ?? 0));
        $customerId = (int)$cn['customer_id'];
        $invoiceId = !empty($cn['invoice_id']) ? (int)$cn['invoice_id'] : 0;

        // 1. Adjust Invoice amount_due (preserving grand_total & amount_paid)
        $appliedToReceivable = 0.00;
        $excessAmount = $cnAmount;
        if ($invoiceId > 0) {
            $inv = Database::selectOne("SELECT id, grand_total, amount_paid, amount_due, status, payment_status FROM `invoices` WHERE id = ? AND company_id = ? FOR UPDATE", [$invoiceId, $companyId]);
            if ($inv) {
                $due = round((float)$inv['amount_due'], 2);
                $appliedToReceivable = round(min($due, $cnAmount), 2);
                $excessAmount = round(max(0.0, $cnAmount - $appliedToReceivable), 2);
                $newDue = round(max(0.0, $due - $appliedToReceivable), 2);

                $newPayStatus = 'UNPAID';
                if ($newDue <= 0.001) {
                    $newPayStatus = 'PAID';
                } elseif ((float)$inv['amount_paid'] > 0.001 || $appliedToReceivable > 0.001) {
                    $newPayStatus = 'PARTIAL';
                }

                Database::update('invoices', [
                    'amount_due' => $newDue,
                    'payment_status' => $newPayStatus,
                    'status' => $newPayStatus === 'PAID' ? 'PAID' : $inv['status'],
                    'updated_at' => $now,
                ], 'id = ? AND company_id = ?', [$invoiceId, $companyId]);
            }
        }

        // 2. Handle excess over open invoice due (Customer Credit or Cash/Bank Refund)
        $customerCreditId = null;
        $refundId = null;
        $refundAmount = 0.00;
        $settlementType = strtoupper((string)($cn['settlement_type'] ?? 'RECEIVABLE_ADJUSTMENT'));

        if ($settlementType === 'REFUND') {
            $refundAmount = $excessAmount > 0.001 ? $excessAmount : ($appliedToReceivable <= 0.001 ? $cnAmount : 0.00);
            if ($refundAmount > 0.001) {
                $refundNo = 'RFN-CN-' . date('Ymd') . '-' . rand(100, 999);
                $mode = !empty($cn['refund_mode']) ? (string)$cn['refund_mode'] : 'BANK_TRANSFER';
                $refundId = (int)Database::insert('payment_refunds', [
                    'company_id' => $companyId,
                    'branch_id' => $branchId > 0 ? $branchId : null,
                    'financial_year' => $this->getFinancialYear((string)$cn['credit_note_date']),
                    'refund_number' => $refundNo,
                    'payment_id' => null,
                    'party_type' => 'CUSTOMER',
                    'party_id' => $customerId,
                    'amount' => $refundAmount,
                    'refund_date' => $cn['credit_note_date'],
                    'refund_mode' => $mode,
                    'payment_mode' => $mode,
                    'reference_no' => $cn['refund_reference'] ?: $cn['credit_note_number'],
                    'reason' => "Refund for Credit Note {$cn['credit_note_number']}",
                    'status' => 'POSTED',
                    'created_by' => $userName,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        } elseif ($excessAmount > 0.001 || $settlementType === 'CUSTOMER_CREDIT') {
            $creditAmt = $excessAmount > 0.001 ? $excessAmount : 0.00;
            if ($creditAmt > 0.001) {
                $customerCreditId = (int)Database::insert('customer_credits', [
                    'company_id' => $companyId,
                    'branch_id' => $branchId > 0 ? $branchId : null,
                    'customer_id' => $customerId,
                    'credit_type' => 'CREDIT_NOTE',
                    'source_id' => $cnId,
                    'amount' => $creditAmt,
                    'applied_amount' => 0.00,
                    'remaining_amount' => $creditAmt,
                    'status' => 'ACTIVE',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 3. Adjust customer current_balance
        $cust = Database::selectOne("SELECT current_balance FROM `customers` WHERE id = ? AND company_id = ?", [$customerId, $companyId]);
        if ($cust) {
            $netReduction = $cnAmount - $refundAmount;
            $newBal = round((float)$cust['current_balance'] - $netReduction, 2);
            Database::update('customers', ['current_balance' => $newBal, 'updated_at' => $now], 'id = ? AND company_id = ?', [$customerId, $companyId]);
        }

        // 4. Inventory restock for RESALEABLE returned items
        $items = Database::select("SELECT * FROM `credit_note_items` WHERE credit_note_id = ? AND company_id = ?", [$cnId, $companyId]);
        if (strtoupper((string)($cn['note_type'] ?? 'RETURN')) === 'RETURN' && $warehouseId > 0) {
            foreach ($items as $item) {
                $qty = round((float)$item['quantity'], 3);
                $cond = strtoupper((string)($item['return_condition'] ?? 'RESALEABLE'));
                if ($qty > 0.0001 && (int)$item['product_id'] > 0 && $cond === 'RESALEABLE') {
                    $this->adjustStock(
                        $companyId,
                        $branchId,
                        $warehouseId,
                        (int)$item['product_id'],
                        $qty,
                        'IN',
                        'SALES_RETURN',
                        'CREDIT_NOTE',
                        $cnId,
                        (string)$cn['credit_note_number'],
                        (string)$cn['credit_note_date'],
                        (float)$item['unit_price'],
                        "Sales return restock via {$cn['credit_note_number']}",
                        $userName
                    );
                    Database::update('credit_note_items', ['restock_qty' => $qty, 'updated_at' => $now], 'id = ?', [$item['id']]);
                }
            }
        }

        // 5. Post balanced Journal Entry
        $journalId = $this->postCreditNoteJournal($companyId, $branchId, $cn, $subTotal, $totalTax, $cnAmount, $refundAmount, $userName);

        // 6. Mark ISSUED
        Database::update('credit_notes', [
            'status' => 'ISSUED',
            'refund_amount' => $refundAmount,
            'journal_entry_id' => $journalId,
            'customer_credit_id' => $customerCreditId,
            'refund_id' => $refundId,
            'issued_by' => $userName,
            'issued_at' => $now,
            'approved_by' => $cn['approved_by'] ?: $userName,
            'approved_at' => $cn['approved_at'] ?: $now,
            'updated_at' => $now,
        ], 'id = ? AND company_id = ?', [$cnId, $companyId]);
    }

    public function cancelCreditNote(int $companyId, int $cnId, string $reason, string $userName): bool
    {
        return Database::transaction(function () use ($companyId, $cnId, $reason, $userName) {
            $cn = Database::selectOne("SELECT * FROM `credit_notes` WHERE id = ? AND company_id = ? FOR UPDATE", [$cnId, $companyId]);
            if (!$cn) {
                throw new ValidationException(['id' => 'Credit Note not found.']);
            }
            if (strtoupper((string)$cn['status']) === 'CANCELLED') {
                throw new ValidationException(['status' => 'Credit Note is already cancelled.']);
            }

            $now = date('Y-m-d H:i:s');
            if (strtoupper((string)$cn['status']) === 'ISSUED') {
                $cnAmount = round((float)$cn['amount'], 2);
                $refundAmount = round((float)($cn['refund_amount'] ?? 0), 2);
                $appliedToReceivable = round($cnAmount - $refundAmount, 2);

                // Reverse customer_credit if any
                if (!empty($cn['customer_credit_id'])) {
                    $cc = Database::selectOne("SELECT * FROM `customer_credits` WHERE id = ?", [(int)$cn['customer_credit_id']]);
                    if ($cc) {
                        $appliedToReceivable = round(max(0.0, $cnAmount - (float)$cc['amount'] - $refundAmount), 2);
                        Database::update('customer_credits', ['status' => 'CANCELLED', 'remaining_amount' => 0.00, 'updated_at' => $now], 'id = ?', [$cc['id']]);
                    }
                }

                // Reverse payment_refund if any
                if (!empty($cn['refund_id'])) {
                    Database::update('payment_refunds', ['status' => 'CANCELLED', 'updated_at' => $now], 'id = ?', [(int)$cn['refund_id']]);
                }

                // Restore invoice amount_due
                if (!empty($cn['invoice_id']) && $appliedToReceivable > 0.001) {
                    $inv = Database::selectOne("SELECT id, grand_total, amount_paid, amount_due FROM `invoices` WHERE id = ? FOR UPDATE", [(int)$cn['invoice_id']]);
                    if ($inv) {
                        $newDue = round(min((float)$inv['grand_total'] - (float)$inv['amount_paid'], (float)$inv['amount_due'] + $appliedToReceivable), 2);
                        $newPayStatus = $newDue <= 0.001 ? 'PAID' : ((float)$inv['amount_paid'] > 0.001 ? 'PARTIAL' : 'UNPAID');
                        Database::update('invoices', [
                            'amount_due' => $newDue,
                            'payment_status' => $newPayStatus,
                            'status' => $newPayStatus === 'PAID' ? 'PAID' : ($newPayStatus === 'PARTIAL' ? 'PARTIAL' : 'UNPAID'),
                            'updated_at' => $now,
                        ], 'id = ?', [$inv['id']]);
                    }
                }

                // Restore customer balance
                $cust = Database::selectOne("SELECT current_balance FROM `customers` WHERE id = ?", [(int)$cn['customer_id']]);
                if ($cust) {
                    $netRestore = $cnAmount - $refundAmount;
                    Database::update('customers', ['current_balance' => round((float)$cust['current_balance'] + $netRestore, 2), 'updated_at' => $now], 'id = ?', [(int)$cn['customer_id']]);
                }

                // Reverse stock restocks
                $branchId = (int)($cn['branch_id'] ?? 1);
                $warehouseId = $this->resolveWarehouseId($companyId, $branchId, (int)($cn['warehouse_id'] ?? 0));
                $items = Database::select("SELECT * FROM `credit_note_items` WHERE credit_note_id = ? AND restock_qty > 0", [$cnId]);
                if ($warehouseId > 0) {
                    foreach ($items as $item) {
                        $this->adjustStock(
                            $companyId,
                            $branchId,
                            $warehouseId,
                            (int)$item['product_id'],
                            (float)$item['restock_qty'],
                            'OUT',
                            'SALES_RETURN_REVERSAL',
                            'CREDIT_NOTE_CANCEL',
                            $cnId,
                            (string)$cn['credit_note_number'],
                            date('Y-m-d'),
                            (float)$item['unit_price'],
                            "Reversal of cancelled Credit Note {$cn['credit_note_number']}",
                            $userName
                        );
                    }
                }

                // Reverse journal entry
                if (!empty($cn['journal_entry_id'])) {
                    $this->reverseJournalEntry($companyId, (int)$cn['journal_entry_id'], "Cancellation of Credit Note {$cn['credit_note_number']}: {$reason}", $userName);
                }
            }

            Database::update('credit_notes', [
                'status' => 'CANCELLED',
                'cancelled_by' => $userName,
                'cancelled_at' => $now,
                'cancellation_reason' => $reason ?: 'Cancelled by user',
                'updated_at' => $now,
            ], 'id = ? AND company_id = ?', [$cnId, $companyId]);

            AuditLogger::log(
                action: 'cancel',
                module: 'sales',
                entityType: 'CREDIT_NOTE',
                entityId: $cnId,
                newValues: ['status' => 'CANCELLED', 'reason' => $reason],
                status: 'success',
                notes: "Cancelled Credit Note {$cn['credit_note_number']}: {$reason}"
            );

            return true;
        });
    }

    // =========================================================================
    // 3. DEBIT NOTE LIFECYCLE (PURCHASE RETURNS & ADJUSTMENTS)
    // =========================================================================

    public function createDebitNote(int $companyId, array $data, string $userName, bool $canApprove = true): int
    {
        $purchaseId = (int)($data['purchase_id'] ?? 0);
        if ($purchaseId <= 0 && !empty($data['purchase_number'])) {
            $pLookup = Database::selectOne(
                "SELECT id FROM `purchases` WHERE purchase_number = ? AND company_id = ? AND deleted_at IS NULL LIMIT 1",
                [trim((string)$data['purchase_number']), $companyId]
            );
            $purchaseId = $pLookup ? (int)$pLookup['id'] : 0;
        }
        if ($purchaseId <= 0) {
            throw new ValidationException(['purchase_id' => 'Every Debit Note must be linked to an original Purchase Bill.']);
        }

        $purchase = $this->getPurchaseForDebitNote($companyId, $purchaseId);
        if (!$purchase) {
            throw new ValidationException(['purchase_id' => 'Original Purchase Bill not found.']);
        }

        $noteType = strtoupper(trim((string)($data['note_type'] ?? 'RETURN')));
        if (!in_array($noteType, ['RETURN', 'PRICE_ADJUSTMENT', 'QUANTITY_ADJUSTMENT'], true)) {
            $noteType = 'RETURN';
        }

        $requestedStatus = strtoupper(trim((string)($data['status'] ?? ($canApprove ? 'ISSUED' : 'DRAFT'))));
        if (!in_array($requestedStatus, ['DRAFT', 'APPROVED', 'ISSUED'], true)) {
            $requestedStatus = $canApprove ? 'ISSUED' : 'DRAFT';
        }
        if (!$canApprove && $requestedStatus !== 'DRAFT') {
            $requestedStatus = 'DRAFT';
        }

        $settlementType = strtoupper(trim((string)($data['settlement_type'] ?? 'PAYABLE_ADJUSTMENT')));
        if (!in_array($settlementType, ['PAYABLE_ADJUSTMENT', 'SUPPLIER_CREDIT', 'REFUND'], true)) {
            $settlementType = 'PAYABLE_ADJUSTMENT';
        }

        $computed = $this->computeDebitNoteTotals($purchase, $noteType, $data);
        if ($computed['amount'] <= 0.001) {
            throw new ValidationException(['amount' => 'Debit Note total amount must be greater than zero.']);
        }
        if ($computed['amount'] > ($purchase['remaining_debit_limit'] + 0.01)) {
            throw new ValidationException([
                'amount' => sprintf(
                    'Debit Note amount (₹%s) exceeds remaining permitted bill limit (₹%s).',
                    number_format($computed['amount'], 2),
                    number_format($purchase['remaining_debit_limit'], 2)
                )
            ]);
        }

        $branchId = !empty($data['branch_id']) ? (int)$data['branch_id'] : (int)($purchase['branch_id'] ?? Session::getBranchId() ?? 1);
        $warehouseId = !empty($data['warehouse_id']) ? (int)$data['warehouse_id'] : $this->resolveWarehouseId($companyId, $branchId, (int)($purchase['warehouse_id'] ?? 0));
        $dnDate = !empty($data['debit_note_date']) ? (string)$data['debit_note_date'] : date('Y-m-d');
        $dnNumber = trim((string)($data['debit_note_number'] ?? ''));
        if ($dnNumber === '') {
            $dnNumber = $this->generateNoteNumber($companyId, 'debit_notes', 'debit_note_number', 'DN');
        }
        $reason = trim((string)($data['reason'] ?? ($noteType === 'RETURN' ? 'Goods Damaged / Returned to Supplier' : 'Supplier Price / Quantity Adjustment')));
        $notes = trim((string)($data['notes'] ?? ''));

        return Database::transaction(function () use (
            $companyId, $branchId, $warehouseId, $purchase, $dnNumber, $dnDate,
            $noteType, $settlementType, $data, $computed, $reason, $notes, $requestedStatus, $userName
        ) {
            $now = date('Y-m-d H:i:s');
            $dnId = (int)Database::insert('debit_notes', [
                'company_id' => $companyId,
                'branch_id' => $branchId > 0 ? $branchId : null,
                'warehouse_id' => $warehouseId > 0 ? $warehouseId : null,
                'supplier_id' => (int)$purchase['supplier_id'],
                'purchase_id' => (int)$purchase['id'],
                'debit_note_number' => $dnNumber,
                'debit_note_date' => $dnDate,
                'original_purchase_number' => $purchase['purchase_number'],
                'note_type' => $noteType,
                'sub_total' => $computed['sub_total'],
                'total_tax' => $computed['total_tax'],
                'cgst_reversal' => $computed['cgst_reversal'],
                'sgst_reversal' => $computed['sgst_reversal'],
                'igst_reversal' => $computed['igst_reversal'],
                'amount' => $computed['amount'],
                'reason' => $reason,
                'status' => $requestedStatus === 'ISSUED' ? 'APPROVED' : $requestedStatus,
                'settlement_type' => $settlementType,
                'refund_mode' => $settlementType === 'REFUND' ? trim((string)($data['refund_mode'] ?? 'BANK_TRANSFER')) : null,
                'refund_reference' => $settlementType === 'REFUND' ? trim((string)($data['refund_reference'] ?? '')) : null,
                'refund_amount' => 0.00,
                'notes' => $notes,
                'approved_by' => in_array($requestedStatus, ['APPROVED', 'ISSUED'], true) ? $userName : null,
                'approved_at' => in_array($requestedStatus, ['APPROVED', 'ISSUED'], true) ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($computed['items'] as $item) {
                Database::insert('debit_note_items', [
                    'company_id' => $companyId,
                    'debit_note_id' => $dnId,
                    'purchase_item_id' => $item['purchase_item_id'],
                    'product_id' => $item['product_id'],
                    'item_name' => $item['item_name'],
                    'hsn_sac' => $item['hsn_sac'],
                    'quantity' => $item['quantity'],
                    'return_condition' => $item['return_condition'],
                    'stock_reduced_qty' => 0.000,
                    'unit' => $item['unit'],
                    'unit_price' => $item['unit_price'],
                    'discount_rate' => $item['discount_rate'],
                    'discount_amount' => $item['discount_amount'],
                    'taxable_value' => $item['taxable_value'],
                    'gst_rate' => $item['gst_rate'],
                    'cgst_rate' => $item['cgst_rate'],
                    'cgst_amount' => $item['cgst_amount'],
                    'sgst_rate' => $item['sgst_rate'],
                    'sgst_amount' => $item['sgst_amount'],
                    'igst_rate' => $item['igst_rate'],
                    'igst_amount' => $item['igst_amount'],
                    'amount' => $item['amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($requestedStatus === 'ISSUED') {
                $this->postDebitNoteEffects($companyId, $dnId, $userName);
            }

            AuditLogger::log(
                action: 'create',
                module: 'procurement',
                entityType: 'DEBIT_NOTE',
                entityId: $dnId,
                newValues: [
                    'debit_note_number' => $dnNumber,
                    'purchase_id' => $purchase['id'],
                    'amount' => $computed['amount'],
                    'status' => $requestedStatus,
                    'note_type' => $noteType,
                    'settlement_type' => $settlementType,
                ],
                status: 'success',
                notes: "Created Debit Note {$dnNumber} ({$requestedStatus}) against Purchase Bill {$purchase['purchase_number']}"
            );

            return $dnId;
        });
    }

    public function approveDebitNote(int $companyId, int $dnId, string $userName): bool
    {
        $dn = Database::selectOne("SELECT * FROM `debit_notes` WHERE id = ? AND company_id = ?", [$dnId, $companyId]);
        if (!$dn) {
            throw new ValidationException(['id' => 'Debit Note not found.']);
        }
        if (strtoupper((string)$dn['status']) !== 'DRAFT') {
            throw new ValidationException(['status' => 'Only DRAFT Debit Notes can be approved.']);
        }

        $now = date('Y-m-d H:i:s');
        Database::update('debit_notes', [
            'status' => 'APPROVED',
            'approved_by' => $userName,
            'approved_at' => $now,
            'updated_at' => $now,
        ], 'id = ? AND company_id = ?', [$dnId, $companyId]);

        AuditLogger::log(
            action: 'approve',
            module: 'procurement',
            entityType: 'DEBIT_NOTE',
            entityId: $dnId,
            newValues: ['status' => 'APPROVED', 'approved_by' => $userName],
            status: 'success',
            notes: "Approved Debit Note {$dn['debit_note_number']}"
        );

        return true;
    }

    public function issueDebitNote(int $companyId, int $dnId, string $userName): bool
    {
        return Database::transaction(function () use ($companyId, $dnId, $userName) {
            $dn = Database::selectOne("SELECT * FROM `debit_notes` WHERE id = ? AND company_id = ? FOR UPDATE", [$dnId, $companyId]);
            if (!$dn) {
                throw new ValidationException(['id' => 'Debit Note not found.']);
            }
            $st = strtoupper((string)$dn['status']);
            if ($st === 'ISSUED' || !empty($dn['journal_entry_id'])) {
                throw new ValidationException(['status' => 'Debit Note is already issued/posted. Duplicate posting is blocked.']);
            }
            if ($st === 'CANCELLED') {
                throw new ValidationException(['status' => 'Cancelled Debit Note cannot be issued.']);
            }

            $this->postDebitNoteEffects($companyId, $dnId, $userName);
            return true;
        });
    }

    protected function postDebitNoteEffects(int $companyId, int $dnId, string $userName): void
    {
        $dn = Database::selectOne("SELECT * FROM `debit_notes` WHERE id = ? AND company_id = ? FOR UPDATE", [$dnId, $companyId]);
        if (!$dn || !empty($dn['journal_entry_id'])) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $dnAmount = round((float)$dn['amount'], 2);
        $subTotal = round((float)$dn['sub_total'], 2);
        $totalTax = round((float)$dn['total_tax'], 2);
        $branchId = (int)($dn['branch_id'] ?? 1);
        $warehouseId = $this->resolveWarehouseId($companyId, $branchId, (int)($dn['warehouse_id'] ?? 0));
        $supplierId = (int)$dn['supplier_id'];
        $purchaseId = !empty($dn['purchase_id']) ? (int)$dn['purchase_id'] : 0;

        // 1. Adjust Purchase Bill amount_due (preserving grand_total & amount_paid)
        $appliedToPayable = 0.00;
        $excessAmount = $dnAmount;
        if ($purchaseId > 0) {
            $purch = Database::selectOne("SELECT id, grand_total, amount_paid, amount_due, status, payment_status FROM `purchases` WHERE id = ? AND company_id = ? FOR UPDATE", [$purchaseId, $companyId]);
            if ($purch) {
                $due = round((float)$purch['amount_due'], 2);
                $appliedToPayable = round(min($due, $dnAmount), 2);
                $excessAmount = round(max(0.0, $dnAmount - $appliedToPayable), 2);
                $newDue = round(max(0.0, $due - $appliedToPayable), 2);

                $newPayStatus = 'UNPAID';
                if ($newDue <= 0.001) {
                    $newPayStatus = 'PAID';
                } elseif ((float)$purch['amount_paid'] > 0.001 || $appliedToPayable > 0.001) {
                    $newPayStatus = 'PARTIAL';
                }

                Database::update('purchases', [
                    'amount_due' => $newDue,
                    'payment_status' => $newPayStatus,
                    'status' => $newPayStatus === 'PAID' ? 'PAID' : $purch['status'],
                    'updated_at' => $now,
                ], 'id = ? AND company_id = ?', [$purchaseId, $companyId]);
            }
        }

        // 2. Excess handling: Supplier Refund or Supplier Credit
        $supplierCreditId = null;
        $refundId = null;
        $refundAmount = 0.00;
        $settlementType = strtoupper((string)($dn['settlement_type'] ?? 'PAYABLE_ADJUSTMENT'));

        if ($settlementType === 'REFUND') {
            $refundAmount = $excessAmount > 0.001 ? $excessAmount : ($appliedToPayable <= 0.001 ? $dnAmount : 0.00);
            if ($refundAmount > 0.001) {
                $refundNo = 'RFN-DN-' . date('Ymd') . '-' . rand(100, 999);
                $mode = !empty($dn['refund_mode']) ? (string)$dn['refund_mode'] : 'BANK_TRANSFER';
                $refundId = (int)Database::insert('payment_refunds', [
                    'company_id' => $companyId,
                    'branch_id' => $branchId > 0 ? $branchId : null,
                    'financial_year' => $this->getFinancialYear((string)$dn['debit_note_date']),
                    'refund_number' => $refundNo,
                    'payment_id' => null,
                    'party_type' => 'SUPPLIER',
                    'party_id' => $supplierId,
                    'amount' => $refundAmount,
                    'refund_date' => $dn['debit_note_date'],
                    'refund_mode' => $mode,
                    'payment_mode' => $mode,
                    'reference_no' => $dn['refund_reference'] ?: $dn['debit_note_number'],
                    'reason' => "Supplier refund for Debit Note {$dn['debit_note_number']}",
                    'status' => 'POSTED',
                    'created_by' => $userName,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        } elseif ($excessAmount > 0.001 || $settlementType === 'SUPPLIER_CREDIT') {
            $creditAmt = $excessAmount > 0.001 ? $excessAmount : 0.00;
            if ($creditAmt > 0.001) {
                $supplierCreditId = (int)Database::insert('supplier_credits', [
                    'company_id' => $companyId,
                    'branch_id' => $branchId > 0 ? $branchId : null,
                    'supplier_id' => $supplierId,
                    'credit_type' => 'DEBIT_NOTE',
                    'source_id' => $dnId,
                    'amount' => $creditAmt,
                    'applied_amount' => 0.00,
                    'remaining_amount' => $creditAmt,
                    'status' => 'ACTIVE',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 3. Adjust supplier current_balance
        $supp = Database::selectOne("SELECT current_balance FROM `suppliers` WHERE id = ? AND company_id = ?", [$supplierId, $companyId]);
        if ($supp) {
            $netReduction = $dnAmount - $refundAmount;
            $newBal = round((float)$supp['current_balance'] - $netReduction, 2);
            Database::update('suppliers', ['current_balance' => $newBal, 'updated_at' => $now], 'id = ? AND company_id = ?', [$supplierId, $companyId]);
        }

        // 4. Inventory reduction when physical goods are returned
        $items = Database::select("SELECT * FROM `debit_note_items` WHERE debit_note_id = ? AND company_id = ?", [$dnId, $companyId]);
        if (strtoupper((string)($dn['note_type'] ?? 'RETURN')) === 'RETURN' && $warehouseId > 0) {
            foreach ($items as $item) {
                $qty = round((float)$item['quantity'], 3);
                if ($qty > 0.0001 && (int)$item['product_id'] > 0) {
                    $this->adjustStock(
                        $companyId,
                        $branchId,
                        $warehouseId,
                        (int)$item['product_id'],
                        $qty,
                        'OUT',
                        'PURCHASE_RETURN',
                        'DEBIT_NOTE',
                        $dnId,
                        (string)$dn['debit_note_number'],
                        (string)$dn['debit_note_date'],
                        (float)$item['unit_price'],
                        "Purchase return to supplier via {$dn['debit_note_number']}",
                        $userName
                    );
                    Database::update('debit_note_items', ['stock_reduced_qty' => $qty, 'updated_at' => $now], 'id = ?', [$item['id']]);
                }
            }
        }

        // 5. Post balanced Journal Entry
        $journalId = $this->postDebitNoteJournal($companyId, $branchId, $dn, $subTotal, $totalTax, $dnAmount, $refundAmount, $userName);

        // 6. Mark ISSUED
        Database::update('debit_notes', [
            'status' => 'ISSUED',
            'refund_amount' => $refundAmount,
            'journal_entry_id' => $journalId,
            'supplier_credit_id' => $supplierCreditId,
            'refund_id' => $refundId,
            'issued_by' => $userName,
            'issued_at' => $now,
            'approved_by' => $dn['approved_by'] ?: $userName,
            'approved_at' => $dn['approved_at'] ?: $now,
            'updated_at' => $now,
        ], 'id = ? AND company_id = ?', [$dnId, $companyId]);
    }

    public function cancelDebitNote(int $companyId, int $dnId, string $reason, string $userName): bool
    {
        return Database::transaction(function () use ($companyId, $dnId, $reason, $userName) {
            $dn = Database::selectOne("SELECT * FROM `debit_notes` WHERE id = ? AND company_id = ? FOR UPDATE", [$dnId, $companyId]);
            if (!$dn) {
                throw new ValidationException(['id' => 'Debit Note not found.']);
            }
            if (strtoupper((string)$dn['status']) === 'CANCELLED') {
                throw new ValidationException(['status' => 'Debit Note is already cancelled.']);
            }

            $now = date('Y-m-d H:i:s');
            if (strtoupper((string)$dn['status']) === 'ISSUED') {
                $dnAmount = round((float)$dn['amount'], 2);
                $refundAmount = round((float)($dn['refund_amount'] ?? 0), 2);
                $appliedToPayable = round($dnAmount - $refundAmount, 2);

                if (!empty($dn['supplier_credit_id'])) {
                    $sc = Database::selectOne("SELECT * FROM `supplier_credits` WHERE id = ?", [(int)$dn['supplier_credit_id']]);
                    if ($sc) {
                        $appliedToPayable = round(max(0.0, $dnAmount - (float)$sc['amount'] - $refundAmount), 2);
                        Database::update('supplier_credits', ['status' => 'CANCELLED', 'remaining_amount' => 0.00, 'updated_at' => $now], 'id = ?', [$sc['id']]);
                    }
                }
                if (!empty($dn['refund_id'])) {
                    Database::update('payment_refunds', ['status' => 'CANCELLED', 'updated_at' => $now], 'id = ?', [(int)$dn['refund_id']]);
                }

                if (!empty($dn['purchase_id']) && $appliedToPayable > 0.001) {
                    $purch = Database::selectOne("SELECT id, grand_total, amount_paid, amount_due FROM `purchases` WHERE id = ? FOR UPDATE", [(int)$dn['purchase_id']]);
                    if ($purch) {
                        $newDue = round(min((float)$purch['grand_total'] - (float)$purch['amount_paid'], (float)$purch['amount_due'] + $appliedToPayable), 2);
                        $newPayStatus = $newDue <= 0.001 ? 'PAID' : ((float)$purch['amount_paid'] > 0.001 ? 'PARTIAL' : 'UNPAID');
                        Database::update('purchases', [
                            'amount_due' => $newDue,
                            'payment_status' => $newPayStatus,
                            'status' => $newPayStatus === 'PAID' ? 'PAID' : ($newPayStatus === 'PARTIAL' ? 'PARTIAL' : 'UNPAID'),
                            'updated_at' => $now,
                        ], 'id = ?', [$purch['id']]);
                    }
                }

                $supp = Database::selectOne("SELECT current_balance FROM `suppliers` WHERE id = ?", [(int)$dn['supplier_id']]);
                if ($supp) {
                    $netRestore = $dnAmount - $refundAmount;
                    Database::update('suppliers', ['current_balance' => round((float)$supp['current_balance'] + $netRestore, 2), 'updated_at' => $now], 'id = ?', [(int)$dn['supplier_id']]);
                }

                $branchId = (int)($dn['branch_id'] ?? 1);
                $warehouseId = $this->resolveWarehouseId($companyId, $branchId, (int)($dn['warehouse_id'] ?? 0));
                $items = Database::select("SELECT * FROM `debit_note_items` WHERE debit_note_id = ? AND stock_reduced_qty > 0", [$dnId]);
                if ($warehouseId > 0) {
                    foreach ($items as $item) {
                        $this->adjustStock(
                            $companyId,
                            $branchId,
                            $warehouseId,
                            (int)$item['product_id'],
                            (float)$item['stock_reduced_qty'],
                            'IN',
                            'PURCHASE_RETURN_REVERSAL',
                            'DEBIT_NOTE_CANCEL',
                            $dnId,
                            (string)$dn['debit_note_number'],
                            date('Y-m-d'),
                            (float)$item['unit_price'],
                            "Reversal of cancelled Debit Note {$dn['debit_note_number']}",
                            $userName
                        );
                    }
                }

                if (!empty($dn['journal_entry_id'])) {
                    $this->reverseJournalEntry($companyId, (int)$dn['journal_entry_id'], "Cancellation of Debit Note {$dn['debit_note_number']}: {$reason}", $userName);
                }
            }

            Database::update('debit_notes', [
                'status' => 'CANCELLED',
                'cancelled_by' => $userName,
                'cancelled_at' => $now,
                'cancellation_reason' => $reason ?: 'Cancelled by user',
                'updated_at' => $now,
            ], 'id = ? AND company_id = ?', [$dnId, $companyId]);

            AuditLogger::log(
                action: 'cancel',
                module: 'procurement',
                entityType: 'DEBIT_NOTE',
                entityId: $dnId,
                newValues: ['status' => 'CANCELLED', 'reason' => $reason],
                status: 'success',
                notes: "Cancelled Debit Note {$dn['debit_note_number']}: {$reason}"
            );

            return true;
        });
    }

    // =========================================================================
    // 4. TAX, TOTALS, INVENTORY & JOURNAL HELPERS
    // =========================================================================

    private function computeCreditNoteTotals(array $invoice, string $noteType, array $data): array
    {
        $isIgst = !empty($invoice['is_igst']);
        $origItemsById = [];
        foreach ($invoice['items'] as $ii) {
            $origItemsById[(int)$ii['id']] = $ii;
        }

        $parsedItems = [];
        $rawItems = $data['items'] ?? [];
        if (is_array($rawItems) && !empty($rawItems)) {
            foreach ($rawItems as $row) {
                $qty = round((float)($row['quantity'] ?? 0), 3);
                $origItemId = (int)($row['invoice_item_id'] ?? 0);
                $origItem = $origItemsById[$origItemId] ?? null;

                if ($noteType === 'RETURN' && $qty <= 0.0001) {
                    continue;
                }
                if ($origItem) {
                    if ($noteType === 'RETURN' && $qty > ((float)$origItem['remaining_qty'] + 0.0001)) {
                        throw new ValidationException([
                            'items' => sprintf(
                                'Return quantity (%s) for %s exceeds remaining returnable quantity (%s).',
                                $qty,
                                $origItem['item_name'],
                                $origItem['remaining_qty']
                            )
                        ]);
                    }
                    $unitPrice = isset($row['unit_price']) && (float)$row['unit_price'] > 0
                        ? round((float)$row['unit_price'], 2)
                        : round((float)$origItem['unit_price'], 2);
                    if ($unitPrice > ((float)$origItem['unit_price'] + 0.01)) {
                        throw new ValidationException(['items' => "Adjusted price cannot exceed original invoice price for {$origItem['item_name']}."]);
                    }
                    $discRate = (float)($origItem['discount_rate'] ?? 0);
                    $gross = round($qty * $unitPrice, 2);
                    $discAmt = round($gross * ($discRate / 100), 2);
                    $taxable = round($gross - $discAmt, 2);
                    $gstRate = isset($row['gst_rate']) ? (float)$row['gst_rate'] : (float)($origItem['gst_rate'] ?? 18);
                    $taxSplit = $this->splitGst($taxable, $gstRate, $isIgst);

                    $cond = strtoupper(trim((string)($row['return_condition'] ?? ($noteType === 'RETURN' ? 'RESALEABLE' : 'NONE'))));
                    if (!in_array($cond, ['RESALEABLE', 'DAMAGED', 'NONE'], true)) {
                        $cond = 'RESALEABLE';
                    }

                    $parsedItems[] = [
                        'invoice_item_id' => $origItemId,
                        'product_id' => (int)$origItem['product_id'],
                        'item_name' => (string)$origItem['item_name'],
                        'hsn_sac' => (string)($origItem['hsn_sac'] ?? ''),
                        'quantity' => $qty,
                        'return_condition' => $cond,
                        'unit' => (string)($origItem['unit'] ?? 'Pcs'),
                        'unit_price' => $unitPrice,
                        'discount_rate' => $discRate,
                        'discount_amount' => $discAmt,
                        'taxable_value' => $taxable,
                        'gst_rate' => $gstRate,
                        'cgst_rate' => $taxSplit['cgst_rate'],
                        'cgst_amount' => $taxSplit['cgst_amount'],
                        'sgst_rate' => $taxSplit['sgst_rate'],
                        'sgst_amount' => $taxSplit['sgst_amount'],
                        'igst_rate' => $taxSplit['igst_rate'],
                        'igst_amount' => $taxSplit['igst_amount'],
                        'amount' => round($taxable + $taxSplit['total_tax'], 2),
                    ];
                }
            }
        }

        if (!empty($parsedItems)) {
            $subTotal = round(array_sum(array_column($parsedItems, 'taxable_value')), 2);
            $cgst = round(array_sum(array_column($parsedItems, 'cgst_amount')), 2);
            $sgst = round(array_sum(array_column($parsedItems, 'sgst_amount')), 2);
            $igst = round(array_sum(array_column($parsedItems, 'igst_amount')), 2);
            $totalTax = round($cgst + $sgst + $igst, 2);
            return [
                'items' => $parsedItems,
                'sub_total' => $subTotal,
                'total_tax' => $totalTax,
                'cgst_reversal' => $cgst,
                'sgst_reversal' => $sgst,
                'igst_reversal' => $igst,
                'amount' => round($subTotal + $totalTax, 2),
            ];
        }

        // Discount / Price Adjustment without item lines
        $taxable = round((float)($data['taxable_amount'] ?? $data['sub_total'] ?? 0), 2);
        $rate = (float)($data['gst_rate'] ?? 18);
        $split = $this->splitGst($taxable, $rate, $isIgst);
        return [
            'items' => [],
            'sub_total' => $taxable,
            'total_tax' => $split['total_tax'],
            'cgst_reversal' => $split['cgst_amount'],
            'sgst_reversal' => $split['sgst_amount'],
            'igst_reversal' => $split['igst_amount'],
            'amount' => round($taxable + $split['total_tax'], 2),
        ];
    }

    private function computeDebitNoteTotals(array $purchase, string $noteType, array $data): array
    {
        $isIgst = !empty($purchase['is_igst']);
        $origItemsById = [];
        foreach ($purchase['items'] as $pi) {
            $origItemsById[(int)$pi['id']] = $pi;
        }

        $parsedItems = [];
        $rawItems = $data['items'] ?? [];
        if (is_array($rawItems) && !empty($rawItems)) {
            foreach ($rawItems as $row) {
                $qty = round((float)($row['quantity'] ?? 0), 3);
                $origItemId = (int)($row['purchase_item_id'] ?? 0);
                $origItem = $origItemsById[$origItemId] ?? null;

                if ($noteType === 'RETURN' && $qty <= 0.0001) {
                    continue;
                }
                if ($origItem) {
                    if ($noteType === 'RETURN' && $qty > ((float)$origItem['remaining_qty'] + 0.0001)) {
                        throw new ValidationException([
                            'items' => sprintf(
                                'Return quantity (%s) for %s exceeds remaining returnable quantity (%s).',
                                $qty,
                                $origItem['item_name'],
                                $origItem['remaining_qty']
                            )
                        ]);
                    }
                    $unitPrice = isset($row['unit_price']) && (float)$row['unit_price'] > 0
                        ? round((float)$row['unit_price'], 2)
                        : round((float)$origItem['unit_price'], 2);
                    if ($unitPrice > ((float)$origItem['unit_price'] + 0.01)) {
                        throw new ValidationException(['items' => "Adjusted price cannot exceed original purchase price for {$origItem['item_name']}."]);
                    }
                    $discRate = (float)($origItem['discount_rate'] ?? 0);
                    $gross = round($qty * $unitPrice, 2);
                    $discAmt = round($gross * ($discRate / 100), 2);
                    $taxable = round($gross - $discAmt, 2);
                    $gstRate = isset($row['gst_rate']) ? (float)$row['gst_rate'] : (float)($origItem['gst_rate'] ?? 18);
                    $taxSplit = $this->splitGst($taxable, $gstRate, $isIgst);

                    $cond = strtoupper(trim((string)($row['return_condition'] ?? ($noteType === 'RETURN' ? 'RETURNED_TO_VENDOR' : 'NONE'))));
                    if (!in_array($cond, ['RETURNED_TO_VENDOR', 'DAMAGED_WRITEOFF', 'NONE'], true)) {
                        $cond = 'RETURNED_TO_VENDOR';
                    }

                    $parsedItems[] = [
                        'purchase_item_id' => $origItemId,
                        'product_id' => (int)$origItem['product_id'],
                        'item_name' => (string)$origItem['item_name'],
                        'hsn_sac' => (string)($origItem['hsn_sac'] ?? ''),
                        'quantity' => $qty,
                        'return_condition' => $cond,
                        'unit' => (string)($origItem['unit'] ?? 'Pcs'),
                        'unit_price' => $unitPrice,
                        'discount_rate' => $discRate,
                        'discount_amount' => $discAmt,
                        'taxable_value' => $taxable,
                        'gst_rate' => $gstRate,
                        'cgst_rate' => $taxSplit['cgst_rate'],
                        'cgst_amount' => $taxSplit['cgst_amount'],
                        'sgst_rate' => $taxSplit['sgst_rate'],
                        'sgst_amount' => $taxSplit['sgst_amount'],
                        'igst_rate' => $taxSplit['igst_rate'],
                        'igst_amount' => $taxSplit['igst_amount'],
                        'amount' => round($taxable + $taxSplit['total_tax'], 2),
                    ];
                }
            }
        }

        if (!empty($parsedItems)) {
            $subTotal = round(array_sum(array_column($parsedItems, 'taxable_value')), 2);
            $cgst = round(array_sum(array_column($parsedItems, 'cgst_amount')), 2);
            $sgst = round(array_sum(array_column($parsedItems, 'sgst_amount')), 2);
            $igst = round(array_sum(array_column($parsedItems, 'igst_amount')), 2);
            $totalTax = round($cgst + $sgst + $igst, 2);
            return [
                'items' => $parsedItems,
                'sub_total' => $subTotal,
                'total_tax' => $totalTax,
                'cgst_reversal' => $cgst,
                'sgst_reversal' => $sgst,
                'igst_reversal' => $igst,
                'amount' => round($subTotal + $totalTax, 2),
            ];
        }

        $taxable = round((float)($data['taxable_amount'] ?? $data['sub_total'] ?? $data['amount'] ?? 0), 2);
        $rate = (float)($data['gst_rate'] ?? 18);
        $split = $this->splitGst($taxable, $rate, $isIgst);
        return [
            'items' => [],
            'sub_total' => $taxable,
            'total_tax' => $split['total_tax'],
            'cgst_reversal' => $split['cgst_amount'],
            'sgst_reversal' => $split['sgst_amount'],
            'igst_reversal' => $split['igst_amount'],
            'amount' => round($taxable + $split['total_tax'], 2),
        ];
    }

    private function splitGst(float $taxable, float $gstRate, bool $isIgst): array
    {
        $totalTax = round(($taxable * $gstRate) / 100, 2);
        if ($isIgst) {
            return [
                'cgst_rate' => 0.00,
                'cgst_amount' => 0.00,
                'sgst_rate' => 0.00,
                'sgst_amount' => 0.00,
                'igst_rate' => $gstRate,
                'igst_amount' => $totalTax,
                'total_tax' => $totalTax,
            ];
        }
        $halfRate = round($gstRate / 2, 2);
        $cgst = round($totalTax / 2, 2);
        $sgst = round($totalTax - $cgst, 2);
        return [
            'cgst_rate' => $halfRate,
            'cgst_amount' => $cgst,
            'sgst_rate' => $halfRate,
            'sgst_amount' => $sgst,
            'igst_rate' => 0.00,
            'igst_amount' => 0.00,
            'total_tax' => $totalTax,
        ];
    }

    private function adjustStock(
        int $companyId,
        int $branchId,
        int $warehouseId,
        int $productId,
        float $qty,
        string $direction,
        string $movementType,
        string $refType,
        int $refId,
        string $refNumber,
        string $movementDate,
        float $unitCost,
        string $notes,
        string $userName
    ): void {
        $now = date('Y-m-d H:i:s');
        $bal = Database::selectOne(
            "SELECT * FROM `stock_balances` WHERE company_id = ? AND warehouse_id = ? AND product_id = ? FOR UPDATE",
            [$companyId, $warehouseId, $productId]
        );

        $currentQty = $bal ? (float)$bal['quantity'] : 0.0;
        $delta = $direction === 'IN' ? $qty : -$qty;
        $newQty = round(max(0.0, $currentQty + $delta), 3);

        $movementId = (int)Database::insert('stock_movements', [
            'company_id' => $companyId,
            'branch_id' => $branchId > 0 ? $branchId : null,
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'type' => $direction,
            'movement_type' => $movementType,
            'direction' => $direction,
            'quantity' => $qty,
            'balance_after' => $newQty,
            'unit_cost' => $unitCost,
            'total_cost' => round($qty * $unitCost, 2),
            'reference_type' => $refType,
            'reference_id' => $refId,
            'reference_number' => $refNumber,
            'movement_date' => $movementDate,
            'notes' => $notes,
            'created_by' => $userName,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($bal) {
            Database::update('stock_balances', [
                'quantity' => $newQty,
                'available_quantity' => round(max(0.0, $newQty - (float)$bal['reserved_quantity']), 3),
                'last_movement_id' => $movementId,
                'updated_at' => $now,
            ], 'id = ?', [$bal['id']]);
        } else {
            Database::insert('stock_balances', [
                'company_id' => $companyId,
                'branch_id' => $branchId > 0 ? $branchId : null,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'quantity' => $newQty,
                'reserved_quantity' => 0.000,
                'available_quantity' => $newQty,
                'in_transit_quantity' => 0.000,
                'last_movement_id' => $movementId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function postCreditNoteJournal(
        int $companyId,
        int $branchId,
        array $cn,
        float $subTotal,
        float $totalTax,
        float $totalAmount,
        float $refundAmount,
        string $userName
    ): ?int {
        $arAccId = $this->resolveAccountId($companyId, '100300', ['Receivable', 'Debtor']);
        $salesAccId = $this->resolveAccountId($companyId, '400100', ['Sales']);
        $gstOutAccId = $this->resolveAccountId($companyId, '200200', ['GST Output']);
        if (!$arAccId || !$salesAccId) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $journalNumber = 'JE-CN-' . date('Ymd') . '-' . rand(1000, 9999);
        $totalEntry = round($totalAmount + $refundAmount, 2);

        $journalId = (int)Database::insert('journal_entries', [
            'company_id' => $companyId,
            'branch_id' => $branchId > 0 ? $branchId : null,
            'financial_year' => $this->getFinancialYear((string)$cn['credit_note_date']),
            'entry_number' => $journalNumber,
            'journal_number' => $journalNumber,
            'entry_date' => $cn['credit_note_date'],
            'entry_type' => 'CREDIT_NOTE',
            'reference_type' => 'CREDIT_NOTE',
            'reference_id' => (string)$cn['id'],
            'narration' => "Sales Return / Credit Note {$cn['credit_note_number']} (Inv: {$cn['original_invoice_number']})",
            'total_debit' => $totalEntry,
            'total_credit' => $totalEntry,
            'status' => 'POSTED',
            'is_system_generated' => 1,
            'created_by' => $userName,
            'posted_by' => $userName,
            'posted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Dr Sales Revenue (or Sales Return)
        if ($subTotal > 0.001) {
            Database::insert('journal_entry_lines', [
                'company_id' => $companyId,
                'journal_entry_id' => $journalId,
                'account_id' => $salesAccId,
                'debit_amount' => $subTotal,
                'credit_amount' => 0.00,
                'description' => "Sales return / adjustment for {$cn['credit_note_number']}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        // Dr GST Output Payable
        if ($totalTax > 0.001 && $gstOutAccId) {
            Database::insert('journal_entry_lines', [
                'company_id' => $companyId,
                'journal_entry_id' => $journalId,
                'account_id' => $gstOutAccId,
                'debit_amount' => $totalTax,
                'credit_amount' => 0.00,
                'description' => "Output GST reversal for {$cn['credit_note_number']}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        // Cr Accounts Receivable
        Database::insert('journal_entry_lines', [
            'company_id' => $companyId,
            'journal_entry_id' => $journalId,
            'account_id' => $arAccId,
            'debit_amount' => 0.00,
            'credit_amount' => $totalAmount,
            'description' => "Customer receivable reduction for {$cn['credit_note_number']}",
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // If Refund disbursed: Dr Accounts Receivable, Cr Cash/Bank
        if ($refundAmount > 0.001) {
            $isCash = stripos((string)($cn['refund_mode'] ?? ''), 'Cash') !== false;
            $cashBankId = $this->resolveAccountId($companyId, $isCash ? '100100' : '100200', [$isCash ? 'Cash' : 'Bank']);
            if ($cashBankId) {
                Database::insert('journal_entry_lines', [
                    'company_id' => $companyId,
                    'journal_entry_id' => $journalId,
                    'account_id' => $arAccId,
                    'debit_amount' => $refundAmount,
                    'credit_amount' => 0.00,
                    'description' => "Customer refund settlement for {$cn['credit_note_number']}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                Database::insert('journal_entry_lines', [
                    'company_id' => $companyId,
                    'journal_entry_id' => $journalId,
                    'account_id' => $cashBankId,
                    'debit_amount' => 0.00,
                    'credit_amount' => $refundAmount,
                    'description' => "Refund paid via " . ($cn['refund_mode'] ?? 'BANK_TRANSFER'),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        return $journalId;
    }

    private function postDebitNoteJournal(
        int $companyId,
        int $branchId,
        array $dn,
        float $subTotal,
        float $totalTax,
        float $totalAmount,
        float $refundAmount,
        string $userName
    ): ?int {
        $apAccId = $this->resolveAccountId($companyId, '200100', ['Payable', 'Creditor']);
        $invAccId = $this->resolveAccountId($companyId, '100400', ['Inventory']);
        $gstInAccId = $this->resolveAccountId($companyId, '100500', ['GST Input']);
        if (!$apAccId || !$invAccId) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $journalNumber = 'JE-DN-' . date('Ymd') . '-' . rand(1000, 9999);
        $totalEntry = round($totalAmount + $refundAmount, 2);

        $journalId = (int)Database::insert('journal_entries', [
            'company_id' => $companyId,
            'branch_id' => $branchId > 0 ? $branchId : null,
            'financial_year' => $this->getFinancialYear((string)$dn['debit_note_date']),
            'entry_number' => $journalNumber,
            'journal_number' => $journalNumber,
            'entry_date' => $dn['debit_note_date'],
            'entry_type' => 'DEBIT_NOTE',
            'reference_type' => 'DEBIT_NOTE',
            'reference_id' => (string)$dn['id'],
            'narration' => "Purchase Return / Debit Note {$dn['debit_note_number']} (Bill: {$dn['original_purchase_number']})",
            'total_debit' => $totalEntry,
            'total_credit' => $totalEntry,
            'status' => 'POSTED',
            'is_system_generated' => 1,
            'created_by' => $userName,
            'posted_by' => $userName,
            'posted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Dr Accounts Payable
        Database::insert('journal_entry_lines', [
            'company_id' => $companyId,
            'journal_entry_id' => $journalId,
            'account_id' => $apAccId,
            'debit_amount' => $totalAmount,
            'credit_amount' => 0.00,
            'description' => "Supplier payable reduction for {$dn['debit_note_number']}",
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Cr Inventory Stock
        if ($subTotal > 0.001) {
            Database::insert('journal_entry_lines', [
                'company_id' => $companyId,
                'journal_entry_id' => $journalId,
                'account_id' => $invAccId,
                'debit_amount' => 0.00,
                'credit_amount' => $subTotal,
                'description' => "Purchase return / adjustment for {$dn['debit_note_number']}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Cr GST Input Credit
        if ($totalTax > 0.001 && $gstInAccId) {
            Database::insert('journal_entry_lines', [
                'company_id' => $companyId,
                'journal_entry_id' => $journalId,
                'account_id' => $gstInAccId,
                'debit_amount' => 0.00,
                'credit_amount' => $totalTax,
                'description' => "Input GST ITC reversal for {$dn['debit_note_number']}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // If Supplier Refund received: Dr Cash/Bank, Cr Accounts Payable
        if ($refundAmount > 0.001) {
            $isCash = stripos((string)($dn['refund_mode'] ?? ''), 'Cash') !== false;
            $cashBankId = $this->resolveAccountId($companyId, $isCash ? '100100' : '100200', [$isCash ? 'Cash' : 'Bank']);
            if ($cashBankId) {
                Database::insert('journal_entry_lines', [
                    'company_id' => $companyId,
                    'journal_entry_id' => $journalId,
                    'account_id' => $cashBankId,
                    'debit_amount' => $refundAmount,
                    'credit_amount' => 0.00,
                    'description' => "Supplier refund received via " . ($dn['refund_mode'] ?? 'BANK_TRANSFER'),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                Database::insert('journal_entry_lines', [
                    'company_id' => $companyId,
                    'journal_entry_id' => $journalId,
                    'account_id' => $apAccId,
                    'debit_amount' => 0.00,
                    'credit_amount' => $refundAmount,
                    'description' => "Supplier refund settlement for {$dn['debit_note_number']}",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        return $journalId;
    }

    private function reverseJournalEntry(int $companyId, int $origJournalId, string $reason, string $userName): void
    {
        $orig = Database::selectOne("SELECT * FROM `journal_entries` WHERE id = ? AND company_id = ?", [$origJournalId, $companyId]);
        if (!$orig || !empty($orig['reversal_journal_id'])) {
            return;
        }
        $lines = Database::select("SELECT * FROM `journal_entry_lines` WHERE journal_entry_id = ? AND company_id = ?", [$origJournalId, $companyId]);
        $now = date('Y-m-d H:i:s');
        $revNum = 'JE-REV-' . date('Ymd') . '-' . rand(1000, 9999);

        $revId = (int)Database::insert('journal_entries', [
            'company_id' => $companyId,
            'branch_id' => $orig['branch_id'],
            'financial_year' => $orig['financial_year'],
            'entry_number' => $revNum,
            'journal_number' => $revNum,
            'entry_date' => date('Y-m-d'),
            'entry_type' => 'REVERSAL',
            'reference_type' => $orig['reference_type'],
            'reference_id' => $orig['reference_id'],
            'narration' => $reason,
            'total_debit' => $orig['total_credit'],
            'total_credit' => $orig['total_debit'],
            'status' => 'POSTED',
            'is_system_generated' => 1,
            'original_journal_id' => $origJournalId,
            'reversal_reason' => $reason,
            'created_by' => $userName,
            'posted_by' => $userName,
            'posted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($lines as $l) {
            Database::insert('journal_entry_lines', [
                'company_id' => $companyId,
                'journal_entry_id' => $revId,
                'account_id' => $l['account_id'],
                'debit_amount' => $l['credit_amount'],
                'credit_amount' => $l['debit_amount'],
                'description' => 'Reversal: ' . ($l['description'] ?? ''),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Database::update('journal_entries', [
            'reversal_journal_id' => $revId,
            'reversed_by' => $userName,
            'reversed_at' => $now,
            'updated_at' => $now,
        ], 'id = ?', [$origJournalId]);
    }

    private function resolveAccountId(int $companyId, string $code, array $nameHints): ?int
    {
        $acc = Database::selectOne(
            "SELECT id FROM `chart_of_accounts` WHERE company_id = ? AND account_code = ? LIMIT 1",
            [$companyId, $code]
        );
        if ($acc) {
            return (int)$acc['id'];
        }
        foreach ($nameHints as $hint) {
            $acc = Database::selectOne(
                "SELECT id FROM `chart_of_accounts` WHERE company_id = ? AND account_name LIKE ? LIMIT 1",
                [$companyId, "%{$hint}%"]
            );
            if ($acc) {
                return (int)$acc['id'];
            }
        }
        return null;
    }

    private function resolveWarehouseId(int $companyId, int $branchId, int $preferredId = 0): int
    {
        if ($preferredId > 0) {
            return $preferredId;
        }
        $wh = Database::selectOne(
            "SELECT id FROM `warehouses` WHERE company_id = ? AND (branch_id = ? OR branch_id IS NULL) ORDER BY id ASC LIMIT 1",
            [$companyId, $branchId]
        );
        if (!$wh) {
            $wh = Database::selectOne("SELECT id FROM `warehouses` WHERE company_id = ? ORDER BY id ASC LIMIT 1", [$companyId]);
        }
        return $wh ? (int)$wh['id'] : 0;
    }

    private function generateNoteNumber(int $companyId, string $table, string $column, string $prefix): string
    {
        $year = date('Y');
        $latest = Database::selectOne(
            "SELECT `{$column}` AS num FROM `{$table}` WHERE company_id = ? AND `{$column}` LIKE '{$prefix}-{$year}-%' ORDER BY id DESC LIMIT 1",
            [$companyId]
        );
        $seq = 1;
        if ($latest && preg_match('/' . $prefix . '-\d{4}-(\d+)/', (string)$latest['num'], $m)) {
            $seq = (int)$m[1] + 1;
        }
        return sprintf('%s-%s-%04d', $prefix, $year, $seq);
    }

    private function getFinancialYear(string $date): string
    {
        $ts = strtotime($date) ?: time();
        $y = (int)date('Y', $ts);
        $m = (int)date('n', $ts);
        $start = $m >= 4 ? $y : $y - 1;
        return sprintf('%d-%02d', $start, ($start + 1) % 100);
    }
}
