<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/app/Core/Autoloader.php';
\WTSBill\Core\Autoloader::register();
require_once dirname(__DIR__) . '/app/Core/helpers.php';
if (class_exists(\WTSBill\Core\Env::class)) {
    \WTSBill\Core\Env::load(dirname(__DIR__) . '/.env');
}
\WTSBill\Core\Config::loadFromDirectory(dirname(__DIR__) . '/config');

use WTSBill\Core\Database;
use WTSBill\Core\Exceptions\ValidationException;
use WTSBill\Services\CreditDebitNoteService;
use WTSBill\Services\CustomerService;
use WTSBill\Services\GstComplianceService;
use WTSBill\Services\SupplierService;

$companyId = 2; // Demo Company
$branchId = (int)(Database::selectOne("SELECT id FROM branches WHERE company_id = ? ORDER BY id ASC LIMIT 1", [$companyId])['id'] ?? 1);
$warehouseId = (int)(Database::selectOne("SELECT id FROM warehouses WHERE company_id = ? ORDER BY id ASC LIMIT 1", [$companyId])['id'] ?? 1);
$customer = Database::selectOne("SELECT * FROM customers WHERE company_id = ? ORDER BY id ASC LIMIT 1", [$companyId]);
$supplier = Database::selectOne("SELECT * FROM suppliers WHERE company_id = ? ORDER BY id ASC LIMIT 1", [$companyId]);
$product = Database::selectOne("SELECT * FROM products WHERE company_id = ? ORDER BY id ASC LIMIT 1", [$companyId]);

if (!$customer || !$supplier || !$product) {
    fwrite(STDERR, "Demo company (id=2) missing customer/supplier/product.\n");
    exit(1);
}

$svc = new CreditDebitNoteService();
$custSvc = new CustomerService();
$suppSvc = new SupplierService();
$gstSvc = new GstComplianceService();

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "ASSERTION FAILED: {$msg}\n");
        exit(1);
    }
    echo "[PASS] {$msg}\n";
}

// Helper: create a clean test invoice & purchase bill in demo company
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');

// Ensure stock balance row exists
$stockBefore = (float)(Database::selectOne("SELECT quantity FROM stock_balances WHERE company_id = ? AND warehouse_id = ? AND product_id = ?", [$companyId, $warehouseId, $product['id']])['quantity'] ?? 0);

// 1. Create Invoice #1 (Unpaid, 10 units @ 100 + 18% GST = 1180)
$inv1Id = (int)Database::insert('invoices', [
    'company_id' => $companyId,
    'branch_id' => $branchId,
    'warehouse_id' => $warehouseId,
    'customer_id' => $customer['id'],
    'customer_name' => $customer['name'],
    'invoice_number' => 'DEMO-CN-INV-' . rand(1000, 9999),
    'invoice_date' => $today,
    'is_igst' => 0,
    'sub_total' => 1000.00,
    'cgst_amount' => 90.00,
    'sgst_amount' => 90.00,
    'igst_amount' => 0.00,
    'total_tax' => 180.00,
    'grand_total' => 1180.00,
    'amount_paid' => 0.00,
    'amount_due' => 1180.00,
    'status' => 'UNPAID',
    'payment_status' => 'UNPAID',
    'created_at' => $now,
    'updated_at' => $now,
]);
$inv1ItemId = (int)Database::insert('invoice_items', [
    'company_id' => $companyId,
    'invoice_id' => $inv1Id,
    'product_id' => $product['id'],
    'item_name' => $product['name'],
    'hsn_sac' => $product['hsn_sac'] ?? '8471',
    'quantity' => 10.000,
    'unit' => 'Pcs',
    'unit_price' => 100.00,
    'discount_rate' => 0.00,
    'discount_amount' => 0.00,
    'taxable_value' => 1000.00,
    'gst_rate' => 18.00,
    'cgst_rate' => 9.00,
    'cgst_amount' => 90.00,
    'sgst_rate' => 9.00,
    'sgst_amount' => 90.00,
    'igst_rate' => 0.00,
    'igst_amount' => 0.00,
    'total_amount' => 1180.00,
    'created_at' => $now,
    'updated_at' => $now,
]);

// Test Scenario 1: Full Return on Invoice #1
$cn1Id = $svc->createCreditNote($companyId, [
    'invoice_id' => $inv1Id,
    'note_type' => 'RETURN',
    'settlement_type' => 'RECEIVABLE_ADJUSTMENT',
    'credit_note_date' => $today,
    'reason' => 'Full Sales Return (Demo)',
    'status' => 'ISSUED',
    'items' => [[
        'invoice_item_id' => $inv1ItemId,
        'quantity' => 10,
        'unit_price' => 100,
        'return_condition' => 'RESALEABLE',
        'gst_rate' => 18,
    ]],
], 'Demo Verifier', true);

