# WTSBill ERP – Category Cleanup, Spelling Correction & Duplicate Removal Report

## 1. Executive Summary & Before/After Counts

- **Reference supplied category list:** `82` entries
- **Categories in `categories` table immediately prior to cleanup:** `0` (user cleared `categories` in the preceding step; `63` prior records were preserved in backup `database/backups/categories_backup_before_clear_20261204.sql`)
- **Confirmed duplicates & redundant entries merged:** `18`
- **Final cleaned, standardized & deduplicated categories:** `64` (Product: `16`, Service: `13`, Expense: `26`, Tax & Adjustment: `9`)
- **HSN/SAC preservation:** All `64` categories retain `hsn_sac = NULL` (blank); no random HSNs or category codes were copied into HSN fields.
- **Historical transactions & foreign keys:** `0` products linked to categories, `0` subcategories, and `1` unrelated expense record (`IT, Software & Subscriptions`) preserved completely untouched.

---

## 2. Database Backup & Rollback Information

- **Full DB backup before cleanup:** `database/backups/wtsbill_db_backup_before_cleanup_20261204.sql`
- **Prior categories backup (63 rows):** `database/backups/categories_backup_before_clear_20261204.sql`
- **Pre-bulk-insert full backup:** `database/backups/wtsbill_db_backup_before_bulk_categories_20261204.sql`
- **Transaction safety:** All inserts executed inside a MySQL PDO transaction (`beginTransaction()` / `commit()` with automatic `rollBack()` on error).

---

## 3. Original vs Corrected Category Names (64 Retained Categories)

