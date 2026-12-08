<?php
$title = $title ?? 'Create Credit Note';
$invoices = $invoices ?? [];
$preselectedInvoiceId = (int)($preselectedInvoiceId ?? 0);
$canApprove = $canApprove ?? true;
$basePath = function_exists('app_base_path') ? app_base_path() : '';
?>

<div class="content-wrapper" style="padding: 1.5rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <div style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.8rem; color: #0B2A3D; margin-bottom: 0.25rem;">
                <a href="<?= app_url('/sales/credit-notes') ?>" style="color: #104E6F; text-decoration: none;">Credit Notes</a>
                <span>/</span>
                <span style="color: #1E293B; font-weight: 600;">Create</span>
            </div>
            <h1 style="font-size: 1.5rem; font-weight: 700; color: #1E293B; margin: 0;">Create Credit Note (Sales Return / Adjustment)</h1>
            <p style="font-size: 0.85rem; color: #0B2A3D; margin: 0.25rem 0 0 0;">Link to original Sales Invoice, return stock or apply post-invoice discount/price adjustment, and adjust receivables or issue refund.</p>
        </div>
        <div>
            <a href="<?= app_url('/sales/credit-notes') ?>" class="btn btn-secondary" style="background: #E6F8FF; border: 1.5px solid #A9E4F7; color: #0B2A3D; padding: 0.55rem 1rem; border-radius: 8px; font-weight: 600; text-decoration: none; font-size: 0.85rem;">
                &larr; Back to Credit Notes
            </a>
        </div>
    </div>

    <div class="card" style="background: #FFFFFF; border: 1.5px solid #A9E4F7; border-radius: 12px; padding: 1.5rem; width: 100%; box-sizing: border-box;">
        <form method="POST" action="<?= app_url('/sales/credit-notes') ?>" id="creditNoteForm">
            <input type="hidden" name="_csrf_token" value="<?= \WTSBill\Core\Session::csrfToken() ?>">
            <input type="hidden" name="status" id="cn_status_input" value="<?= $canApprove ? 'ISSUED' : 'DRAFT' ?>">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Original Sales Invoice *</label>
                    <select name="invoice_id" id="invoice_id_select" required style="width: 100%; padding: 0.55rem 0.75rem; border: 1.5px solid #A9E4F7; border-radius: 6px; font-size: 0.85rem; background: #FFFFFF; color: #1E293B;">
                        <option value="">-- Select Sales Invoice --</option>
                        <?php foreach ($invoices as $inv): ?>
                            <?php $rem = max(0, (float)$inv['grand_total'] - (float)$inv['already_credited']); ?>
                            <option value="<?= (int)$inv['id'] ?>" <?= $preselectedInvoiceId === (int)$inv['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($inv['invoice_number']) ?> — <?= htmlspecialchars($inv['customer_name'] ?? 'Customer') ?> (₹<?= number_format((float)$inv['grand_total'], 2) ?>, Limit: ₹<?= number_format($rem, 2) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Credit Note Number</label>
                    <input type="text" name="credit_note_number" value="CN-<?= date('Y') ?>-<?= str_pad((string)rand(100, 9999), 4, '0', STR_PAD_LEFT) ?>" style="width: 100%; padding: 0.55rem 0.75rem; border: 1.5px solid #A9E4F7; border-radius: 6px; font-size: 0.85rem; background: #E6F8FF; color: #1E293B; font-weight: 600;">
                </div>

                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Credit Note Date *</label>
                    <input type="date" name="credit_note_date" required value="<?= date('Y-m-d') ?>" style="width: 100%; padding: 0.55rem 0.75rem; border: 1.5px solid #A9E4F7; border-radius: 6px; font-size: 0.85rem; background: #FFFFFF; color: #1E293B;">
                </div>

                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Note Type *</label>
                    <select name="note_type" id="note_type_select" style="width: 100%; padding: 0.55rem 0.75rem; border: 1.5px solid #A9E4F7; border-radius: 6px; font-size: 0.85rem; background: #FFFFFF; color: #1E293B;">
                        <option value="RETURN">Product Return (Full / Partial + Stock)</option>
                        <option value="DISCOUNT">Post-Invoice Discount</option>
                        <option value="PRICE_ADJUSTMENT">Price / Rate Correction</option>
                    </select>
                </div>
            </div>

            <!-- Invoice Summary Banner -->
            <div id="invoiceMetaBanner" style="display: none; background: #E6F8FF; border: 1px solid #A9E4F7; border-radius: 8px; padding: 0.9rem 1rem; margin-bottom: 1.25rem; font-size: 0.82rem; color: #1E293B;">
                <div style="display: flex; flex-wrap: wrap; gap: 1.5rem; justify-content: space-between;">
                    <div><strong>Customer:</strong> <span id="meta_customer">-</span></div>
                    <div><strong>Tax Mode:</strong> <span id="meta_tax_mode">-</span></div>
                    <div><strong>Invoice Total:</strong> ₹<span id="meta_grand_total">0.00</span></div>
                    <div><strong>Paid:</strong> ₹<span id="meta_paid">0.00</span></div>
                    <div><strong>Open Due:</strong> ₹<span id="meta_due">0.00</span></div>
                    <div style="color: #B91C1C;"><strong>Max Permitted Credit:</strong> ₹<span id="meta_limit">0.00</span></div>
                </div>
            </div>

            <!-- Line Items Section (for Returns / Itemized Adjustments) -->
            <div id="itemsSection" style="margin-bottom: 1.25rem;">
                <h3 style="font-size: 0.95rem; font-weight: 700; color: #1E293B; margin: 0 0 0.6rem 0;">Invoice Line Items (Enter Return Quantities)</h3>
                <div style="overflow-x: auto; border: 1px solid #CBD5E1; border-radius: 8px;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem;">
                        <thead>
                            <tr style="background: #E6F8FF; border-bottom: 1px solid #CBD5E1;">
                                <th style="padding: 0.6rem; text-align: left;">Item</th>
                                <th style="padding: 0.6rem; text-align: right;">Orig Qty</th>
                                <th style="padding: 0.6rem; text-align: right;">Avail Qty</th>
                                <th style="padding: 0.6rem; text-align: right;">Return Qty</th>
                                <th style="padding: 0.6rem; text-align: right;">Unit Price</th>
                                <th style="padding: 0.6rem; text-align: center;">Return Condition</th>
                                <th style="padding: 0.6rem; text-align: right;">GST %</th>
                                <th style="padding: 0.6rem; text-align: right;">Line Total</th>
                            </tr>
                        </thead>
                        <tbody id="cnItemsBody">
                            <tr><td colspan="8" style="padding: 1rem; text-align: center; color: #64748B;">Select an original Sales Invoice above to load items.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Flat Adjustment Section (for Post-Invoice Discount / Price Adj) -->
            <div id="flatAdjSection" style="display: none; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.25rem; background: #E6F8FF; padding: 1rem; border-radius: 8px; border: 1px solid #A9E4F7;">
                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Adjustment Taxable Value (₹) *</label>
                    <input type="number" step="0.01" min="0" name="taxable_amount" id="flat_taxable" value="0.00" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px;">
                </div>
                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">GST Rate (%)</label>
                    <select name="gst_rate" id="flat_gst_rate" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px;">
                        <option value="0">0%</option>
                        <option value="5">5%</option>
                        <option value="12">12%</option>
                        <option value="18" selected>18%</option>
                        <option value="28">28%</option>
                    </select>
                </div>
            </div>

            <!-- Settlement & Refund Treatment -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.25rem; background: #F8FAFC; padding: 1rem; border-radius: 8px; border: 1px solid #CBD5E1;">
                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Settlement / Credit Treatment *</label>
                    <select name="settlement_type" id="settlement_type_select" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px; font-size: 0.84rem;">
                        <option value="RECEIVABLE_ADJUSTMENT">Adjust Customer Receivables (Open Due)</option>
                        <option value="CUSTOMER_CREDIT">Keep Excess as Customer Credit Note Balance</option>
                        <option value="REFUND">Issue Cash / Bank Refund for Excess / Paid</option>
                    </select>
                </div>
                <div id="refundModeWrap" style="display: none;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Refund Mode</label>
                    <select name="refund_mode" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px; font-size: 0.84rem;">
                        <option value="BANK_TRANSFER">Bank Transfer / NEFT / IMPS</option>
                        <option value="UPI">UPI</option>
                        <option value="CASH">Cash</option>
                        <option value="CHEQUE">Cheque</option>
                    </select>
                </div>
                <div id="refundRefWrap" style="display: none;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Refund Reference / UTR</label>
                    <input type="text" name="refund_reference" placeholder="UTR / Cheque #" style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px; font-size: 0.84rem;">
                </div>
                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Reason *</label>
                    <select name="reason" required style="width: 100%; padding: 0.5rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px; font-size: 0.84rem;">
                        <option value="Goods Return / Defective Material">Goods Return / Defective Material</option>
                        <option value="Post-Sale Discount / Volume Rebate">Post-Sale Discount / Volume Rebate</option>
                        <option value="Correction in Invoice / Pricing Error">Correction in Invoice / Pricing Error</option>
                        <option value="Order Cancellation / Partial Refund">Order Cancellation / Partial Refund</option>
                    </select>
                </div>
            </div>

            <div style="margin-bottom: 1.25rem;">
                <label style="display: block; font-size: 0.82rem; font-weight: 600; color: #1E293B; margin-bottom: 0.35rem;">Notes / Justification</label>
                <textarea name="notes" rows="2" placeholder="Additional remarks..." style="width: 100%; padding: 0.55rem 0.75rem; border: 1px solid #A9E4F7; border-radius: 6px; font-size: 0.85rem;"></textarea>
            </div>

            <!-- Totals Summary -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0.75rem; margin-bottom: 1.5rem; background: #E6F8FF; padding: 1rem; border-radius: 8px; border: 1px solid #A9E4F7;">
                <div><div style="font-size: 0.72rem; color: #0B2A3D;">Taxable Value</div><div style="font-weight: 700; font-size: 1rem;">₹<span id="sum_taxable">0.00</span></div></div>
                <div><div style="font-size: 0.72rem; color: #0B2A3D;">CGST</div><div style="font-weight: 700; font-size: 1rem;">₹<span id="sum_cgst">0.00</span></div></div>
                <div><div style="font-size: 0.72rem; color: #0B2A3D;">SGST</div><div style="font-weight: 700; font-size: 1rem;">₹<span id="sum_sgst">0.00</span></div></div>
                <div><div style="font-size: 0.72rem; color: #0B2A3D;">IGST</div><div style="font-weight: 700; font-size: 1rem;">₹<span id="sum_igst">0.00</span></div></div>
                <div><div style="font-size: 0.72rem; color: #104E6F; font-weight: 700;">Total Credit Value</div><div style="font-weight: 800; font-size: 1.15rem; color: #104E6F;">₹<span id="sum_total">0.00</span></div></div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                <a href="<?= app_url('/sales/credit-notes') ?>" class="btn btn-secondary" style="padding: 0.6rem 1.25rem; border-radius: 6px; background: #FFFFFF; border: 1px solid #A9E4F7; color: #0B2A3D; text-decoration: none; font-size: 0.85rem;">Cancel</a>
                <button type="submit" onclick="document.getElementById('cn_status_input').value='DRAFT'" style="padding: 0.6rem 1.25rem; border-radius: 6px; background: #E6F8FF; border: 1.5px solid #104E6F; color: #104E6F; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Save as Draft</button>
                <?php if ($canApprove): ?>
                <button type="submit" onclick="document.getElementById('cn_status_input').value='ISSUED'" style="padding: 0.6rem 1.75rem; border-radius: 6px; background: #104E6F; color: #FFFFFF; border: none; font-weight: 600; font-size: 0.85rem; cursor: pointer;">Issue & Post Credit Note &rarr;</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<script>
const APP_BASE = <?= json_encode($basePath) ?>;
let currentInvoice = null;

document.getElementById('settlement_type_select').addEventListener('change', function() {
    const isRefund = this.value === 'REFUND';
    document.getElementById('refundModeWrap').style.display = isRefund ? 'block' : 'none';
    document.getElementById('refundRefWrap').style.display = isRefund ? 'block' : 'none';
});

document.getElementById('note_type_select').addEventListener('change', function() {
    const isReturn = this.value === 'RETURN';
    document.getElementById('itemsSection').style.display = isReturn ? 'block' : 'none';
    document.getElementById('flatAdjSection').style.display = isReturn ? 'none' : 'grid';
    recalcSummary();
});

document.getElementById('flat_taxable').addEventListener('input', recalcSummary);
document.getElementById('flat_gst_rate').addEventListener('change', recalcSummary);

document.getElementById('invoice_id_select').addEventListener('change', function() {
    const id = this.value;
    if (!id) {
        currentInvoice = null;
        document.getElementById('invoiceMetaBanner').style.display = 'none';
        document.getElementById('cnItemsBody').innerHTML = '<tr><td colspan="8" style="padding:1rem;text-align:center;color:#64748B;">Select an original Sales Invoice above to load items.</td></tr>';
        recalcSummary();
        return;
    }
    fetch(APP_BASE + '/api/sales/invoices/' + id + '/credit-note-items')
        .then(r => r.json())
        .then(res => {
            if (!res.success || !res.data) return;
            currentInvoice = res.data;
            document.getElementById('invoiceMetaBanner').style.display = 'block';
            document.getElementById('meta_customer').textContent = currentInvoice.customer_name || '-';
            document.getElementById('meta_tax_mode').textContent = currentInvoice.is_igst ? 'Inter-State (IGST)' : 'Intra-State (CGST + SGST)';
            document.getElementById('meta_grand_total').textContent = Number(currentInvoice.grand_total).toFixed(2);
            document.getElementById('meta_paid').textContent = Number(currentInvoice.amount_paid).toFixed(2);
            document.getElementById('meta_due').textContent = Number(currentInvoice.amount_due).toFixed(2);
            document.getElementById('meta_limit').textContent = Number(currentInvoice.remaining_credit_limit).toFixed(2);

            const tbody = document.getElementById('cnItemsBody');
            if (!currentInvoice.items || !currentInvoice.items.length) {
                tbody.innerHTML = '<tr><td colspan="8" style="padding:1rem;text-align:center;">No line items found on invoice.</td></tr>';
                return;
            }
            tbody.innerHTML = currentInvoice.items.map((item, idx) => `
                <tr style="border-bottom: 1px solid #E2E8F0;">
                    <td style="padding: 0.55rem;">
                        <div style="font-weight: 600;">${escapeHtml(item.item_name)}</div>
                        <input type="hidden" name="items[${idx}][invoice_item_id]" value="${item.id}">
                        <input type="hidden" name="items[${idx}][gst_rate]" value="${item.gst_rate}">
                    </td>
                    <td style="padding: 0.55rem; text-align: right;">${Number(item.quantity).toFixed(3)}</td>
                    <td style="padding: 0.55rem; text-align: right; font-weight: 600; color: #104E6F;">${Number(item.remaining_qty).toFixed(3)}</td>
                    <td style="padding: 0.55rem; text-align: right;">
                        <input type="number" step="0.001" min="0" max="${item.remaining_qty}" value="${item.remaining_qty}"
                               name="items[${idx}][quantity]" class="cn-qty-input"
                               data-idx="${idx}" data-price="${item.unit_price}" data-disc="${item.discount_rate || 0}" data-gst="${item.gst_rate}"
                               style="width: 85px; padding: 0.35rem; border: 1px solid #A9E4F7; border-radius: 4px; text-align: right;">
                    </td>
                    <td style="padding: 0.55rem; text-align: right;">
                        <input type="number" step="0.01" min="0" max="${item.unit_price}" value="${Number(item.unit_price).toFixed(2)}"
                               name="items[${idx}][unit_price]" class="cn-price-input" data-idx="${idx}"
                               style="width: 90px; padding: 0.35rem; border: 1px solid #CBD5E1; border-radius: 4px; text-align: right;">
                    </td>
                    <td style="padding: 0.55rem; text-align: center;">
                        <select name="items[${idx}][return_condition]" style="padding: 0.35rem; border: 1px solid #CBD5E1; border-radius: 4px; font-size: 0.8rem;">
                            <option value="RESALEABLE">Resaleable (Restock)</option>
                            <option value="DAMAGED">Damaged (No Restock)</option>
                        </select>
                    </td>
                    <td style="padding: 0.55rem; text-align: right;">${Number(item.gst_rate).toFixed(0)}%</td>
                    <td style="padding: 0.55rem; text-align: right; font-weight: 700;" id="cn_line_total_${idx}">₹0.00</td>
                </tr>
            `).join('');

            document.querySelectorAll('.cn-qty-input, .cn-price-input').forEach(el => {
                el.addEventListener('input', recalcSummary);
            });
            recalcSummary();
        });
});

function recalcSummary() {
    const noteType = document.getElementById('note_type_select').value;
    const isIgst = currentInvoice ? !!Number(currentInvoice.is_igst) : false;
    let taxable = 0, cgst = 0, sgst = 0, igst = 0;

    if (noteType === 'RETURN') {
        document.querySelectorAll('.cn-qty-input').forEach(inp => {
            const idx = inp.dataset.idx;
            const qty = Math.max(0, Math.min(Number(inp.max || 999999), Number(inp.value || 0)));
            const priceInp = document.querySelector(`.cn-price-input[data-idx="${idx}"]`);
            const price = Math.max(0, Number(priceInp ? priceInp.value : inp.dataset.price));
            const discRate = Number(inp.dataset.disc || 0);
            const gstRate = Number(inp.dataset.gst || 18);
            const gross = qty * price;
            const lineTaxable = gross - (gross * discRate / 100);
            const lineTax = lineTaxable * gstRate / 100;
            taxable += lineTaxable;
            if (isIgst) {
                igst += lineTax;
            } else {
                const half = Math.round((lineTax / 2) * 100) / 100;
                cgst += half;
                sgst += (lineTax - half);
            }
            const cell = document.getElementById('cn_line_total_' + idx);
            if (cell) cell.textContent = '₹' + (lineTaxable + lineTax).toFixed(2);
        });
    } else {
        taxable = Math.max(0, Number(document.getElementById('flat_taxable').value || 0));
        const gstRate = Number(document.getElementById('flat_gst_rate').value || 18);
        const tax = taxable * gstRate / 100;
        if (isIgst) {
            igst = tax;
        } else {
            cgst = Math.round((tax / 2) * 100) / 100;
            sgst = tax - cgst;
        }
    }

    document.getElementById('sum_taxable').textContent = taxable.toFixed(2);
    document.getElementById('sum_cgst').textContent = cgst.toFixed(2);
    document.getElementById('sum_sgst').textContent = sgst.toFixed(2);
    document.getElementById('sum_igst').textContent = igst.toFixed(2);
    document.getElementById('sum_total').textContent = (taxable + cgst + sgst + igst).toFixed(2);
}

function escapeHtml(str) {
    return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
}

if (document.getElementById('invoice_id_select').value) {
    document.getElementById('invoice_id_select').dispatchEvent(new Event('change'));
}
</script>
