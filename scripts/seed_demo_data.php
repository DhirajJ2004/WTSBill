<?php

declare(strict_types=1);

/**
 * WTSBill ERP — Isolated Demo Data Seeder for CA Report Testing.
 * Creates a dedicated Demo Company (all records prefixed DEMO / scoped to demo company_id).
 * Never modifies or deletes existing real business records.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

require_once dirname(__DIR__) . '/app/Core/Autoloader.php';
\WTSBill\Core\Autoloader::register();
require_once dirname(__DIR__) . '/app/Core/helpers.php';

$pdo = new PDO('mysql:host=127.0.0.1;dbname=wtsbill_db;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Prevent duplicate demo seed
$targetCid = 0;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--company=')) {
        $targetCid = (int)substr($arg, 10);
    }
}

if ($targetCid > 0) {
    $hasDemoInv = $pdo->prepare("SELECT id FROM invoices WHERE company_id = ? AND invoice_number LIKE 'DEMO-INV-%' LIMIT 1");
    $hasDemoInv->execute([$targetCid]);
    if ($hasDemoInv->fetch()) {
        echo "Demo transactions already exist for company_id={$targetCid}.\n";
        exit(0);
    }
} else {
    $existing = $pdo->query("SELECT id FROM companies WHERE name = 'DEMO Enterprise Solutions Pvt Ltd' LIMIT 1")->fetch();
    if ($existing) {
        echo "Demo company already exists (company_id={$existing['id']}). Run scripts/cleanup_demo_data.php first if you want to re-seed.\n";
        exit(0);
    }
}

$pdo->beginTransaction();

try {
    $now = date('Y-m-d H:i:s');

    if ($targetCid > 0) {
        $cid = $targetCid;
        $existingBr = $pdo->prepare("SELECT id FROM branches WHERE company_id = ? AND deleted_at IS NULL ORDER BY id ASC LIMIT 1");
        $existingBr->execute([$cid]);
        $brRow = $existingBr->fetch();
        if ($brRow) {
            $branch1 = (int)$brRow['id'];
        } else {
            $pdo->prepare("INSERT INTO branches (company_id, name, code, branch_code, gstin, address, city, state, state_code, pincode, phone, email, is_main_branch, is_active, created_at, updated_at)
                           VALUES (?, 'DEMO Head Office - Pune', 'DEMO-PNQ', 'DEMO-PNQ', '27DEMOX0000D1Z5', 'Plot 101, Pune', 'Pune', 'Maharashtra', '27', '411001', '9999900001', 'pune@wtsbill.test', 1, 1, ?, ?)")
                ->execute([$cid, $now, $now]);
            $branch1 = (int)$pdo->lastInsertId();
        }
        $pdo->prepare("INSERT INTO branches (company_id, name, code, branch_code, gstin, address, city, state, state_code, pincode, phone, email, is_main_branch, is_active, created_at, updated_at)
                       VALUES (?, 'DEMO Branch - Pune', 'DEMO-PNQ2', 'DEMO-PNQ2', '27DEMOX0000D1Z5', 'Plot 101, Pune', 'Pune', 'Maharashtra', '27', '411001', '9999900002', 'pune@wtsbill.test', 0, 1, ?, ?)")
            ->execute([$cid, $now, $now]);
        $branch2 = (int)$pdo->lastInsertId();
        $branches = [$branch1, $branch2];

        $whStmt = $pdo->prepare("INSERT INTO warehouses (company_id, branch_id, name, code, city, state, is_primary, is_active, is_default, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'Maharashtra', ?, 1, ?, ?, ?)");
        $whStmt->execute([$cid, $branch1, 'DEMO Mumbai Central Godown', 'DEMO-WH1', 'Mumbai', 1, 1, $now, $now]);
        $wh1 = (int)$pdo->lastInsertId();
        $whStmt->execute([$cid, $branch2, 'DEMO Pune Hub Godown', 'DEMO-WH2', 'Pune', 0, 0, $now, $now]);
        $wh2 = (int)$pdo->lastInsertId();
    } else {
        // 1. Demo Company
        $pdo->prepare("INSERT INTO companies (name, legal_name, gstin, pan, email, phone, address_line1, city, state, state_code, pincode, currency, financial_year_start, status, created_at, updated_at)
                       VALUES ('DEMO Enterprise Solutions Pvt Ltd', 'DEMO Enterprise Solutions Pvt Ltd', '27DEMOX0000D1Z5', 'DEMOX0000D', 'demo@wtsbill.test', '9999900000', 'Plot 101, DEMO Industrial Estate', 'Pune', 'Maharashtra', '27', '411001', 'INR', '04-01', 'ACTIVE', ?, ?)")
            ->execute([$now, $now]);
        $cid = (int)$pdo->lastInsertId();

        // 2. Demo Branches (2) & Warehouses (2)
        $branchStmt = $pdo->prepare("INSERT INTO branches (company_id, name, code, branch_code, gstin, address, city, state, state_code, pincode, phone, email, is_main_branch, is_active, created_at, updated_at)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
        $branchStmt->execute([$cid, 'DEMO Head Office - Pune', 'DEMO-PNQ', 'DEMO-PNQ', '27DEMOX0000D1Z5', 'Plot 101, Pune', 'Pune', 'Maharashtra', '27', '411001', '9999900001', 'pune@wtsbill.test', 1, $now, $now]);
        $branch1 = (int)$pdo->lastInsertId();
        $branchStmt->execute([$cid, 'DEMO Branch - Mumbai', 'DEMO-BOM', 'DEMO-BOM', '27DEMOX0000D1Z5', 'Unit 202, Andheri East, Mumbai', 'Mumbai', 'Maharashtra', '27', '400069', '9999900002', 'mumbai@wtsbill.test', 0, $now, $now]);
        $branch2 = (int)$pdo->lastInsertId();
        $branches = [$branch1, $branch2];

        $whStmt = $pdo->prepare("INSERT INTO warehouses (company_id, branch_id, name, code, city, state, is_primary, is_active, is_default, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'Maharashtra', ?, 1, ?, ?, ?)");
        $whStmt->execute([$cid, $branch1, 'DEMO Pune Central Godown', 'DEMO-WH1', 'Pune', 1, 1, $now, $now]);
        $wh1 = (int)$pdo->lastInsertId();
        $whStmt->execute([$cid, $branch2, 'DEMO Mumbai Hub Godown', 'DEMO-WH2', 'Mumbai', 0, 0, $now, $now]);
        $wh2 = (int)$pdo->lastInsertId();

        // 3. Demo Users (2)
        $demoPass = password_hash('DemoPass#2026!', PASSWORD_BCRYPT);
        $userStmt = $pdo->prepare("INSERT INTO users (current_company_id, name, email, password, phone, role, role_id, is_active, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, 1, 'ACTIVE', ?, ?)");
        $userStmt->execute([$cid, 'Demo Admin', 'demo.admin@wtsbill.test', $demoPass, '9999900011', 'ADMIN', $now, $now]);
        $user1 = (int)$pdo->lastInsertId();
        $userStmt->execute([$cid, 'Demo Accountant', 'demo.accountant@wtsbill.test', $demoPass, '9999900012', 'ADMIN', $now, $now]);
        $user2 = (int)$pdo->lastInsertId();
    }

    // 4. Demo Chart of Accounts
    $coaStmt = $pdo->prepare("INSERT INTO chart_of_accounts (company_id, account_code, account_name, account_type, account_subtype, nature, opening_balance, current_balance, is_system_account, is_active, created_at, updated_at)
                              VALUES (?, ?, ?, ?, ?, ?, 0.00, 0.00, 0, 1, ?, ?)");
    $accountsSpec = [
        ['100100', 'DEMO Cash in Hand', 'ASSET', 'CASH', 'DEBIT'],
        ['100200', 'DEMO Bank Current Account', 'ASSET', 'BANK', 'DEBIT'],
        ['100300', 'DEMO Accounts Receivable', 'ASSET', 'RECEIVABLE', 'DEBIT'],
        ['100400', 'DEMO Inventory Stock', 'ASSET', 'INVENTORY', 'DEBIT'],
        ['100500', 'DEMO GST Input Credit', 'ASSET', 'TAX_INPUT', 'DEBIT'],
        ['200100', 'DEMO Accounts Payable', 'LIABILITY', 'PAYABLE', 'CREDIT'],
        ['200200', 'DEMO GST Output Payable', 'LIABILITY', 'TAX_OUTPUT', 'CREDIT'],
        ['300100', 'DEMO Owner Equity Capital', 'EQUITY', 'CAPITAL', 'CREDIT'],
        ['400100', 'DEMO Sales Revenue', 'REVENUE', 'SALES', 'CREDIT'],
        ['500100', 'DEMO Cost of Goods Sold', 'EXPENSE', 'COGS', 'DEBIT'],
        ['500200', 'DEMO Operating Expenses', 'EXPENSE', 'OPERATING', 'DEBIT'],
    ];
    $coa = [];
    foreach ($accountsSpec as [$code, $name, $type, $sub, $nature]) {
        $coaStmt->execute([$cid, $code, $name, $type, $sub, $nature, $now, $now]);
        $coa[$code] = (int)$pdo->lastInsertId();
    }

    // Helper to post balanced journal entry
    $jeNumCounter = 1;
    $postJournal = function (int $branchId, string $date, string $refType, string $refId, string $narration, array $lines) use ($pdo, $cid, $now, &$jeNumCounter): int {
        $totDr = 0.0;
        $totCr = 0.0;
        foreach ($lines as $l) {
            $totDr += round((float)$l['dr'], 2);
            $totCr += round((float)$l['cr'], 2);
        }
        if (abs($totDr - $totCr) > 0.01) {
            throw new RuntimeException("Unbalanced journal entry {$refId}: Dr={$totDr}, Cr={$totCr}");
        }
        $jeNo = sprintf('DEMO-JE-%04d', $jeNumCounter++);
        $pdo->prepare("INSERT INTO journal_entries (company_id, branch_id, entry_number, journal_number, entry_date, financial_year, entry_type, reference_type, reference_id, narration, total_debit, total_credit, status, is_system_generated, created_by, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, '2026-27', 'AUTO', ?, ?, ?, ?, ?, 'POSTED', 1, 'DemoSeeder', ?, ?)")
            ->execute([$cid, $branchId, $jeNo, $jeNo, $date, $refType, $refId, $narration, $totDr, $totCr, $now, $now]);
        $jeId = (int)$pdo->lastInsertId();

        $lineStmt = $pdo->prepare("INSERT INTO journal_entry_lines (company_id, journal_entry_id, account_id, debit_amount, credit_amount, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($lines as $l) {
            $dr = round((float)$l['dr'], 2);
            $cr = round((float)$l['cr'], 2);
            $lineStmt->execute([$cid, $jeId, $l['acc'], $dr, $cr, $l['desc'] ?? $narration, $now, $now]);
            $pdo->prepare("UPDATE chart_of_accounts SET current_balance = current_balance + ? - ? WHERE id = ?")
                ->execute([$dr, $cr, $l['acc']]);
        }
        return $jeId;
    };

    // Capital introduction entry
    $postJournal($branch1, '2026-09-01', 'OPENING', 'DEMO-CAP-01', 'Initial Capital & Bank Funding', [
        ['acc' => $coa['100200'], 'dr' => 500000.00, 'cr' => 0.00],
        ['acc' => $coa['100100'], 'dr' => 50000.00, 'cr' => 0.00],
        ['acc' => $coa['300100'], 'dr' => 0.00, 'cr' => 550000.00],
    ]);

    // 5. Customers (10)
    $custStmt = $pdo->prepare("INSERT INTO customers (company_id, name, company_name, gstin, email, phone, address_line1, city, state, state_code, pincode, customer_type, tax_type, place_of_supply, is_active, status, created_at, updated_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Business', ?, ?, 1, 'ACTIVE', ?, ?)");
    $customers = [];
    for ($i = 1; $i <= 10; $i++) {
        $isInterstate = in_array($i, [4, 8], true);
        $isB2c = in_array($i, [5, 10], true);
        $state = $isInterstate ? 'Karnataka' : 'Maharashtra';
        $scode = $isInterstate ? '29' : '27';
        $city = $isInterstate ? 'Bengaluru' : ($i % 2 === 0 ? 'Mumbai' : 'Pune');
        $gstin = $isB2c ? null : sprintf('%sDEMOC%04dC1Z%d', $scode, $i, $i % 9);
        $taxType = $isB2c ? 'Unregistered' : 'Registered';
        $name = sprintf('Demo Customer %02d', $i);
        $custStmt->execute([$cid, $name, $name . ' Traders', $gstin, "customer{$i}@wtsbill.test", sprintf('90000000%02d', $i), "Street {$i}, Demo Nagar", $city, $state, $scode, '411001', $taxType, $scode, $now, $now]);
        $customers[] = [
            'id' => (int)$pdo->lastInsertId(),
            'name' => $name,
            'gstin' => $gstin,
            'state_code' => $scode,
            'interstate' => $isInterstate,
        ];
    }

    // 6. Suppliers (5)
    $supStmt = $pdo->prepare("INSERT INTO suppliers (company_id, name, company_name, gstin, email, phone, address_line1, city, state, state_code, pincode, tax_type, place_of_supply, is_active, status, created_at, updated_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Registered', ?, 1, 'ACTIVE', ?, ?)");
    $suppliers = [];
    for ($i = 1; $i <= 5; $i++) {
        $isInter = ($i === 3);
        $state = $isInter ? 'Gujarat' : 'Maharashtra';
        $scode = $isInter ? '24' : '27';
        $gstin = sprintf('%sDEMOS%04dS1Z%d', $scode, $i, $i);
        $name = sprintf('Demo Supplier %02d', $i);
        $supStmt->execute([$cid, $name, $name . ' Mfg', $gstin, "supplier{$i}@wtsbill.test", sprintf('91000000%02d', $i), "MIDC Plot {$i}", $isInter ? 'Ahmedabad' : 'Pune', $state, $scode, '411019', $scode, $now, $now]);
        $suppliers[] = [
            'id' => (int)$pdo->lastInsertId(),
            'name' => $name,
            'gstin' => $gstin,
            'interstate' => $isInter,
        ];
    }

    // 7. Product Categories (5) & Products (20)
    $catStmt = $pdo->prepare("INSERT INTO categories (company_id, name, code, description, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'ACTIVE', ?, ?)");
    $catNames = ['DEMO Electricals', 'DEMO Hardware', 'DEMO Plumbing', 'DEMO Packaging', 'DEMO Services'];
    $catIds = [];
    foreach ($catNames as $idx => $cname) {
        $catStmt->execute([$cid, $cname, 'DEMO-CAT-' . ($idx + 1), 'Demo category ' . $cname, $now, $now]);
        $catIds[] = (int)$pdo->lastInsertId();
    }

    $prodStmt = $pdo->prepare("INSERT INTO products (company_id, category_id, name, sku, hsn_sac, unit, sales_price, selling_price, purchase_price, tax_rate, gst_rate, current_stock, opening_stock, min_stock_alert, product_type, is_active, created_at, updated_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
    $smStmt = $pdo->prepare("INSERT INTO stock_movements (company_id, branch_id, warehouse_id, product_id, type, movement_type, direction, quantity, balance_after, unit_cost, total_cost, reference_type, reference_number, movement_date, created_by, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'DemoSeeder', ?, ?)");
    $units = ['Pcs', 'Box', 'Kg', 'Mtr', 'Set'];
    $rates = [18.0, 12.0, 5.0, 28.0, 0.0];
    $products = [];
    for ($i = 1; $i <= 20; $i++) {
        $catId = $catIds[($i - 1) % 5];
        $unit = $units[($i - 1) % 5];
        $rate = $rates[($i - 1) % 5];
        $hsn = $rate == 0.0 ? '998311' : (string)(853600 + $i);
        $cost = 200.0 + ($i * 50);
        $sale = $cost * 1.4;
        $openQty = ($i <= 4) ? 5.0 : 50.0; // items 1-4 start low for Low Stock report
        $sku = sprintf('DEMO-SKU-%03d', $i);
        $pname = sprintf('Demo Item %02d (%s)', $i, $unit);
        $prodStmt->execute([$cid, $catId, $pname, $sku, $hsn, $unit, $sale, $sale, $cost, $rate, $rate, $openQty, $openQty, 10.0, $rate == 0.0 ? 'Service' : 'Goods', $now, $now]);
        $pid = (int)$pdo->lastInsertId();
        $smStmt->execute([$cid, $branch1, $wh1, $pid, 'IN', 'OPENING_STOCK', 'IN', $openQty, $openQty, $cost, $openQty * $cost, 'OPENING', 'DEMO-OP-' . $i, '2026-09-01', $now, $now]);
        $products[] = [
            'id' => $pid,
            'name' => $pname,
            'sku' => $sku,
            'hsn' => $hsn,
            'unit' => $unit,
            'cost' => $cost,
            'sale' => $sale,
            'rate' => $rate,
            'stock' => $openQty,
        ];
    }

    // 8. Expense Categories (5) & Expenses (10)
    $ecStmt = $pdo->prepare("INSERT INTO expense_categories (company_id, name, created_at, updated_at) VALUES (?, ?, ?, ?)");
    $expCats = ['DEMO Office Rent', 'DEMO Electricity & Utilities', 'DEMO Freight & Logistics', 'DEMO Staff Welfare', 'DEMO Software & IT'];
    foreach ($expCats as $ec) {
        $ecStmt->execute([$cid, $ec, $now, $now]);
    }
    $expStmt = $pdo->prepare("INSERT INTO expenses (company_id, branch_id, expense_number, category, payee, expense_date, amount, tax_amount, payment_mode, reference_no, description, created_at, updated_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    for ($i = 1; $i <= 10; $i++) {
        $b = $branches[($i - 1) % 2];
        $date = sprintf('2026-%02d-%02d', 9 + (($i - 1) % 3), 2 + ($i * 2));
        $amt = 1500.0 + ($i * 400);
        $tax = round($amt * 0.18, 2);
        $mode = ($i % 2 === 0) ? 'Cash' : 'Bank Transfer';
        $expNo = sprintf('DEMO-EXP-%03d', $i);
        $cat = $expCats[($i - 1) % 5];
        $expStmt->execute([$cid, $b, $expNo, $cat, 'Demo Vendor ' . $i, $date, $amt, $tax, $mode, 'REF-EXP-' . $i, 'Demo expense entry #' . $i, $now, $now]);
        $payAcc = ($mode === 'Cash') ? $coa['100100'] : $coa['100200'];
        $postJournal($b, $date, 'EXPENSE', $expNo, "Expense {$expNo} ({$cat})", [
            ['acc' => $coa['500200'], 'dr' => $amt, 'cr' => 0.00],
            ['acc' => $payAcc, 'dr' => 0.00, 'cr' => $amt],
        ]);
    }

    // 9. Quotations (8)
    $qStmt = $pdo->prepare("INSERT INTO quotations (company_id, branch_id, customer_id, quotation_number, quotation_date, valid_until, sub_total, taxable_value, cgst_amount, sgst_amount, igst_amount, total_tax, grand_total, status, created_at, updated_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $qiStmt = $pdo->prepare("INSERT INTO quotation_items (company_id, quotation_id, product_id, item_name, hsn_sac, unit, quantity, unit_price, taxable_value, gst_rate, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total_amount, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    for ($i = 1; $i <= 8; $i++) {
        $c = $customers[($i - 1) % 10];
        $pr = $products[($i - 1) % 20];
        $qty = 5.0;
        $tx = $qty * $pr['sale'];
        $tax = round($tx * ($pr['rate'] / 100), 2);
        $cg = $c['interstate'] ? 0.0 : round($tax / 2, 2);
        $sg = $c['interstate'] ? 0.0 : round($tax - $cg, 2);
        $ig = $c['interstate'] ? $tax : 0.0;
        $gt = $tx + $tax;
        $date = sprintf('2026-%02d-%02d', 9 + (($i - 1) % 3), 5 + $i);
        $qStmt->execute([$cid, $branches[($i - 1) % 2], $c['id'], sprintf('DEMO-QTN-%03d', $i), $date, date('Y-m-d', strtotime($date . ' +15 days')), $tx, $tx, $cg, $sg, $ig, $tax, $gt, $i <= 4 ? 'SENT' : 'ACCEPTED', $now, $now]);
        $qid = (int)$pdo->lastInsertId();
        $qiStmt->execute([$cid, $qid, $pr['id'], $pr['name'], $pr['hsn'], $pr['unit'], $qty, $pr['sale'], $tx, $pr['rate'], $c['interstate'] ? 0 : $pr['rate'] / 2, $cg, $c['interstate'] ? 0 : $pr['rate'] / 2, $sg, $c['interstate'] ? $pr['rate'] : 0, $ig, $gt, $now, $now]);
    }

    // 10. Purchase Bills (12) + Payments (20 total across bills & advances)
    $purStmt = $pdo->prepare("INSERT INTO purchases (company_id, branch_id, warehouse_id, supplier_id, supplier_name, supplier_gstin, purchase_number, vendor_invoice_number, purchase_date, due_date, sub_total, cgst_amount, sgst_amount, igst_amount, total_tax, grand_total, amount_paid, amount_due, payment_status, status, created_at, updated_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $piStmt = $pdo->prepare("INSERT INTO purchase_items (company_id, purchase_id, product_id, item_name, hsn_sac, quantity, unit, unit_price, taxable_value, gst_rate, tax_amount, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total_amount, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $payStmt = $pdo->prepare("INSERT INTO payments (company_id, branch_id, payment_number, receipt_number, party_type, party_id, payment_date, amount, allocated_amount, unallocated_amount, payment_type, payment_mode, reference_no, status, created_by, created_at, updated_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, ?, ?, 'POSTED', 'DemoSeeder', ?, ?)");
    $allocStmt = $pdo->prepare("INSERT INTO payment_allocations (company_id, branch_id, payment_id, document_type, document_id, allocated_amount, allocation_date, created_by, created_at, updated_at)
                                VALUES (?, ?, ?, ?, ?, ?, ?, 'DemoSeeder', ?, ?)");

    $purIds = [];
    $payCount = 1;
    for ($i = 1; $i <= 12; $i++) {
        $sup = $suppliers[($i - 1) % 5];
        $pr = $products[($i - 1) % 20];
        $b = $branches[($i - 1) % 2];
        $wh = ($b === $branch1) ? $wh1 : $wh2;
        $date = sprintf('2026-%02d-%02d', 9 + (($i - 1) % 3), 3 + ($i * 2));
        $due = date('Y-m-d', strtotime($date . ' +15 days'));
        $qty = 10.0;
        $tx = $qty * $pr['cost'];
        $tax = round($tx * ($pr['rate'] / 100), 2);
        $cg = $sup['interstate'] ? 0.0 : round($tax / 2, 2);
        $sg = $sup['interstate'] ? 0.0 : round($tax - $cg, 2);
        $ig = $sup['interstate'] ? $tax : 0.0;
        $gt = $tx + $tax;

        $paid = ($i <= 6) ? $gt : (($i <= 9) ? round($gt * 0.5, 2) : 0.0);
        $dueAmt = round($gt - $paid, 2);
        $pStatus = ($paid >= $gt) ? 'PAID' : (($paid > 0) ? 'PARTIAL' : 'UNPAID');
        $purNo = sprintf('DEMO-PUR-%03d', $i);

        $purStmt->execute([$cid, $b, $wh, $sup['id'], $sup['name'], $sup['gstin'], $purNo, 'VND-' . $i, $date, $due, $tx, $cg, $sg, $ig, $tax, $gt, $paid, $dueAmt, $pStatus, $pStatus, $now, $now]);
        $pid = (int)$pdo->lastInsertId();
        $purIds[] = ['id' => $pid, 'no' => $purNo, 'sup' => $sup, 'b' => $b, 'tx' => $tx, 'cg' => $cg, 'sg' => $sg, 'ig' => $ig, 'tax' => $tax, 'gt' => $gt];

        $piStmt->execute([$cid, $pid, $pr['id'], $pr['name'], $pr['hsn'], $qty, $pr['unit'], $pr['cost'], $tx, $pr['rate'], $tax, $sup['interstate'] ? 0 : $pr['rate'] / 2, $cg, $sup['interstate'] ? 0 : $pr['rate'] / 2, $sg, $sup['interstate'] ? $pr['rate'] : 0, $ig, $gt, $now, $now]);

        // Stock IN
        $newStock = $pr['stock'] + $qty;
        $products[($i - 1) % 20]['stock'] = $newStock;
        $pdo->prepare("UPDATE products SET current_stock = ? WHERE id = ?")->execute([$newStock, $pr['id']]);
        $smStmt->execute([$cid, $b, $wh, $pr['id'], 'IN', 'PURCHASE', 'IN', $qty, $newStock, $pr['cost'], $tx, 'PURCHASE', $purNo, $date, $now, $now]);

        $postJournal($b, $date, 'PURCHASE', $purNo, "Purchase {$purNo}", [
            ['acc' => $coa['100400'], 'dr' => $tx, 'cr' => 0.00],
            ['acc' => $coa['100500'], 'dr' => $tax, 'cr' => 0.00],
            ['acc' => $coa['200100'], 'dr' => 0.00, 'cr' => $gt],
        ]);

        if ($paid > 0) {
            $payNo = sprintf('DEMO-PAY-%03d', $payCount++);
            $mode = ($i % 2 === 0) ? 'NEFT/RTGS' : 'UPI';
            $payStmt->execute([$cid, $b, $payNo, $payNo, 'Supplier', $sup['id'], $date, $paid, $paid, 'PAYMENT', $mode, 'UTR-' . $payNo, $now, $now]);
            $payId = (int)$pdo->lastInsertId();
            $allocStmt->execute([$cid, $b, $payId, 'PURCHASE', $pid, $paid, $date, $now, $now]);
            $postJournal($b, $date, 'PAYMENT', $payNo, "Supplier Payment {$payNo}", [
                ['acc' => $coa['200100'], 'dr' => $paid, 'cr' => 0.00],
                ['acc' => $coa['100200'], 'dr' => 0.00, 'cr' => $paid],
            ]);
        }
    }
    // Add remaining supplier advance/extra payments to reach 20 payment records
    while ($payCount <= 20) {
        $sup = $suppliers[($payCount - 1) % 5];
        $b = $branches[($payCount - 1) % 2];
        $payNo = sprintf('DEMO-PAY-%03d', $payCount++);
        $amt = 1000.00;
        $payStmt->execute([$cid, $b, $payNo, $payNo, 'Supplier', $sup['id'], '2026-11-20', $amt, 0.00, 'PAYMENT', 'Bank Transfer', 'ADV-' . $payNo, $now, $now]);
        $postJournal($b, '2026-11-20', 'PAYMENT', $payNo, "Supplier Advance {$payNo}", [
            ['acc' => $coa['200100'], 'dr' => $amt, 'cr' => 0.00],
            ['acc' => $coa['100200'], 'dr' => 0.00, 'cr' => $amt],
        ]);
    }

    // 11. Sales Invoices (20) + 15 Receipt Records (covering Paid, Unpaid, Partially Paid, Overdue, Multi-Partial)
    $invStmt = $pdo->prepare("INSERT INTO invoices (company_id, branch_id, warehouse_id, customer_id, customer_name, customer_gstin, invoice_number, invoice_date, due_date, place_of_supply, is_igst, sub_total, cgst_amount, sgst_amount, igst_amount, total_tax, grand_total, amount_paid, amount_due, payment_status, status, created_at, updated_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $iiStmt = $pdo->prepare("INSERT INTO invoice_items (company_id, invoice_id, product_id, item_name, hsn_sac, quantity, unit, unit_price, taxable_value, gst_rate, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total_amount, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    $invList = [];
    $rcpCount = 1;
    for ($i = 1; $i <= 20; $i++) {
        $c = $customers[($i - 1) % 10];
        $pr = $products[($i - 1) % 20];
        $b = $branches[($i - 1) % 2];
        $wh = ($b === $branch1) ? $wh1 : $wh2;
        $date = sprintf('2026-%02d-%02d', 9 + (($i - 1) % 3), 1 + $i);
        $due = ($i >= 14 && $i <= 17) ? '2026-10-15' : date('Y-m-d', strtotime($date . ' +15 days')); // overdue subset
        $qty = 4.0;
        $tx = $qty * $pr['sale'];
        $tax = round($tx * ($pr['rate'] / 100), 2);
        $cg = $c['interstate'] ? 0.0 : round($tax / 2, 2);
        $sg = $c['interstate'] ? 0.0 : round($tax - $cg, 2);
        $ig = $c['interstate'] ? $tax : 0.0;
        $gt = $tx + $tax;

        // Payment distribution: 1-8 Paid (8), 9-13 Partial (5, with 12-13 having 2 partial receipts), 14-20 Unpaid (7) -> 8 + 3 + 2*2 = 15 receipts!
        $paid = 0.0;
        $pStatus = 'UNPAID';
        if ($i <= 8) {
            $paid = $gt;
            $pStatus = 'PAID';
        } elseif ($i <= 13) {
            $paid = round($gt * 0.5, 2);
            $pStatus = 'PARTIAL';
        }
        $dueAmt = round($gt - $paid, 2);
        $invNo = sprintf('DEMO-INV-%03d', $i);

        $invStmt->execute([$cid, $b, $wh, $c['id'], $c['name'], $c['gstin'], $invNo, $date, $due, $c['state_code'], $c['interstate'] ? 1 : 0, $tx, $cg, $sg, $ig, $tax, $gt, $paid, $dueAmt, $pStatus, $pStatus, $now, $now]);
        $invId = (int)$pdo->lastInsertId();
        $invList[] = ['id' => $invId, 'no' => $invNo, 'c' => $c, 'b' => $b, 'tx' => $tx, 'cg' => $cg, 'sg' => $sg, 'ig' => $ig, 'tax' => $tax, 'gt' => $gt];

        $iiStmt->execute([$cid, $invId, $pr['id'], $pr['name'], $pr['hsn'], $qty, $pr['unit'], $pr['sale'], $tx, $pr['rate'], $c['interstate'] ? 0 : $pr['rate'] / 2, $cg, $c['interstate'] ? 0 : $pr['rate'] / 2, $sg, $c['interstate'] ? $pr['rate'] : 0, $ig, $gt, $now, $now]);

        // Stock OUT & COGS
        $newStock = max(0.0, $pr['stock'] - $qty);
        $products[($i - 1) % 20]['stock'] = $newStock;
        $pdo->prepare("UPDATE products SET current_stock = ? WHERE id = ?")->execute([$newStock, $pr['id']]);
        $cogs = round($qty * $pr['cost'], 2);
        $smStmt->execute([$cid, $b, $wh, $pr['id'], 'OUT', 'SALE', 'OUT', $qty, $newStock, $pr['cost'], $cogs, 'INVOICE', $invNo, $date, $now, $now]);

        // Revenue + AR + Output GST journal
        $postJournal($b, $date, 'INVOICE', $invNo, "Sales Invoice {$invNo}", [
            ['acc' => $coa['100300'], 'dr' => $gt, 'cr' => 0.00],
            ['acc' => $coa['400100'], 'dr' => 0.00, 'cr' => $tx],
            ['acc' => $coa['200200'], 'dr' => 0.00, 'cr' => $tax],
        ]);
        // COGS journal
        $postJournal($b, $date, 'COGS', $invNo, "COGS for {$invNo}", [
            ['acc' => $coa['500100'], 'dr' => $cogs, 'cr' => 0.00],
            ['acc' => $coa['100400'], 'dr' => 0.00, 'cr' => $cogs],
        ]);

        // Receipts
        if ($i <= 11 && $paid > 0) {
            $rcpNo = sprintf('DEMO-RCP-%03d', $rcpCount++);
            $mode = ($i % 3 === 0) ? 'Cash' : 'NEFT/RTGS';
            $payStmt->execute([$cid, $b, $rcpNo, $rcpNo, 'Customer', $c['id'], $date, $paid, $paid, 'RECEIPT', $mode, 'RCP-' . $rcpNo, $now, $now]);
            $payId = (int)$pdo->lastInsertId();
            $allocStmt->execute([$cid, $b, $payId, 'INVOICE', $invId, $paid, $date, $now, $now]);
            $recAcc = ($mode === 'Cash') ? $coa['100100'] : $coa['100200'];
            $postJournal($b, $date, 'RECEIPT', $rcpNo, "Customer Receipt {$rcpNo}", [
                ['acc' => $recAcc, 'dr' => $paid, 'cr' => 0.00],
                ['acc' => $coa['100300'], 'dr' => 0.00, 'cr' => $paid],
            ]);
        } elseif ($i === 12 || $i === 13) {
            // Two partial receipts for this invoice
            $p1 = round($paid * 0.6, 2);
            $p2 = round($paid - $p1, 2);
            foreach ([$p1, $p2] as $idxP => $partAmt) {
                $rcpNo = sprintf('DEMO-RCP-%03d', $rcpCount++);
                $pDate = date('Y-m-d', strtotime($date . " +{$idxP} days"));
                $payStmt->execute([$cid, $b, $rcpNo, $rcpNo, 'Customer', $c['id'], $pDate, $partAmt, $partAmt, 'RECEIPT', 'UPI', 'UPI-' . $rcpNo, $now, $now]);
                $payId = (int)$pdo->lastInsertId();
                $allocStmt->execute([$cid, $b, $payId, 'INVOICE', $invId, $partAmt, $pDate, $now, $now]);
                $postJournal($b, $pDate, 'RECEIPT', $rcpNo, "Partial Receipt {$rcpNo}", [
                    ['acc' => $coa['100200'], 'dr' => $partAmt, 'cr' => 0.00],
                    ['acc' => $coa['100300'], 'dr' => 0.00, 'cr' => $partAmt],
                ]);
            }
        }
    }

    // 12. Credit Notes (4)
    $cnStmt = $pdo->prepare("INSERT INTO credit_notes (company_id, branch_id, customer_id, invoice_id, original_invoice_number, credit_note_number, credit_note_date, sub_total, cgst_reversal, sgst_reversal, igst_reversal, total_tax, amount, reason, status, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Demo sales return adjustment', 'APPROVED', ?, ?)");
    for ($i = 1; $i <= 4; $i++) {
        $inv = $invList[$i - 1];
        $tx = round($inv['tx'] * 0.25, 2);
        $cg = round($inv['cg'] * 0.25, 2);
        $sg = round($inv['sg'] * 0.25, 2);
        $ig = round($inv['ig'] * 0.25, 2);
        $tax = $cg + $sg + $ig;
        $amt = $tx + $tax;
        $cnNo = sprintf('DEMO-CN-%03d', $i);
        $cnDate = '2026-11-10';
        $cnStmt->execute([$cid, $inv['b'], $inv['c']['id'], $inv['id'], $inv['no'], $cnNo, $cnDate, $tx, $cg, $sg, $ig, $tax, $amt, $now, $now]);
        $postJournal($inv['b'], $cnDate, 'CREDIT_NOTE', $cnNo, "Credit Note {$cnNo}", [
            ['acc' => $coa['400100'], 'dr' => $tx, 'cr' => 0.00],
            ['acc' => $coa['200200'], 'dr' => $tax, 'cr' => 0.00],
            ['acc' => $coa['100300'], 'dr' => 0.00, 'cr' => $amt],
        ]);
    }

    // 13. Debit Notes (3)
    $dnStmt = $pdo->prepare("INSERT INTO debit_notes (company_id, branch_id, supplier_id, purchase_id, original_purchase_number, debit_note_number, debit_note_date, sub_total, cgst_reversal, sgst_reversal, igst_reversal, total_tax, amount, reason, status, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Demo purchase return adjustment', 'APPROVED', ?, ?)");
    for ($i = 1; $i <= 3; $i++) {
        $pur = $purIds[$i - 1];
        $tx = round($pur['tx'] * 0.2, 2);
        $cg = round($pur['cg'] * 0.2, 2);
        $sg = round($pur['sg'] * 0.2, 2);
        $ig = round($pur['ig'] * 0.2, 2);
        $tax = $cg + $sg + $ig;
        $amt = $tx + $tax;
        $dnNo = sprintf('DEMO-DN-%03d', $i);
        $dnDate = '2026-11-12';
        $dnStmt->execute([$cid, $pur['b'], $pur['sup']['id'], $pur['id'], $pur['no'], $dnNo, $dnDate, $tx, $cg, $sg, $ig, $tax, $amt, $now, $now]);
        $postJournal($pur['b'], $dnDate, 'DEBIT_NOTE', $dnNo, "Debit Note {$dnNo}", [
            ['acc' => $coa['200100'], 'dr' => $amt, 'cr' => 0.00],
            ['acc' => $coa['100400'], 'dr' => 0.00, 'cr' => $tx],
            ['acc' => $coa['100500'], 'dr' => 0.00, 'cr' => $tax],
        ]);
    }

    // 14. Delivery Challans (5)
    $dcStmt = $pdo->prepare("INSERT INTO delivery_challans (company_id, branch_id, customer_id, invoice_id, invoice_number, challan_number, challan_date, delivery_address, transport_details, status, created_at, updated_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, 'Demo Delivery Address', 'MH-12-DEMO-1001', 'DISPATCHED', ?, ?)");
    for ($i = 1; $i <= 5; $i++) {
        $inv = $invList[$i - 1];
        $dcStmt->execute([$cid, $inv['b'], $inv['c']['id'], $inv['id'], $inv['no'], sprintf('DEMO-DC-%03d', $i), '2026-11-0' . $i, $now, $now]);
    }

    $pdo->commit();
    echo "SUCCESS: Demo dataset seeded for company_id={$cid} (DEMO Enterprise Solutions Pvt Ltd).\n";
    echo "Demo Login: demo.admin@wtsbill.test / DemoPass#2026!\n";
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "SEED ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
