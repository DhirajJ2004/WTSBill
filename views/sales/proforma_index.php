<?php
/**
 * BillPro — Proforma Invoices Register
 *
 * @var array $proformas
 * @var array $stats
 * @var array $customers
 * @var array $filters
 */
use WTSBill\Auth\Gate;
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 1.5rem; font-weight: 700; color: #0B2A3D;">Proforma Invoices</h1>
        <p class="page-subtitle" style="margin: 0.25rem 0 0 0; color: #104E6F; font-size: 0.875rem;">Preliminary billing proposals — zero accounting or stock impact until converted to a Tax Invoice</p>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center;">
        <?php if (Gate::can('proforma.create')): ?>
            <a href="<?= e(app_url('/sales/proforma/create')) ?>" class="btn btn-primary" style="background: #104E6F; border-color: #104E6F; color: #fff; font-weight: 600;">+ New Proforma Invoice</a>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Summary Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="padding: 1rem 1.25rem; border-left: 4px solid #104E6F;">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 700;">Total Proforma Invoices</div>
        <div style="font-size: 1.5rem; font-weight: 800; color: #0B2A3D; margin-top: 0.25rem;"><?= (int)($stats['total_count'] ?? 0) ?></div>
    </div>
    <div class="card" style="padding: 1rem 1.25rem; border-left: 4px solid #1E7EA0;">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 700;">Active / Open Value</div>
        <div style="font-size: 1.5rem; font-weight: 800; color: #104E6F; margin-top: 0.25rem;">₹<?= number_format((float)($stats['active_value'] ?? 0), 2) ?></div>
    </div>
    <div class="card" style="padding: 1rem 1.25rem; border-left: 4px solid #4DB6D6;">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 700;">Approved Ready to Convert</div>
        <div style="font-size: 1.5rem; font-weight: 800; color: #1E7EA0; margin-top: 0.25rem;"><?= (int)($stats['approved_count'] ?? 0) ?></div>
    </div>
    <div class="card" style="padding: 1rem 1.25rem; border-left: 4px solid #0B2A3D;">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 700;">Converted to Tax Invoice</div>
        <div style="font-size: 1.5rem; font-weight: 800; color: #0B2A3D; margin-top: 0.25rem;">₹<?= number_format((float)($stats['converted_value'] ?? 0), 2) ?></div>
    </div>
</div>

