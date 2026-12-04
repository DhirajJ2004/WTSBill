# WTSBill ERP – Optional HSN/SAC Number in Printed Reports

## Summary
Implemented the **`[x] Include HSN/SAC Number`** print/export preference (checked by default) across all product-level reports and stock transfer print views, with session persistence and consistent behavior across browser view, browser print, PDF export, Excel export, and CSV export.

---

## Report Coverage

### Supported Product-Level Reports (Checkbox Shown)
1. **Item-wise Sales Report** (`item_sales` via `/reports/hub`) — `HSN / SAC` column beside `Item Name`
2. **Item-wise Purchase Report** (`item_purchase` via `/reports/hub`) — `HSN / SAC` column beside `Item Name`
3. **Stock Summary & Closing Stock Valuation** (`stock_summary` via `/reports/hub`) — `HSN / SAC` column beside `Category`
4. **Low Stock & Reorder Alert Report** (`low_stock` via `/reports/hub`) — `HSN / SAC` column beside `Category`
5. **Stock Movement Register** (`stock_movement` via `/reports/hub`) — `HSN / SAC` column beside `Item Name`
6. **Stock Transfer Note Print** (`/inventory/transfers/{id}/print`) — `HSN/SAC` column beside `SKU`

### Non-Product Reports (Checkbox Omitted)
- Invoice-level / accounting / party-level reports (`sales_register`, `purchase_register`, `customer_sales`, `supplier_purchases`, `credit_notes`, `debit_notes`, `challans`, `outstanding_payables`, `journal_register`, `expense_summary`, `day_book`) do not display the HSN/SAC toggle because they do not contain product-level rows.

---

## Changed Files

1. [`app/Services/CaBusinessReportsService.php`](app/Services/CaBusinessReportsService.php)
   - Added `include_hsn` (default `true`) and `supports_hsn_option` metadata to `getReport()`.
   - Updated `stockSummary()`, `stockMovement()`, `itemSales()`, and `itemPurchase()` to conditionally include or completely omit the `HSN / SAC` column from `$columns`, `$rows`, and `$totals`, widening `Item Name` to absorb the freed space when disabled and displaying `-` gracefully when HSN/SAC is missing.
2. [`app/Controllers/ReportController.php`](app/Controllers/ReportController.php)
   - Updated `caHub()` and `caHubExport()` to read `include_hsn` from query parameters and persist the preference in `Session::set('report_include_hsn', ...)` for the current report session.
3. [`views/partials/ca_report_header.php`](views/partials/ca_report_header.php)
   - Added the **`Include HSN/SAC Number`** checkbox (`#ca-include-hsn-checkbox`) in `.ca-actions-bar` (`.no-print`) when `$caSupportsHsnOption` is enabled, plus `window.toggleCaIncludeHsn()` to update Export PDF / Export Excel links and reload the report with `include_hsn=1|0`.
4. [`views/reports/ca_hub.php`](views/reports/ca_hub.php)
   - Propagated `include_hsn` into `$exportParams` and added a hidden `#hub-include-hsn` input in `.ca-filter-form` so clicking **Generate** preserves the checkbox state.
5. [`views/inventory/transfers/print.php`](views/inventory/transfers/print.php)
   - Added the **`Include HSN/SAC Number`** checkbox in `.print-btn-bar` (`.no-print`) and `toggleTransferHsn()` to hide `.hsn-col`, widen `Product Item Description` (`45%` → `55%`), and adjust the total row `colSpan` (`4` → `3`).

---

## Test Results (Playwright & Live App Verification)

Verified against `http://localhost/WTSBill/reports/hub` using a temporary test dataset containing one product with HSN (`84713010`) and one product with missing HSN (`''`), then cleaned up afterward:

| Test Case | Observed Result | Status |
|---|---|---|
| 1. Default / Checkbox Enabled (`item_sales`) | `#ca-include-hsn-checkbox` visible and `checked: True`; headers `['SR.', 'ITEM NAME', 'HSN / SAC', 'SOLD QTY', 'TAXABLE VALUE', 'GST', 'TOTAL VALUE']`; `84713010` displayed | Pass |
| 2. Missing HSN/SAC Handling | Product `Test Service Missing HSN` rendered `-` in `HSN / SAC` column with intact layout and totals | Pass |
| 3. Checkbox Disabled (`include_hsn=0`) | `HSN / SAC` column completely removed from headers, rows, and totals (`['SR.', 'ITEM NAME', 'SOLD QTY', 'TAXABLE VALUE', 'GST', 'TOTAL VALUE']`) | Pass |
| 4. Browser Print Media (`@media print`) | `HSN / SAC` header visible when enabled (`True`), completely absent when disabled (`count = 0`) | Pass |
| 5. PDF Export (`/reports/hub/export?format=pdf`) | HTTP `200`, valid `%PDF-` binary for both enabled (`29,768` bytes) and disabled (`29,506` bytes) | Pass |
| 6. Excel Export (`/reports/hub/export?format=excel`) | HTTP `200`; `HSN / SAC` and `84713010` present when enabled (`True`), absent when disabled (`False`) | Pass |
| 7. Session Persistence & Non-Product Reports | Switching to `stock_summary` preserved `checked: False` until re-enabled; `sales_register` showed `0` HSN checkboxes; `0` JS page errors | Pass |
