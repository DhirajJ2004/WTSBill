# WTSBill ERP – Demo Financial Reconciliation Report

**Demo Company:** `DEMO Enterprise Solutions Pvt Ltd` (`company_id = 2`)  
**Period Covered:** `01-09-2026` to `20-11-2026` (3 months)

## 1. Double-Entry Journal Reconciliation
| Metric | Amount (INR) |
|---|---:|
| Total Posted Debits (`journal_entry_lines.debit_amount`) | ₹ 8,91,344.70 |
| Total Posted Credits (`journal_entry_lines.credit_amount`) | ₹ 8,91,344.70 |
| **Net Variance** | **₹ 0.00** |

## 2. Sales & Receivables Reconciliation (`invoices`)
| Metric | Amount (INR) |
|---|---:|
| Total Billed (`SUM(grand_total)` across 20 invoices) | ₹ 91,207.20 |
| Total Paid (`SUM(amount_paid)` across 15 receipts) | ₹ 33,035.80 |
| Total Outstanding (`SUM(amount_due)`) | ₹ 58,171.40 |
| **Variance (`grand_total - amount_paid - amount_due`)** | **₹ 0.00** |

## 3. Purchases & Payables Reconciliation (`purchases`)
| Metric | Amount (INR) |
|---|---:|
| Total Billed (`SUM(grand_total)` across 12 bills) | ₹ 71,095.00 |
| Total Paid (`SUM(amount_paid)`) | ₹ 35,895.00 |
| Total Outstanding (`SUM(amount_due)`) | ₹ 35,200.00 |
| **Variance (`grand_total - amount_paid - amount_due`)** | **₹ 0.00** |

## 4. Production Isolation Check
- `SELECT COUNT(*) FROM invoices WHERE company_id = 1` &rarr; **`0`** (real company untouched).
