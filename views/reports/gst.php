<?php
/**
 * WTSBill ERP — CA-Friendly GSTR-1 Outward Supplies Report View (Real DB Data)
 */
use WTSBill\Core\View;
use WTSBill\Services\CaReportExportService;

$gstr1 = $gstr1 ?? [];
$branches = $branches ?? [];
$from = (string)($gstr1['from'] ?? date('Y-m-01'));
$to = (string)($gstr1['to'] ?? date('Y-m-d'));
$branchId = (int)($gstr1['branch_id'] ?? 0);
$b2b = $gstr1['b2b'] ?? ['count' => 0, 'taxable' => 0, 'igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total_tax' => 0];
$b2c = $gstr1['b2c'] ?? ['count' => 0, 'taxable' => 0, 'igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total_tax' => 0];
$cn = $gstr1['credit_notes'] ?? ['count' => 0, 'taxable' => 0, 'igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total_tax' => 0];
$nonTax = $gstr1['non_taxable'] ?? ['count' => 0, 'taxable' => 0];
$totals = $gstr1['totals'] ?? ['count' => 0, 'taxable' => 0, 'igst' => 0, 'cgst' => 0, 'sgst' => 0, 'total_tax' => 0];
$hsnRows = $gstr1['hsn_rows'] ?? [];
$invoices = $gstr1['invoices'] ?? [];

$exportQuery = http_build_query(['from' => $from, 'to' => $to, 'branch_id' => $branchId]);

