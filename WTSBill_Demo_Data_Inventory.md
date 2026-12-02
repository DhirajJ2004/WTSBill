# WTSBill ERP – Demo Data Inventory

**Environment:** Local XAMPP (`http://localhost/WTSBill/`, MySQL `wtsbill_db`)  
**Pre-Demo Backup:** `storage/backups/wtsbill_pre_demo_20261202.sql` (628,708 bytes)  
**Isolation:** Dedicated Demo Company (`company_id = 2`, `DEMO Enterprise Solutions Pvt Ltd`, GSTIN `27DEMOX0000D1Z5`). Existing `company_id = 1` records were not modified or deleted.

## 1. Demo Login Credentials
- **Demo Admin:** `demo.admin@wtsbill.test` / `DemoPass#2026!`
- **Demo Accountant:** `demo.accountant@wtsbill.test` / `DemoPass#2026!`

## 2. Seeded Record Counts (`company_id = 2`)
| Record Type | Prefix / Identifier | Count |
|---|---|---:|
| Demo Company | `DEMO Enterprise Solutions Pvt Ltd` | 1 |
| Demo Branches | `DEMO-PNQ`, `DEMO-BOM` | 2 |
| Demo Warehouses | `DEMO-WH1`, `DEMO-WH2` | 2 |
| Demo Users | `demo.admin@wtsbill.test`, `demo.accountant@wtsbill.test` | 2 |
| Customers | `Demo Customer 01` .. `Demo Customer 10` (intra-state, inter-state, B2C) | 10 |
| Suppliers | `Demo Supplier 01` .. `Demo Supplier 05` (intra-state, inter-state) | 5 |
| Product Categories | `DEMO Electricals` .. `DEMO Services` | 5 |
| Products / Items | `DEMO-SKU-001` .. `DEMO-SKU-020` (0%, 5%, 12%, 18%, 28% GST; 4 low-stock) | 20 |
| Expense Categories | `DEMO Office Rent` .. `DEMO Software & IT` | 5 |
| Sales Invoices | `DEMO-INV-001` .. `DEMO-INV-020` (Paid, Partial, Multi-Partial, Unpaid, Overdue) | 20 |
| Quotations | `DEMO-QTN-001` .. `DEMO-QTN-008` | 8 |
| Purchase Bills | `DEMO-PUR-001` .. `DEMO-PUR-012` (Paid, Partial, Unpaid) | 12 |
| Credit Notes | `DEMO-CN-001` .. `DEMO-CN-004` | 4 |
| Debit Notes | `DEMO-DN-001` .. `DEMO-DN-003` | 3 |
| Delivery Challans | `DEMO-DC-001` .. `DEMO-DC-005` | 5 |
| Expenses | `DEMO-EXP-001` .. `DEMO-EXP-010` | 10 |
| Payment Records | `DEMO-PAY-001` .. `DEMO-PAY-020` | 20 |
| Receipt Records | `DEMO-RCP-001` .. `DEMO-RCP-015` | 15 |
| Journal Entries | `DEMO-JE-0001` .. `DEMO-JE-0105` | 105 |
| Stock Movements | `OPENING_STOCK`, `PURCHASE`, `SALE` | 52 |

## 3. Safe Cleanup
Run `php scripts/cleanup_demo_data.php` to delete **only** `company_id = 2` (`DEMO Enterprise Solutions Pvt Ltd`) and its scoped child rows in foreign-key dependency order, leaving `company_id = 1` untouched.
