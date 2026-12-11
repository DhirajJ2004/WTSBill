-- Migration: Create Proforma Invoices & Proforma Invoice Items tables + RBAC permissions
-- Safe, idempotent migration

CREATE TABLE IF NOT EXISTS `proforma_invoices` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT(20) UNSIGNED NOT NULL,
    `branch_id` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
    `customer_id` BIGINT(20) UNSIGNED NOT NULL,
    `proforma_number` VARCHAR(64) NOT NULL,
    `proforma_date` DATE NOT NULL,
    `valid_until` DATE NULL DEFAULT NULL,
    `reference_no` VARCHAR(255) NULL DEFAULT NULL,
    `kind_attn` VARCHAR(255) NULL DEFAULT NULL,
    `payment_terms` VARCHAR(255) NULL DEFAULT NULL,
    `payment_days` INT(11) NOT NULL DEFAULT 0,
    `place_of_supply_state_code` VARCHAR(10) NULL DEFAULT '27',
    `billing_address` TEXT NULL DEFAULT NULL,
    `shipping_address` TEXT NULL DEFAULT NULL,
    `sub_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `discount_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `taxable_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `cgst_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `sgst_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_tax` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `round_off` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `grand_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `is_igst` TINYINT(1) NOT NULL DEFAULT 0,
    `status` VARCHAR(32) NOT NULL DEFAULT 'DRAFT',
    `notes` TEXT NULL DEFAULT NULL,
    `terms` TEXT NULL DEFAULT NULL,
    `converted_to_invoice` TINYINT(1) NOT NULL DEFAULT 0,
    `converted_invoice_id` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
    `created_by` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    `deleted_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_proforma_company_number` (`company_id`, `proforma_number`),
    KEY `idx_proforma_company_status` (`company_id`, `status`),
    KEY `idx_proforma_customer` (`customer_id`),
    KEY `idx_proforma_branch` (`branch_id`),
    KEY `idx_proforma_converted_inv` (`converted_invoice_id`),
    CONSTRAINT `fk_proforma_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_proforma_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `proforma_invoice_items` (
    `id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `company_id` BIGINT(20) UNSIGNED NOT NULL,
    `proforma_invoice_id` BIGINT(20) UNSIGNED NOT NULL,
    `product_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
    `category_id` BIGINT(20) UNSIGNED NULL DEFAULT NULL,
    `item_name` VARCHAR(255) NOT NULL,
    `description` TEXT NULL DEFAULT NULL,
    `hsn_sac` VARCHAR(16) NULL DEFAULT NULL,
    `quantity` DECIMAL(15,3) NOT NULL DEFAULT 1.000,
    `unit` VARCHAR(64) NOT NULL DEFAULT 'Pcs',
    `unit_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `discount_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `discount_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `taxable_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `gst_rate` DECIMAL(5,2) NOT NULL DEFAULT 18.00,
    `cgst_rate` DECIMAL(5,2) NOT NULL DEFAULT 9.00,
    `cgst_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `sgst_rate` DECIMAL(5,2) NOT NULL DEFAULT 9.00,
    `sgst_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `igst_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `igst_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_proforma_items_parent` (`proforma_invoice_id`),
    KEY `idx_proforma_items_company` (`company_id`),
    KEY `idx_proforma_items_category` (`category_id`),
    CONSTRAINT `fk_proforma_items_parent` FOREIGN KEY (`proforma_invoice_id`) REFERENCES `proforma_invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed RBAC permissions (idempotent)
INSERT IGNORE INTO `permissions` (`name`, `slug`, `created_at`, `updated_at`) VALUES
('View Proforma Invoices', 'proforma.view', NOW(), NOW()),
('Create Proforma Invoices', 'proforma.create', NOW(), NOW()),
('Edit Proforma Invoices', 'proforma.edit', NOW(), NOW()),
('Cancel Proforma Invoices', 'proforma.cancel', NOW(), NOW()),
('Export Proforma Invoices', 'proforma.export', NOW(), NOW()),
('Print Proforma Invoices', 'proforma.print', NOW(), NOW()),
('View Debtor Ledger', 'ledger.debtors.view', NOW(), NOW()),
('View Creditor Ledger', 'ledger.creditors.view', NOW(), NOW());

-- Grant all new permissions to Admin role (slug = 'admin')
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE LOWER(r.slug) IN ('admin', 'super_admin')
  AND p.slug IN (
    'proforma.view', 'proforma.create', 'proforma.edit', 'proforma.cancel',
    'proforma.export', 'proforma.print', 'ledger.debtors.view', 'ledger.creditors.view'
  );

-- Grant Accountant ledger & proforma view/export
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE LOWER(r.slug) = 'accountant'
  AND p.slug IN (
    'proforma.view', 'proforma.export', 'proforma.print', 'ledger.debtors.view', 'ledger.creditors.view'
  );

-- Grant Sales proforma permissions
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE LOWER(r.slug) = 'sales'
  AND p.slug IN (
    'proforma.view', 'proforma.create', 'proforma.edit', 'proforma.print', 'proforma.export'
  );