$caReportTitle = 'GSTR-1 Outward Supplies Summary';
$caReportSubtitle = 'Section-wise B2B, B2C, Credit Notes, Non-Taxable Supplies & HSN-wise Summary for GST Reconciliation';
$caCompany = $gstr1['company'] ?? [];
$caPeriodLabel = $gstr1['period_label'] ?? '';
$caFinancialYear = $gstr1['financial_year'] ?? '';
$caReferenceNo = 'GSTR1-' . date('Ymd');
$caExportBaseUrl = '/reports/gst/export?' . $exportQuery;
$caBadgeText = 'Supporting Summary';
$caBadgeClass = '';
$caSummaryCards = [
    ['label' => 'Outward Invoices', 'value' => (string)$totals['count'], 'sub' => $b2b['count'] . ' B2B • ' . $b2c['count'] . ' B2C', 'accent' => ''],
    ['label' => 'Net Taxable Value', 'value' => format_currency($totals['taxable']), 'sub' => 'After credit notes', 'accent' => 'accent-secondary'],
    ['label' => 'CGST + SGST', 'value' => format_currency($totals['cgst'] + $totals['sgst']), 'sub' => 'Intra-state tax', 'accent' => 'accent-success'],
    ['label' => 'IGST', 'value' => format_currency($totals['igst']), 'sub' => 'Inter-state tax', 'accent' => 'accent-warning'],
    ['label' => 'Net Output GST', 'value' => format_currency($totals['total_tax']), 'sub' => 'Total outward tax liability', 'accent' => ''],
];
?>
<div class="ca-report-container">
    <?php include View::resolvePath('partials/ca_report_header'); ?>

    <!-- Filter Toolbar + GSTN JSON button -->
    <div class="ca-filter-card no-print">
        <form method="GET" action="/reports/gst" class="ca-filter-form" style="justify-content: space-between;">
            <div style="display:flex; flex-wrap:wrap; gap:0.75rem; align-items:flex-end;">
                <div class="ca-filter-field">
                    <label for="gst-from">From Date</label>
                    <input type="date" id="gst-from" name="from" value="<?= e($from) ?>">
                </div>
                <div class="ca-filter-field">
                    <label for="gst-to">To Date</label>
                    <input type="date" id="gst-to" name="to" value="<?= e($to) ?>">
                </div>
                <div class="ca-filter-field" style="min-width: 200px;">
                    <label for="gst-branch">Branch</label>
                    <select id="gst-branch" name="branch_id">
                        <option value="0" <?= $branchId === 0 ? 'selected' : '' ?>>All Branches (Consolidated)</option>
                        <?php foreach ($branches as $br): ?>
                            <option value="<?= (int)$br['id'] ?>" <?= $branchId === (int)$br['id'] ? 'selected' : '' ?>><?= e($br['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="ca-btn ca-btn-primary">Generate Report</button>
                <a href="/reports/gst" class="ca-btn ca-btn-outline">Reset</a>
            </div>
            <a href="/reports/gst/export?<?= e($exportQuery) ?>&format=json" class="ca-btn ca-btn-outline" download>Export GSTN JSON</a>
        </form>
    </div>

    <!-- Section Summary -->
    <div class="ca-statement-card">
        <div class="ca-statement-card-header">
            <h3 class="ca-statement-card-title">1. GSTR-1 Section-wise Summary</h3>
        </div>
        <div class="ca-table-wrap">
            <table class="ca-table">
                <thead>
                    <tr>
                        <th>GSTR-1 Section</th>
                        <th class="num">Doc Count</th>
                        <th class="num">Taxable Value</th>
                        <th class="num">CGST</th>
                        <th class="num">SGST</th>
                        <th class="num">IGST</th>
                        <th class="num">Total Tax</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>4A &ndash; B2B Supplies (Registered GSTIN Buyers)</strong></td>
                        <td class="num"><?= (int)$b2b['count'] ?></td>
                        <td class="num"><?= format_currency($b2b['taxable']) ?></td>
                        <td class="num"><?= format_currency($b2b['cgst']) ?></td>
                        <td class="num"><?= format_currency($b2b['sgst']) ?></td>
                        <td class="num"><?= format_currency($b2b['igst']) ?></td>
                        <td class="num"><strong><?= format_currency($b2b['total_tax']) ?></strong></td>
                    </tr>
                    <tr>
                        <td><strong>7 &ndash; B2C Supplies (Unregistered Buyers)</strong></td>
                        <td class="num"><?= (int)$b2c['count'] ?></td>
                        <td class="num"><?= format_currency($b2c['taxable']) ?></td>
                        <td class="num"><?= format_currency($b2c['cgst']) ?></td>
                        <td class="num"><?= format_currency($b2c['sgst']) ?></td>
                        <td class="num"><?= format_currency($b2c['igst']) ?></td>
                        <td class="num"><strong><?= format_currency($b2c['total_tax']) ?></strong></td>
                    </tr>
                    <tr>
                        <td><strong>8 &ndash; Non-Taxable / Zero-Tax Supplies (Subset)</strong></td>
                        <td class="num"><?= (int)$nonTax['count'] ?></td>
                        <td class="num"><?= format_currency($nonTax['taxable']) ?></td>
                        <td class="num"><?= format_currency(0) ?></td>
                        <td class="num"><?= format_currency(0) ?></td>
                        <td class="num"><?= format_currency(0) ?></td>
                        <td class="num"><?= format_currency(0) ?></td>
                    </tr>
                    <tr>
                        <td><strong>9B &ndash; Less: Credit Notes Issued</strong></td>
                        <td class="num"><?= (int)$cn['count'] ?></td>
                        <td class="num ca-neg">-<?= format_currency($cn['taxable']) ?></td>
                        <td class="num ca-neg">-<?= format_currency($cn['cgst']) ?></td>
                        <td class="num ca-neg">-<?= format_currency($cn['sgst']) ?></td>
                        <td class="num ca-neg">-<?= format_currency($cn['igst']) ?></td>
                        <td class="num ca-neg"><strong>-<?= format_currency($cn['total_tax']) ?></strong></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="ca-grand-total-row">
                        <td>Net Outward Taxable Supplies (4A + 7 &minus; 9B)</td>
                        <td class="num"><?= (int)$totals['count'] ?></td>
                        <td class="num"><?= format_currency($totals['taxable']) ?></td>
                        <td class="num"><?= format_currency($totals['cgst']) ?></td>
                        <td class="num"><?= format_currency($totals['sgst']) ?></td>
                        <td class="num"><?= format_currency($totals['igst']) ?></td>
                        <td class="num"><?= format_currency($totals['total_tax']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- HSN-Wise Summary -->
    <div class="ca-statement-card">
        <div class="ca-statement-card-header">
            <h3 class="ca-statement-card-title">2. HSN / SAC-wise Summary of Outward Supplies (Table 12)</h3>
        </div>
        <div class="ca-table-wrap">
            <table class="ca-table">
                <thead>
                    <tr>
                        <th>HSN / SAC</th>
                        <th class="num">Invoices</th>
                        <th class="num">Total Qty</th>
                        <th class="num">Taxable Value</th>
                        <th class="num">CGST</th>
                        <th class="num">SGST</th>
                        <th class="num">IGST</th>
                        <th class="num">Total Tax</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($hsnRows)): ?>
                        <tr><td colspan="8" style="text-align:center;color:#64748B;padding:1.5rem;">No HSN line items found for the selected period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($hsnRows as $hr): ?>
                            <?php $hTax = (float)$hr['cgst'] + (float)$hr['sgst'] + (float)$hr['igst']; ?>
                            <tr>
                                <td><strong><?= e($hr['hsn']) ?></strong></td>
                                <td class="num"><?= (int)$hr['inv_count'] ?></td>
                                <td class="num"><?= number_format((float)$hr['total_qty'], 2) ?></td>
                                <td class="num"><?= format_currency((float)$hr['taxable']) ?></td>
                                <td class="num"><?= format_currency((float)$hr['cgst']) ?></td>
                                <td class="num"><?= format_currency((float)$hr['sgst']) ?></td>
                                <td class="num"><?= format_currency((float)$hr['igst']) ?></td>
                                <td class="num"><strong><?= format_currency($hTax) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Detailed Invoice List -->
    <div class="ca-statement-card">
        <div class="ca-statement-card-header">
            <h3 class="ca-statement-card-title">3. Detailed Outward Tax Invoices</h3>
        </div>
        <div class="ca-table-wrap">
            <table class="ca-table">
                <thead>
                    <tr>
                        <th>Sr.</th>
                        <th>Invoice No</th>
                        <th>Date</th>
                        <th>Customer Name</th>
                        <th>GSTIN</th>
                        <th class="num">Taxable Value</th>
                        <th class="num">CGST</th>
                        <th class="num">SGST</th>
                        <th class="num">IGST</th>
                        <th class="num">Invoice Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="10" style="text-align:center;color:#64748B;padding:1.5rem;">No outward invoices found for the selected period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $idx => $inv): ?>
                            <tr>
                                <td><?= $idx + 1 ?></td>
                                <td><strong><?= e($inv['invoice_number']) ?></strong></td>
                                <td><?= e(CaReportExportService::formatDate((string)$inv['invoice_date'])) ?></td>
                                <td><?= e($inv['customer_name']) ?></td>
                                <td><?= trim((string)$inv['customer_gstin']) !== '' ? e($inv['customer_gstin']) : '<span style="color:#64748B;">URP (B2C)</span>' ?></td>
                                <td class="num"><?= format_currency((float)($inv['sub_total'] ?? 0)) ?></td>
                                <td class="num"><?= format_currency((float)($inv['cgst_amount'] ?? 0)) ?></td>
                                <td class="num"><?= format_currency((float)($inv['sgst_amount'] ?? 0)) ?></td>
                                <td class="num"><?= format_currency((float)($inv['igst_amount'] ?? 0)) ?></td>
                                <td class="num"><strong><?= format_currency((float)($inv['grand_total'] ?? 0)) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php
    $caDisclaimer = 'This is an internal GSTR-1 supporting summary generated from WTSBill ERP records and is NOT an officially filed or validated GST return. Reconcile with portal data before filing.';
    include View::resolvePath('partials/ca_report_footer');
    ?>
</div>
