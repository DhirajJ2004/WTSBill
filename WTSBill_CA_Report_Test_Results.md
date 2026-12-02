# WTSBill ERP – CA Report Testing Results (With Demo Data)

**Test Date:** 2026-12-02  
**Authenticated User:** `demo.admin@wtsbill.test` (`company_id = 2`)  
**Browser:** Headless Chromium (Playwright)

## 1. Report Pages Tested (21 / 21 Passed — HTTP 200, 0 Console/Page Errors)
- Profit & Loss (`/WTSBill/reports/profit-loss?from=2026-09-01&to=2026-12-02`) — HTTP `200`
- Balance Sheet (`/WTSBill/reports/balance-sheet`) — HTTP `200`
- Trial Balance (`/WTSBill/reports/trial-balance`) — HTTP `200`
- GSTR-1 Compliance (`/WTSBill/reports/gst?from=2026-09-01&to=2026-12-02`) — HTTP `200`
- GSTR-3B Summary (`/WTSBill/reports/gstr-3b?from_date=2026-09-01&to_date=2026-12-02`) — HTTP `200`
- GST Sales Register (`/WTSBill/reports/gst-registers?tab=sales&from_date=2026-09-01&to_date=2026-12-02`) — HTTP `200`
- GST Purchase Register (`/WTSBill/reports/gst-registers?tab=purchases&from_date=2026-09-01&to_date=2026-12-02`) — HTTP `200`
- Invoice Payment Status (`/WTSBill/reports/invoice-payment-status`) — HTTP `200`
- Receivables Aging (`/WTSBill/reports/receivables-aging`) — HTTP `200`
- General Ledger (`/WTSBill/accounting/ledger?from_date=2026-09-01&to_date=2026-12-02`) — HTTP `200`
- Cash Book (`/WTSBill/accounting/cash-bank?tab=cash`) — HTTP `200`
- Bank Book (`/WTSBill/accounting/cash-bank?tab=bank`) — HTTP `200`
- CA Hub: Sales Register, Customer-wise Sales, Purchase Register, Supplier-wise Purchases, Outstanding Payables, Day Book, Expense Summary, Stock Summary, Low Stock — all HTTP `200`

## 2. PDF & Excel Export Verification (10 / 10 Passed — HTTP 200, Valid Headers)
- Profit & Loss: PDF (`30,441` bytes), Excel (`5,945` bytes)
- GSTR-1: PDF (`36,898` bytes), Excel (`17,146` bytes)
- Trial Balance: PDF (`25,444` bytes), Excel (`3,675` bytes)
- CA Hub Sales Register: PDF (`38,071` bytes), Excel (`18,304` bytes)
- CA Hub Purchase Register: PDF (`34,044` bytes)
- CA Hub Stock Summary: PDF (`37,425` bytes)
