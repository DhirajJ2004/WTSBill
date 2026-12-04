<?php
/**
 * BillPro — CA Financial & Business Reports Hub View
 */
use WTSBill\Core\View;
use WTSBill\Services\CaBusinessReportsService;

$report = $report ?? [];
$catalog = $catalog ?? CaBusinessReportsService::getCatalog();
$branches = $branches ?? [];
$type = (string)($report['type'] ?? 'sales_register');
$from = (string)($report['from'] ?? date('Y-m-01'));
$to = (string)($report['to'] ?? date('Y-m-d'));
$branchId = (int)($report['branch_id'] ?? 0);
$search = (string)($report['search'] ?? '');
$caSupportsHsnOption = (bool)($report['supports_hsn_option'] ?? false);
$caIncludeHsn = (bool)($report['include_hsn'] ?? true);

$exportParams = ['type' => $type, 'from' => $from, 'to' => $to, 'branch_id' => $branchId, 'search' => $search];
if ($caSupportsHsnOption) {
    $exportParams['include_hsn'] = $caIncludeHsn ? '1' : '0';
}
$exportQuery = http_build_query($exportParams);

$caReportTitle = $report['title'] ?? 'CA Business Report';
$caReportSubtitle = $report['subtitle'] ?? '';
$caCompany = $report['company'] ?? [];
$caPeriodLabel = $report['period'] ?? '';
$caFinancialYear = $report['financial_year'] ?? '';
$caReferenceNo = strtoupper(substr($type, 0, 6)) . '-' . date('Ymd');
$caExportBaseUrl = '/reports/hub/export?' . $exportQuery;
$caBadgeText = 'CA Statement';
$caSummaryCards = $report['summary'] ?? [];
$columns = $report['columns'] ?? [];
$rows = $report['rows'] ?? [];
$totals = $report['totals'] ?? null;
?>
<div class="ca-report-container">
    <?php include View::resolvePath('partials/ca_report_header'); ?>

    <!-- Filter & Report Selector Toolbar -->
    <div class="ca-filter-card no-print">
        <form method="GET" action="/reports/hub" class="ca-filter-form">
            <?php if ($caSupportsHsnOption): ?>
                <input type="hidden" name="include_hsn" id="hub-include-hsn" value="<?= $caIncludeHsn ? '1' : '0' ?>">
            <?php endif; ?>
            <div class="ca-filter-field" style="min-width: 240px;">
                <label for="hub-type">Report Type</label>
                <select id="hub-type" name="type">
                    <?php foreach ($catalog as $groupName => $items): ?>
                        <optgroup label="<?= e($groupName) ?>">
                            <?php foreach ($items as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= $type === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ca-filter-field">
                <label for="hub-from">From Date</label>
                <input type="date" id="hub-from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="ca-filter-field">
                <label for="hub-to">To Date</label>
                <input type="date" id="hub-to" name="to" value="<?= e($to) ?>">
            </div>
            <div class="ca-filter-field" style="min-width: 185px;">
                <label for="hub-branch">Branch</label>
                <select id="hub-branch" name="branch_id">
                    <option value="0" <?= $branchId === 0 ? 'selected' : '' ?>>All Branches</option>
                    <?php foreach ($branches as $br): ?>
                        <option value="<?= (int)$br['id'] ?>" <?= $branchId === (int)$br['id'] ? 'selected' : '' ?>><?= e($br['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ca-filter-field" style="min-width: 170px;">
                <label for="hub-search">Party / Doc / Item</label>
                <input type="text" id="hub-search" name="search" value="<?= e($search) ?>" placeholder="Filter...">
            </div>
            <div style="display:flex; gap:0.45rem;">
                <button type="submit" class="ca-btn ca-btn-primary">Generate</button>
                <a href="/reports/hub?type=<?= e($type) ?>" class="ca-btn ca-btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <!-- Detailed Transaction Table -->
    <div class="ca-statement-card">
        <div class="ca-statement-card-header">
            <h3 class="ca-statement-card-title"><?= e($caReportTitle) ?> (<?= count($rows) ?> Records)</h3>
            <span style="font-size: 0.78rem; color: #475569;">All currency values in INR (₹)</span>
        </div>
        <div class="ca-table-wrap">
            <table class="ca-table">
                <thead>
                    <tr>
                        <?php foreach ($columns as $col): ?>
                            <th class="<?= ($col['align'] ?? 'left') === 'right' ? 'num' : '' ?>" style="text-align: <?= e($col['align'] ?? 'left') ?>;">
                                <?= e($col['label'] ?? '') ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= max(1, count($columns)) ?>" style="text-align:center;color:#64748B;padding:2rem;">
                                No records found for the selected period and filters.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <?php foreach ($columns as $idx => $col): ?>
                                    <td class="<?= ($col['align'] ?? 'left') === 'right' ? 'num' : '' ?>" style="text-align: <?= e($col['align'] ?? 'left') ?>;">
                                        <?= e((string)($r[$idx] ?? '')) ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($totals)): ?>
                    <tfoot>
                        <tr class="ca-grand-total-row">
                            <?php foreach ($columns as $idx => $col): ?>
                                <td class="<?= ($col['align'] ?? 'left') === 'right' ? 'num' : '' ?>" style="text-align: <?= e($col['align'] ?? 'left') ?>;">
                                    <?= e((string)($totals[$idx] ?? '')) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <?php
    $caDisclaimer = $report['disclaimer'] ?? '';
    include View::resolvePath('partials/ca_report_footer');
    ?>
</div>
