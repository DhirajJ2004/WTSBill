<?php
/**
 * BillPro — Create / Edit Proforma Invoice View
 *
 * @var string $mode ('create'|'edit')
 * @var array|null $proforma
 * @var array $items
 * @var array $categories
 * @var array $customers
 * @var string $defaultTerms
 * @var string $nextNumber
 */
$isEdit = ($mode === 'edit' && !empty($proforma));
$csrfToken = \WTSBill\Core\Session::getCsrfToken();
$actionUrl = $isEdit ? app_url('/sales/proforma/' . (int)$proforma['id'] . '/update') : app_url('/sales/proforma');
$pos = $isEdit ? (string)($proforma['place_of_supply_state_code'] ?? '27') : '27';
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 1.5rem; font-weight: 700; color: #0B2A3D;">
            <?= $isEdit ? 'Edit Proforma Invoice ' . e($proforma['proforma_number']) : 'Create Proforma Invoice' ?>
        </h1>
        <p class="page-subtitle" style="margin: 0.25rem 0 0 0; color: #104E6F; font-size: 0.875rem;">
            Preliminary commercial invoice — does not post accounting or inventory entries until converted to a Tax Invoice
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem;">
        <a href="<?= e(app_url('/sales/proforma')) ?>" class="btn btn-secondary">&larr; Back to Proforma Invoices</a>
    </div>
</div>

