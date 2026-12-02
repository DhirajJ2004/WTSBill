<?php
/**
 * WTSBill ERP — CA-Friendly Profit & Loss Statement View (Database-Driven)
 */
use WTSBill\Core\View;

$pl = $pl ?? [];
$branches = $branches ?? [];
$from = (string)($pl['from'] ?? date('Y-04-01'));
$to = (string)($pl['to'] ?? date('Y-m-d'));
$branchId = (int)($pl['branch_id'] ?? 0);

$revenue = (float)($pl['revenue'] ?? 0);
$creditNotes = (float)($pl['credit_notes'] ?? 0);
$netRevenue = (float)($pl['net_revenue'] ?? 0);
$cogs = (float)($pl['cogs'] ?? 0);
$grossProfit = (float)($pl['gross_profit'] ?? 0);
$expRows = $pl['exp_rows'] ?? [];
$totalExpenses = (float)($pl['total_expenses'] ?? 0);
$netProfit = (float)($pl['net_profit'] ?? 0);

$exportQuery = http_build_query(['from' => $from, 'to' => $to, 'branch_id' => $branchId]);

$caReportTitle = 'Statement of Profit & Loss';
$caReportSubtitle = 'Operating revenue, Cost of Goods Sold (COGS), operating & administrative expenses, and net profit before tax';
$caCompany = $pl['company'] ?? [];
$caPeriodLabel = $pl['period_label'] ?? '';
$caFinancialYear = $pl['financial_year'] ?? '';
$caReferenceNo = 'PL-' . date('Ymd');
$caExportBaseUrl = '/reports/profit-loss/export?' . $exportQuery;
$caBadgeText = $netProfit >= 0 ? 'Net Surplus' : 'Net Deficit';
$caBadgeClass = $netProfit >= 0 ? 'is-success' : 'is-danger';
$caSummaryCards = [
    ['label' => 'Net Revenue', 'value' => format_currency($netRevenue), 'sub' => (int)($pl['invoice_count'] ?? 0) . ' taxable invoices', 'accent' => ''],
    ['label' => 'Cost of Goods Sold', 'value' => format_currency($cogs), 'sub' => 'Purchases & direct cost', 'accent' => 'accent-secondary'],
    ['label' => 'Gross Profit', 'value' => format_currency($grossProfit), 'sub' => 'Revenue less COGS', 'accent' => $grossProfit >= 0 ? 'accent-success' : 'accent-danger'],
    ['label' => 'Operating Expenses', 'value' => format_currency($totalExpenses), 'sub' => count($expRows) . ' expense heads', 'accent' => 'accent-warning'],
    ['label' => 'Net Profit (Before Tax)', 'value' => format_currency($netProfit), 'sub' => 'Gross Profit less Expenses', 'accent' => $netProfit >= 0 ? 'accent-success' : 'accent-danger'],
];
?>
<div class="ca-report-container">
    <?php include View::resolvePath('partials/ca_report_header'); ?>

    <!-- Filter Toolbar -->
    <div class="ca-filter-card no-print">
        <form method="GET" action="/reports/profit-loss" class="ca-filter-form">
            <div class="ca-filter-field">
                <label for="pl-from">From Date</label>
                <input type="date" id="pl-from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="ca-filter-field">
                <label for="pl-to">To Date</label>
                <input type="date" id="pl-to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="ca-filter-field" style="min-width: 210px;">
                <label for="pl-branch">Branch</label>
                <select id="pl-branch" name="branch_id">
                    <option value="0" <?= $branchId === 0 ? 'selected' : '' ?>>All Branches (Consolidated)</option>
                    <?php foreach ($branches as $br): ?>
                        <option value="<?= (int)$br['id'] ?>" <?= $branchId === (int)$br['id'] ? 'selected' : '' ?>><?= e($br['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex; gap:0.45rem;">
                <button type="submit" class="ca-btn ca-btn-primary">Generate Report</button>
                <a href="/reports/profit-loss" class="ca-btn ca-btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <!-- Statement Table -->
    <div class="ca-statement-card">
        <div class="ca-statement-card-header">
            <h3 class="ca-statement-card-title">Statement of Financial Performance (<?= e($caPeriodLabel) ?>)</h3>
            <span style="font-size: 0.78rem; color: #475569;">All figures in INR (₹)</span>
        </div>
        <div class="ca-table-wrap">
            <table class="ca-table">
                <thead>
                    <tr>
                        <th style="width: 70px;">Sch.</th>
                        <th>Particulars / Account Category</th>
                        <th class="num" style="width: 200px;">Amount (INR)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="ca-group-row">
                        <td>I.</td>
                        <td colspan="2">Income &amp; Revenue from Operations</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td style="padding-left: 1.75rem;">Gross Sales Revenue (Excl. GST)</td>
                        <td class="num"><?= format_currency($revenue) ?></td>
                    </tr>
                    <tr>
                        <td></td>
                        <td style="padding-left: 1.75rem;">Less: Credit Notes / Sales Returns</td>
                        <td class="num <?= $creditNotes > 0 ? 'ca-neg' : '' ?>"><?= $creditNotes > 0 ? '-' : '' ?><?= format_currency($creditNotes) ?></td>
                    </tr>
                    <tr class="ca-subtotal-row">
                        <td></td>
                        <td>Net Revenue from Operations</td>
                        <td class="num"><?= format_currency($netRevenue) ?></td>
                    </tr>

                    <tr class="ca-group-row">
                        <td>II.</td>
                        <td colspan="2">Cost of Goods Sold (COGS)</td>
                    </tr>
                    <tr>
                        <td></td>
                        <td style="padding-left: 1.75rem;">Purchases &amp; Direct Material Cost (Excl. GST)</td>
                        <td class="num"><?= format_currency($cogs) ?></td>
                    </tr>
                    <tr class="ca-subtotal-row">
                        <td></td>
                        <td>GROSS PROFIT (I &minus; II)</td>
                        <td class="num <?= $grossProfit < 0 ? 'ca-neg' : '' ?>"><?= format_currency($grossProfit) ?></td>
                    </tr>

                    <tr class="ca-group-row">
                        <td>III.</td>
                        <td colspan="2">Operating &amp; Administrative Expenses</td>
                    </tr>
                    <?php if (!empty($expRows)): ?>
                        <?php foreach ($expRows as $er): ?>
                            <tr>
                                <td></td>
                                <td style="padding-left: 1.75rem;">&bull; <?= e($er['category']) ?></td>
                                <td class="num"><?= format_currency((float)$er['total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td></td>
                            <td style="padding-left: 1.75rem; color: #64748B;">No operating expenses recorded for the selected period.</td>
                            <td class="num"><?= format_currency(0.0) ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr class="ca-subtotal-row">
                        <td></td>
                        <td>Total Operating Expenses</td>
                        <td class="num"><?= format_currency($totalExpenses) ?></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="ca-grand-total-row">
                        <td>IV.</td>
                        <td>NET PROFIT / (LOSS) BEFORE TAX (Gross Profit &minus; Operating Expenses)</td>
                        <td class="num"><?= format_currency($netProfit) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <?php
    $caDisclaimer = 'Generated directly from WTSBill ERP sales, purchase, credit note, and expense records. Subject to statutory year-end adjustments by your Chartered Accountant.';
    include View::resolvePath('partials/ca_report_footer');
    ?>
</div>
