# WTSBill ERP – Proforma Invoice Implementation Report

## 1. Overview
Implemented the **Proforma Invoice** module under **Sales → Proforma Invoice** (`/sales/proforma`) as a strictly preliminary, non-posting commercial document workflow. Proforma Invoices do not create Accounts Receivable, revenue, GST liability, or inventory movements until explicitly converted into a final Tax Invoice.

## 2. Database Migration
- **Migration file:** `database/migrations/2026_12_11_000001_create_proforma_invoices_tables.sql`
- **Tables created:**
  - `proforma_invoices` (header metadata, customer, validity date, payment terms, GST/IGST totals, lifecycle `status`, `converted_to_invoice`, `converted_invoice_id`, soft-delete & timestamps)
  - `proforma_invoice_items` (product/manual line items, category, HSN/SAC, quantity, unit price, discount, GST/CGST/SGST/IGST breakdown)
- **Permissions seeded & assigned:**
  - `proforma.view`, `proforma.create`, `proforma.edit`, `proforma.cancel`, `proforma.export`, `proforma.print`

## 3. Modified & Created Files
- `database/migrations/2026_12_11_000001_create_proforma_invoices_tables.sql`
- `app/Controllers/ProformaController.php` — full CRUD, `PI-YYYYMM-XXXX` auto-numbering, duplicate, status workflow (`DRAFT`, `SENT`, `APPROVED`, `CONVERTED`, `CANCELLED`), duplicate-safe `convertToInvoice()` using `FOR UPDATE` locking + `InvoiceNumberService::acquireInvoiceNumber()`, print view, Dompdf PDF export (`Include HSN/SAC Number` support), and WhatsApp/Email share integration.
- `views/sales/proforma_index.php` — register/history with status KPIs, search/date/customer/status filters, and row actions (Print, PDF, Share, Edit, Approve, Convert to Invoice, Duplicate, Cancel).
- `views/sales/proforma_form.php` — create/edit form with customer selector + quick-create customer modal, category & manual/catalog line items, live CGST+SGST / IGST calculation, payment terms, validity date, notes, and terms & conditions.
- `views/sales/proforma_print.php` — print & PDF template with `Include HSN/SAC Number` toggle.
- `routes/web.php` — registered `/sales/proforma*` routes with Auth, CSRF, and Gate middleware.
- `includes/menu.php` — added **Proforma Invoice** under **Sales**.

## 4. Verification & Test Results (Executed)
All PHP files passed `php -l` syntax checks, and end-to-end Playwright + MySQL verification passed:
1. **Sidebar Navigation:** Verified `Proforma Invoice` appears in `#erp-sidebar` under Sales (`PASS`).
2. **Create Proforma Invoice:** Created `PI-202612-0003` (`ID=10`, Grand Total `₹2,360.00`) via `/sales/proforma/create` (`POST /sales/proforma -> 201`, `PASS`).
3. **Zero Accounting Impact Before Conversion:** Verified `journal_entries` count remained `3 -> 3`, `invoices` count remained `4 -> 4`, and customer `current_balance` remained `0.0 -> 0.0` (`PASS`).
4. **Print & PDF Export:** Verified `/sales/proforma/{id}/print` rendered the Proforma number and HSN/SAC (`8471`), and `/sales/proforma/{id}/pdf?download=1` returned HTTP `200` with valid `%PDF` bytes (`PASS`).
5. **Convert to Tax Invoice:** Converted `PI-202612-0003` via `POST /sales/proforma/{id}/convert` -> HTTP `200` (`INV-2026-0005`, `invoice_id=20`, Proforma status updated to `CONVERTED`, `PASS`).

## 5. Remaining Notes
- Temporary E2E test records (`PI #10` and `Invoice #20`) were cleaned up after verification so production/local data remains clean.
