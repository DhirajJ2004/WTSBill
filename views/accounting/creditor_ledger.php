<?php
$data = $ledgerData ?? [];
$suppliers = $data['suppliers'] ?? [];
$selectedSupplier = $data['selected_supplier'] ?? null;
$entries = $data['entries'] ?? [];
$summary = $data['summary'] ?? ['rows' => [], 'totals' => []];
$gl = $data['gl_reconciliation'] ?? ['account_code' => '200100', 'account_name' => 'Accounts Payable', 'gl_balance' => 0.0];
$viewMode = $filters['view_mode'] ?? 'ledger';

$queryArr = [
    'supplier_id' => $filters['supplier_id'] ?? 0,
    'branch_id'   => $filters['branch_id'] === null ? 'all' : $filters['branch_id'],
    'from_date'   => $filters['from_date'] ?? date('Y-01-01'),
    'to_date'     => $filters['to_date'] ?? date('Y-m-d'),
    'search'      => $filters['search'] ?? '',
];
$qs = http_build_query($queryArr);
$pdfUrl = app_url('/accounting/creditor-ledger/export?' . $qs . '&format=pdf');
$excelUrl = app_url('/accounting/creditor-ledger/export?' . $qs . '&format=excel');
$summaryTotalClosing = (float)($summary['totals']['closing_balance'] ?? 0);
$glBal = (float)($gl['gl_balance'] ?? 0);
$glDiff = round($summaryTotalClosing - $glBal, 2);
?>

