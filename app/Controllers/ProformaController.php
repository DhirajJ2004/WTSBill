<?php

declare(strict_types=1);

namespace WTSBill\Controllers;

use WTSBill\Auth\Gate;
use WTSBill\Core\Database;
use WTSBill\Core\Request;
use WTSBill\Core\Response;
use WTSBill\Core\Session;
use WTSBill\Core\View;
use WTSBill\Services\AuditLogger;
use WTSBill\Services\CommunicationService;
use WTSBill\Services\InvoiceNumberService;
use WTSBill\Services\PdfGenerator;

/**
 * ProformaController — Preliminary Proforma Invoice Lifecycle.
 * Strictly non-posting: never creates AR, revenue, GST liability, or stock movements
 * until explicitly converted into a Tax Invoice.
 */
class ProformaController
{
    private function companyId(Request $req): int
    {
        return (int)(Session::getCompanyId() ?: ($req->query('company_id') ?? 1));
    }

    private function branchId(): int
    {
        return (int)(Session::getBranchId() ?? 1);
    }

    protected function expectsJson(Request $req): bool
    {
        $accept = (string)($req->header('accept') ?? '');
        $xReq = (string)($req->header('x-requested-with') ?? '');
        return str_contains($accept, 'application/json') || strtolower($xReq) === 'xmlhttprequest';
    }

    private function generateProformaNumber(int $companyId): string
    {
        $prefix = 'PI-' . date('Ym') . '-';
        $row = Database::selectOne(
            "SELECT proforma_number FROM proforma_invoices WHERE company_id = ? AND proforma_number LIKE ? ORDER BY id DESC LIMIT 1",
            [$companyId, $prefix . '%']
        );
        $seq = 1;
        if ($row && preg_match('/(\d+)$/', (string)$row['proforma_number'], $m)) {
            $seq = ((int)$m[1]) + 1;
        }
        $candidate = $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
        while (Database::selectOne("SELECT id FROM proforma_invoices WHERE company_id = ? AND proforma_number = ?", [$companyId, $candidate])) {
            $seq++;
            $candidate = $prefix . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
        }
        return $candidate;
    }

