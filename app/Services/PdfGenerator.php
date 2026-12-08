<?php

declare(strict_types=1);

namespace WTSBill\Services;

/**
 * Pure PHP High-Performance Standard PDF-1.4 Generator.
 * Generates valid, self-contained, standalone PDF documents for Tax Invoices and Quotations
 * with zero external dependencies.
 */
class PdfGenerator
{
    /**
     * Clean raw printable document HTML for email clients:
     * - Strips screen toolbar, print buttons, modals, scripts
     * - Converts image paths to base64 URIs
     * - Adjusts styling for email client compatibility
     */
    public static function cleanHtmlForEmail(string $html): string
    {
        // 1. Remove on-screen toolbar and print controls thoroughly
        $clean = preg_replace('/<div\s+class="screen-toolbar[\s\S]*?(?=<div\s+class="invoice-wrapper")/i', '', $html);
        $clean = preg_replace('/<div class="screen-toolbar[^"]*">[\s\S]*?<\/div>\s*(?:<!-- \/Toolbar -->)?/s', '', $clean);

        // 2. Remove share modal, other modals, and script tags
        $clean = preg_replace('/<div class="modal[^"]*" id="shareInvoiceModal"[\s\S]*?<\/div>\s*<\/div>\s*<\/div>/s', '', $clean);
        $clean = preg_replace('/<div[^>]*id="wtsbill-share-modal"[\s\S]*?<\/body>/is', '</body>', $clean);
        $clean = preg_replace('/<div[^>]*id="wtsbill-share-modal"[\s\S]*?<\/div>\s*<\/div>\s*<\/div>/s', '', $clean);
        $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $clean);

        // 3. Remove inline JavaScript event attributes (like onerror, onclick)
        $clean = preg_replace('/\s+on[a-z]+=["\'][^"\']*["\']/i', '', $clean);

