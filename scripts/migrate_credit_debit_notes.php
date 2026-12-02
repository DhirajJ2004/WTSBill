<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/Core/Autoloader.php';
\WTSBill\Core\Autoloader::register();
require_once dirname(__DIR__) . '/app/Core/helpers.php';
if (class_exists(\WTSBill\Core\Env::class)) {
    \WTSBill\Core\Env::load(dirname(__DIR__) . '/.env');
}

$host = $_ENV['DB_HOST'] ?? '127.0.0.1';
$db   = $_ENV['DB_DATABASE'] ?? 'wtsbill_db';
$user = $_ENV['DB_USERNAME'] ?? 'root';
$pass = $_ENV['DB_PASSWORD'] ?? '';

$pdo = new PDO("mysql:host={$host};dbname={$db};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

function hasColumn(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$table}` LIKE ?");
    $stmt->execute([$column]);
    return (bool)$stmt->fetch();
}

function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
{
    if (!hasColumn($pdo, $table, $column)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        echo "Added {$table}.{$column}\n";
    }
}

// 1. credit_notes columns
addColumnIfMissing($pdo, 'credit_notes', 'note_type', "VARCHAR(30) NOT NULL DEFAULT 'RETURN' AFTER `original_invoice_number`");
addColumnIfMissing($pdo, 'credit_notes', 'settlement_type', "VARCHAR(30) NOT NULL DEFAULT 'RECEIVABLE_ADJUSTMENT' AFTER `status`");
addColumnIfMissing($pdo, 'credit_notes', 'refund_mode', "VARCHAR(40) NULL DEFAULT NULL AFTER `settlement_type`");
addColumnIfMissing($pdo, 'credit_notes', 'refund_reference', "VARCHAR(120) NULL DEFAULT NULL AFTER `refund_mode`");
addColumnIfMissing($pdo, 'credit_notes', 'refund_amount', "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `refund_reference`");
addColumnIfMissing($pdo, 'credit_notes', 'warehouse_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `branch_id`");
addColumnIfMissing($pdo, 'credit_notes', 'journal_entry_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `notes`");
addColumnIfMissing($pdo, 'credit_notes', 'customer_credit_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `journal_entry_id`");
addColumnIfMissing($pdo, 'credit_notes', 'refund_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `customer_credit_id`");
addColumnIfMissing($pdo, 'credit_notes', 'approved_by', "VARCHAR(120) NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'credit_notes', 'approved_at', "DATETIME NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'credit_notes', 'issued_by', "VARCHAR(120) NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'credit_notes', 'issued_at', "DATETIME NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'credit_notes', 'cancelled_by', "VARCHAR(120) NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'credit_notes', 'cancelled_at', "DATETIME NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'credit_notes', 'cancellation_reason', "TEXT NULL DEFAULT NULL");

// 2. credit_note_items columns
addColumnIfMissing($pdo, 'credit_note_items', 'invoice_item_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `credit_note_id`");
addColumnIfMissing($pdo, 'credit_note_items', 'return_condition', "VARCHAR(30) NOT NULL DEFAULT 'RESALEABLE' AFTER `quantity`");
addColumnIfMissing($pdo, 'credit_note_items', 'restock_qty', "DECIMAL(15,3) NOT NULL DEFAULT 0.000 AFTER `return_condition`");

// 3. debit_notes columns
addColumnIfMissing($pdo, 'debit_notes', 'note_type', "VARCHAR(30) NOT NULL DEFAULT 'RETURN' AFTER `original_purchase_number`");
addColumnIfMissing($pdo, 'debit_notes', 'settlement_type', "VARCHAR(30) NOT NULL DEFAULT 'PAYABLE_ADJUSTMENT' AFTER `status`");
addColumnIfMissing($pdo, 'debit_notes', 'refund_mode', "VARCHAR(40) NULL DEFAULT NULL AFTER `settlement_type`");
addColumnIfMissing($pdo, 'debit_notes', 'refund_reference', "VARCHAR(120) NULL DEFAULT NULL AFTER `refund_mode`");
addColumnIfMissing($pdo, 'debit_notes', 'refund_amount', "DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `refund_reference`");
addColumnIfMissing($pdo, 'debit_notes', 'warehouse_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `branch_id`");
addColumnIfMissing($pdo, 'debit_notes', 'journal_entry_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `notes`");
addColumnIfMissing($pdo, 'debit_notes', 'supplier_credit_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `journal_entry_id`");
addColumnIfMissing($pdo, 'debit_notes', 'refund_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `supplier_credit_id`");
addColumnIfMissing($pdo, 'debit_notes', 'approved_by', "VARCHAR(120) NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'debit_notes', 'approved_at', "DATETIME NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'debit_notes', 'issued_by', "VARCHAR(120) NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'debit_notes', 'issued_at', "DATETIME NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'debit_notes', 'cancelled_by', "VARCHAR(120) NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'debit_notes', 'cancelled_at', "DATETIME NULL DEFAULT NULL");
addColumnIfMissing($pdo, 'debit_notes', 'cancellation_reason', "TEXT NULL DEFAULT NULL");

// 4. debit_note_items columns
addColumnIfMissing($pdo, 'debit_note_items', 'purchase_item_id', "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `debit_note_id`");
addColumnIfMissing($pdo, 'debit_note_items', 'return_condition', "VARCHAR(30) NOT NULL DEFAULT 'RETURNED_TO_VENDOR' AFTER `quantity`");
addColumnIfMissing($pdo, 'debit_note_items', 'stock_reduced_qty', "DECIMAL(15,3) NOT NULL DEFAULT 0.000 AFTER `return_condition`");

// 5. supplier_credits table (mirror of customer_credits)
$pdo->exec("
CREATE TABLE IF NOT EXISTS `supplier_credits` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `company_id` BIGINT UNSIGNED NOT NULL,
    `branch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `supplier_id` BIGINT UNSIGNED NOT NULL,
    `credit_type` VARCHAR(40) NOT NULL DEFAULT 'DEBIT_NOTE',
    `source_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `applied_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `remaining_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `status` VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    KEY `idx_sc_company_supplier` (`company_id`, `supplier_id`),
    KEY `idx_sc_source` (`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");
echo "Ensured supplier_credits table\n";

// 6. Permissions for Credit Notes & Debit Notes
$newPerms = [
    ['View Credit Notes', 'credit_notes.view', 'credit_notes', 'view', 'View sales credit notes and returns.'],
    ['Create Credit Notes', 'credit_notes.create', 'credit_notes', 'create', 'Create draft or issued credit notes.'],
    ['Edit Credit Notes', 'credit_notes.edit', 'credit_notes', 'edit', 'Edit draft credit notes.'],
    ['Approve Credit Notes', 'credit_notes.approve', 'credit_notes', 'approve', 'Approve, issue, or cancel credit notes.'],
    ['View Debit Notes', 'debit_notes.view', 'debit_notes', 'view', 'View purchase debit notes and returns.'],
    ['Create Debit Notes', 'debit_notes.create', 'debit_notes', 'create', 'Create draft or issued debit notes.'],
    ['Edit Debit Notes', 'debit_notes.edit', 'debit_notes', 'edit', 'Edit draft debit notes.'],
    ['Approve Debit Notes', 'debit_notes.approve', 'debit_notes', 'approve', 'Approve, issue, or cancel debit notes.'],
];

$insPerm = $pdo->prepare("INSERT IGNORE INTO `permissions` (`name`, `slug`, `module`, `action`, `description`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, NOW(), NOW())");
foreach ($newPerms as $p) {
    $insPerm->execute($p);
}

// Grant to admin, accountant, sales_executive (credit_notes), inventory_manager (debit_notes view/create)
$roleMap = [
    'admin' => ['credit_notes.view', 'credit_notes.create', 'credit_notes.edit', 'credit_notes.approve', 'debit_notes.view', 'debit_notes.create', 'debit_notes.edit', 'debit_notes.approve'],
    'accountant' => ['credit_notes.view', 'credit_notes.create', 'credit_notes.edit', 'credit_notes.approve', 'debit_notes.view', 'debit_notes.create', 'debit_notes.edit', 'debit_notes.approve'],
    'sales_executive' => ['credit_notes.view', 'credit_notes.create', 'credit_notes.edit'],
    'inventory_manager' => ['debit_notes.view', 'debit_notes.create', 'credit_notes.view'],
    'auditor' => ['credit_notes.view', 'debit_notes.view'],
    'viewer' => ['credit_notes.view', 'debit_notes.view'],
];

$getRole = $pdo->prepare("SELECT id FROM `roles` WHERE slug = ? LIMIT 1");
$getPerm = $pdo->prepare("SELECT id FROM `permissions` WHERE slug = ? LIMIT 1");
$insRP = $pdo->prepare("INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES (?, ?)");

foreach ($roleMap as $roleSlug => $slugs) {
    $getRole->execute([$roleSlug]);
    $roleId = $getRole->fetchColumn();
    if (!$roleId) {
        continue;
    }
    foreach ($slugs as $slug) {
        $getPerm->execute([$slug]);
        $permId = $getPerm->fetchColumn();
        if ($permId) {
            $insRP->execute([$roleId, $permId]);
        }
    }
}
echo "Ensured credit_notes and debit_notes permissions\n";
