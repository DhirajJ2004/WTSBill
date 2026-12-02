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
