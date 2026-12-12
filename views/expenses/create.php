<?php
/**
 * BillPro — Record Expense Voucher View (Tax Invoice Style)
 *
 * @var array $categories
 */
$errorMsg = \WTSBill\Core\Session::getFlash('error');
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 1.5rem; font-weight: 700;">Record Expense Voucher</h1>
        <p class="page-subtitle" style="margin: 0.25rem 0 0 0; color: var(--text-muted); font-size: 0.875rem;">
            Record operational expenditure, multi-line expense items, GST/ITC tax breakdown, and payment mode
        </p>
    </div>
    <div>
        <a href="<?= app_url('/expenses') ?>" class="btn btn-secondary">&larr; Back to Expenses</a>
    </div>
</div>

<div class="card" style="max-width: 1000px; margin: 0 auto 2rem auto;">
    <div class="card-header">
        <h3 class="card-title">New Expense Voucher Form</h3>
    </div>
    <div class="card-body">
        <?php if (!empty($errorMsg)): ?>
            <div class="alert alert-danger" style="margin-bottom: 1.5rem; padding: 0.75rem 1rem; border-radius: var(--radius); background: rgba(239, 68, 68, 0.15); border: 1px solid var(--danger); color: #fca5a5;">
                <?= e($errorMsg) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= app_url('/expenses/create') ?>" id="expense-create-form" onsubmit="window.submitExpenseCreateForm(event)">
            <input type="hidden" name="_token" value="<?= e(\WTSBill\Core\Session::getCsrfToken()) ?>">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
                <div class="form-group">
                    <label for="exp-payee-input">Payee / Beneficiary <span style="color: var(--danger);">*</span></label>
                    <input type="text" id="exp-payee-input" name="payee" class="form-control" placeholder="e.g. Tata Power Ltd / Vendor" required autofocus>
                </div>

                <div class="form-group">
                    <label for="exp-cat-input">Primary Expense Category <span style="color: var(--danger);">*</span></label>
                    <select id="exp-cat-input" name="category" class="form-control" required>
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categories ?? [] as $cat):
                            $catName = trim((string)($cat['name'] ?? ''));
                            if ($catName === '') continue;
                        ?>
                            <option value="<?= e($catName) ?>"><?= e($catName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="exp-date-input">Expense Date <span style="color: var(--danger);">*</span></label>
                    <input type="date" id="exp-date-input" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="form-group">
                    <label for="exp-mode-input">Payment Mode <span style="color: var(--danger);">*</span></label>
                    <select id="exp-mode-input" name="payment_mode" class="form-control" required>
                        <option value="Bank Transfer" selected>Bank Transfer</option>
                        <option value="Cash">Cash</option>
                        <option value="UPI">UPI</option>
                        <option value="Cheque">Cheque</option>
                        <option value="Card">Card</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="exp-ref-input">Reference / UTR # (Optional)</label>
                    <input type="text" id="exp-ref-input" name="reference_no" class="form-control" placeholder="e.g. UTR / Bill #">
                </div>

                <div class="form-group">
                    <label for="exp-gstin-input">Vendor GSTIN (Optional)</label>
                    <input type="text" id="exp-gstin-input" name="gstin" class="form-control" maxlength="15" placeholder="e.g. 27AABCU9603R1ZM">
                </div>
            </div>

            <!-- Line Items Table -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.65rem;">
                <h4 style="font-size: 0.95rem; font-weight: 600; margin: 0; color: var(--text-primary);">Expense Line Items</h4>
                <button type="button" id="btn-add-exp-item" class="btn btn-sm btn-secondary" onclick="window.addExpLineItem()" style="display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.82rem; padding: 0.35rem 0.85rem; border: 1px dashed var(--primary); background: var(--primary-soft); color: var(--primary); font-weight: 600;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>+ Add Item</span>
                </button>
            </div>

            <style>
                #exp-items-table th, #exp-items-table td {
                    padding: 0.5rem 0.4rem;
                    vertical-align: middle;
                }
                #exp-items-table .form-control {
                    padding: 0.4rem 0.55rem;
                    font-size: 0.85rem;
                }
            </style>

            <div class="table-container" style="margin-bottom: 1.5rem; overflow-x: auto;">
                <table class="table" id="exp-items-table" style="min-width: 760px; width: 100%;">
                    <thead>
                        <tr>
                            <th style="width: 170px;">Category</th>
                            <th style="min-width: 200px;">Expense Particular / Item</th>
                            <th style="width: 100px;">HSN/SAC</th>
                            <th style="width: 75px; text-align: right;">Qty</th>
                            <th style="width: 110px; text-align: right;">Rate (₹)</th>
                            <th style="width: 150px;">GST Rate</th>
                            <th style="width: 115px; text-align: right;">Amount (₹)</th>
                            <th style="width: 38px;"></th>
                        </tr>
                    </thead>
                    <tbody id="exp-items-tbody">
                    </tbody>
                </table>
                <div style="margin-top: 0.65rem;">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="window.addExpLineItem()" style="font-size: 0.8rem; padding: 0.35rem 0.75rem;">+ Add Another Line Item</button>
                </div>
            </div>

            <!-- Summary Box -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem; align-items: start; margin-bottom: 1.5rem;">
                <div>
                    <div class="form-group">
                        <label for="exp-desc-input">Narration / Description</label>
                        <textarea id="exp-desc-input" name="description" class="form-control" rows="4" placeholder="Purpose of expenditure, bill reference, approval remarks..."></textarea>
                    </div>
                </div>
                <div style="background: var(--bg-hover); border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.15rem;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.45rem; font-size: 0.88rem;">
                        <span style="color: var(--text-muted);">Total Items:</span>
                        <strong id="exp-summary-items">0 Item(s)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.45rem; font-size: 0.88rem;">
                        <span style="color: var(--text-muted);">Taxable Subtotal:</span>
                        <strong id="exp-summary-subtotal">₹0.00</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.45rem; font-size: 0.85rem;">
                        <span style="color: var(--text-muted);">Total GST:</span>
                        <span id="exp-summary-tax">₹0.00</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 0.65rem; font-size: 1.05rem;">
                        <strong>Total Expense:</strong>
                        <strong id="exp-summary-grand" style="color: var(--primary);">₹0.00</strong>
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                <a href="<?= app_url('/expenses') ?>" class="btn btn-secondary">Cancel</a>
                <button type="submit" id="exp-submit-btn" class="btn btn-primary" style="padding: 0.65rem 1.5rem; font-size: 0.95rem;">Save &amp; Record Expense &rarr;</button>
            </div>
        </form>
    </div>
