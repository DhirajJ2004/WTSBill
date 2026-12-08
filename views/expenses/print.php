<?php
/**
 * BillPro — Printable Expense Voucher
 *
 * @var array $expense
 * @var array $company
 */
$companyName = $company['legal_name'] ?? ($company['name'] ?? 'WTSBill Enterprise');
$companyAddr = trim(implode(', ', array_filter([
    $company['address_line1'] ?? '',
    $company['city'] ?? '',
    $company['state'] ?? '',
    $company['pincode'] ?? '',
])));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Expense Voucher <?= e($expense['expense_number'] ?? '') ?></title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #0f172a; margin: 0; padding: 20px; background: #f8fafc; }
        .no-print-bar { max-width: 780px; margin: 0 auto 14px auto; display: flex; justify-content: flex-end; gap: 8px; }
        .btn { padding: 8px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; border: 1px solid #cbd5e1; background: #fff; color: #0B2A3D; }
        .btn-primary { background: #104E6F; color: #fff; border-color: #104E6F; }
        .voucher-box { max-width: 780px; margin: 0 auto; background: #fff; border: 1.5px solid #0B2A3D; }
        .voucher-header { background: #0B2A3D; color: #fff; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; }
        .voucher-title { font-size: 18px; font-weight: 700; letter-spacing: 0.5px; }
        .grid-2 { display: table; width: 100%; border-bottom: 1px solid #cbd5e1; }
        .col-half { display: table-cell; width: 50%; padding: 12px 18px; vertical-align: top; font-size: 13px; }
        .col-half + .col-half { border-left: 1px solid #cbd5e1; }
        .lbl { font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700; margin-bottom: 4px; }
        table.details { width: 100%; border-collapse: collapse; }
        table.details th { background: #E6F8FF; color: #0B2A3D; text-align: left; padding: 9px 14px; font-size: 12px; text-transform: uppercase; border-bottom: 1.5px solid #0B2A3D; }
        table.details td { padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 13px; }
        .total-bar { padding: 14px 18px; background: #f8fafc; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #cbd5e1; }
        .sig-row { display: table; width: 100%; padding: 34px 18px 14px 18px; box-sizing: border-box; }
        .sig-col { display: table-cell; width: 33.33%; text-align: center; font-size: 12px; color: #475569; }
        .sig-line { border-top: 1px solid #64748b; margin: 0 18px 5px 18px; }
        @media print {
            body { background: #fff; padding: 0; }
            .no-print-bar { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print-bar">
        <a href="<?= app_url('/expenses') ?>" class="btn">&larr; Back to Expenses</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print Voucher</button>
    </div>

    <div class="voucher-box">
        <div class="voucher-header">
            <div>
                <div style="font-size: 16px; font-weight: 700;"><?= e($companyName) ?></div>
                <?php if ($companyAddr !== ''): ?>
                    <div style="font-size: 11.5px; opacity: 0.9; margin-top: 3px;"><?= e($companyAddr) ?></div>
                <?php endif; ?>
                <?php if (!empty($company['gstin'])): ?>
                    <div style="font-size: 11.5px; opacity: 0.9; margin-top: 2px;">GSTIN: <?= e($company['gstin']) ?></div>
                <?php endif; ?>
            </div>
            <div style="text-align: right;">
                <div class="voucher-title">EXPENSE VOUCHER</div>
                <div style="font-size: 13px; margin-top: 4px;">Voucher #: <strong><?= e($expense['expense_number'] ?? '') ?></strong></div>
                <div style="font-size: 12px; margin-top: 2px;">Date: <?= e(format_date($expense['expense_date'] ?? date('Y-m-d'))) ?></div>
            </div>
        </div>

        <div class="grid-2">
            <div class="col-half">
                <div class="lbl">Paid To (Payee / Vendor)</div>
                <div style="font-size: 14px; font-weight: 700;"><?= e($expense['payee'] ?? '') ?></div>
            </div>
            <div class="col-half">
                <div class="lbl">Payment &amp; Category</div>
                <div><strong>Category:</strong> <?= e($expense['category'] ?? '') ?></div>
                <div style="margin-top: 3px;"><strong>Payment Mode:</strong> <?= e($expense['payment_mode'] ?? '') ?></div>
            </div>
        </div>

        <table class="details">
            <thead>
                <tr>
                    <th style="width: 72%;">Particulars / Description</th>
                    <th style="width: 28%; text-align: right;">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong><?= e($expense['category'] ?? 'Operational Expense') ?></strong>
                        <div style="color: #475569; margin-top: 4px;"><?= nl2br(e($expense['description'] ?? 'Operational expenditure voucher')) ?></div>
                    </td>
                    <td style="text-align: right; font-weight: 700; font-size: 14px;">
                        <?= format_currency((float)($expense['amount'] ?? 0)) ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="total-bar">
            <span style="font-size: 13px; font-weight: 600; color: #334155;">Total Voucher Amount</span>
            <span style="font-size: 17px; font-weight: 700; color: #0B2A3D;"><?= format_currency((float)($expense['amount'] ?? 0)) ?></span>
        </div>

        <div class="sig-row">
            <div class="sig-col"><div class="sig-line"></div>Prepared By</div>
            <div class="sig-col"><div class="sig-line"></div>Approved By</div>
            <div class="sig-col"><div class="sig-line"></div>Receiver's Signature</div>
        </div>
    </div>
</body>
</html>
