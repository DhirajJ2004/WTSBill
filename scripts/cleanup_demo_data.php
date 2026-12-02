<?php

declare(strict_types=1);

/**
 * WTSBill ERP — Safe Demo Dataset Cleanup Script.
 * Removes ONLY the dedicated Demo Company ('DEMO Enterprise Solutions Pvt Ltd')
 * and its scoped records in dependency order. Never touches real company data.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$pdo = new PDO('mysql:host=127.0.0.1;dbname=wtsbill_db;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$targetCid = 0;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--company=')) {
        $targetCid = (int)substr($arg, 10);
    }
}

if ($targetCid === 1) {
    $pdo->beginTransaction();
    try {
        $pdo->exec("DELETE FROM payment_allocations WHERE company_id = 1 AND payment_id IN (SELECT id FROM payments WHERE company_id = 1 AND (payment_number LIKE 'DEMO-PAY-%' OR payment_number LIKE 'DEMO-RCP-%'))");
        $pdo->exec("DELETE FROM payments WHERE company_id = 1 AND (payment_number LIKE 'DEMO-PAY-%' OR payment_number LIKE 'DEMO-RCP-%')");
        $pdo->exec("DELETE FROM journal_entry_lines WHERE company_id = 1 AND journal_entry_id IN (SELECT id FROM journal_entries WHERE company_id = 1 AND entry_number LIKE 'DEMO-JE-%')");
        $pdo->exec("DELETE FROM journal_entries WHERE company_id = 1 AND entry_number LIKE 'DEMO-JE-%'");
        $pdo->exec("DELETE FROM stock_movements WHERE company_id = 1 AND (reference_number LIKE 'DEMO-%' OR created_by = 'DemoSeeder')");
        $pdo->exec("DELETE FROM delivery_challans WHERE company_id = 1 AND challan_number LIKE 'DEMO-DC-%'");
        $pdo->exec("DELETE FROM credit_notes WHERE company_id = 1 AND credit_note_number LIKE 'DEMO-CN-%'");
        $pdo->exec("DELETE FROM debit_notes WHERE company_id = 1 AND debit_note_number LIKE 'DEMO-DN-%'");
        $pdo->exec("DELETE FROM invoice_items WHERE company_id = 1 AND invoice_id IN (SELECT id FROM invoices WHERE company_id = 1 AND invoice_number LIKE 'DEMO-INV-%')");
        $pdo->exec("DELETE FROM invoices WHERE company_id = 1 AND invoice_number LIKE 'DEMO-INV-%'");
        $pdo->exec("DELETE FROM purchase_items WHERE company_id = 1 AND purchase_id IN (SELECT id FROM purchases WHERE company_id = 1 AND purchase_number LIKE 'DEMO-PUR-%')");
        $pdo->exec("DELETE FROM purchases WHERE company_id = 1 AND purchase_number LIKE 'DEMO-PUR-%'");
        $pdo->exec("DELETE FROM quotation_items WHERE company_id = 1 AND quotation_id IN (SELECT id FROM quotations WHERE company_id = 1 AND quotation_number LIKE 'DEMO-QTN-%')");
        $pdo->exec("DELETE FROM quotations WHERE company_id = 1 AND quotation_number LIKE 'DEMO-QTN-%'");
        $pdo->exec("DELETE FROM expenses WHERE company_id = 1 AND expense_number LIKE 'DEMO-EXP-%'");
        $pdo->exec("DELETE FROM expense_categories WHERE company_id = 1 AND name LIKE 'DEMO %'");
        $pdo->exec("DELETE FROM products WHERE company_id = 1 AND sku LIKE 'DEMO-SKU-%'");
        $pdo->exec("DELETE FROM categories WHERE company_id = 1 AND code LIKE 'DEMO-CAT-%'");
        $pdo->exec("DELETE FROM parties WHERE company_id = 1 AND party_code LIKE 'DEMO-PRT-%'");
        $pdo->exec("DELETE FROM customers WHERE company_id = 1 AND name LIKE 'Demo Customer %'");
        $pdo->exec("DELETE FROM suppliers WHERE company_id = 1 AND name LIKE 'Demo Supplier %'");
        $pdo->exec("DELETE FROM chart_of_accounts WHERE company_id = 1 AND account_name LIKE 'DEMO %'");
        $pdo->exec("DELETE FROM warehouses WHERE company_id = 1 AND code LIKE 'DEMO-WH%'");
        $pdo->exec("DELETE FROM branches WHERE company_id = 1 AND code = 'DEMO-PNQ2'");
        $pdo->commit();
        echo "SUCCESS: Safely removed DEMO-* records from company_id=1.\n";
    } catch (\Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "CLEANUP ERROR: " . $e->getMessage() . "\n");
        exit(1);
    }
    exit(0);
}

$demo = $pdo->query("SELECT id FROM companies WHERE name = 'DEMO Enterprise Solutions Pvt Ltd' LIMIT 1")->fetch();
if (!$demo) {
    echo "No demo company found. Nothing to clean up.\n";
    exit(0);
}

$cid = (int)$demo['id'];
$pdo->beginTransaction();

try {
    $tablesInOrder = [
        'payment_allocations',
        'payments',
        'journal_entry_lines',
        'journal_entries',
        'stock_movements',
        'delivery_challans',
        'credit_notes',
        'debit_notes',
        'invoice_items',
        'invoices',
        'purchase_items',
        'purchases',
        'quotation_items',
        'quotations',
        'expenses',
        'expense_categories',
        'products',
        'categories',
        'customers',
        'suppliers',
        'chart_of_accounts',
        'warehouses',
        'branches',
    ];

    foreach ($tablesInOrder as $tbl) {
        $stmt = $pdo->prepare("DELETE FROM `{$tbl}` WHERE company_id = ?");
        $stmt->execute([$cid]);
    }

    $pdo->prepare("DELETE FROM users WHERE current_company_id = ? AND email LIKE '%@wtsbill.test'")->execute([$cid]);
    $pdo->prepare("DELETE FROM companies WHERE id = ?")->execute([$cid]);

    $pdo->commit();
    echo "SUCCESS: Safely removed demo dataset for company_id={$cid}. Real company data untouched.\n";
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "CLEANUP ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
