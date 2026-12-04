# WTSBill ERP – Category HSN Implementation Report

## 1. Summary

Replaced the legacy **Category Code** / **Taxonomy Code** UI labels in the Category module with **HSN Number**, added a dedicated nullable `hsn_sac` column to `categories` via a safe non-destructive migration, integrated automatic category-to-product HSN population with manual override and existing-product protection, and verified end-to-end behavior in the running application using Playwright.

---

## 2. Database Migration

- **Migration File:** `database/migrations/2026_12_04_000001_add_hsn_sac_to_categories.sql`
- **Changes Applied:**
  - Added `hsn_sac VARCHAR(16) NULL DEFAULT NULL AFTER code` to `categories`.
  - Added index `idx_categories_hsn_sac` on `categories(hsn_sac)`.
- **Data Preservation:**
  - Existing `categories.code` column and values (e.g., `id=1`, `name='wlcetirc'`, `code='ELEC-01'`) were preserved untouched.
  - Legacy category codes were **not** copied into `hsn_sac` (`hsn_sac` remains `NULL` until explicitly entered).

---

## 3. Modified Source Files

| File | Summary of Changes |
| :--- | :--- |
| `database/migrations/2026_12_04_000001_add_hsn_sac_to_categories.sql` | Safe schema migration adding nullable `hsn_sac` column and index to `categories`. |
| `app/Controllers/InventoryController.php` | Updated `categoriesIndex()`, `categoryStore()`, and `categoryUpdate()` to select, validate (optional 4, 6, or 8-digit Indian HSN/SAC `/^[0-9]{4}([0-9]{2}){0,2}$/`), and persist `hsn_sac` without modifying existing products' HSN values. |
| `app/Controllers/ProductController.php` | Updated `index()` and `show()` category queries to include `hsn_sac`. |
| `views/inventory/categories.php` | Replaced "Category Code" / "Taxonomy Code" / "taxonomy codes" UI labels with "HSN Number"; replaced modal input `#cat-code` with `#cat-hsn` (`name="hsn_sac"`); added client-side 4/6/8-digit HSN validation in `saveCategory()`. |
| `views/inventory/products.php` | Added `data-hsn` attribute on `#prod-category` options and `onProductCategoryChange()` to auto-populate `#prod-hsn` when adding a product, leave blank if category has no HSN, allow manual override, and protect existing products' saved HSN values. |
| `views/inventory/product_show.php` | Added `data-hsn` attribute on `#f-category` options and `onShowProductCategoryChange()` to populate `#f-hsn` only when blank. |

---

## 4. Browser Testing Results (Playwright)

Executed against `http://localhost/WTSBill` logged in as `admin@wtsbill.com`:

1. **UI Labels Check:** Verified `Category Code` and `Taxonomy Code` are absent on `/categories` and `HSN Number` is displayed. **PASS**
2. **HSN Validation:** Entered invalid HSN `12AB` in Add Category modal; rejected with inline/modal validation error requiring 4, 6, or 8 digits. **PASS**
3. **Create Category with HSN:** Created `PW_Cat_With_HSN` with HSN `85369010`; verified `85369010` appeared in the categories table. **PASS**
4. **Edit Category HSN:** Edited `PW_Cat_With_HSN` HSN from `85369010` to `85369090`; verified table updated to `85369090`. **PASS**
5. **Create Category without HSN:** Created `PW_Cat_No_HSN` with blank HSN; verified creation succeeded. **PASS**
6. **Product Form Auto-Population & Blank Category Handling:** On `/products`, selecting `PW_Cat_With_HSN` auto-populated `#prod-hsn` with `85369090`; switching to `PW_Cat_No_HSN` cleared `#prod-hsn`; switching back auto-populated `85369090` and saved `PW_Prod_Auto`. **PASS**
7. **Product-Level HSN Override:** Selected `PW_Cat_With_HSN`, overrode `#prod-hsn` to `84818020`, and saved `PW_Prod_Override`. **PASS**
8. **Existing Product HSN Protection:** Edited `PW_Cat_With_HSN` HSN to `85371000`; verified `PW_Prod_Auto` retained `85369090` and `PW_Prod_Override` retained `84818020`. **PASS**
9. **Reports & `Include HSN/SAC Number` Checkbox:** Verified `/reports/hub?report=item_sales` renders `#ca-include-hsn-checkbox` checked by default, and toggling it updates the PDF export URL (`include_hsn=0` when unchecked, removed when re-checked). **PASS**
10. **Cleanup:** Temporary `PW_%` test records were removed from `products` and `categories` after test verification.
