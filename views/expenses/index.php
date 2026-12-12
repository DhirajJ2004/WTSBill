<?php
/**
 * BillPro — Direct & Indirect Expenses View & Recording Workflow
 *
 * @var array $expenses
 */
$currentMode = $activeMode ?? 'ALL';
$searchVal = $search ?? '';
$catVal = $selectedCategory ?? '';
$branchVal = $selectedBranch ?? 'ALL';
$fromVal = $fromDate ?? '';
$toVal = $toDate ?? '';
$minVal = $minAmount ?? '';
$maxVal = $maxAmount ?? '';
$counts = $modeCounts ?? ['total' => count($expenses ?? []), 'cash' => 0, 'bank_transfer' => 0, 'upi' => 0, 'cheque' => 0, 'card' => 0];

$buildExpQuery = function(array $overrides = []) use ($currentMode, $searchVal, $catVal, $branchVal, $fromVal, $toVal, $minVal, $maxVal) {
    $params = [
        'payment_mode' => $overrides['payment_mode'] ?? $currentMode,
        'search'       => $overrides['search'] ?? $searchVal,
        'category'     => $overrides['category'] ?? $catVal,
        'branch_id'    => $overrides['branch_id'] ?? $branchVal,
        'from_date'    => $overrides['from_date'] ?? $fromVal,
        'to_date'      => $overrides['to_date'] ?? $toVal,
        'min_amount'   => $overrides['min_amount'] ?? $minVal,
        'max_amount'   => $overrides['max_amount'] ?? $maxVal,
    ];
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '' && !($k === 'payment_mode' && $v === 'ALL')) {
            $clean[$k] = $v;
        }
    }
    return app_url('/expenses') . (!empty($clean) ? '?' . http_build_query($clean) : '');
};
?>
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 1.5rem; font-weight: 700;">Direct &amp; Indirect Expenses</h1>
        <p class="page-subtitle" style="margin: 0.25rem 0 0 0; color: var(--text-muted); font-size: 0.875rem;">Operational expenditures, rent, utilities, office supplies, travel vouchers, and petty cash disbursements</p>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center;">
        <?php if (\WTSBill\Auth\Gate::can('expenses.create')): ?>
            <a href="<?= app_url('/expenses/create') ?>" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 600;">+ Record Expense</a>
        <?php endif; ?>
    </div>
</div>

<!-- Payment Mode Pill Tabs (Tax Invoice Style) -->
<div class="status-pills-bar" style="display: flex; gap: 0.5rem; margin-bottom: 1.25rem; flex-wrap: wrap; align-items: center;">
    <?php
    $expTabs = [
        'ALL'           => ['label' => 'All Expenses',   'cnt' => (int)($counts['total'] ?? 0)],
        'CASH'          => ['label' => 'Cash',           'cnt' => (int)($counts['cash'] ?? 0)],
        'BANK TRANSFER' => ['label' => 'Bank Transfer',  'cnt' => (int)($counts['bank_transfer'] ?? 0)],
        'UPI'           => ['label' => 'UPI',            'cnt' => (int)($counts['upi'] ?? 0)],
        'CHEQUE'        => ['label' => 'Cheque',         'cnt' => (int)($counts['cheque'] ?? 0)],
        'CARD'          => ['label' => 'Card',           'cnt' => (int)($counts['card'] ?? 0)],
    ];
    foreach ($expTabs as $mKey => $mInfo):
        $isAct = ($currentMode === $mKey);
    ?>
        <a href="<?= e($buildExpQuery(['payment_mode' => $mKey])) ?>" class="btn <?= $isAct ? 'btn-primary' : 'btn-secondary' ?>" style="padding: 0.35rem 0.85rem; font-size: 0.82rem; border-radius: 9999px; text-decoration: none; display: inline-flex; align-items: center; gap: 0.4rem;">
            <span><?= e($mInfo['label']) ?></span>
            <span class="badge" style="background: rgba(255,255,255,0.25); font-size: 0.75rem; padding: 0.1rem 0.45rem; border-radius: 9999px;"><?= $mInfo['cnt'] ?></span>
        </a>
    <?php endforeach; ?>
</div>

