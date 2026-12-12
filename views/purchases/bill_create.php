<?php
/**
 * BillPro — Record Purchase Bill View (Tax Invoice Style)
 *
 * @var array $suppliers
 * @var array $categories
 */
$errorMsg = \WTSBill\Core\Session::getFlash('error');
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 1.5rem; font-weight: 700;">Record Purchase Bill</h1>
        <p class="page-subtitle" style="margin: 0.25rem 0 0 0; color: var(--text-muted); font-size: 0.875rem;">
            Record GST-compliant vendor purchase bill, automatic CGST/SGST/IGST ITC calculation, and supplier payable posting
        </p>
    </div>
    <div>
        <a href="<?= app_url('/purchases/bills') ?>" class="btn btn-secondary">&larr; Back to Purchase Bills</a>
    </div>
</div>

<div class="card" style="max-width: 1000px; margin: 0 auto 2rem auto;">
    <div class="card-header">
        <h3 class="card-title">New Purchase Bill Form</h3>
    </div>
    <div class="card-body">
        <?php if (!empty($errorMsg)): ?>
            <div class="alert alert-danger" style="margin-bottom: 1.5rem; padding: 0.75rem 1rem; border-radius: var(--radius); background: rgba(239, 68, 68, 0.15); border: 1px solid var(--danger); color: #fca5a5;">
                <?= e($errorMsg) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= app_url('/purchases/bills/create') ?>" id="bill-create-form" onsubmit="window.submitBillForm(event)">
            <input type="hidden" name="_token" value="<?= e(\WTSBill\Core\Session::getCsrfToken()) ?>">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <label for="pb-supplier">Supplier / Vendor <span style="color: var(--danger);">*</span></label>
                        <a href="<?= app_url('/suppliers') ?>" style="font-size: 0.75rem; color: var(--primary); font-weight: 600; text-decoration: none;">Manage Suppliers</a>
                    </div>
                    <select id="pb-supplier" name="supplier_id" class="form-control" required autofocus onchange="window.onSupplierChange()">
                        <option value="">-- Select Supplier --</option>
                        <?php foreach ($suppliers ?? [] as $s): ?>
                            <option value="<?= e((string)$s['id']) ?>"
                                    data-gstin="<?= e($s['gstin'] ?? '') ?>"
                                    data-state="<?= e($s['state_code'] ?? '27') ?>"
                                    data-address="<?= e($s['address_line1'] ?? '') ?>">
                                <?= e($s['name']) ?> (<?= e($s['gstin'] ?: 'Unregistered') ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="pb-vendor-inv">Vendor Invoice # <span style="color: var(--danger);">*</span></label>
                    <input type="text" id="pb-vendor-inv" name="vendor_invoice_number" class="form-control" placeholder="e.g. VINV/26-27/001" required>
                </div>

                <div class="form-group">
                    <label for="pb-date">Bill Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" id="pb-date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="form-group">
                    <label for="pb-due-date">Due Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" id="pb-due-date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>" required>
                </div>

                <div class="form-group">
                    <label for="pb-pos">Place of Supply <span style="color: var(--danger);">*</span></label>
                    <select id="pb-pos" name="place_of_supply" class="form-control" required onchange="window.recalculateBillTotals()">
                        <option value="27" selected>27 - Maharashtra (Intra-state: CGST + SGST)</option>
                        <option value="24">24 - Gujarat (Inter-state: IGST)</option>
                        <option value="07">07 - Delhi (Inter-state: IGST)</option>
                        <option value="29">29 - Karnataka (Inter-state: IGST)</option>
                        <option value="33">33 - Tamil Nadu (Inter-state: IGST)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="pb-ref-no">Reference / PO # (Optional)</label>
                    <input type="text" id="pb-ref-no" name="reference_no" class="form-control" placeholder="e.g. PO-2026-001">
                </div>
            </div>

            <!-- Line Items Table -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.65rem;">
                <h4 style="font-size: 0.95rem; font-weight: 600; margin: 0; color: var(--text-primary);">Purchase Bill Line Items</h4>
                <button type="button" id="btn-add-bill-item" class="btn btn-sm btn-secondary" onclick="window.addBillLineItem()" style="display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.82rem; padding: 0.35rem 0.85rem; border: 1px dashed var(--primary); background: var(--primary-soft); color: var(--primary); font-weight: 600;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>+ Add Item</span>
                </button>
            </div>

            <style>
                #bill-items-table th, #bill-items-table td {
                    padding: 0.5rem 0.4rem;
                    vertical-align: middle;
                }
                #bill-items-table .form-control {
                    padding: 0.4rem 0.55rem;
                    font-size: 0.85rem;
                }
            </style>

            <div class="table-container" style="margin-bottom: 1.5rem; overflow-x: auto;">
                <table class="table" id="bill-items-table" style="min-width: 780px; width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 170px;">Category</th>
                            <th style="min-width: 190px;">Product / Item</th>
                            <th style="width: 100px;">HSN/SAC</th>
                            <th style="width: 75px; text-align: right;">Qty</th>
                            <th style="width: 110px; text-align: right;">Rate (₹)</th>
                            <th style="width: 155px;">GST Rate</th>
                            <th style="width: 115px; text-align: right;">Amount (₹)</th>
                            <th style="width: 38px;"></th>
                        </tr>
                    </thead>
                    <tbody id="bill-items-tbody">
                    </tbody>
                </table>
                <div style="margin-top: 0.65rem;">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="window.addBillLineItem()" style="font-size: 0.8rem; padding: 0.35rem 0.75rem;">+ Add Another Line Item</button>
                </div>
            </div>

            <!-- Summary Box -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem; align-items: start; margin-bottom: 1.5rem;">
                <div>
                    <div class="form-group">
                        <label for="pb-notes">Goods Received / Inward Notes</label>
                        <textarea id="pb-notes" name="notes" class="form-control" rows="4" placeholder="Material receipt details, PO references, and gate pass info..."></textarea>
                    </div>
                </div>
                <div style="background: var(--bg-hover); border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.15rem;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.45rem; font-size: 0.88rem;">
                        <span style="color: var(--text-muted);">Total Items:</span>
                        <strong id="pb-summary-items">0 Item(s)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.45rem; font-size: 0.88rem;">
                        <span style="color: var(--text-muted);">Taxable Subtotal:</span>
                        <strong id="pb-summary-subtotal">₹0.00</strong>
                    </div>
                    <div id="pb-cgst-row" style="display: flex; justify-content: space-between; margin-bottom: 0.4rem; font-size: 0.85rem;">
                        <span style="color: var(--text-muted);">CGST (ITC):</span>
                        <span id="pb-summary-cgst">₹0.00</span>
                    </div>
                    <div id="pb-sgst-row" style="display: flex; justify-content: space-between; margin-bottom: 0.4rem; font-size: 0.85rem;">
                        <span style="color: var(--text-muted);">SGST (ITC):</span>
                        <span id="pb-summary-sgst">₹0.00</span>
                    </div>
                    <div id="pb-igst-row" style="display: none; justify-content: space-between; margin-bottom: 0.4rem; font-size: 0.85rem;">
                        <span style="color: var(--text-muted);">IGST (ITC):</span>
                        <span id="pb-summary-igst">₹0.00</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.55rem; font-size: 0.85rem;">
                        <span style="color: var(--text-muted);">Round Off:</span>
                        <span id="pb-summary-round">₹0.00</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 0.65rem; font-size: 1.05rem;">
                        <strong>Grand Total:</strong>
                        <strong id="pb-summary-grand" style="color: var(--primary);">₹0.00</strong>
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                <a href="<?= app_url('/purchases/bills') ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" id="pb-submit-btn" class="btn btn-primary" style="padding: 0.65rem 1.5rem; font-size: 0.95rem;">Save &amp; Record Purchase Bill &rarr;</button>
            </div>
        </form>
    </div>
