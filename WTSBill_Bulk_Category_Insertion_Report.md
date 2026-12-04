# WTSBill ERP – Bulk Category Insertion Report

## 1. Summary

- **Total supplied entries:** 82
- **Exact duplicates detected (case-insensitive & whitespace-normalized):** 8
- **Unique category names:** 74
- **Newly inserted categories:** 74
- **Categories already existing before insertion:** 0
- **Categories skipped:** 0

---

## 2. Database Backup & Schema Inspection

- **Backup file:** `database/backups/wtsbill_db_backup_before_bulk_categories_20261204.sql` (417,402 bytes, created via `mysqldump` prior to insertion).
- **Schema structure:** WTSBill uses a single `categories` table (`id, company_id, name, code, hsn_sac, created_at, updated_at, parent_category_id, description, status`) with no separate `type` column. Per requirements, all unique categories were inserted into `categories` for `company_id = 1` with `status = 'ACTIVE'`, `hsn_sac = NULL` (blank), and classification recorded in `description`.
- **Existing category preserved:** `id = 1`, `name = 'wlcetirc'`, `code = 'ELEC-01'`, `hsn_sac = NULL`, `status = 'ACTIVE'` remained completely untouched.
- **Idempotency verified:** Re-running the insertion script a second time inserted `0` new rows and detected all `74` unique categories as already existing.

---

## 3. Exact Duplicates Detected (8 Entries)

Detected by trimming leading/trailing spaces, collapsing internal whitespace, and comparing case-insensitively:

- Entry #9: `CA Fee` (duplicate of `CA FEE`)
- Entry #23: `Freight Charges` (duplicate of `Freight Charges`)
- Entry #30: `HARDWARE` (duplicate of `HARDWARE`)
- Entry #32: `HARDWARE` (duplicate of `HARDWARE`)
- Entry #37: `Office Expense` (duplicate of `Office Expense`)
- Entry #41: `Office Material` (duplicate of `OFFICE MATERIAL`)
- Entry #47: `Rent Expense` (duplicate of `Rent Expense`)
- Entry #66: `Transportation Charges` (duplicate of `Transportation Charges`)

> **Note:** Entries `#9` (`CA Fee` vs `#6 CA FEE`) and `#41` (`Office Material` vs `#38 OFFICE MATERIAL`) differ only in capitalization; under the case-insensitive exact-duplicate rule and MySQL `utf8mb4_unicode_ci` / `InventoryController` `LOWER(name)` uniqueness check, one record was inserted for each.

---

## 4. Newly Inserted Categories (74 Records)