<!-- Filter Bar -->
<div class="card" style="padding: 1rem 1.25rem; margin-bottom: 1.25rem;">
    <form method="GET" action="<?= e(app_url('/sales/proforma')) ?>" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.75rem; align-items: end;">
        <div>
            <label style="font-size: 0.75rem; font-weight: 600; color: #0B2A3D;">Search</label>
            <input type="text" name="search" class="form-control" value="<?= e($filters['search'] ?? '') ?>" placeholder="PI #, Customer, Ref...">
        </div>
        <div>
            <label style="font-size: 0.75rem; font-weight: 600; color: #0B2A3D;">Status</label>
            <select name="status" class="form-control">
                <?php foreach (['ALL' => 'All Statuses', 'DRAFT' => 'Draft', 'SENT' => 'Sent', 'APPROVED' => 'Approved', 'CONVERTED' => 'Converted', 'CANCELLED' => 'Cancelled'] as $k => $lbl): ?>
                    <option value="<?= $k ?>" <?= (($filters['status'] ?? 'ALL') === $k) ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="font-size: 0.75rem; font-weight: 600; color: #0B2A3D;">Customer</label>
            <select name="customer_id" class="form-control">
                <option value="0">All Customers</option>
                <?php foreach ($customers ?? [] as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= ((int)($filters['customer_id'] ?? 0) === (int)$c['id']) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label style="font-size: 0.75rem; font-weight: 600; color: #0B2A3D;">From Date</label>
            <input type="date" name="from_date" class="form-control" value="<?= e($filters['from_date'] ?? '') ?>">
        </div>
        <div>
            <label style="font-size: 0.75rem; font-weight: 600; color: #0B2A3D;">To Date</label>
            <input type="date" name="to_date" class="form-control" value="<?= e($filters['to_date'] ?? '') ?>">
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <button type="submit" class="btn btn-primary" style="background: #104E6F; border-color: #104E6F;">Filter</button>
            <a href="<?= e(app_url('/sales/proforma')) ?>" class="btn btn-secondary">Reset</a>
        </div>
    </form>
</div>

<!-- Register Table -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h3 class="card-title" style="margin: 0;">Proforma Invoice Register (<?= count($proformas ?? []) ?>)</h3>
    </div>
    <div class="table-container" style="overflow-x: auto;">
        <table class="table" id="proforma-table" style="width: 100%; min-width: 960px;">
            <thead>
                <tr>
                    <th>Proforma #</th>
                    <th>Customer</th>
                    <th>Date</th>
                    <th>Valid Until</th>
                    <th style="text-align: right;">Taxable</th>
                    <th style="text-align: right;">Tax</th>
                    <th style="text-align: right;">Grand Total</th>
                    <th style="text-align: center;">Status</th>
                    <th style="text-align: center;">Linked Invoice</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($proformas)): ?>
                    <?php foreach ($proformas as $pi): ?>
                        <?php
                            $st = strtoupper((string)($pi['status'] ?? 'DRAFT'));
                            $isConverted = ((int)($pi['converted_to_invoice'] ?? 0) === 1 || $st === 'CONVERTED');
                            $isCancelled = ($st === 'CANCELLED');
                            $badgeBg = match ($st) {
                                'APPROVED' => '#E6F8FF',
                                'CONVERTED' => '#dcfce7',
                                'CANCELLED' => '#fee2e2',
                                'SENT' => '#dbeafe',
                                default => '#f1f5f9',
                            };
                            $badgeColor = match ($st) {
                                'APPROVED' => '#104E6F',
                                'CONVERTED' => '#166534',
                                'CANCELLED' => '#991b1b',
                                'SENT' => '#1e40af',
                                default => '#334155',
                            };
                        ?>
                        <tr id="pi-row-<?= (int)$pi['id'] ?>">
                            <td><strong><?= e($pi['proforma_number']) ?></strong></td>
                            <td><?= e($pi['customer_name'] ?? 'Customer') ?></td>
                            <td><?= e(format_date($pi['proforma_date'])) ?></td>
                            <td><?= !empty($pi['valid_until']) ? e(format_date($pi['valid_until'])) : '—' ?></td>
                            <td style="text-align: right;">₹<?= number_format((float)$pi['taxable_value'], 2) ?></td>
                            <td style="text-align: right;">₹<?= number_format((float)$pi['total_tax'], 2) ?></td>
                            <td style="text-align: right; font-weight: 700; color: #0B2A3D;">₹<?= number_format((float)$pi['grand_total'], 2) ?></td>
                            <td style="text-align: center;">
                                <span style="display: inline-block; padding: 0.2rem 0.6rem; border-radius: 999px; font-size: 0.72rem; font-weight: 700; background: <?= $badgeBg ?>; color: <?= $badgeColor ?>;"><?= e($st) ?></span>
                            </td>
                            <td style="text-align: center;">
                                <?php if (!empty($pi['converted_invoice_id'])): ?>
                                    <a href="<?= e(app_url('/sales/invoices/' . (int)$pi['converted_invoice_id'] . '/print')) ?>" target="_blank" style="color: #104E6F; font-weight: 600; text-decoration: none;"><?= e($pi['converted_invoice_number'] ?? ('INV #' . $pi['converted_invoice_id'])) ?></a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <?php if (Gate::can('proforma.print')): ?>
                                    <a href="<?= e(app_url('/sales/proforma/' . (int)$pi['id'] . '/print')) ?>" target="_blank" class="btn btn-sm btn-secondary" style="padding: 0.22rem 0.5rem; font-size: 0.76rem;">Print</a>
                                <?php endif; ?>
                                <?php if (Gate::can('proforma.export')): ?>
                                    <a href="<?= e(app_url('/sales/proforma/' . (int)$pi['id'] . '/pdf?download=1')) ?>" target="_blank" class="btn btn-sm btn-secondary" style="padding: 0.22rem 0.5rem; font-size: 0.76rem;">PDF</a>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-secondary" onclick="window.shareProforma(<?= (int)$pi['id'] ?>, '<?= e(addslashes((string)($pi['customer_email'] ?? ''))) ?>', '<?= e(addslashes((string)($pi['customer_phone'] ?? ''))) ?>')" style="padding: 0.22rem 0.5rem; font-size: 0.76rem;">Share</button>
                                <?php if (!$isConverted && !$isCancelled && Gate::can('proforma.edit')): ?>
                                    <a href="<?= e(app_url('/sales/proforma/' . (int)$pi['id'] . '/edit')) ?>" class="btn btn-sm btn-primary" style="padding: 0.22rem 0.5rem; font-size: 0.76rem; background: #1E7EA0; border-color: #1E7EA0;">Edit</a>
                                <?php endif; ?>
                                <?php if (!$isConverted && !$isCancelled && $st !== 'APPROVED' && Gate::can('proforma.edit')): ?>
                                    <button type="button" class="btn btn-sm btn-primary" onclick="window.setProformaStatus(<?= (int)$pi['id'] ?>, 'APPROVED')" style="padding: 0.22rem 0.5rem; font-size: 0.76rem; background: #104E6F; border-color: #104E6F;">Approve</button>
                                <?php endif; ?>
                                <?php if (!$isConverted && !$isCancelled && Gate::can('invoices.create')): ?>
                                    <button type="button" class="btn btn-sm btn-primary" onclick="window.convertProforma(<?= (int)$pi['id'] ?>, '<?= e(addslashes((string)$pi['proforma_number'])) ?>')" style="padding: 0.22rem 0.55rem; font-size: 0.76rem; background: #0B2A3D; border-color: #0B2A3D;">Convert to Invoice</button>
                                <?php endif; ?>
                                <?php if (Gate::can('proforma.create')): ?>
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="window.duplicateProforma(<?= (int)$pi['id'] ?>)" style="padding: 0.22rem 0.5rem; font-size: 0.76rem;">Copy</button>
                                <?php endif; ?>
                                <?php if (!$isConverted && !$isCancelled && Gate::can('proforma.cancel')): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="window.setProformaStatus(<?= (int)$pi['id'] ?>, 'CANCELLED')" style="padding: 0.22rem 0.5rem; font-size: 0.76rem; color: var(--danger); border-color: var(--danger);">Cancel</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" style="text-align: center; padding: 2.5rem; color: #64748b;">No Proforma Invoices found. Click <strong>+ New Proforma Invoice</strong> to create one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
