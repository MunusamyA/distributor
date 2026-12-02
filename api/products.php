<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
|--------------------------------------------------------------------------
| Product integer codes
|--------------------------------------------------------------------------
| product_type       : 1=Raw Material, 2=Finished Product, 3=Consumable
| purchase_tax_type  : 1=Inclusive, 2=Exclusive
| sale_tax_type      : 1=Inclusive, 2=Exclusive
| seller_type_id     : Seller Type Master ID for product pricing
| track_batch        : 0=No, 1=Yes
| track_expiry       : 0=No, 1=Yes
| status             : 0=Inactive, 1=Active
|--------------------------------------------------------------------------
*/

function product_tenant_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('Product management is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);

    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id, b.company_id, b.branch_name, c.company_name
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :branch_id
           AND b.status = 1
           AND c.status = 1
         LIMIT 1'
    );
    $stmt->execute([':branch_id' => $branchId]);
    $context = $stmt->fetch();

    if (!$context) {
        json_error('Your assigned tenant branch is invalid or inactive.', 403);
    }

    return [
        'branch_id' => (int)$context['branch_id'],
        'company_id' => (int)$context['company_id'],
        'branch_name' => (string)$context['branch_name'],
        'company_name' => (string)$context['company_name'],
    ];
}

function product_require_schema(): void
{
    static $checked = false;
    if ($checked) return;

    foreach (['units', 'sales_types', 'product_sales_prices', 'stock_opening_movements'] as $tableName) {
        $tableStmt = db()->prepare(
            'SELECT COUNT(*)
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name'
        );
        $tableStmt->execute([':table_name' => $tableName]);

        if ((int)$tableStmt->fetchColumn() !== 1) {
            json_error(
                'Product database update is required.',
                500,
                ['schema' => 'Run product-master-v2.sql. Missing table: ' . $tableName]
            );
        }
    }

    $required = [
        'subcategory_id',
        'primary_unit_id',
        'secondary_unit_id',
        'pricing_unit_id',
        'secondary_conversion',
        'hsn_id',
        'enter_mrp',
        'gst_type',
        'final_mrp',
        'purchase_price',
        'purchase_tax_type',
        'sale_price',
        'sale_tax_type',
    ];

    $placeholders = implode(',', array_fill(0, count($required), '?'));

    $stmt = db()->prepare(
        'SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME IN (' . $placeholders . ')'
    );
    $stmt->execute(array_merge(['products'], $required));

    $found = array_map('strtolower', array_column($stmt->fetchAll(), 'COLUMN_NAME'));
    $missing = array_values(array_diff($required, $found));

    if ($missing !== []) {
        json_error(
            'Product database update is required.',
            500,
            ['schema' => 'Run product-master-v2.sql. Missing columns: ' . implode(', ', $missing)]
        );
    }

    // Product Sales Price names are read from sales_types; no duplicate name snapshot is required.


    $checked = true;
}

function product_generate_code(int $branchId): string
{
    $stmt = db()->prepare(
        "SELECT product_code
         FROM products
         WHERE branch_id = :branch_id
           AND product_code REGEXP '^PRD[0-9]+$'
         ORDER BY CAST(SUBSTRING(product_code, 4) AS UNSIGNED) DESC
         LIMIT 1"
    );
    $stmt->execute([':branch_id' => $branchId]);

    $lastCode = (string)($stmt->fetchColumn() ?: '');
    $nextNumber = 1;

    if ($lastCode !== '' && preg_match('/^PRD([0-9]+)$/i', $lastCode, $matches)) {
        $nextNumber = ((int)$matches[1]) + 1;
    }

    return 'PRD' . str_pad((string)$nextNumber, 4, '0', STR_PAD_LEFT);
}

function product_id_from_reference($value): int
{
    if (!is_string($value) || trim($value) === '') {
        json_error('Encrypted Product reference is required.', 422, [
            'ref' => 'Product reference is required.',
        ]);
    }

    try {
        return decryptReference(trim($value), 'product');
    } catch (Throwable $exception) {
        json_error('Invalid Product reference.', 422, [
            'ref' => 'Invalid Product reference.',
        ]);
    }

    return 0;
}

function product_clean_decimal(
    $value,
    string $field,
    string $label,
    int $places = 2,
    bool $nullable = false
): ?float {
    if ($value === '' || $value === null) {
        return $nullable ? null : 0.0;
    }

    if (!is_numeric($value)) {
        json_error('Product validation failed.', 422, [
            $field => $label . ' must be numeric.',
        ]);
    }

    $number = round((float)$value, $places);

    if ($number < 0) {
        json_error('Product validation failed.', 422, [
            $field => $label . ' must be zero or greater.',
        ]);
    }

    return $number;
}

function product_clean_enum(
    $value,
    string $field,
    string $label,
    array $allowed
): int {
    if (!is_numeric($value)) {
        json_error('Product validation failed.', 422, [
            $field => 'Select a valid ' . $label . '.',
        ]);
    }

    $number = (int)$value;

    if (!in_array($number, $allowed, true)) {
        json_error('Product validation failed.', 422, [
            $field => 'Select a valid ' . $label . '.',
        ]);
    }

    return $number;
}

function product_type_label(int $value): string
{
    return [
        1 => 'Raw Material',
        2 => 'Finished Product',
        3 => 'Consumable',
    ][$value] ?? 'Unknown';
}

function product_tax_type_label(int $value): string
{
    return [
        1 => 'Inclusive',
        2 => 'Exclusive',
    ][$value] ?? 'Unknown';
}

function product_category_record(
    int $branchId,
    int $categoryId,
    bool $requireActive = true
): array {
    $sql = 'SELECT id, category_code, category_name, status
            FROM categories
            WHERE id = :id
              AND branch_id = :branch_id
              AND parent_id IS NULL';

    if ($requireActive) {
        $sql .= ' AND status = 1';
    }

    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':id' => $categoryId,
        ':branch_id' => $branchId,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        json_error('Product validation failed.', 422, [
            'category_id' => $requireActive
                ? 'Select an active Category.'
                : 'Selected Category was not found.',
        ]);
    }

    $row['id'] = (int)$row['id'];
    $row['status'] = (int)$row['status'];

    return $row;
}

function product_subcategory_record(
    int $branchId,
    int $subcategoryId,
    int $categoryId,
    bool $requireActive = true
): array {
    $sql = 'SELECT s.id, s.parent_id, s.category_code, s.category_name, s.status,
                   p.category_name AS parent_category_name, p.status AS parent_status
            FROM categories s
            INNER JOIN categories p ON p.id = s.parent_id
            WHERE s.id = :id
              AND s.branch_id = :branch_id
              AND s.parent_id = :category_id
              AND p.branch_id = s.branch_id
              AND p.parent_id IS NULL';

    if ($requireActive) {
        $sql .= ' AND s.status = 1 AND p.status = 1';
    }

    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':id' => $subcategoryId,
        ':branch_id' => $branchId,
        ':category_id' => $categoryId,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        json_error('Product validation failed.', 422, [
            'subcategory_id' => $requireActive
                ? 'Select an active Subcategory under the selected Category.'
                : 'Selected Subcategory was not found under this Category.',
        ]);
    }

    foreach (['id', 'parent_id', 'status', 'parent_status'] as $key) {
        $row[$key] = (int)$row[$key];
    }

    return $row;
}

function product_hsn_record(int $branchId, int $hsnId, bool $requireActive = true): array
{
    $sql = 'SELECT id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate, status
            FROM hsn_master
            WHERE id = :id AND branch_id = :branch_id';

    if ($requireActive) {
        $sql .= ' AND status = 1';
    }

    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $hsnId, ':branch_id' => $branchId]);
    $row = $stmt->fetch();

    if (!$row) {
        json_error('Product validation failed.', 422, [
            'hsn_id' => $requireActive
                ? 'Select an active HSN.'
                : 'Selected HSN was not found.',
        ]);
    }

    $row['id'] = (int)$row['id'];
    $row['status'] = (int)$row['status'];

    foreach (['gst_rate', 'cgst_rate', 'sgst_rate', 'igst_rate', 'cess_rate'] as $key) {
        $row[$key] = (float)$row[$key];
    }

    return $row;
}

function product_unit_record(
    int $branchId,
    int $unitId,
    string $field,
    bool $requireActive = true
): array {
    $sql = 'SELECT id, unit_code, unit_name, unit_symbol, status
            FROM units
            WHERE id = :id
              AND branch_id = :branch_id';

    if ($requireActive) {
        $sql .= ' AND status = 1';
    }

    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':id' => $unitId,
        ':branch_id' => $branchId,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        json_error('Product validation failed.', 422, [
            $field => $requireActive
                ? 'Select an active Unit.'
                : 'Selected Unit was not found.',
        ]);
    }

    $row['id'] = (int)$row['id'];
    $row['status'] = (int)$row['status'];

    return $row;
}

function product_category_options(int $branchId, int $includeId = 0): array
{
    $sql = 'SELECT id, category_code, category_name, status
            FROM categories
            WHERE branch_id = :branch_id
              AND parent_id IS NULL
              AND (status = 1';

    $params = [':branch_id' => $branchId];

    if ($includeId > 0) {
        $sql .= ' OR id = :include_id';
        $params[':include_id'] = $includeId;
    }

    $sql .= ') ORDER BY category_name ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['status'] = (int)$row['status'];
    }
    unset($row);

    return $rows;
}

function product_subcategory_options(
    int $branchId,
    int $categoryId,
    int $includeId = 0
): array {
    if ($categoryId < 1) return [];

    $sql = 'SELECT s.id, s.parent_id, s.category_code, s.category_name, s.status
            FROM categories s
            INNER JOIN categories p ON p.id = s.parent_id
            WHERE s.branch_id = :branch_id
              AND s.parent_id = :category_id
              AND p.branch_id = s.branch_id
              AND p.parent_id IS NULL
              AND ((s.status = 1 AND p.status = 1)';

    $params = [
        ':branch_id' => $branchId,
        ':category_id' => $categoryId,
    ];

    if ($includeId > 0) {
        $sql .= ' OR s.id = :include_id';
        $params[':include_id'] = $includeId;
    }

    $sql .= ') ORDER BY s.category_name ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['parent_id'] = (int)$row['parent_id'];
        $row['status'] = (int)$row['status'];
    }
    unset($row);

    return $rows;
}

function product_hsn_options(int $branchId, int $includeId = 0): array
{
    $sql = 'SELECT id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate, status
            FROM hsn_master
            WHERE branch_id = :branch_id AND (status = 1';

    $params = [':branch_id' => $branchId];

    if ($includeId > 0) {
        $sql .= ' OR id = :include_id';
        $params[':include_id'] = $includeId;
    }

    $sql .= ') ORDER BY hsn_code ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['status'] = (int)$row['status'];

        foreach (['gst_rate', 'cgst_rate', 'sgst_rate', 'igst_rate', 'cess_rate'] as $key) {
            $row[$key] = (float)$row[$key];
        }
    }
    unset($row);

    return $rows;
}

function product_unit_options(
    int $branchId,
    int $includePrimaryId = 0,
    int $includeSecondaryId = 0
): array {
    $includeIds = array_values(array_unique(array_filter([
        $includePrimaryId,
        $includeSecondaryId,
    ], static fn($id) => (int)$id > 0)));

    $sql = 'SELECT id, unit_code, unit_name, unit_symbol, status
            FROM units
            WHERE branch_id = :branch_id
              AND (status = 1';

    $params = [':branch_id' => $branchId];

    if ($includeIds !== []) {
        $holders = [];

        foreach ($includeIds as $index => $id) {
            $key = ':unit_' . $index;
            $holders[] = $key;
            $params[$key] = (int)$id;
        }

        $sql .= ' OR id IN (' . implode(',', $holders) . ')';
    }

    $sql .= ') ORDER BY unit_name ASC, unit_symbol ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['status'] = (int)$row['status'];
    }
    unset($row);

    return $rows;
}



function product_seller_type_record(
    int $branchId,
    int $sellerTypeId,
    bool $requireActive = true
): array {
    $sql = 'SELECT id, seller_type_name, markup_type, markup_value, profit_gst_percent, sort_order, status
            FROM sales_types
            WHERE id = :id
              AND branch_id = :branch_id';

    if ($requireActive) {
        $sql .= ' AND status = 1';
    }

    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':id' => $sellerTypeId,
        ':branch_id' => $branchId,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        json_error('Product validation failed.', 422, [
            'sale_prices_json' => $requireActive
                ? 'Select an active Seller Type.'
                : 'Selected Seller Type was not found.',
        ]);
    }

    $row['id'] = (int)$row['id'];
    $row['sort_order'] = (int)$row['sort_order'];
    $row['status'] = (int)$row['status'];
    return $row;
}

function product_seller_type_options(int $branchId, array $includeIds = [], bool $includeAll = false): array
{
    $includeIds = array_values(array_unique(array_filter(array_map('intval', $includeIds), static function ($id) {
        return $id > 0;
    })));

    $sql = 'SELECT id, seller_type_name, markup_type, markup_value, profit_gst_percent, sort_order, status
            FROM sales_types
            WHERE branch_id = :branch_id';
    $params = [':branch_id' => $branchId];

    if (!$includeAll) {
        $sql .= ' AND (status = 1';
        if ($includeIds !== []) {
            $holders = [];
            foreach ($includeIds as $index => $id) {
                $key = ':seller_type_' . $index;
                $holders[] = $key;
                $params[$key] = $id;
            }
            $sql .= ' OR id IN (' . implode(',', $holders) . ')';
        }
        $sql .= ')';
    }

    $sql .= ' ORDER BY sort_order ASC, seller_type_name ASC, id ASC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['sort_order'] = (int)$row['sort_order'];
        $row['status'] = (int)$row['status'];
    }
    unset($row);

    return $rows;
}

function product_secondary_unit_rate(float $primaryUnitRate, ?float $secondaryConversion): ?float
{
    if ($secondaryConversion === null || $secondaryConversion <= 0) {
        return null;
    }

    // Keep more precision internally. Final line amount should be rounded only after quantity multiplication.
    return round($primaryUnitRate / $secondaryConversion, 6);
}

/** Normalize entered Product Master purchase cost to the same ex-GST
 * pricing basis used by purchase receipts; do not rewrite old saved prices. */
function product_effective_pricing_cost(float $cost,int $taxType,float $gst): float
{
    return round($taxType===1 ? $cost/(1+max(0.,$gst)/100) : $cost,2);
}

function product_sale_prices(
    int $branchId,
    int $productId,
    float $purchasePrice,
    ?float $secondaryConversion = null
): array {
    $stmt = db()->prepare(
        'SELECT sp.id, sp.seller_type_id,
                st.seller_type_name, st.status AS seller_type_status,
                sp.markup_type, sp.markup_value, st.profit_gst_percent, sp.sale_price, sp.status
         FROM product_sales_prices sp
         INNER JOIN sales_types st
           ON st.id = sp.seller_type_id
          AND st.branch_id = sp.branch_id
         WHERE sp.branch_id = :branch_id
           AND sp.product_id = :product_id
           AND sp.status = 1
         ORDER BY st.sort_order ASC, st.seller_type_name ASC, sp.id ASC'
    );
    $stmt->execute([
        ':branch_id' => $branchId,
        ':product_id' => $productId,
    ]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $salePrice = round((float)$row['sale_price'], 2);
        $profit = round($salePrice - $purchasePrice, 2);
        $profitMargin = $salePrice > 0
            ? round(($profit / $salePrice) * 100, 2)
            : 0.0;

        $rows[] = [
            'id' => (int)$row['id'],
            'seller_type_id' => (int)$row['seller_type_id'],
            'seller_type_name' => (string)$row['seller_type_name'],
            'seller_type_status' => (int)$row['seller_type_status'],
            'markup_type' => (int)$row['markup_type'],
            'markup_value' => (float)$row['markup_value'],
            'sale_price' => $salePrice,
            'secondary_sale_price' => product_secondary_unit_rate($salePrice, $secondaryConversion),
            'profit' => $profit,
            'profit_margin' => $profitMargin,
            'status' => (int)$row['status'],
        ];
    }

    return $rows;
}