<div class="card" style="width: 100%; margin: 0 auto 2rem auto;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h3 class="card-title" style="margin: 0;">Proforma Invoice Details</h3>
        <span class="badge" style="background: #E6F8FF; color: #104E6F; font-weight: 700; padding: 0.3rem 0.7rem;">
            <?= e($nextNumber) ?>
        </span>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= e($actionUrl) ?>" id="proforma-form" onsubmit="window.submitProformaForm(event)">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="proforma_number" value="<?= e($nextNumber) ?>">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <label for="pi-customer">Customer <span style="color: var(--danger);">*</span></label>
                        <button type="button" onclick="window.openQuickCustomerModal()" style="background: none; border: none; color: #1E7EA0; font-size: 0.78rem; font-weight: 600; cursor: pointer;">+ New Customer</button>
                    </div>
                    <select id="pi-customer" name="customer_id" class="form-control" required onchange="window.onPiCustomerChange()">
                        <option value="">-- Select Customer --</option>
                        <?php foreach ($customers ?? [] as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"
                                    data-state="<?= e($c['state_code'] ?? '27') ?>"
                                    data-address="<?= e($c['address_line1'] ?? '') ?>"
                                    <?= ($isEdit && (int)$proforma['customer_id'] === (int)$c['id']) ? 'selected' : '' ?>>
                                <?= e($c['name']) ?> (<?= e($c['gstin'] ?: 'Unregistered') ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="pi-date">Proforma Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" id="pi-date" name="proforma_date" class="form-control" value="<?= e($isEdit ? $proforma['proforma_date'] : date('Y-m-d')) ?>" required>
                </div>

                <div class="form-group">
                    <label for="pi-valid-until">Validity Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" id="pi-valid-until" name="valid_until" class="form-control" value="<?= e($isEdit ? ($proforma['valid_until'] ?? date('Y-m-d', strtotime('+30 days'))) : date('Y-m-d', strtotime('+30 days'))) ?>" required>
                </div>

                <div class="form-group">
                    <label for="pi-pos">Place of Supply <span style="color: var(--danger);">*</span></label>
                    <select id="pi-pos" name="place_of_supply" class="form-control" required onchange="window.recalculatePiTotals()">
                        <option value="27" <?= $pos === '27' ? 'selected' : '' ?>>27 - Maharashtra (Intra-state: CGST + SGST)</option>
                        <option value="24" <?= $pos === '24' ? 'selected' : '' ?>>24 - Gujarat (Inter-state: IGST)</option>
                        <option value="07" <?= $pos === '07' ? 'selected' : '' ?>>07 - Delhi (Inter-state: IGST)</option>
                        <option value="29" <?= $pos === '29' ? 'selected' : '' ?>>29 - Karnataka (Inter-state: IGST)</option>
                        <option value="33" <?= $pos === '33' ? 'selected' : '' ?>>33 - Tamil Nadu (Inter-state: IGST)</option>
                    </select>
                </div>
            </div>

            <div style="background: #E6F8FF; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; border: 1px solid #A9E4F7; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
                <div class="form-group">
                    <label style="font-size: 0.8rem;">Reference / PO #</label>
                    <input type="text" name="reference_no" class="form-control" value="<?= e($isEdit ? ($proforma['reference_no'] ?? '') : '') ?>" placeholder="e.g. RFQ-2026-01">
                </div>
                <div class="form-group">
                    <label style="font-size: 0.8rem;">Kind Attn / Contact</label>
                    <input type="text" name="kind_attn" class="form-control" value="<?= e($isEdit ? ($proforma['kind_attn'] ?? '') : '') ?>" placeholder="Contact person">
                </div>
                <div class="form-group">
                    <label style="font-size: 0.8rem;">Payment Terms</label>
                    <input type="text" name="payment_terms" class="form-control" value="<?= e($isEdit ? ($proforma['payment_terms'] ?? '') : 'Net 30 Days / 50% Advance') ?>" placeholder="e.g. 100% Advance / Net 30">
                </div>
                <div class="form-group">
                    <label style="font-size: 0.8rem;">Billing Address</label>
                    <input type="text" id="pi-billing-address" name="billing_address" class="form-control" value="<?= e($isEdit ? ($proforma['billing_address'] ?? '') : '') ?>" placeholder="Customer billing address">
                </div>
            </div>

            <!-- Line Items -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.65rem;">
                <h4 style="font-size: 0.95rem; font-weight: 600; margin: 0; color: #0B2A3D;">Proforma Line Items</h4>
                <button type="button" class="btn btn-sm btn-secondary" onclick="window.addPiRow()" style="border: 1px dashed #104E6F; background: #E6F8FF; color: #104E6F; font-weight: 600;">+ Add Item</button>
            </div>

            <div class="table-container" style="margin-bottom: 1rem; overflow-x: auto;">
                <table class="table" style="width: 100%; min-width: 940px;">
                    <thead>
                        <tr>
                            <th style="width: 16%;">Category</th>
                            <th style="width: 22%;">Product / Item</th>
                            <th style="width: 10%;">HSN/SAC</th>
                            <th style="width: 8%; text-align: right;">Qty</th>
                            <th style="width: 11%; text-align: right;">Rate (₹)</th>
                            <th style="width: 8%; text-align: right;">Disc %</th>
                            <th style="width: 13%; text-align: right;">GST Rate</th>
                            <th style="width: 10%; text-align: right;">Amount (₹)</th>
                            <th style="width: 2%;"></th>
                        </tr>
                    </thead>
                    <tbody id="pi-items-body"></tbody>
                </table>
            </div>

            <!-- Summary -->
            <div style="background: #E6F8FF; padding: 1.25rem 1.5rem; border-radius: 8px; border: 1px solid #A9E4F7; margin-bottom: 1.5rem; display: flex; justify-content: flex-end;">
                <div style="width: 320px; display: flex; flex-direction: column; gap: 0.45rem; font-size: 0.9rem;">
                    <div style="display: flex; justify-content: space-between;"><span>Total Items:</span><strong id="pi-sum-count">0 Item(s)</strong></div>
                    <div style="display: flex; justify-content: space-between;"><span>Taxable Subtotal:</span><strong id="pi-sum-sub">₹0.00</strong></div>
                    <div style="display: flex; justify-content: space-between;" id="pi-sum-cgst-row"><span>CGST:</span><strong id="pi-sum-cgst">₹0.00</strong></div>
                    <div style="display: flex; justify-content: space-between;" id="pi-sum-sgst-row"><span>SGST:</span><strong id="pi-sum-sgst">₹0.00</strong></div>
                    <div style="display: none; justify-content: space-between;" id="pi-sum-igst-row"><span>IGST:</span><strong id="pi-sum-igst">₹0.00</strong></div>
                    <div style="display: flex; justify-content: space-between; border-top: 1px solid #A9E4F7; padding-top: 0.5rem; font-size: 1.15rem; color: #0B2A3D;">
                        <strong>Grand Total:</strong><strong id="pi-sum-grand">₹0.00</strong>
                    </div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
                <div class="form-group">
                    <label for="pi-terms">Terms &amp; Conditions</label>
                    <textarea id="pi-terms" name="terms_and_conditions" class="form-control" rows="3"><?= e($isEdit ? ($proforma['terms'] ?? $defaultTerms) : $defaultTerms) ?></textarea>
                </div>
                <div class="form-group">
                    <label for="pi-notes">Notes</label>
                    <textarea id="pi-notes" name="notes" class="form-control" rows="3" placeholder="Delivery notes or remarks"><?= e($isEdit ? ($proforma['notes'] ?? '') : '') ?></textarea>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                <a href="<?= e(app_url('/sales/proforma')) ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" name="status" value="DRAFT" class="btn btn-secondary" onclick="document.getElementById('pi-status-val').value='DRAFT'">Save as Draft</button>
                <button type="submit" id="pi-submit-btn" class="btn btn-primary" style="background: #104E6F; border-color: #104E6F;" onclick="document.getElementById('pi-status-val').value='APPROVED'">Save &amp; Approve Proforma &rarr;</button>
            </div>
            <input type="hidden" id="pi-status-val" name="status" value="<?= e($isEdit ? $proforma['status'] : 'APPROVED') ?>">
        </form>
    </div>
</div>

<!-- Quick Create Customer Modal -->
<div id="quick-cust-modal" class="modal-backdrop" role="dialog" aria-modal="true" style="display: none;">
    <div class="modal-dialog" style="max-width: 480px;">
        <div class="modal-header">
            <h3 class="modal-title">Quick Add Customer</h3>
            <button type="button" class="modal-close" onclick="window.closeQuickCustomerModal()">&times;</button>
        </div>
        <form id="quick-cust-form" onsubmit="window.saveQuickCustomer(event)">
            <div class="modal-body" style="display: flex; flex-direction: column; gap: 0.75rem;">
                <div class="form-group"><label>Customer Name *</label><input type="text" id="qc-name" class="form-control" required></div>
                <div class="form-group"><label>Phone</label><input type="text" id="qc-phone" class="form-control"></div>
                <div class="form-group"><label>Email</label><input type="email" id="qc-email" class="form-control"></div>
                <div class="form-group"><label>GSTIN</label><input type="text" id="qc-gstin" class="form-control"></div>
            </div>
            <div class="modal-footer" style="display: flex; justify-content: flex-end; gap: 0.5rem;">
                <button type="button" class="btn btn-secondary" onclick="window.closeQuickCustomerModal()">Cancel</button>
                <button type="submit" class="btn btn-primary" style="background: #104E6F;">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<script>
const PI_CATEGORIES = <?= json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => (string)$c['name']], $categories ?? [])) ?>;
const PI_EXISTING_ITEMS = <?= json_encode(array_map(fn($it) => [
    'category_id' => (int)($it['category_id'] ?? 0),
    'product_id' => (int)($it['product_id'] ?? 0),
    'item_name' => (string)$it['item_name'],
    'hsn_sac' => (string)($it['hsn_sac'] ?? ''),
    'quantity' => (float)($it['quantity'] ?? 1),
    'rate' => (float)($it['unit_price'] ?? 0),
    'discount_rate' => (float)($it['discount_rate'] ?? 0),
    'gst_rate' => (float)($it['gst_rate'] ?? 18),
    'is_igst' => ((float)($it['igst_amount'] ?? 0) > 0),
], $items ?? [])) ?>;
let piRowIdx = 0;