| # | Retained ID | Corrected / Standardized Name | Original Source Name(s) | Classification | HSN/SAC |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | 2 | **Discount** | `Discount` | Tax & Adjustment Category | Blank (`NULL`) |
| 2 | 3 | **Packing / Delivery Charges** | `Packing / Delivery Charges` | Expense Category | Blank (`NULL`) |
| 3 | 4 | **Petrol and Fuel Expenses** | `Petrol and Fuel Expense` | Expense Category | Blank (`NULL`) |
| 4 | 5 | **Professional Tax** | `Professional Tax` | Tax & Adjustment Category | Blank (`NULL`) |
| 5 | 6 | **Property Tax** | `Property Tax` | Tax & Adjustment Category | Blank (`NULL`) |
| 6 | 7 | **CA Fees** | `CA FEE`, `CA Fee` | Expense Category | Blank (`NULL`) |
| 7 | 8 | **Commission Expense** | `Commission Expense` | Expense Category | Blank (`NULL`) |
| 8 | 9 | **Computer and Software Expenses** | `Computer And Software Expenses` | Expense Category | Blank (`NULL`) |
| 9 | 10 | **Charges Charges** | `Charges Charges` | Expense Category | Blank (`NULL`) |
| 10 | 11 | **Charges Credit Note** | `Charges CREDIT NOTE` | Tax & Adjustment Category | Blank (`NULL`) |
| 11 | 12 | **Delivery Charges** | `Charges Delivery charges` | Expense Category | Blank (`NULL`) |
| 12 | 13 | **Installation Charges** | `Charges installation`, `INSTALLATION CHARGES`, `Installation Charges Charges` | Service Category | Blank (`NULL`) |
| 13 | 14 | **Services Charges** | `Charges services`, `SERVICES Charges` | Service Category | Blank (`NULL`) |
| 14 | 15 | **Courier Mini PC** | `Courier Mini PC` | Product / Inventory Category | Blank (`NULL`) |
| 15 | 16 | **Electricity Bill Expenses** | `electricity bill`, `Electricity bill Expenses` | Expense Category | Blank (`NULL`) |
| 16 | 17 | **Electricity Expense** | `Electricity Expense` | Expense Category | Blank (`NULL`) |
| 17 | 18 | **Fee** | `FEE` | Expense Category | Blank (`NULL`) |
| 18 | 19 | **Fees** | `FEES` | Expense Category | Blank (`NULL`) |
| 19 | 20 | **Food and Beverage Expenses** | `Food and Beverage Expenses` | Expense Category | Blank (`NULL`) |
| 20 | 21 | **Freight Charges** | `Freight Charges`, `Freight Charges` | Expense Category | Blank (`NULL`) |
| 21 | 22 | **Firewall** | `FIREWALL` | Product / Inventory Category | Blank (`NULL`) |
| 22 | 23 | **Hardware Materials** | `hardware material` | Product / Inventory Category | Blank (`NULL`) |
| 23 | 24 | **Hardware** | `HARWARE`, `HARDWARE`, `HARDWARE`, `HARDWARE -`, `HARDWARE` | Product / Inventory Category | Blank (`NULL`) |
| 24 | 25 | **Hotel Expenses** | `HOTEL EXPENSES` | Expense Category | Blank (`NULL`) |
| 25 | 26 | **Housekeeping Charges** | `Housekeeping Charges` | Expense Category | Blank (`NULL`) |
| 26 | 27 | **Hardware Laptop Repairing** | `HARDWARE LAPTOP REPAIRING` | Service Category | Blank (`NULL`) |
| 27 | 28 | **Hardware Office Materials** | `HARDWARE OFFICE MATERIAL` | Product / Inventory Category | Blank (`NULL`) |
| 28 | 29 | **Hardware Projector** | `HARDWARE PROJECTOR` | Product / Inventory Category | Blank (`NULL`) |
| 29 | 30 | **Office Expense** | `Office Expense`, `Office Expense` | Expense Category | Blank (`NULL`) |
| 30 | 31 | **Office Material** | `OFFICE MATERIAL`, `Office Material` | Product / Inventory Category | Blank (`NULL`) |
| 31 | 32 | **Office Rent** | `OFFICE RENT` | Expense Category | Blank (`NULL`) |
| 32 | 33 | **Office Maintenance** | `Office Maintenance` | Service Category | Blank (`NULL`) |
| 33 | 34 | **Office Calibration** | `Office Calibration -` | Service Category | Blank (`NULL`) |
| 34 | 35 | **Operating System** | `OPERATING SYSTEM` | Product / Inventory Category | Blank (`NULL`) |
| 35 | 36 | **Redeem Cash-Back** | `Redeem Cash-Back` | Tax & Adjustment Category | Blank (`NULL`) |
| 36 | 37 | **Rent Expense** | `Rent Expense`, `Rent Expense` | Expense Category | Blank (`NULL`) |
| 37 | 38 | **RD Payment** | `RD Payment` | Tax & Adjustment Category | Blank (`NULL`) |
| 38 | 39 | **Salary Expense** | `Salary Expense` | Expense Category | Blank (`NULL`) |
| 39 | 40 | **Cloud Security** | `SECURITY cloud` | Product / Inventory Category | Blank (`NULL`) |
| 40 | 41 | **Server** | `SERVER`, `SERVER SERVER` | Product / Inventory Category | Blank (`NULL`) |
| 41 | 42 | **Services** | `SERVICES`, `SERVICES SERVICES` | Service Category | Blank (`NULL`) |
| 42 | 43 | **Services Room Rent Charges** | `SERVICES ROOM RENT CHARGES` | Service Category | Blank (`NULL`) |
| 43 | 44 | **Software** | `SOFTWARE` | Product / Inventory Category | Blank (`NULL`) |
| 44 | 45 | **Software and Services** | `Software And Services` | Service Category | Blank (`NULL`) |
| 45 | 46 | **Software Support and Maintenance** | `Software Support and Maintenance`, `Software support And maintinice` | Service Category | Blank (`NULL`) |
| 46 | 47 | **Support and Maintenance** | `support And maintinice support and maintinice` | Service Category | Blank (`NULL`) |
| 47 | 48 | **Support Service Charges** | `Support Service Charges` | Service Category | Blank (`NULL`) |
| 48 | 49 | **Support Services** | `Support Service Support Services` | Service Category | Blank (`NULL`) |
| 49 | 50 | **Tea Expenses** | `tea` | Expense Category | Blank (`NULL`) |
| 50 | 51 | **Telephone and Mobile Bill Expense** | `Telephone and Mobile Bill Expense` | Expense Category | Blank (`NULL`) |
| 51 | 52 | **Transportation Charges** | `Transportation Charges`, `Transportation Charges`, `TRANSPORT CHARGES` | Expense Category | Blank (`NULL`) |
| 52 | 53 | **Transportation and Travel Expenses** | `Transportation And Travel Expense` | Expense Category | Blank (`NULL`) |
| 53 | 54 | **TCS** | `TCS` | Tax & Adjustment Category | Blank (`NULL`) |
| 54 | 55 | **TDS** | `TDS` | Tax & Adjustment Category | Blank (`NULL`) |
| 55 | 56 | **Wages and Hamali Expense** | `Wages and Hamali Expense` | Expense Category | Blank (`NULL`) |
| 56 | 57 | **GST** | `GST` | Tax & Adjustment Category | Blank (`NULL`) |
| 57 | 58 | **Maintenance** | `Maintenance` | Service Category | Blank (`NULL`) |
| 58 | 59 | **Meal Expenses** | `meal` | Expense Category | Blank (`NULL`) |
| 59 | 60 | **Microsoft Licenses** | `MICROSOFT LICENSE` | Product / Inventory Category | Blank (`NULL`) |
| 60 | 61 | **Visiting Cards** | `Visiting Card` | Product / Inventory Category | Blank (`NULL`) |
| 61 | 62 | **Visiting Charges** | `VISITING CHARGES` | Expense Category | Blank (`NULL`) |
| 62 | 63 | **Antivirus** | `ANTIVIRUS` | Product / Inventory Category | Blank (`NULL`) |
| 63 | 64 | **Jewellery Materials** | `jewelry MATERIAL` | Product / Inventory Category | Blank (`NULL`) |
| 64 | 65 | **Licenses** | `LICENS` | Product / Inventory Category | Blank (`NULL`) |