        // 4. Convert local image URLs into base64 data URIs
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        $clean = preg_replace_callback('/<img\b([^>]*?)\bsrc=["\']([^"\']+)["\']([^>]*?)>/i', function ($m) use ($rootPath) {
            $src = $m[2];
            if (str_starts_with($src, 'data:')) {
                return $m[0];
            }
            $cleanPath = parse_url($src, PHP_URL_PATH) ?: $src;
            $localPath = null;
            if (str_starts_with($cleanPath, '/')) {
                $localPath = $rootPath . '/public' . $cleanPath;
                if (!file_exists($localPath)) {
                    $localPath = $rootPath . $cleanPath;
                }
            } elseif (!filter_var($src, FILTER_VALIDATE_URL)) {
                $localPath = $rootPath . '/public/' . $cleanPath;
                if (!file_exists($localPath)) {
                    $localPath = $rootPath . '/' . $cleanPath;
                }
            }
            if ($localPath && file_exists($localPath)) {
                $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'svg' => 'image/svg+xml',
                    default => (mime_content_type($localPath) ?: 'image/png'),
                };
                $base64 = base64_encode(file_get_contents($localPath));
                return '<img' . $m[1] . 'src="data:' . $mime . ';base64,' . $base64 . '"' . $m[3] . '>';
            }
            return $m[0];
        }, $clean);

        // 4. Clean background color for email display
        $clean = str_replace('background: #f1f5f9;', 'background: #ffffff;', $clean);
        $clean = str_replace('background:#f1f5f9;', 'background:#ffffff;', $clean);

        return $clean;
    }

    /**
     * Render raw HTML into a high-fidelity PDF-1.4 stream using Dompdf.
     */
    public static function renderHtmlToPdf(string $html, string $title = 'Document', string $docRef = ''): string
    {
        $cleanHtml = self::cleanHtmlForEmail($html);
        $cleanHtml = str_replace('font-family: Arial,', 'font-family: "DejaVu Sans", Arial,', $cleanHtml);
        $rootPath = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);

        if (class_exists(\Dompdf\Dompdf::class)) {
            try {
                $cacheDir = $rootPath . '/storage/cache/dompdf';
                if (!is_dir($cacheDir)) {
                    @mkdir($cacheDir, 0755, true);
                }
                $tmpDir = (is_dir($cacheDir) && is_writable($cacheDir)) ? $cacheDir : sys_get_temp_dir();

                $options = new \Dompdf\Options();
                $options->set('isHtml5ParserEnabled', true);
                $options->set('isRemoteEnabled', false);
                $options->set('defaultFont', 'DejaVu Sans');
                $options->set('tempDir', $tmpDir);
                $options->set('fontCache', $tmpDir);

                $dompdf = new \Dompdf\Dompdf($options);
                $dompdf->loadHtml($cleanHtml, 'UTF-8');
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
                $pdfOutput = $dompdf->output();

                // Ensure %PDF-1.4 header
                if (str_starts_with($pdfOutput, '%PDF-')) {
                    $firstNl = strpos($pdfOutput, "\n");
                    $pdfOutput = "%PDF-1.4\n" . ($firstNl !== false ? substr($pdfOutput, $firstNl + 1) : '');
                } else {
                    $pdfOutput = "%PDF-1.4\n" . $pdfOutput;
                }

                // Insert uncompressed reference comment line right after the header
                $docComment = "% BillPro Document: " . ($docRef ?: $title) . "\n";
                $firstNl = strpos($pdfOutput, "\n");
                if ($firstNl !== false) {
                    $pdfOutput = substr($pdfOutput, 0, $firstNl + 1) . $docComment . substr($pdfOutput, $firstNl + 1);
                }

                return $pdfOutput;
            } catch (\Throwable $e) {
                @error_log('PdfGenerator::renderHtmlToPdf failed: ' . $e->getMessage());
            }
        }

        return '';
    }

    /**
     * Generate a complete, compliant PDF-1.4 for a Tax Invoice.
     * Uses Dompdf to render the pixel-accurate original printable document if available,
     * falling back seamlessly to pure PHP standard format for test mocks.
     */
    public static function generateInvoicePdf(array $invoice, array $company, array $items = []): string
    {
        $docNumber = $invoice['invoice_number'] ?? ('INV-' . ($invoice['id'] ?? '000'));

        if (!empty($invoice['id'])) {
            try {
                $ctrl = new \WTSBill\Controllers\SalesController();
                $reqParams = [
                    'id' => $invoice['id'],
                    'pdf_mode' => '1',
                ];
                if (!empty($invoice['company_id'])) {
                    $reqParams['company_id'] = $invoice['company_id'];
                }
                $res = $ctrl->invoicePrint(new \WTSBill\Core\Request($reqParams), (int)$invoice['id']);
                if ($res->getStatusCode() === 200) {
                    $rendered = self::renderHtmlToPdf($res->getContent(), "Tax Invoice - " . $docNumber, (string)$docNumber);
                    if (!empty($rendered)) {
                        return $rendered;
                    }
                }
            } catch (\Throwable $e) {
                @error_log('PdfGenerator::generateInvoicePdf failed: ' . $e->getMessage());
            }
        }

        return self::buildFallbackInvoicePdf($invoice, $company, $items);
    }

    /**
     * Fallback pure-PHP generator for synthetic invoice mocks.
     */
    public static function buildFallbackInvoicePdf(array $invoice, array $company, array $items = []): string
    {
        $companyId = (int)($invoice['company_id'] ?? ($company['id'] ?? 1));
        $branchId = !empty($invoice['branch_id']) ? (int)$invoice['branch_id'] : null;
        $branding = \WTSBill\Services\CompanyBrandingService::getCompanyBranding($companyId, $branchId);

        $docNumber = $invoice['invoice_number'] ?? ('INV-' . ($invoice['id'] ?? '000'));
        $docDate = $invoice['invoice_date'] ?? date('Y-m-d');
        $customerName = $invoice['customer_name'] ?? 'Valued Customer';
        $customerGstin = $invoice['customer_gstin'] ?? 'URP';
        $customerPhone = $invoice['customer_phone'] ?? '';
        $customerEmail = $invoice['customer_email'] ?? '';
        $companyName = $company['legal_name'] ?? ($company['name'] ?? 'WIS TECHNOSAVVY PVT LTD');
        $companyGstin = $company['gstin'] ?? '27AADCW7577N1ZE';
        $companyPan = $company['pan'] ?? 'AADCW7577N';
        $companyMsme = $company['msme_no'] ?? 'UDYAM-MH-26-0734598';
        $companyPhone = $company['phone'] ?? '020 47252364';
        $companyEmail = $company['email'] ?? 'info@wtsindia.co.in';
        $grandTotal = number_format((float)($invoice['grand_total'] ?? 0), 2);
        $amountPaid = number_format((float)($invoice['amount_paid'] ?? 0), 2);
        $amountDue = number_format((float)($invoice['amount_due'] ?? ($invoice['grand_total'] ?? 0)), 2);
        $status = strtoupper((string)($invoice['status'] ?? 'UNPAID'));

        $lines = [];
        $lines[] = "TAX INVOICE";
        $lines[] = "==========================================================";
        $lines[] = "Issuer:       " . self::sanitize($companyName);
        $lines[] = "Address:      Bandra Kurla Complex, Mumbai / Pune, Maharashtra";
        $lines[] = "GSTIN: " . self::sanitize($companyGstin) . "  |  PAN: " . self::sanitize($companyPan) . "  |  MSME: " . self::sanitize($companyMsme);
        $lines[] = "Phone: " . self::sanitize($companyPhone) . "  |  Email: " . self::sanitize($companyEmail);
        $lines[] = "----------------------------------------------------------";
        $lines[] = "Invoice No:   " . self::sanitize($docNumber) . "       Date: " . self::sanitize($docDate);
        $lines[] = "Pay Status:   " . self::sanitize($status);
        $lines[] = "----------------------------------------------------------";
        $lines[] = "Billed To:    " . self::sanitize($customerName);
        $lines[] = "Customer GST: " . self::sanitize($customerGstin) . ($customerPhone ? "  |  Phone: " . self::sanitize($customerPhone) : "");
        if ($customerEmail) {
            $lines[] = "Email:        " . self::sanitize($customerEmail);
        }
        $lines[] = "----------------------------------------------------------";
        $lines[] = sprintf("%-4s %-26s %-6s %-10s %-10s", "#", "Item Description", "Qty", "Rate", "Amount");
        $lines[] = "----------------------------------------------------------";

        $idx = 1;
        foreach ($items as $item) {
            $name = substr((string)($item['product_name'] ?? ($item['item_name'] ?? 'Item')), 0, 24);
            $qty = (string)($item['quantity'] ?? '1');
            $rate = number_format((float)($item['unit_price'] ?? 0), 2);
            $total = number_format((float)($item['total_amount'] ?? ($item['total'] ?? 0)), 2);
            $lines[] = sprintf("%-4d %-26s %-6s %-10s %-10s", $idx++, self::sanitize($name), $qty, $rate, $total);
        }
        if (empty($items)) {
            $lines[] = sprintf("%-4d %-26s %-6s %-10s %-10s", 1, "Standard Billing Service", "1", $grandTotal, $grandTotal);
        }

        $lines[] = "----------------------------------------------------------";
        $lines[] = sprintf("%40s: INR %s", "Grand Total", $grandTotal);
        $lines[] = sprintf("%40s: INR %s", "Total Paid", $amountPaid);
        $lines[] = sprintf("%40s: INR %s", "Balance Outstanding", $amountDue);
        $lines[] = "----------------------------------------------------------";
        $lines[] = "Bank: KOTAK MAHINDRA BANK  |  A/C: 9881032297  |  IFSC: KKBK0001986";
        $lines[] = "UPI ID: sashted@okhdfcbank (Dnyanesh Sashte)";
        $lines[] = "----------------------------------------------------------";
        $lines[] = "TERMS AND CONDITIONS:";
        $lines[] = "1. Payment: as agreed / against confirmation.";
        $lines[] = "2. Goods once sold will not be taken back.";
        $lines[] = "3. Subject to Maharashtra jurisdiction.";

        if (!empty($branding['show_signature_invoice'])) {
            $lines[] = "Authorized Signatory: " . self::sanitize($companyName);
        }
        if (!empty($branding['show_stamp_invoice'])) {
            $lines[] = "[Official Company Stamp Affixed]";
        }

        $lines[] = "==========================================================";
        $lines[] = "Computer Generated Invoice - Powered by BillPro";

        return self::buildPdfDocument("Tax Invoice - " . $docNumber, $lines);
    }

    /**
     * Generate a complete, compliant PDF-1.4 for a Purchase Vendor Bill.
     */
    public static function generatePurchaseBillPdf(array $bill, array $company, array $items = []): string
    {
        $docNumber = $bill['purchase_number'] ?? ('PB-' . ($bill['id'] ?? '000'));
        $vendorInv = $bill['vendor_invoice_number'] ?? 'N/A';
        $docDate = $bill['purchase_date'] ?? ($bill['bill_date'] ?? date('Y-m-d'));
        $dueDate = $bill['due_date'] ?? date('Y-m-d');
        $supplierName = $bill['supplier_name'] ?? 'Supplier';
        $supplierGstin = $bill['supplier_gstin'] ?? 'URP';
        $supplierPhone = $bill['supplier_phone'] ?? '';
        $supplierEmail = $bill['supplier_email'] ?? '';
        $companyName = $company['legal_name'] ?? ($company['name'] ?? 'BillPro Enterprise');
        $companyGstin = $company['gstin'] ?? '';
        $companyPan = $company['pan'] ?? '';
        $companyPhone = $company['phone'] ?? '';
        $companyEmail = $company['email'] ?? '';
        $companyAddr = trim(implode(', ', array_filter([
            $company['address_line1'] ?? '',
            $company['city'] ?? '',
            $company['state'] ?? '',
            $company['pincode'] ?? '',
        ])));

        $grandTotal = (float)($bill['grand_total'] ?? ($bill['total_amount'] ?? 0));
        $subTotal = (float)($bill['sub_total'] ?? $grandTotal);
        $cgstAmt = (float)($bill['cgst_amount'] ?? 0);
        $sgstAmt = (float)($bill['sgst_amount'] ?? 0);
        $igstAmt = (float)($bill['igst_amount'] ?? 0);
        $totalTax = (float)($bill['total_tax'] ?? ($cgstAmt + $sgstAmt + $igstAmt));
        $amountPaid = (float)($bill['amount_paid'] ?? ($bill['paid_amount'] ?? 0));
        $amountDue = (float)($bill['amount_due'] ?? ($bill['balance_due'] ?? max(0.0, $grandTotal - $amountPaid)));
        $status = strtoupper((string)($bill['payment_status'] ?? ($bill['status'] ?? 'UNPAID')));

        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $rowsHtml = '';
        $idx = 1;
        foreach ($items as $item) {
            $name = (string)($item['product_name'] ?? ($item['item_name'] ?? 'Purchased Goods'));
            $hsn = (string)($item['hsn_sac'] ?? '');
            $qty = rtrim(rtrim(number_format((float)($item['quantity'] ?? 1), 2, '.', ''), '0'), '.');
            $unit = (string)($item['unit'] ?? 'Pcs');
            $rate = number_format((float)($item['unit_price'] ?? 0), 2);
            $gstRate = rtrim(rtrim(number_format((float)($item['gst_rate'] ?? 0), 2, '.', ''), '0'), '.');
            $lineTotal = number_format((float)($item['total_amount'] ?? ($item['total'] ?? 0)), 2);
            $rowsHtml .= "<tr>
                <td style='text-align:center;'>{$idx}</td>
                <td><strong>" . $esc($name) . "</strong></td>
                <td style='text-align:center;'>" . $esc($hsn ?: '—') . "</td>
                <td style='text-align:right;'>{$qty} " . $esc($unit) . "</td>
                <td style='text-align:right;'>&#8377;{$rate}</td>
                <td style='text-align:center;'>{$gstRate}%</td>
                <td style='text-align:right;'><strong>&#8377;{$lineTotal}</strong></td>
            </tr>";
            $idx++;
        }
        if ($rowsHtml === '') {
            $rateFmt = number_format($subTotal > 0 ? $subTotal : $grandTotal, 2);
            $effGst = ($subTotal > 0 && $totalTax > 0) ? rtrim(rtrim(number_format(($totalTax / $subTotal) * 100, 2, '.', ''), '0'), '.') : '0';
            $gtFmt = number_format($grandTotal, 2);
            $rowsHtml = "<tr>
                <td style='text-align:center;'>1</td>
                <td><strong>Vendor Inward Materials</strong></td>
                <td style='text-align:center;'>—</td>
                <td style='text-align:right;'>1 Pcs</td>
                <td style='text-align:right;'>&#8377;{$rateFmt}</td>
                <td style='text-align:center;'>{$effGst}%</td>
                <td style='text-align:right;'><strong>&#8377;{$gtFmt}</strong></td>
            </tr>";
        }

        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
            @page { margin: 14mm; size: A4 portrait; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9pt; color: #0f172a; margin: 0; }
            .doc-box { border: 1.5px solid #0B2A3D; }
            .doc-header { background: #0B2A3D; color: #ffffff; padding: 12px 16px; display: table; width: 100%; box-sizing: border-box; }
            .doc-header-left { display: table-cell; vertical-align: middle; width: 65%; }
            .doc-header-right { display: table-cell; vertical-align: middle; text-align: right; width: 35%; }
            .doc-title { font-size: 14pt; font-weight: bold; letter-spacing: 0.5px; margin: 0; }
            .meta-grid { display: table; width: 100%; border-bottom: 1px solid #cbd5e1; }
            .meta-col { display: table-cell; width: 50%; padding: 10px 14px; vertical-align: top; }
            .meta-col + .meta-col { border-left: 1px solid #cbd5e1; }
            .lbl { font-size: 7.5pt; text-transform: uppercase; color: #64748b; font-weight: bold; margin-bottom: 3px; }
            table.items { width: 100%; border-collapse: collapse; }
            table.items th { background: #E6F8FF; color: #0B2A3D; font-size: 8pt; text-transform: uppercase; padding: 7px 8px; border-bottom: 1.5px solid #0B2A3D; border-right: 1px solid #cbd5e1; }
            table.items th:last-child, table.items td:last-child { border-right: none; }
            table.items td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0; font-size: 8.5pt; }
            .totals-wrap { display: table; width: 100%; border-top: 1.5px solid #0B2A3D; }
            .totals-left { display: table-cell; width: 55%; padding: 10px 14px; vertical-align: top; font-size: 8pt; color: #475569; }
            .totals-right { display: table-cell; width: 45%; border-left: 1px solid #cbd5e1; vertical-align: top; }
            .sum-table { width: 100%; border-collapse: collapse; }
            .sum-table td { padding: 5px 10px; border-bottom: 1px solid #e2e8f0; font-size: 8.5pt; }
            .sum-table tr.grand td { background: #0B2A3D; color: #ffffff; font-weight: bold; font-size: 9.5pt; border-bottom: none; }
            .doc-footer { padding: 8px 14px; border-top: 1px solid #cbd5e1; font-size: 7.5pt; color: #64748b; text-align: center; }
        </style></head><body><div class="doc-box">
            <div class="doc-header">
                <div class="doc-header-left">
                    <div style="font-size:12pt;font-weight:bold;">' . $esc($companyName) . '</div>
                    ' . ($companyAddr !== '' ? '<div style="font-size:8pt;opacity:0.9;margin-top:2px;">' . $esc($companyAddr) . '</div>' : '') . '
                    <div style="font-size:8pt;opacity:0.9;margin-top:2px;">'
                        . ($companyGstin !== '' ? 'GSTIN: ' . $esc($companyGstin) : '')
                        . ($companyPan !== '' ? ' | PAN: ' . $esc($companyPan) : '')
                    . '</div>
                    <div style="font-size:8pt;opacity:0.9;margin-top:2px;">'
                        . ($companyPhone !== '' ? 'Phone: ' . $esc($companyPhone) : '')
                        . ($companyEmail !== '' ? ' | Email: ' . $esc($companyEmail) : '')
                    . '</div>
                </div>
                <div class="doc-header-right">
                    <div class="doc-title">PURCHASE BILL</div>
                    <div style="font-size:8.5pt;margin-top:4px;">Bill #: <strong>' . $esc($docNumber) . '</strong></div>
                    <div style="font-size:8pt;margin-top:2px;">Status: <strong>' . $esc($status) . '</strong></div>
                </div>
            </div>
            <div class="meta-grid">
                <div class="meta-col">
                    <div class="lbl">Supplier / Vendor</div>
                    <div style="font-size:9.5pt;font-weight:bold;">' . $esc($supplierName) . '</div>
                    <div style="margin-top:2px;">GSTIN: ' . $esc($supplierGstin) . '</div>
                    ' . ($supplierPhone !== '' ? '<div>Phone: ' . $esc($supplierPhone) . '</div>' : '') . '
                    ' . ($supplierEmail !== '' ? '<div>Email: ' . $esc($supplierEmail) . '</div>' : '') . '
                </div>
                <div class="meta-col">
                    <div class="lbl">Bill Details</div>
                    <div><strong>Vendor Invoice #:</strong> ' . $esc($vendorInv) . '</div>
                    <div style="margin-top:2px;"><strong>Bill Date:</strong> ' . $esc($docDate) . '</div>
                    <div style="margin-top:2px;"><strong>Due Date:</strong> ' . $esc($dueDate) . '</div>
                </div>
            </div>
            <table class="items">
                <thead>
                    <tr>
                        <th style="width:5%;">#</th>
                        <th style="width:36%;text-align:left;">Item / Description</th>
                        <th style="width:12%;">HSN/SAC</th>
                        <th style="width:12%;text-align:right;">Qty</th>
                        <th style="width:13%;text-align:right;">Rate</th>
                        <th style="width:8%;">GST</th>
                        <th style="width:14%;text-align:right;">Amount</th>
                    </tr>
                </thead>
                <tbody>' . $rowsHtml . '</tbody>
            </table>
            <div class="totals-wrap">
                <div class="totals-left">
                    <strong>ITC Reconciliation Note:</strong><br>
                    Eligible for GSTR-2B Input Tax Credit subject to supplier filing.<br><br>
                    <strong>Authorized Signatory</strong><br>
                    ' . $esc($companyName) . '
                </div>
                <div class="totals-right">
                    <table class="sum-table">
                        <tr><td>Taxable Subtotal</td><td style="text-align:right;">&#8377;' . number_format($subTotal, 2) . '</td></tr>'
                        . ($cgstAmt > 0 ? '<tr><td>CGST</td><td style="text-align:right;">&#8377;' . number_format($cgstAmt, 2) . '</td></tr>' : '')
                        . ($sgstAmt > 0 ? '<tr><td>SGST</td><td style="text-align:right;">&#8377;' . number_format($sgstAmt, 2) . '</td></tr>' : '')
                        . ($igstAmt > 0 ? '<tr><td>IGST</td><td style="text-align:right;">&#8377;' . number_format($igstAmt, 2) . '</td></tr>' : '')
                        . ($cgstAmt == 0 && $sgstAmt == 0 && $igstAmt == 0 ? '<tr><td>Total Tax</td><td style="text-align:right;">&#8377;' . number_format($totalTax, 2) . '</td></tr>' : '')
                        . '<tr class="grand"><td>Grand Total</td><td style="text-align:right;">&#8377;' . number_format($grandTotal, 2) . '</td></tr>
                        <tr><td>Paid / Disbursed</td><td style="text-align:right;">&#8377;' . number_format($amountPaid, 2) . '</td></tr>
                        <tr><td><strong>Balance Payable</strong></td><td style="text-align:right;"><strong>&#8377;' . number_format($amountDue, 2) . '</strong></td></tr>
                    </table>
                </div>
            </div>
            <div class="doc-footer">Computer Generated Purchase Bill &bull; Powered by BillPro</div>
        </div></body></html>';

        $rendered = self::renderHtmlToPdf($html, "Purchase Bill - " . $docNumber, (string)$docNumber);
        if (!empty($rendered)) {
            return $rendered;
        }

        // Fallback if Dompdf unavailable
        $lines = [];
        $lines[] = "PURCHASE VENDOR BILL";
        $lines[] = "==========================================================";
        $lines[] = "Recipient / Buyer: " . self::sanitize($companyName);
        $lines[] = "Bill No: " . self::sanitize($docNumber) . " | Vendor Inv #: " . self::sanitize($vendorInv);
        $lines[] = "Supplier: " . self::sanitize($supplierName) . " | Total: INR " . number_format($grandTotal, 2);
        return self::buildPdfDocument("Purchase Bill - " . $docNumber, $lines);
    }

    /**
     * Generate a complete, compliant PDF-1.4 for a Quotation.
     * Uses Dompdf to render the pixel-accurate original printable document if available,
     * falling back seamlessly to pure PHP standard format for test mocks.
     */
    public static function generateQuotationPdf(array $quotation, array $company, array $items = []): string
    {
        $docNumber = $quotation['quotation_number'] ?? ('QT-' . ($quotation['id'] ?? '000'));

        if (!empty($quotation['id'])) {
            try {
                $ctrl = new \WTSBill\Controllers\SalesController();
                $res = $ctrl->quotationPrint(new \WTSBill\Core\Request(['id' => $quotation['id'], 'pdf_mode' => '1']), (int)$quotation['id']);
                if ($res->getStatusCode() === 200) {
                    $rendered = self::renderHtmlToPdf($res->getContent(), "Quotation - " . $docNumber, (string)$docNumber);
                    if (!empty($rendered)) {
                        return $rendered;
                    }
                }
            } catch (\Throwable $e) {
                // fall through to fallback
            }
        }

        return self::buildFallbackQuotationPdf($quotation, $company, $items);
    }

    /**
     * Fallback pure-PHP generator for synthetic quotation mocks.
     */
    public static function buildFallbackQuotationPdf(array $quotation, array $company, array $items = []): string
    {
        $companyId = (int)($quotation['company_id'] ?? ($company['id'] ?? 1));
        $branchId = !empty($quotation['branch_id']) ? (int)$quotation['branch_id'] : null;
        $branding = \WTSBill\Services\CompanyBrandingService::getCompanyBranding($companyId, $branchId);

        $docNumber = $quotation['quotation_number'] ?? ('QT-' . ($quotation['id'] ?? '000'));
        $docDate = $quotation['quotation_date'] ?? date('Y-m-d');
        $validUntil = $quotation['valid_until'] ?? date('Y-m-d', strtotime('+30 days'));
        $customerName = $quotation['customer_name'] ?? 'Valued Customer';
        $customerPhone = $quotation['customer_phone'] ?? '';
        $customerEmail = $quotation['customer_email'] ?? '';
        $companyName = $company['legal_name'] ?? ($company['name'] ?? 'WIS TECHNOSAVVY PVT LTD');
        $companyGstin = $company['gstin'] ?? '27AADCW7577N1ZE';
        $companyPan = $company['pan'] ?? 'AADCW7577N';
        $grandTotal = number_format((float)($quotation['grand_total'] ?? 0), 2);
        $status = strtoupper((string)($quotation['status'] ?? 'SENT'));

        $lines = [];
        $lines[] = "COMMERCIAL SALES QUOTATION";
        $lines[] = "==========================================================";
        $lines[] = "Issuer:         " . self::sanitize($companyName);
        $lines[] = "GSTIN:          " . self::sanitize($companyGstin) . "  |  PAN: " . self::sanitize($companyPan);
        $lines[] = "Quotation No:   " . self::sanitize($docNumber);
        $lines[] = "Quotation Date: " . self::sanitize($docDate) . "    Valid Until: " . self::sanitize($validUntil);
        $lines[] = "Status:         " . self::sanitize($status);
        $lines[] = "----------------------------------------------------------";
        $lines[] = "Client Name:    " . self::sanitize($customerName);
        if ($customerPhone) {
            $lines[] = "Client Phone:   " . self::sanitize($customerPhone);
        }
        if ($customerEmail) {
            $lines[] = "Client Email:   " . self::sanitize($customerEmail);
        }
        $lines[] = "----------------------------------------------------------";
        $lines[] = sprintf("%-4s %-26s %-6s %-10s %-10s", "#", "Item Description", "Qty", "Rate", "Amount");
        $lines[] = "----------------------------------------------------------";

        $idx = 1;
        foreach ($items as $item) {
            $name = substr((string)($item['product_name'] ?? ($item['item_name'] ?? 'Item')), 0, 24);
            $qty = (string)($item['quantity'] ?? '1');
            $rate = number_format((float)($item['unit_price'] ?? 0), 2);
            $total = number_format((float)($item['total_amount'] ?? ($item['total'] ?? 0)), 2);
            $lines[] = sprintf("%-4d %-26s %-6s %-10s %-10s", $idx++, self::sanitize($name), $qty, $rate, $total);
        }
        if (empty($items)) {
            $lines[] = sprintf("%-4d %-26s %-6s %-10s %-10s", 1, "Estimated Products / Services", "1", $grandTotal, $grandTotal);
        }

        $lines[] = "----------------------------------------------------------";
        $lines[] = sprintf("%40s: INR %s", "Quotation Total", $grandTotal);
        $lines[] = "----------------------------------------------------------";
        $lines[] = "TERMS AND CONDITIONS:";
        $lines[] = "1. Payment : against order confirmation.";
        $lines[] = "2. Delivery : immediate after PO.";
        $lines[] = "3. Validity : 30 days from date of quotation.";

        if (!empty($branding['show_signature_quotation'])) {
            $lines[] = "Authorized Signatory: " . self::sanitize($companyName);
        }
        if (!empty($branding['show_stamp_quotation'])) {
            $lines[] = "[Official Company Stamp Affixed]";
        }

        $lines[] = "==========================================================";
        $lines[] = "Thank you for your business. Terms & Conditions apply.";
        $lines[] = "Computer Generated Quotation - Powered by BillPro";

        return self::buildPdfDocument("Quotation - " . $docNumber, $lines);
    }

    /**
     * Assemble text lines into standard binary PDF-1.4 format.
     */
    private static function buildPdfDocument(string $title, array $lines): string
    {
        $stream = "BT\n/F1 8.5 Tf\n13.5 TL\n40 805 Td\n";
        foreach ($lines as $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $stream .= "({$escaped}) '\n";
        }
        $stream .= "ET";
        $streamLen = strlen($stream);

        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objects[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>";
        $objects[4] = "<< /Length {$streamLen} >>\nstream\n{$stream}\nendstream";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>";
        $objects[6] = "<< /Title (" . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $title) . ") /Producer (BillPro PDF Engine) >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $num => $obj) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$obj}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R /Info 6 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function sanitize(string $text): string
    {
        return preg_replace('/[^\x20-\x7E]/', '', $text);
    }
}