function escPi(s) {
    const d = document.createElement('div');
    d.textContent = s || '';
    return d.innerHTML;
}

window.onPiCustomerChange = function() {
    const sel = document.getElementById('pi-customer');
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.dataset.state) {
        document.getElementById('pi-pos').value = opt.dataset.state;
    }
    if (opt && opt.dataset.address) {
        const addr = document.getElementById('pi-billing-address');
        if (addr && !addr.value) addr.value = opt.dataset.address;
    }
    window.recalculatePiTotals();
};

window.addPiRow = function(init = null) {
    piRowIdx++;
    const tbody = document.getElementById('pi-items-body');
    const tr = document.createElement('tr');
    tr.className = 'pi-item-row';
    let catOpts = '<option value="">-- Select Category --</option>';
    PI_CATEGORIES.forEach(c => {
        const sel = init && parseInt(init.category_id) === c.id ? 'selected' : '';
        catOpts += `<option value="${c.id}" ${sel}>${escPi(c.name)}</option>`;
    });
    const g = init ? init.gst_rate : 18;
    const isIg = init && init.is_igst;

    tr.innerHTML = `
        <td><select name="items[${piRowIdx}][category_id]" class="form-control">${catOpts}</select></td>
        <td>
            <input type="hidden" name="items[${piRowIdx}][product_id]" value="${init ? (init.product_id || 0) : 0}">
            <input type="text" name="items[${piRowIdx}][item_name]" class="form-control" value="${escPi(init ? init.item_name : '')}" placeholder="Enter product / item..." required>
        </td>
        <td><input type="text" name="items[${piRowIdx}][hsn_sac]" class="form-control" value="${escPi(init ? init.hsn_sac : '')}" placeholder="HSN/SAC"></td>
        <td><input type="number" name="items[${piRowIdx}][quantity]" class="form-control pi-qty" value="${init ? (parseInt(init.quantity, 10) || 1) : 1}" min="1" step="1" inputmode="numeric" style="text-align:right;" oninput="this.value=this.value.replace(/[^0-9]/g,'');window.recalculatePiTotals();"></td>
        <td><input type="number" name="items[${piRowIdx}][rate]" class="form-control pi-rate" value="${init ? Number(init.rate).toFixed(2) : '0.00'}" min="0" step="0.01" style="text-align:right;" oninput="window.recalculatePiTotals()"></td>
        <td><input type="number" name="items[${piRowIdx}][discount_rate]" class="form-control pi-disc" value="${init ? Number(init.discount_rate || 0).toFixed(2) : '0.00'}" min="0" max="100" step="0.01" style="text-align:right;" oninput="window.recalculatePiTotals()"></td>
        <td>
            <input type="hidden" name="items[${piRowIdx}][tax_type]" class="pi-tax-type" value="${isIg ? 'igst' : 'cgst_sgst'}">
            <select name="items[${piRowIdx}][gst_rate]" class="form-control pi-gst" onchange="window.onPiGstChange(this)">
                <option value="18" data-tax-type="cgst_sgst" ${!isIg && g == 18 ? 'selected' : ''}>18% (Standard)</option>
                <option value="12" data-tax-type="cgst_sgst" ${!isIg && g == 12 ? 'selected' : ''}>12%</option>
                <option value="5" data-tax-type="cgst_sgst" ${!isIg && g == 5 ? 'selected' : ''}>5%</option>
                <option value="0" data-tax-type="cgst_sgst" ${g == 0 ? 'selected' : ''}>0% (Exempt)</option>
                <option value="18" data-tax-type="igst" ${isIg && g == 18 ? 'selected' : ''}>18% (IGST)</option>
                <option value="12" data-tax-type="igst" ${isIg && g == 12 ? 'selected' : ''}>12% (IGST)</option>
                <option value="5" data-tax-type="igst" ${isIg && g == 5 ? 'selected' : ''}>5% (IGST)</option>
                <option value="28" data-tax-type="igst" ${isIg && g == 28 ? 'selected' : ''}>28% (IGST)</option>
            </select>
        </td>
        <td style="text-align:right;"><strong class="pi-line-total">₹0.00</strong></td>
        <td><button type="button" class="btn btn-sm" onclick="this.closest('tr').remove();window.recalculatePiTotals();" style="color:var(--danger);background:none;border:none;">&times;</button></td>
    `;
    tbody.appendChild(tr);
    window.recalculatePiTotals();
};