<!-- Multi-Field Filter Bar (Tax Invoice Style) -->
<div class="card" style="margin-bottom: 1.25rem;">
    <div class="card-body" style="padding: 1rem 1.25rem;">
        <form method="GET" action="<?= app_url('/expenses') ?>" id="expenseFilterForm" style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end;">
            <input type="hidden" name="payment_mode" value="<?= e($currentMode) ?>">

            <div style="flex: 2; min-width: 190px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">Search Expenses</label>
                <input type="text" id="expense-search" name="search" class="form-control" placeholder="Search voucher #, payee, category..." value="<?= e($searchVal) ?>" style="font-size: 0.85rem; padding: 0.4rem 0.65rem;">
            </div>

            <div style="flex: 1; min-width: 150px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">Category</label>
                <select name="category" class="form-control" style="font-size: 0.85rem; padding: 0.4rem 0.65rem;">
                    <option value="">All Categories</option>
                    <?php foreach ($categories ?? [] as $cat):
                        $catName = trim((string)($cat['name'] ?? ''));
                        if ($catName === '') continue;
                    ?>
                        <option value="<?= e($catName) ?>" <?= $catVal === $catName ? 'selected' : '' ?>><?= e($catName) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="flex: 1; min-width: 135px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">Branch</label>
                <select name="branch_id" class="form-control" style="font-size: 0.85rem; padding: 0.4rem 0.65rem;">
                    <option value="ALL" <?= $branchVal === 'ALL' ? 'selected' : '' ?>>All Branches</option>
                    <?php foreach ($branches ?? [] as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= ((string)$branchVal === (string)$b['id']) ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="width: 135px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">From Date</label>
                <input type="date" name="from_date" class="form-control" value="<?= e($fromVal) ?>" style="font-size: 0.85rem; padding: 0.4rem 0.5rem;">
            </div>

            <div style="width: 135px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">To Date</label>
                <input type="date" name="to_date" class="form-control" value="<?= e($toVal) ?>" style="font-size: 0.85rem; padding: 0.4rem 0.5rem;">
            </div>

            <div style="width: 100px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">Min Amount</label>
                <input type="number" step="0.01" name="min_amount" class="form-control" placeholder="₹ Min" value="<?= e((string)$minVal) ?>" style="font-size: 0.85rem; padding: 0.4rem 0.5rem;">
            </div>

            <div style="width: 100px;">
                <label style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-bottom: 0.25rem; display: block;">Max Amount</label>
                <input type="number" step="0.01" name="max_amount" class="form-control" placeholder="₹ Max" value="<?= e((string)$maxVal) ?>" style="font-size: 0.85rem; padding: 0.4rem 0.5rem;">
            </div>

            <div style="display: flex; gap: 0.4rem;">
                <button type="submit" class="btn btn-primary" style="padding: 0.42rem 1rem; font-size: 0.85rem; font-weight: 600;">Filter</button>
                <a href="<?= app_url('/expenses') ?>" class="btn btn-secondary" style="padding: 0.42rem 0.8rem; font-size: 0.85rem; text-decoration: none;">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h3 class="card-title" style="margin: 0;">Expense Vouchers List (<span id="expenses-count"><?= count($expenses ?? []) ?></span> Vouchers Found)</h3>
    </div>
    <div class="table-container">
        <table class="table" id="expenses-table">
            <thead>
                <tr>
                    <th>Voucher #</th>
                    <th>Category</th>
                    <th>Payee / Vendor</th>
                    <th>Date</th>
                    <th>Payment Mode</th>
                    <th style="text-align: right;">Amount</th>
                    <th style="width: 190px; text-align: center;">Actions</th>
                </tr>
            </thead>
            <tbody id="expenses-table-body">
                <?php if (!empty($expenses)): ?>
                    <?php foreach ($expenses as $exp): ?>
                        <?php $expJson = htmlspecialchars(json_encode([
                            'id' => (int)$exp['id'],
                            'expense_number' => (string)($exp['expense_number'] ?? ''),
                            'category' => (string)($exp['category'] ?? ''),
                            'payee' => (string)($exp['payee'] ?? ''),
                            'expense_date' => (string)($exp['expense_date'] ?? date('Y-m-d')),
                            'amount' => (float)($exp['amount'] ?? 0),
                            'payment_mode' => (string)($exp['payment_mode'] ?? ''),
                            'description' => (string)($exp['description'] ?? ''),
                        ]), ENT_QUOTES, 'UTF-8'); ?>
                        <tr id="expense-row-<?= (int)$exp['id'] ?>">
                            <td><strong><?= e($exp['expense_number'] ?? 'EXP-2026-0001') ?></strong></td>
                            <td><span class="badge badge-info"><?= e($exp['category'] ?? 'Operations') ?></span></td>
                            <td><?= e($exp['payee'] ?? 'Office Supplies') ?></td>
                            <td><?= e(format_date($exp['expense_date'] ?? date('Y-m-d'))) ?></td>
                            <td><?= e($exp['payment_mode'] ?? 'Bank Transfer') ?></td>
                            <td style="text-align: right; font-weight: 700; color: var(--color-danger);"><?= format_currency((float)($exp['amount'] ?? 0)) ?></td>
                            <td style="text-align: center; white-space: nowrap;">
                                <a href="<?= app_url('/expenses/' . (int)$exp['id'] . '/print') ?>" target="_blank" class="btn btn-sm btn-secondary" style="padding: 0.25rem 0.55rem; font-size: 0.78rem;">Print</a>
                                <button type="button" class="btn btn-sm btn-primary" onclick="window.editExpense(<?= $expJson ?>)" style="padding: 0.25rem 0.55rem; font-size: 0.78rem;">Edit</button>
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="window.deleteExpense(<?= (int)$exp['id'] ?>, '<?= e(addslashes((string)($exp['expense_number'] ?? ''))) ?>')" style="padding: 0.25rem 0.55rem; font-size: 0.78rem; color: var(--danger); border-color: var(--danger);">Delete</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr id="no-expense-row">
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 2rem;">No expense vouchers recorded.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Working Expense Recording Modal -->
<div id="expense-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="expense-modal-title">
    <div class="modal-dialog" style="max-width: 560px;">
        <div class="modal-header">
            <h3 id="expense-modal-title" class="modal-title">Record Expense Voucher</h3>
            <button type="button" class="modal-close" onclick="window.closeExpenseModal()" aria-label="Close dialog">&times;</button>
        </div>
        <form id="expense-form" onsubmit="window.saveExpense(event)">
            <input type="hidden" name="_token" value="<?= e(\WTSBill\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" id="exp-id" name="id" value="">

            <div class="modal-body">
                <div id="expense-modal-error" class="alert alert-danger" style="display: none; margin-bottom: 1rem; padding: 0.75rem 1rem; border-radius: var(--radius); background: rgba(239, 68, 68, 0.15); border: 1px solid var(--danger); color: #fca5a5;"></div>

                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    <div class="form-group">
                        <label for="exp-category">Expense Category <span style="color: var(--danger);">*</span></label>
                        <select id="exp-category" name="category" class="form-control" required autofocus>
                            <option value="">-- Select Category --</option>
                            <?php foreach ($categories ?? [] as $cat):
                                $catName = trim((string)($cat['name'] ?? ''));
                                if ($catName === '') continue;
                            ?>
                                <option value="<?= e($catName) ?>"><?= e($catName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="exp-payee">Payee / Beneficiary <span style="color: var(--danger);">*</span></label>
                            <input type="text" id="exp-payee" name="payee" class="form-control" placeholder="e.g. Tata Power Ltd" required>
                        </div>

                        <div class="form-group">
                            <label for="exp-amount">Amount (₹) <span style="color: var(--danger);">*</span></label>
                            <input type="number" id="exp-amount" name="amount" class="form-control" placeholder="0.00" step="0.01" min="1" required>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="exp-date">Expense Date <span style="color: var(--danger);">*</span></label>
                            <input type="date" id="exp-date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="exp-mode">Payment Mode <span style="color: var(--danger);">*</span></label>
                            <select id="exp-mode" name="payment_mode" class="form-control" required>
                                <option value="Bank Transfer / NEFT">Bank Transfer / NEFT</option>
                                <option value="UPI / Online">UPI / Online</option>
                                <option value="Corporate Credit Card">Corporate Credit Card</option>
                                <option value="Cheque Payment">Cheque Payment</option>
                                <option value="Petty Cash">Petty Cash</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="exp-desc">Voucher Description / Notes</label>
                        <textarea id="exp-desc" name="description" class="form-control" rows="2" placeholder="Purpose of expenditure and receipt reference"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer" style="display: flex; justify-content: flex-end; gap: 0.5rem;">
                <button type="button" class="btn btn-secondary" onclick="window.closeExpenseModal()">Cancel</button>
                <button type="submit" id="expense-submit-btn" class="btn btn-primary">Save Expense</button>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (window.WTSBill && window.WTSBill.Tables) {
            window.WTSBill.Tables.filter('expense-search', 'expenses-table');
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('expense-modal');
                if (modal && modal.classList.contains('active')) {
                    window.closeExpenseModal();
                }
            }
        });

        // Auto-open modal if navigated to /expenses/create or action=create
        if (<?= json_encode(!empty($autoOpenCreateModal)) ?> || window.location.pathname.endsWith('/create') || new URLSearchParams(window.location.search).get('action') === 'create') {
            setTimeout(function() {
                if (typeof window.openExpenseModal === 'function') {
                    window.openExpenseModal();
                }
            }, 150);
        }
    });

    window.openExpenseModal = function() {
        const form = document.getElementById('expense-form');
        form.reset();
        document.getElementById('exp-id').value = '';
        document.getElementById('expense-modal-title').textContent = 'Record Expense Voucher';
        document.getElementById('expense-modal-error').style.display = 'none';
        document.getElementById('expense-modal-error').textContent = '';
        document.getElementById('expense-submit-btn').disabled = false;
        document.getElementById('expense-submit-btn').textContent = 'Save Expense';

        if (window.WTSBill && window.WTSBill.Modal) {
            window.WTSBill.Modal.open('expense-modal');
        } else {
            document.getElementById('expense-modal').classList.add('active');
        }
    };

    window.editExpense = function(exp) {
        if (!exp) return;
        window.openExpenseModal();
        document.getElementById('exp-id').value = exp.id || '';
        document.getElementById('expense-modal-title').textContent = 'Edit Expense Voucher: ' + (exp.expense_number || '');
        document.getElementById('expense-submit-btn').textContent = 'Update Expense';
        document.getElementById('exp-category').value = exp.category || '';
        document.getElementById('exp-payee').value = exp.payee || '';
        document.getElementById('exp-amount').value = exp.amount || '';
        document.getElementById('exp-date').value = exp.expense_date || '';
        document.getElementById('exp-mode').value = exp.payment_mode || '';
        document.getElementById('exp-desc').value = exp.description || '';
    };

    window.deleteExpense = async function(id, voucherNo) {
        if (!confirm('Are you sure you want to delete expense voucher "' + voucherNo + '"?')) return;
        try {
            const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const formData = new FormData();
            formData.append('_token', metaToken);
            const resp = await fetch('/expenses/' + id + '/delete', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': metaToken
                },
                body: formData
            });
            const result = await resp.json();
            if (resp.ok && result.success) {
                if (window.WTSBill && window.WTSBill.Toast) {
                    window.WTSBill.Toast.show(result.message || 'Expense deleted successfully!', 'success');
                }
                setTimeout(() => window.location.reload(), 250);
            } else {
                alert(result.message || 'Failed to delete expense.');
            }
        } catch (err) {
            alert('Network error while deleting expense.');
        }
    };

    window.closeExpenseModal = function() {
        if (window.WTSBill && window.WTSBill.Modal) {
            window.WTSBill.Modal.close('expense-modal');
        } else {
            document.getElementById('expense-modal').classList.remove('active');
        }
    };

    window.saveExpense = async function(e) {
        e.preventDefault();
        const form = document.getElementById('expense-form');
        const errBox = document.getElementById('expense-modal-error');
        const submitBtn = document.getElementById('expense-submit-btn');

        errBox.style.display = 'none';
        errBox.textContent = '';
        submitBtn.disabled = true;
        submitBtn.textContent = 'Saving...';

        const formData = new FormData(form);

        const expId = document.getElementById('exp-id')?.value || '';
        const targetUrl = expId ? ('/expenses/' + expId + '/update') : '/expenses';

        try {
            const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const resp = await fetch(targetUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': metaToken
                },
                body: formData
            });

            const result = await resp.json();

            if (resp.ok && result.success) {
                window.closeExpenseModal();
                if (window.WTSBill && window.WTSBill.Toast) {
                    window.WTSBill.Toast.show(result.message || 'Expense recorded successfully!', 'success');
                }
                setTimeout(() => window.location.reload(), 300);
            } else {
                errBox.style.display = 'block';
                errBox.textContent = result.message || 'Failed to record expense.';
                submitBtn.disabled = false;
                submitBtn.textContent = 'Save Expense';
            }
        } catch (err) {
            console.error('Save expense error:', err);
            errBox.style.display = 'block';
            errBox.textContent = 'Network or server error. Please try again.';
            submitBtn.disabled = false;
            submitBtn.textContent = 'Save Expense';
        }
    };
</script>