function product_sale_price_map(int $branchId, array $productIds): array
{
    $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), static function ($id) {
        return $id > 0;
    })));

    if ($productIds === []) {
        return [];
    }

    $holders = [];
    $params = [':branch_id' => $branchId];

    foreach ($productIds as $index => $id) {
        $key = ':product_' . $index;
        $holders[] = $key;
        $params[$key] = $id;
    }

    $stmt = db()->prepare(
        'SELECT sp.product_id, sp.seller_type_id, st.seller_type_name,
                sp.markup_type, sp.markup_value, st.profit_gst_percent, sp.sale_price
         FROM product_sales_prices sp
         INNER JOIN sales_types st
           ON st.id = sp.seller_type_id
          AND st.branch_id = sp.branch_id
         WHERE sp.branch_id = :branch_id
           AND sp.status = 1
           AND sp.product_id IN (' . implode(',', $holders) . ')
         ORDER BY sp.product_id ASC, st.sort_order ASC, st.seller_type_name ASC'
    );
    $stmt->execute($params);

    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $productId = (int)$row['product_id'];
        if (!isset($map[$productId])) {
            $map[$productId] = [];
        }

        $map[$productId][] = [
            'seller_type_id' => (int)$row['seller_type_id'],
            'seller_type_name' => (string)$row['seller_type_name'],
            'markup_type' => (int)$row['markup_type'],
            'markup_value' => (float)$row['markup_value'],
            'sale_price' => (float)$row['sale_price'],
            'profit_gst_percent' => (float)$row['profit_gst_percent'],
        ];
    }

    return $map;
}

function product_parse_sale_prices(
    array $data,
    int $branchId,
    float $purchasePrice,
    float $finalMrp,
    int $existingProductId = 0
): array {
    $raw = $data['sale_prices_json'] ?? ($data['sale_prices'] ?? []);

    if (is_string($raw)) {
        $raw = trim($raw);
        if ($raw === '') {
            $raw = [];
        } else {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                json_error('Product validation failed.', 422, [
                    'sale_prices_json' => 'Sale Base Pricing data is invalid.',
                ]);
            }
            $raw = $decoded;
        }
    }

    if (!is_array($raw)) {
        json_error('Product validation failed.', 422, [
            'sale_prices_json' => 'Sale Base Pricing data is invalid.',
        ]);
    }

    $rows = [];
    $seen = [];

    foreach (array_values($raw) as $index => $item) {
        if (!is_array($item)) {
            json_error('Product validation failed.', 422, [
                'sale_prices_json' => 'Sale Base Pricing row ' . ($index + 1) . ' is invalid.',
            ]);
        }

        $sellerTypeId = positive_id($item['seller_type_id'] ?? 0);
        if (isset($seen[$sellerTypeId])) {
            json_error('Product validation failed.', 422, [
                'sale_prices_json' => 'The same Seller Type cannot be added twice.',
            ]);
        }
        $seen[$sellerTypeId] = true;

        $sellerType = product_seller_type_record($branchId, $sellerTypeId, false);
        if ((int)$sellerType['status'] !== 1) {
            // An inactive type may be retained only if this product already used it.
            // New products and new associations must always use active Seller Types.
            if ($existingProductId < 1) {
                json_error('Product validation failed.', 422, [
                    'sale_prices_json' => 'Only active Seller Types can be added to a Product.',
                ]);
            }
            $oldLink = db()->prepare(
                'SELECT id FROM product_sales_prices
                 WHERE branch_id=:branch_id AND product_id=:product_id
                   AND seller_type_id=:seller_type_id AND status=1 LIMIT 1'
            );
            $oldLink->execute([
                ':branch_id' => $branchId,
                ':product_id' => $existingProductId,
                ':seller_type_id' => $sellerTypeId,
            ]);
            if (!$oldLink->fetchColumn()) {
                json_error('Product validation failed.', 422, [
                    'sale_prices_json' => 'Inactive Seller Type cannot be newly linked to a Product.',
                ]);
            }
        }

        $markupType = product_clean_enum(
            $item['markup_type'] ?? 1,
            'sale_prices_json',
            'Markup Type',
            [1, 2]
        );

        $markupValue = product_clean_decimal(
            $item['markup_value'] ?? 0,
            'sale_prices_json',
            'Markup Value',
            2
        );

        $markupAmount = $markupType === 2
            ? $markupValue
            : round($purchasePrice * $markupValue / 100, 2);

        $salePrice = round($purchasePrice + $markupAmount + $markupAmount * (float)$sellerType['profit_gst_percent'] / 100, 2);

        if ($finalMrp > 0 && $salePrice > $finalMrp + 0.001) {
            json_error('Product validation failed.', 422, [
                'sale_prices_json' => 'Row ' . ($index + 1) . ': Sale Price cannot exceed Final MRP.',
            ]);
        }

        $rows[] = [
            'seller_type_id' => $sellerTypeId,
            'seller_type_name' => (string)$sellerType['seller_type_name'],
            'markup_type' => $markupType,
            'markup_value' => $markupValue,
            'sale_price' => $salePrice,
        ];
    }

    return $rows;
}

function product_legacy_sale_price(array $salePrices): float
{
    foreach ($salePrices as $row) {
        if (strcasecmp((string)($row['seller_type_name'] ?? ''), 'Retail') === 0) {
            return round((float)$row['sale_price'], 2);
        }
    }

    return $salePrices !== []
        ? round((float)$salePrices[0]['sale_price'], 2)
        : 0.0;
}

function product_sync_sale_prices(
    int $branchId,
    int $productId,
    int $userId,
    array $salePrices
): void {
    $delete = db()->prepare(
        'DELETE FROM product_sales_prices
         WHERE branch_id = :branch_id
           AND product_id = :product_id'
    );
    $delete->execute([
        ':branch_id' => $branchId,
        ':product_id' => $productId,
    ]);

    if ($salePrices === []) {
        return;
    }

    $insert = db()->prepare(
        'INSERT INTO product_sales_prices
         (
            branch_id,
            product_id,
            seller_type_id,
            markup_type,
            markup_value,
            sale_price,
            status,
            created_by,
            created_at,
            updated_at
         )
         VALUES
         (
            :branch_id,
            :product_id,
            :seller_type_id,
            :markup_type,
            :markup_value,
            :sale_price,
            1,
            :created_by,
            NOW(),
            NOW()
         )'
    );

    foreach ($salePrices as $row) {
        $insert->execute([
            ':branch_id' => $branchId,
            ':product_id' => $productId,
            ':seller_type_id' => (int)$row['seller_type_id'],
            ':markup_type' => (int)$row['markup_type'],
            ':markup_value' => (float)$row['markup_value'],
            ':sale_price' => (float)$row['sale_price'],
            ':created_by' => $userId,
        ]);
    }
}

function product_final_mrp(
    float $enterMrp,
    int $gstType,
    ?array $hsn
): float {
    if ($gstType === 1) {
        return round($enterMrp, 2);
    }

    $gstRate = $hsn ? (float)($hsn['gst_rate'] ?? 0) : 0.0;
    $cessRate = $hsn ? (float)($hsn['cess_rate'] ?? 0) : 0.0;
    return round($enterMrp + ($enterMrp * ($gstRate + $cessRate) / 100), 2);
}

function product_form_options(
    int $branchId,
    int $categoryId = 0,
    int $subcategoryId = 0,
    int $hsnId = 0,
    int $primaryUnitId = 0,
    int $secondaryUnitId = 0,
    array $sellerTypeIncludeIds = []
): array {
    return [
        'categories' => product_category_options($branchId, $categoryId),
        'subcategories' => product_subcategory_options($branchId, $categoryId, $subcategoryId),
        'hsn_codes' => product_hsn_options($branchId, $hsnId),
        'units' => product_unit_options($branchId, $primaryUnitId, $secondaryUnitId),
        'sales_types' => product_seller_type_options($branchId, $sellerTypeIncludeIds),
    ];
}

function product_record_for_tenant(array $context, int $id): array
{
    $stmt = db()->prepare(
        'SELECT p.id, p.branch_id, p.category_id, p.subcategory_id,
                p.product_code, p.product_name, p.product_type,
                p.primary_unit_id, p.secondary_unit_id, p.pricing_unit_id, p.secondary_conversion,
                p.hsn_id,
                p.enter_mrp, p.gst_type, p.final_mrp,
                p.purchase_price, p.purchase_tax_type,
                p.sale_price, p.sale_tax_type,
                p.reorder_level, p.track_batch, p.track_expiry,
                p.status, p.created_by, p.created_at, p.updated_at,

                c.category_code,
                c.category_name,

                sc.category_code AS subcategory_code,
                sc.category_name AS subcategory_name,

                pu.unit_code AS primary_unit_code,
                pu.unit_name AS primary_unit_name,
                pu.unit_symbol AS primary_unit_symbol,

                su.unit_code AS secondary_unit_code,
                su.unit_name AS secondary_unit_name,
                su.unit_symbol AS secondary_unit_symbol,

                h.hsn_code,
                h.description AS hsn_description,
                h.gst_rate,
                h.cgst_rate,
                h.sgst_rate,
                h.igst_rate,
                h.cess_rate
         FROM products p
         INNER JOIN categories c
           ON c.id = p.category_id
          AND c.branch_id = p.branch_id
          AND c.parent_id IS NULL
         LEFT JOIN categories sc
           ON sc.id = p.subcategory_id
          AND sc.branch_id = p.branch_id
          AND sc.parent_id = p.category_id
         INNER JOIN units pu
           ON pu.id = p.primary_unit_id
          AND pu.branch_id = p.branch_id
         LEFT JOIN units su
           ON su.id = p.secondary_unit_id
          AND su.branch_id = p.branch_id
         LEFT JOIN hsn_master h
           ON h.id = p.hsn_id AND h.branch_id = p.branch_id
         WHERE p.id = :id
           AND p.branch_id = :branch_id
         LIMIT 1'
    );
    $stmt->execute([
        ':id' => $id,
        ':branch_id' => (int)$context['branch_id'],
    ]);

    $row = $stmt->fetch();

    if (!$row) {
        json_error('Product was not found.', 404);
    }

    foreach ([
        'id',
        'branch_id',
        'category_id',
        'product_type',
        'primary_unit_id',
        'gst_type',
        'purchase_tax_type',
        'sale_tax_type',
        'track_batch',
        'track_expiry',
        'status',
        'created_by',
    ] as $key) {
        $row[$key] = (int)$row[$key];
    }

    $row['subcategory_id'] = $row['subcategory_id'] === null ? null : (int)$row['subcategory_id'];
    $row['secondary_unit_id'] = $row['secondary_unit_id'] === null ? null : (int)$row['secondary_unit_id'];
    $row['pricing_unit_id'] = $row['pricing_unit_id'] === null ? null : (int)$row['pricing_unit_id'];
    $row['hsn_id'] = $row['hsn_id'] === null ? null : (int)$row['hsn_id'];

    foreach ([
        'secondary_conversion',
        'enter_mrp',
        'final_mrp',
        'purchase_price',
        'sale_price',
        'reorder_level',
        'gst_rate',
        'cgst_rate',
        'sgst_rate',
        'igst_rate',
        'cess_rate',
    ] as $key) {
        $row[$key] = $row[$key] === null ? null : (float)$row[$key];
    }

    $row['product_type_label'] = product_type_label((int)$row['product_type']);
    $row['gst_type_label'] = product_tax_type_label((int)$row['gst_type']);
    $row['purchase_tax_type_label'] = product_tax_type_label((int)$row['purchase_tax_type']);
    $row['sale_tax_type_label'] = product_tax_type_label((int)$row['sale_tax_type']);
    $row['sale_prices'] = product_sale_prices(
        (int)$context['branch_id'],
        (int)$row['id'],
        product_effective_pricing_cost((float)$row['purchase_price'],(int)$row['purchase_tax_type'],(float)($row['gst_rate']??0)),
        $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion']
    );
    $isSecondaryPriced = $row['pricing_unit_id'] !== null
        && $row['pricing_unit_id'] === $row['secondary_unit_id'];
    if ($isSecondaryPriced) {
        foreach ($row['sale_prices'] as &$saleUnitRow) {
            $saleUnitRow['secondary_sale_price'] = (float)$saleUnitRow['sale_price'];
        }
        unset($saleUnitRow);
    }
    $row['secondary_purchase_price'] = $isSecondaryPriced
        ? (float)$row['purchase_price'] : product_secondary_unit_rate(
            (float)$row['purchase_price'],
            $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion']
        );
    $row['secondary_sale_price'] = $isSecondaryPriced
        ? (float)$row['sale_price'] : product_secondary_unit_rate(
            (float)$row['sale_price'],
            $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion']
        );
    $row['ref'] = encryptReference('product', (int)$row['id']);

    return $row;
}

function product_assert_unique_code(
    int $branchId,
    string $code,
    int $excludeId = 0
): void {
    $sql = 'SELECT id
            FROM products
            WHERE branch_id = :branch_id
              AND product_code = :product_code';

    $params = [
        ':branch_id' => $branchId,
        ':product_code' => $code,
    ];

    if ($excludeId > 0) {
        $sql .= ' AND id <> :id';
        $params[':id'] = $excludeId;
    }

    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    if ($stmt->fetchColumn()) {
        json_error('Product Code already exists.', 409, [
            'product_code' => 'This Product Code is already in use.',
        ]);
    }
}

function pf_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('Product management is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) json_error('No active branch is assigned to your account.', 403);

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id, b.company_id
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :branch_id AND b.status = 1 AND c.status = 1
         LIMIT 1'
    );
    $stmt->execute([':branch_id' => $branchId]);
    $row = $stmt->fetch();
    if (!$row) json_error('Your assigned tenant branch is invalid or inactive.', 403);

    return ['branch_id' => (int)$row['branch_id'], 'company_id' => (int)$row['company_id']];
}

function pf_require_schema(): void
{
    $requiredTables = ['products','units','sales_types','product_sales_prices','brands','variants','categories','hsn_master','stock_transactions','product_batches','stock_opening_movements'];
    foreach ($requiredTables as $table) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t');
        $stmt->execute([':t' => $table]);
        if ((int)$stmt->fetchColumn() !== 1) {
            json_error('Product database schema is incomplete.', 500, ['schema' => 'Missing required table: ' . $table]);
        }
    }

    $requiredColumns = [
        'brand_id','variant_id','mrp','mrp_unit_id','base_selling_price','pricing_unit_id',
        'opening_stock_qty','opening_stock_unit_id','opening_stock_small_qty',
        'minimum_stock_qty','minimum_stock_unit_id','minimum_stock_small_qty',
        'reorder_unit_id','reorder_small_qty','barcode','description','product_image'
    ];
    $placeholders = implode(',', array_fill(0, count($requiredColumns), '?'));
    $stmt = db()->prepare(
        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (' . $placeholders . ')'
    );
    $stmt->execute(array_merge(['products'], $requiredColumns));
    $found = array_map('strtolower', array_column($stmt->fetchAll(), 'COLUMN_NAME'));
    $missing = array_values(array_diff($requiredColumns, $found));
    if ($missing) {
        json_error('Product database schema is incomplete.', 500, ['schema' => 'Missing required Product columns: ' . implode(', ', $missing)]);
    }
}