window.onPiGstChange = function(sel) {
    const opt = sel.options[sel.selectedIndex];
    sel.closest('tr').querySelector('.pi-tax-type').value = opt?.dataset?.taxType || 'cgst_sgst';
    window.recalculatePiTotals();
};

window.recalculatePiTotals = function() {
    const isIntra = (document.getElementById('pi-pos').value === '27');
    let count = 0, sub = 0, cgst = 0, sgst = 0, igst = 0;
    document.querySelectorAll('.pi-item-row').forEach(row => {
        count++;
        const qty = parseFloat(row.querySelector('.pi-qty').value) || 0;
        const rate = parseFloat(row.querySelector('.pi-rate').value) || 0;
        const disc = parseFloat(row.querySelector('.pi-disc').value) || 0;
        const gstSel = row.querySelector('.pi-gst');
        const gst = parseFloat(gstSel.value) || 0;
        const taxType = gstSel.options[gstSel.selectedIndex]?.dataset?.taxType || 'cgst_sgst';
        const useIgst = !isIntra || taxType === 'igst';

        const gross = Math.round(qty * rate * 100) / 100;
        const lineTaxable = Math.round((gross - gross * disc / 100) * 100) / 100;
        let c = 0, s = 0, i = 0;
        if (!useIgst) {
            c = Math.round(lineTaxable * (gst / 2) / 100 * 100) / 100;
            s = Math.round(lineTaxable * (gst / 2) / 100 * 100) / 100;
        } else {
            i = Math.round(lineTaxable * gst / 100 * 100) / 100;
        }
        row.querySelector('.pi-line-total').textContent = '₹' + (lineTaxable + c + s + i).toFixed(2);
        sub += lineTaxable; cgst += c; sgst += s; igst += i;
    });
    const grand = Math.round(sub + cgst + sgst + igst);
    document.getElementById('pi-sum-count').textContent = count + ' Item(s)';
    document.getElementById('pi-sum-sub').textContent = '₹' + sub.toFixed(2);
    const showCgst = (cgst > 0 || sgst > 0) || (isIntra && igst === 0);
    const showIgst = (igst > 0) || (!isIntra && cgst === 0 && sgst === 0);
    document.getElementById('pi-sum-cgst-row').style.display = showCgst ? 'flex' : 'none';
    document.getElementById('pi-sum-sgst-row').style.display = showCgst ? 'flex' : 'none';
    document.getElementById('pi-sum-igst-row').style.display = showIgst ? 'flex' : 'none';
    document.getElementById('pi-sum-cgst').textContent = '₹' + cgst.toFixed(2);
    document.getElementById('pi-sum-sgst').textContent = '₹' + sgst.toFixed(2);
    document.getElementById('pi-sum-igst').textContent = '₹' + igst.toFixed(2);
    document.getElementById('pi-sum-grand').textContent = '₹' + grand.toFixed(2);
};