<style>
  .ledger-wrap { color: #0B2A3D; }
  .ledger-hero {
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px;
    margin-bottom: 18px;
  }
  .ledger-title { font-size: 1.45rem; font-weight: 700; color: #0B2A3D; margin: 0; }
  .ledger-sub { font-size: 0.875rem; color: #104E6F; margin: 2px 0 0; }
  .ledger-actions { display: flex; flex-wrap: wrap; gap: 8px; }
  .btn-wts {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px;
    font-size: 0.85rem; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid transparent;
    transition: all 0.15s ease;
  }
  .btn-wts-primary { background: #104E6F; color: #fff; }
  .btn-wts-primary:hover { background: #0B2A3D; color: #fff; }
  .btn-wts-accent { background: #1E7EA0; color: #fff; }
  .btn-wts-accent:hover { background: #104E6F; color: #fff; }
  .btn-wts-outline { background: #fff; color: #0B2A3D; border-color: #A9E4F7; }
  .btn-wts-outline:hover { background: #E6F8FF; border-color: #4DB6D6; }
  .filter-card {
    background: #fff; border: 1px solid #A9E4F7; border-radius: 12px; padding: 16px; margin-bottom: 18px;
    box-shadow: 0 1px 3px rgba(11, 42, 61, 0.05);
  }
  .filter-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; align-items: end;
  }
  .filter-label { display: block; font-size: 0.75rem; font-weight: 600; color: #104E6F; margin-bottom: 4px; text-transform: uppercase; }
  .filter-input {
    width: 100%; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.875rem; color: #0B2A3D;
    background: #fff;
  }
  .filter-input:focus { outline: none; border-color: #1E7EA0; box-shadow: 0 0 0 2px rgba(30, 126, 160, 0.15); }
  .kpi-grid {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 16px;
  }
  .kpi-card {
    background: #fff; border: 1px solid #A9E4F7; border-radius: 12px; padding: 14px 16px;
    border-left: 4px solid #1E7EA0;
  }
  .kpi-card.highlight { background: #E6F8FF; border-left-color: #0B2A3D; }
  .kpi-card .lbl { font-size: 0.75rem; font-weight: 600; color: #104E6F; text-transform: uppercase; }
  .kpi-card .val { font-size: 1.35rem; font-weight: 700; color: #0B2A3D; margin-top: 4px; font-variant-numeric: tabular-nums; }
  .recon-bar {
    background: #E6F8FF; border: 1px solid #4DB6D6; border-radius: 10px; padding: 10px 14px;
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px;
    margin-bottom: 16px; font-size: 0.85rem;
  }
  .tab-bar { display: flex; gap: 8px; margin-bottom: 14px; }
  .tab-pill {
    padding: 8px 16px; border-radius: 8px; font-size: 0.875rem; font-weight: 600; text-decoration: none;
    border: 1px solid #A9E4F7; color: #104E6F; background: #fff;
  }
  .tab-pill.active { background: #0B2A3D; color: #fff; border-color: #0B2A3D; }
  .table-card {
    background: #fff; border: 1px solid #A9E4F7; border-radius: 12px; overflow: hidden;
    box-shadow: 0 1px 3px rgba(11, 42, 61, 0.05);
  }
  .table-scroll { overflow-x: auto; }
  table.wts-ledger-table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
  table.wts-ledger-table th {
    background: #0B2A3D; color: #fff; padding: 11px 12px; text-align: left; font-weight: 600; white-space: nowrap;
  }
  table.wts-ledger-table td {
    padding: 10px 12px; border-bottom: 1px solid #e2e8f0; vertical-align: middle;
  }
  table.wts-ledger-table tbody tr:hover { background: #f8fafc; }
  .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .badge-type {
    display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 0.74rem; font-weight: 600;
    background: #E6F8FF; color: #104E6F;
  }
  .print-only-ledger { display: none; }
  <?= $classicPrintCss ?? '' ?>
  @media print {
    @page { size: A4 portrait; margin: 10mm; }
    .no-print, .screen-only-ledger, .erp-sidebar, .sidebar, header, nav, footer { display: none !important; }
    .main-content, .content-wrapper, body { margin: 0 !important; padding: 0 !important; width: 100% !important; background: #fff !important; }
    .print-only-ledger { display: block !important; }
  }
</style>

<div class="print-only-ledger">
  <?= $classicPrintHtml ?? '' ?>
</div>

<div class="ledger-wrap screen-only-ledger">
  <div class="ledger-hero">
    <div>
      <h1 class="ledger-title">Creditor Ledger (Supplier Payables)</h1>
      <p class="ledger-sub">
        <?= $selectedSupplier
            ? 'Supplier: <strong>' . htmlspecialchars((string)($selectedSupplier['company_name'] ?: $selectedSupplier['name'])) . '</strong>' . ($selectedSupplier['gstin'] ? ' (' . htmlspecialchars((string)$selectedSupplier['gstin']) . ')' : '')
            : 'All Suppliers Combined — Transaction &amp; Payable Summary' ?>
        &nbsp;|&nbsp; Period: <?= htmlspecialchars((string)$data['from_date']) ?> to <?= htmlspecialchars((string)$data['to_date']) ?>
      </p>
    </div>
    <div class="ledger-actions no-print">
      <button type="button" class="btn-wts btn-wts-outline" onclick="window.print()">Print</button>
      <a href="<?= htmlspecialchars($pdfUrl) ?>" class="btn-wts btn-wts-primary">Download PDF</a>
      <a href="<?= htmlspecialchars($excelUrl) ?>" class="btn-wts btn-wts-accent">Export Excel</a>
    </div>
  </div>

  <div class="filter-card no-print">
    <form method="GET" action="<?= app_url('/accounting/creditor-ledger') ?>">
      <input type="hidden" name="view_mode" value="<?= htmlspecialchars($viewMode) ?>">
      <div class="filter-grid">
        <div>
          <label class="filter-label" for="supplier_id">Supplier</label>
          <select id="supplier_id" name="supplier_id" class="filter-input">
            <option value="0">-- All Suppliers --</option>
            <?php foreach ($suppliers as $s): ?>
              <option value="<?= (int)$s['id'] ?>" <?= ((int)$s['id'] === (int)$data['supplier_id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)($s['company_name'] ?: $s['name'])) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="filter-label" for="branch_id">Branch</label>
          <select id="branch_id" name="branch_id" class="filter-input">
            <option value="all" <?= $filters['branch_id'] === null ? 'selected' : '' ?>>All Branches</option>
            <?php foreach ($branches as $b): ?>
              <option value="<?= (int)$b['id'] ?>" <?= ((int)$b['id'] === (int)$filters['branch_id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)$b['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="filter-label" for="from_date">From Date</label>
          <input type="date" id="from_date" name="from_date" class="filter-input" value="<?= htmlspecialchars((string)$data['from_date']) ?>">
        </div>
        <div>
          <label class="filter-label" for="to_date">To Date</label>
          <input type="date" id="to_date" name="to_date" class="filter-input" value="<?= htmlspecialchars((string)$data['to_date']) ?>">
        </div>
        <div>
          <label class="filter-label" for="search">Search</label>
          <input type="text" id="search" name="search" class="filter-input" placeholder="Bill #, voucher, supplier..." value="<?= htmlspecialchars((string)$data['search']) ?>">
        </div>
        <div style="display:flex;gap:8px;">
          <button type="submit" class="btn-wts btn-wts-primary" style="flex:1;justify-content:center;">Apply</button>
          <a href="<?= app_url('/accounting/creditor-ledger') ?>" class="btn-wts btn-wts-outline">Reset</a>
        </div>
      </div>
    </form>
  </div>

  <div class="kpi-grid">
    <div class="kpi-card">
      <div class="lbl">Opening Balance</div>
      <div class="val">₹<?= number_format((float)$data['opening_balance'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="lbl">Total Debit (Payments / Debit Notes)</div>
      <div class="val">₹<?= number_format((float)$data['total_debit'], 2) ?></div>
    </div>
    <div class="kpi-card">
      <div class="lbl">Total Credit (Purchase Bills / Refunds)</div>
      <div class="val">₹<?= number_format((float)$data['total_credit'], 2) ?></div>
    </div>
    <div class="kpi-card highlight">
      <div class="lbl">Closing Payable Balance</div>
      <div class="val">₹<?= number_format((float)$data['closing_balance'], 2) ?></div>
    </div>
  </div>

  <div class="recon-bar">
    <div>
      <strong>GL Control Account Reconciliation:</strong>
      <?= htmlspecialchars((string)$gl['account_code']) ?> — <?= htmlspecialchars((string)$gl['account_name']) ?>:
      <strong>₹<?= number_format($glBal, 2) ?></strong>
    </div>
    <div>
      All-Supplier Closing Payable: <strong>₹<?= number_format($summaryTotalClosing, 2) ?></strong>
      &nbsp;|&nbsp;
      Variance: <strong style="color:<?= abs($glDiff) < 0.01 ? '#15803d' : '#b45309' ?>;">₹<?= number_format($glDiff, 2) ?></strong>
    </div>
  </div>

  <div class="tab-bar no-print">
    <?php
      $qsLedger = http_build_query(array_merge($queryArr, ['view_mode' => 'ledger']));
      $qsSummary = http_build_query(array_merge($queryArr, ['view_mode' => 'summary']));
    ?>
    <a href="<?= app_url('/accounting/creditor-ledger?' . $qsLedger) ?>" class="tab-pill <?= $viewMode !== 'summary' ? 'active' : '' ?>">
      Ledger Statement (<?= count($entries) ?>)
    </a>
    <a href="<?= app_url('/accounting/creditor-ledger?' . $qsSummary) ?>" class="tab-pill <?= $viewMode === 'summary' ? 'active' : '' ?>">
      All-Supplier Summary (<?= count($summary['rows']) ?>)
    </a>
  </div>

  <?php if ($viewMode !== 'summary'): ?>
    <div class="table-card">
      <div class="table-scroll">
        <table class="wts-ledger-table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Transaction Type</th>
              <th>Voucher / Bill Number</th>
              <th>Particulars</th>
              <th class="num">Debit (₹)</th>
              <th class="num">Credit (₹)</th>
              <th class="num">Running Balance (₹)</th>
            </tr>
          </thead>
          <tbody>
            <tr style="background:#E6F8FF;font-weight:600;">
              <td><?= htmlspecialchars((string)$data['from_date']) ?></td>
              <td><span class="badge-type">Opening</span></td>
              <td>—</td>
              <td>Opening Payable Balance Brought Forward</td>
              <td class="num">—</td>
              <td class="num">—</td>
              <td class="num">₹<?= number_format((float)$data['opening_balance'], 2) ?></td>
            </tr>
            <?php if (empty($entries)): ?>
              <tr>
                <td colspan="7" style="text-align:center;color:#64748b;padding:24px;">No creditor transactions found for the selected filters.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($entries as $e): ?>
                <tr>
                  <td style="white-space:nowrap;"><?= htmlspecialchars((string)$e['date']) ?></td>
                  <td><span class="badge-type"><?= htmlspecialchars((string)$e['transaction_type']) ?></span></td>
                  <td style="font-weight:600;">
                    <a href="<?= app_url((string)$e['doc_url']) ?>" style="color:#104E6F;text-decoration:none;">
                      <?= htmlspecialchars((string)$e['voucher_number']) ?>
                    </a>
                  </td>
                  <td><?= htmlspecialchars((string)$e['particulars']) ?></td>
                  <td class="num"><?= (float)$e['debit'] > 0 ? '₹' . number_format((float)$e['debit'], 2) : '—' ?></td>
                  <td class="num"><?= (float)$e['credit'] > 0 ? '₹' . number_format((float)$e['credit'], 2) : '—' ?></td>
                  <td class="num" style="font-weight:700;">₹<?= number_format((float)$e['running_balance'], 2) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
            <tr style="background:#f1f5f9;font-weight:700;">
              <td colspan="4" style="text-align:right;">Closing Balance &amp; Period Totals:</td>
              <td class="num">₹<?= number_format((float)$data['total_debit'], 2) ?></td>
              <td class="num">₹<?= number_format((float)$data['total_credit'], 2) ?></td>
              <td class="num">₹<?= number_format((float)$data['closing_balance'], 2) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  <?php else: ?>
    <div class="table-card">
      <div class="table-scroll">
        <table class="wts-ledger-table">
          <thead>
            <tr>
              <th>Supplier Name</th>
              <th>GSTIN</th>
              <th class="num">Opening Balance (₹)</th>
              <th class="num">Total Debit (₹)</th>
              <th class="num">Total Credit (₹)</th>
              <th class="num">Closing Payable (₹)</th>
              <th class="no-print" style="text-align:center;">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($summary['rows'])): ?>
              <tr>
                <td colspan="7" style="text-align:center;color:#64748b;padding:24px;">No active supplier balances found.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($summary['rows'] as $sr): ?>
                <tr>
                  <td style="font-weight:600;"><?= htmlspecialchars((string)($sr['company_name'] ?: $sr['name'])) ?></td>
                  <td><?= htmlspecialchars((string)($sr['gstin'] ?: '—')) ?></td>
                  <td class="num">₹<?= number_format((float)$sr['opening_balance'], 2) ?></td>
                  <td class="num">₹<?= number_format((float)$sr['total_debit'], 2) ?></td>
                  <td class="num">₹<?= number_format((float)$sr['total_credit'], 2) ?></td>
                  <td class="num" style="font-weight:700;">₹<?= number_format((float)$sr['closing_balance'], 2) ?></td>
                  <td class="no-print" style="text-align:center;">
                    <a href="<?= app_url('/accounting/creditor-ledger?' . http_build_query(array_merge($queryArr, ['supplier_id' => $sr['supplier_id'], 'view_mode' => 'ledger']))) ?>"
                       class="btn-wts btn-wts-outline" style="padding:4px 10px;font-size:0.78rem;">View Ledger</a>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr style="background:#E6F8FF;font-weight:700;">
                <td colspan="2" style="text-align:right;">Total All Suppliers:</td>
                <td class="num">₹<?= number_format((float)($summary['totals']['opening_balance'] ?? 0), 2) ?></td>
                <td class="num">₹<?= number_format((float)($summary['totals']['total_debit'] ?? 0), 2) ?></td>
                <td class="num">₹<?= number_format((float)($summary['totals']['total_credit'] ?? 0), 2) ?></td>
                <td class="num">₹<?= number_format((float)($summary['totals']['closing_balance'] ?? 0), 2) ?></td>
                <td class="no-print"></td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
