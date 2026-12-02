<?php

declare(strict_types=1);

/**
 * WTSBill ERP — Clean & Realistic Business Data Seeder.
 * Removes all existing DEMO/test transactional & master records and populates
 * realistic Indian B2B industrial supply data (no "Demo" labels anywhere).
 */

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
use WTSBill\Services\CreditDebitNoteService;

$pdo = new PDO('mysql:host=127.0.0.1;dbname=wtsbill_db;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

echo "1. Cleaning existing transactional and demo master data...\n";
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

$tablesToClear = [
    'payment_allocations',
    'payment_refunds',
    'payments',
    'customer_credits',
    'supplier_credits',
    'credit_note_items',
    'credit_notes',
    'debit_note_items',
    'debit_notes',
    'delivery_challan_items',
    'delivery_challans',
    'invoice_items',
    'invoices',
    'quotation_items',
    'quotations',
    'purchase_items',
    'purchases',
    'purchase_order_items',
    'purchase_orders',
    'expenses',
    'expense_categories',
    'journal_entry_lines',
    'journal_lines',
    'journal_entries',
    'ledger_entries',
    'stock_movements',
    'stock_balances',
    'gst_transactions',
    'gst_document_snapshots',
    'products',
    'categories',
    'customers',
    'suppliers',
    'parties',
    'chart_of_accounts',
];

foreach ($tablesToClear as $tbl) {
    try {
        $pdo->exec("TRUNCATE TABLE `{$tbl}`");
    } catch (Throwable $e) {
        $pdo->exec("DELETE FROM `{$tbl}`");
    }
}
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

$now = date('Y-m-d H:i:s');

// 2. Update Companies & Branches to clean real-world names
echo "2. Updating company & branch profiles...\n";
$pdo->prepare("UPDATE companies SET name = ?, legal_name = ?, gstin = ?, pan = ?, address_line1 = ?, city = ?, state = ?, pincode = ?, website = ? WHERE id = 1")
    ->execute([
        'Apex Industrial Solutions Pvt Ltd',
        'Apex Industrial Solutions Private Limited',
        '27AABCA4821K1Z5',
        'AABCA4821K',
        '101 Business Park, Sector 5, Andheri East',
        'Mumbai',
        'Maharashtra',
        '400069',
        'https://apexindustrial.in',
    ]);

$pdo->prepare("UPDATE companies SET name = ?, legal_name = ?, gstin = ?, pan = ?, phone = ?, email = ? WHERE id = 2")
    ->execute([
        'Sahyadri Precision Engineering Pvt Ltd',
        'Sahyadri Precision Engineering Private Limited',
        '27AABCS9124M1Z2',
        'AABCS9124M',
        '+91 9822045120',
        'accounts@sahyadriprecision.in',
    ]);

$pdo->prepare("UPDATE branches SET name = ?, code = ?, city = ?, address = ?, gstin = ? WHERE id = 1")
    ->execute(['Head Office - Mumbai', 'HQ-MUM', 'Mumbai', '101 Business Park, Andheri East, Mumbai', '27AABCA4821K1Z5']);
$pdo->prepare("UPDATE branches SET name = ?, code = ?, city = ?, address = ?, gstin = ? WHERE id = 4")
    ->execute(['Regional Branch - Pune', 'BR-PNQ', 'Pune', 'Plot 42, Chakan MIDC Phase II, Pune', '27AABCA4821K1Z5']);
$pdo->prepare("UPDATE branches SET name = ?, code = ?, city = ?, address = ?, gstin = ? WHERE id = 2")
    ->execute(['Pune Head Office', 'HQ-PNQ', 'Pune', 'Bhosari Industrial Estate, Pune', '27AABCS9124M1Z2']);
$pdo->prepare("UPDATE branches SET name = ?, code = ?, city = ?, address = ?, gstin = ? WHERE id = 3")
    ->execute(['Mumbai Sales Branch', 'BR-MUM', 'Mumbai', 'Nariman Point, Mumbai', '27AABCS9124M1Z2']);

$pdo->exec("UPDATE warehouses SET name = 'Mumbai Central Warehouse', code = 'WH-MUM' WHERE company_id = 1 AND (branch_id = 1 OR id = 1)");
$pdo->exec("UPDATE warehouses SET name = 'Pune Chakan Warehouse', code = 'WH-PNQ' WHERE company_id = 1 AND branch_id = 4");
$pdo->exec("UPDATE warehouses SET name = 'Pune Main Warehouse', code = 'WH-PNQ2' WHERE company_id = 2 AND branch_id = 2");
$pdo->exec("UPDATE warehouses SET name = 'Mumbai Dock Warehouse', code = 'WH-MUM2' WHERE company_id = 2 AND branch_id = 3");

// Update bank account holder names cleanly
$pdo->exec("UPDATE bank_accounts SET account_name = 'Apex Industrial Solutions Private Limited' WHERE company_id = 1");
$pdo->exec("UPDATE bank_accounts SET account_name = 'Sahyadri Precision Engineering Private Limited' WHERE company_id = 2");

// Helper to seed a full realistic dataset for a company
function seedCompanyDataset(PDO $pdo, int $cid, int $branchMain, int $branchSec, int $whMain, int $whSec): void
{
    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');
    $monthStart = date('Y-m-01');
    $dayOfMonth = (int)date('j');
    $recentDate = static function (int $offset) use ($monthStart, $today, $dayOfMonth): string {
        if ($dayOfMonth <= 1) {
            return $today;
        }
        return ($offset % 2 === 0) ? $monthStart : $today;
    };

    // A. Chart of Accounts
    $accounts = [
        ['100100', 'Cash in Hand', 'ASSET'],
        ['100200', 'Kotak Mahindra Bank Current A/c', 'ASSET'],
        ['100300', 'Accounts Receivable (Sundry Debtors)', 'ASSET'],
        ['100400', 'Inventory Stock in Hand', 'ASSET'],
        ['100500', 'GST Input Tax Credit', 'ASSET'],
        ['200100', 'Accounts Payable (Sundry Creditors)', 'LIABILITY'],
        ['200200', 'GST Output Tax Payable', 'LIABILITY'],
        ['300100', 'Share Capital & Reserves', 'EQUITY'],
        ['400100', 'Sales Revenue', 'REVENUE'],
        ['500100', 'Cost of Goods Sold', 'EXPENSE'],
        ['500200', 'Operating & Admin Expenses', 'EXPENSE'],
    ];
    $accIds = [];
    $insAcc = $pdo->prepare("INSERT INTO chart_of_accounts (company_id, account_code, account_name, account_type, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 1, ?, ?)");
    foreach ($accounts as [$code, $name, $type]) {
        $insAcc->execute([$cid, $code, $name, $type, $now, $now]);
        $accIds[$code] = (int)$pdo->lastInsertId();
    }

    // Helper to post balanced journal entry
    $jeSeq = 1;
    $insJe = $pdo->prepare("INSERT INTO journal_entries (company_id, branch_id, financial_year, entry_number, journal_number, entry_date, entry_type, reference_type, reference_id, narration, total_debit, total_credit, status, is_system_generated, created_by, posted_by, posted_at, created_at, updated_at) VALUES (?, ?, '2026-27', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'POSTED', 1, 'System', 'System', ?, ?, ?)");
    $insJel = $pdo->prepare("INSERT INTO journal_entry_lines (company_id, journal_entry_id, account_id, debit_amount, credit_amount, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $postJe = static function (int $bid, string $date, string $type, string $refType, string $refId, string $narration, array $lines) use ($pdo, $cid, $insJe, $insJel, $now, &$jeSeq): void {
        $totDr = 0.0;
        $totCr = 0.0;
        foreach ($lines as $l) {
            $totDr += (float)$l[1];
            $totCr += (float)$l[2];
        }
        $num = sprintf('JE-%s-%04d', date('Y'), $jeSeq++);
        $insJe->execute([$cid, $bid, $num, $num, $date, $type, $refType, $refId, $narration, round($totDr, 2), round($totCr, 2), $now, $now, $now]);
        $jeId = (int)$pdo->lastInsertId();
        foreach ($lines as [$accId, $dr, $cr, $desc]) {
            if ($dr > 0.0001 || $cr > 0.0001) {
                $insJel->execute([$cid, $jeId, $accId, round($dr, 2), round($cr, 2), $desc, $now, $now]);
            }
        }
    };

    // B. Categories & Products
    $cats = [
        ['CAT-VLV', 'Industrial Valves'],
        ['CAT-ELC', 'Electrical Switchgear'],
        ['CAT-BRG', 'Bearings & Transmission'],
        ['CAT-HYD', 'Hydraulic Fittings'],
        ['CAT-SAF', 'Industrial Safety Gear'],
    ];
    $catIds = [];
    $insCat = $pdo->prepare("INSERT INTO categories (company_id, name, code, status, created_at, updated_at) VALUES (?, ?, ?, 'ACTIVE', ?, ?)");
    foreach ($cats as [$code, $name]) {
        $insCat->execute([$cid, $name, $code . '-' . $cid, $now, $now]);
        $catIds[] = (int)$pdo->lastInsertId();
    }

    $productDefs = [
        ['Brass Ball Valve 25mm', 'VLV-BB25', '84818030', 'Pcs', 0, 850.00, 1250.00, 18.00, 120],
        ['SS304 Gate Valve 50mm', 'VLV-SG50', '84818090', 'Pcs', 0, 2900.00, 4200.00, 18.00, 65],
        ['3-Phase MCB 63A (4-Pole)', 'ELC-MCB63', '85362010', 'Pcs', 1, 1100.00, 1650.00, 18.00, 150],
        ['Industrial Contactor 40A', 'ELC-CNT40', '85364900', 'Pcs', 1, 1450.00, 2150.00, 18.00, 95],
        ['SKF Deep Groove Bearing 6205', 'BRG-6205', '84821011', 'Pcs', 2, 320.00, 480.00, 18.00, 300],
        ['Taper Roller Bearing 30208', 'BRG-30208', '84822011', 'Pcs', 2, 680.00, 990.00, 18.00, 180],
        ['High-Pressure Hydraulic Hose 1/2"', 'HYD-HP12', '40092100', 'Mtr', 3, 410.00, 620.00, 18.00, 250],
        ['Hydraulic Quick Coupler Set', 'HYD-QC01', '84129090', 'Set', 3, 1250.00, 1850.00, 18.00, 80],
        ['Industrial Safety Helmet (IS 2925)', 'SAF-HLM01', '65061010', 'Pcs', 4, 210.00, 340.00, 12.00, 220],
        ['Steel-Toe Safety Shoes (Pair)', 'SAF-SHO02', '64034000', 'Pair', 4, 980.00, 1450.00, 12.00, 110],
        ['Digital Clamp Meter True-RMS', 'ELC-CLM09', '90303310', 'Pcs', 1, 2400.00, 3450.00, 18.00, 45],
        ['Heavy Duty Welding Apron', 'SAF-APR05', '42031090', 'Pcs', 4, 480.00, 720.00, 5.00, 90],
    ];
    $prodIds = [];
    $insProd = $pdo->prepare("INSERT INTO products (company_id, category_id, name, sku, hsn_sac, unit, purchase_price, sales_price, selling_price, tax_rate, gst_rate, current_stock, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
    $insStock = $pdo->prepare("INSERT INTO stock_balances (company_id, branch_id, warehouse_id, product_id, quantity, reserved_quantity, available_quantity, in_transit_quantity, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, 0, ?, ?)");
    $insMove = $pdo->prepare("INSERT INTO stock_movements (company_id, branch_id, warehouse_id, product_id, type, movement_type, direction, quantity, balance_after, unit_cost, total_cost, reference_type, reference_number, movement_date, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, 'IN', 'OPENING_STOCK', 'IN', ?, ?, ?, ?, 'OPENING', ?, ?, 'System', ?, ?)");

    $totalOpeningInvValue = 0.0;
    foreach ($productDefs as [$name, $sku, $hsn, $unit, $catIdx, $cost, $sell, $gst, $qty]) {
        $insProd->execute([$cid, $catIds[$catIdx], $name, $sku, $hsn, $unit, $cost, $sell, $sell, $gst, $gst, $qty, $now, $now]);
        $pid = (int)$pdo->lastInsertId();
        $prodIds[] = ['id' => $pid, 'name' => $name, 'hsn' => $hsn, 'unit' => $unit, 'cost' => $cost, 'sell' => $sell, 'gst' => $gst];
        $q1 = (int)round($qty * 0.65);
        $q2 = $qty - $q1;
        $insStock->execute([$cid, $branchMain, $whMain, $pid, $q1, $q1, $now, $now]);
        $insStock->execute([$cid, $branchSec, $whSec, $pid, $q2, $q2, $now, $now]);
        $insMove->execute([$cid, $branchMain, $whMain, $pid, $q1, $q1, $cost, $q1 * $cost, 'OB-' . $sku, $monthStart, $now, $now]);
        $insMove->execute([$cid, $branchSec, $whSec, $pid, $q2, $q2, $cost, $q2 * $cost, 'OB-' . $sku, $monthStart, $now, $now]);
        $totalOpeningInvValue += ($qty * $cost);
    }

    // Opening Balances Journal Entry (Cash + Bank + Inventory = Share Capital)
    $openCash = 150000.00;
    $openBank = 500000.00;
    $openCapital = round($openCash + $openBank + $totalOpeningInvValue, 2);
    $postJe($branchMain, $monthStart, 'OPENING', 'OPENING', 'OB-01', 'Opening Cash, Bank, Inventory & Capital', [
        [$accIds['100100'], $openCash, 0.0, 'Opening Cash in Hand'],
        [$accIds['100200'], $openBank, 0.0, 'Opening Bank Balance'],
        [$accIds['100400'], $totalOpeningInvValue, 0.0, 'Opening Inventory Stock'],
        [$accIds['300100'], 0.0, $openCapital, 'Opening Share Capital'],
    ]);

    // C. Customers (10 realistic companies)
    $custDefs = [
        ['Bharat Heavy Electricals Trading Co.', '27AAACB4128L1Z9', 'Mumbai', 'Maharashtra', '400001', '27', '9820112233', 'procurement@bhetrading.in', '14 Nariman Point, Mumbai'],
        ['Kalyani Precision Components Pvt Ltd', '27AAACK7732N1Z4', 'Pune', 'Maharashtra', '411026', '27', '9822334455', 'accounts@kalyaniprecision.com', 'Plot B-14, Bhosari MIDC, Pune'],
        ['Navratna Infra Projects LLP', '27AAEFN3301H1Z2', 'Thane', 'Maharashtra', '400604', '27', '9819556677', 'billing@navratnainfra.in', 'Wagle Industrial Estate, Thane'],
        ['Deccan Automation Systems Pvt Ltd', '29AABCD8841Q1Z7', 'Bengaluru', 'Karnataka', '560058', '29', '9845011223', 'finance@deccanautomation.in', 'Peenya Industrial Area, Bengaluru'],
        ['Gujarat Industrial Valves Pvt Ltd', '24AAACG5510P1Z8', 'Ahmedabad', 'Gujarat', '382445', '24', '9825099887', 'purchase@gujaratvalves.com', 'Vatva GIDC Phase IV, Ahmedabad'],
        ['Surya Logistics & Warehousing', '27AABCS6621M1Z1', 'Nashik', 'Maharashtra', '422010', '27', '9823445566', 'ops@suryalogistics.in', 'Ambad MIDC, Nashik'],
        ['Mahalaxmi Engineering Works', '27AABFM9920R1Z3', 'Kolhapur', 'Maharashtra', '416122', '27', '9822990011', 'info@mahalaxmieng.in', 'Shiroli MIDC, Kolhapur'],
        ['Vardhman Techno Fab Pvt Ltd', '24AAACV2218K1Z6', 'Surat', 'Gujarat', '394230', '24', '9825177889', 'accounts@vardhmanfab.in', 'Sachin GIDC, Surat'],
        ['Sahyadri Agro Machinery', '27AABFS4410E1Z5', 'Satara', 'Maharashtra', '415004', '27', '9822661100', 'sales@sahyadriagro.in', 'MIDC Area, Satara'],
        ['Zenith Packaging Industries', '27AAACZ1198D1Z0', 'Navi Mumbai', 'Maharashtra', '400705', '27', '9820884422', 'billing@zenithpackaging.in', 'TTC Industrial Area, Turbhe'],
    ];
    $custIds = [];
    $insCust = $pdo->prepare("INSERT INTO customers (company_id, name, company_name, gstin, city, state, state_code, pincode, phone, email, address_line1, place_of_supply, tax_type, is_active, current_balance, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Regular', 1, 0, ?, ?)");
    foreach ($custDefs as $idx => [$cname, $gstin, $city, $state, $pin, $pos, $phone, $email, $addr]) {
        $bid = ($idx % 2 === 0) ? $branchMain : $branchSec;
        $insCust->execute([$cid, $cname, $cname, $gstin, $city, $state, $pos, $pin, $phone, $email, $addr, $state, $now, $now]);
        $custIds[] = ['id' => (int)$pdo->lastInsertId(), 'name' => $cname, 'gstin' => $gstin, 'pos' => $pos, 'branch_id' => $bid];
    }

    // D. Suppliers (6 realistic vendors)
    $suppDefs = [
        ['Tata Steel Downstream Distribution', '27AAACT2727Q1ZW', 'Mumbai', 'Maharashtra', '400072', '9820771122', 'dispatch@tatasteeldist.in', 'Saki Vihar Road, Mumbai'],
        ['Larsen Industrial Bearings Co.', '27AAACL0140P1Z9', 'Pune', 'Maharashtra', '411019', '9822119900', 'orders@larsenbearings.in', 'Chinchwad East, Pune'],
        ['Finolex Cables & Switchgear', '27AAACF0391D1Z5', 'Pune', 'Maharashtra', '411018', '9822448800', 'billing@finolexswitch.in', 'Pimpri Industrial Area, Pune'],
        ['Bosch Rexroth India Distributors', '29AAACB1290H1Z2', 'Bengaluru', 'Karnataka', '560100', '9845223344', 'supply@rexrothdist.in', 'Electronic City, Bengaluru'],
        ['SKF Precision Spares LLP', '33AAACS6671L1Z8', 'Chennai', 'Tamil Nadu', '600058', '9840112299', 'sales@skfspares.in', 'Ambattur Industrial Estate, Chennai'],
        ['Polycab Electricals Wholesale', '24AAACP8820J1Z1', 'Vadodara', 'Gujarat', '390010', '9825334411', 'accounts@polycabwholesale.in', 'Makarpura GIDC, Vadodara'],
    ];
    $suppIds = [];
    $insSupp = $pdo->prepare("INSERT INTO suppliers (company_id, name, company_name, gstin, city, state, state_code, pincode, phone, email, address_line1, tax_type, is_active, current_balance, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Regular', 1, 0, ?, ?)");
    foreach ($suppDefs as $idx => [$sname, $gstin, $city, $state, $pin, $phone, $email, $addr]) {
        $bid = ($idx % 2 === 0) ? $branchMain : $branchSec;
        $stCode = substr($gstin, 0, 2);
        $insSupp->execute([$cid, $sname, $sname, $gstin, $city, $state, $stCode, $pin, $phone, $email, $addr, $now, $now]);
        $suppIds[] = ['id' => (int)$pdo->lastInsertId(), 'name' => $sname, 'gstin' => $gstin, 'is_igst' => $stCode === '27' ? 0 : 1, 'branch_id' => $bid];
    }

    // E. Quotations (6)
    $insQtn = $pdo->prepare("INSERT INTO quotations (company_id, branch_id, customer_id, quotation_number, quotation_date, valid_until, sub_total, cgst_amount, sgst_amount, igst_amount, total_tax, grand_total, status, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insQtnItem = $pdo->prepare("INSERT INTO quotation_items (company_id, quotation_id, product_id, item_name, hsn_sac, quantity, unit, unit_price, taxable_value, gst_rate, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total_amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $qStatuses = ['ACCEPTED', 'ACCEPTED', 'SENT', 'SENT', 'DRAFT', 'ACCEPTED'];
    for ($i = 0; $i < 6; $i++) {
        $cust = $custIds[$i];
        $prod = $prodIds[$i];
        $qty = 4 + $i;
        $taxable = round($qty * $prod['sell'], 2);
        $isIgst = $cust['pos'] !== '27';
        $tax = round($taxable * ($prod['gst'] / 100), 2);
        $cgst = $isIgst ? 0.0 : round($tax / 2, 2);
        $sgst = $isIgst ? 0.0 : round($tax - $cgst, 2);
        $igst = $isIgst ? $tax : 0.0;
        $gt = round($taxable + $tax, 2);
        $qDate = date('Y-m-d', strtotime("-" . (15 - $i * 2) . " days"));
        $vDate = date('Y-m-d', strtotime($qDate . " +15 days"));
        $qNum = sprintf('QTN-%s-%04d', date('Y'), $i + 1);
        $insQtn->execute([$cid, $cust['branch_id'], $cust['id'], $qNum, $qDate, $vDate, $taxable, $cgst, $sgst, $igst, $tax, $gt, $qStatuses[$i], 'Standard 15-day commercial validity.', $now, $now]);
        $qid = (int)$pdo->lastInsertId();
        $insQtnItem->execute([
            $cid, $qid, $prod['id'], $prod['name'], $prod['hsn'], $qty, $prod['unit'], $prod['sell'], $taxable,
            $prod['gst'], $isIgst ? 0 : $prod['gst'] / 2, $cgst, $isIgst ? 0 : $prod['gst'] / 2, $sgst, $isIgst ? $prod['gst'] : 0, $igst, $gt, $now, $now
        ]);
    }

    // F. Sales Invoices (12) + Receipts
    $insInv = $pdo->prepare("INSERT INTO invoices (company_id, branch_id, warehouse_id, customer_id, customer_name, customer_gstin, invoice_number, invoice_date, due_date, place_of_supply, is_igst, sub_total, cgst_amount, sgst_amount, igst_amount, total_tax, grand_total, amount_paid, amount_due, status, payment_status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insInvItem = $pdo->prepare("INSERT INTO invoice_items (company_id, invoice_id, product_id, item_name, hsn_sac, quantity, unit, unit_price, taxable_value, gst_rate, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, total_amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insPay = $pdo->prepare("INSERT INTO payments (company_id, branch_id, payment_number, receipt_number, payment_type, party_type, party_id, amount, allocated_amount, unallocated_amount, payment_date, payment_mode, reference_number, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'RECEIPT', 'CUSTOMER', ?, ?, ?, 0, ?, 'Bank Transfer', ?, 'POSTED', ?, ?)");
    $insAlloc = $pdo->prepare("INSERT INTO payment_allocations (company_id, payment_id, document_type, document_id, allocated_amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)");

    $invIds = [];
    for ($i = 0; $i < 12; $i++) {
        $cust = $custIds[$i % count($custIds)];
        $prod = $prodIds[$i % count($prodIds)];
        $whId = ($cust['branch_id'] === $branchMain) ? $whMain : $whSec;
        $qty = 5 + ($i % 5);
        $taxable = round($qty * $prod['sell'], 2);
        $isIgst = $cust['pos'] !== '27' ? 1 : 0;
        $tax = round($taxable * ($prod['gst'] / 100), 2);
        $cgst = $isIgst ? 0.0 : round($tax / 2, 2);
        $sgst = $isIgst ? 0.0 : round($tax - $cgst, 2);
        $igst = $isIgst ? $tax : 0.0;
        $gt = round($taxable + $tax, 2);

        $paid = 0.0;
        $pStatus = 'UNPAID';
        if ($i < 6) {
            $paid = $gt;
            $pStatus = 'PAID';
        } elseif ($i < 9) {
            $paid = round($gt * 0.5, 2);
            $pStatus = 'PARTIAL';
        }
        $due = round($gt - $paid, 2);
        $invDate = $recentDate($i);
        $dueDate = date('Y-m-d', strtotime($invDate . " +15 days"));
        $invNum = sprintf('INV-%s-%04d', date('Y'), $i + 1);

        $insInv->execute([
            $cid, $cust['branch_id'], $whId, $cust['id'], $cust['name'], $cust['gstin'], $invNum,
            $invDate, $dueDate, $cust['pos'], $isIgst, $taxable, $cgst, $sgst, $igst, $tax, $gt,
            $paid, $due, $pStatus, $pStatus, $now, $now
        ]);
        $invId = (int)$pdo->lastInsertId();
        $invIds[] = ['id' => $invId, 'num' => $invNum, 'gt' => $gt, 'paid' => $paid, 'due' => $due, 'prod' => $prod, 'qty' => $qty];

        $insInvItem->execute([
            $cid, $invId, $prod['id'], $prod['name'], $prod['hsn'], $qty, $prod['unit'], $prod['sell'], $taxable,
            $prod['gst'], $isIgst ? 0 : $prod['gst'] / 2, $cgst, $isIgst ? 0 : $prod['gst'] / 2, $sgst, $isIgst ? $prod['gst'] : 0, $igst, $gt, $now, $now
        ]);
        $itemId = (int)$pdo->lastInsertId();
        $invIds[count($invIds) - 1]['item_id'] = $itemId;

        $postJe($cust['branch_id'], $invDate, 'SALES_INVOICE', 'INVOICE', (string)$invId, "Sales Invoice {$invNum} - {$cust['name']}", [
            [$accIds['100300'], $gt, 0.0, "Receivable for {$invNum}"],
            [$accIds['400100'], 0.0, $taxable, "Sales revenue for {$invNum}"],
            [$accIds['200200'], 0.0, $tax, "Output GST for {$invNum}"],
        ]);

        if ($paid > 0) {
            $rcpNo = sprintf('RCP-%s-%04d', date('Y'), $i + 1);
            $insPay->execute([$cid, $cust['branch_id'], $rcpNo, $rcpNo, $cust['id'], $paid, $paid, $invDate, 'NEFT-' . (10000 + $i), $now, $now]);
            $payId = (int)$pdo->lastInsertId();
            $insAlloc->execute([$cid, $payId, 'INVOICE', $invId, $paid, $now, $now]);
            $postJe($cust['branch_id'], $invDate, 'RECEIPT', 'PAYMENT', (string)$payId, "Receipt {$rcpNo} against {$invNum}", [
                [$accIds['100200'], $paid, 0.0, "Bank receipt {$rcpNo}"],
                [$accIds['100300'], 0.0, $paid, "Receivable settled {$invNum}"],
            ]);
        }
        if ($due > 0) {
            $pdo->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?")->execute([$due, $cust['id']]);
        }
    }

    // G. Purchase Bills (6) + Payments
    $insPur = $pdo->prepare("INSERT INTO purchases (company_id, branch_id, warehouse_id, supplier_id, supplier_name, supplier_gstin, purchase_number, vendor_invoice_number, purchase_date, due_date, sub_total, cgst_amount, sgst_amount, igst_amount, total_tax, grand_total, amount_paid, amount_due, status, payment_status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insPurItem = $pdo->prepare("INSERT INTO purchase_items (company_id, purchase_id, product_id, item_name, hsn_sac, quantity, unit, unit_price, taxable_value, gst_rate, cgst_rate, cgst_amount, sgst_rate, sgst_amount, igst_rate, igst_amount, tax_amount, total_amount, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $insSPay = $pdo->prepare("INSERT INTO payments (company_id, branch_id, payment_number, payment_type, party_type, party_id, amount, allocated_amount, unallocated_amount, payment_date, payment_mode, reference_number, status, created_at, updated_at) VALUES (?, ?, ?, 'PAYMENT', 'SUPPLIER', ?, ?, ?, 0, ?, 'Bank Transfer', ?, 'POSTED', ?, ?)");

    $purIds = [];
    for ($i = 0; $i < 6; $i++) {
        $supp = $suppIds[$i % count($suppIds)];
        $prod = $prodIds[($i * 2) % count($prodIds)];
        $whId = ($supp['branch_id'] === $branchMain) ? $whMain : $whSec;
        $qty = 8 + $i;
        $taxable = round($qty * $prod['cost'], 2);
        $isIgst = $supp['is_igst'];
        $tax = round($taxable * ($prod['gst'] / 100), 2);
        $cgst = $isIgst ? 0.0 : round($tax / 2, 2);
        $sgst = $isIgst ? 0.0 : round($tax - $cgst, 2);
        $igst = $isIgst ? $tax : 0.0;
        $gt = round($taxable + $tax, 2);

        $paid = ($i < 3) ? $gt : ($i === 3 ? round($gt * 0.4, 2) : 0.0);
        $due = round($gt - $paid, 2);
        $pStatus = $due <= 0.001 ? 'PAID' : ($paid > 0.001 ? 'PARTIAL' : 'UNPAID');
        $pDate = $recentDate($i);
        $dueDate = date('Y-m-d', strtotime($pDate . " +30 days"));
        $pNum = sprintf('PB-%s-%04d', date('Y'), $i + 1);

        $insPur->execute([
            $cid, $supp['branch_id'], $whId, $supp['id'], $supp['name'], $supp['gstin'], $pNum, 'VND-' . (500 + $i),
            $pDate, $dueDate, $taxable, $cgst, $sgst, $igst, $tax, $gt, $paid, $due, $pStatus, $pStatus, $now, $now
        ]);
        $pid = (int)$pdo->lastInsertId();
        $insPurItem->execute([
            $cid, $pid, $prod['id'], $prod['name'], $prod['hsn'], $qty, $prod['unit'], $prod['cost'], $taxable,
            $prod['gst'], $isIgst ? 0 : $prod['gst'] / 2, $cgst, $isIgst ? 0 : $prod['gst'] / 2, $sgst, $isIgst ? $prod['gst'] : 0, $igst, $tax, $gt, $now, $now
        ]);
        $pItemId = (int)$pdo->lastInsertId();
        $purIds[] = ['id' => $pid, 'item_id' => $pItemId, 'prod' => $prod, 'qty' => $qty];

        $postJe($supp['branch_id'], $pDate, 'PURCHASE_BILL', 'PURCHASE', (string)$pid, "Purchase Bill {$pNum} - {$supp['name']}", [
            [$accIds['100400'], $taxable, 0.0, "Inventory inward for {$pNum}"],
            [$accIds['100500'], $tax, 0.0, "Input GST ITC for {$pNum}"],
            [$accIds['200100'], 0.0, $gt, "Payable for {$pNum}"],
        ]);

        if ($paid > 0) {
            $payNo = sprintf('PAY-%s-%04d', date('Y'), $i + 1);
            $insSPay->execute([$cid, $supp['branch_id'], $payNo, $supp['id'], $paid, $paid, $pDate, 'RTGS-' . (20000 + $i), $now, $now]);
            $spId = (int)$pdo->lastInsertId();
            $insAlloc->execute([$cid, $spId, 'PURCHASE', $pid, $paid, $now, $now]);
            $postJe($supp['branch_id'], $pDate, 'PAYMENT', 'PAYMENT', (string)$spId, "Supplier payment {$payNo} against {$pNum}", [
                [$accIds['200100'], $paid, 0.0, "Payable settled {$pNum}"],
                [$accIds['100200'], 0.0, $paid, "Bank payment {$payNo}"],
            ]);
        }
        if ($due > 0) {
            $pdo->prepare("UPDATE suppliers SET current_balance = current_balance + ? WHERE id = ?")->execute([$due, $supp['id']]);
        }
    }

    // H. Expenses (5)
    $expCats = [
        ['Office & Warehouse Rent', 'MIDC Industrial Estate Leasing'],
        ['Freight & Logistics', 'BlueDart & VRL Logistics'],
        ['Electricity & Utilities', 'MSEDCL Industrial Power'],
        ['Staff Welfare', 'Sahyadri Catering Services'],
        ['Cloud & ERP Subscriptions', 'AWS & Zoho Workspace'],
    ];
    $insEC = $pdo->prepare("INSERT INTO expense_categories (company_id, name, created_at, updated_at) VALUES (?, ?, ?, ?)");
    $insExp = $pdo->prepare("INSERT INTO expenses (company_id, branch_id, expense_number, category, payee, expense_date, amount, tax_amount, payment_mode, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0.00, 'Bank Transfer', ?, ?, ?)");
    foreach ($expCats as $idx => [$ecName, $payee]) {
        $insEC->execute([$cid, $ecName, $now, $now]);
        $bid = ($idx % 2 === 0) ? $branchMain : $branchSec;
        $expDate = $recentDate($idx);
        $expAmt = 4500 + ($idx * 1800);
        $expNum = sprintf('EXP-%s-%04d', date('Y'), $idx + 1);
        $insExp->execute([$cid, $bid, $expNum, $ecName, $payee, $expDate, $expAmt, $ecName . ' - Monthly Billing', $now, $now]);
        $expId = (int)$pdo->lastInsertId();
        $postJe($bid, $expDate, 'EXPENSE', 'EXPENSE', (string)$expId, "Expense {$expNum} - {$ecName}", [
            [$accIds['500200'], $expAmt, 0.0, "{$ecName}"],
            [$accIds['100200'], 0.0, $expAmt, "Bank payment for {$expNum}"],
        ]);
    }

    // I. Credit Notes & Debit Notes using CreditDebitNoteService
    $noteSvc = new CreditDebitNoteService();
    // 1. Full return on unpaid invoice #10
    $noteSvc->createCreditNote($cid, [
        'invoice_id' => $invIds[9]['id'],
        'note_type' => 'RETURN',
        'settlement_type' => 'RECEIVABLE_ADJUSTMENT',
        'credit_note_date' => $today,
        'reason' => 'Goods Return / Defective Material',
        'status' => 'ISSUED',
        'items' => [[
            'invoice_item_id' => $invIds[9]['item_id'],
            'quantity' => $invIds[9]['qty'],
            'unit_price' => $invIds[9]['prod']['sell'],
            'return_condition' => 'RESALEABLE',
            'gst_rate' => $invIds[9]['prod']['gst'],
        ]],
    ], 'Admin', true);

    // 2. Partial return + refund on partially paid invoice #7
    $noteSvc->createCreditNote($cid, [
        'invoice_id' => $invIds[6]['id'],
        'note_type' => 'RETURN',
        'settlement_type' => 'REFUND',
        'refund_mode' => 'BANK_TRANSFER',
        'refund_reference' => 'UTR-CN-78412',
        'credit_note_date' => $today,
        'reason' => 'Order Cancellation / Partial Refund',
        'status' => 'ISSUED',
        'items' => [[
            'invoice_item_id' => $invIds[6]['item_id'],
            'quantity' => 3,
            'unit_price' => $invIds[6]['prod']['sell'],
            'return_condition' => 'RESALEABLE',
            'gst_rate' => $invIds[6]['prod']['gst'],
        ]],
    ], 'Admin', true);

    // 3. Post-invoice discount on paid invoice #1
    $noteSvc->createCreditNote($cid, [
        'invoice_id' => $invIds[0]['id'],
        'note_type' => 'DISCOUNT',
        'settlement_type' => 'CUSTOMER_CREDIT',
        'taxable_amount' => 500.00,
        'gst_rate' => $invIds[0]['prod']['gst'],
        'credit_note_date' => $today,
        'reason' => 'Post-Sale Discount / Volume Rebate',
        'status' => 'ISSUED',
    ], 'Admin', true);

    // 4. Purchase return Debit Note on unpaid bill #5
    $noteSvc->createDebitNote($cid, [
        'purchase_id' => $purIds[4]['id'],
        'note_type' => 'RETURN',
        'settlement_type' => 'PAYABLE_ADJUSTMENT',
        'debit_note_date' => $today,
        'reason' => 'Goods Damaged / Defective',
        'status' => 'ISSUED',
        'items' => [[
            'purchase_item_id' => $purIds[4]['item_id'],
            'quantity' => 2,
            'unit_price' => $purIds[4]['prod']['cost'],
            'gst_rate' => $purIds[4]['prod']['gst'],
        ]],
    ], 'Admin', true);

    // 5. Supplier refund Debit Note on paid bill #1
    $noteSvc->createDebitNote($cid, [
        'purchase_id' => $purIds[0]['id'],
        'note_type' => 'PRICE_ADJUSTMENT',
        'settlement_type' => 'REFUND',
        'refund_mode' => 'BANK_TRANSFER',
        'refund_reference' => 'UTR-DN-90122',
        'taxable_amount' => 600.00,
        'gst_rate' => $purIds[0]['prod']['gst'],
        'debit_note_date' => $today,
        'reason' => 'Rate / Price Difference',
        'status' => 'ISSUED',
    ], 'Admin', true);

    // J. Sync chart_of_accounts.current_balance from posted journal_entry_lines
    $pdo->exec("
        UPDATE chart_of_accounts coa
        SET coa.current_balance = COALESCE((
            SELECT CASE
                WHEN coa.account_type IN ('ASSET', 'EXPENSE')
                    THEN SUM(jel.debit_amount - jel.credit_amount)
                ELSE SUM(jel.credit_amount - jel.debit_amount)
            END
            FROM journal_entry_lines jel
            INNER JOIN journal_entries je ON jel.journal_entry_id = je.id
            WHERE jel.account_id = coa.id
              AND je.company_id = {$cid}
              AND je.status = 'POSTED'
        ), 0)
        WHERE coa.company_id = {$cid}
    ");
}

echo "3. Seeding realistic dataset for Company 1 (Apex Industrial Solutions)...\n";
seedCompanyDataset($pdo, 1, 1, 4, 1, 2);

echo "4. Seeding realistic dataset for Company 2 (Sahyadri Precision Engineering)...\n";
$whC2Main = (int)($pdo->query("SELECT id FROM warehouses WHERE company_id = 2 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 3);
$whC2Sec  = (int)($pdo->query("SELECT id FROM warehouses WHERE company_id = 2 ORDER BY id DESC LIMIT 1")->fetchColumn() ?: $whC2Main);
seedCompanyDataset($pdo, 2, 2, 3, $whC2Main, $whC2Sec);

echo "SUCCESS: Cleaned all old demo data and seeded realistic business records.\n";