| # | DB ID | Category Name | Internal Code | Classification (`description`) | HSN/SAC |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1 | 9 | Discount | `DISC` | Tax & Adjustment Category | Blank (`NULL`) |
| 2 | 10 | Packing / Delivery Charges | `PACK` | Expense Category | Blank (`NULL`) |
| 3 | 11 | Petrol and Fuel Expense | `PETR` | Expense Category | Blank (`NULL`) |
| 4 | 12 | Professional Tax | `PROF` | Tax & Adjustment Category | Blank (`NULL`) |
| 5 | 13 | Property Tax | `PROP` | Tax & Adjustment Category | Blank (`NULL`) |
| 6 | 14 | CA FEE | `CAFE` | Expense Category | Blank (`NULL`) |
| 7 | 15 | Commission Expense | `COMM` | Expense Category | Blank (`NULL`) |
| 8 | 16 | Computer And Software Expenses | `COMP` | Expense Category | Blank (`NULL`) |
| 9 | 17 | Charges Charges | `CHAR` | Expense Category | Blank (`NULL`) |
| 10 | 18 | Charges CREDIT NOTE | `CHAR-2` | Tax & Adjustment Category | Blank (`NULL`) |
| 11 | 19 | Charges Delivery charges | `CHAR-3` | Expense Category | Blank (`NULL`) |
| 12 | 20 | Charges installation | `CHAR-4` | Service Category | Blank (`NULL`) |
| 13 | 21 | Charges services | `CHAR-5` | Service Category | Blank (`NULL`) |
| 14 | 22 | Courier Mini PC | `COUR` | Product / Inventory Category | Blank (`NULL`) |
| 15 | 23 | electricity bill | `ELEC` | Expense Category | Blank (`NULL`) |
| 16 | 24 | Electricity Expense | `ELEC-2` | Expense Category | Blank (`NULL`) |
| 17 | 25 | Electricity bill Expenses | `ELEC-3` | Expense Category | Blank (`NULL`) |
| 18 | 26 | FEE | `FEE` | Expense Category | Blank (`NULL`) |
| 19 | 27 | FEES | `FEES` | Expense Category | Blank (`NULL`) |
| 20 | 28 | Food and Beverage Expenses | `FOOD` | Expense Category | Blank (`NULL`) |
| 21 | 29 | Freight Charges | `FREI` | Expense Category | Blank (`NULL`) |
| 22 | 30 | FIREWALL | `FIRE` | Product / Inventory Category | Blank (`NULL`) |
| 23 | 31 | hardware material | `HARD` | Product / Inventory Category | Blank (`NULL`) |
| 24 | 32 | HARWARE | `HARW` | Product / Inventory Category | Blank (`NULL`) |
| 25 | 33 | HOTEL EXPENSES | `HOTE` | Expense Category | Blank (`NULL`) |
| 26 | 34 | HARDWARE | `HARD-2` | Product / Inventory Category | Blank (`NULL`) |
| 27 | 35 | Housekeeping Charges | `HOUS` | Expense Category | Blank (`NULL`) |
| 28 | 36 | HARDWARE - | `HARD-3` | Product / Inventory Category | Blank (`NULL`) |
| 29 | 37 | HARDWARE LAPTOP REPAIRING | `HARD-4` | Service Category | Blank (`NULL`) |
| 30 | 38 | HARDWARE OFFICE MATERIAL | `HARD-5` | Product / Inventory Category | Blank (`NULL`) |
| 31 | 39 | HARDWARE PROJECTOR | `HARD-6` | Product / Inventory Category | Blank (`NULL`) |
| 32 | 40 | Office Expense | `OFFI` | Expense Category | Blank (`NULL`) |
| 33 | 41 | OFFICE MATERIAL | `OFFI-2` | Product / Inventory Category | Blank (`NULL`) |
| 34 | 42 | OFFICE RENT | `OFFI-3` | Expense Category | Blank (`NULL`) |
| 35 | 43 | Office Maintenance | `OFFI-4` | Service Category | Blank (`NULL`) |
| 36 | 44 | Office Calibration - | `OFFI-5` | Service Category | Blank (`NULL`) |
| 37 | 45 | OPERATING SYSTEM | `OPER` | Product / Inventory Category | Blank (`NULL`) |
| 38 | 46 | Redeem Cash-Back | `REDE` | Tax & Adjustment Category | Blank (`NULL`) |
| 39 | 47 | Rent Expense | `RENT` | Expense Category | Blank (`NULL`) |
| 40 | 48 | RD Payment | `RDPA` | Tax & Adjustment Category | Blank (`NULL`) |
| 41 | 49 | Salary Expense | `SALA` | Expense Category | Blank (`NULL`) |
| 42 | 50 | SECURITY cloud | `SECU` | Product / Inventory Category | Blank (`NULL`) |
| 43 | 51 | SERVER | `SERV` | Product / Inventory Category | Blank (`NULL`) |
| 44 | 52 | SERVER SERVER | `SERV-2` | Product / Inventory Category | Blank (`NULL`) |
| 45 | 53 | SERVICES | `SERV-3` | Service Category | Blank (`NULL`) |
| 46 | 54 | SERVICES Charges | `SERV-4` | Service Category | Blank (`NULL`) |
| 47 | 55 | SERVICES ROOM RENT CHARGES | `SERV-5` | Service Category | Blank (`NULL`) |
| 48 | 56 | SERVICES SERVICES | `SERV-6` | Service Category | Blank (`NULL`) |
| 49 | 57 | SOFTWARE | `SOFT` | Product / Inventory Category | Blank (`NULL`) |
| 50 | 58 | Software And Services | `SOFT-2` | Service Category | Blank (`NULL`) |
| 51 | 59 | Software Support and Maintenance | `SOFT-3` | Service Category | Blank (`NULL`) |
| 52 | 60 | Software support And maintinice | `SOFT-4` | Service Category | Blank (`NULL`) |
| 53 | 61 | support And maintinice support and maintinice | `SUPP` | Service Category | Blank (`NULL`) |
| 54 | 62 | Support Service Charges | `SUPP-2` | Service Category | Blank (`NULL`) |
| 55 | 63 | Support Service Support Services | `SUPP-3` | Service Category | Blank (`NULL`) |
| 56 | 64 | tea | `TEA` | Expense Category | Blank (`NULL`) |
| 57 | 65 | Telephone and Mobile Bill Expense | `TELE` | Expense Category | Blank (`NULL`) |
| 58 | 66 | Transportation Charges | `TRAN` | Expense Category | Blank (`NULL`) |
| 59 | 67 | Transportation And Travel Expense | `TRAN-2` | Expense Category | Blank (`NULL`) |
| 60 | 68 | TCS | `TCS` | Tax & Adjustment Category | Blank (`NULL`) |
| 61 | 69 | TDS | `TDS` | Tax & Adjustment Category | Blank (`NULL`) |
| 62 | 70 | TRANSPORT CHARGES | `TRAN-3` | Expense Category | Blank (`NULL`) |
| 63 | 71 | Wages and Hamali Expense | `WAGE` | Expense Category | Blank (`NULL`) |
| 64 | 72 | GST | `GST` | Tax & Adjustment Category | Blank (`NULL`) |
| 65 | 73 | Maintenance | `MAIN` | Service Category | Blank (`NULL`) |
| 66 | 74 | meal | `MEAL` | Expense Category | Blank (`NULL`) |
| 67 | 75 | MICROSOFT LICENSE | `MICR` | Product / Inventory Category | Blank (`NULL`) |
| 68 | 76 | Visiting Card | `VISI` | Product / Inventory Category | Blank (`NULL`) |
| 69 | 77 | VISITING CHARGES | `VISI-2` | Expense Category | Blank (`NULL`) |
| 70 | 78 | ANTIVIRUS | `ANTI` | Product / Inventory Category | Blank (`NULL`) |
| 71 | 79 | INSTALLATION CHARGES | `INST` | Service Category | Blank (`NULL`) |
| 72 | 80 | Installation Charges Charges | `INST-2` | Service Category | Blank (`NULL`) |
| 73 | 81 | jewelry MATERIAL | `JEWE` | Product / Inventory Category | Blank (`NULL`) |
| 74 | 82 | LICENS | `LICE` | Product / Inventory Category | Blank (`NULL`) |