function pf_generate_code(int $branchId): string
{
    $stmt = db()->prepare(
        "SELECT product_code FROM products
         WHERE branch_id = :branch_id AND product_code REGEXP '^PRD[0-9]+$'
         ORDER BY CAST(SUBSTRING(product_code, 4) AS UNSIGNED) DESC LIMIT 1"
    );
    $stmt->execute([':branch_id' => $branchId]);
    $last = (string)($stmt->fetchColumn() ?: '');
    $next = 1;
    if ($last !== '' && preg_match('/^PRD([0-9]+)$/i', $last, $m)) $next = ((int)$m[1]) + 1;
    return 'PRD' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
}

function pf_id_from_ref($value): int
{
    if (!is_string($value) || trim($value) === '') json_error('Product reference is required.', 422, ['ref' => 'Product reference is required.']);
    try {
        return decryptReference(trim($value), 'product');
    } catch (Throwable $e) {
        json_error('Invalid Product reference.', 422, ['ref' => 'Invalid Product reference.']);
    }
    return 0;
}

function pf_decimal($value, string $field, string $label, int $places = 2, bool $nullable = false): ?float
{
    if ($value === '' || $value === null) return $nullable ? null : 0.0;
    if (!is_numeric($value)) json_error('Product validation failed.', 422, [$field => $label . ' must be numeric.']);
    $n = round((float)$value, $places);
    if (!is_finite($n) || $n < 0) json_error('Product validation failed.', 422, [$field => $label . ' must be a finite number, zero or greater.']);
    return $n;
}

function pf_master_record(string $table, string $nameColumn, int $branchId, int $id, string $field, bool $active = true): array
{
    $sql = "SELECT id, {$nameColumn}, status FROM {$table} WHERE id = :id AND branch_id = :branch_id";
    if ($active) $sql .= ' AND status = 1';
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $id, ':branch_id' => $branchId]);
    $row = $stmt->fetch();
    if (!$row) json_error('Product validation failed.', 422, [$field => 'Select a valid active value.']);
    $row['id'] = (int)$row['id'];
    $row['status'] = (int)$row['status'];
    return $row;
}

function pf_unit_record(int $branchId, int $id, string $field, bool $active = true): array
{
    $sql = 'SELECT id, unit_code, unit_name, unit_symbol, status FROM units WHERE id = :id AND branch_id = :branch_id';
    if ($active) $sql .= ' AND status = 1';
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $id, ':branch_id' => $branchId]);
    $row = $stmt->fetch();
    if (!$row) json_error('Product validation failed.', 422, [$field => 'Select a valid active Unit.']);
    $row['id'] = (int)$row['id'];
    $row['status'] = (int)$row['status'];
    return $row;
}

function pf_category_record(int $branchId, int $id): array
{
    $stmt = db()->prepare('SELECT id, category_name, status FROM categories WHERE id = :id AND branch_id = :branch_id AND parent_id IS NULL AND status = 1 LIMIT 1');
    $stmt->execute([':id' => $id, ':branch_id' => $branchId]);
    $row = $stmt->fetch();
    if (!$row) json_error('Product validation failed.', 422, ['category_id' => 'Select an active Category.']);
    return $row;
}

function pf_hsn_record(int $branchId, int $id): array
{
    $stmt = db()->prepare('SELECT id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate, status FROM hsn_master WHERE id = :id AND branch_id = :branch_id AND status = 1 LIMIT 1');
    $stmt->execute([':id' => $id, ':branch_id' => $branchId]);
    $row = $stmt->fetch();
    if (!$row) json_error('Product validation failed.', 422, ['hsn_id' => 'Select an active HSN.']);
    foreach (['gst_rate','cgst_rate','sgst_rate','igst_rate','cess_rate'] as $k) $row[$k] = (float)$row[$k];
    return $row;
}

function pf_options(int $branchId): array
{
    $fetch = static function (string $sql, array $params = []): array {
        $stmt = db()->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
    };

    $brands = $fetch('SELECT id, brand_name, status FROM brands WHERE branch_id = :b AND status = 1 ORDER BY brand_name', [':b' => $branchId]);
    $variants = $fetch('SELECT id, variant_name, status FROM variants WHERE branch_id = :b AND status = 1 ORDER BY variant_name', [':b' => $branchId]);
    $categories = $fetch('SELECT id, category_code, category_name, status FROM categories WHERE branch_id = :b AND parent_id IS NULL AND status = 1 ORDER BY category_name', [':b' => $branchId]);
    $units = $fetch('SELECT id, unit_code, unit_name, unit_symbol, status FROM units WHERE branch_id = :b AND status = 1 ORDER BY unit_name, unit_symbol', [':b' => $branchId]);
    $hsn = $fetch('SELECT id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate, status FROM hsn_master WHERE branch_id = :b AND status = 1 ORDER BY hsn_code', [':b' => $branchId]);
    $types = $fetch('SELECT id, seller_type_name AS sales_type_name, markup_type, markup_value, profit_gst_percent, sort_order, status FROM sales_types WHERE branch_id = :b AND status = 1 ORDER BY sort_order, seller_type_name', [':b' => $branchId]);

    foreach ([$brands, $variants, $categories, $units, $types] as &$rows) {
        foreach ($rows as &$row) {
            if (isset($row['id'])) $row['id'] = (int)$row['id'];
            if (isset($row['status'])) $row['status'] = (int)$row['status'];
            if (isset($row['sort_order'])) $row['sort_order'] = (int)$row['sort_order'];
        }
        unset($row);
    }
    unset($rows);
    foreach ($hsn as &$row) {
        $row['id'] = (int)$row['id']; $row['status'] = (int)$row['status'];
        foreach (['gst_rate','cgst_rate','sgst_rate','igst_rate','cess_rate'] as $k) $row[$k] = (float)$row[$k];
    }
    unset($row);

    return ['brands'=>$brands,'variants'=>$variants,'categories'=>$categories,'units'=>$units,'hsn_codes'=>$hsn,'sales_types'=>$types];
}

function pf_small_value(float $value, int $unitId, int $baseUnitId, int $secondaryUnitId, ?float $conversion): float
{
    if ($secondaryUnitId > 0 && $conversion !== null && $conversion > 0) {
        if ($unitId === $secondaryUnitId) return $value;
        if ($unitId === $baseUnitId) return $value / $conversion;
        return 0.0;
    }
    return $unitId === $baseUnitId ? $value : 0.0;
}

function pf_small_qty(float $qty, int $unitId, int $baseUnitId, int $secondaryUnitId, ?float $conversion): float
{
    if ($secondaryUnitId > 0 && $conversion !== null && $conversion > 0) {
        if ($unitId === $secondaryUnitId) return round($qty, 3);
        if ($unitId === $baseUnitId) return round($qty * $conversion, 3);
        return 0.0;
    }
    return $unitId === $baseUnitId ? round($qty, 3) : 0.0;
}

/**
 * Keep the last valid selling prices when Product Master rules are edited.
 * Product Form submits markup rules, not selling prices; it must not zero
 * existing prices or erase the purchase-rate snapshot on every edit.
 */
function pf_sales_prices(array $data, int $branchId, array $existing = [], float $purchasePrice = 0.0): array
{
    $raw = $data['sales_prices_json'] ?? '[]';
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        json_error('Product validation failed.', 422, [
            'sales_prices_json' => 'Sales Type Pricing data is invalid.',
        ]);
    }

    $previous = [];
    foreach ($existing as $row) {
        $id = (int)($row['sales_type_id'] ?? 0);
        if ($id > 0) {
            $previous[$id] = $row;
        }
    }

    $rows = [];
    $seen = [];
    foreach (array_values($raw) as $index => $item) {
        if (!is_array($item)) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Invalid Sales Type Pricing row.',
            ]);
        }
        $typeId = (int)($item['sales_type_id'] ?? 0);
        if ($typeId < 1 || isset($seen[$typeId])) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Each Sales Type must appear once.',
            ]);
        }
        $seen[$typeId] = true;

        $stmt = db()->prepare(
            'SELECT id, seller_type_name, profit_gst_percent, status FROM sales_types
             WHERE id = :id AND branch_id = :branch_id LIMIT 1'
        );
        $stmt->execute([':id' => $typeId, ':branch_id' => $branchId]);
        $type = $stmt->fetch();
        if (!$type || ((int)$type['status'] !== 1 && !isset($previous[$typeId]))) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Sales Type is inactive or invalid.',
            ]);
        }

        $markupType = (int)($item['markup_type'] ?? 1);
        if (!in_array($markupType, [1, 2], true)) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Invalid Markup Type.',
            ]);
        }
        $markupValue = pf_decimal(
            $item['markup_value'] ?? 0,
            'sales_prices_json',
            'Markup Value',
            2
        ) ?? 0.0;
        if ($markupValue < 0) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Markup cannot be negative.',
            ]);
        }

        $old = $previous[$typeId] ?? null;
        $savedRate = $old === null ? 0.0 : max(0.0, round((float)($old['selling_price'] ?? 0), 2));
        $changedRule = $old === null
            || $markupType !== (int)($old['markup_type'] ?? 1)
            || abs($markupValue - (float)($old['markup_value'] ?? 0)) > 0.0001;

        // The Product Form explicitly chooses Auto (cost + markup) or Manual.
        // For legacy callers omitting the mode, retain the previous safe logic.
        $rateMode = trim((string)($item['price_mode'] ?? ''));
        if ($rateMode !== '' && !in_array($rateMode, ['auto', 'manual'], true)) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Invalid pricing mode.',
            ]);
        }
        $profitGst = $type['profit_gst_percent'] ?? null;
        if ($rateMode !== 'manual' && (!is_numeric($profitGst) || !is_finite((float)$profitGst)
            || (float)$profitGst < 0 || (float)$profitGst > 100)) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Invalid Profit GST in Sales Type Master.',
            ]);
        }
        $marginAmount = $markupType === 2 ? $markupValue : $purchasePrice * $markupValue / 100;
        $computed = $purchasePrice > 0
            ? round($purchasePrice + $marginAmount + $marginAmount * (float)$profitGst / 100, 2)
            : 0.0;
        if ($rateMode !== 'manual' && $purchasePrice > 0 && (!is_finite($computed) || $computed <= 0)) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Auto Selling Rate could not be calculated.',
            ]);
        }
        if ($rateMode === 'manual') {
            $savedRate = pf_decimal($item['selling_price'] ?? null,
                'sales_prices_json', 'Manual Selling Rate', 2) ?? 0.0;
            if ($savedRate <= 0) {
                json_error('Product validation failed.', 422, [
                    'sales_prices_json' => 'Row ' . ($index + 1) . ': Manual Selling Rate must be greater than zero.',
                ]);
            }
        } elseif ($rateMode === 'auto') {
            // Editing a legacy product with no cost must not erase a saved price.
            $savedRate = $computed > 0 ? $computed : $savedRate;
        } elseif ($purchasePrice > 0 && ($changedRule || $savedRate <= 0)) {
            $savedRate = $computed;
        }
        // MRP cap has already been converted into the selected selling-rate unit.
        $mrpBaseCap = isset($data['__mrp_base_cap']) ? (float)$data['__mrp_base_cap'] : 0.0;
        $previousPrice = $old === null ? 0.0 : (float)($old['selling_price'] ?? 0);
        if ($mrpBaseCap > 0 && $savedRate > $mrpBaseCap + 0.009
            && ($old === null || abs($savedRate - $previousPrice) > 0.009)) {
            json_error('Product validation failed.', 422, [
                'sales_prices_json' => 'Row ' . ($index + 1) . ': Selling Rate exceeds MRP per selected Rate Unit.',
            ]);
        }

        $rows[] = [
            'sales_type_id' => $typeId,
            'sales_type_name' => (string)$type['seller_type_name'],
            'markup_type' => $markupType,
            'markup_value' => $markupValue,
            'selling_price' => $savedRate,
        ];
    }
    return $rows;
}

/** Keep existing price-row IDs and audit information on ordinary product edits. */
function pf_sync_sales_prices(PDO $pdo, int $branchId, int $productId, int $userId, array $rows): void
{
    $ids = array_values(array_unique(array_map(
        static fn (array $row): int => (int)$row['sales_type_id'], $rows
    )));
    if (!$ids) {
        $delete = $pdo->prepare('DELETE FROM product_sales_prices WHERE branch_id = ? AND product_id = ?');
        $delete->execute([$branchId, $productId]);
        return;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $delete = $pdo->prepare(
        'DELETE FROM product_sales_prices
         WHERE branch_id = ? AND product_id = ?
           AND seller_type_id NOT IN (' . $placeholders . ')'
    );
    $delete->execute(array_merge([$branchId, $productId], $ids));

    $save = $pdo->prepare(
        'INSERT INTO product_sales_prices
         (branch_id, product_id, seller_type_id, markup_type, markup_value, sale_price, status, created_by, created_at, updated_at)
         VALUES (:b,:p,:s,:mt,:mv,:sp,1,:u,NOW(),NOW())
         ON DUPLICATE KEY UPDATE
           markup_type=VALUES(markup_type),
           markup_value=VALUES(markup_value),
           sale_price=VALUES(sale_price),
           status=1,
           updated_at=NOW()'
    );
    foreach ($rows as $row) {
        $save->execute([
            ':b' => $branchId,
            ':p' => $productId,
            ':s' => (int)$row['sales_type_id'],
            ':mt' => (int)$row['markup_type'],
            ':mv' => (float)$row['markup_value'],
            ':sp' => (float)$row['selling_price'],
            ':u' => $userId,
        ]);
    }
}

function pf_delete_product_image(?string $path): void
{
    $path = trim((string)$path);
    if ($path === '' || strpos($path, 'uploads/products/') !== 0) return;

    $fullPath = dirname(__DIR__) . '/' . ltrim($path, '/');
    $uploadRoot = realpath(dirname(__DIR__) . '/uploads/products');
    $filePath = realpath($fullPath);

    if ($uploadRoot && $filePath && strpos($filePath, $uploadRoot . DIRECTORY_SEPARATOR) === 0 && is_file($filePath)) {
        @unlink($filePath);
    }
}

function pf_upload_image(array $files, ?string $oldPath = null): ?string
{
    if (!isset($files['product_image']) || !is_array($files['product_image']) || (int)($files['product_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return $oldPath;
    $file = $files['product_image'];
    if ((int)$file['error'] !== UPLOAD_ERR_OK) json_error('Product image upload failed.', 422, ['product_image' => 'Unable to upload Product Image.']);
    if ((int)$file['size'] > 5 * 1024 * 1024) json_error('Product image upload failed.', 422, ['product_image' => 'Product Image must be 5 MB or smaller.']);

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string)$file['tmp_name']);
    $extMap = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($extMap[$mime])) json_error('Product image upload failed.', 422, ['product_image' => 'Use JPG, PNG or WEBP image.']);

    $dir = dirname(__DIR__) . '/uploads/products';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) json_error('Product image upload directory is unavailable.', 500);
    $name = 'product_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    $target = $dir . '/' . $name;
    if (!move_uploaded_file((string)$file['tmp_name'], $target)) json_error('Product image upload failed.', 500);

    if ($oldPath) pf_delete_product_image($oldPath);

    return 'uploads/products/' . $name;
}