</div>

<script>
    const pbCategories = <?= json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => (string)$c['name']], $categories ?? [])) ?>;
    let pbRowIdx = 0;

    function escPb(s) {
        const d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    }

    window.onSupplierChange = function() {
        const sel = document.getElementById('pb-supplier');
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.dataset.state) {
            document.getElementById('pb-pos').value = opt.dataset.state;
        }
        window.recalculateBillTotals();
    };

    window.addBillLineItem = function(init = null) {
        const tbody = document.getElementById('bill-items-tbody');
        const tr = document.createElement('tr');
        tr.className = 'bill-item-row';
        tr.dataset.rowIdx = pbRowIdx;

        let catOptions = '<option value="">-- Select Category --</option>';
        pbCategories.forEach(c => {
            const sel = (init && parseInt(init.category_id) === c.id) ? 'selected' : '';
            catOptions += `<option value="${c.id}" ${sel}>${escPb(c.name)}</option>`;
        });

        const gstVal = init ? init.gst_rate : 18;
        const pos = document.getElementById('pb-pos')?.value || '27';
        const isIgstDefault = (pos !== '27');

        tr.innerHTML = `
            <td>
                <select name="items[${pbRowIdx}][category_id]" class="form-control item-category">${catOptions}</select>
            </td>
            <td>
                <input type="hidden" name="items[${pbRowIdx}][product_id]" value="0">
                <input type="text" name="items[${pbRowIdx}][item_name]" class="form-control item-name" value="${escPb(init ? init.item_name : '')}" placeholder="Enter product / item name..." required>
            </td>
            <td>
                <input type="text" name="items[${pbRowIdx}][hsn_sac]" class="form-control item-hsn" value="${escPb(init ? init.hsn_sac : '')}" placeholder="HSN/SAC">
            </td>
            <td>
                <input type="number" name="items[${pbRowIdx}][quantity]" class="form-control item-qty" value="${init ? (parseInt(init.quantity, 10) || 1) : 1}" min="1" step="1" inputmode="numeric" style="text-align: right;" oninput="this.value = this.value.replace(/[^0-9]/g, ''); window.recalculateBillTotals();">
            </td>
            <td>
                <input type="number" name="items[${pbRowIdx}][rate]" class="form-control item-rate" value="${init ? Number(init.rate).toFixed(2) : '0.00'}" min="0" step="0.01" style="text-align: right;" oninput="window.recalculateBillTotals()">
            </td>
            <td>
                <input type="hidden" name="items[${pbRowIdx}][tax_type]" class="item-tax-type" value="${isIgstDefault ? 'igst' : 'cgst_sgst'}">
                <select name="items[${pbRowIdx}][gst_rate]" class="form-control item-gst" onchange="window.onBillGstChange(this)">
                    <option value="18" data-tax-type="cgst_sgst" ${!isIgstDefault && gstVal == 18 ? 'selected' : ''}>18% (Standard)</option>
                    <option value="12" data-tax-type="cgst_sgst" ${!isIgstDefault && gstVal == 12 ? 'selected' : ''}>12% (CGST+SGST)</option>
                    <option value="5" data-tax-type="cgst_sgst" ${!isIgstDefault && gstVal == 5 ? 'selected' : ''}>5% (CGST+SGST)</option>
                    <option value="28" data-tax-type="cgst_sgst" ${!isIgstDefault && gstVal == 28 ? 'selected' : ''}>28% (CGST+SGST)</option>
                    <option value="0" data-tax-type="cgst_sgst" ${gstVal == 0 ? 'selected' : ''}>0% (Exempt)</option>
                    <option value="18" data-tax-type="igst" ${isIgstDefault && gstVal == 18 ? 'selected' : ''}>18% (IGST)</option>
                    <option value="12" data-tax-type="igst" ${isIgstDefault && gstVal == 12 ? 'selected' : ''}>12% (IGST)</option>
                    <option value="5" data-tax-type="igst" ${isIgstDefault && gstVal == 5 ? 'selected' : ''}>5% (IGST)</option>
                    <option value="28" data-tax-type="igst" ${isIgstDefault && gstVal == 28 ? 'selected' : ''}>28% (IGST)</option>
                </select>
            </td>
            <td style="text-align: right;">
                <strong class="item-line-total" style="font-size: 0.9rem;">₹0.00</strong>
            </td>
            <td style="text-align: center;">
                <button type="button" class="btn btn-sm" onclick="this.closest('tr').remove(); window.recalculateBillTotals();" style="color: var(--danger); background: none; border: none; font-size: 1.1rem; cursor: pointer;">&times;</button>
            </td>
        `;
        pbRowIdx++;
        tbody.appendChild(tr);
        window.recalculateBillTotals();
    };

    window.onBillGstChange = function(sel) {
        const opt = sel.options[sel.selectedIndex];
        sel.closest('tr').querySelector('.item-tax-type').value = opt?.dataset?.taxType || 'cgst_sgst';
        window.recalculateBillTotals();
    };

    window.recalculateBillTotals = function() {
        const rows = document.querySelectorAll('.bill-item-row');
        const pos = document.getElementById('pb-pos')?.value || '27';
        const isIntra = (pos === '27');

        let subtotal = 0, cgst = 0, sgst = 0, igst = 0, count = 0;
        rows.forEach(tr => {
            count++;
            const qty = Math.max(0, parseInt(tr.querySelector('.item-qty').value || '0', 10));
            const rate = Math.max(0, parseFloat(tr.querySelector('.item-rate').value || '0'));
            const gst = Math.max(0, parseFloat(tr.querySelector('.item-gst').value || '0'));
            const taxType = tr.querySelector('.item-tax-type')?.value || (isIntra ? 'cgst_sgst' : 'igst');

            const lineSub = qty * rate;
            const lineTax = lineSub * (gst / 100);
            const lineTotal = lineSub + lineTax;

            subtotal += lineSub;
            if (taxType === 'igst' || !isIntra) {
                igst += lineTax;
            } else {
                cgst += lineTax / 2;
                sgst += lineTax / 2;
            }
            tr.querySelector('.item-line-total').textContent = '₹' + lineTotal.toFixed(2);
        });

        const rawGrand = subtotal + cgst + sgst + igst;
        const grand = Math.round(rawGrand);
        const roundOff = grand - rawGrand;

        document.getElementById('pb-summary-items').textContent = count + ' Item(s)';
        document.getElementById('pb-summary-subtotal').textContent = '₹' + subtotal.toFixed(2);
        document.getElementById('pb-summary-cgst').textContent = '₹' + cgst.toFixed(2);
        document.getElementById('pb-summary-sgst').textContent = '₹' + sgst.toFixed(2);
        document.getElementById('pb-summary-igst').textContent = '₹' + igst.toFixed(2);
        document.getElementById('pb-summary-round').textContent = (roundOff >= 0 ? '+' : '-') + '₹' + Math.abs(roundOff).toFixed(2);
        document.getElementById('pb-summary-grand').textContent = '₹' + grand.toFixed(2);

        document.getElementById('pb-cgst-row').style.display = (cgst > 0 || sgst > 0 || (isIntra && igst === 0)) ? 'flex' : 'none';
        document.getElementById('pb-sgst-row').style.display = (cgst > 0 || sgst > 0 || (isIntra && igst === 0)) ? 'flex' : 'none';
        document.getElementById('pb-igst-row').style.display = (igst > 0 || (!isIntra && cgst === 0)) ? 'flex' : 'none';
    };

    window.submitBillForm = async function(e) {
        e.preventDefault();
        const form = document.getElementById('bill-create-form');
        const btn = document.getElementById('pb-submit-btn');
        btn.disabled = true;
        btn.textContent = 'Recording Bill...';

        try {
            const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const resp = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': metaToken
                },
                body: new FormData(form)
            });
            const result = await resp.json();
            if (resp.ok && result.success) {
                if (window.WTSBill && window.WTSBill.Toast) {
                    window.WTSBill.Toast.show(result.message || 'Purchase bill recorded!', 'success');
                }
                setTimeout(() => window.location.href = (window.WTS_BASE_URL || '') + '/purchases/bills', 350);
            } else {
                alert(result.message || 'Failed to record purchase bill.');
                btn.disabled = false;
                btn.textContent = 'Save & Record Purchase Bill →';
            }
        } catch (err) {
            form.submit();
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        const firstCat = pbCategories[0] || null;
        window.addBillLineItem(firstCat ? { category_id: firstCat.id, quantity: 1, rate: 0, hsn_sac: '', gst_rate: 18 } : null);
    });
</script>
