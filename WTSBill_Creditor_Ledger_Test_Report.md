# WTSBill ERP – Creditor Ledger Test Report

## 1. Overview
Implemented **Creditor Ledger** under **Accounting → Creditor Ledger** (`/accounting/creditor-ledger`) to provide a supplier-wise and consolidated Accounts Payable ledger built directly from transactional records without creating duplicate journal entries.

## 2. Architecture & Files
- **Service:** `app/Services/PartyLedgerService.php` (`getCreditorLedger()`, `getCreditorSummary()`, `getControlAccountBalance()` for `200100`, `buildPdfHtml()`)
- **Controller:** `app/Controllers/PartyLedgerController.php` (`creditorLedger()`, `creditorExport()` supporting `format=pdf` and `format=excel`)
- **View:** `views/accounting/creditor_ledger.php` (supplier selector, branch selector, date range, search, Opening/Debit/Credit/Closing KPI cards, GL `200100` reconciliation bar, Ledger Statement & All-Supplier Summary tabs, Print/PDF/Excel actions)
- **Routes & Menu:** `routes/web.php` (`/accounting/creditor-ledger`, `/accounting/creditor-ledger/export`), `includes/menu.php` (`Creditor Ledger` with `ledger.creditors.view`)
- **Permissions:** `ledger.creditors.view` seeded via `database/migrations/2026_12_11_000001_create_proforma_invoices_tables.sql`

## 3. Accounting Rules & Data Sources
- **Opening Balance:** `suppliers.opening_balance` plus net prior-period transactions before `from_date`.
- **Credits (Payable Increases):** Active `purchases` (`grand_total`) and supplier `REFUND` / `RECEIPT` rows in `payments`.
- **Debits (Payable Decreases):** Active `debit_notes` (`amount`) and supplier `PAYMENT` rows in `payments` (with `payment_allocations` summary shown in Particulars).
- **Exclusions:** Cancelled, void, draft, and soft-deleted records are excluded.
- **GL Reconciliation:** Compares All-Supplier Closing Payable against GL control account `200100` (`chart_of_accounts` + posted `journal_entry_lines`).

## 4. Observed Database Totals & Test Results (Executed)
- **Observed Active Source Records (`wtsbill_db`):**
  - Purchase Bills: `1` active bill totaling `₹5,405.00` (`amount_due`: `₹0.00`)
  - Debit Notes: `1` active debit note totaling `₹5,000.00`
  - Supplier Payments/Receipts: `1` `PAYMENT` (`₹4,370.00`), `1` `RECEIPT` (`₹5,405.00`), `1` `payment_allocations` row (`₹5,405.00`)
- **Playwright E2E Results:**
  1. **Sidebar Navigation & Route Access:** `Creditor Ledger` link present and `/accounting/creditor-ledger` renders cleanly (`PASS`).
  2. **Table Columns & Running Balance:** Verified `Date`, `Transaction Type`, `Voucher / Bill Number`, `Particulars`, `Debit (₹)`, `Credit (₹)`, and `Running Balance (₹)` columns plus Opening & Closing balances (`PASS`).
  3. **All-Supplier Summary & GL Reconciliation:** Verified `All-Supplier Summary` tab (`view_mode=summary`) and GL `200100` reconciliation bar (`PASS`).
  4. **PDF & Excel Exports:** `/accounting/creditor-ledger/export?format=pdf` returned valid `%PDF` bytes; `format=excel` returned UTF-8 BOM CSV with `WTSBill ERP - Creditor Ledger` header (`PASS`).