---

## 5. Categories Already Existing & Skipped

- **Pre-existing categories in database:** `wlcetirc` (`id = 1`, `code = ELEC-01`, `hsn_sac = NULL`, `status = ACTIVE`) — preserved unchanged.
- **Already existing from supplied list during Run 1:** `0`
- **Skipped due to errors:** `0`

---

## 6. Verification & Browser Testing Results (Playwright)

Executed against `http://localhost/WTSBill` logged in as `admin@wtsbill.com`:

1. **Database Verification:** `SELECT COUNT(*) AS total_categories, SUM(hsn_sac IS NULL) AS blank_hsn_count FROM categories;` returned `total_categories = 75`, `blank_hsn_count = 75`. **PASS**
2. **Categories Listing (`/categories`):** Verified all `75` categories (`1` existing + `74` newly inserted) render in `#categories-table`. **PASS**
3. **Search Filter:** Typed `FIREWALL` in `#category-search`; filtered down to 1 matching row and cleared back to `75` rows. **PASS**
4. **Edit Category Modal:** Opened Edit modal for `FIREWALL`; verified `#cat-name` loaded `FIREWALL` and `#cat-hsn` was blank. **PASS**
5. **Product Category Dropdown (`/products`):** Verified `#prod-category` contains `76` options (placeholder + `75` categories). **PASS**
6. **Sales Invoice Category Dropdown (`/sales/invoices/create`):** Verified newly inserted categories (e.g., `MICROSOFT LICENSE`) appear in the invoice line-item category dropdown. **PASS**
7. **Expenses Module (`/expenses`):** Verified `/expenses` and `#exp-category` load cleanly without errors. **PASS**