function pf_product(int $branchId, int $id): array
{
    $stmt = db()->prepare(
        'SELECT p.*, b.brand_name, v.variant_name, c.category_name,
                bu.unit_name AS base_unit_name, bu.unit_symbol AS base_unit_symbol,
                su.unit_name AS secondary_unit_name, su.unit_symbol AS secondary_unit_symbol,
                h.hsn_code, h.description AS hsn_description, h.gst_rate, h.cgst_rate, h.sgst_rate, h.igst_rate, h.cess_rate
         FROM products p
         INNER JOIN categories c ON c.id = p.category_id AND c.branch_id = p.branch_id
         LEFT JOIN brands b ON b.id = p.brand_id AND b.branch_id = p.branch_id
         LEFT JOIN variants v ON v.id = p.variant_id AND v.branch_id = p.branch_id
         INNER JOIN units bu ON bu.id = p.primary_unit_id AND bu.branch_id = p.branch_id
         LEFT JOIN units su ON su.id = p.secondary_unit_id AND su.branch_id = p.branch_id
         LEFT JOIN hsn_master h ON h.id = p.hsn_id AND h.branch_id = p.branch_id
         WHERE p.id = :id AND p.branch_id = :b LIMIT 1'
    );
    $stmt->execute([':id'=>$id,':b'=>$branchId]);
    $row = $stmt->fetch();
    if (!$row) json_error('Product was not found.', 404);

    $sales = db()->prepare(
        'SELECT sp.seller_type_id AS sales_type_id, st.seller_type_name AS sales_type_name, sp.markup_type, sp.markup_value, st.profit_gst_percent, sp.sale_price AS selling_price
         FROM product_sales_prices sp
         INNER JOIN sales_types st ON st.id = sp.seller_type_id AND st.branch_id = sp.branch_id
         WHERE sp.branch_id = :b AND sp.product_id = :p AND sp.status = 1
         ORDER BY st.sort_order, st.seller_type_name'
    );
    $sales->execute([':b'=>$branchId,':p'=>$id]);
    $row['sales_prices'] = $sales->fetchAll();

    $row['ref'] = encryptReference('product', (int)$row['id']);
    $row['base_unit_id'] = (int)$row['primary_unit_id'];
    $row['conversion_qty'] = $row['secondary_conversion'];
    $row['opening_stock'] = $row['opening_stock_qty'];
    $row['minimum_stock'] = $row['minimum_stock_qty'];
    return $row;
}