---

## 4. Confirmed Duplicates & Merged Records (18 Entries)

| Ref # | Original Duplicate / Typo | Merged Into (Retained) | Reason |
| :--- | :--- | :--- | :--- |
| 9 | `CA Fee` | **CA Fees** | Merged duplicate of CA FEE -> CA Fees |
| 18 | `Electricity bill Expenses` | **Electricity Bill Expenses** | Standardized Title Case (Manual review vs Electricity Expense) |
| 23 | `Freight Charges` | **Freight Charges** | Exact duplicate merged -> Freight Charges |
| 28 | `HARDWARE` | **Hardware** | Standardized Title Case |
| 30 | `HARDWARE` | **Hardware** | Exact duplicate merged -> Hardware |
| 31 | `HARDWARE -` | **Hardware** | Trailing hyphen duplicate merged -> Hardware |
| 32 | `HARDWARE` | **Hardware** | Exact duplicate merged -> Hardware |
| 37 | `Office Expense` | **Office Expense** | Exact duplicate merged -> Office Expense |
| 41 | `Office Material` | **Office Material** | Case duplicate merged -> Office Material |
| 47 | `Rent Expense` | **Rent Expense** | Exact duplicate merged -> Rent Expense |
| 51 | `SERVER SERVER` | **Server** | Redundant repeated word merged -> Server |
| 53 | `SERVICES Charges` | **Services Charges** | Standardized Title Case |
| 55 | `SERVICES SERVICES` | **Services** | Redundant repeated word merged -> Services |
| 59 | `Software support And maintinice` | **Software Support and Maintenance** | Spelling fix & merged duplicate -> Software Support and Maintenance |
| 66 | `Transportation Charges` | **Transportation Charges** | Exact duplicate merged -> Transportation Charges |
| 70 | `TRANSPORT CHARGES` | **Transportation Charges** | Merged duplicate -> Transportation Charges |
| 79 | `INSTALLATION CHARGES` | **Installation Charges** | Standardized Title Case |
| 80 | `Installation Charges Charges` | **Installation Charges** | Redundant word & duplicate merged -> Installation Charges |

---

## 5. Removed or Deactivated Categories

- **Confirmed duplicates removed via consolidation:** `18` redundant/duplicate variants from the 82-item reference list were consolidated into their canonical retained category.
- **Prior table clear:** `63` raw rows from the earlier bulk import had already been cleared by user request (backed up in `database/backups/categories_backup_before_clear_20261204.sql`) prior to inserting the `64` cleaned records.

---

## 6. Categories Requiring Manual Review (Kept Distinct)

Per Section 4, these categories were **not** auto-merged and remain distinct pending accounting/transaction review:

- `Electricity Expense` vs `Electricity Bill Expenses`
- `Fee` vs `Fees`
- `Hardware Materials` vs `Hardware Office Materials`
- `Software` vs `Software and Services`
- `Server` *(merged `SERVER` + `SERVER SERVER`; `Server Services` not present in supplied list)*
- `Services` vs `Support Services`
- `TCS`, `TDS`, `GST`
- `RD Payment`
- `Redeem Cash-Back`
- `Charges Charges`
- `Courier Mini PC`
- `Office Calibration`
- `Charges Credit Note`

---

## 7. Old ID → Retained ID Mapping (From Prior 63-Row Backup)

