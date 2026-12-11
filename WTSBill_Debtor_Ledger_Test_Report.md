# WTSBill ERP – Debtor Ledger Test Report

## 1. Overview
Implemented **Debtor Ledger** under **Accounting → Debtor Ledger** (`/accounting/debtor-ledger`) to provide a customer-wise and consolidated Accounts Receivable ledger built directly from transactional records without creating duplicate journal entries.

## 2. Architecture & Files
- **Service:** `app/Services/PartyLedgerService.php` (`getDebtorLedger()`, `getDebtorSummary()`, `getControlAccountBalance()` for `100300`, `buildPdfHtml()`)
- **Controller:** `app/Controllers/PartyLedgerController.php` (`debtorLedger()`, `debtorExport()` supporting `format=pdf` and `format=excel`)
- **View:** `views/accounting/debtor_ledger.php` (customer selector, branch selector, date range, search, Opening/Debit/Credit/Closing KPI cards, GL `100300` reconciliation bar, Ledger Statement & All-Customer Summary tabs, Print/PDF/Excel actions)
- **Routes & Menu:** `routes/web.php` (`/accounting/debtor-ledger`, `/accounting/debtor-ledger/export`), `includes/menu.php` (`Debtor Ledger` with `ledger.debtors.view`)
- **Permissions:** `ledger.debtors.view` seeded via `database/migrations/2026_12_11_000001_create_proforma_invoices_tables.sql`

## 3. Accounting Rules & Data Sources
- **Opening Balance:** `customers.opening_balance` (respecting `opening_balance_type` Debit/Credit) plus net prior-period transactions before `from_date`.
- **Debits:** Active `invoices` (`grand_total`) and customer `REFUND` / `PAYMENT` rows in `payments`.
- **Credits:** Active `credit_notes` (`amount`) and customer `RECEIPT` rows in `payments` (with `payment_allocations` summary shown in Particulars).
- **Exclusions:** Cancelled, void, draft, and soft-deleted records are excluded.
- **GL Reconciliation:** Compares All-Customer Closing Receivable against GL control account `100300` (`chart_of_accounts` + posted `journal_entry_lines`).

## 4. Observed Database Totals & Test Results (Executed)
- **Observed Active Source Records (`wtsbill_db`):**
  - Sales Invoices: `4` active invoices totaling `₹62,068.00` (`amount_due`: `₹49,678.00`)
  - Credit Notes: `1` active credit note totaling `₹12,390.00`
  - Customer Receipts: `1` receipt totaling `₹5,000.00`
- **Playwright E2E Results:**
  1. **Sidebar Navigation & Route Access:** `Debtor Ledger` link present and `/accounting/debtor-ledger` renders cleanly (`PASS`).
  2. **Table Columns & Running Balance:** Verified `Date`, `Transaction Type`, `Voucher / Invoice Number`, `Particulars`, `Debit (₹)`, `Credit (₹)`, and `Running Balance (₹)` columns plus Opening & Closing balances (`PASS`).
  3. **All-Customer Summary & GL Reconciliation:** Verified `All-Customer Summary` tab (`view_mode=summary`) and GL `100300` reconciliation bar (`PASS`).
  4. **PDF & Excel Exports:** `/accounting/debtor-ledger/export?format=pdf` returned valid `%PDF` bytes; `format=excel` returned UTF-8 BOM CSV with `WTSBill ERP - Debtor Ledger` header (`PASS`).
  5. **Branch Filter:** Verified `select#branch_id` filtering works (`PASS`).