</div>

<script>
    const expCategories = <?= json_encode(array_map(fn($c) => ['id' => (int)$c['id'], 'name' => (string)$c['name']], $categories ?? [])) ?>;
    let expRowIdx = 0;

    function escExp(s) {
        const d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    }

    window.addExpLineItem = function(init = null) {
        const tbody = document.getElementById('exp-items-tbody');
        const tr = document.createElement('tr');
        tr.className = 'exp-item-row';

        let catOptions = '<option value="">-- Select Category --</option>';
        expCategories.forEach(c => {
            const sel = (init && init.category === c.name) ? 'selected' : '';
            catOptions += `<option value="${escExp(c.name)}" ${sel}>${escExp(c.name)}</option>`;
        });

        const gstVal = init ? init.gst_rate : 0;

        tr.innerHTML = `
            <td>
                <select name="items[${expRowIdx}][category]" class="form-control item-category">${catOptions}</select>
            </td>
            <td>
                <input type="text" name="items[${expRowIdx}][item_name]" class="form-control item-name" value="${escExp(init ? init.item_name : '')}" placeholder="Enter expense particular..." required>
            </td>
            <td>
                <input type="text" name="items[${expRowIdx}][hsn_sac]" class="form-control item-hsn" value="${escExp(init ? init.hsn_sac : '')}" placeholder="SAC/HSN">
            </td>
            <td>
                <input type="number" name="items[${expRowIdx}][quantity]" class="form-control item-qty" value="${init ? (parseInt(init.quantity, 10) || 1) : 1}" min="1" step="1" inputmode="numeric" style="text-align: right;" oninput="this.value = this.value.replace(/[^0-9]/g, ''); window.recalculateExpTotals();">
            </td>
            <td>
                <input type="number" name="items[${expRowIdx}][rate]" class="form-control item-rate" value="${init ? Number(init.rate).toFixed(2) : '0.00'}" min="0" step="0.01" style="text-align: right;" oninput="window.recalculateExpTotals()">
            </td>
            <td>
                <select name="items[${expRowIdx}][gst_rate]" class="form-control item-gst" onchange="window.recalculateExpTotals()">
                    <option value="0" ${gstVal == 0 ? 'selected' : ''}>0% (No GST / Exempt)</option>
                    <option value="5" ${gstVal == 5 ? 'selected' : ''}>5% GST</option>
                    <option value="12" ${gstVal == 12 ? 'selected' : ''}>12% GST</option>
                    <option value="18" ${gstVal == 18 ? 'selected' : ''}>18% GST</option>
                    <option value="28" ${gstVal == 28 ? 'selected' : ''}>28% GST</option>
                </select>
            </td>
            <td style="text-align: right;">
                <strong class="item-line-total" style="font-size: 0.9rem;">₹0.00</strong>
            </td>
            <td style="text-align: center;">
                <button type="button" class="btn btn-sm" onclick="this.closest('tr').remove(); window.recalculateExpTotals();" style="color: var(--danger); background: none; border: none; font-size: 1.1rem; cursor: pointer;">&times;</button>
            </td>
        `;
        expRowIdx++;
        tbody.appendChild(tr);
        window.recalculateExpTotals();
    };

    window.recalculateExpTotals = function() {
        const rows = document.querySelectorAll('.exp-item-row');
        let subtotal = 0, tax = 0, count = 0;
        rows.forEach(tr => {
            count++;
            const qty = Math.max(0, parseInt(tr.querySelector('.item-qty').value || '0', 10));
            const rate = Math.max(0, parseFloat(tr.querySelector('.item-rate').value || '0'));
            const gst = Math.max(0, parseFloat(tr.querySelector('.item-gst').value || '0'));

            const lineSub = qty * rate;
            const lineTax = lineSub * (gst / 100);
            const lineTotal = lineSub + lineTax;

            subtotal += lineSub;
            tax += lineTax;
            tr.querySelector('.item-line-total').textContent = '₹' + lineTotal.toFixed(2);
        });

        const grand = subtotal + tax;
        document.getElementById('exp-summary-items').textContent = count + ' Item(s)';
        document.getElementById('exp-summary-subtotal').textContent = '₹' + subtotal.toFixed(2);
        document.getElementById('exp-summary-tax').textContent = '₹' + tax.toFixed(2);
        document.getElementById('exp-summary-grand').textContent = '₹' + grand.toFixed(2);
    };

    window.submitExpenseCreateForm = async function(e) {
        e.preventDefault();
        const form = document.getElementById('expense-create-form');
        const btn = document.getElementById('exp-submit-btn');
        btn.disabled = true;
        btn.textContent = 'Recording Expense...';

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
                    window.WTSBill.Toast.show(result.message || 'Expense voucher recorded!', 'success');
                }
                setTimeout(() => window.location.href = (window.WTS_BASE_URL || '') + '/expenses', 350);
            } else {
                alert(result.message || 'Failed to record expense voucher.');
                btn.disabled = false;
                btn.textContent = 'Save & Record Expense →';
            }
        } catch (err) {
            form.submit();
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        const firstCat = expCategories[0] ? expCategories[0].name : '';
        window.addExpLineItem({ category: firstCat, quantity: 1, rate: 0, hsn_sac: '', gst_rate: 0 });
    });
</script>