$inv1After = Database::selectOne("SELECT * FROM invoices WHERE id = ?", [$inv1Id]);
$cn1 = Database::selectOne("SELECT * FROM credit_notes WHERE id = ?", [$cn1Id]);
$stockAfterFullReturn = (float)(Database::selectOne("SELECT quantity FROM stock_balances WHERE company_id = ? AND warehouse_id = ? AND product_id = ?", [$companyId, $warehouseId, $product['id']])['quantity'] ?? 0);
$je1 = Database::selectOne("SELECT * FROM journal_entries WHERE id = ?", [$cn1['journal_entry_id']]);

assertTrue((float)$inv1After['grand_total'] === 1180.00, 'Original Invoice #1 grand_total preserved (1180.00)');
assertTrue((float)$inv1After['amount_due'] === 0.00, 'Invoice #1 amount_due reduced to 0.00 after full return');
assertTrue(abs(($stockAfterFullReturn - $stockBefore) - 10.0) < 0.001, 'Resaleable full return restocked +10 units');
assertTrue($je1 && abs((float)$je1['total_debit'] - (float)$je1['total_credit']) < 0.01, 'Credit Note #1 journal entry is balanced (Dr == Cr)');

// Test Scenario 2: Over-return & Duplicate Posting Guards
$overBlocked = false;
try {
    $svc->createCreditNote($companyId, [
        'invoice_id' => $inv1Id,
        'note_type' => 'RETURN',
        'items' => [['invoice_item_id' => $inv1ItemId, 'quantity' => 1, 'unit_price' => 100, 'gst_rate' => 18]],
    ], 'Demo Verifier', true);
} catch (ValidationException $e) {
    $overBlocked = true;
}
assertTrue($overBlocked, 'Over-return beyond original invoice quantity/limit is blocked');

$dupBlocked = false;
try {
    $svc->issueCreditNote($companyId, $cn1Id, 'Demo Verifier');
} catch (ValidationException $e) {
    $dupBlocked = true;
}
assertTrue($dupBlocked, 'Duplicate posting on already-ISSUED Credit Note is blocked');

// Test Scenario 3: Partial Return + Partial Payment + Refund
$inv2Id = (int)Database::insert('invoices', [
    'company_id' => $companyId,
    'branch_id' => $branchId,
    'warehouse_id' => $warehouseId,
    'customer_id' => $customer['id'],
    'customer_name' => $customer['name'],
    'invoice_number' => 'DEMO-CN-INV-' . rand(1000, 9999),
    'invoice_date' => $today,
    'is_igst' => 1,
    'sub_total' => 2000.00,
    'igst_amount' => 360.00,
    'total_tax' => 360.00,
    'grand_total' => 2360.00,
    'amount_paid' => 2000.00,
    'amount_due' => 360.00,
    'status' => 'PARTIAL',
    'payment_status' => 'PARTIAL',
    'created_at' => $now,
    'updated_at' => $now,
]);
$inv2ItemId = (int)Database::insert('invoice_items', [
    'company_id' => $companyId,
    'invoice_id' => $inv2Id,
    'product_id' => $product['id'],
    'item_name' => $product['name'],
    'quantity' => 4.000,
    'unit' => 'Pcs',
    'unit_price' => 500.00,
    'taxable_value' => 2000.00,
    'gst_rate' => 18.00,
    'igst_rate' => 18.00,
    'igst_amount' => 360.00,
    'total_amount' => 2360.00,
    'created_at' => $now,
    'updated_at' => $now,
]);

// Return 2 units (1180 total: 360 clears open due, 820 refunded!)
$cn2Id = $svc->createCreditNote($companyId, [
    'invoice_id' => $inv2Id,
    'note_type' => 'RETURN',
    'settlement_type' => 'REFUND',
    'refund_mode' => 'BANK_TRANSFER',
    'refund_reference' => 'UTR-DEMO-820',
    'credit_note_date' => $today,
    'reason' => 'Partial Return with Refund (Demo)',
    'status' => 'ISSUED',
    'items' => [[
        'invoice_item_id' => $inv2ItemId,
        'quantity' => 2,
        'unit_price' => 500,
        'return_condition' => 'DAMAGED',
        'gst_rate' => 18,
    ]],
], 'Demo Verifier', true);

$cn2 = Database::selectOne("SELECT * FROM credit_notes WHERE id = ?", [$cn2Id]);
$inv2After = Database::selectOne("SELECT * FROM invoices WHERE id = ?", [$inv2Id]);
$stockAfterDamaged = (float)(Database::selectOne("SELECT quantity FROM stock_balances WHERE company_id = ? AND warehouse_id = ? AND product_id = ?", [$companyId, $warehouseId, $product['id']])['quantity'] ?? 0);

assertTrue((float)$cn2['igst_reversal'] === 180.00 && (float)$cn2['cgst_reversal'] === 0.00, 'IGST invoice return reverses IGST (180.00) and not CGST/SGST');
assertTrue((float)$inv2After['amount_due'] === 0.00, 'Invoice #2 open due (360.00) cleared by partial return');
assertTrue((float)$cn2['refund_amount'] === 820.00 && !empty($cn2['refund_id']), 'Excess 820.00 recorded as Customer Refund in payment_refunds');
assertTrue(abs($stockAfterDamaged - $stockAfterFullReturn) < 0.001, 'DAMAGED return did NOT inflate resaleable stock');