| Old ID | Old Name | Retained ID | Retained Standardized Name |
| :--- | :--- | :--- | :--- |
| 9 | `Discount` | 2 | Discount |
| 10 | `Packing / Delivery Charges` | 3 | Packing / Delivery Charges |
| 11 | `Petrol and Fuel Expense` | 4 | Petrol and Fuel Expenses |
| 12 | `Professional Tax` | 5 | Professional Tax |
| 13 | `Property Tax` | 6 | Property Tax |
| 14 | `CA FEE` | 7 | CA Fees |
| 15 | `Commission Expense` | 8 | Commission Expense |
| 16 | `Computer And Software Expenses` | 9 | Computer and Software Expenses |
| 17 | `Charges Charges` | 10 | Charges Charges |
| 18 | `Charges CREDIT NOTE` | 11 | Charges Credit Note |
| 19 | `Charges Delivery charges` | 12 | Delivery Charges |
| 20 | `Charges installation` | 13 | Installation Charges |
| 21 | `Charges services` | 14 | Services Charges |
| 22 | `Courier Mini PC` | 15 | Courier Mini PC |
| 25 | `Electricity bill Expenses` | 16 | Electricity Bill Expenses |
| 27 | `FEES` | 19 | Fees |
| 28 | `Food and Beverage Expenses` | 20 | Food and Beverage Expenses |
| 29 | `Freight Charges` | 21 | Freight Charges |
| 30 | `FIREWALL` | 22 | Firewall |
| 31 | `hardware material` | 23 | Hardware Materials |
| 33 | `HOTEL EXPENSES` | 25 | Hotel Expenses |
| 34 | `HARDWARE` | 24 | Hardware |
| 35 | `Housekeeping Charges` | 26 | Housekeeping Charges |
| 37 | `HARDWARE LAPTOP REPAIRING` | 27 | Hardware Laptop Repairing |
| 38 | `HARDWARE OFFICE MATERIAL` | 28 | Hardware Office Materials |
| 39 | `HARDWARE PROJECTOR` | 29 | Hardware Projector |
| 40 | `Office Expense` | 30 | Office Expense |
| 41 | `OFFICE MATERIAL` | 31 | Office Material |
| 42 | `OFFICE RENT` | 32 | Office Rent |
| 43 | `Office Maintenance` | 33 | Office Maintenance |
| 44 | `Office Calibration -` | 34 | Office Calibration |
| 45 | `OPERATING SYSTEM` | 35 | Operating System |
| 46 | `Redeem Cash-Back` | 36 | Redeem Cash-Back |
| 47 | `Rent Expense` | 37 | Rent Expense |
| 48 | `RD Payment` | 38 | RD Payment |
| 49 | `Salary Expense` | 39 | Salary Expense |
| 50 | `SECURITY cloud` | 40 | Cloud Security |
| 51 | `SERVER` | 41 | Server |
| 54 | `SERVICES Charges` | 14 | Services Charges |
| 55 | `SERVICES ROOM RENT CHARGES` | 43 | Services Room Rent Charges |
| 57 | `SOFTWARE` | 44 | Software |
| 58 | `Software And Services` | 45 | Software and Services |
| 59 | `Software Support and Maintenance` | 46 | Software Support and Maintenance |
| 61 | `support And maintinice support and maintinice` | 47 | Support and Maintenance |
| 62 | `Support Service Charges` | 48 | Support Service Charges |
| 64 | `tea` | 50 | Tea Expenses |
| 65 | `Telephone and Mobile Bill Expense` | 51 | Telephone and Mobile Bill Expense |
| 66 | `Transportation Charges` | 52 | Transportation Charges |
| 67 | `Transportation And Travel Expense` | 53 | Transportation and Travel Expenses |
| 68 | `TCS` | 54 | TCS |
| 69 | `TDS` | 55 | TDS |
| 70 | `TRANSPORT CHARGES` | 52 | Transportation Charges |
| 71 | `Wages and Hamali Expense` | 56 | Wages and Hamali Expense |
| 72 | `GST` | 57 | GST |
| 73 | `Maintenance` | 58 | Maintenance |
| 74 | `meal` | 59 | Meal Expenses |
| 75 | `MICROSOFT LICENSE` | 60 | Microsoft Licenses |
| 76 | `Visiting Card` | 61 | Visiting Cards |
| 77 | `VISITING CHARGES` | 62 | Visiting Charges |
| 78 | `ANTIVIRUS` | 63 | Antivirus |
| 79 | `INSTALLATION CHARGES` | 13 | Installation Charges |
| 80 | `Installation Charges Charges` | 13 | Installation Charges |
| 81 | `jewelry MATERIAL` | 64 | Jewellery Materials |

---

## 8. Actual Testing Results (Playwright & MySQL)

1. **Database Check:** `SELECT COUNT(*) AS total_clean_categories, SUM(hsn_sac IS NULL) AS blank_hsn FROM categories;` → `64` total, `64` blank HSN. **PASS**
2. **Categories Page (`/categories`):** Verified `64` rows rendered with sequential serial numbers `1` to `64`. **PASS**
3. **Category Filter Buttons:** Verified `Product=16`, `Service=13`, `Expense=26`, `Tax & Adj=9` (sum `= 64`). **PASS**
4. **CRUD Verification:** Created temporary `PW_Cleanup_Verify`, opened Edit modal, and deleted it; table returned to `64` rows. **PASS**
5. **Product & Expense Dropdowns:** Verified `/products` `#prod-category` (`65` options) and `/expenses` `#exp-category` (`65` options, including `Jewellery Materials`). **PASS**
6. **Reports Hub (`/reports/hub`):** Verified Sales & Tax Invoice Register loads cleanly with unchanged financial totals. **PASS**
