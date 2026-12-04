<?php
/**
 * Shared CA-Grade Report Header Partial (Screen + Print Statement Header + Summary Strip).
 *
 * Expected variables:
 * @var string $caReportTitle
 * @var string $caReportSubtitle
 * @var array  $caCompany        (from CaReportExportService::getCompanyContext)
 * @var string $caPeriodLabel
 * @var string $caFinancialYear
 * @var string $caReferenceNo
 * @var array  $caSummaryCards   (optional: [['label' => '', 'value' => '', 'sub' => '', 'accent' => '']])
 * @var string $caBadgeText      (optional)
 * @var string $caBadgeClass     (optional: is-success|is-warning|is-danger)
 * @var string $caExportBaseUrl  (optional: e.g. '/reports/profit-loss/export?...')
 */
$caCompany = $caCompany ?? \WTSBill\Services\CaReportExportService::getCompanyContext((int)(\WTSBill\Core\Session::getCompanyId() ?? 1));
$caFinancialYear = $caFinancialYear ?? \WTSBill\Services\CaReportExportService::getFinancialYear();
$caPeriodLabel = $caPeriodLabel ?? date('d-m-Y');
$caReferenceNo = $caReferenceNo ?? ('REF-' . date('Ymd-His'));
$caSummaryCards = $caSummaryCards ?? [];
$caGeneratedAt = date('d-m-Y H:i:s');
?>

<!-- Screen Header & Export Actions -->
<div class="ca-page-header no-print">
    <div>
        <div class="ca-title-row">
            <h1 class="ca-page-title"><?= e($caReportTitle ?? 'Financial Report') ?></h1>
            <?php if (!empty($caBadgeText)): ?>
                <span class="ca-badge-pill <?= e($caBadgeClass ?? '') ?>"><?= e($caBadgeText) ?></span>
            <?php endif; ?>
        </div>
        <?php if (!empty($caReportSubtitle)): ?>
            <p class="ca-page-subtitle"><?= e($caReportSubtitle) ?></p>
        <?php endif; ?>
    </div>

    <div class="ca-actions-bar">
        <?php if (!empty($caSupportsHsnOption)): ?>
            <label for="ca-include-hsn-checkbox" style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.38rem 0.7rem; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; font-size: 0.82rem; font-weight: 600; color: #0B2A3D; cursor: pointer; user-select: none;">
                <input type="checkbox" id="ca-include-hsn-checkbox" <?= !empty($caIncludeHsn) ? 'checked' : '' ?> onchange="window.toggleCaIncludeHsn && window.toggleCaIncludeHsn(this.checked)" style="width: 15px; height: 15px; accent-color: #104E6F; cursor: pointer;">
                <span>Include HSN/SAC Number</span>
            </label>
        <?php endif; ?>
        <?php if (!empty($caExportBaseUrl)): ?>
            <?php $sep = str_contains($caExportBaseUrl, '?') ? '&' : '?'; ?>
            <a id="ca-export-pdf-link" href="<?= e($caExportBaseUrl . $sep . 'format=pdf') ?>" class="ca-btn ca-btn-primary" title="Download A4 PDF">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                <span>Export PDF</span>
            </a>
            <a id="ca-export-excel-link" href="<?= e($caExportBaseUrl . $sep . 'format=excel') ?>" class="ca-btn ca-btn-secondary" title="Download Excel">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                <span>Export Excel</span>
            </a>
        <?php endif; ?>
        <button type="button" onclick="window.print()" class="ca-btn ca-btn-outline" title="Print Report">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            <span>Print</span>
        </button>
    </div>
</div>
<?php if (!empty($caSupportsHsnOption)): ?>
<script>
window.toggleCaIncludeHsn = function(checked) {
    var val = checked ? '1' : '0';
    var hidden = document.getElementById('hub-include-hsn');
    if (hidden) hidden.value = val;

    ['ca-export-pdf-link', 'ca-export-excel-link'].forEach(function(id) {
        var el = document.getElementById(id);
        if (!el) return;
        try {
            var u = new URL(el.href, window.location.origin);
            u.searchParams.set('include_hsn', val);
            el.href = u.pathname + u.search;
        } catch (e) {}
    });

    var current = new URL(window.location.href);
    current.searchParams.set('include_hsn', val);
    window.location.href = current.pathname + current.search;
};
</script>
<?php endif; ?>

<!-- Company & Report Metadata Strip (Visible on Screen & Print) -->
<div class="ca-doc-header-card">
    <div class="ca-doc-company">
        <?php if (!empty($caCompany['logo_url'])): ?>
            <img src="<?= e($caCompany['logo_url']) ?>" alt="Company Logo" class="ca-doc-logo">
        <?php endif; ?>
        <div>
            <h2 class="ca-doc-company-name"><?= e($caCompany['name']) ?></h2>
            <div class="ca-doc-company-meta">
                <span><strong>GSTIN:</strong> <?= e($caCompany['gstin']) ?></span>
                &bull; <span><strong>Branch:</strong> <?= e($caCompany['branch_name']) ?></span>
                <?php if (!empty($caCompany['address'])): ?>
                    <br><span><?= e($caCompany['address']) ?></span>
                <?php endif; ?>
                <?php if (!empty($caCompany['phone']) || !empty($caCompany['email'])): ?>
                    <br><span><?= e(trim(($caCompany['phone'] ?? '') . ' ' . ($caCompany['email'] ?? ''))) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="ca-doc-meta-right">
        <div><strong>Report:</strong> <?= e($caReportTitle ?? 'Financial Report') ?></div>
        <div><strong>Financial Year:</strong> <?= e($caFinancialYear) ?></div>
        <div><strong>Period:</strong> <?= e($caPeriodLabel) ?></div>
        <div><strong>Generated:</strong> <?= e($caGeneratedAt) ?></div>
        <div><strong>Ref No:</strong> <?= e($caReferenceNo) ?></div>
    </div>
</div>

<?php if (!empty($caSummaryCards)): ?>
    <div class="ca-summary-grid">
        <?php foreach ($caSummaryCards as $card): ?>
            <div class="ca-summary-card <?= e($card['accent'] ?? '') ?>">
                <div class="ca-summary-label"><?= e($card['label'] ?? '') ?></div>
                <div class="ca-summary-value"><?= e($card['value'] ?? '₹ 0.00') ?></div>
                <?php if (!empty($card['sub'])): ?>
                    <div class="ca-summary-sub"><?= e($card['sub']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
