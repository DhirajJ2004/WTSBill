<?php
$title = $title ?? 'Debit Notes & Purchase Returns';
$debitNotes = $debitNotes ?? [];
$canApprove = $canApprove ?? true;
$statusFilter = $statusFilter ?? '';

$activeCount = 0;
$totalDebitAmount = 0.0;
foreach ($debitNotes as $dn) {
    $st = strtoupper((string)($dn['status'] ?? 'ISSUED'));
    if ($st !== 'CANCELLED') {
        $activeCount++;
        $totalDebitAmount += (float)($dn['amount'] ?? 0);
    }
}
?>

<div class="content-wrapper" style="padding: 1.5rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <div style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.8rem; color: #2A485E; margin-bottom: 0.25rem;">
                <a href="<?= app_url('/purchases/bills') ?>" style="color: #355872; text-decoration: none;">Purchases</a>
                <span>/</span>
                <span style="color: #1E293B; font-weight: 600;">Debit Notes</span>
            </div>
            <h1 style="font-size: 1.5rem; font-weight: 700; color: #1E293B; margin: 0;">Debit Notes (Purchase Returns &amp; Adjustments)</h1>
            <p style="font-size: 0.85rem; color: #2A485E; margin: 0.25rem 0 0 0;">Manage purchase returns, supplier price/qty adjustments, ITC reversals, supplier credits, and refunds.</p>
        </div>
        <div style="display: flex; gap: 0.75rem;">
            <a href="<?= app_url('/purchases/bills') ?>" class="btn btn-secondary" style="background: #EBF5FC; border: 1.5px solid #7AAACE; color: #2A485E; padding: 0.55rem 1rem; border-radius: 8px; font-weight: 600; text-decoration: none; font-size: 0.85rem;">
                Purchase Bills
            </a>
            <a href="<?= app_url('/purchases/debit-notes/create') ?>" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.55rem 1.15rem; border-radius: 8px; font-weight: 600; background: #355872; color: #FFFFFF; text-decoration: none; font-size: 0.85rem;">
                <span>+ Create Debit Note</span>
            </a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
        <div class="card" style="background: #FFFFFF; border: 1.5px solid #7AAACE; border-radius: 12px; padding: 1.15rem;">
            <div style="font-size: 0.75rem; font-weight: 700; color: #2A485E; text-transform: uppercase;">Active Debit Notes</div>
            <div style="font-size: 1.6rem; font-weight: 800; color: #1E293B; margin-top: 0.35rem;"><?= $activeCount ?></div>
            <div style="font-size: 0.72rem; color: #355872; margin-top: 0.25rem;">Draft / Approved / Issued</div>
        </div>

        <div class="card" style="background: #FFFFFF; border: 1.5px solid #7AAACE; border-radius: 12px; padding: 1.15rem; border-left: 4px solid #355872;">
            <div style="font-size: 0.75rem; font-weight: 700; color: #355872; text-transform: uppercase;">Total Active Debit Value</div>
            <div style="font-size: 1.6rem; font-weight: 800; color: #1E293B; margin-top: 0.35rem;">₹ <?= number_format($totalDebitAmount, 2) ?></div>
            <div style="font-size: 0.72rem; color: #2A485E; margin-top: 0.25rem;">Payables reduced, credited, or refunded</div>
        </div>
    </div>

    <div class="card" style="background: #FFFFFF; border: 1.5px solid #7AAACE; border-radius: 12px; overflow: hidden;">
        <div style="padding: 1rem 1.25rem; border-bottom: 1.5px solid #7AAACE; background: #EBF5FC; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
            <h2 style="font-size: 1rem; font-weight: 700; color: #1E293B; margin: 0;">Debit Note Register</h2>
            <form method="GET" style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <select name="status" style="padding: 0.45rem 0.65rem; border: 1px solid #7AAACE; border-radius: 6px; font-size: 0.82rem; background: #FFFFFF;">
                    <option value="">All Statuses</option>
                    <?php foreach (['DRAFT', 'APPROVED', 'ISSUED', 'CANCELLED'] as $stOpt): ?>
                        <option value="<?= $stOpt ?>" <?= $statusFilter === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Search DN #, supplier or bill..." style="padding: 0.45rem 0.75rem; border: 1px solid #7AAACE; border-radius: 6px; font-size: 0.82rem; background: #FFFFFF; color: #1E293B;">
                <button type="submit" class="btn btn-secondary" style="padding: 0.45rem 0.85rem; background: #355872; color: #FFFFFF; border: none; border-radius: 6px; font-size: 0.82rem; cursor: pointer;">Filter</button>
            </form>
        </div>

        <div style="overflow-x: auto;">
            <table class="table" style="width: 100%; border-collapse: collapse; font-size: 0.84rem;">
                <thead>
                    <tr style="background: #F7F8F0; border-bottom: 1px solid #7AAACE;">
                        <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem;">DN NUMBER</th>
                        <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem;">DATE</th>
                        <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem;">ORIGINAL BILL</th>
                        <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem;">SUPPLIER</th>
                        <th style="padding: 0.75rem 1rem; text-align: left; font-size: 0.75rem;">TYPE / TREATMENT</th>
                        <th style="padding: 0.75rem 1rem; text-align: right; font-size: 0.75rem;">ITC REV</th>
                        <th style="padding: 0.75rem 1rem; text-align: right; font-size: 0.75rem;">AMOUNT</th>
                        <th style="padding: 0.75rem 1rem; text-align: center; font-size: 0.75rem;">STATUS</th>
                        <th style="padding: 0.75rem 1rem; text-align: right; font-size: 0.75rem;">ACTIONS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($debitNotes)): ?>
                        <?php foreach ($debitNotes as $dn): ?>
                            <?php $st = strtoupper((string)($dn['status'] ?? 'ISSUED')); ?>
                            <tr style="border-bottom: 1px solid #EEF4F8;">
                                <td style="padding: 0.75rem 1rem; font-weight: 700; color: #355872;">
                                    <?= htmlspecialchars($dn['debit_note_number']) ?>
                                </td>
                                <td style="padding: 0.75rem 1rem; color: #2A485E;">
                                    <?= htmlspecialchars(date('d-m-Y', strtotime((string)$dn['debit_note_date']))) ?>
                                </td>
                                <td style="padding: 0.75rem 1rem; color: #1E293B; font-weight: 500;">
                                    <?= htmlspecialchars($dn['purchase_number'] ?? 'Direct') ?>
                                </td>
                                <td style="padding: 0.75rem 1rem; color: #1E293B; font-weight: 600;">
                                    <?= htmlspecialchars($dn['supplier_name'] ?? 'Supplier') ?>
                                </td>
                                <td style="padding: 0.75rem 1rem; color: #2A485E; font-size: 0.78rem;">
                                    <div><strong><?= htmlspecialchars($dn['note_type'] ?? 'RETURN') ?></strong></div>
                                    <div style="color: #64748B;"><?= htmlspecialchars($dn['settlement_type'] ?? 'PAYABLE_ADJUSTMENT') ?></div>
                                </td>
                                <td style="padding: 0.75rem 1rem; text-align: right; color: #2A485E;">
                                    ₹ <?= number_format((float)($dn['total_tax'] ?? 0), 2) ?>
                                </td>
                                <td style="padding: 0.75rem 1rem; text-align: right; font-weight: 700; color: #1E293B;">
                                    ₹ <?= number_format((float)($dn['amount'] ?? 0), 2) ?>
                                </td>
                                <td style="padding: 0.75rem 1rem; text-align: center;">
                                    <?php
                                    $badgeStyle = 'background: #EBF5FC; color: #355872; border: 1px solid #7AAACE;';
                                    if ($st === 'ISSUED') $badgeStyle = 'background: #DCFCE7; color: #166534; border: 1px solid #86EFAC;';
                                    elseif ($st === 'DRAFT') $badgeStyle = 'background: #FEF9C3; color: #854D0E; border: 1px solid #FDE047;';
                                    elseif ($st === 'CANCELLED') $badgeStyle = 'background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5;';
                                    ?>
                                    <span class="badge" style="<?= $badgeStyle ?> font-size: 0.72rem; padding: 0.2rem 0.5rem; border-radius: 4px; font-weight: 700;">
                                        <?= htmlspecialchars($st) ?>
                                    </span>
                                </td>
                                <td style="padding: 0.75rem 1rem; text-align: right; white-space: nowrap;">
                                    <a href="<?= app_url('/purchases/debit-notes/' . (int)$dn['id'] . '/print') ?>" target="_blank" style="padding: 0.28rem 0.6rem; border-radius: 5px; background: #EBF5FC; color: #355872; text-decoration: none; font-size: 0.75rem; font-weight: 600;">PDF</a>
                                    <?php if ($canApprove && $st === 'DRAFT'): ?>
                                        <form method="POST" action="<?= app_url('/purchases/debit-notes/' . (int)$dn['id'] . '/approve') ?>" style="display:inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= \WTSBill\Core\Session::csrfToken() ?>">
                                            <button type="submit" style="padding: 0.28rem 0.6rem; border-radius: 5px; background: #0284C7; color: #fff; border: none; font-size: 0.75rem; font-weight: 600; cursor: pointer;">Approve</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canApprove && in_array($st, ['DRAFT', 'APPROVED'], true)): ?>
                                        <form method="POST" action="<?= app_url('/purchases/debit-notes/' . (int)$dn['id'] . '/issue') ?>" style="display:inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= \WTSBill\Core\Session::csrfToken() ?>">
                                            <button type="submit" style="padding: 0.28rem 0.6rem; border-radius: 5px; background: #16A34A; color: #fff; border: none; font-size: 0.75rem; font-weight: 600; cursor: pointer;">Issue</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canApprove && $st !== 'CANCELLED'): ?>
                                        <form method="POST" action="<?= app_url('/purchases/debit-notes/' . (int)$dn['id'] . '/cancel') ?>" style="display:inline;" onsubmit="return confirm('Cancel this Debit Note and reverse any posted stock/ledger entries?');">
                                            <input type="hidden" name="_csrf_token" value="<?= \WTSBill\Core\Session::csrfToken() ?>">
                                            <button type="submit" style="padding: 0.28rem 0.6rem; border-radius: 5px; background: #DC2626; color: #fff; border: none; font-size: 0.75rem; font-weight: 600; cursor: pointer;">Cancel</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="padding: 2.5rem; text-align: center; color: #2A485E;">No debit notes found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