window.submitProformaForm = async function(e) {
    e.preventDefault();
    const form = document.getElementById('proforma-form');
    const resp = await fetch(form.action, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: new FormData(form)
    });
    const res = await resp.json();
    if (resp.ok && res.success) {
        window.location.href = (window.WTS_BASE_URL || '') + '/sales/proforma';
    } else {
        alert(res.message || 'Failed to save Proforma Invoice.');
    }
};

window.openQuickCustomerModal = () => { document.getElementById('quick-cust-modal').style.display = 'flex'; };
window.closeQuickCustomerModal = () => { document.getElementById('quick-cust-modal').style.display = 'none'; };
window.saveQuickCustomer = async function(e) {
    e.preventDefault();
    const resp = await fetch((window.WTS_BASE_URL || '') + '/customers', {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: JSON.stringify({
            name: document.getElementById('qc-name').value.trim(),
            phone: document.getElementById('qc-phone').value.trim(),
            email: document.getElementById('qc-email').value.trim(),
            gstin: document.getElementById('qc-gstin').value.trim()
        })
    });
    const res = await resp.json();
    if (resp.ok && res.success && res.customer) {
        const sel = document.getElementById('pi-customer');
        const opt = document.createElement('option');
        opt.value = res.customer.id;
        opt.textContent = res.customer.name + ' (' + (res.customer.gstin || 'Unregistered') + ')';
        opt.selected = true;
        sel.appendChild(opt);
        window.closeQuickCustomerModal();
    } else {
        alert(res.message || 'Could not create customer.');
    }
};

document.addEventListener('DOMContentLoaded', function() {
    if (PI_EXISTING_ITEMS.length > 0) {
        PI_EXISTING_ITEMS.forEach(it => window.addPiRow(it));
    } else {
        window.addPiRow();
    }
});
</script>