const PI_BASE = window.WTS_BASE_URL || '';
function piHeaders() {
    return {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
    };
}

window.setProformaStatus = async function(id, status) {
    if (status === 'CANCELLED' && !confirm('Cancel this Proforma Invoice?')) return;
    const resp = await fetch(PI_BASE + '/sales/proforma/' + id + '/status', {
        method: 'POST',
        headers: piHeaders(),
        body: JSON.stringify({ status })
    });
    const res = await resp.json();
    if (resp.ok && res.success) {
        window.location.reload();
    } else {
        alert(res.message || 'Failed to update status.');
    }
};

window.convertProforma = async function(id, piNum) {
    if (!confirm('Convert Proforma Invoice ' + piNum + ' into a final Tax Invoice?')) return;
    const resp = await fetch(PI_BASE + '/sales/proforma/' + id + '/convert', {
        method: 'POST',
        headers: piHeaders(),
        body: JSON.stringify({})
    });
    const res = await resp.json();
    if (resp.ok && res.success) {
        if (window.WTSBill && window.WTSBill.Toast) {
            window.WTSBill.Toast.show(res.message || 'Converted to Tax Invoice!', 'success');
        }
        setTimeout(() => window.location.reload(), 400);
    } else {
        alert(res.message || 'Conversion failed.');
    }
};

window.duplicateProforma = async function(id) {
    const resp = await fetch(PI_BASE + '/sales/proforma/' + id + '/duplicate', {
        method: 'POST',
        headers: piHeaders(),
        body: JSON.stringify({})
    });
    const res = await resp.json();
    if (resp.ok && res.success) {
        window.location.reload();
    } else {
        alert(res.message || 'Failed to duplicate.');
    }
};

window.shareProforma = async function(id, defaultEmail, defaultPhone) {
    const email = prompt('Enter recipient Email (leave blank for WhatsApp only):', defaultEmail || '');
    if (email === null) return;
    const phone = defaultPhone || '';
    const channel = email.trim() ? (phone ? 'BOTH' : 'EMAIL') : 'WHATSAPP';
    const resp = await fetch(PI_BASE + '/sales/proforma/' + id + '/share', {
        method: 'POST',
        headers: piHeaders(),
        body: JSON.stringify({ channel, email: email.trim(), phone })
    });
    const res = await resp.json();
    if (resp.ok && res.success) {
        if (channel !== 'EMAIL' && phone) {
            const txt = encodeURIComponent(res.results?.whatsapp?.message || 'Proforma Invoice attached.');
            window.open('https://wa.me/' + phone.replace(/[^0-9]/g, '') + '?text=' + txt, '_blank');
        }
        alert('Proforma Invoice shared successfully.');
    } else {
        alert(res.message || 'Failed to share Proforma Invoice.');
    }
};
</script>
