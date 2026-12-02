<?php

declare(strict_types=1);

namespace WTSBill\Services;

use WTSBill\Core\Database;
use WTSBill\Core\Exceptions\ValidationException;
use WTSBill\Core\Session;
use WTSBill\Repositories\ProductRepository;

/**
 * Product & Inventory Management Domain Service.
 * Implements business validation, SKU uniqueness enforcement, GST compliance,
 * and stock balance reconciliation.
 */
class ProductService
{
    protected ProductRepository $productRepo;

    public function __construct(?ProductRepository $productRepo = null)
    {
        $this->productRepo = $productRepo ?? new ProductRepository();
    }

    /**
     * Retrieve catalog listing with search and category relationships.
     */
    public function getCatalog(string $search = ''): array
    {
        return $this->productRepo->getCatalog($search);
    }

    /**
     * Find a product by ID.
     */
    public function getProduct(int $id): ?array
    {
        return $this->productRepo->find($id);
    }

    /**
     * Validate and create a new inventory product.
     *
     * @throws ValidationException
     */
    public function createProduct(array $data): array
    {
        $errors = $this->validateProductData($data);
        if (!empty($errors)) {
            throw new ValidationException($errors, 'Product validation failed.');
        }

        $companyId = Session::getCompanyId() ?? 1;
        $sku = strtoupper(trim((string)($data['sku'] ?? '')));
        if ($sku === '') {
            $sku = 'SKU-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        }

        // Enforce SKU uniqueness within the company
        $existing = $this->productRepo->findBySku($sku);
        if ($existing !== null) {
            throw new ValidationException([
                'sku' => "SKU '{$sku}' is already assigned to product '{$existing['name']}'."
            ], 'Product code / SKU already exists.');
        }

        $salesPrice = round((float)($data['sales_price'] ?? ($data['selling_price'] ?? 0)), 2);
        $purchasePrice = round((float)($data['purchase_price'] ?? 0), 2);
        $taxRate = (float)($data['tax_rate'] ?? ($data['gst_rate'] ?? 18.0));
        $openingStock = (float)($data['opening_stock'] ?? ($data['current_stock'] ?? 0));
        $minStock = (float)($data['min_stock_alert'] ?? 10.0);

        // Normalize payload to fit database schema
        $insertData = [
            'company_id' => $companyId,
            'name' => trim((string)$data['name']),
            'sku' => $sku,
            'category_id' => !empty($data['category_id']) ? (int)$data['category_id'] : null,
            'unit' => !empty($data['unit']) ? trim((string)$data['unit']) : 'Pcs',
            'hsn_sac' => !empty($data['hsn_sac']) ? trim((string)$data['hsn_sac']) : (!empty($data['hsn_code']) ? trim((string)$data['hsn_code']) : null),
            'sales_price' => $salesPrice,
            'selling_price' => $salesPrice,
            'purchase_price' => $purchasePrice,
            'tax_rate' => $taxRate,
            'gst_rate' => $taxRate,
            'current_stock' => $openingStock,
            'opening_stock' => $openingStock,
            'min_stock_alert' => $minStock,
            'barcode' => !empty($data['barcode']) ? trim((string)$data['barcode']) : null,
            'description' => !empty($data['description']) ? trim((string)$data['description']) : null,
            'product_type' => !empty($data['product_type']) ? trim((string)$data['product_type']) : 'Goods',
            'is_active' => isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        Database::beginTransaction();
        try {
            $productId = (int)$this->productRepo->create($insertData);

            // If opening stock exists, initialize stock balance in default warehouse (auto-creating if needed)
            if ($openingStock > 0) {
                $defaultWarehouse = Database::selectOne(
                    "SELECT id FROM warehouses WHERE company_id = ? ORDER BY id ASC LIMIT 1",
                    [$companyId]
                );
                if (!$defaultWarehouse) {
                    $branchId = (int)(Session::getBranchId() ?? 1);
                    $warehouseId = (int)Database::insert('warehouses', [
                        'company_id' => $companyId,
                        'branch_id' => $branchId,
                        'name' => 'Main Warehouse',
                        'code' => 'WH-MAIN',
                        'is_default' => 1,
                        'is_active' => 1,
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                } else {
                    $warehouseId = (int)$defaultWarehouse['id'];
                }

                Database::insert('stock_balances', [
                    'company_id' => $companyId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'quantity' => $openingStock,
                    'reserved_quantity' => 0.000,
                    'available_quantity' => $openingStock,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            Database::commit();

            return array_merge($insertData, ['id' => $productId]);
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Validate and update an existing product.
     *
     * @throws ValidationException
     */
    public function updateProduct(int $id, array $data): array
    {
        $existing = $this->productRepo->find($id);
        if ($existing === null) {
            throw new ValidationException(['id' => 'Product does not exist.'], 'Product not found.');
        }

        $errors = $this->validateProductData($data, true);
        if (!empty($errors)) {
            throw new ValidationException($errors, 'Product validation failed.');
        }

        $sku = strtoupper(trim((string)($data['sku'] ?? $existing['sku'])));
        if ($sku === '') {
            $sku = 'SKU-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        }

        // Enforce SKU uniqueness excluding current product
        $duplicate = $this->productRepo->findBySku($sku, $id);
        if ($duplicate !== null) {
            throw new ValidationException([
                'sku' => "SKU '{$sku}' is already assigned to product '{$duplicate['name']}'."
            ], 'Product code / SKU already exists.');
        }

        $salesPrice = round((float)($data['sales_price'] ?? ($data['selling_price'] ?? $existing['sales_price'])), 2);
        $purchasePrice = round((float)($data['purchase_price'] ?? $existing['purchase_price']), 2);
        $taxRate = (float)($data['tax_rate'] ?? ($data['gst_rate'] ?? $existing['tax_rate']));

        $updateData = [
            'name' => trim((string)($data['name'] ?? $existing['name'])),
            'sku' => $sku,
            'category_id' => !empty($data['category_id']) ? (int)$data['category_id'] : $existing['category_id'],
            'unit' => !empty($data['unit']) ? trim((string)$data['unit']) : $existing['unit'],
            'hsn_sac' => isset($data['hsn_sac']) ? trim((string)$data['hsn_sac']) : $existing['hsn_sac'],
            'sales_price' => $salesPrice,
            'selling_price' => $salesPrice,
            'purchase_price' => $purchasePrice,
            'tax_rate' => $taxRate,
            'gst_rate' => $taxRate,
            'min_stock_alert' => isset($data['min_stock_alert']) ? (float)$data['min_stock_alert'] : (float)$existing['min_stock_alert'],
            'barcode' => isset($data['barcode']) ? trim((string)$data['barcode']) : $existing['barcode'],
            'description' => isset($data['description']) ? trim((string)$data['description']) : $existing['description'],
            'is_active' => isset($data['is_active']) ? (int)(bool)$data['is_active'] : (int)$existing['is_active'],
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $this->productRepo->update($id, $updateData);

        return array_merge($existing, $updateData);
    }

    /**
     * Delete or deactivate a product.
     */
    public function deleteProduct(int $id): bool
    {
        $existing = $this->productRepo->find($id);
        if ($existing === null) {
            return false;
        }

        // Soft-deactivate by setting is_active = 0
        $this->productRepo->update($id, [
            'is_active' => 0,
            'updated_at' => date('Y-m-d H:i:s')
        ]);

        return true;
    }

    /**
     * Validate product input fields.
     */
    protected function validateProductData(array $data, bool $isUpdate = false): array
    {
        $errors = [];

        if (!$isUpdate || isset($data['name'])) {
            $name = trim((string)($data['name'] ?? ''));
            if ($name === '') {
                $errors['name'] = 'Please enter an item name.';
            } elseif (strlen($name) < 2) {
                $errors['name'] = 'Item name must be at least 2 characters.';
            } elseif (strlen($name) > 255) {
                $errors['name'] = 'Item name cannot exceed 255 characters.';
            } else {
                $companyId = (int)(\WTSBill\Core\Session::getCompanyId() ?? 1);
                $dupNameQuery = "SELECT id FROM `products` WHERE company_id = ? AND LOWER(name) = LOWER(?) AND deleted_at IS NULL" . ($isUpdate && !empty($data['id']) ? " AND id != ?" : "") . " LIMIT 1";
                $nameParams = ($isUpdate && !empty($data['id'])) ? [$companyId, $name, (int)$data['id']] : [$companyId, $name];
                if (\WTSBill\Core\Database::selectOne($dupNameQuery, $nameParams)) {
                    $errors['name'] = 'This item name already exists.';
                }
            }
        }

        if (!$isUpdate || isset($data['sku'])) {
            $sku = trim((string)($data['sku'] ?? ''));
            if ($sku !== '') {
                if (strlen($sku) < 2) {
                    $errors['sku'] = 'SKU must be at least 2 characters.';
                } elseif (strlen($sku) > 100) {
                    $errors['sku'] = 'SKU cannot exceed 100 characters.';
                } else {
                    $companyId = (int)(\WTSBill\Core\Session::getCompanyId() ?? 1);
                    $dupSkuQuery = "SELECT id, name FROM `products` WHERE company_id = ? AND sku = ? AND deleted_at IS NULL" . ($isUpdate && !empty($data['id']) ? " AND id != ?" : "") . " LIMIT 1";
                    $params = ($isUpdate && !empty($data['id'])) ? [$companyId, $sku, (int)$data['id']] : [$companyId, $sku];
                    $existingSku = \WTSBill\Core\Database::selectOne($dupSkuQuery, $params);
                    if ($existingSku) {
                        $errors['sku'] = "SKU '{$sku}' is already assigned to '{$existingSku['name']}'.";
                    }
                }
            }
        }

        if (!$isUpdate || isset($data['sales_price'])) {
            $sp = trim((string)($data['sales_price'] ?? ''));
            if ($sp === '' || !is_numeric($sp) || (float)$sp < 0) {
                $errors['sales_price'] = 'Please enter a valid non-negative selling price.';
            }
        }

        if (isset($data['purchase_price']) && trim((string)$data['purchase_price']) !== '') {
            if (!is_numeric($data['purchase_price']) || (float)$data['purchase_price'] < 0) {
                $errors['purchase_price'] = 'Purchase price must be a non-negative number.';
            }
        }

        if (isset($data['opening_stock']) && trim((string)$data['opening_stock']) !== '') {
            if (!is_numeric($data['opening_stock']) || (float)$data['opening_stock'] < 0) {
                $errors['opening_stock'] = 'Opening stock must be a non-negative quantity.';
            }
        }

        if (isset($data['tax_rate']) && trim((string)$data['tax_rate']) !== '') {
            if (!is_numeric($data['tax_rate']) || (float)$data['tax_rate'] < 0 || (float)$data['tax_rate'] > 100) {
                $errors['tax_rate'] = 'GST tax rate must be between 0% and 100%.';
            }
        }

        return $errors;
    }
}
