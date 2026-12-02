<?php
/**
 * WTSBill ERP — Debit Note Printable Template
 * Official GST Tax Debit Note format with Company Branding, Line Items, and ITC Reversal Breakdown.
 */
$dn = $debitNote ?? [];
$items = $items ?? [];
$comp = $company ?? [];
$b = $branding ?? [];

$compName = $comp['legal_name'] ?? ($comp['name'] ?? 'WTSBill Enterprise');
$compGstin = $comp['gstin'] ?? '';
$compPhone = $comp['phone'] ?? '';
$compEmail = $comp['email'] ?? '';
$compAddress = trim(($comp['address_line1'] ?? '') . ' ' . ($comp['address_line2'] ?? ''));
$compCity = $comp['city'] ?? '';
$compState = $comp['state'] ?? 'Maharashtra';
$compPincode = $comp['pincode'] ?? '';

$logoUrl = $b['logo_url'] ?? '/assets/images/logo.png';
$sigUrl = $b['signature_url'] ?? null;
$stampUrl = $b['stamp_url'] ?? null;

$subTotal = (float)($dn['sub_total'] ?? 0);
$totalTax = (float)($dn['total_tax'] ?? 0);
$cgstRev = (float)($dn['cgst_reversal'] ?? 0);
$sgstRev = (float)($dn['sgst_reversal'] ?? 0);
$igstRev = (float)($dn['igst_reversal'] ?? 0);
$grandTotal = (float)($dn['amount'] ?? ($subTotal + $totalTax));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Debit Note — <?= htmlspecialchars($dn['debit_note_number'] ?? 'DN') ?></title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; font-size: 12px; color: #1E293B; background: #F1F5F9; margin: 0; padding: 20px; }
        .no-print { text-align: center; margin-bottom: 16px; }
        .btn-print { background: #355872; color: #fff; border: none; padding: 8px 18px; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 13px; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border: 1.5px solid #1E293B; padding: 20px; }
        .hdr { display: flex; justify-content: space-between; border-bottom: 2px solid #1E293B; padding-bottom: 12px; margin-bottom: 14px; }
        .title { font-size: 20px; font-weight: 800; color: #355872; text-align: right; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 14px; border-bottom: 1px solid #CBD5E1; padding-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th, td { border: 1px solid #CBD5E1; padding: 6px 8px; }
        th { background: #EBF5FC; font-size: 11px; text-transform: uppercase; }
        .right { text-align: right; }
        .totals { width: 320px; margin-left: auto; }
        .sig-box { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 28px; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print { display: none; }
            .sheet { border: 1px solid #1E293B; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn-print" onclick="window.print()">Print / Save as PDF</button>
    </div>
    <div class="sheet">
        <div class="hdr">
            <div>
                <div style="font-size: 16px; font-weight: 800;"><?= htmlspecialchars($compName) ?></div>
                <div><?= htmlspecialchars(trim("$compAddress $compCity $compState $compPincode")) ?></div>
                <?php if ($compGstin): ?><div><strong>GSTIN:</strong> <?= htmlspecialchars($compGstin) ?></div><?php endif; ?>
                <div><?= htmlspecialchars(trim("$compPhone | $compEmail", " |")) ?></div>
            </div>
            <div class="title">
                DEBIT NOTE
                <div style="font-size: 12px; color: #1E293B; font-weight: 600; margin-top: 4px;">#<?= htmlspecialchars($dn['debit_note_number'] ?? '') ?></div>
                <div style="font-size: 11px; color: #475569; font-weight: 500;">Date: <?= htmlspecialchars(date('d-m-Y', strtotime((string)($dn['debit_note_date'] ?? 'now')))) ?></div>
                <div style="font-size: 11px; color: #475569; font-weight: 500;">Status: <?= htmlspecialchars(strtoupper((string)($dn['status'] ?? 'ISSUED'))) ?></div>
            </div>
        </div>

        <div class="grid2">
            <div>
                <div style="font-size: 10px; font-weight: 700; color: #64748B; text-transform: uppercase;">Supplier / Party</div>
                <div style="font-weight: 700; font-size: 13px;"><?= htmlspecialchars($dn['supplier_name'] ?? 'Supplier') ?></div>
                <div><?= htmlspecialchars(trim(($dn['supplier_address'] ?? '') . ' ' . ($dn['supplier_city'] ?? '') . ' ' . ($dn['supplier_state'] ?? ''))) ?></div>
                <?php if (!empty($dn['supplier_gstin'])): ?><div><strong>GSTIN:</strong> <?= htmlspecialchars($dn['supplier_gstin']) ?></div><?php endif; ?>
            </div>
            <div>
                <div style="font-size: 10px; font-weight: 700; color: #64748B; text-transform: uppercase;">Reference &amp; Settlement</div>
                <div><strong>Original Purchase Bill:</strong> <?= htmlspecialchars($dn['purchase_number'] ?? 'N/A') ?></div>
                <div><strong>Note Type:</strong> <?= htmlspecialchars($dn['note_type'] ?? 'RETURN') ?></div>
                <div><strong>Settlement:</strong> <?= htmlspecialchars($dn['settlement_type'] ?? 'PAYABLE_ADJUSTMENT') ?></div>
                <div><strong>Reason:</strong> <?= htmlspecialchars($dn['reason'] ?? '') ?></div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Description / Item</th>
                    <th>HSN/SAC</th>
                    <th class="right">Qty</th>
                    <th class="right">Rate</th>
                    <th class="right">Taxable</th>
                    <th class="right">GST</th>
                    <th class="right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($items)): ?>
                    <?php foreach ($items as $i => $item): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($item['item_name'] ?? $item['product_name'] ?? 'Item') ?></td>
                            <td><?= htmlspecialchars($item['hsn_sac'] ?? $item['product_hsn'] ?? '-') ?></td>
                            <td class="right"><?= number_format((float)$item['quantity'], 3) ?> <?= htmlspecialchars($item['unit'] ?? 'Pcs') ?></td>
                            <td class="right">₹<?= number_format((float)$item['unit_price'], 2) ?></td>
                            <td class="right">₹<?= number_format((float)$item['taxable_value'], 2) ?></td>
                            <td class="right">₹<?= number_format((float)$item['cgst_amount'] + (float)$item['sgst_amount'] + (float)$item['igst_amount'], 2) ?> (<?= number_format((float)$item['gst_rate'], 0) ?>%)</td>
                            <td class="right"><strong>₹<?= number_format((float)$item['amount'], 2) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td>1</td>
                        <td><?= htmlspecialchars($dn['reason'] ?? 'Purchase Adjustment') ?></td>
                        <td>-</td>
                        <td class="right">1.000</td>
                        <td class="right">₹<?= number_format($subTotal, 2) ?></td>
                        <td class="right">₹<?= number_format($subTotal, 2) ?></td>
                        <td class="right">₹<?= number_format($totalTax, 2) ?></td>
                        <td class="right"><strong>₹<?= number_format($grandTotal, 2) ?></strong></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <table class="totals">
            <tr><td>Taxable Value</td><td class="right">₹<?= number_format($subTotal, 2) ?></td></tr>
            <?php if ($cgstRev > 0): ?><tr><td>CGST (ITC Reversal)</td><td class="right">₹<?= number_format($cgstRev, 2) ?></td></tr><?php endif; ?>
            <?php if ($sgstRev > 0): ?><tr><td>SGST (ITC Reversal)</td><td class="right">₹<?= number_format($sgstRev, 2) ?></td></tr><?php endif; ?>
            <?php if ($igstRev > 0): ?><tr><td>IGST (ITC Reversal)</td><td class="right">₹<?= number_format($igstRev, 2) ?></td></tr><?php endif; ?>
            <tr style="background: #EBF5FC; font-weight: 800; font-size: 13px;"><td>Total Debit Note</td><td class="right">₹<?= number_format($grandTotal, 2) ?></td></tr>
        </table>

        <div style="margin-top: 8px; font-size: 11px;"><strong>Amount in Words:</strong> <?= htmlspecialchars(function_exists('amount_to_words_inr') ? amount_to_words_inr($grandTotal) : '') ?></div>
        <?php if (!empty($dn['notes'])): ?>
            <div style="margin-top: 6px; font-size: 11px; color: #475569;"><strong>Notes:</strong> <?= htmlspecialchars($dn['notes']) ?></div>
        <?php endif; ?>

        <div class="sig-box">
            <div style="font-size: 11px; color: #64748B;">Receiver / Supplier Acknowledgement</div>
            <div style="text-align: right;">
                <?php if ($stampUrl): ?><img src="<?= htmlspecialchars($stampUrl) ?>" alt="Stamp" style="height: 48px; margin-right: 8px;"><?php endif; ?>
                <?php if ($sigUrl): ?><img src="<?= htmlspecialchars($sigUrl) ?>" alt="Signature" style="height: 44px;"><?php endif; ?>
                <div style="font-weight: 700; margin-top: 4px;">For <?= htmlspecialchars($compName) ?></div>
                <div style="font-size: 10px; color: #64748B;">Authorized Signatory</div>
            </div>
        </div>
    </div>
</body>
</html>
