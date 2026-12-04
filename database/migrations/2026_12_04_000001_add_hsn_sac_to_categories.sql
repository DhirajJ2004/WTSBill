-- Migration: Add hsn_sac column to categories table while preserving legacy code column
-- Date: 2026-12-04

ALTER TABLE `categories`
    ADD COLUMN IF NOT EXISTS `hsn_sac` VARCHAR(16) NULL DEFAULT NULL AFTER `code`;

-- Add index for company + hsn_sac lookups (ignore if already exists)
CREATE INDEX IF NOT EXISTS `idx_categories_hsn_sac` ON `categories` (`company_id`, `hsn_sac`);

-- Safe conditional backfill: only copy legacy `code` into `hsn_sac` if it is already
-- a valid 4, 6, or 8-digit numeric Indian HSN/SAC code. Legacy non-HSN codes (e.g. ELEC-01)
-- remain NULL in `hsn_sac` and are preserved in `code` for review.
UPDATE `categories`
SET `hsn_sac` = TRIM(`code`)
WHERE `hsn_sac` IS NULL
  AND `code` IS NOT NULL
  AND TRIM(`code`) REGEXP '^[0-9]{4}([0-9]{2}){0,2}$';
