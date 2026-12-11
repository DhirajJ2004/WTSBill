<?php
/**
 * BillPro — Printable A4 Proforma Invoice
 *
 * @var array $proforma
 * @var array $items
 * @var array $company
 * @var bool $includeHsn
 * @var bool $pdfMode
 */
$companyName = $company['legal_name'] ?? ($company['name'] ?? 'WTSBill Enterprise');
$companyAddr = trim(implode(', ', array_filter([
    $company['address_line1'] ?? '',
    $company['city'] ?? '',
    $company['state'] ?? '',
    $company['pincode'] ?? '',
])));
$isIntra = ((int)($proforma['is_igst'] ?? 0) === 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Proforma Invoice <?= e($proforma['proforma_number'] ?? '') ?></title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9pt; color: #0f172a; margin: 0; padding: <?= !empty($pdfMode) ? '0' : '18px' ?>; background: <?= !empty($pdfMode) ? '#fff' : '#f1f5f9' ?>; }
        .no-print-bar { max-width: 790px; margin: 0 auto 12px auto; display: flex; justify-content: space-between; align-items: center; gap: 10px; background: #fff; padding: 10px 14px; border-radius: 8px; border: 1px solid #cbd5e1; }
        .btn { padding: 7px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 600; cursor: pointer; text-decoration: none; border: 1px solid #cbd5e1; background: #fff; color: #0B2A3D; }
        .btn-primary { background: #104E6F; color: #fff; border-color: #104E6F; }
        .doc-box { max-width: 790px; margin: 0 auto; background: #fff; border: 1.5px solid #0B2A3D; }
        .doc-header { background: #0B2A3D; color: #fff; padding: 14px 18px; display: table; width: 100%; box-sizing: border-box; }
        .doc-h-left { display: table-cell; width: 62%; vertical-align: top; }
        .doc-h-right { display: table-cell; width: 38%; text-align: right; vertical-align: top; }
        .notice-strip { background: #E6F8FF; color: #104E6F; font-size: 8pt; font-weight: 700; text-align: center; padding: 5px 10px; border-bottom: 1px solid #A9E4F7; }
        .meta-grid { display: table; width: 100%; border-bottom: 1px solid #cbd5e1; }
        .meta-col { display: table-cell; width: 50%; padding: 10px 14px; vertical-align: top; }
        .meta-col + .meta-col { border-left: 1px solid #cbd5e1; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items th { background: #E6F8FF; color: #0B2A3D; font-size: 8pt; text-transform: uppercase; padding: 7px 8px; border-bottom: 1.5px solid #0B2A3D; border-right: 1px solid #cbd5e1; }
        table.items td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; font-size: 8.5pt; }
        table.items th:last-child, table.items td:last-child { border-right: none; }
        .bottom-grid { display: table; width: 100%; border-top: 1.5px solid #0B2A3D; }
        .bottom-left { display: table-cell; width: 55%; padding: 10px 14px; vertical-align: top; font-size: 8pt; }
        .bottom-right { display: table-cell; width: 45%; border-left: 1px solid #cbd5e1; vertical-align: top; }
        table.sum { width: 100%; border-collapse: collapse; }
        table.sum td { padding: 5px 10px; border-bottom: 1px solid #e2e8f0; font-size: 8.5pt; }
        table.sum tr.grand td { background: #0B2A3D; color: #fff; font-weight: 700; font-size: 9.5pt; border-bottom: none; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print-bar { display: none !important; }
        }
    </style>
</head>
<body>
<?php if (empty($pdfMode)): ?>
<div class="no-print-bar">
    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #0B2A3D; cursor: pointer;">
        <input type="checkbox" id="pi-include-hsn" <?= !empty($includeHsn) ? 'checked' : '' ?> onchange="togglePiHsn(this.checked)">
        <span>Include HSN/SAC Number</span>
    </label>
    <div style="display: flex; gap: 8px;">
        <a href="<?= e(app_url('/sales/proforma')) ?>" class="btn">&larr; Back</a>
        <a id="pi-pdf-link" href="<?= e(app_url('/sales/proforma/' . (int)$proforma['id'] . '/pdf?download=1&include_hsn=' . (!empty($includeHsn) ? '1' : '0'))) ?>" class="btn">Download PDF</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print Proforma</button>
    </div>
</div>
<?php endif; ?>

<div class="doc-box">
    <div class="doc-header">
        <div class="doc-h-left">
            <div style="font-size: 13pt; font-weight: 700;"><?= e($companyName) ?></div>
            <?php if ($companyAddr !== ''): ?><div style="font-size: 8pt; opacity: 0.9; margin-top: 2px;"><?= e($companyAddr) ?></div><?php endif; ?>
            <div style="font-size: 8pt; opacity: 0.9; margin-top: 2px;">
                <?= !empty($company['gstin']) ? 'GSTIN: ' . e($company['gstin']) : '' ?>
                <?= !empty($company['phone']) ? ' | Phone: ' . e($company['phone']) : '' ?>
            </div>
        </div>
        <div class="doc-h-right">
            <div style="font-size: 14pt; font-weight: 700;">PROFORMA INVOICE</div>
            <div style="font-size: 8.5pt; margin-top: 4px;">Proforma #: <strong><?= e($proforma['proforma_number']) ?></strong></div>
            <div style="font-size: 8pt; margin-top: 2px;">Date: <?= e(format_date($proforma['proforma_date'])) ?> | Valid: <?= !empty($proforma['valid_until']) ? e(format_date($proforma['valid_until'])) : '—' ?></div>
        </div>
    </div>
    <div class="notice-strip">PRELIMINARY PROFORMA INVOICE — NOT A TAX INVOICE (NO ACCOUNTING OR GST LIABILITY POSTED)</div>

    <div class="meta-grid">
        <div class="meta-col">
            <div style="font-size: 7.5pt; font-weight: 700; color: #64748b; text-transform: uppercase;">Billed To</div>
            <div style="font-weight: 700; font-size: 9.5pt; margin-top: 2px;"><?= e($proforma['buyer_name'] ?? '') ?></div>
            <?php if (!empty($proforma['billing_address'] ?: $proforma['buyer_address'])): ?>
                <div><?= e($proforma['billing_address'] ?: $proforma['buyer_address']) ?></div>
            <?php endif; ?>
            <div>GSTIN: <?= e($proforma['buyer_gstin'] ?: 'URP') ?></div>
        </div>
        <div class="meta-col">
            <div style="font-size: 7.5pt; font-weight: 700; color: #64748b; text-transform: uppercase;">Commercial Details</div>
            <div><strong>Status:</strong> <?= e(strtoupper((string)$proforma['status'])) ?></div>
            <?php if (!empty($proforma['payment_terms'])): ?><div><strong>Payment Terms:</strong> <?= e($proforma['payment_terms']) ?></div><?php endif; ?>
            <?php if (!empty($proforma['reference_no'])): ?><div><strong>Reference #:</strong> <?= e($proforma['reference_no']) ?></div><?php endif; ?>
        </div>
    </div>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 34%; text-align: left;">Category / Item</th>
                <?php if (!empty($includeHsn)): ?><th class="pi-hsn-col" style="width: 11%;">HSN/SAC</th><?php endif; ?>
                <th style="width: 9%; text-align: right;">Qty</th>
                <th style="width: 12%; text-align: right;">Rate</th>
                <th style="width: 15%; text-align: right;">Tax</th>
                <th style="width: 14%; text-align: right;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $it): ?>
                <tr>
                    <td style="text-align: center;"><?= $idx + 1 ?></td>
                    <td>
                        <?php if (!empty($it['category_name'])): ?>
                            <div style="font-size: 7.3pt; color: #104E6F; font-weight: 700; text-transform: uppercase;"><?= e($it['category_name']) ?></div>
                        <?php endif; ?>
                        <strong><?= e($it['item_name']) ?></strong>
                    </td>
                    <?php if (!empty($includeHsn)): ?><td class="pi-hsn-col" style="text-align: center;"><?= e($it['hsn_sac'] ?: '—') ?></td><?php endif; ?>
                    <td style="text-align: right;"><?= (float)$it['quantity'] ?> <?= e($it['unit'] ?: 'Pcs') ?></td>
                    <td style="text-align: right;">₹<?= number_format((float)$it['unit_price'], 2) ?></td>
                    <td style="text-align: right; font-size: 7.5pt; white-space: nowrap;">
                        <?php if ((float)$it['igst_amount'] > 0): ?>
                            IGST <?= (float)$it['igst_rate'] ?>%: ₹<?= number_format((float)$it['igst_amount'], 2) ?>
                        <?php else: ?>
                            <div>CGST <?= (float)$it['cgst_rate'] ?>%: ₹<?= number_format((float)$it['cgst_amount'], 2) ?></div>
                            <div>SGST <?= (float)$it['sgst_rate'] ?>%: ₹<?= number_format((float)$it['sgst_amount'], 2) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="text-align: right; font-weight: 700;">₹<?= number_format((float)$it['total_amount'], 2) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="bottom-grid">
        <div class="bottom-left">
            <strong>Terms &amp; Conditions:</strong><br>
            <?= nl2br(e($proforma['terms'] ?? 'Preliminary Proforma Invoice only.')) ?>
            <?php if (!empty($proforma['notes'])): ?>
                <div style="margin-top: 8px;"><strong>Notes:</strong> <?= nl2br(e($proforma['notes'])) ?></div>
            <?php endif; ?>
        </div>
        <div class="bottom-right">
            <table class="sum">
                <tr><td>Taxable Subtotal</td><td style="text-align: right;">₹<?= number_format((float)$proforma['taxable_value'], 2) ?></td></tr>
                <?php if ($isIntra): ?>
                    <tr><td>CGST</td><td style="text-align: right;">₹<?= number_format((float)$proforma['cgst_amount'], 2) ?></td></tr>
                    <tr><td>SGST</td><td style="text-align: right;">₹<?= number_format((float)$proforma['sgst_amount'], 2) ?></td></tr>
                <?php else: ?>
                    <tr><td>IGST</td><td style="text-align: right;">₹<?= number_format((float)$proforma['igst_amount'], 2) ?></td></tr>
                <?php endif; ?>
                <tr><td>Round Off</td><td style="text-align: right;">₹<?= number_format((float)$proforma['round_off'], 2) ?></td></tr>
                <tr class="grand"><td>Grand Total</td><td style="text-align: right;">₹<?= number_format((float)$proforma['grand_total'], 2) ?></td></tr>
            </table>
        </div>
    </div>
</div>

<script>
function togglePiHsn(checked) {
    document.querySelectorAll('.pi-hsn-col').forEach(el => { el.style.display = checked ? '' : 'none'; });
    const link = document.getElementById('pi-pdf-link');
    if (link) {
        const url = new URL(link.href, window.location.origin);
        url.searchParams.set('include_hsn', checked ? '1' : '0');
        link.href = url.toString();
    }
}
</script>
</body>
</html>