    private function parseItems(array $payload, int $companyId): array
    {
        $rawItems = $payload['items'] ?? [];
        $items = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $it) {
                if (!is_array($it)) continue;
                $pId = (int)($it['product_id'] ?? 0);
                $catId = (int)($it['category_id'] ?? 0);
                $itemName = trim((string)($it['item_name'] ?? ''));
                $desc = trim((string)($it['description'] ?? ''));
                $q = (float)($it['quantity'] ?? 1);
                $r = (float)($it['rate'] ?? ($it['unit_price'] ?? 0));
                $d = max(0.0, min(100.0, (float)($it['discount_rate'] ?? 0)));
                $g = (float)($it['gst_rate'] ?? 18);
                $h = trim((string)($it['hsn_sac'] ?? ''));
                $taxType = strtolower(trim((string)($it['tax_type'] ?? 'cgst_sgst')));

                if ($pId > 0) {
                    $prod = Database::selectOne(
                        "SELECT id, category_id, name, hsn_sac, COALESCE(selling_price, sales_price, 0) AS price, tax_rate, unit
                         FROM products WHERE id = ? AND company_id = ? AND deleted_at IS NULL",
                        [$pId, $companyId]
                    );
                    if ($prod) {
                        if ($itemName === '') $itemName = (string)$prod['name'];
                        if ($r <= 0) $r = (float)$prod['price'];
                        if ($h === '') $h = (string)($prod['hsn_sac'] ?? '');
                        if ($catId <= 0 && !empty($prod['category_id'])) $catId = (int)$prod['category_id'];
                    }
                }
                if ($itemName === '') continue;
                if ($q <= 0) $q = 1.0;
                if ($r < 0) $r = 0.0;

                $items[] = [
                    'category_id' => $catId > 0 ? $catId : null,
                    'product_id' => $pId > 0 ? $pId : 0,
                    'item_name' => $itemName,
                    'description' => $desc,
                    'quantity' => $q,
                    'rate' => $r,
                    'discount_rate' => $d,
                    'gst_rate' => $g,
                    'tax_type' => $taxType,
                    'hsn_sac' => $h ?: '7318',
                    'unit' => trim((string)($it['unit'] ?? 'Pcs')) ?: 'Pcs',
                ];
            }
        }
        return $items;
    }

    private function computeTotals(array $items, string $placeOfSupply): array
    {
        $isIntraState = ($placeOfSupply === '27');
        $subTotal = 0.0;
        $discountTotal = 0.0;
        $taxableValue = 0.0;
        $cgstAmount = 0.0;
        $sgstAmount = 0.0;
        $igstAmount = 0.0;
        $processed = [];

        foreach ($items as $it) {
            $gross = round($it['quantity'] * $it['rate'], 2);
            $discAmt = round($gross * ($it['discount_rate'] / 100), 2);
            $lineTaxable = round($gross - $discAmt, 2);
            $g = $it['gst_rate'];

            if ($isIntraState && ($it['tax_type'] ?? '') !== 'igst') {
                $cRate = $g / 2;
                $sRate = $g / 2;
                $iRate = 0.0;
                $cAmt = round($lineTaxable * ($cRate / 100), 2);
                $sAmt = round($lineTaxable * ($sRate / 100), 2);
                $iAmt = 0.0;
            } else {
                $cRate = 0.0;
                $sRate = 0.0;
                $iRate = $g;
                $cAmt = 0.0;
                $sAmt = 0.0;
                $iAmt = round($lineTaxable * ($iRate / 100), 2);
            }

            $lineTotal = round($lineTaxable + $cAmt + $sAmt + $iAmt, 2);
            $subTotal += $gross;
            $discountTotal += $discAmt;
            $taxableValue += $lineTaxable;
            $cgstAmount += $cAmt;
            $sgstAmount += $sAmt;
            $igstAmount += $iAmt;

            $processed[] = array_merge($it, [
                'discount_amount' => $discAmt,
                'taxable_value' => $lineTaxable,
                'cgst_rate' => $cRate,
                'cgst_amount' => $cAmt,
                'sgst_rate' => $sRate,
                'sgst_amount' => $sAmt,
                'igst_rate' => $iRate,
                'igst_amount' => $iAmt,
                'total_amount' => $lineTotal,
            ]);
        }

        $totalTax = round($cgstAmount + $sgstAmount + $igstAmount, 2);
        $rawTotal = round($taxableValue + $totalTax, 2);
        $grandTotal = round($rawTotal);
        $roundOff = round($grandTotal - $rawTotal, 2);
        $docIsIgst = ($igstAmount > 0 && $cgstAmount == 0.0 && $sgstAmount == 0.0) ? 1 : ($isIntraState ? 0 : 1);

        return [
            'sub_total' => round($subTotal, 2),
            'discount_amount' => round($discountTotal, 2),
            'taxable_value' => round($taxableValue, 2),
            'cgst_amount' => round($cgstAmount, 2),
            'sgst_amount' => round($sgstAmount, 2),
            'igst_amount' => round($igstAmount, 2),
            'total_tax' => $totalTax,
            'round_off' => $roundOff,
            'grand_total' => $grandTotal,
            'is_igst' => $docIsIgst,
            'items' => $processed,
        ];
    }

    public function index(Request $req): Response
    {
        Gate::authorize('proforma.view', $req);
        $companyId = $this->companyId($req);

        $search = trim((string)($req->query('search') ?? ''));
        $statusFilter = strtoupper(trim((string)($req->query('status') ?? 'ALL')));
        $customerFilter = (int)($req->query('customer_id') ?? 0);
        $fromDate = trim((string)($req->query('from_date') ?? ''));
        $toDate = trim((string)($req->query('to_date') ?? ''));

        $where = ["pi.company_id = ?", "pi.deleted_at IS NULL"];
        $params = [$companyId];

        if ($statusFilter !== '' && $statusFilter !== 'ALL') {
            $where[] = "UPPER(pi.status) = ?";
            $params[] = $statusFilter;
        }
        if ($customerFilter > 0) {
            $where[] = "pi.customer_id = ?";
            $params[] = $customerFilter;
        }
        if ($fromDate !== '') {
            $where[] = "pi.proforma_date >= ?";
            $params[] = $fromDate;
        }
        if ($toDate !== '') {
            $where[] = "pi.proforma_date <= ?";
            $params[] = $toDate;
        }
        if ($search !== '') {
            $where[] = "(pi.proforma_number LIKE ? OR c.name LIKE ? OR COALESCE(pi.reference_no, '') LIKE ?)";
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $proformas = Database::select(
            "SELECT pi.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone,
                    inv.invoice_number AS converted_invoice_number
             FROM proforma_invoices pi
             LEFT JOIN customers c ON pi.customer_id = c.id
             LEFT JOIN invoices inv ON pi.converted_invoice_id = inv.id
             WHERE {$whereSql}
             ORDER BY pi.id DESC",
            $params
        );

        $stats = Database::selectOne(
            "SELECT
                COUNT(*) AS total_count,
                COALESCE(SUM(CASE WHEN UPPER(status) IN ('DRAFT','SENT','APPROVED') THEN grand_total ELSE 0 END), 0) AS active_value,
                COALESCE(SUM(CASE WHEN UPPER(status) = 'CONVERTED' THEN grand_total ELSE 0 END), 0) AS converted_value,
                SUM(CASE WHEN UPPER(status) = 'APPROVED' THEN 1 ELSE 0 END) AS approved_count
             FROM proforma_invoices
             WHERE company_id = ? AND deleted_at IS NULL",
            [$companyId]
        ) ?: ['total_count' => 0, 'active_value' => 0, 'converted_value' => 0, 'approved_count' => 0];

        $customers = Database::select(
            "SELECT id, name FROM customers WHERE company_id = ? AND is_active = 1 ORDER BY name ASC",
            [$companyId]
        );

        $html = View::renderWithLayout('sales/proforma_index', [
            'title' => 'Proforma Invoices',
            'currentUri' => '/sales/proforma',
            'proformas' => $proformas,
            'stats' => $stats,
            'customers' => $customers,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'customer_id' => $customerFilter,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
        ], 'layouts/app');

        return Response::html($html);
    }

    public function createForm(Request $req): Response
    {
        Gate::authorize('proforma.create', $req);
        $companyId = $this->companyId($req);

        $categories = Database::select("SELECT id, name, code FROM categories WHERE company_id = ? AND status = 'ACTIVE' ORDER BY name ASC", [$companyId]);
        $customers = Database::select("SELECT id, name, company_name, gstin, phone, email, address_line1, state_code FROM customers WHERE company_id = ? AND is_active = 1 ORDER BY name ASC", [$companyId]);
        $companyRow = Database::selectOne("SELECT terms_and_conditions FROM companies WHERE id = ?", [$companyId]);
        $defaultTerms = trim((string)($companyRow['terms_and_conditions'] ?? '')) ?: "1. Proforma Invoice only — not a Tax Invoice.\n2. Payment terms as agreed.\n3. Validity: 30 days from date of issue.";

        $html = View::renderWithLayout('sales/proforma_form', [
            'title' => 'Create Proforma Invoice',
            'currentUri' => '/sales/proforma',
            'mode' => 'create',
            'proforma' => null,
            'items' => [],
            'categories' => $categories,
            'customers' => $customers,
            'defaultTerms' => $defaultTerms,
            'nextNumber' => $this->generateProformaNumber($companyId),
        ], 'layouts/app');

        return Response::html($html);
    }

    public function store(Request $req): Response
    {
        Gate::authorize('proforma.create', $req);
        $companyId = $this->companyId($req);
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        $customerId = (int)($payload['customer_id'] ?? 0);
        if ($customerId <= 0) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Please select a valid customer.'], 422);
            }
            Session::flash('error', 'Please select a valid customer.');
            return Response::redirect('/sales/proforma/create');
        }

        $items = $this->parseItems($payload, $companyId);
        if (empty($items)) {
            if ($this->expectsJson($req)) {
                return Response::json(['success' => false, 'message' => 'Please add at least one line item.'], 422);
            }
            Session::flash('error', 'Please add at least one line item.');
            return Response::redirect('/sales/proforma/create');
        }

        $placeOfSupply = trim((string)($payload['place_of_supply'] ?? '27')) ?: '27';
        $calc = $this->computeTotals($items, $placeOfSupply);

        $status = strtoupper(trim((string)($payload['status'] ?? 'DRAFT')));
        if (!in_array($status, ['DRAFT', 'SENT', 'APPROVED'], true)) {
            $status = 'DRAFT';
        }

        $proformaNumber = trim((string)($payload['proforma_number'] ?? ''));
        if ($proformaNumber === '') {
            $proformaNumber = $this->generateProformaNumber($companyId);
        }

        $now = date('Y-m-d H:i:s');
        $userName = (string)(Session::get('user_name') ?? 'Admin');

        $piId = Database::transaction(function () use ($companyId, $customerId, $proformaNumber, $payload, $placeOfSupply, $calc, $status, $now, $userName) {
            $id = Database::insert('proforma_invoices', [
                'company_id' => $companyId,
                'branch_id' => $this->branchId(),
                'customer_id' => $customerId,
                'proforma_number' => $proformaNumber,
                'proforma_date' => trim((string)($payload['proforma_date'] ?? date('Y-m-d'))),
                'valid_until' => !empty($payload['valid_until']) ? trim((string)$payload['valid_until']) : date('Y-m-d', strtotime('+30 days')),
                'reference_no' => trim((string)($payload['reference_no'] ?? '')) ?: null,
                'kind_attn' => trim((string)($payload['kind_attn'] ?? '')) ?: null,
                'payment_terms' => trim((string)($payload['payment_terms'] ?? '')) ?: null,
                'payment_days' => (int)($payload['payment_days'] ?? 30),
                'place_of_supply_state_code' => $placeOfSupply,
                'billing_address' => trim((string)($payload['billing_address'] ?? '')) ?: null,
                'shipping_address' => trim((string)($payload['shipping_address'] ?? '')) ?: null,
                'sub_total' => $calc['sub_total'],
                'discount_amount' => $calc['discount_amount'],
                'taxable_value' => $calc['taxable_value'],
                'cgst_amount' => $calc['cgst_amount'],
                'sgst_amount' => $calc['sgst_amount'],
                'igst_amount' => $calc['igst_amount'],
                'total_tax' => $calc['total_tax'],
                'round_off' => $calc['round_off'],
                'grand_total' => $calc['grand_total'],
                'is_igst' => $calc['is_igst'],
                'status' => $status,
                'notes' => trim((string)($payload['notes'] ?? '')) ?: null,
                'terms' => trim((string)($payload['terms_and_conditions'] ?? ($payload['terms'] ?? ''))) ?: null,
                'converted_to_invoice' => 0,
                'converted_invoice_id' => null,
                'created_by' => $userName,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($calc['items'] as $it) {
                Database::insert('proforma_invoice_items', [
                    'company_id' => $companyId,
                    'proforma_invoice_id' => $id,
                    'product_id' => $it['product_id'],
                    'category_id' => $it['category_id'],
                    'item_name' => $it['item_name'],
                    'description' => $it['description'] ?: null,
                    'hsn_sac' => $it['hsn_sac'],
                    'quantity' => $it['quantity'],
                    'unit' => $it['unit'],
                    'unit_price' => $it['rate'],
                    'discount_rate' => $it['discount_rate'],
                    'discount_amount' => $it['discount_amount'],
                    'taxable_value' => $it['taxable_value'],
                    'gst_rate' => $it['gst_rate'],
                    'cgst_rate' => $it['cgst_rate'],
                    'cgst_amount' => $it['cgst_amount'],
                    'sgst_rate' => $it['sgst_rate'],
                    'sgst_amount' => $it['sgst_amount'],
                    'igst_rate' => $it['igst_rate'],
                    'igst_amount' => $it['igst_amount'],
                    'total_amount' => $it['total_amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            AuditLogger::log(
                'create',
                'sales',
                'PROFORMA_INVOICE',
                $id,
                $proformaNumber,
                null,
                [
                    'proforma_number' => $proformaNumber,
                    'grand_total' => $calc['grand_total'],
                    'status' => $status,
                ],
                'success',
                "Created Proforma Invoice {$proformaNumber}"
            );

            return $id;
        });

        if ($this->expectsJson($req)) {
            return Response::json(['success' => true, 'id' => $piId, 'message' => "Proforma Invoice {$proformaNumber} created."], 201);
        }
        Session::flash('success', "Proforma Invoice {$proformaNumber} created.");
        return Response::redirect('/sales/proforma');
    }

    public function editForm(Request $req, mixed $id = null): Response
    {
        Gate::authorize('proforma.edit', $req);
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $proforma = Database::selectOne(
            "SELECT * FROM proforma_invoices WHERE id = ? AND company_id = ? AND deleted_at IS NULL",
            [$piId, $companyId]
        );
        if (!$proforma) {
            Session::flash('error', 'Proforma Invoice not found.');
            return Response::redirect('/sales/proforma');
        }
        if ((int)$proforma['converted_to_invoice'] === 1 || strtoupper((string)$proforma['status']) === 'CONVERTED') {
            Session::flash('error', 'Converted Proforma Invoices cannot be edited.');
            return Response::redirect('/sales/proforma');
        }

        $items = Database::select(
            "SELECT * FROM proforma_invoice_items WHERE proforma_invoice_id = ? AND company_id = ? ORDER BY id ASC",
            [$piId, $companyId]
        );
        $categories = Database::select("SELECT id, name, code FROM categories WHERE company_id = ? AND status = 'ACTIVE' ORDER BY name ASC", [$companyId]);
        $customers = Database::select("SELECT id, name, company_name, gstin, phone, email, address_line1, state_code FROM customers WHERE company_id = ? AND is_active = 1 ORDER BY name ASC", [$companyId]);
        $companyRow = Database::selectOne("SELECT terms_and_conditions FROM companies WHERE id = ?", [$companyId]);
        $defaultTerms = trim((string)($companyRow['terms_and_conditions'] ?? '')) ?: "1. Proforma Invoice only — not a Tax Invoice.\n2. Payment terms as agreed.\n3. Validity: 30 days from date of issue.";

        $html = View::renderWithLayout('sales/proforma_form', [
            'title' => "Edit Proforma Invoice #{$proforma['proforma_number']}",
            'currentUri' => '/sales/proforma',
            'mode' => 'edit',
            'proforma' => $proforma,
            'items' => $items,
            'categories' => $categories,
            'customers' => $customers,
            'defaultTerms' => $defaultTerms,
            'nextNumber' => $proforma['proforma_number'],
        ], 'layouts/app');

        return Response::html($html);
    }

    public function update(Request $req, mixed $id = null): Response
    {
        Gate::authorize('proforma.edit', $req);
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        $payload = !empty($req->json()) ? $req->json() : $req->post();

        $existing = Database::selectOne(
            "SELECT * FROM proforma_invoices WHERE id = ? AND company_id = ? AND deleted_at IS NULL",
            [$piId, $companyId]
        );
        if (!$existing) {
            return $this->expectsJson($req)
                ? Response::json(['success' => false, 'message' => 'Proforma Invoice not found.'], 404)
                : Response::redirect('/sales/proforma');
        }
        if ((int)$existing['converted_to_invoice'] === 1 || strtoupper((string)$existing['status']) === 'CONVERTED') {
            $msg = 'Converted Proforma Invoices cannot be edited.';
            return $this->expectsJson($req)
                ? Response::json(['success' => false, 'message' => $msg], 422)
                : Response::redirect('/sales/proforma');
        }

        $customerId = (int)($payload['customer_id'] ?? $existing['customer_id']);
        $items = $this->parseItems($payload, $companyId);
        if ($customerId <= 0 || empty($items)) {
            $msg = 'Valid customer and at least one line item are required.';
            return $this->expectsJson($req)
                ? Response::json(['success' => false, 'message' => $msg], 422)
                : Response::redirect("/sales/proforma/{$piId}/edit");
        }

        $placeOfSupply = trim((string)($payload['place_of_supply'] ?? $existing['place_of_supply_state_code'])) ?: '27';
        $calc = $this->computeTotals($items, $placeOfSupply);
        $status = strtoupper(trim((string)($payload['status'] ?? $existing['status'])));
        if (!in_array($status, ['DRAFT', 'SENT', 'APPROVED'], true)) {
            $status = (string)$existing['status'];
        }
        $now = date('Y-m-d H:i:s');

        Database::transaction(function () use ($companyId, $piId, $customerId, $payload, $placeOfSupply, $calc, $status, $existing, $now) {
            Database::update('proforma_invoices', [
                'customer_id' => $customerId,
                'proforma_date' => trim((string)($payload['proforma_date'] ?? $existing['proforma_date'])),
                'valid_until' => !empty($payload['valid_until']) ? trim((string)$payload['valid_until']) : $existing['valid_until'],
                'reference_no' => trim((string)($payload['reference_no'] ?? '')) ?: null,
                'kind_attn' => trim((string)($payload['kind_attn'] ?? '')) ?: null,
                'payment_terms' => trim((string)($payload['payment_terms'] ?? '')) ?: null,
                'payment_days' => (int)($payload['payment_days'] ?? $existing['payment_days']),
                'place_of_supply_state_code' => $placeOfSupply,
                'billing_address' => trim((string)($payload['billing_address'] ?? '')) ?: null,
                'shipping_address' => trim((string)($payload['shipping_address'] ?? '')) ?: null,
                'sub_total' => $calc['sub_total'],
                'discount_amount' => $calc['discount_amount'],
                'taxable_value' => $calc['taxable_value'],
                'cgst_amount' => $calc['cgst_amount'],
                'sgst_amount' => $calc['sgst_amount'],
                'igst_amount' => $calc['igst_amount'],
                'total_tax' => $calc['total_tax'],
                'round_off' => $calc['round_off'],
                'grand_total' => $calc['grand_total'],
                'is_igst' => $calc['is_igst'],
                'status' => $status,
                'notes' => trim((string)($payload['notes'] ?? '')) ?: null,
                'terms' => trim((string)($payload['terms_and_conditions'] ?? ($payload['terms'] ?? ''))) ?: null,
                'updated_at' => $now,
            ], 'id = ? AND company_id = ?', [$piId, $companyId]);

            Database::delete('proforma_invoice_items', 'proforma_invoice_id = ? AND company_id = ?', [$piId, $companyId]);

            foreach ($calc['items'] as $it) {
                Database::insert('proforma_invoice_items', [
                    'company_id' => $companyId,
                    'proforma_invoice_id' => $piId,
                    'product_id' => $it['product_id'],
                    'category_id' => $it['category_id'],
                    'item_name' => $it['item_name'],
                    'description' => $it['description'] ?: null,
                    'hsn_sac' => $it['hsn_sac'],
                    'quantity' => $it['quantity'],
                    'unit' => $it['unit'],
                    'unit_price' => $it['rate'],
                    'discount_rate' => $it['discount_rate'],
                    'discount_amount' => $it['discount_amount'],
                    'taxable_value' => $it['taxable_value'],
                    'gst_rate' => $it['gst_rate'],
                    'cgst_rate' => $it['cgst_rate'],
                    'cgst_amount' => $it['cgst_amount'],
                    'sgst_rate' => $it['sgst_rate'],
                    'sgst_amount' => $it['sgst_amount'],
                    'igst_rate' => $it['igst_rate'],
                    'igst_amount' => $it['igst_amount'],
                    'total_amount' => $it['total_amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        if ($this->expectsJson($req)) {
            return Response::json(['success' => true, 'message' => "Proforma Invoice {$existing['proforma_number']} updated."]);
        }
        Session::flash('success', "Proforma Invoice {$existing['proforma_number']} updated.");
        return Response::redirect('/sales/proforma');
    }

    public function duplicate(Request $req, mixed $id = null): Response
    {
        Gate::authorize('proforma.create', $req);
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $orig = Database::selectOne("SELECT * FROM proforma_invoices WHERE id = ? AND company_id = ? AND deleted_at IS NULL", [$piId, $companyId]);
        if (!$orig) {
            return Response::json(['success' => false, 'message' => 'Proforma Invoice not found.'], 404);
        }
        $origItems = Database::select("SELECT * FROM proforma_invoice_items WHERE proforma_invoice_id = ? AND company_id = ?", [$piId, $companyId]);
        $newNumber = $this->generateProformaNumber($companyId);
        $now = date('Y-m-d H:i:s');

        $newId = Database::transaction(function () use ($orig, $origItems, $companyId, $newNumber, $now) {
            $id = Database::insert('proforma_invoices', [
                'company_id' => $companyId,
                'branch_id' => $orig['branch_id'],
                'customer_id' => $orig['customer_id'],
                'proforma_number' => $newNumber,
                'proforma_date' => date('Y-m-d'),
                'valid_until' => date('Y-m-d', strtotime('+30 days')),
                'reference_no' => $orig['reference_no'],
                'kind_attn' => $orig['kind_attn'],
                'payment_terms' => $orig['payment_terms'],
                'payment_days' => $orig['payment_days'],
                'place_of_supply_state_code' => $orig['place_of_supply_state_code'],
                'billing_address' => $orig['billing_address'],
                'shipping_address' => $orig['shipping_address'],
                'sub_total' => $orig['sub_total'],
                'discount_amount' => $orig['discount_amount'],
                'taxable_value' => $orig['taxable_value'],
                'cgst_amount' => $orig['cgst_amount'],
                'sgst_amount' => $orig['sgst_amount'],
                'igst_amount' => $orig['igst_amount'],
                'total_tax' => $orig['total_tax'],
                'round_off' => $orig['round_off'],
                'grand_total' => $orig['grand_total'],
                'is_igst' => $orig['is_igst'],
                'status' => 'DRAFT',
                'notes' => $orig['notes'],
                'terms' => $orig['terms'],
                'converted_to_invoice' => 0,
                'converted_invoice_id' => null,
                'created_by' => (string)(Session::get('user_name') ?? 'Admin'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($origItems as $it) {
                unset($it['id']);
                $it['proforma_invoice_id'] = $id;
                $it['created_at'] = $now;
                $it['updated_at'] = $now;
                Database::insert('proforma_invoice_items', $it);
            }
            return $id;
        });

        return Response::json(['success' => true, 'id' => $newId, 'proforma_number' => $newNumber, 'message' => "Duplicated as {$newNumber}."]);
    }

    public function updateStatus(Request $req, mixed $id = null): Response
    {
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));
        $payload = !empty($req->json()) ? $req->json() : $req->post();
        $newStatus = strtoupper(trim((string)($payload['status'] ?? '')));

        if ($newStatus === 'CANCELLED') {
            Gate::authorize('proforma.cancel', $req);
        } else {
            Gate::authorize('proforma.edit', $req);
        }

        if (!in_array($newStatus, ['DRAFT', 'SENT', 'APPROVED', 'CANCELLED'], true)) {
            return Response::json(['success' => false, 'message' => 'Invalid status.'], 422);
        }

        $pi = Database::selectOne("SELECT * FROM proforma_invoices WHERE id = ? AND company_id = ? AND deleted_at IS NULL", [$piId, $companyId]);
        if (!$pi) {
            return Response::json(['success' => false, 'message' => 'Proforma Invoice not found.'], 404);
        }
        if ((int)$pi['converted_to_invoice'] === 1 || strtoupper((string)$pi['status']) === 'CONVERTED') {
            return Response::json(['success' => false, 'message' => 'Converted Proforma Invoices cannot change status.'], 422);
        }

        Database::update('proforma_invoices', ['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')], 'id = ? AND company_id = ?', [$piId, $companyId]);
        return Response::json(['success' => true, 'message' => "Proforma status updated to {$newStatus}."]);
    }

    /**
     * Convert an approved/active Proforma Invoice into a final Tax Invoice (duplicate-safe).
     */
    public function convertToInvoice(Request $req, mixed $id = null): Response
    {
        Gate::authorize('invoices.create', $req);
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        try {
            $result = Database::transaction(function () use ($companyId, $piId) {
                $pi = Database::selectOne(
                    "SELECT * FROM proforma_invoices WHERE id = ? AND company_id = ? AND deleted_at IS NULL FOR UPDATE",
                    [$piId, $companyId]
                );
                if (!$pi) {
                    throw new \RuntimeException('Proforma Invoice not found.', 404);
                }
                if ((int)$pi['converted_to_invoice'] === 1 || !empty($pi['converted_invoice_id']) || strtoupper((string)$pi['status']) === 'CONVERTED') {
                    throw new \RuntimeException('This Proforma Invoice has already been converted to Tax Invoice #' . ($pi['converted_invoice_id'] ?? ''), 422);
                }
                if (strtoupper((string)$pi['status']) === 'CANCELLED') {
                    throw new \RuntimeException('Cancelled Proforma Invoices cannot be converted.', 422);
                }

                $piItems = Database::select(
                    "SELECT * FROM proforma_invoice_items WHERE proforma_invoice_id = ? AND company_id = ? ORDER BY id ASC",
                    [$piId, $companyId]
                );
                if (empty($piItems)) {
                    throw new \RuntimeException('Proforma Invoice has no line items to convert.', 422);
                }

                $customer = Database::selectOne("SELECT * FROM customers WHERE id = ? AND company_id = ?", [$pi['customer_id'], $companyId]);
                $invoiceNumber = InvoiceNumberService::acquireInvoiceNumber($companyId, (int)($pi['branch_id'] ?: $this->branchId()));
                $now = date('Y-m-d H:i:s');
                $invDate = date('Y-m-d');
                $dueDate = date('Y-m-d', strtotime('+' . max(0, (int)$pi['payment_days']) . ' days'));

                $invoiceId = (int)Database::insert('invoices', [
                    'company_id' => $companyId,
                    'branch_id' => $pi['branch_id'] ?: $this->branchId(),
                    'customer_id' => $pi['customer_id'],
                    'customer_name' => $customer['name'] ?? 'Customer',
                    'customer_gstin' => $customer['gstin'] ?? null,
                    'billing_address' => $pi['billing_address'] ?: ($customer['address_line1'] ?? null),
                    'invoice_number' => $invoiceNumber,
                    'invoice_date' => $invDate,
                    'due_date' => $dueDate,
                    'place_of_supply' => $pi['place_of_supply_state_code'] ?: '27',
                    'place_of_supply_state_code' => $pi['place_of_supply_state_code'] ?: '27',
                    'is_igst' => (int)$pi['is_igst'],
                    'sub_total' => $pi['taxable_value'],
                    'discount_rate' => 0.00,
                    'discount_amount' => $pi['discount_amount'],
                    'cgst_amount' => $pi['cgst_amount'],
                    'sgst_amount' => $pi['sgst_amount'],
                    'igst_amount' => $pi['igst_amount'],
                    'total_tax' => $pi['total_tax'],
                    'round_off' => $pi['round_off'],
                    'grand_total' => $pi['grand_total'],
                    'amount_paid' => 0.00,
                    'amount_due' => $pi['grand_total'],
                    'status' => 'UNPAID',
                    'payment_status' => 'UNPAID',
                    'terms_and_conditions' => $pi['terms'] ?: null,
                    'notes' => trim(($pi['notes'] ? $pi['notes'] . "\n" : '') . "Converted from Proforma Invoice {$pi['proforma_number']}"),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                InvoiceNumberService::confirmInvoiceNumberUsage($companyId, $invoiceNumber, $invoiceId);

                foreach ($piItems as $it) {
                    Database::insert('invoice_items', [
                        'company_id' => $companyId,
                        'invoice_id' => $invoiceId,
                        'product_id' => !empty($it['product_id']) ? (int)$it['product_id'] : 0,
                        'category_id' => !empty($it['category_id']) ? (int)$it['category_id'] : null,
                        'item_name' => $it['item_name'],
                        'hsn_sac' => $it['hsn_sac'] ?: '7318',
                        'quantity' => $it['quantity'],
                        'unit' => $it['unit'] ?: 'Pcs',
                        'unit_price' => $it['unit_price'],
                        'discount_rate' => $it['discount_rate'],
                        'discount_amount' => $it['discount_amount'],
                        'taxable_value' => $it['taxable_value'],
                        'gst_rate' => $it['gst_rate'],
                        'cgst_rate' => $it['cgst_rate'],
                        'cgst_amount' => $it['cgst_amount'],
                        'sgst_rate' => $it['sgst_rate'],
                        'sgst_amount' => $it['sgst_amount'],
                        'igst_rate' => $it['igst_rate'],
                        'igst_amount' => $it['igst_amount'],
                        'total_amount' => $it['total_amount'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                if (!empty($pi['customer_id'])) {
                    $newBal = round((float)($customer['current_balance'] ?? 0) + (float)$pi['grand_total'], 2);
                    Database::update('customers', ['current_balance' => $newBal, 'updated_at' => $now], 'id = ? AND company_id = ?', [$pi['customer_id'], $companyId]);
                }

                Database::update('proforma_invoices', [
                    'status' => 'CONVERTED',
                    'converted_to_invoice' => 1,
                    'converted_invoice_id' => $invoiceId,
                    'updated_at' => $now,
                ], 'id = ? AND company_id = ?', [$piId, $companyId]);

                AuditLogger::log(
                    'convert',
                    'sales',
                    'PROFORMA_INVOICE',
                    $piId,
                    (string)$pi['proforma_number'],
                    null,
                    [
                        'proforma_number' => $pi['proforma_number'],
                        'converted_invoice_id' => $invoiceId,
                        'invoice_number' => $invoiceNumber,
                    ],
                    'success',
                    "Converted Proforma {$pi['proforma_number']} to Tax Invoice {$invoiceNumber}"
                );

                return ['invoice_id' => $invoiceId, 'invoice_number' => $invoiceNumber];
            });

            return Response::json([
                'success' => true,
                'invoice_id' => $result['invoice_id'],
                'invoice_number' => $result['invoice_number'],
                'message' => "Converted to Tax Invoice {$result['invoice_number']} successfully.",
            ]);
        } catch (\Throwable $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 500) ? $e->getCode() : 422;
            return Response::json(['success' => false, 'message' => $e->getMessage()], $code);
        }
    }

    public function print(Request $req, mixed $id = null): Response
    {
        Gate::authorize('proforma.print', $req);
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $proforma = Database::selectOne(
            "SELECT pi.*,
                    c.name AS buyer_name, c.gstin AS buyer_gstin, c.phone AS buyer_phone, c.email AS buyer_email,
                    c.address_line1 AS buyer_address, c.city AS buyer_city, c.state AS buyer_state,
                    c.state_code AS buyer_state_code, c.pincode AS buyer_pincode,
                    c.tax_type AS buyer_gst_type, c.contact_person AS buyer_contact_person
             FROM proforma_invoices pi
             LEFT JOIN customers c ON pi.customer_id = c.id
             WHERE pi.id = ? AND pi.company_id = ? AND pi.deleted_at IS NULL",
            [$piId, $companyId]
        );
        if (!$proforma) {
            return Response::html('<div style="font-family:sans-serif;padding:2rem;text-align:center;"><h2>Proforma Invoice Not Found</h2></div>', 404);
        }

        $items = Database::select(
            "SELECT pii.*, cat.name AS category_name
             FROM proforma_invoice_items pii
             LEFT JOIN categories cat ON pii.category_id = cat.id
             WHERE pii.proforma_invoice_id = ? AND pii.company_id = ?
             ORDER BY pii.id ASC",
            [$piId, $companyId]
        );
        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?? [];
        $pdfMode = ($req->query('pdf_mode') === '1');

        $posInfo = function_exists('gst_state_info')
            ? gst_state_info($proforma['place_of_supply_state_code'] ?: ($proforma['buyer_state_code'] ?? '27'))
            : ['code' => ($proforma['place_of_supply_state_code'] ?: '27'), 'name' => 'Maharashtra'];

        $grandTotal = (float)($proforma['grand_total'] ?? 0);
        $roundOff = (float)($proforma['round_off'] ?? 0);
        $roundOffDisplay = ($roundOff == 0.0) ? '0' : sprintf('%.1f', $roundOff);
        $amountInWords = function_exists('amount_to_words_inr')
            ? amount_to_words_inr($grandTotal)
            : ('Rupees ' . number_format($grandTotal, 2) . ' Only');

        $isIntraState = !((bool)($proforma['is_igst'] ?? 0));

        // Bank & UPI QR matching Invoice print
        $upiVpa = trim((string)($company['upi_id'] ?? ''));
        $upiName = trim((string)($company['upi_name'] ?? ($company['legal_name'] ?: ($company['name'] ?? 'WTSBill'))));
        $paymentInstructions = trim((string)($company['payment_instructions'] ?? ''));
        $hasMerchantUpi = ($upiVpa !== '' && preg_match('/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z]{2,64}$/', $upiVpa));
        $qrSvg = '';
        $upiPayload = '';
        if ($hasMerchantUpi && class_exists(\WTSBill\Services\QrCodeService::class)) {
            $upiPayload = \WTSBill\Services\QrCodeService::buildUpiPayload($upiVpa, $upiName, $grandTotal, (string)$proforma['proforma_number']);
            $qrSvg = \WTSBill\Services\QrCodeService::generateSvg($upiPayload, 95);
        }

        $invoiceLike = [
            'id' => (int)$proforma['id'],
            'company_id' => (int)$proforma['company_id'],
            'branch_id' => (int)($proforma['branch_id'] ?? 1),
            'invoice_number' => $proforma['proforma_number'],
            'invoice_date' => $proforma['proforma_date'],
            'due_date' => $proforma['valid_until'],
            'po_no' => $proforma['reference_no'] ?? '',
            'po_date' => '',
            'pay_status' => ucfirst(strtolower((string)($proforma['status'] ?? 'DRAFT'))),
            'grand_total' => $grandTotal,
            'amount_paid' => 0.0,
            'amount_due' => $grandTotal,
            'notes' => $proforma['notes'] ?? '',
            'terms_and_conditions' => $proforma['terms'] ?? ($company['terms_and_conditions'] ?? ''),
            'kind_attn' => $proforma['kind_attn'] ?? '',
        ];

        $sellerForPrint = [
            'company_name' => $company['name'] ?? '',
            'company_legal_name' => $company['legal_name'] ?? ($company['name'] ?? ''),
            'gstin' => $company['gstin'] ?? '',
            'pan' => $company['pan'] ?? '',
            'msme_no' => $company['msme_no'] ?? '',
            'website' => $company['website'] ?? '',
            'email' => $company['email'] ?? '',
            'phone' => $company['phone'] ?? '',
            'address_line1' => $company['address_line1'] ?? '',
            'address_line2' => $company['address_line2'] ?? '',
            'city' => $company['city'] ?? '',
            'state' => $company['state'] ?? '',
            'pincode' => $company['pincode'] ?? '',
            'logo_url' => $company['logo_url'] ?? '',
            'stamp_url' => $company['stamp_url'] ?? '',
            'terms' => $company['terms_and_conditions'] ?? '',
        ];

        $buyerForPrint = [
            'name' => $proforma['buyer_name'] ?? 'Customer',
            'address' => $proforma['billing_address'] ?: ($proforma['buyer_address'] ?? ''),
            'city' => $proforma['buyer_city'] ?? '',
            'state' => $proforma['buyer_state'] ?? '',
            'pincode' => $proforma['buyer_pincode'] ?? '',
            'gstin' => $proforma['buyer_gstin'] ?? '',
            'gst_type' => $proforma['buyer_gst_type'] ?? '',
            'pos_state' => $posInfo['name'] ?? '',
            'pos_code' => $posInfo['code'] ?? '27',
            'contact_person' => $proforma['kind_attn'] ?: ($proforma['buyer_contact_person'] ?? ''),
            'phone' => $proforma['buyer_phone'] ?? '',
            'email' => $proforma['buyer_email'] ?? '',
        ];

        $bankForPrint = [
            'bank_name' => ($company['bank_name'] ?? '') ?: 'KOTAK MAHINDRA BANK',
            'account_name' => ($company['account_name'] ?? '') ?: ($company['legal_name'] ?: 'WIS TECHNOSAVVY PRIVATE LIMITED'),
            'account_number' => ($company['account_number'] ?? '') ?: '9881032297',
            'ifsc' => ($company['bank_ifsc'] ?? '') ?: 'KKBK0001986',
        ];

        $html = View::render('sales/print', [
            'isProforma' => true,
            'invoice' => $invoiceLike,
            'items' => $items,
            'buyer' => $buyerForPrint,
            'seller' => $sellerForPrint,
            'bank' => $bankForPrint,
            'ledger' => [],
            'taxSummary' => [
                'taxable_amt' => (float)($proforma['taxable_value'] ?? 0),
                'cgst_amt' => (float)($proforma['cgst_amount'] ?? 0),
                'sgst_amt' => (float)($proforma['sgst_amount'] ?? 0),
                'igst_amt' => (float)($proforma['igst_amount'] ?? 0),
                'total_gst' => (float)($proforma['total_tax'] ?? 0),
                'round_off_display' => $roundOffDisplay,
                'grand_total' => $grandTotal,
            ],
            'amountInWords' => $amountInWords,
            'qrSvg' => $qrSvg,
            'upiPayload' => $upiPayload,
            'hasMerchantUpi' => $hasMerchantUpi,
            'merchantUpi' => $upiVpa,
            'merchantName' => $upiName,
            'paymentInstructions' => $paymentInstructions,
            'amountDue' => $grandTotal,
            'amountPaid' => 0.0,
            'payStatus' => $invoiceLike['pay_status'],
            'copyLabel' => 'Original for Recipient',
            'copyKey' => 'original',
            'isIntraState' => $isIntraState,
            'isPdfMode' => $pdfMode,
        ]);

        return Response::html($html);
    }

    public function pdf(Request $req, mixed $id = null): Response
    {
        Gate::authorize('proforma.export', $req);
        $companyId = $this->companyId($req);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $proforma = Database::selectOne("SELECT id, proforma_number FROM proforma_invoices WHERE id = ? AND company_id = ? AND deleted_at IS NULL", [$piId, $companyId]);
        if (!$proforma) {
            return new Response('Proforma Invoice not found.', 404);
        }

        $printRes = $this->print(new Request(['id' => $piId, 'pdf_mode' => '1', 'company_id' => $companyId, 'include_hsn' => $req->query('include_hsn', '1')]), $piId);
        $pdfBytes = PdfGenerator::renderHtmlToPdf($printRes->getContent(), 'Proforma Invoice - ' . $proforma['proforma_number'], (string)$proforma['proforma_number']);
        $filename = 'Proforma_' . $proforma['proforma_number'] . '.pdf';
        $disposition = ($req->query('download') === '1') ? 'attachment' : 'inline';

        return new Response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    public function share(Request $req, mixed $id = null): Response
    {
        Gate::authorize('proforma.view', $req);
        $companyId = $this->companyId($req);
        $branchId = $this->branchId();
        $userId = (int)(Session::getUserId() ?? 1);
        $piId = (int)(is_array($id) ? ($id['id'] ?? 0) : ($id ?: 0));

        $pi = Database::selectOne(
            "SELECT pi.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone
             FROM proforma_invoices pi
             LEFT JOIN customers c ON pi.customer_id = c.id
             WHERE pi.id = ? AND pi.company_id = ? AND pi.deleted_at IS NULL",
            [$piId, $companyId]
        );
        if (!$pi) {
            return Response::json(['success' => false, 'message' => 'Proforma Invoice not found.'], 404);
        }

        $input = $req->isJson() ? $req->json() : $req->all();
        $channel = strtoupper(trim((string)($input['channel'] ?? 'EMAIL')));
        $email = trim((string)($input['email'] ?? ($pi['customer_email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ($pi['customer_phone'] ?? '')));
        $company = Database::selectOne("SELECT * FROM companies WHERE id = ?", [$companyId]) ?? ['name' => 'BillPro'];

        $printRes = $this->print(new Request(['id' => $piId, 'pdf_mode' => '1', 'company_id' => $companyId]), $piId);
        $pdfData = PdfGenerator::renderHtmlToPdf($printRes->getContent(), 'Proforma Invoice - ' . $pi['proforma_number'], (string)$pi['proforma_number']);
        $filename = 'Proforma_' . $pi['proforma_number'] . '.pdf';
        $results = [];

        if (in_array($channel, ['EMAIL', 'BOTH'], true) && $email !== '') {
            $subject = trim((string)($input['subject'] ?? '')) ?: "Proforma Invoice {$pi['proforma_number']} from {$company['name']}";
            $body = trim((string)($input['body'] ?? '')) ?: "<p>Dear {$pi['customer_name']},</p><p>Please find attached Proforma Invoice <strong>{$pi['proforma_number']}</strong> for <strong>₹" . number_format((float)$pi['grand_total'], 2) . "</strong>.</p><p><em>Note: This is a preliminary Proforma Invoice, not a Tax Invoice.</em></p>";
            $results['email'] = CommunicationService::sendEmail($companyId, $branchId, $email, (string)$pi['customer_name'], $subject, $body, $pdfData, $filename, 'PROFORMA_INVOICE', $piId, $userId);
        }

        if (in_array($channel, ['WHATSAPP', 'BOTH'], true) && $phone !== '') {
            $msg = "Proforma Invoice *{$pi['proforma_number']}* from *{$company['name']}* — Amount: ₹" . number_format((float)$pi['grand_total'], 2) . " (Preliminary Proforma Invoice).";
            CommunicationService::logMessage([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'channel' => 'WHATSAPP',
                'entity_type' => 'PROFORMA_INVOICE',
                'entity_id' => $piId,
                'recipient' => $phone,
                'subject' => "Proforma {$pi['proforma_number']}",
                'body' => $msg,
                'attachment_path' => $filename,
                'provider_name' => 'WHATSAPP_WEB',
                'provider_reference' => null,
                'status' => 'SENT',
                'error_message' => null,
            ]);
            $results['whatsapp'] = ['success' => true, 'message' => $msg, 'phone' => $phone];
        }

        return Response::json(['success' => true, 'results' => $results, 'message' => 'Proforma Invoice shared.']);
    }
}