/** Ledger posting is in the SAME DB transaction as the product. Amounts are smallest-unit qty. */
function product_post_opening_movement(PDO $pdo,int $branch,int $product,?int $batch,int $user,float $delta,float $rate,string $reference='product_opening_stock'): void {
    $delta=round($delta,3);
    if (abs($delta)<0.0005) return;
    $out=$delta<0 ? -$delta : 0.; $in=$delta>0 ? $delta : 0.;
    $stmt=$pdo->prepare('INSERT INTO stock_transactions
      (branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at)
      VALUES (?,?,?,?,?,?,CURDATE(),?,?,?,?,NOW())');
    $stmt->execute([$branch,$product,$batch,5,$reference,$product,$in,$out,max(0,$rate),$user]);
    $id=(int)$pdo->lastInsertId();
    $stmt=$pdo->prepare('INSERT INTO stock_opening_movements
       (branch_id,product_id,stock_transaction_id,qty_change,created_at) VALUES (?,?,?,?,NOW())');
    $stmt->execute([$branch,$product,$id,$delta]);
}
function product_opening_remaining(PDO $pdo,int $branch,int $product): float {
    $st=$pdo->prepare('SELECT COALESCE(SUM(qty_change),0) FROM stock_opening_movements WHERE branch_id=? AND product_id=?');
    $st->execute([$branch,$product]);
    return round((float)$st->fetchColumn(),3);
}

function product_v2_handle_form_route(string $method): void
{
    pf_require_schema();
    if ($method === 'GET' && isset($_GET['options'])) {
        $access = require_permission('product-form.php', ACTION_VIEW);
        $context = pf_context($access['user']);
        json_success('Product form options loaded.', [
            'allowed_actions'=>$access['actions'],
            'branch_id'=>(int)$context['branch_id'],
            'next_product_code'=>pf_generate_code($context['branch_id']),
            'options'=>pf_options($context['branch_id'])
        ]);
    }

    if ($method === 'GET' && isset($_GET['ref'])) {
        $access = require_permission('product-form.php', ACTION_VIEW);
        $context = pf_context($access['user']);
        $product = pf_product($context['branch_id'], pf_id_from_ref($_GET['ref']));
        json_success('Product loaded.', [
            'allowed_actions'=>$access['actions'],
            'product'=>$product,
            'options'=>pf_options($context['branch_id'])
        ]);
    }

    if (!in_array($method, ['POST','PUT'], true)) json_error('Method not allowed.', 405);

    $permission = $method === 'POST' ? ACTION_CREATE : ACTION_UPDATE;
    $access = require_permission('product-form.php', $permission);
    $user = $access['user'];
    $context = pf_context($user);
    $branchId = $context['branch_id'];
    $data = request_data();
    if (($data['purchase_quick_add'] ?? '') === '1') {
        if ($method !== 'POST') json_error('Quick Add only creates new products.', 422);
        if ((int)($data['expected_branch_id'] ?? 0) !== (int)$branchId) {
            json_error('The active branch changed. Reopen Purchase Entry.', 409);
        }
        if ((int)($data['hsn_id'] ?? 0) <= 0) {
            json_error('Select a valid branch HSN.', 422, ['hsn_id'=>'HSN is required for Purchase Entry.']);
        }
        // Purchase Entry posts the actual received quantity. Never add opening stock as well.
        $data['opening_stock_base_qty'] = '0';
        $data['opening_stock_secondary_qty'] = '0';
        $data['opening_batch_expiry'] = '';
        $data['status'] = '1';
    }

    require_fields($data, [
        'product_name'=>'Product Name is required.', 'brand_id'=>'Brand is required.', 'variant_id'=>'Variant is required.',
        'category_id'=>'Category is required.', 'base_unit_id'=>'Base Unit is required.', 'mrp'=>'MRP is required.',
        'mrp_unit_id'=>'MRP Unit is required.', 'purchase_tax_type'=>'Purchase Tax Type is required.'
    ]);

    $productId = 0;
    $old = null;
    if ($method === 'PUT') {
        $productId = pf_id_from_ref($data['ref'] ?? '');
        $old = pf_product($branchId, $productId);
    }

    $productName = preg_replace('/\s+/', ' ', trim((string)$data['product_name']));
    if ($productName === '' || mb_strlen($productName) > 180) json_error('Product validation failed.', 422, ['product_name'=>'Product Name must be within 180 characters.']);

    $brandId = (int)$data['brand_id'];
    $variantId = (int)$data['variant_id'];
    $categoryId = (int)$data['category_id'];
    if ($brandId < 1 || $variantId < 1 || $categoryId < 1) json_error('Product validation failed.', 422, ['product_name'=>'Select valid Product master values.']);
    pf_master_record('brands','brand_name',$branchId,$brandId,'brand_id',true);
    pf_master_record('variants','variant_name',$branchId,$variantId,'variant_id',true);
    pf_category_record($branchId,$categoryId);

    $hsnId = isset($data['hsn_id']) && (int)$data['hsn_id'] > 0 ? (int)$data['hsn_id'] : 0;
    $hsn = $hsnId > 0 ? pf_hsn_record($branchId, $hsnId) : null;

    $purchaseTaxType = (int)($data['purchase_tax_type'] ?? 0);
    if (!in_array($purchaseTaxType, [1, 2], true)) {
        json_error('Product validation failed.', 422, [
            'purchase_tax_type' => 'Select Inclusive or Exclusive Purchase Tax Type.',
        ]);
    }

    $baseUnitId = (int)$data['base_unit_id'];
    $secondaryUnitId = isset($data['secondary_unit_id']) && (int)$data['secondary_unit_id'] > 0 ? (int)$data['secondary_unit_id'] : 0;
    pf_unit_record($branchId,$baseUnitId,'base_unit_id',true);
    $conversion = null;
    if ($secondaryUnitId > 0) {
        pf_unit_record($branchId,$secondaryUnitId,'secondary_unit_id',true);
        if ($secondaryUnitId === $baseUnitId) json_error('Product validation failed.',422,['secondary_unit_id'=>'Secondary Unit must be different from Base Unit.']);
        $conversion = pf_decimal($data['conversion_qty'] ?? null,'conversion_qty','Conversion Quantity',3,true);
        if ($conversion === null || $conversion <= 0) json_error('Product validation failed.',422,['conversion_qty'=>'Conversion Quantity must be greater than zero.']);
    }

    // A saved rate may be per Base (BOX) or per Secondary (PCS). The Sales
    // API converts explicitly secondary-priced products to a Base-unit rate.
    // A blank/zero value means Base-unit price. Do not guess using MRP.
    $priceUnitInput = array_key_exists('pricing_unit_id', $data)
        ? (int)$data['pricing_unit_id']
        : (int)($old['pricing_unit_id'] ?? 0);
    if ($priceUnitInput < 0 || !in_array($priceUnitInput, [0, $baseUnitId, $secondaryUnitId], true)
        || ($priceUnitInput !== 0 && $secondaryUnitId === 0 && $priceUnitInput !== $baseUnitId)) {
        json_error('Invalid selling-rate unit.', 422, [
            'pricing_unit_id' => 'Choose Base Unit or a configured Secondary Unit.'
        ]);
    }
    $pricingUnitId = ($priceUnitInput === 0 || $priceUnitInput === $baseUnitId)
        ? null : $secondaryUnitId;

    $allowedUnitIds = [$baseUnitId];
    if ($secondaryUnitId > 0) {
        $allowedUnitIds[] = $secondaryUnitId;
    }

    $mrpUnitId = (int)$data['mrp_unit_id'];

    if (!in_array($mrpUnitId, $allowedUnitIds, true)) {
        json_error('Product validation failed.', 422, [
            'mrp_unit_id' =>
                'MRP Unit must be one of the configured Product Units.',
        ]);
    }

    $mrp = pf_decimal(
        $data['mrp'],
        'mrp',
        'MRP',
        2
    ) ?? 0.0;

    if ($mrp <= 0) {
        json_error('Product validation failed.', 422, [
            'mrp' => 'MRP must be greater than zero.',
        ]);
    }

    // Cost basis and configured selling rates use the selected price unit.
    // On edit this field is populated with its saved value; it is NEVER reset
    // to zero simply because no purchase invoice has been entered.
    $purchasePrice = pf_decimal(
        $data['purchase_price'] ?? ($old['purchase_price'] ?? 0),
        'purchase_price', 'Purchase / Opening Cost per Selling-Rate Unit', 2
    ) ?? 0.0;
    // Compare saved rate with MRP in the SAME unit. The Sales Billing API
    // converts an explicitly secondary-unit price to the primary/base rate.
    $mrpRateCap = $mrp;
    if ($secondaryUnitId > 0 && $conversion > 0 && $mrpUnitId !== ($pricingUnitId ?? $baseUnitId)) {
        $mrpRateCap = $pricingUnitId !== null
            ? $mrp / (float)$conversion : $mrp * (float)$conversion;
    }
    $ratePayload = $data;
    $ratePayload['__mrp_base_cap'] = round($mrpRateCap, 2);
    $salesPrices = pf_sales_prices(
        $ratePayload,
        $branchId,
        (array)($old['sales_prices'] ?? []),
        product_effective_pricing_cost($purchasePrice,$purchaseTaxType,(float)($hsn['gst_rate']??0))
    );
    $legacySalePrice = 0.0;
    foreach ($salesPrices as $row) {
        if (strcasecmp((string)$row['sales_type_name'], 'Retail') === 0
            && (float)$row['selling_price'] > 0) {
            $legacySalePrice = (float)$row['selling_price'];
            break;
        }
    }
    if ($legacySalePrice <= 0) {
        foreach ($salesPrices as $row) {
            if ((float)$row['selling_price'] > 0) {
                $legacySalePrice = (float)$row['selling_price'];
                break;
            }
        }
    }
    if ($legacySalePrice <= 0 && $old !== null) {
        $legacySalePrice = max(0.0, (float)($old['sale_price'] ?? 0));
    }

    $stock = [];

    foreach ([
        'opening' => [
            'base' => 'opening_stock_base_qty',
            'secondary' => 'opening_stock_secondary_qty',
            'label' => 'Opening Stock',
        ],
        'minimum' => [
            'base' => 'minimum_stock_base_qty',
            'secondary' => 'minimum_stock_secondary_qty',
            'label' => 'Minimum Stock',
        ],
        'reorder' => [
            'base' => 'reorder_base_qty',
            'secondary' => 'reorder_secondary_qty',
            'label' => 'Reorder Level',
        ],
    ] as $key => $cfg) {
        $baseQty = pf_decimal(
            $data[$cfg['base']] ?? 0,
            $cfg['base'],
            $cfg['label'] . ' Base Unit Quantity',
            3
        ) ?? 0.0;

        $secondaryQty = pf_decimal(
            $data[$cfg['secondary']] ?? 0,
            $cfg['secondary'],
            $cfg['label'] . ' Secondary Unit Quantity',
            3
        ) ?? 0.0;

        if ($baseQty < 0) {
            json_error('Product validation failed.', 422, [
                $cfg['base'] => 'Quantity cannot be negative.',
            ]);
        }

        if ($secondaryQty < 0) {
            json_error('Product validation failed.', 422, [
                $cfg['secondary'] => 'Quantity cannot be negative.',
            ]);
        }

        if ($secondaryUnitId < 1 && $secondaryQty > 0) {
            json_error('Product validation failed.', 422, [
                $cfg['secondary'] =>
                    'Configure a Secondary Unit before entering Secondary stock.',
            ]);
        }

        if ($secondaryUnitId > 0) {
            $smallQty =
                ($baseQty * (float)$conversion) +
                $secondaryQty;

            // Store normalized stock in Secondary Unit for compatibility
            // with existing stock/list/view logic.
            $storeQty = $smallQty;
            $storeUnitId = $secondaryUnitId;
        } else {
            $smallQty = $baseQty;
            $storeQty = $baseQty;
            $storeUnitId = $baseUnitId;
        }

        $stock[$key] = [
            'qty' => round($storeQty, 3),
            'unit_id' => $storeUnitId,
            'small_qty' => round($smallQty, 3),
        ];
    }

    $barcode = trim((string)($data['barcode'] ?? ''));
    $description = trim((string)($data['description'] ?? ''));
    $status = isset($data['status']) ? normalize_status($data['status']) : 1;
    $trackBatch = isset($data['track_batch']) ? normalize_status($data['track_batch']) : 0;
    $trackExpiry = $trackBatch === 1 && isset($data['track_expiry']) ? normalize_status($data['track_expiry']) : 0;
    $openingBatchExpiry = trim((string)($data['opening_batch_expiry'] ?? ''));
    if ($openingBatchExpiry !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $openingBatchExpiry);
        if (!$date || $date->format('Y-m-d') !== $openingBatchExpiry || $openingBatchExpiry < date('Y-m-d')) {
            json_error('Valid non-expired Opening Batch expiry date is required.',422,['opening_batch_expiry'=>'Enter a future expiry date or today.']);
        }
    }
    $oldImagePath = $old['product_image'] ?? null;
    $removeImage = isset($data['remove_product_image']) && (int)$data['remove_product_image'] === 1;

    if ($removeImage && $oldImagePath) {
        pf_delete_product_image((string)$oldImagePath);
        $oldImagePath = null;
    }

    $imagePath = pf_upload_image($_FILES, $oldImagePath);

    $pdo = db();
    try {
        $pdo->beginTransaction();
        // Lock branch to serialize inventory edits with Sales posting for this tenant.
        $branchLock=$pdo->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');
        $branchLock->execute([$branchId]);
        if (!$branchLock->fetchColumn()) throw new RuntimeException('Branch unavailable.');
        $previousOpening=0.; $openingDelta=$stock['opening']['small_qty'];
        $openingBatchId=null;
        if ($method === 'PUT') {
            $oldStmt=$pdo->prepare('SELECT * FROM products WHERE id=? AND branch_id=? FOR UPDATE');
            $oldStmt->execute([$productId,$branchId]);
            $lockedOld=$oldStmt->fetch(PDO::FETCH_ASSOC);
            if (!$lockedOld) throw new RuntimeException('Product no longer exists.');
            $previousOpening=(float)$lockedOld['opening_stock_small_qty'];
            $openingDelta=round($stock['opening']['small_qty']-$previousOpening,3);
            $priorMovement=$pdo->prepare('SELECT COUNT(*) FROM stock_transactions WHERE branch_id=? AND product_id=?');
            $priorMovement->execute([$branchId,$productId]);
            $hasMovements=(int)$priorMovement->fetchColumn()>0;
            // Unreconciled legacy product with NO movements: initialize its WHOLE
            // configured opening quantity, not merely the delta from the old form.
            if (!$hasMovements) $openingDelta=round($stock['opening']['small_qty'],3);
            if ($hasMovements && ((int)$lockedOld['track_batch']!==$trackBatch ||
                (int)$lockedOld['primary_unit_id']!==$baseUnitId ||
                (int)($lockedOld['secondary_unit_id']??0)!==$secondaryUnitId ||
                abs((float)($lockedOld['secondary_conversion']??1)-(float)($conversion??1))>.00001)) {
                throw new DomainException('Cannot change stock tracking or units after inventory movements. Use a controlled stock conversion.',422);
            }
            if (abs($openingDelta)>.0005 && $hasMovements) {
                $check=$pdo->prepare("SELECT COUNT(*) FROM stock_transactions WHERE branch_id=? AND product_id=? AND reference_type IN ('product_opening_stock','product_opening_adjustment')");
                $check->execute([$branchId,$productId]);
                if (!(int)$check->fetchColumn()) throw new DomainException('Legacy Opening Stock not reconciled. Complete the one-time opening migration before modifying opening quantities.',409);
            }
        }
        if ($trackBatch && $trackExpiry && $stock['opening']['small_qty']>0 && $method==='POST' && $openingBatchExpiry==='') {
            throw new DomainException('Expiry date is required to make batch-tracked opening stock sellable.',422);
        }

        if ($method === 'POST') {
            $productCode = pf_generate_code($branchId);
            $stmt = $pdo->prepare(
                'INSERT INTO products
                (branch_id,category_id,subcategory_id,product_code,product_name,product_type,
                 brand_id,variant_id,primary_unit_id,secondary_unit_id,secondary_conversion,hsn_id,
                 mrp,mrp_unit_id,base_selling_price,pricing_unit_id,
                 opening_stock_qty,opening_stock_unit_id,opening_stock_small_qty,
                 minimum_stock_qty,minimum_stock_unit_id,minimum_stock_small_qty,
                 reorder_level,reorder_unit_id,reorder_small_qty,
                 barcode,description,product_image,track_batch,track_expiry,status,
                 enter_mrp,gst_type,final_mrp,purchase_price,purchase_tax_type,sale_price,sale_tax_type,
                 created_by,created_at,updated_at)
                VALUES
                (:branch_id,:category_id,NULL,:product_code,:product_name,2,
                 :brand_id,:variant_id,:base_unit_id,:secondary_unit_id,:conversion,:hsn_id,
                 :mrp,:mrp_unit_id,:base_selling_price,:pricing_unit_id,
                 :opening_qty,:opening_unit,:opening_small,
                 :minimum_qty,:minimum_unit,:minimum_small,
                 :reorder_qty,:reorder_unit,:reorder_small,
                 :barcode,:description,:product_image,:track_batch,:track_expiry,:status,
                 :enter_mrp,1,:final_mrp,:purchase_price,:purchase_tax_type,:sale_price,2,
                 :created_by,NOW(),NOW())'
            );
            $stmt->execute([
                ':branch_id'=>$branchId,':category_id'=>$categoryId,':product_code'=>$productCode,':product_name'=>$productName,
                ':brand_id'=>$brandId,':variant_id'=>$variantId,':base_unit_id'=>$baseUnitId,':secondary_unit_id'=>$secondaryUnitId?:null,':conversion'=>$conversion,':hsn_id'=>$hsnId?:null,
                ':mrp'=>$mrp,':mrp_unit_id'=>$mrpUnitId,':pricing_unit_id'=>$pricingUnitId,
                ':enter_mrp'=>$mrp,':final_mrp'=>$mrp,':purchase_tax_type'=>$purchaseTaxType,
                ':purchase_price'=>$purchasePrice,':base_selling_price'=>$legacySalePrice,
                ':opening_qty'=>$stock['opening']['qty'],':opening_unit'=>$stock['opening']['unit_id'],':opening_small'=>$stock['opening']['small_qty'],
                ':minimum_qty'=>$stock['minimum']['qty'],':minimum_unit'=>$stock['minimum']['unit_id'],':minimum_small'=>$stock['minimum']['small_qty'],
                ':reorder_qty'=>$stock['reorder']['qty'],':reorder_unit'=>$stock['reorder']['unit_id'],':reorder_small'=>$stock['reorder']['small_qty'],
                ':barcode'=>$barcode!==''?$barcode:null,':description'=>$description!==''?$description:null,':product_image'=>$imagePath,
                ':track_batch'=>$trackBatch,':track_expiry'=>$trackExpiry,':status'=>$status,':sale_price'=>$legacySalePrice,':created_by'=>(int)$user['id']
            ]);
            $productId = (int)$pdo->lastInsertId();
        } else {
            $stmt = $pdo->prepare(
                'UPDATE products SET
                 category_id=:category_id,product_name=:product_name,brand_id=:brand_id,variant_id=:variant_id,
                 primary_unit_id=:base_unit_id,secondary_unit_id=:secondary_unit_id,secondary_conversion=:conversion,hsn_id=:hsn_id,
                 mrp=:mrp,mrp_unit_id=:mrp_unit_id,base_selling_price=:base_selling_price,pricing_unit_id=:pricing_unit_id,
                 opening_stock_qty=:opening_qty,opening_stock_unit_id=:opening_unit,opening_stock_small_qty=:opening_small,
                 minimum_stock_qty=:minimum_qty,minimum_stock_unit_id=:minimum_unit,minimum_stock_small_qty=:minimum_small,
                 reorder_level=:reorder_qty,reorder_unit_id=:reorder_unit,reorder_small_qty=:reorder_small,
                 barcode=:barcode,description=:description,product_image=:product_image,track_batch=:track_batch,track_expiry=:track_expiry,status=:status,
                 enter_mrp=:enter_mrp,final_mrp=:final_mrp,purchase_price=:purchase_price,purchase_tax_type=:purchase_tax_type,sale_price=:sale_price,
                 updated_at=NOW()
                 WHERE id=:id AND branch_id=:branch_id'
            );
            $stmt->execute([
                ':category_id'=>$categoryId,':product_name'=>$productName,':brand_id'=>$brandId,':variant_id'=>$variantId,
                ':base_unit_id'=>$baseUnitId,':secondary_unit_id'=>$secondaryUnitId?:null,':conversion'=>$conversion,':hsn_id'=>$hsnId?:null,
                ':mrp'=>$mrp,':mrp_unit_id'=>$mrpUnitId,':pricing_unit_id'=>$pricingUnitId,
                ':enter_mrp'=>$mrp,':final_mrp'=>$mrp,':purchase_tax_type'=>$purchaseTaxType,
                ':purchase_price'=>$purchasePrice,':base_selling_price'=>$legacySalePrice,
                ':opening_qty'=>$stock['opening']['qty'],':opening_unit'=>$stock['opening']['unit_id'],':opening_small'=>$stock['opening']['small_qty'],
                ':minimum_qty'=>$stock['minimum']['qty'],':minimum_unit'=>$stock['minimum']['unit_id'],':minimum_small'=>$stock['minimum']['small_qty'],
                ':reorder_qty'=>$stock['reorder']['qty'],':reorder_unit'=>$stock['reorder']['unit_id'],':reorder_small'=>$stock['reorder']['small_qty'],
                ':barcode'=>$barcode!==''?$barcode:null,':description'=>$description!==''?$description:null,':product_image'=>$imagePath,
                ':track_batch'=>$trackBatch,':track_expiry'=>$trackExpiry,':status'=>$status,':sale_price'=>$legacySalePrice,
                ':id'=>$productId,':branch_id'=>$branchId
            ]);
        }

        if (abs($openingDelta)>0.0005) {
            if ($trackBatch===1) {
                $batchNo='OPEN-'.$productId;
                $s=$pdo->prepare('SELECT id,stock_qty,expiry_date FROM product_batches WHERE branch_id=? AND product_id=? AND batch_no=? ORDER BY id LIMIT 1 FOR UPDATE');
                $s->execute([$branchId,$productId,$batchNo]);
                $openingBatch=$s->fetch(PDO::FETCH_ASSOC);
                $effectiveExpiry=$openingBatchExpiry!=='' ? $openingBatchExpiry : ($openingBatch['expiry_date']??null);
                if ($trackExpiry && (!$effectiveExpiry || $effectiveExpiry < date('Y-m-d'))) {
                    throw new DomainException('Valid Opening Batch expiry is needed for sellable opening stock.',422);
                }
                if (!$openingBatch) {
                    if ($openingDelta<0) throw new DomainException('Opening batch missing; cannot reduce inventory.',409);
                    $q=$pdo->prepare('INSERT INTO product_batches (branch_id,product_id,batch_no,expiry_date,mrp,purchase_rate,stock_qty,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,NOW(),NOW())');
                    $q->execute([$branchId,$productId,$batchNo,$effectiveExpiry,$mrp,$purchasePrice,$openingDelta,(int)$user['id'],(int)$user['id']]);
                    $openingBatchId=(int)$pdo->lastInsertId();
                } else {
                    $openingBatchId=(int)$openingBatch['id'];
                    if ((float)$openingBatch['stock_qty']+$openingDelta<-.00001) throw new DomainException('Opening stock has been sold. Cannot decrease opening below remaining stock.',409);
                    $q=$pdo->prepare('UPDATE product_batches SET stock_qty=stock_qty+?,expiry_date=?,updated_by=? WHERE id=? AND branch_id=?');
                    $q->execute([$openingDelta,$effectiveExpiry,(int)$user['id'],$openingBatchId,$branchId]);
                }
                product_post_opening_movement($pdo,$branchId,$productId,$openingBatchId,(int)$user['id'],$openingDelta,$purchasePrice,$method==='POST'?'product_opening_stock':'product_opening_adjustment');
            } else {
                if ($openingDelta<0 && product_opening_remaining($pdo,$branchId,$productId)+.00001 < -$openingDelta) {
                    throw new DomainException('Cannot reduce Opening Stock already consumed by Sales.',409);
                }
                product_post_opening_movement($pdo,$branchId,$productId,null,(int)$user['id'],$openingDelta,$purchasePrice,$method==='POST'?'product_opening_stock':'product_opening_adjustment');
            }
        }
        pf_sync_sales_prices($pdo,$branchId,$productId,(int)$user['id'],$salesPrices);
        $pdo->commit();

        audit_log((int)$user['id'],$permission,[
            'company_id'=>$context['company_id'],'branch_id'=>$branchId,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$productId,
            'old_data'=>$old
        ]);

        json_success($method === 'POST' ? 'Product created successfully.' : 'Product updated successfully.', [
            'ref'=>encryptReference('product',$productId),
            'product_code'=>$method === 'POST' ? $productCode : ($old['product_code'] ?? '')
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}


$method = request_method();

product_require_schema();


/*
|--------------------------------------------------------------------------
| Product V2 view / list routes
|--------------------------------------------------------------------------
| Product Form continues to use ?options=1 / ?ref=... on this same API.
| Product View uses ?view=1&ref=...
| Product List uses ?list_options=1 and ?datatable=1.
|--------------------------------------------------------------------------
*/
if ($method === 'GET' && isset($_GET['view']) && isset($_GET['ref'])) {
    $access = require_permission('product-list.php', ACTION_VIEW);
    $context = pf_context($access['user']);
    $product = pf_product((int)$context['branch_id'], pf_id_from_ref($_GET['ref']));

    // Read-only sellable balance, using the same sources as the Product List.
    // New receipts use internal lots; non-tracked products may also have legacy stock.
    {
        $stockStmt = db()->prepare(
            'SELECT COALESCE(SUM(CASE
                WHEN :track_expiry = 1 AND (expiry_date IS NULL OR expiry_date < CURDATE()) THEN 0
                ELSE GREATEST(stock_qty, 0)
             END), 0)
             FROM product_batches
             WHERE branch_id = :branch AND product_id = :product'
        );
        $stockStmt->execute([
            ':track_expiry' => (int)($product['track_expiry'] ?? 0),
            ':branch' => (int)$context['branch_id'],
            ':product' => (int)$product['id'],
        ]);
    }
    $lotStock=(float)$stockStmt->fetchColumn();
    $legacyStock=0.;
    if ((int)($product['track_batch'] ?? 0) !== 1) {
        $stockStmt = db()->prepare(
            'SELECT COALESCE(SUM(qty_in - qty_out), 0)
             FROM stock_transactions
             WHERE branch_id = :branch AND product_id = :product AND batch_id IS NULL'
        );
        $stockStmt->execute([
            ':branch' => (int)$context['branch_id'],
            ':product' => (int)$product['id'],
        ]);
        $legacyStock=max(0.,(float)$stockStmt->fetchColumn());
    }
    $product['available_stock_qty'] = max(0.0, round($lotStock+$legacyStock, 3));
    $product['available_stock_unit'] = 'secondary_normalized';

    $formActions = effective_actions_for_menu(
        $access['user'],
        menu_by_path('product-form.php')
    );

    json_success('Product loaded.', [
        'product' => $product,
        'list_actions' => $access['actions'],
        'form_actions' => $formActions,
    ]);
}

if ($method === 'GET' && isset($_GET['list_options'])) {
    $access = require_permission('product-list.php', ACTION_VIEW);
    $context = pf_context($access['user']);
    $branchId = (int)$context['branch_id'];

    $fetch = static function (string $sql, array $params = []): array {
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    };

    json_success('Product list options loaded.', [
        'categories' => $fetch(
            'SELECT id, category_code, category_name, status
             FROM categories
             WHERE branch_id = :b AND parent_id IS NULL AND status = 1
             ORDER BY category_name ASC',
            [':b' => $branchId]
        ),
        'brands' => $fetch(
            'SELECT id, brand_name, status
             FROM brands
             WHERE branch_id = :b AND status = 1
             ORDER BY brand_name ASC',
            [':b' => $branchId]
        ),
        'variants' => $fetch(
            'SELECT id, variant_name, status
             FROM variants
             WHERE branch_id = :b AND status = 1
             ORDER BY variant_name ASC',
            [':b' => $branchId]
        ),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['datatable'])) {
    $listAccess = require_permission('product-list.php', ACTION_VIEW);
    $context = pf_context($listAccess['user']);
    $branchId = (int)$context['branch_id'];

    $formActions = effective_actions_for_menu(
        $listAccess['user'],
        menu_by_path('product-form.php')
    );

    $draw = max(0, (int)($_GET['draw'] ?? 0));
    $start = max(0, (int)($_GET['start'] ?? 0));
    $lengthRaw = (int)($_GET['length'] ?? 10);
    $length = $lengthRaw < 0 ? 100000 : max(1, min(100000, $lengthRaw));
    $search = trim((string)($_GET['search']['value'] ?? ''));

    $statusFilter = isset($_GET['status']) && $_GET['status'] !== ''
        ? normalize_status($_GET['status'])
        : null;
    $categoryFilter = isset($_GET['category_id']) && $_GET['category_id'] !== ''
        ? max(0, (int)$_GET['category_id'])
        : 0;
    $brandFilter = isset($_GET['brand_id']) && $_GET['brand_id'] !== ''
        ? max(0, (int)$_GET['brand_id'])
        : 0;
    $variantFilter = isset($_GET['variant_id']) && $_GET['variant_id'] !== ''
        ? max(0, (int)$_GET['variant_id'])
        : 0;

    $from = ' FROM products p
              INNER JOIN categories c
                ON c.id = p.category_id AND c.branch_id = p.branch_id
              LEFT JOIN brands b
                ON b.id = p.brand_id AND b.branch_id = p.branch_id
              LEFT JOIN variants v
                ON v.id = p.variant_id AND v.branch_id = p.branch_id
              INNER JOIN units bu
                ON bu.id = p.primary_unit_id AND bu.branch_id = p.branch_id
              LEFT JOIN units su
                ON su.id = p.secondary_unit_id AND su.branch_id = p.branch_id
              LEFT JOIN units mu
                ON mu.id = p.mrp_unit_id AND mu.branch_id = p.branch_id
              LEFT JOIN units pu
                ON pu.id = p.pricing_unit_id AND pu.branch_id = p.branch_id
              LEFT JOIN hsn_master h
                ON h.id = p.hsn_id AND h.branch_id = p.branch_id';

    $where = ['p.branch_id = :branch_id'];
    $params = [':branch_id' => $branchId];

    if ($search !== '') {
        $where[] = '(p.product_code LIKE :s1
                     OR p.product_name LIKE :s2
                     OR b.brand_name LIKE :s3
                     OR v.variant_name LIKE :s4
                     OR c.category_name LIKE :s5
                     OR h.hsn_code LIKE :s6
                     OR p.barcode LIKE :s7)';
        $sv = '%' . $search . '%';
        foreach (range(1, 7) as $i) $params[':s' . $i] = $sv;
    }
    if ($statusFilter !== null) {
        $where[] = 'p.status = :status';
        $params[':status'] = $statusFilter;
    }
    if ($categoryFilter > 0) {
        $where[] = 'p.category_id = :category_id';
        $params[':category_id'] = $categoryFilter;
    }
    if ($brandFilter > 0) {
        $where[] = 'p.brand_id = :brand_id';
        $params[':brand_id'] = $brandFilter;
    }
    if ($variantFilter > 0) {
        $where[] = 'p.variant_id = :variant_id';
        $params[':variant_id'] = $variantFilter;
    }

    $bind = static function (PDOStatement $stmt, array $params): void {
        foreach ($params as $key => $value) {
            $stmt->bindValue(
                $key,
                $value,
                in_array($key, [':branch_id', ':status', ':category_id', ':brand_id', ':variant_id'], true)
                    ? PDO::PARAM_INT
                    : PDO::PARAM_STR
            );
        }
    };

    $totalStmt = db()->prepare('SELECT COUNT(*) FROM products WHERE branch_id = :branch_id');
    $totalStmt->execute([':branch_id' => $branchId]);
    $recordsTotal = (int)$totalStmt->fetchColumn();

    $countStmt = db()->prepare('SELECT COUNT(*)' . $from . ' WHERE ' . implode(' AND ', $where));
    $bind($countStmt, $params);
    $countStmt->execute();
    $recordsFiltered = (int)$countStmt->fetchColumn();

    $summaryStmt = db()->prepare(
        'SELECT COUNT(*) AS total_products,
                COALESCE(SUM(CASE WHEN p.status = 1 THEN 1 ELSE 0 END),0) AS active_products,
                COALESCE(SUM(CASE WHEN p.status = 0 THEN 1 ELSE 0 END),0) AS inactive_products
         ' . $from . ' WHERE ' . implode(' AND ', $where)
    );
    $bind($summaryStmt, $params);
    $summaryStmt->execute();
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $orderColumns = [
        0 => 'p.product_code',
        1 => 'p.product_name',
        2 => 'b.brand_name',
        3 => 'v.variant_name',
        4 => 'c.category_name',
        5 => 'p.mrp',
        7 => 'p.status',
    ];
    $orderColumn = (int)($_GET['order'][0]['column'] ?? 0);
    $orderDirection = strtolower((string)($_GET['order'][0]['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $orderBy = $orderColumns[$orderColumn] ?? 'p.product_code';

    $sql = 'SELECT p.id, p.product_code, p.product_name, p.brand_id, p.variant_id,
                   p.category_id, p.hsn_id, p.primary_unit_id, p.secondary_unit_id,
                   p.secondary_conversion, p.mrp, p.mrp_unit_id,
                   p.base_selling_price, p.sale_price, p.sale_tax_type, p.pricing_unit_id,
                   p.opening_stock_qty, p.opening_stock_unit_id,
                   p.minimum_stock_qty, p.minimum_stock_unit_id,
                   p.reorder_level, p.reorder_unit_id,
                   p.track_batch, p.track_expiry, p.barcode, p.status,
                   b.brand_name, v.variant_name, c.category_name,
                   h.hsn_code, h.gst_rate,
                   bu.unit_name AS base_unit_name, bu.unit_symbol AS base_unit_symbol,
                   su.unit_name AS secondary_unit_name, su.unit_symbol AS secondary_unit_symbol,
                   mu.unit_name AS mrp_unit_name, mu.unit_symbol AS mrp_unit_symbol,
                   pu.unit_name AS pricing_unit_name, pu.unit_symbol AS pricing_unit_symbol
            ' . $from . '
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ' . $orderBy . ' ' . $orderDirection . ', p.id ASC
            LIMIT :start, :length';

    $stmt = db()->prepare($sql);
    $bind($stmt, $params);
    $stmt->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt->execute();

    $rawRows = $stmt->fetchAll() ?: [];
    $productIds = array_map(static fn($row) => (int)$row['id'], $rawRows);
    $salePriceMap = product_sale_price_map($branchId, $productIds);

    // Opening remaining is source-attributed; opening_stock_qty itself is the configured
    // ORIGINAL quantity and must never be decremented by invoice posting.
    $openingRemainingByProduct=[];
    if ($productIds !== []) {
        foreach(array_chunk($productIds,500) as $chunk) {
            $marks=implode(',',array_fill(0,count($chunk),'?'));
            $st=db()->prepare('SELECT om.product_id,COALESCE(SUM(om.qty_change),0) qty FROM stock_opening_movements om
                JOIN products p ON p.id=om.product_id AND p.branch_id=om.branch_id AND p.track_batch=0
                WHERE om.branch_id=? AND om.product_id IN ('.$marks.') GROUP BY om.product_id');
            $st->execute(array_merge([$branchId],$chunk));
            foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r) $openingRemainingByProduct[(int)$r['product_id']]=max(0,round((float)$r['qty'],3));
            $st=db()->prepare("SELECT pb.product_id,COALESCE(SUM(CASE WHEN p.track_expiry=1 AND (pb.expiry_date IS NULL OR pb.expiry_date<CURDATE()) THEN 0 ELSE GREATEST(pb.stock_qty,0) END),0) qty
                FROM product_batches pb JOIN products p ON p.id=pb.product_id AND p.branch_id=pb.branch_id AND p.track_batch=1
                WHERE pb.branch_id=? AND pb.product_id IN (".$marks.") AND pb.batch_no=CONCAT('OPEN-',pb.product_id)
                GROUP BY pb.product_id");
            $st->execute(array_merge([$branchId],$chunk));
            foreach($st->fetchAll(PDO::FETCH_ASSOC) as $r) $openingRemainingByProduct[(int)$r['product_id']]=max(0,round((float)$r['qty'],3));
        }
    }

    // Live available stock, normalized in the secondary/smallest stock unit.
    // Match Sales posting: batch products use product_batches.stock_qty and
    // exclude expired/undated batches when expiry tracking is enabled.
    // Unbatched products use the net movement ledger, not opening stock
    // (opening inventory must already be reconciled into stock_transactions).
    // For non-tracked products add only the disjoint legacy NULL-batch balance.
    $availableStockByProduct = [];
    if ($productIds !== []) {
        // Chunk large DataTable exports to remain under database bind limits.
        foreach (array_chunk($productIds, 500) as $stockProductIds) {
        $placeholders = implode(',', array_fill(0, count($stockProductIds), '?'));
        $batchSql = 'SELECT pb.product_id,
                    COALESCE(SUM(CASE
                        WHEN p.track_expiry = 1
                             AND (pb.expiry_date IS NULL OR pb.expiry_date < CURDATE()) THEN 0
                        ELSE GREATEST(pb.stock_qty, 0)
                    END), 0) AS available_qty
                    FROM product_batches pb
                    INNER JOIN products p ON p.id = pb.product_id AND p.branch_id = pb.branch_id
                    WHERE pb.branch_id = ? AND pb.product_id IN (' . $placeholders . ')
                    GROUP BY pb.product_id';
        $stockStmt = db()->prepare($batchSql);
        $stockStmt->execute(array_merge([$branchId], $stockProductIds));
        foreach ($stockStmt->fetchAll(PDO::FETCH_ASSOC) as $balance) {
            $availableStockByProduct[(int)$balance['product_id']] = max(0.0, round((float)$balance['available_qty'], 3));
        }

        $movementSql = 'SELECT st.product_id,
                         COALESCE(SUM(st.qty_in - st.qty_out), 0) AS available_qty
                         FROM stock_transactions st
                         INNER JOIN products p ON p.id = st.product_id AND p.branch_id = st.branch_id
                         WHERE st.branch_id = ? AND st.batch_id IS NULL
                               AND st.product_id IN (' . $placeholders . ')
                               AND p.track_batch = 0
                         GROUP BY st.product_id';
        $stockStmt = db()->prepare($movementSql);
        $stockStmt->execute(array_merge([$branchId], $stockProductIds));
        foreach ($stockStmt->fetchAll(PDO::FETCH_ASSOC) as $balance) {
            $id=(int)$balance['product_id'];
            $availableStockByProduct[$id] = round(($availableStockByProduct[$id]??0.)+max(0.,(float)$balance['available_qty']),3);
        }
        }
    }

    $rows = [];
    foreach ($rawRows as $row) {
        $id = (int)$row['id'];
        $ref = encryptReference('product', $id);
        $prices = [];
        foreach ($salePriceMap[$id] ?? [] as $price) {
            $prices[] = [
                'sales_type_id' => (int)$price['seller_type_id'],
                'sales_type_name' => (string)$price['seller_type_name'],
                'markup_type' => (int)$price['markup_type'],
                'markup_value' => (float)$price['markup_value'],
                'selling_price' => (float)$price['sale_price'],
            ];
        }

        $rows[] = [
            'id' => $id,
            'ref' => $ref,
            'view_url' => 'product-view.php?ref=' . rawurlencode($ref),
            'edit_url' => 'product-form.php?ref=' . rawurlencode($ref),
            'product_code' => (string)$row['product_code'],
            'product_name' => (string)$row['product_name'],
            'brand_name' => $row['brand_name'],
            'variant_name' => $row['variant_name'],
            'category_name' => (string)$row['category_name'],
            'hsn_code' => $row['hsn_code'],
            'gst_rate' => $row['gst_rate'] === null ? 0.0 : (float)$row['gst_rate'],
            'base_unit_name' => (string)$row['base_unit_name'],
            'base_unit_symbol' => (string)$row['base_unit_symbol'],
            'secondary_unit_name' => $row['secondary_unit_name'],
            'secondary_unit_symbol' => $row['secondary_unit_symbol'],
            'secondary_conversion' => $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion'],
            'primary_unit_id' => (int)$row['primary_unit_id'],
            'secondary_unit_id' => $row['secondary_unit_id'] === null ? null : (int)$row['secondary_unit_id'],
            // NULL means current primary-unit pricing (safe default); a secondary
            // unit ID marks legacy per-secondary prices for Sales normalization.
            'pricing_unit_id' => $row['pricing_unit_id'] === null ? null : (int)$row['pricing_unit_id'],
            'mrp' => (float)$row['mrp'],
            'mrp_unit_name' => $row['mrp_unit_name'],
            'mrp_unit_symbol' => $row['mrp_unit_symbol'],
            'base_selling_price' => (float)$row['base_selling_price'],
            'sale_price' => (float)$row['sale_price'],
            'sale_tax_type' => (int)$row['sale_tax_type'],
            'pricing_unit_name' => $row['pricing_unit_name'],
            'pricing_unit_symbol' => $row['pricing_unit_symbol'],
            'sales_prices' => $prices,
            'available_stock_qty' => (float)($availableStockByProduct[$id] ?? 0.0),
            'available_stock_unit' => 'secondary_normalized',
            'opening_stock_qty' => (float)$row['opening_stock_qty'],
            'opening_remaining_stock_qty' => (float)($openingRemainingByProduct[$id] ?? 0.0),
            'opening_stock_unit_id' => (int)$row['opening_stock_unit_id'],
            'minimum_stock_qty' => (float)$row['minimum_stock_qty'],
            'minimum_stock_unit_id' => (int)$row['minimum_stock_unit_id'],
            'reorder_level' => (float)$row['reorder_level'],
            'reorder_unit_id' => (int)$row['reorder_unit_id'],
            'track_batch' => (int)$row['track_batch'],
            'track_expiry' => (int)$row['track_expiry'],
            'barcode' => $row['barcode'],
            'status' => (int)$row['status'],
        ];
    }

    json_success('Product records loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ],
        'summary' => [
            'total_products' => (int)($summary['total_products'] ?? 0),
            'active_products' => (int)($summary['active_products'] ?? 0),
            'inactive_products' => (int)($summary['inactive_products'] ?? 0),
        ],
        'list_actions' => $listAccess['actions'],
        'form_actions' => $formActions,
    ]);
}

// Product Master V2 form routes use this same Product API.
if (($method === 'GET' && (isset($_GET['options']) || isset($_GET['ref']))) || in_array($method, ['POST', 'PUT'], true)) {
    product_v2_handle_form_route($method);
    exit;
}

/*
|--------------------------------------------------------------------------
| Form options
|--------------------------------------------------------------------------
*/
if ($method === 'GET' && isset($_GET['options'])) {
    $access = require_permission('product-form.php', ACTION_VIEW);
    $context = product_tenant_context($access['user']);

    json_success('Product form options loaded.', [
        'allowed_actions' => $access['actions'],
        'next_product_code' => product_generate_code((int)$context['branch_id']),
        'options' => product_form_options((int)$context['branch_id']),
    ]);
}

/*
|--------------------------------------------------------------------------
| Subcategory dependency
|--------------------------------------------------------------------------
*/
if ($method === 'GET' && isset($_GET['subcategories'])) {
    $access = require_permission('product-form.php', ACTION_VIEW);
    $context = product_tenant_context($access['user']);
    $branchId = (int)$context['branch_id'];

    $categoryId = isset($_GET['category_id']) ? max(0, (int)$_GET['category_id']) : 0;
    $includeId = isset($_GET['include_subcategory_id'])
        ? max(0, (int)$_GET['include_subcategory_id'])
        : 0;

    if ($categoryId < 1) {
        json_success('Subcategory options loaded.', [
            'subcategories' => [],
        ]);
    }

    if ($includeId > 0) {
        product_category_record($branchId, $categoryId, false);
        product_subcategory_record($branchId, $includeId, $categoryId, false);
    } else {
        product_category_record($branchId, $categoryId, true);
    }

    json_success('Subcategory options loaded.', [
        'subcategories' => product_subcategory_options($branchId, $categoryId, $includeId),
    ]);
}

/*
|--------------------------------------------------------------------------
| Single Product
|--------------------------------------------------------------------------
*/
if ($method === 'GET' && isset($_GET['ref'])) {
    $access = require_permission('product-form.php', ACTION_VIEW);
    $context = product_tenant_context($access['user']);

    $product = product_record_for_tenant(
        $context,
        product_id_from_reference($_GET['ref'])
    );

    json_success('Product loaded.', [
        'product' => $product,
        'allowed_actions' => $access['actions'],
        'options' => product_form_options(
            (int)$context['branch_id'],
            (int)$product['category_id'],
            (int)($product['subcategory_id'] ?? 0),
            (int)($product['hsn_id'] ?? 0),
            (int)$product['primary_unit_id'],
            (int)($product['secondary_unit_id'] ?? 0),
            array_column($product['sale_prices'] ?? [], 'seller_type_id')
        ),
    ]);
}

/*
|--------------------------------------------------------------------------
| Product list filter options
|--------------------------------------------------------------------------
*/
if ($method === 'GET' && isset($_GET['list_options'])) {
    $access = require_permission('product-list.php', ACTION_VIEW);
    $context = product_tenant_context($access['user']);

    json_success('Product list options loaded.', [
        'categories' => product_category_options((int)$context['branch_id']),
        'allowed_actions' => $access['actions'],
    ]);
}

/*
|--------------------------------------------------------------------------
| DataTable
|--------------------------------------------------------------------------
*/
if ($method === 'GET' && isset($_GET['datatable'])) {
    $listAccess = require_permission('product-list.php', ACTION_VIEW);
    $context = product_tenant_context($listAccess['user']);
    $branchId = (int)$context['branch_id'];

    $formActions = effective_actions_for_menu(
        $listAccess['user'],
        menu_by_path('product-form.php')
    );

    $draw = max(0, (int)($_GET['draw'] ?? 0));
    $start = max(0, (int)($_GET['start'] ?? 0));
    $lengthRaw = (int)($_GET['length'] ?? 10);
    $length = $lengthRaw < 0
        ? 100000
        : max(1, min(100000, $lengthRaw));
    $search = trim((string)($_GET['search']['value'] ?? ''));

    $statusFilter = isset($_GET['status']) && $_GET['status'] !== ''
        ? normalize_status($_GET['status'])
        : null;

    $typeFilter = isset($_GET['product_type']) && $_GET['product_type'] !== ''
        ? (int)$_GET['product_type']
        : 0;

    if (!in_array($typeFilter, [0, 1, 2, 3], true)) {
        $typeFilter = 0;
    }

    $categoryFilter = isset($_GET['category_id']) && $_GET['category_id'] !== ''
        ? max(0, (int)$_GET['category_id'])
        : 0;

    $from = ' FROM products p
              INNER JOIN categories c
                ON c.id = p.category_id
               AND c.branch_id = p.branch_id
               AND c.parent_id IS NULL
              LEFT JOIN categories sc
                ON sc.id = p.subcategory_id
               AND sc.branch_id = p.branch_id
               AND sc.parent_id = p.category_id
              INNER JOIN units pu
                ON pu.id = p.primary_unit_id
               AND pu.branch_id = p.branch_id
              LEFT JOIN units su
                ON su.id = p.secondary_unit_id
               AND su.branch_id = p.branch_id
              LEFT JOIN hsn_master h
                ON h.id = p.hsn_id AND h.branch_id = p.branch_id';

    $where = ['p.branch_id = :branch_id'];
    $params = [':branch_id' => $branchId];

    if ($search !== '') {
        $where[] = '(p.product_code LIKE :search_product_code
                     OR p.product_name LIKE :search_product_name
                     OR c.category_name LIKE :search_category
                     OR sc.category_name LIKE :search_subcategory
                     OR pu.unit_name LIKE :search_primary_unit_name
                     OR pu.unit_symbol LIKE :search_primary_unit_symbol
                     OR su.unit_name LIKE :search_secondary_unit_name
                     OR su.unit_symbol LIKE :search_secondary_unit_symbol
                     OR h.hsn_code LIKE :search_hsn_code)';

        $searchValue = '%' . $search . '%';
        $params[':search_product_code'] = $searchValue;
        $params[':search_product_name'] = $searchValue;
        $params[':search_category'] = $searchValue;
        $params[':search_subcategory'] = $searchValue;
        $params[':search_primary_unit_name'] = $searchValue;
        $params[':search_primary_unit_symbol'] = $searchValue;
        $params[':search_secondary_unit_name'] = $searchValue;
        $params[':search_secondary_unit_symbol'] = $searchValue;
        $params[':search_hsn_code'] = $searchValue;
    }

    if ($statusFilter !== null) {
        $where[] = 'p.status = :status';
        $params[':status'] = $statusFilter;
    }

    if ($typeFilter > 0) {
        $where[] = 'p.product_type = :product_type';
        $params[':product_type'] = $typeFilter;
    }

    if ($categoryFilter > 0) {
        $where[] = 'p.category_id = :category_id';
        $params[':category_id'] = $categoryFilter;
    }

    $totalStmt = db()->prepare(
        'SELECT COUNT(*)
         FROM products
         WHERE branch_id = :branch_id'
    );
    $totalStmt->execute([':branch_id' => $branchId]);
    $recordsTotal = (int)$totalStmt->fetchColumn();

    $countStmt = db()->prepare(
        'SELECT COUNT(*)' . $from . '
         WHERE ' . implode(' AND ', $where)
    );

    foreach ($params as $key => $value) {
        $countStmt->bindValue(
            $key,
            $value,
            in_array($key, [':branch_id', ':status', ':product_type', ':category_id'], true)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR
        );
    }

    $countStmt->execute();
    $recordsFiltered = (int)$countStmt->fetchColumn();

    $summaryStmt = db()->prepare(
        'SELECT
            COUNT(*) AS total_products,
            COALESCE(SUM(CASE WHEN p.status = 1 THEN 1 ELSE 0 END), 0) AS active_products,
            COALESCE(SUM(CASE WHEN p.status = 0 THEN 1 ELSE 0 END), 0) AS inactive_products
         ' . $from . '
         WHERE ' . implode(' AND ', $where)
    );
    foreach ($params as $key => $value) {
        $summaryStmt->bindValue(
            $key,
            $value,
            in_array($key, [':branch_id', ':status', ':product_type', ':category_id'], true)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR
        );
    }
    $summaryStmt->execute();
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $orderColumns = [
        0 => 'p.product_code',
        1 => 'p.product_name',
        2 => 'c.category_name',
        3 => 'sc.category_name',
        4 => 'p.product_type',
        5 => 'pu.unit_name',
        6 => 'p.final_mrp',
        7 => 'p.purchase_price',
        8 => 'p.sale_price',
        9 => 'p.status',
    ];

    $orderColumn = (int)($_GET['order'][0]['column'] ?? 0);
    $orderDirection = strtolower((string)($_GET['order'][0]['dir'] ?? 'asc')) === 'desc'
        ? 'DESC'
        : 'ASC';

    $orderBy = $orderColumns[$orderColumn] ?? 'p.product_code';

    $sql = 'SELECT
                p.id,
                p.product_code,
                p.product_name,
                p.product_type,
                p.primary_unit_id,
                p.secondary_unit_id,
                p.pricing_unit_id,
                p.secondary_conversion,
                p.enter_mrp,
                p.gst_type,
                p.final_mrp,
                p.purchase_price,
                p.purchase_tax_type,
                p.sale_price,
                p.sale_tax_type,
                p.reorder_level,
                p.track_batch,
                p.track_expiry,
                p.status,

                c.category_name,
                sc.category_name AS subcategory_name,

                pu.unit_name AS primary_unit_name,
                pu.unit_symbol AS primary_unit_symbol,
                su.unit_name AS secondary_unit_name,
                su.unit_symbol AS secondary_unit_symbol,

                h.hsn_code,
                h.gst_rate,
                h.cess_rate
            ' . $from . '
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ' . $orderBy . ' ' . $orderDirection . ', p.id ASC
            LIMIT :start, :length';

    $stmt = db()->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            $key,
            $value,
            in_array($key, [':branch_id', ':status', ':product_type', ':category_id'], true)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR
        );
    }

    $stmt->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt->execute();

    $rawRows = $stmt->fetchAll();
    $productIds = array_map(function ($row) {
        return (int)$row['id'];
    }, $rawRows);
    $salePriceMap = product_sale_price_map($branchId, $productIds);

    $rows = [];

    foreach ($rawRows as $row) {
        $id = (int)$row['id'];
        $productType = (int)$row['product_type'];
        $gstType = (int)$row['gst_type'];
        $purchaseTaxType = (int)$row['purchase_tax_type'];
        $saleTaxType = (int)$row['sale_tax_type'];
        $purchasePrice = (float)$row['purchase_price'];

        $salePrices = [];
        foreach ($salePriceMap[$id] ?? [] as $priceRow) {
            $salePrice = round((float)$priceRow['sale_price'], 2);
            $netSale = product_effective_pricing_cost($salePrice,$saleTaxType,(float)($row['gst_rate']??0));
            $netCost = product_effective_pricing_cost($purchasePrice,$purchaseTaxType,(float)($row['gst_rate']??0));
            $profit = round($netSale - $netCost, 2);
            $profitMargin = $netSale > 0
                ? round(($profit / $netSale) * 100, 2)
                : 0.0;

            $priceRow['secondary_sale_price'] = product_secondary_unit_rate(
                $salePrice,
                $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion']
            );
            $priceRow['profit'] = $profit;
            $priceRow['profit_margin'] = $profitMargin;
            $salePrices[] = $priceRow;
        }

        $rows[] = [
            'id' => $id,
            'ref' => encryptReference('product', $id),
            'edit_url' => 'product-form.php?ref=' . rawurlencode(encryptReference('product', $id)),
            'product_code' => (string)$row['product_code'],
            'product_name' => (string)$row['product_name'],
            'category_name' => (string)$row['category_name'],
            'subcategory_name' => $row['subcategory_name'],
            'product_type' => $productType,
            'product_type_label' => product_type_label($productType),
            'primary_unit_name' => (string)$row['primary_unit_name'],
            'primary_unit_symbol' => (string)$row['primary_unit_symbol'],
            'secondary_unit_name' => $row['secondary_unit_name'],
            'secondary_unit_symbol' => $row['secondary_unit_symbol'],
            'secondary_conversion' => $row['secondary_conversion'] === null
                ? null
                : (float)$row['secondary_conversion'],
            'primary_unit_id' => (int)$row['primary_unit_id'],
            'secondary_unit_id' => $row['secondary_unit_id'] === null ? null : (int)$row['secondary_unit_id'],
            'pricing_unit_id' => $row['pricing_unit_id'] === null ? null : (int)$row['pricing_unit_id'],
            'hsn_code' => $row['hsn_code'],
            'gst_rate' => $row['gst_rate'] === null ? 0.0 : (float)$row['gst_rate'],
            'cess_rate' => $row['cess_rate'] === null ? 0.0 : (float)$row['cess_rate'],
            'enter_mrp' => (float)$row['enter_mrp'],
            'gst_type' => $gstType,
            'gst_type_label' => product_tax_type_label($gstType),
            'final_mrp' => (float)$row['final_mrp'],
            'purchase_price' => $purchasePrice,
            'purchase_tax_type' => $purchaseTaxType,
            'purchase_tax_type_label' => product_tax_type_label($purchaseTaxType),
            'sale_price' => (float)$row['sale_price'],
            'sale_tax_type' => $saleTaxType,
            'sale_tax_type_label' => product_tax_type_label($saleTaxType),
            'secondary_purchase_price' => product_secondary_unit_rate(
                $purchasePrice,
                $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion']
            ),
            'secondary_sale_price' => product_secondary_unit_rate(
                (float)$row['sale_price'],
                $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion']
            ),
            'sale_prices' => $salePrices,
            'reorder_level' => (float)$row['reorder_level'],
            'track_batch' => (int)$row['track_batch'],
            'track_expiry' => (int)$row['track_expiry'],
            'status' => (int)$row['status'],
        ];
    }

    json_success('Product records loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ],
        'summary' => [
            'total_products' => (int)($summary['total_products'] ?? 0),
            'active_products' => (int)($summary['active_products'] ?? 0),
            'inactive_products' => (int)($summary['inactive_products'] ?? 0),
        ],
        'list_actions' => $listAccess['actions'],
        'form_actions' => $formActions,
    ]);
}

/*
|--------------------------------------------------------------------------
| Activate / Deactivate
|--------------------------------------------------------------------------
*/
if ($method === 'PATCH') {
    $data = request_data();

    require_fields($data, [
        'ref' => 'Product reference is required.',
        'action' => 'Product status action is required.',
    ]);

    $action = strtolower(trim((string)$data['action']));

    if (!in_array($action, ['activate', 'deactivate'], true)) {
        json_error('Invalid Product status action.', 422);
    }

    $newStatus = $action === 'activate' ? 1 : 0;
    $permission = $newStatus === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE;

    $access = require_permission('product-list.php', $permission);
    $user = $access['user'];
    $context = product_tenant_context($user);
    $branchId = (int)$context['branch_id'];

    $productId = product_id_from_reference($data['ref']);
    $old = product_record_for_tenant($context, $productId);

    db()->prepare(
        'UPDATE products
         SET status = :status,
             updated_at = NOW()
         WHERE id = :id
           AND branch_id = :branch_id'
    )->execute([
        ':status' => $newStatus,
        ':id' => $productId,
        ':branch_id' => $branchId,
    ]);

    audit_log((int)$user['id'], $permission, [
        'company_id' => (int)$context['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $productId,
        'old_data' => $old,
    ]);

    json_success($newStatus === 1
        ? 'Product activated successfully.'
        : 'Product deactivated successfully.'
    );
}

/*
|--------------------------------------------------------------------------
| Create
|--------------------------------------------------------------------------
*/
if ($method === 'POST') {
    $access = require_permission('product-form.php', ACTION_CREATE);
    $user = $access['user'];
    $context = product_tenant_context($user);
    $branchId = (int)$context['branch_id'];
    $data = request_data();

    require_fields($data, [
        'product_name' => 'Product Name is required.',
        'product_type' => 'Product Type is required.',
        'category_id' => 'Category is required.',
        'primary_unit_id' => 'Primary Unit is required.',
        'enter_mrp' => 'Enter MRP is required.',
        'gst_type' => 'GST Type is required.',
        'purchase_price' => 'Purchase Price / Stock Price is required.',
    ]);

    $productName = preg_replace('/\s+/', ' ', trim((string)$data['product_name']));

    if ($productName === '' || strlen($productName) > 180) {
        json_error('Product validation failed.', 422, [
            'product_name' => 'Product Name must be within 180 characters.',
        ]);
    }

    $productType = product_clean_enum(
        $data['product_type'],
        'product_type',
        'Product Type',
        [1, 2, 3]
    );

    $categoryId = positive_id($data['category_id']);
    product_category_record($branchId, $categoryId, true);

    $subcategoryId = isset($data['subcategory_id']) && (int)$data['subcategory_id'] > 0
        ? positive_id($data['subcategory_id'])
        : 0;

    if ($subcategoryId > 0) {
        product_subcategory_record($branchId, $subcategoryId, $categoryId, true);
    }

    $primaryUnitId = positive_id($data['primary_unit_id']);
    product_unit_record($branchId, $primaryUnitId, 'primary_unit_id', true);

    $secondaryUnitId = isset($data['secondary_unit_id']) && (int)$data['secondary_unit_id'] > 0
        ? positive_id($data['secondary_unit_id'])
        : 0;

    $secondaryConversion = null;

    if ($secondaryUnitId > 0) {
        product_unit_record($branchId, $secondaryUnitId, 'secondary_unit_id', true);

        if ($secondaryUnitId === $primaryUnitId) {
            json_error('Product validation failed.', 422, [
                'secondary_unit_id' => 'Secondary Unit must be different from Primary Unit.',
            ]);
        }

        $secondaryConversion = product_clean_decimal(
            $data['secondary_conversion'] ?? '',
            'secondary_conversion',
            'Conversion Qty',
            3,
            true
        );

        if ($secondaryConversion === null || $secondaryConversion <= 0) {
            json_error('Product validation failed.', 422, [
                'secondary_conversion' => 'Conversion Qty must be greater than zero.',
            ]);
        }
    }

    $hsnId = isset($data['hsn_id']) && (int)$data['hsn_id'] > 0
        ? positive_id($data['hsn_id'])
        : 0;

    $hsn = $hsnId > 0
        ? product_hsn_record($branchId, $hsnId, true)
        : null;

    $enterMrp = product_clean_decimal(
        $data['enter_mrp'],
        'enter_mrp',
        'Enter MRP',
        2
    );

    if ($enterMrp <= 0) {
        json_error('Product validation failed.', 422, [
            'enter_mrp' => 'Enter MRP must be greater than zero.',
        ]);
    }

    $gstType = product_clean_enum(
        $data['gst_type'],
        'gst_type',
        'GST Type',
        [1, 2]
    );

    $finalMrp = product_final_mrp($enterMrp, $gstType, $hsn);

    $purchasePrice = product_clean_decimal(
        $data['purchase_price'],
        'purchase_price',
        'Purchase Price / Stock Price',
        2
    );

    if ($purchasePrice <= 0) {
        json_error('Product validation failed.', 422, [
            'purchase_price' => 'Purchase Price / Stock Price must be greater than zero.',
        ]);
    }

    if ($finalMrp > 0 && $purchasePrice > $finalMrp + 0.001) {
        json_error('Product validation failed.', 422, [
            'purchase_price' => 'Purchase Price / Stock Price cannot exceed Final MRP.',
        ]);
    }

    $salePrices = product_parse_sale_prices(
        $data,
        $branchId,
        $purchasePrice,
        $finalMrp
    );

    /*
     * Backward compatibility:
     * products.sale_price is kept as one fallback price.
     * Seller Type named Retail is preferred; otherwise the first seller price is used.
     */
    $salePrice = product_legacy_sale_price($salePrices);
    $purchaseTaxType = $gstType;
    $saleTaxType = $gstType;

    $reorderLevel = product_clean_decimal(
        $data['reorder_level'] ?? 0,
        'reorder_level',
        'Reorder Level',
        3
    );

    $trackBatch = isset($data['track_batch'])
        ? normalize_status($data['track_batch'])
        : 1;

    $trackExpiry = $trackBatch === 1 && isset($data['track_expiry'])
        ? normalize_status($data['track_expiry'])
        : 0;

    $status = isset($data['status'])
        ? normalize_status($data['status'])
        : 1;

    $pdo = db();

    try {
        $pdo->beginTransaction();

        $productCode = product_generate_code($branchId);
        product_assert_unique_code($branchId, $productCode);

        $stmt = $pdo->prepare(
            'INSERT INTO products
             (
                branch_id,
                category_id,
                subcategory_id,
                product_code,
                product_name,
                product_type,
                primary_unit_id,
                secondary_unit_id,
                secondary_conversion,
                hsn_id,
                enter_mrp,
                gst_type,
                final_mrp,
                purchase_price,
                purchase_tax_type,
                sale_price,
                sale_tax_type,
                reorder_level,
                track_batch,
                track_expiry,
                status,
                created_by,
                created_at,
                updated_at
             )
             VALUES
             (
                :branch_id,
                :category_id,
                :subcategory_id,
                :product_code,
                :product_name,
                :product_type,
                :primary_unit_id,
                :secondary_unit_id,
                :secondary_conversion,
                :hsn_id,
                :enter_mrp,
                :gst_type,
                :final_mrp,
                :purchase_price,
                :purchase_tax_type,
                :sale_price,
                :sale_tax_type,
                :reorder_level,
                :track_batch,
                :track_expiry,
                :status,
                :created_by,
                NOW(),
                NOW()
             )'
        );

        $stmt->execute([
            ':branch_id' => $branchId,
            ':category_id' => $categoryId,
            ':subcategory_id' => $subcategoryId > 0 ? $subcategoryId : null,
            ':product_code' => $productCode,
            ':product_name' => $productName,
            ':product_type' => $productType,
            ':primary_unit_id' => $primaryUnitId,
            ':secondary_unit_id' => $secondaryUnitId > 0 ? $secondaryUnitId : null,
            ':secondary_conversion' => $secondaryConversion,
            ':hsn_id' => $hsnId > 0 ? $hsnId : null,
            ':enter_mrp' => $enterMrp,
            ':gst_type' => $gstType,
            ':final_mrp' => $finalMrp,
            ':purchase_price' => $purchasePrice,
            ':purchase_tax_type' => $purchaseTaxType,
            ':sale_price' => $salePrice,
            ':sale_tax_type' => $saleTaxType,
            ':reorder_level' => $reorderLevel,
            ':track_batch' => $trackBatch,
            ':track_expiry' => $trackExpiry,
            ':status' => $status,
            ':created_by' => (int)$user['id'],
        ]);

        $productId = (int)$pdo->lastInsertId();

        product_sync_sale_prices(
            $branchId,
            $productId,
            (int)$user['id'],
            $salePrices
        );

        $pdo->commit();

        audit_log((int)$user['id'], ACTION_CREATE, [
            'company_id' => (int)$context['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int)$access['menu']['id'],
            'record_id' => $productId,
        ]);

        json_success('Product created successfully.', [
            'ref' => encryptReference('product', $productId),
            'product_code' => $productCode,
        ], 201);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            json_error('Product create conflicts with an existing record.', 409);
        }

        throw $exception;
    }
}

/*
|--------------------------------------------------------------------------
| Update
|--------------------------------------------------------------------------
*/
if ($method === 'PUT') {
    $access = require_permission('product-form.php', ACTION_UPDATE);
    $user = $access['user'];
    $context = product_tenant_context($user);
    $branchId = (int)$context['branch_id'];
    $data = request_data();

    require_fields($data, [
        'ref' => 'Product reference is required.',
        'product_name' => 'Product Name is required.',
        'product_type' => 'Product Type is required.',
        'category_id' => 'Category is required.',
        'primary_unit_id' => 'Primary Unit is required.',
        'enter_mrp' => 'Enter MRP is required.',
        'gst_type' => 'GST Type is required.',
        'purchase_price' => 'Purchase Price / Stock Price is required.',
    ]);

    $productId = product_id_from_reference($data['ref']);
    $old = product_record_for_tenant($context, $productId);

    $productName = preg_replace('/\s+/', ' ', trim((string)$data['product_name']));

    if ($productName === '' || strlen($productName) > 180) {
        json_error('Product validation failed.', 422, [
            'product_name' => 'Product Name must be within 180 characters.',
        ]);
    }

    $productType = product_clean_enum(
        $data['product_type'],
        'product_type',
        'Product Type',
        [1, 2, 3]
    );

    $categoryId = positive_id($data['category_id']);
    $categoryChanged = $categoryId !== (int)$old['category_id'];
    product_category_record($branchId, $categoryId, $categoryChanged);

    $subcategoryId = isset($data['subcategory_id']) && (int)$data['subcategory_id'] > 0
        ? positive_id($data['subcategory_id'])
        : 0;

    if ($subcategoryId > 0) {
        $subcategoryChanged = $subcategoryId !== (int)($old['subcategory_id'] ?? 0) || $categoryChanged;
        product_subcategory_record($branchId, $subcategoryId, $categoryId, $subcategoryChanged);
    }

    $primaryUnitId = positive_id($data['primary_unit_id']);
    $primaryChanged = $primaryUnitId !== (int)$old['primary_unit_id'];
    product_unit_record($branchId, $primaryUnitId, 'primary_unit_id', $primaryChanged);

    $secondaryUnitId = isset($data['secondary_unit_id']) && (int)$data['secondary_unit_id'] > 0
        ? positive_id($data['secondary_unit_id'])
        : 0;

    $secondaryConversion = null;

    if ($secondaryUnitId > 0) {
        $secondaryChanged = $secondaryUnitId !== (int)($old['secondary_unit_id'] ?? 0);
        product_unit_record($branchId, $secondaryUnitId, 'secondary_unit_id', $secondaryChanged);

        if ($secondaryUnitId === $primaryUnitId) {
            json_error('Product validation failed.', 422, [
                'secondary_unit_id' => 'Secondary Unit must be different from Primary Unit.',
            ]);
        }

        $secondaryConversion = product_clean_decimal(
            $data['secondary_conversion'] ?? '',
            'secondary_conversion',
            'Conversion Qty',
            3,
            true
        );

        if ($secondaryConversion === null || $secondaryConversion <= 0) {
            json_error('Product validation failed.', 422, [
                'secondary_conversion' => 'Conversion Qty must be greater than zero.',
            ]);
        }
    }

    $hsnId = isset($data['hsn_id']) && (int)$data['hsn_id'] > 0
        ? positive_id($data['hsn_id'])
        : 0;

    $hsn = null;
    if ($hsnId > 0) {
        $hsnChanged = $hsnId !== (int)($old['hsn_id'] ?? 0);
        $hsn = product_hsn_record($branchId, $hsnId, $hsnChanged);
    }

    $enterMrp = product_clean_decimal(
        $data['enter_mrp'],
        'enter_mrp',
        'Enter MRP',
        2
    );

    if ($enterMrp <= 0) {
        json_error('Product validation failed.', 422, [
            'enter_mrp' => 'Enter MRP must be greater than zero.',
        ]);
    }

    $gstType = product_clean_enum(
        $data['gst_type'],
        'gst_type',
        'GST Type',
        [1, 2]
    );

    $finalMrp = product_final_mrp($enterMrp, $gstType, $hsn);

    $purchasePrice = product_clean_decimal(
        $data['purchase_price'],
        'purchase_price',
        'Purchase Price / Stock Price',
        2
    );

    if ($purchasePrice <= 0) {
        json_error('Product validation failed.', 422, [
            'purchase_price' => 'Purchase Price / Stock Price must be greater than zero.',
        ]);
    }

    if ($finalMrp > 0 && $purchasePrice > $finalMrp + 0.001) {
        json_error('Product validation failed.', 422, [
            'purchase_price' => 'Purchase Price / Stock Price cannot exceed Final MRP.',
        ]);
    }

    $salePrices = product_parse_sale_prices(
        $data,
        $branchId,
        $purchasePrice,
        $finalMrp,
        $productId
    );

    $salePrice = product_legacy_sale_price($salePrices);
    $purchaseTaxType = $gstType;
    $saleTaxType = $gstType;

    $reorderLevel = product_clean_decimal(
        $data['reorder_level'] ?? 0,
        'reorder_level',
        'Reorder Level',
        3
    );

    $trackBatch = isset($data['track_batch'])
        ? normalize_status($data['track_batch'])
        : (int)$old['track_batch'];

    $trackExpiry = $trackBatch === 1 && isset($data['track_expiry'])
        ? normalize_status($data['track_expiry'])
        : 0;

    $status = isset($data['status'])
        ? normalize_status($data['status'])
        : (int)$old['status'];

    product_assert_unique_code(
        $branchId,
        (string)$old['product_code'],
        $productId
    );

    $pdo = db();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'UPDATE products
             SET category_id = :category_id,
                 subcategory_id = :subcategory_id,
                 product_name = :product_name,
                 product_type = :product_type,
                 primary_unit_id = :primary_unit_id,
                 secondary_unit_id = :secondary_unit_id,
                 secondary_conversion = :secondary_conversion,
                 hsn_id = :hsn_id,
                 enter_mrp = :enter_mrp,
                 gst_type = :gst_type,
                 final_mrp = :final_mrp,
                 purchase_price = :purchase_price,
                 purchase_tax_type = :purchase_tax_type,
                 sale_price = :sale_price,
                 sale_tax_type = :sale_tax_type,
                 reorder_level = :reorder_level,
                 track_batch = :track_batch,
                 track_expiry = :track_expiry,
                 status = :status,
                 updated_at = NOW()
             WHERE id = :id
               AND branch_id = :branch_id'
        );

        $stmt->execute([
            ':category_id' => $categoryId,
            ':subcategory_id' => $subcategoryId > 0 ? $subcategoryId : null,
            ':product_name' => $productName,
            ':product_type' => $productType,
            ':primary_unit_id' => $primaryUnitId,
            ':secondary_unit_id' => $secondaryUnitId > 0 ? $secondaryUnitId : null,
            ':secondary_conversion' => $secondaryConversion,
            ':hsn_id' => $hsnId > 0 ? $hsnId : null,
            ':enter_mrp' => $enterMrp,
            ':gst_type' => $gstType,
            ':final_mrp' => $finalMrp,
            ':purchase_price' => $purchasePrice,
            ':purchase_tax_type' => $purchaseTaxType,
            ':sale_price' => $salePrice,
            ':sale_tax_type' => $saleTaxType,
            ':reorder_level' => $reorderLevel,
            ':track_batch' => $trackBatch,
            ':track_expiry' => $trackExpiry,
            ':status' => $status,
            ':id' => $productId,
            ':branch_id' => $branchId,
        ]);

        product_sync_sale_prices(
            $branchId,
            $productId,
            (int)$user['id'],
            $salePrices
        );

        $pdo->commit();

        audit_log((int)$user['id'], ACTION_UPDATE, [
            'company_id' => (int)$context['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int)$access['menu']['id'],
            'record_id' => $productId,
            'old_data' => $old,
        ]);

        json_success('Product updated successfully.', [
            'ref' => encryptReference('product', $productId),
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            json_error('Product update conflicts with an existing record.', 409);
        }

        throw $exception;
    }
}

json_error('Method not allowed. Product deletion is not enabled.', 405);
    