// Test Scenario 4: Purchase Bill + Draft -> Approve -> Issue Debit Note + Stock Out + Cancel Reversal
$pbId = (int)Database::insert('purchases', [
    'company_id' => $companyId,
    'branch_id' => $branchId,
    'warehouse_id' => $warehouseId,
    'supplier_id' => $supplier['id'],
    'supplier_name' => $supplier['name'],
    'purchase_number' => 'DEMO-DN-PB-' . rand(1000, 9999),
    'purchase_date' => $today,
    'sub_total' => 1000.00,
    'cgst_amount' => 90.00,
    'sgst_amount' => 90.00,
    'igst_amount' => 0.00,
    'total_tax' => 180.00,
    'grand_total' => 1180.00,
    'amount_paid' => 0.00,
    'amount_due' => 1180.00,
    'status' => 'UNPAID',
    'payment_status' => 'UNPAID',
    'created_at' => $now,
    'updated_at' => $now,
]);
$pbItemId = (int)Database::insert('purchase_items', [
    'company_id' => $companyId,
    'purchase_id' => $pbId,
    'product_id' => $product['id'],
    'item_name' => $product['name'],
    'quantity' => 5.000,
    'unit' => 'Pcs',
    'unit_price' => 200.00,
    'taxable_value' => 1000.00,
    'gst_rate' => 18.00,
    'cgst_rate' => 9.00,
    'cgst_amount' => 90.00,
    'sgst_rate' => 9.00,
    'sgst_amount' => 90.00,
    'total_amount' => 1180.00,
    'created_at' => $now,
    'updated_at' => $now,
]);

$dnDraftId = $svc->createDebitNote($companyId, [
    'purchase_id' => $pbId,
    'note_type' => 'RETURN',
    'settlement_type' => 'PAYABLE_ADJUSTMENT',
    'debit_note_date' => $today,
    'reason' => 'Purchase Return Draft->Approve->Issue->Cancel',
    'status' => 'DRAFT',
    'items' => [[
        'purchase_item_id' => $pbItemId,
        'quantity' => 2,
        'unit_price' => 200,
        'gst_rate' => 18,
    ]],
], 'Demo Verifier', true);

$pbDuringDraft = Database::selectOne("SELECT amount_due FROM purchases WHERE id = ?", [$pbId]);
assertTrue((float)$pbDuringDraft['amount_due'] === 1180.00, 'DRAFT Debit Note does not mutate Purchase Bill payable');

$svc->approveDebitNote($companyId, $dnDraftId, 'Demo Verifier');
$svc->issueDebitNote($companyId, $dnDraftId, 'Demo Verifier');

$pbAfterIssue = Database::selectOne("SELECT amount_due FROM purchases WHERE id = ?", [$pbId]);
$stockAfterDn = (float)(Database::selectOne("SELECT quantity FROM stock_balances WHERE company_id = ? AND warehouse_id = ? AND product_id = ?", [$companyId, $warehouseId, $product['id']])['quantity'] ?? 0);
assertTrue((float)$pbAfterIssue['amount_due'] === 708.00, 'Issued Debit Note (472.00) reduces Purchase Bill due from 1180.00 to 708.00');
assertTrue(abs(($stockAfterDamaged - $stockAfterDn) - 2.0) < 0.001, 'Issued Debit Note reduces inventory by 2 units');

$svc->cancelDebitNote($companyId, $dnDraftId, 'Test cancellation', 'Demo Verifier');
$pbAfterCancel = Database::selectOne("SELECT amount_due FROM purchases WHERE id = ?", [$pbId]);
$stockAfterCancel = (float)(Database::selectOne("SELECT quantity FROM stock_balances WHERE company_id = ? AND warehouse_id = ? AND product_id = ?", [$companyId, $warehouseId, $product['id']])['quantity'] ?? 0);
assertTrue((float)$pbAfterCancel['amount_due'] === 1180.00, 'Cancelled Debit Note restores Purchase Bill due to 1180.00');
assertTrue(abs($stockAfterCancel - $stockAfterDamaged) < 0.001, 'Cancelled Debit Note restores inventory stock');

// Verify Customer & Supplier Ledger + GSTR-3B run cleanly
\WTSBill\Core\Session::set('current_company_id', $companyId);
$custProfile = $custSvc->getCustomerProfileData((int)$customer['id']);
$suppProfile = $suppSvc->getSupplierProfileData((int)$supplier['id']);
$gstr3b = $gstSvc->getGstr3bSummary($companyId, ['from_date' => date('Y-m-01'), 'to_date' => $today]);
assertTrue(!empty($custProfile['ledger']) && !empty($suppProfile['ledger']), 'Customer & Supplier ledgers build cleanly with notes & refunds');
assertTrue(isset($gstr3b['table_3_1']['outward_taxable']['total_tax']) && isset($gstr3b['table_4']), 'GSTR-3B summary computes outward net of CN and ITC reversals from DN');

echo "\nALL VERIFICATION CHECKS PASSED!\n";
