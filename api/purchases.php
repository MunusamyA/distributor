<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Purchase API - final structure
 *
 * Purchase invoice facts live in purchases / purchase_items.
 * Money lives in supplier_payments / supplier_payment_splits.
 * Settlement lives in supplier_payment_allocations / supplier_credit_allocations.
 * Balance and payment status are calculated live through vw_purchase_outstanding.
 */

function purchase_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('Purchase is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id,b.company_id,b.branch_name,b.state_code,c.company_name
         FROM branches b
         INNER JOIN companies c ON c.id=b.company_id
         WHERE b.id=:branch_id AND b.status=1 AND c.status=1
         LIMIT 1'
    );
    $stmt->execute([':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_error('Your assigned branch is invalid or inactive.', 403);
    }

    return [
        'branch_id' => (int)$row['branch_id'],
        'company_id' => (int)$row['company_id'],
        'branch_name' => (string)$row['branch_name'],
        'state_code' => trim((string)($row['state_code'] ?? '')),
        'company_name' => (string)$row['company_name'],
    ];
}

function purchase_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'purchase');
    } catch (Throwable $e) {
        json_error('Invalid Purchase reference.', 422);
    }
    return 0;
}

function purchase_supplier_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'supplier');
    } catch (Throwable $e) {
        json_error('Invalid Supplier reference.', 422, ['supplier_ref' => 'Select a valid Supplier.']);
    }
    return 0;
}

function purchase_product_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'product');
    } catch (Throwable $e) {
        json_error('Invalid Product reference.', 422, ['items' => 'Select a valid Product.']);
    }
    return 0;
}

function purchase_item_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'purchase_item');
    } catch (Throwable $e) {
        json_error('Invalid Purchase Item reference.', 422, ['items' => 'One Purchase item reference is invalid.']);
    }
    return 0;
}

function purchase_hsn_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'hsn');
    } catch (Throwable $e) {
        json_error('Invalid HSN reference.', 422, ['items' => 'Select a valid HSN.']);
    }
    return 0;
}

function purchase_account_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'account');
    } catch (Throwable $e) {
        json_error('Invalid Account reference.', 422, ['payments' => 'Select a valid Account.']);
    }
    return 0;
}

function purchase_date_value($value, string $field, string $label): string
{
    $value = trim((string)$value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        json_error('Purchase validation failed.', 422, [$field => 'Enter a valid ' . $label . '.']);
    }
    $date = DateTime::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        json_error('Purchase validation failed.', 422, [$field => 'Enter a valid ' . $label . '.']);
    }
    return $value;
}

function purchase_expiry_value($value): ?string
{
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }

    if (preg_match('/^(\d{4})-(\d{2})$/', $value, $m)) {
        $first = DateTime::createFromFormat('Y-m-d', $m[1] . '-' . $m[2] . '-01');
        if (!$first || $first->format('Y-m') !== $m[1] . '-' . $m[2]) {
            json_error('Purchase validation failed.', 422, ['items' => 'Enter a valid Expiry month.']);
        }
        $first->modify('last day of this month');
        return $first->format('Y-m-d');
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if ($date && $date->format('Y-m-d') === $value) {
            return $value;
        }
    }

    json_error('Purchase validation failed.', 422, ['items' => 'Enter a valid Expiry date.']);
    return null;
}

function purchase_nonnegative($value, string $label, int $places = 3): float
{
    if ($value === '' || $value === null) {
        return 0.0;
    }
    if (!is_numeric($value)) {
        json_error('Purchase validation failed.', 422, ['items' => $label . ' must be numeric.']);
    }
    $number = round((float)$value, $places);
    if ($number < 0) {
        json_error('Purchase validation failed.', 422, ['items' => $label . ' cannot be negative.']);
    }
    return $number;
}

function purchase_number(int $branchId): string
{
    $stmt = db()->prepare(
        "SELECT purchase_no FROM purchases
         WHERE branch_id=:branch_id AND purchase_no REGEXP '^PUR[0-9]+$'
         ORDER BY CAST(SUBSTRING(purchase_no,4) AS UNSIGNED) DESC LIMIT 1"
    );
    $stmt->execute([':branch_id' => $branchId]);
    $last = (string)($stmt->fetchColumn() ?: '');
    $next = 1;
    if ($last !== '' && preg_match('/^PUR([0-9]+)$/i', $last, $m)) {
        $next = ((int)$m[1]) + 1;
    }
    return 'PUR' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
}

function purchase_supplier_payment_number(
    PDO $pdo,
    int $branchId,
    int $purchaseId
): string {
    $base =
        'SP-P' .
        str_pad(
            (string)$purchaseId,
            8,
            '0',
            STR_PAD_LEFT
        );

    $candidate = $base;
    $sequence = 1;

    $stmt = $pdo->prepare(
        'SELECT id
         FROM supplier_payments
         WHERE branch_id=:branch_id
           AND payment_no=:payment_no
         LIMIT 1'
    );

    while (true) {
        $stmt->execute([
            ':branch_id' => $branchId,
            ':payment_no' => $candidate,
        ]);

        if (!$stmt->fetchColumn()) {
            return $candidate;
        }

        $sequence++;

        $candidate =
            $base .
            '-' .
            str_pad(
                (string)$sequence,
                2,
                '0',
                STR_PAD_LEFT
            );
    }
}

function purchase_supplier(int $branchId, int $supplierId, bool $activeOnly = true): array
{
    $sql = 'SELECT id,supplier_code,supplier_name,state_code,opening_balance,opening_balance_type,status
            FROM suppliers WHERE id=:id AND branch_id=:branch_id';
    if ($activeOnly) {
        $sql .= ' AND status=1';
    }
    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $supplierId, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_error('Purchase validation failed.', 422, ['supplier_ref' => 'Select an active Supplier.']);
    }
    return $row;
}

function purchase_product(int $branchId, int $productId): array
{
    $stmt = db()->prepare(
        'SELECT p.id,p.product_code,p.product_name,p.barcode,p.primary_unit_id,p.secondary_unit_id,
                p.secondary_conversion,p.track_batch,p.track_expiry,p.purchase_tax_type,
                p.enter_mrp,p.final_mrp,p.mrp,p.mrp_unit_id,p.purchase_price,p.hsn_id,
                pu.unit_name AS primary_unit_name,pu.unit_symbol AS primary_unit_symbol,
                su.unit_name AS secondary_unit_name,su.unit_symbol AS secondary_unit_symbol,
                h.hsn_code,h.gst_rate
         FROM products p
         INNER JOIN units pu ON pu.id=p.primary_unit_id AND pu.branch_id=p.branch_id
         LEFT JOIN units su ON su.id=p.secondary_unit_id AND su.branch_id=p.branch_id
         LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id
         WHERE p.id=:id AND p.branch_id=:branch_id AND p.status=1
         LIMIT 1'
    );
    $stmt->execute([':id' => $productId, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_error('Purchase validation failed.', 422, ['items' => 'One selected Product is inactive or unavailable.']);
    }
    return $row;
}

function purchase_hsn(int $branchId, int $hsnId): array
{
    $stmt = db()->prepare(
        'SELECT id,hsn_code,description,gst_rate,cgst_rate,sgst_rate,igst_rate,cess_rate,status
         FROM hsn_master
         WHERE id=:id AND branch_id=:branch_id AND status=1
         LIMIT 1'
    );
    $stmt->execute([':id' => $hsnId, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_error('Purchase validation failed.', 422, ['items' => 'Select an active HSN.']);
    }
    return $row;
}

function purchase_account(int $branchId, int $accountId): array
{
    $stmt = db()->prepare(
        'SELECT id,account_name,account_type,upi_id,status
         FROM accounts
         WHERE id=:id AND branch_id=:branch_id AND status=1
         LIMIT 1'
    );
    $stmt->execute([':id' => $accountId, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        json_error('Purchase validation failed.', 422, ['payments' => 'Select an active Account.']);
    }
    return $row;
}

function purchase_product_options(int $branchId, bool $includeLastPurchase = false): array
{
    $lastByProduct = [];
    if ($includeLastPurchase) {
        // Only active purchases and products in the authenticated branch. Resolve
        // ties deterministically using the last invoice line, not a merged batch.
        $history = db()->prepare('SELECT ranked.* FROM (
            SELECT pi.product_id,pi.primary_unit_id,pi.secondary_unit_id,pi.secondary_conversion,
                   pi.primary_qty,pi.secondary_qty,pi.free_primary_qty,pi.free_secondary_qty,
                   pi.mrp,pi.mrp_unit_id,pi.purchase_rate,pi.purchase_tax_type,pi.discount_type,pi.discount_value,
                   h.hsn_code, p.purchase_date,
                   ROW_NUMBER() OVER (PARTITION BY pi.product_id ORDER BY p.purchase_date DESC,p.id DESC,pi.id DESC) AS rn
            FROM purchase_items pi
            INNER JOIN purchases p ON p.id=pi.purchase_id
            INNER JOIN products pr ON pr.id=pi.product_id AND pr.branch_id=p.branch_id AND pr.status=1
            LEFT JOIN hsn_master h ON h.id=pi.hsn_id AND h.branch_id=p.branch_id AND h.status=1
            WHERE p.branch_id=:branch_id AND p.status=1
        ) ranked WHERE ranked.rn=1');
        $history->execute([':branch_id' => $branchId]);
        foreach ($history->fetchAll(PDO::FETCH_ASSOC) as $previous) {
            $lastByProduct[(int)$previous['product_id']] = $previous;
        }
    }
    $stmt = db()->prepare(
        'SELECT p.id,p.product_code,p.product_name,p.barcode,p.secondary_conversion,p.track_batch,p.track_expiry,
                p.purchase_tax_type,p.enter_mrp,p.final_mrp,p.mrp,p.purchase_price,h.id AS hsn_id,
                p.pricing_unit_id,p.mrp_unit_id,p.primary_unit_id,p.secondary_unit_id,
                pu.unit_name AS primary_unit_name,pu.unit_symbol AS primary_unit_symbol,
                su.unit_name AS secondary_unit_name,su.unit_symbol AS secondary_unit_symbol,
                h.hsn_code,h.gst_rate
         FROM products p
         INNER JOIN units pu ON pu.id=p.primary_unit_id AND pu.branch_id=p.branch_id
         LEFT JOIN units su ON su.id=p.secondary_unit_id AND su.branch_id=p.branch_id
         LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id
         WHERE p.branch_id=:branch_id AND p.status=1
         ORDER BY p.product_name,p.product_code'
    );
    $stmt->execute([':branch_id' => $branchId]);

    // Every active branch Sales Type must be available for a new receipt,
    // even when a Product Master price row has not been configured yet.
    // For missing/inactive product rules use the active Sales Type defaults.
    // All products support purchase-lot pricing, regardless of manual Batch Tracking.
    $priceStmt = db()->prepare('SELECT p.id AS product_id,st.id AS seller_type_id,
        COALESCE(sp.sale_price,0) AS sale_price,
        COALESCE(sp.markup_type,st.markup_type) AS markup_type,
        COALESCE(sp.markup_value,st.markup_value) AS markup_value,
        st.profit_gst_percent,st.seller_type_name
        FROM products p
        JOIN sales_types st ON st.branch_id=p.branch_id AND st.status=1
        LEFT JOIN product_sales_prices sp ON sp.branch_id=p.branch_id AND sp.product_id=p.id
            AND sp.seller_type_id=st.id AND sp.status=1
        WHERE p.branch_id=? AND p.status=1
        ORDER BY st.sort_order,st.seller_type_name,st.id');
    $priceStmt->execute([$branchId]);
    $pricesByProduct=[];
    foreach ($priceStmt->fetchAll(PDO::FETCH_ASSOC) as $price) {
        $pricesByProduct[(int)$price['product_id']][] = [
            'sales_type_id'=>(int)$price['seller_type_id'], 'name'=>(string)$price['seller_type_name'],
            'rate'=>(float)$price['sale_price'], 'markup_type'=>(int)$price['markup_type'],
            'markup_value'=>(float)$price['markup_value'], 'profit_gst_percent'=>(float)$price['profit_gst_percent']
        ];
    }
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $mrp = (float)$row['enter_mrp'];
        if ($mrp <= 0) {
            $mrp = (float)$row['final_mrp'];
        }
        if ($mrp <= 0) {
            $mrp = (float)$row['mrp'];
        }
        $rows[] = [
            'ref' => encryptReference('product', (int)$row['id']),
            'product_code' => (string)$row['product_code'],
            'product_name' => (string)$row['product_name'],
            'barcode' => (string)($row['barcode'] ?? ''),
            'primary_unit' => trim((string)($row['primary_unit_symbol'] ?: $row['primary_unit_name'])),
            'secondary_unit' => $row['secondary_unit_name'] === null
                ? ''
                : trim((string)($row['secondary_unit_symbol'] ?: $row['secondary_unit_name'])),
            'conversion' => $row['secondary_conversion'] === null ? null : (float)$row['secondary_conversion'],
            'track_batch' => (int)$row['track_batch'],
            'track_expiry' => (int)$row['track_expiry'],
            'purchase_tax_type' => in_array((int)$row['purchase_tax_type'], [1, 2], true) ? (int)$row['purchase_tax_type'] : 2,
            'hsn_ref' => $row['hsn_id'] === null ? '' : encryptReference('hsn', (int)$row['hsn_id']),
            'hsn_code' => (string)($row['hsn_code'] ?? ''),
            'gst_rate' => (float)($row['gst_rate'] ?? 0),
            'mrp' => round($mrp, 2),
            'mrp_unit_id' => $row['mrp_unit_id'] === null ? null : (int)$row['mrp_unit_id'],
            'purchase_price' => round((float)$row['purchase_price'], 4),
            'selling_rates' => $pricesByProduct[(int)$row['id']] ?? [],
            'pricing_unit_id' => $row['pricing_unit_id'] === null ? null : (int)$row['pricing_unit_id'],
            'primary_unit_id' => (int)$row['primary_unit_id'],
            'secondary_unit_id' => $row['secondary_unit_id'] === null ? null : (int)$row['secondary_unit_id'],
        ];
        if ($includeLastPurchase) {
            $previous = $lastByProduct[(int)$row['id']] ?? null;
            // Do not reinterpret an old BOX/PCS rate or quantities if the master
            // unit configuration has changed since that invoice.
            $compatible = $previous !== null
                && (int)$previous['primary_unit_id'] === (int)$row['primary_unit_id']
                && (int)$previous['secondary_unit_id'] === (int)$row['secondary_unit_id']
                && abs((float)$previous['secondary_conversion'] - (float)$row['secondary_conversion']) < 0.000001;
            $last = null;
            if ($compatible) {
                $last = [
                    'purchase_date' => (string)$previous['purchase_date'],
                    'hsn_code' => (string)($previous['hsn_code'] ?? ''),
                    'purchase_tax_type' => (int)$previous['purchase_tax_type'],
                    'discount_type' => (int)$previous['discount_type'],
                    'mrp_unit_id' => $previous['mrp_unit_id'] === null ? ($row['mrp_unit_id'] === null ? (int)$row['primary_unit_id'] : (int)$row['mrp_unit_id']) : (int)$previous['mrp_unit_id'],
                ];
                foreach (['primary_qty','secondary_qty','free_primary_qty','free_secondary_qty','mrp','purchase_rate','discount_value'] as $field) {
                    $last[$field] = (float)$previous[$field];
                }
            }
            $rows[count($rows)-1]['last_purchase'] = $last;
            $rows[count($rows)-1]['last_purchase_units_changed'] = $previous !== null && !$compatible;
        }
    }
    return $rows;
}

function purchase_options(int $branchId, array $context): array
{
    $supplierStmt = db()->prepare(
        'SELECT s.id,s.supplier_code,s.supplier_name,s.state_code,
                COALESCE(vc.available_credit,0) AS available_credit
         FROM suppliers s
         LEFT JOIN vw_supplier_available_credit vc ON vc.supplier_id=s.id AND vc.branch_id=s.branch_id
         WHERE s.branch_id=:branch_id AND s.status=1
         ORDER BY s.supplier_name'
    );
    $supplierStmt->execute([':branch_id' => $branchId]);
    $suppliers = [];
    foreach ($supplierStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $suppliers[] = [
            'ref' => encryptReference('supplier', (int)$row['id']),
            'code' => (string)$row['supplier_code'],
            'name' => (string)$row['supplier_name'],
            'state_code' => trim((string)($row['state_code'] ?? '')),
            'available_credit' => round((float)$row['available_credit'], 2),
        ];
    }

    $accountStmt = db()->prepare(
        'SELECT id,account_code,account_name,account_type,bank_name,upi_id,is_default_cash
         FROM accounts
         WHERE branch_id=:branch_id AND status=1
         ORDER BY account_type,account_name'
    );
    $accountStmt->execute([':branch_id' => $branchId]);
    $accounts = [];
    foreach ($accountStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $accounts[] = [
            'ref' => encryptReference('account', (int)$row['id']),
            'code' => (string)$row['account_code'],
            'name' => (string)$row['account_name'],
            'type' => (int)$row['account_type'],
            'bank_name' => (string)($row['bank_name'] ?? ''),
            'upi_id' => (string)($row['upi_id'] ?? ''),
            'default_cash' => (int)$row['is_default_cash'],
        ];
    }

    $hsnStmt = db()->prepare(
        'SELECT id,hsn_code,description,gst_rate,cgst_rate,sgst_rate,igst_rate,cess_rate
         FROM hsn_master
         WHERE branch_id=:branch_id AND status=1
         ORDER BY hsn_code'
    );
    $hsnStmt->execute([':branch_id' => $branchId]);
    $hsns = [];
    foreach ($hsnStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $hsns[] = [
            'ref' => encryptReference('hsn', (int)$row['id']),
            'hsn_code' => (string)$row['hsn_code'],
            'description' => (string)($row['description'] ?? ''),
            'gst_rate' => round((float)$row['gst_rate'], 2),
            'cgst_rate' => round((float)$row['cgst_rate'], 2),
            'sgst_rate' => round((float)$row['sgst_rate'], 2),
            'igst_rate' => round((float)$row['igst_rate'], 2),
            'cess_rate' => round((float)$row['cess_rate'], 2),
        ];
    }

    $amountMode = strtolower((string)app_setting('purchase_hsn_tax_column_mode', 'on', $branchId)) === 'off';
    return [
        // Supplier history is requested separately for the selected supplier and product.
        'purchase_hsn_tax_column_mode' => $amountMode ? 'off' : 'on',
        'show_expiry_column' => strtolower((string)app_setting('show_expiry_column', 'on', $branchId)) === 'off' ? 'off' : 'on',
        'next_purchase_no' => purchase_number($branchId),
        'branch' => $context,
        'suppliers' => $suppliers,
        'products' => purchase_product_options($branchId, false),
        'accounts' => $accounts,
        'hsns' => $hsns,
    ];
}

// Explicit batch pricing overrides require the existing Product Edit permission.
function purchase_can_edit_selling_rates(array $user): bool
{
    $stmt=db()->prepare("SELECT * FROM menus WHERE menu_path='product-form.php' AND status=1 LIMIT 1");
    $stmt->execute();
    $menu=$stmt->fetch(PDO::FETCH_ASSOC);
    return $menu && in_array(ACTION_UPDATE,effective_actions_for_menu($user,$menu),true);
}

// Validate and lock before any stock/payment writes (some legacy tables use MyISAM).
// Batch prices are row-scoped. Never write a purchase override to Product Master.
function purchase_require_transactional_batch_schema(PDO $pdo): void {
    $bad=$pdo->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('branches','purchases','purchase_items','products','product_batches','stock_transactions','supplier_payments','supplier_payment_splits','supplier_payment_allocations','supplier_credit_allocations','account_transactions','product_batch_sales_prices','audit_logs') AND ENGINE<>'InnoDB'")->fetchAll(PDO::FETCH_COLUMN);
    if($bad)json_error('Convert transaction tables to InnoDB before posting: '.implode(', ',$bad),409);
    $pdo->query('SELECT id FROM product_batch_sales_prices LIMIT 0');
}

function purchase_batch_decimal($value,string $label,float $max): float
{
    if(!is_scalar($value)||is_bool($value)||!preg_match('/^\d+(?:\.\d{1,2})?$/D',trim((string)$value))){
        json_error($label.' must be a nonnegative number with up to 2 decimals.',422);
    }
    $number=(float)$value;
    if(!is_finite($number)||$number>$max)json_error($label.' exceeds the allowed maximum.',422);
    return round($number,2);
}

function purchase_prepare_batch_prices(PDO $pdo,int $branchId,array $user,array $items,array $rawItems,?int $purchaseId=null): array
{
    // Start from active Sales Types, not from the optional per-product price rows.
    // This is the same rule source exposed by purchase_product_options().
    $config=$pdo->prepare('SELECT st.id AS seller_type_id,
        COALESCE(sp.markup_type,st.markup_type) AS markup_type,
        COALESCE(sp.markup_value,st.markup_value) AS markup_value,
        COALESCE(sp.sale_price,0) AS sale_price,st.profit_gst_percent,st.seller_type_name
        FROM sales_types st
        LEFT JOIN product_sales_prices sp ON sp.branch_id=st.branch_id AND sp.seller_type_id=st.id
            AND sp.product_id=? AND sp.status=1
        WHERE st.branch_id=? AND st.status=1 ORDER BY st.id FOR UPDATE');
    $master=$pdo->prepare('SELECT * FROM products WHERE branch_id=? AND id=? AND status=1 FOR UPDATE');
    $previous=$pdo->prepare('SELECT bp.seller_type_id,bp.sale_price,bp.pricing_unit_id,bp.primary_unit_id,bp.secondary_unit_id,bp.secondary_conversion FROM purchase_items pi JOIN purchases pu ON pu.id=pi.purchase_id AND pu.branch_id=? JOIN product_batches b ON b.branch_id=pu.branch_id AND b.product_id=pi.product_id AND b.batch_no COLLATE utf8mb4_unicode_ci=pi.batch_no AND b.expiry_date <=> pi.expiry_date JOIN product_batch_sales_prices bp ON bp.branch_id=b.branch_id AND bp.product_id=b.product_id AND bp.batch_id=b.id WHERE pu.id=? AND pi.id=?');
    foreach($items as $i=>&$item){
        $item['batch_prices']=[];
        $raw=array_values($rawItems)[$i]['batch_prices']??[];
        if(!is_array($raw)||count($raw)>500) json_error('Invalid batch price entries.',422);
        $master->execute([$branchId,$item['product_id']]);$p=$master->fetch(PDO::FETCH_ASSOC);
        if(!$p)json_error('Product unavailable.',409);
        $config->execute([$item['product_id'],$branchId]);$rules=$config->fetchAll(PDO::FETCH_ASSOC);
        $primary=(int)$p['primary_unit_id'];$secondary=(int)($p['secondary_unit_id']??0);$conv=$secondary>0?(float)$item['secondary_conversion']:1.;
        $unit=(int)($p['pricing_unit_id']?:$primary);$mrpUnit=(int)$item['mrp_unit_id'];
        if($conv<=0||!in_array($unit,array_filter([$primary,$secondary]),true)||!in_array($mrpUnit,array_filter([$primary,$secondary]),true))json_error('Invalid product pricing unit configuration.',422);
        $cap=(float)$item['mrp'];if($unit!==$mrpUnit)$cap=$unit===$secondary?$cap/$conv:$cap*$conv;
        $cap/=1+max(0.,(float)$item['gst_rate'])/100; // MRP includes GST; saved rate excludes GST.
        $received=(float)$item['normalized_paid_qty']+(float)$item['normalized_free_qty'];
        $cost=$received>0?round((float)$item['taxable_amount']/$received*($unit===$secondary?1:$conv),2):0.;
        $overrides=[];foreach($raw as $r){
            if(!is_array($r)||!in_array($r['mode']??null,['auto','manual'],true))json_error('Invalid batch pricing mode.',422);
            $type=filter_var($r['sales_type_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($type===false||isset($overrides[$type]))json_error('Invalid or duplicate Sales Type.',422);
            if(!purchase_can_edit_selling_rates($user))json_error('Product Edit permission is required for batch pricing overrides.',403);
            $overrides[$type]=$r;
        }
        $old=[];if($purchaseId!==null&&!empty($item['item_ref'])){
            $previous->execute([$branchId,$purchaseId,purchase_item_ref_id($item['item_ref'])]);
            foreach($previous->fetchAll(PDO::FETCH_ASSOC) as $r)$old[(int)$r['seller_type_id']]=$r;
        }
        foreach($rules as $r){
            $type=(int)$r['seller_type_id'];$override=$overrides[$type]??null;unset($overrides[$type]);
            // Temporary purchase-row overrides. Product Master rules are never updated.
            $markupType=(int)$r['markup_type'];$markup=(float)$r['markup_value'];$profit=(float)$r['profit_gst_percent'];
            if($override!==null){
                if(array_key_exists('markup_type',$override)){
                    $mt=filter_var($override['markup_type'],FILTER_VALIDATE_INT);
                    if(!in_array($mt,[1,2],true))json_error('Invalid batch Markup Type.',422);
                    $markupType=$mt;
                }
                if(array_key_exists('markup_value',$override))$markup=purchase_batch_decimal($override['markup_value'],'Markup Value',9999999999999.99);
                if(array_key_exists('profit_gst_percent',$override))$profit=purchase_batch_decimal($override['profit_gst_percent'],'Profit GST',100.0);
                if($override['mode']==='auto'&&$cost<=0)json_error('Enter a positive purchase cost before calculating batch selling rates.',422);
            }
            $margin=$markupType===2?$markup:$cost*$markup/100;
            $rate=round($cost+$margin*(1+$profit/100),2);
            if($cost<=0&&$rate<=0)$rate=(float)$r['sale_price'];
            if($override===null&&isset($old[$type])){
                $o=$old[$type];if((int)$o['pricing_unit_id']!==$unit||(int)$o['primary_unit_id']!==$primary||(int)$o['secondary_unit_id']!==$secondary||abs((float)$o['secondary_conversion']-$conv)>.000001)json_error('Saved batch pricing units changed. Review Product Master before editing.',409);
                $rate=(float)$o['sale_price'];
            }elseif(($override['mode']??'')==='manual'){
                $rate=purchase_batch_decimal($override['rate']??null,'Selling Rate',9999999999999.99);
            }
            if(!is_finite($rate)||$rate<=0||$rate>9999999999999.99)json_error('Enter a valid selling rate for '.$p['product_name'].' / '.$r['seller_type_name'].'.',422);
            // Match the existing ERP's rate-to-MRP comparison in the configured price unit.
            if($cap>0&&$rate>round($cap,2)+.001)json_error('Batch selling rate exceeds purchase MRP for '.$p['product_name'].' / '.$r['seller_type_name'].'. Adjust the rate in Sales Type Pricing.',422);
            $item['batch_prices'][]=['seller_type_id'=>$type,'pricing_unit_id'=>$unit,'primary_unit_id'=>$primary,'secondary_unit_id'=>$secondary?:null,'secondary_conversion'=>$conv,'sale_price'=>$rate];
        }
        if($overrides)json_error('Sales Type is not active for this product in this branch.',422);
    }unset($item);return $items;
}

function purchase_calculate_items(array $context, array $supplier, array $rawItems, int $overallDiscountType, float $overallDiscountValue, float $roundOff): array
{
    if (count($rawItems) < 1) {
        json_error('Purchase validation failed.', 422, ['items' => 'Enter at least one Product.']);
    }

    $branchId = (int)$context['branch_id'];
    $items = [];

    if (!in_array($overallDiscountType, [1, 2], true)) {
        $overallDiscountType = 1;
    }
    if ($overallDiscountValue < 0) {
        json_error('Purchase validation failed.', 422, ['overall_discount_value' => 'Overall Discount cannot be negative.']);
    }
    if ($overallDiscountType === 1 && $overallDiscountValue > 100) {
        json_error('Purchase validation failed.', 422, ['overall_discount_value' => 'Overall Discount % cannot exceed 100.']);
    }

    $supplierState = trim((string)($supplier['state_code'] ?? ''));
    $branchState = trim((string)($context['state_code'] ?? ''));
    // Validate state codes only for taxable GST lines, not for exempt purchases.
    $interState = $supplierState !== $branchState;

    foreach ($rawItems as $raw) {
        if (!is_array($raw)) {
            json_error('Invalid purchase item.',422);
        }

        $productId = purchase_product_ref_id($raw['product_ref'] ?? '');
        $product = purchase_product($branchId, $productId);

        $hsnRef = trim((string)($raw['hsn_ref'] ?? ''));
        if ($hsnRef !== '') {
            $hsnId = purchase_hsn_ref_id($hsnRef);
        } elseif ($product['hsn_id'] !== null) {
            $hsnId = (int)$product['hsn_id'];
        } else {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': select HSN.']);
        }
        $hsn = purchase_hsn($branchId, $hsnId);

        $purchaseTaxType = (int)($raw['purchase_tax_type'] ?? $product['purchase_tax_type'] ?? 2);
        if (!in_array($purchaseTaxType, [1, 2], true)) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': select Inclusive or Exclusive Tax Type.']);
        }

        $primaryQty = purchase_nonnegative($raw['primary_qty'] ?? 0, 'Quantity');
        $secondaryQty = purchase_nonnegative($raw['secondary_qty'] ?? 0, 'Secondary Quantity');
        $freePrimary = purchase_nonnegative($raw['free_primary_qty'] ?? 0, 'Free Quantity');
        $freeSecondary = purchase_nonnegative($raw['free_secondary_qty'] ?? 0, 'Free Secondary Quantity');

        if (($primaryQty + $secondaryQty + $freePrimary + $freeSecondary) <= 0) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': enter Purchase Qty or Free Qty.']);
        }
        if ($product['secondary_unit_id'] === null && ($secondaryQty > 0 || $freeSecondary > 0)) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ' does not have a Secondary Unit.']);
        }

        $conversion = $product['secondary_conversion'] === null ? 0.0 : (float)$product['secondary_conversion'];
        if ($product['secondary_unit_id'] !== null && $conversion <= 0) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': Unit conversion is not configured correctly.']);
        }

        /*
         * Batch is internal-only.
         * New tracked items receive an automatic batch number when inserted.
         * Existing tracked items may reuse their old internal batch during edit.
         */
        $batchNo = null;
        $itemRef = trim((string)($raw['item_ref'] ?? ''));

        $expiry = purchase_expiry_value($raw['expiry'] ?? '');
        if ((int)$product['track_expiry'] === 1 && $expiry === null) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': Expiry is required.']);
        }
        if ((int)$product['track_expiry'] !== 1) {
            $expiry = null;
        }
        if ($expiry !== null && $expiry < (string)$context['purchase_date']) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': Expiry cannot be before Purchase Date.']);
        }

        $mrp = purchase_nonnegative($raw['mrp'] ?? 0, 'MRP', 2);
        $mrpUnit = filter_var($raw['mrp_unit_id'] ?? ($product['mrp_unit_id'] ?: $product['primary_unit_id']), FILTER_VALIDATE_INT);
        if (!in_array($mrpUnit, array_filter([(int)$product['primary_unit_id'], (int)$product['secondary_unit_id']]), true)) {
            json_error('Purchase validation failed.',422,['items'=>$product['product_name'].': Select a valid MRP Unit.']);
        }
        $rate = purchase_nonnegative($raw['purchase_rate'] ?? 0, 'Purchase Rate', 4);
        if (($primaryQty + $secondaryQty) > 0 && $rate <= 0) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': Purchase Rate must be greater than zero.']);
        }

        $discountType = (int)($raw['discount_type'] ?? 1);
        if (!in_array($discountType, [1, 2], true)) {
            $discountType = 1;
        }
        $discountValue = purchase_nonnegative($raw['discount_value'] ?? 0, 'Discount', 4);
        if ($discountType === 1 && $discountValue > 100) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': Discount % cannot exceed 100.']);
        }

        /*
         * Product Master rule: 1 Primary Unit = secondary_conversion × Secondary Unit.
         * Purchase Rate is always per Primary Unit.
         * Example: 1 BOX = 12 PCS, 5 BOX + 6 PCS at ₹120/BOX
         * paid equivalent = 5 + (6 / 12) = 5.5 BOX.
         * Stock normalization remains (5 × 12) + 6 = 66 PCS.
         */
        $paidEquivalentPrimary = $primaryQty;
        if ($product['secondary_unit_id'] !== null) {
            $paidEquivalentPrimary += $secondaryQty / $conversion;
        }

        $gross = round($paidEquivalentPrimary * $rate, 2);
        $discountAmount = $discountType === 1
            ? round($gross * $discountValue / 100, 2)
            : round($discountValue, 2);
        if ($discountAmount > $gross) {
            json_error('Purchase validation failed.', 422, ['items' => $product['product_name'] . ': Discount cannot exceed item amount.']);
        }

        $netBeforeTax = round($gross - $discountAmount, 2);
        $gstRate = round((float)($hsn['gst_rate'] ?? 0), 2);
        if ($gstRate > 0 && (!purchase_valid_state_code($branchState) || !purchase_valid_state_code($supplierState))) {
            json_error('GST purchase requires valid Branch and Supplier State Codes. Update the respective masters.', 422, [
                'supplier_ref' => 'Set valid two-digit GST state codes for both the billing branch and the supplier.'
            ]);
        }
        $taxable = $netBeforeTax;
        $cgst = 0.0;
        $sgst = 0.0;
        $igst = 0.0;

        if ($purchaseTaxType === 1 && $gstRate > 0) {
            // Inclusive: rate already contains GST, so extract the tax.
            $taxable = round($netBeforeTax / (1 + ($gstRate / 100)), 2);
            $taxAmount = round($netBeforeTax - $taxable, 2);
            if ($interState) {
                $igst = $taxAmount;
            } else {
                $cgst = round($taxAmount / 2, 2);
                $sgst = round($taxAmount - $cgst, 2);
            }
            $lineTotal = $netBeforeTax;
        } else {
            // Exclusive: GST is added over the discounted taxable value.
            if ($gstRate > 0) {
                if ($interState) {
                    $igstRate = (float)($hsn['igst_rate'] ?? 0);
                    if ($igstRate <= 0) $igstRate = $gstRate;
                    $igst = round($taxable * $igstRate / 100, 2);
                } else {
                    $cgstRate = (float)($hsn['cgst_rate'] ?? 0);
                    $sgstRate = (float)($hsn['sgst_rate'] ?? 0);
                    if ($cgstRate <= 0 && $sgstRate <= 0) {
                        $cgstRate = $gstRate / 2;
                        $sgstRate = $gstRate / 2;
                    }
                    $cgst = round($taxable * $cgstRate / 100, 2);
                    $sgst = round($taxable * $sgstRate / 100, 2);
                }
            }
            $lineTotal = round($taxable + $cgst + $sgst + $igst, 2);
        }

        // Check the browser's final line amounts against the authoritative
        // rate/quantity/discount/GST calculation BEFORE overall discount.
        // Older clients may omit these optional fields.
        foreach (['line_amount_excl'=>$taxable, 'line_amount_incl'=>$lineTotal] as $key=>$expected) {
            if (array_key_exists($key,$raw) && abs(purchase_nonnegative($raw[$key], 'Line amount', 2)-$expected) > 0.005) {
                json_error('Purchase amount changed. Review item rate, discount and GST before saving.',422,
                    ['items'=>$product['product_name'].': line amount mismatch.']);
            }
        }

        $normalizedPaid = $product['secondary_unit_id'] !== null
            ? round(($primaryQty * $conversion) + $secondaryQty, 3)
            : round($primaryQty, 3);
        $normalizedFree = $product['secondary_unit_id'] !== null
            ? round(($freePrimary * $conversion) + $freeSecondary, 3)
            : round($freePrimary, 3);

        /*
         * One purchase row = one receipt/batch identity.
         * Two supplier invoice lines can share the same product, rate, MRP and
         * expiry yet represent different physical lots. Never auto-merge them.
         * Product Master is not duplicated: both lines keep product_id.
         */
        $item = [
            'item_ref' => $itemRef,
            'product_id' => $productId,
            'product_name' => (string)$product['product_name'],
            'hsn_id' => $hsnId,
            'purchase_tax_type' => $purchaseTaxType,
            'track_batch' => (int)$product['track_batch'],
            'batch_no' => $batchNo,
            'expiry_date' => $expiry,
            'mrp' => $mrp,
            'mrp_unit_id' => $mrpUnit,
            'primary_unit_id' => (int)$product['primary_unit_id'],
            'secondary_unit_id' => $product['secondary_unit_id'] === null ? null : (int)$product['secondary_unit_id'],
            'secondary_conversion' => $product['secondary_unit_id'] === null ? null : round($conversion, 3),
            'primary_qty' => $primaryQty,
            'secondary_qty' => $secondaryQty,
            'free_primary_qty' => $freePrimary,
            'free_secondary_qty' => $freeSecondary,
            'normalized_paid_qty' => $normalizedPaid,
            'normalized_free_qty' => $normalizedFree,
            'purchase_rate' => $rate,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'gross_amount' => $gross,
            'discount_amount' => $discountAmount,
            'discount_base' => $netBeforeTax,
            'overall_discount_amount' => 0.0,
            'taxable_amount' => $taxable,
            'gst_rate' => $gstRate,
            'cgst_amount' => $cgst,
            'sgst_amount' => $sgst,
            'igst_amount' => $igst,
            'line_total' => $lineTotal,
        ];

        $items[] = $item;
    }

    if (count($items) < 1) {
        json_error('Purchase validation failed.', 422, ['items' => 'Enter at least one Product.']);
    }

    $subtotal = 0.0;
    $discountTotal = 0.0;
    $discountBaseTotal = 0.0;
    foreach ($items as $item) {
        $subtotal += $item['gross_amount'];
        $discountTotal += $item['discount_amount'];
        $discountBaseTotal += $item['discount_base'];
    }

    $subtotal = round($subtotal, 2);
    $discountTotal = round($discountTotal, 2);
    $discountBaseTotal = round($discountBaseTotal, 2);

    $overallDiscountAmount = $overallDiscountType === 1
        ? round($discountBaseTotal * $overallDiscountValue / 100, 2)
        : round($overallDiscountValue, 2);

    if ($overallDiscountAmount > $discountBaseTotal + 0.01) {
        json_error('Purchase validation failed.', 422, [
            'overall_discount_value' => 'Overall Discount cannot exceed the amount after Item Discount.'
        ]);
    }
    $overallDiscountAmount = min($overallDiscountAmount, $discountBaseTotal);

    $eligible = [];
    foreach ($items as $index => $item) {
        if ((float)$item['discount_base'] > 0) {
            $eligible[] = $index;
        }
    }

    $remainingOverall = $overallDiscountAmount;
    $eligibleCount = count($eligible);
    foreach ($eligible as $position => $index) {
        $share = 0.0;
        if ($overallDiscountAmount > 0 && $discountBaseTotal > 0) {
            $share = $position === $eligibleCount - 1
                ? $remainingOverall
                : round($overallDiscountAmount * (float)$items[$index]['discount_base'] / $discountBaseTotal, 2);
            $share = min($share, (float)$items[$index]['discount_base'], $remainingOverall);
            $remainingOverall = round($remainingOverall - $share, 2);
        }

        $adjustedBase = round((float)$items[$index]['discount_base'] - $share, 2);
        $gstRate = (float)$items[$index]['gst_rate'];
        $taxType = (int)$items[$index]['purchase_tax_type'];
        $hsn = purchase_hsn($branchId, (int)$items[$index]['hsn_id']);
        $taxable = $adjustedBase;
        $cgst = 0.0;
        $sgst = 0.0;
        $igst = 0.0;

        if ($taxType === 1 && $gstRate > 0) {
            $taxable = round($adjustedBase / (1 + ($gstRate / 100)), 2);
            $taxAmount = round($adjustedBase - $taxable, 2);
            if ($interState) {
                $igst = $taxAmount;
            } else {
                $cgst = round($taxAmount / 2, 2);
                $sgst = round($taxAmount - $cgst, 2);
            }
            $lineTotal = $adjustedBase;
        } else {
            if ($gstRate > 0) {
                if ($interState) {
                    $igstRate = (float)($hsn['igst_rate'] ?? 0);
                    if ($igstRate <= 0) $igstRate = $gstRate;
                    $igst = round($taxable * $igstRate / 100, 2);
                } else {
                    $cgstRate = (float)($hsn['cgst_rate'] ?? 0);
                    $sgstRate = (float)($hsn['sgst_rate'] ?? 0);
                    if ($cgstRate <= 0 && $sgstRate <= 0) {
                        $cgstRate = $gstRate / 2;
                        $sgstRate = $gstRate / 2;
                    }
                    $cgst = round($taxable * $cgstRate / 100, 2);
                    $sgst = round($taxable * $sgstRate / 100, 2);
                }
            }
            $lineTotal = round($taxable + $cgst + $sgst + $igst, 2);
        }

        $items[$index]['overall_discount_amount'] = round($share, 2);
        $items[$index]['taxable_amount'] = $taxable;
        $items[$index]['cgst_amount'] = $cgst;
        $items[$index]['sgst_amount'] = $sgst;
        $items[$index]['igst_amount'] = $igst;
        $items[$index]['line_total'] = $lineTotal;
    }

    foreach ($items as &$item) {
        unset($item['discount_base']);
    }
    unset($item);

    $gstTotal = 0.0;
    $lineTotalSum = 0.0;
    foreach ($items as $item) {
        $gstTotal += $item['cgst_amount'] + $item['sgst_amount'] + $item['igst_amount'];
        $lineTotalSum += $item['line_total'];
    }

    $gstTotal = round($gstTotal, 2);
    $grandTotal = round($lineTotalSum + $roundOff, 2);
    if ($grandTotal < 0) {
        json_error('Purchase validation failed.', 422, ['round_off' => 'Grand Total cannot be negative.']);
    }

    return [
        'items' => $items,
        'subtotal' => $subtotal,
        'discount_total' => $discountTotal,
        'overall_discount_type' => $overallDiscountType,
        'overall_discount_value' => round($overallDiscountValue, 4),
        'overall_discount_amount' => round($overallDiscountAmount, 2),
        'gst_total' => $gstTotal,
        'round_off' => $roundOff,
        'grand_total' => $grandTotal,
    ];

}

/**
 * Effective purchase cost (before GST) per actual stocked unit.
 * The supplier's original purchase_rate is preserved separately.
 * For products with a secondary unit, stock is normalized to that unit;
 * otherwise stock uses the primary unit. Free units dilute the cost.
 * Overall and line discounts are already apportioned in taxable_amount.
 * This value is for purchase reporting only, never Sales Type/pricing updates.
 */
function purchase_effective_unit_cost(array $item): float
{
    $primary = (float)($item['primary_qty'] ?? 0);
    $secondary = (float)($item['secondary_qty'] ?? 0);
    $freePrimary = (float)($item['free_primary_qty'] ?? 0);
    $freeSecondary = (float)($item['free_secondary_qty'] ?? 0);
    $hasSecondary = isset($item['secondary_unit_id']) && $item['secondary_unit_id'] !== null;
    $conversion = (float)($item['secondary_conversion'] ?? 0);
    $received = $hasSecondary
        ? (($primary + $freePrimary) * $conversion) + $secondary + $freeSecondary
        : $primary + $freePrimary;

    return $received > 0
        ? round((float)($item['taxable_amount'] ?? 0) / $received, 4)
        : 0.0;
}


/**
 * GST state/UT codes. Never infer intrastate supplies from missing addresses.
 * The state must be a two-digit code, not a state name or GSTIN.
 */
function purchase_valid_state_code($value): bool
{
    return preg_match('/^(0[1-9]|[12][0-9]|3[0-8])$/D', trim((string)$value)) === 1;
}

/**
 * Price from the LATEST active purchase date, by (purchase_date,id), without
 * changing historical purchase-item rates. Revisions/deletion of older bills
 * therefore cannot accidentally supersede a newer product cost.
 *
 * Cost = purchase_items.taxable_amount / (paid + free stocked quantity),
 * then converted to the Product Master's selected pricing unit. This assumes
 * recoverable input GST; it does not add supplier GST to the pricing cost.
 *
 * Existing selling prices are recalculated only if they match their previous
 * automatic cost + configured markup + dynamic profit-GST formula. This is a
 * best-effort protection for manual overrides in the legacy schema (which has
 * no persisted manual/auto price flag). Sales Type Master updates remain
 * authoritative for markup rule changes.
 */
function purchase_sync_latest_product_costs(PDO $pdo, int $branchId, array $productIds): array
{
    $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds),
        static fn (int $id): bool => $id > 0)));
    sort($productIds, SORT_NUMERIC);
    $stats = ['products_updated'=>0, 'prices_updated'=>0, 'manual_prices_preserved'=>0,
              'mrp_prices_preserved'=>0, 'without_active_cost'=>0];
    if (!$productIds) return $stats;

    // No silent fixed fallback to 5%: dynamic schema migration is required.
    $column = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_types' AND COLUMN_NAME='profit_gst_percent'");
    if (!(int)$column->fetchColumn()) {
        json_error('Complete the dynamic Profit GST database migration before updating purchase prices.', 409);
    }
    $productStmt = $pdo->prepare('SELECT p.id,p.branch_id,p.track_batch,p.purchase_price,p.purchase_tax_type,p.pricing_unit_id,p.primary_unit_id,
        p.secondary_unit_id,p.secondary_conversion,p.mrp,p.mrp_unit_id,p.enter_mrp,p.final_mrp,COALESCE(h.gst_rate,0) AS master_gst_rate
        FROM products p LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id
        WHERE p.id=? AND p.branch_id=? FOR UPDATE');
    $lastStmt = $pdo->prepare('SELECT p.id FROM purchases p
        INNER JOIN purchase_items pi ON pi.purchase_id=p.id
        WHERE p.branch_id=? AND p.status=1 AND pi.product_id=? AND pi.taxable_amount>0
        ORDER BY p.purchase_date DESC,p.id DESC LIMIT 1');
    $costStmt = $pdo->prepare('SELECT
         SUM(pi.taxable_amount) AS total_cost,
         SUM(CASE WHEN pi.secondary_unit_id IS NOT NULL
                  THEN (pi.primary_qty+pi.free_primary_qty)*pi.secondary_conversion
                       +pi.secondary_qty+pi.free_secondary_qty
                  ELSE pi.primary_qty+pi.free_primary_qty END) AS stocked_units,
         MAX(pi.secondary_unit_id) AS secondary_unit_id,
         MAX(pi.secondary_conversion) AS unit_conversion
         FROM purchase_items pi WHERE pi.purchase_id=? AND pi.product_id=?');
    $updateCost = $pdo->prepare('UPDATE products SET purchase_price=?,updated_at=NOW()
        WHERE id=? AND branch_id=?');
    foreach ($productIds as $productId) {
        $productStmt->execute([$productId,$branchId]);
        $product = $productStmt->fetch(PDO::FETCH_ASSOC);
        if (!$product) continue;
        $lastStmt->execute([$branchId,$productId]);
        $lastPurchaseId=(int)($lastStmt->fetchColumn() ?: 0);
        if ($lastPurchaseId < 1) {
            $stats['without_active_cost']++;
            // Do not zero Product Master cost when a purchase is cancelled.
            continue;
        }
        $costStmt->execute([$lastPurchaseId,$productId]);
        $lot=$costStmt->fetch(PDO::FETCH_ASSOC);
        $stocked=(float)($lot['stocked_units'] ?? 0);
        $net=(float)($lot['total_cost'] ?? 0);
        if ($stocked<=0 || $net<=0) {
            $stats['without_active_cost']++;
            continue;
        }
        $conversion=(float)($product['secondary_conversion'] ?? 0);
        if ($product['secondary_unit_id']!==null && $conversion<=0) {
            // Broken master: never overwrite the product with an unconvertible cost.
            $stats['without_active_cost']++;
            continue;
        }
        $hasSecondary=$product['secondary_unit_id']!==null;
        $pricedPerSecondary=$hasSecondary && (int)$product['pricing_unit_id']===(int)$product['secondary_unit_id'];
        $costUnit=$net/$stocked; // Small-unit cost when secondary unit exists; else base unit.
        $masterCost=$costUnit * ($hasSecondary && !$pricedPerSecondary ? $conversion : 1);
        // Product Master purchase_price is stored in its declared Purchase Tax
        // Type. Batch acquisition costs and batch selling rates stay ex-GST.
        if ((int)$product['purchase_tax_type']===1) $masterCost *= 1 + max(0.,(float)$product['master_gst_rate'])/100;
        $newCost=round($masterCost,2);
        if (!is_finite($newCost) || $newCost<=0) continue;
        // Receipt-specific rates are authoritative for every new purchase.
        // Leave saved Product Master selling prices as legacy/default prices.
        $updateCost->execute([$newCost,$productId,$branchId]);
        $stats['products_updated']++;
    }
    return $stats;
}

function purchase_clean_payments(int $branchId, array $rawPayments): array
{
    $payments = [];
    $total = 0.0;
    $used = [];

    foreach ($rawPayments as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $amount = purchase_nonnegative($raw['amount'] ?? 0, 'Payment Amount', 2);
        if ($amount <= 0) {
            continue;
        }

        $mode = (int)($raw['mode'] ?? 0);
        if (!in_array($mode, [1, 2, 3, 4], true)) {
            json_error('Purchase validation failed.', 422, ['payments' => 'Select a valid Payment Mode.']);
        }

        $accountId = purchase_account_ref_id($raw['account_ref'] ?? '');
        $account = purchase_account($branchId, $accountId);
        if ($mode === 1 && (int)$account['account_type'] !== 1) {
            json_error('Purchase validation failed.', 422, ['payments' => 'Cash payment must use a Cash Account.']);
        }
        if ($mode !== 1 && (int)$account['account_type'] !== 2) {
            json_error('Purchase validation failed.', 422, ['payments' => 'UPI, Bank and Cheque must use a Bank Account.']);
        }

        $key = $mode . '|' . $accountId;
        if (isset($used[$key])) {
            json_error('Purchase validation failed.', 422, ['payments' => 'The same Payment Mode and Account is entered twice.']);
        }
        $used[$key] = true;

        $referenceNo = preg_replace('/\s+/', ' ', trim((string)($raw['reference_no'] ?? '')));
        $chequeNo = null;
        $chequeDate = null;
        if ($mode === 4) {
            $chequeNo = preg_replace('/\s+/', ' ', trim((string)($raw['cheque_no'] ?? '')));
            if ($chequeNo === '') {
                json_error('Purchase validation failed.', 422, ['payments' => 'Cheque No. is required.']);
            }
            $chequeDate = purchase_date_value($raw['cheque_date'] ?? '', 'payments', 'Cheque Date');
        }

        $payments[] = [
            'mode' => $mode,
            'account_id' => $accountId,
            'amount' => $amount,
            'reference_no' => $referenceNo === '' ? null : $referenceNo,
            'cheque_no' => $chequeNo,
            'cheque_date' => $chequeDate,
        ];
        $total += $amount;
    }

    return ['rows' => $payments, 'total' => round($total, 2)];
}

function purchase_insert_items_and_stock(PDO $pdo, int $branchId, int $purchaseId, string $purchaseDate, array $items, int $userId): void
{
    $itemStmt = $pdo->prepare(
        'INSERT INTO purchase_items
         (purchase_id,product_id,hsn_id,purchase_tax_type,batch_no,expiry_date,mrp,mrp_unit_id,
          primary_unit_id,secondary_unit_id,secondary_conversion,
          primary_qty,secondary_qty,free_primary_qty,free_secondary_qty,
          purchase_rate,discount_type,discount_value,discount_amount,overall_discount_amount,
          taxable_amount,gst_rate,cgst_amount,sgst_amount,igst_amount,line_total,created_at)
         VALUES
         (:purchase_id,:product_id,:hsn_id,:purchase_tax_type,:batch_no,:expiry_date,:mrp,:mrp_unit_id,
          :primary_unit_id,:secondary_unit_id,:secondary_conversion,
          :primary_qty,:secondary_qty,:free_primary_qty,:free_secondary_qty,
          :purchase_rate,:discount_type,:discount_value,:discount_amount,:overall_discount_amount,
          :taxable_amount,:gst_rate,:cgst_amount,:sgst_amount,:igst_amount,:line_total,NOW())'
    );

    $itemBatchUpdate = $pdo->prepare(
        'UPDATE purchase_items SET batch_no=:batch_no WHERE id=:id AND purchase_id=:purchase_id'
    );

    $batchFind = $pdo->prepare(
        'SELECT id,stock_qty
         FROM product_batches
         WHERE branch_id=:branch_id AND product_id=:product_id AND batch_no=:batch_no
           AND expiry_date <=> :expiry_date
         LIMIT 1 FOR UPDATE'
    );
    // A newly generated internal batch must never be merged into another receipt.
    // An existing batch can be reused only during an edit of its sole owning item.
    $batchOwners = $pdo->prepare('SELECT pi.id,pi.purchase_id
         FROM purchase_items pi JOIN purchases pu ON pu.id=pi.purchase_id
         WHERE pu.branch_id=? AND pi.product_id=? AND pi.batch_no=?
           AND pi.expiry_date <=> ? AND pi.id<>? FOR UPDATE');
    $batchInsert = $pdo->prepare(
        'INSERT INTO product_batches
         (branch_id,product_id,batch_no,expiry_date,mrp,mrp_unit_id,purchase_rate,stock_qty,created_by,updated_by,created_at,updated_at)
         VALUES (:branch_id,:product_id,:batch_no,:expiry_date,:mrp,:mrp_unit_id,:purchase_rate,:stock_qty,:created_by,:updated_by,NOW(),NOW())'
    );
    $batchUpdate = $pdo->prepare(
        'UPDATE product_batches
         SET stock_qty=stock_qty+:stock_qty,mrp=:mrp,mrp_unit_id=:mrp_unit_id,purchase_rate=:purchase_rate,updated_by=:updated_by,updated_at=NOW()
         WHERE id=:id'
    );
    $stockStmt = $pdo->prepare(
        'INSERT INTO stock_transactions
         (branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at)
         VALUES (:branch_id,:product_id,:batch_id,1,\'purchase\',:reference_id,:transaction_date,:qty_in,0,:rate,:created_by,NOW())'
    );

    foreach ($items as $item) {
        $batchNo = trim((string)($item['batch_no'] ?? ''));
        $itemStmt->execute([
            ':purchase_id' => $purchaseId,
            ':product_id' => $item['product_id'],
            ':hsn_id' => $item['hsn_id'],
            ':purchase_tax_type' => $item['purchase_tax_type'],
            ':batch_no' => $batchNo === '' ? null : $batchNo,
            ':expiry_date' => $item['expiry_date'],
            ':mrp' => $item['mrp'],
                    ':mrp_unit_id' => $item['mrp_unit_id'],
            ':primary_unit_id' => $item['primary_unit_id'],
            ':secondary_unit_id' => $item['secondary_unit_id'],
            ':secondary_conversion' => $item['secondary_conversion'],
            ':primary_qty' => $item['primary_qty'],
            ':secondary_qty' => $item['secondary_qty'],
            ':free_primary_qty' => $item['free_primary_qty'],
            ':free_secondary_qty' => $item['free_secondary_qty'],
            ':purchase_rate' => $item['purchase_rate'],
            ':discount_type' => $item['discount_type'],
            ':discount_value' => $item['discount_value'],
            ':discount_amount' => $item['discount_amount'],
            ':overall_discount_amount' => $item['overall_discount_amount'],
            ':taxable_amount' => $item['taxable_amount'],
            ':gst_rate' => $item['gst_rate'],
            ':cgst_amount' => $item['cgst_amount'],
            ':sgst_amount' => $item['sgst_amount'],
            ':igst_amount' => $item['igst_amount'],
            ':line_total' => $item['line_total'],
        ]);

        $purchaseItemId = (int)$pdo->lastInsertId();
        // Each receipt has an internal stock lot, including non-batch-tracked products.
        if ($batchNo === '') {
            $batchNo = 'BAT' . str_pad((string)$purchaseItemId, 10, '0', STR_PAD_LEFT);
            $itemBatchUpdate->execute([
                ':batch_no' => $batchNo,
                ':id' => $purchaseItemId,
                ':purchase_id' => $purchaseId,
            ]);
        }

        $stockQty = round((float)$item['normalized_paid_qty'] + (float)$item['normalized_free_qty'], 3);
        $batchId = null;
        $batch = false;
        {
            $batchFind->execute([
                ':branch_id' => $branchId,
                ':product_id' => $item['product_id'],
                ':batch_no' => $batchNo,
                ':expiry_date' => $item['expiry_date'],
            ]);
            $batch = $batchFind->fetch(PDO::FETCH_ASSOC);
            if ($batch) {
                $oldRef = trim((string)($item['item_ref'] ?? ''));
                $oldId = $oldRef === '' ? 0 : purchase_item_ref_id($oldRef);
                $batchOwners->execute([$branchId,$item['product_id'],$batchNo,$item['expiry_date'],$purchaseItemId]);
                $owners = $batchOwners->fetchAll(PDO::FETCH_ASSOC);
                if ($oldId <= 0 || count($owners) !== 1
                    || (int)$owners[0]['id'] !== $oldId || (int)$owners[0]['purchase_id'] !== $purchaseId) {
                    json_error('Batch already belongs to another or shared receipt. Purchase stopped to protect existing stock and selling rates.',409);
                }
                $batchId = (int)$batch['id'];
                $batchUpdate->execute([
                    ':stock_qty' => $stockQty,
                    ':mrp' => $item['mrp'],
                    ':mrp_unit_id' => $item['mrp_unit_id'],
                    ':purchase_rate' => $item['purchase_rate'],
                    ':updated_by' => $userId,
                    ':id' => $batchId,
                ]);
            } else {
                $batchInsert->execute([
                    ':branch_id' => $branchId,
                    ':product_id' => $item['product_id'],
                    ':batch_no' => $batchNo,
                    ':expiry_date' => $item['expiry_date'],
                    ':mrp' => $item['mrp'],
                    ':mrp_unit_id' => $item['mrp_unit_id'],
                    ':purchase_rate' => $item['purchase_rate'],
                    ':stock_qty' => $stockQty,
                    ':created_by' => $userId,
                    ':updated_by' => $userId,
                ]);
                $batchId = (int)$pdo->lastInsertId();
            }
        }

        if($batchId!==null && !empty($item['batch_prices'])){
            // INSERT-only for new receipts. Only a verified edit of this same
            // receipt may update its own price snapshots. Never overwrite an older lot.
            $priceSql='INSERT INTO product_batch_sales_prices(branch_id,product_id,batch_id,seller_type_id,pricing_unit_id,primary_unit_id,secondary_unit_id,secondary_conversion,sale_price,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)';
            if ($batch) $priceSql.=' ON DUPLICATE KEY UPDATE pricing_unit_id=VALUES(pricing_unit_id),primary_unit_id=VALUES(primary_unit_id),secondary_unit_id=VALUES(secondary_unit_id),secondary_conversion=VALUES(secondary_conversion),sale_price=VALUES(sale_price),updated_at=NOW()';
            $save=$pdo->prepare($priceSql);
            $verify=$pdo->prepare('SELECT sale_price,pricing_unit_id,primary_unit_id,secondary_unit_id,secondary_conversion FROM product_batch_sales_prices WHERE branch_id=? AND product_id=? AND batch_id=? AND seller_type_id=?');
            foreach($item['batch_prices'] as $r){
                $save->execute([$branchId,$item['product_id'],$batchId,$r['seller_type_id'],$r['pricing_unit_id'],$r['primary_unit_id'],$r['secondary_unit_id'],$r['secondary_conversion'],$r['sale_price'],$userId]);
                $verify->execute([$branchId,$item['product_id'],$batchId,$r['seller_type_id']]);$actual=$verify->fetch(PDO::FETCH_ASSOC);
                if(!$actual || abs((float)$actual['sale_price']-(float)$r['sale_price'])>.00001 || (int)$actual['pricing_unit_id']!==(int)$r['pricing_unit_id'] || (int)$actual['primary_unit_id']!==(int)$r['primary_unit_id'] || (int)$actual['secondary_unit_id']!==(int)$r['secondary_unit_id'] || abs((float)$actual['secondary_conversion']-(float)$r['secondary_conversion'])>.000001)
                    json_error('Purchase selling price could not be verified. Purchase save stopped.',409);
            }
        }
        $stockStmt->execute([
            ':branch_id' => $branchId,
            ':product_id' => $item['product_id'],
            ':batch_id' => $batchId,
            ':reference_id' => $purchaseId,
            ':transaction_date' => $purchaseDate,
            ':qty_in' => $stockQty,
            ':rate' => $item['purchase_rate'],
            ':created_by' => $userId,
        ]);
    }
}

function purchase_old_items(PDO $pdo, int $purchaseId): array
{
    $stmt = $pdo->prepare(
        'SELECT pi.id,pi.product_id,pi.batch_no,pi.expiry_date,pi.primary_qty,pi.secondary_qty,
                pi.free_primary_qty,pi.free_secondary_qty,pi.secondary_unit_id,pi.secondary_conversion,
                pi.purchase_rate
         FROM purchase_items pi
         WHERE pi.purchase_id=:purchase_id
         ORDER BY pi.id'
    );
    $stmt->execute([':purchase_id' => $purchaseId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function purchase_preserve_edit_batches(PDO $pdo, int $purchaseId, array $items): array
{
    $stmt = $pdo->prepare(
        'SELECT id,product_id,batch_no,expiry_date
         FROM purchase_items
         WHERE id=:id AND purchase_id=:purchase_id
         LIMIT 1 FOR UPDATE'
    );

    $usedOldItemIds = [];
    foreach ($items as &$item) {
        $item['batch_no'] = null;
        $itemRef = trim((string)($item['item_ref'] ?? ''));
        if ($itemRef === '') {
            continue;
        }

        $oldItemId = purchase_item_ref_id($itemRef);
        if (isset($usedOldItemIds[$oldItemId])) {
            json_error('Purchase validation failed.', 422, [
                'items' => 'An existing Purchase Item cannot be used twice. Please reload the Purchase.'
            ]);
        }
        $usedOldItemIds[$oldItemId] = true;
        $stmt->execute([
            ':id' => $oldItemId,
            ':purchase_id' => $purchaseId,
        ]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$old || (int)$old['product_id'] !== (int)$item['product_id']) {
            json_error('Purchase item changed unexpectedly. Reload the Purchase and try again.', 409);
        }

        /*
         * Quantity/rate/discount edits keep the same internal batch.
         * If expiry itself changes, use a new internal batch so historical
         * batch-expiry identity is never rewritten.
         */
        $oldExpiry = $old['expiry_date'] === null ? null : (string)$old['expiry_date'];
        $newExpiry = $item['expiry_date'] === null ? null : (string)$item['expiry_date'];
        if ($oldExpiry === $newExpiry && trim((string)$old['batch_no']) !== '') {
            $item['batch_no'] = trim((string)$old['batch_no']);
        }
    }
    unset($item);

    return $items;
}

function purchase_reverse_stock(PDO $pdo, int $branchId, int $purchaseId, string $transactionDate, array $oldItems, int $userId, string $referenceType, array $replacementItems = []): void
{
    $groups = [];
    $replacementQty = [];

    foreach ($replacementItems as $newItem) {
        $newBatch = trim((string)($newItem['batch_no'] ?? ''));
        $newKey = (int)$newItem['product_id'] . '|' . $newBatch . '|' . (string)($newItem['expiry_date'] ?? '');
        $newQty = round((float)$newItem['normalized_paid_qty'] + (float)$newItem['normalized_free_qty'], 3);
        if (!isset($replacementQty[$newKey])) {
            $replacementQty[$newKey] = 0.0;
        }
        $replacementQty[$newKey] = round($replacementQty[$newKey] + $newQty, 3);
    }

    foreach ($oldItems as $item) {
        $conversion = $item['secondary_unit_id'] === null ? 0.0 : (float)$item['secondary_conversion'];
        $paid = $item['secondary_unit_id'] === null
            ? (float)$item['primary_qty']
            : ((float)$item['primary_qty'] * $conversion) + (float)$item['secondary_qty'];
        $free = $item['secondary_unit_id'] === null
            ? (float)$item['free_primary_qty']
            : ((float)$item['free_primary_qty'] * $conversion) + (float)$item['free_secondary_qty'];
        $qty = round($paid + $free, 3);

        $batchNo = trim((string)($item['batch_no'] ?? ''));
        $key = (int)$item['product_id'] . '|' . $batchNo . '|' . (string)($item['expiry_date'] ?? '');
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'product_id' => (int)$item['product_id'],
                'batch_no' => $batchNo,
                'expiry_date' => $item['expiry_date'],
                'qty' => 0.0,
                'rate' => (float)$item['purchase_rate'],
            ];
        }
        $groups[$key]['qty'] = round($groups[$key]['qty'] + $qty, 3);
    }

    $checks = [];
    foreach ($groups as $group) {
        $batchId = null;
        $available = 0.0;

        if ($group['batch_no'] !== '') {
            $stmt = $pdo->prepare(
                'SELECT id,stock_qty FROM product_batches
                 WHERE branch_id=:branch_id AND product_id=:product_id AND batch_no=:batch_no
                   AND expiry_date <=> :expiry_date
                 LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([
                ':branch_id' => $branchId,
                ':product_id' => $group['product_id'],
                ':batch_no' => $group['batch_no'],
                ':expiry_date' => $group['expiry_date'],
            ]);
            $batch = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$batch) {
                json_error('Purchase cannot be changed because its Batch stock record is missing.', 409);
            }
            $batchId = (int)$batch['id'];
            $available = round((float)$batch['stock_qty'], 3);
        } else {
            $stmt = $pdo->prepare(
                'SELECT id,qty_in,qty_out FROM stock_transactions
                 WHERE branch_id=:branch_id AND product_id=:product_id AND batch_id IS NULL
                 FOR UPDATE'
            );
            $stmt->execute([
                ':branch_id' => $branchId,
                ':product_id' => $group['product_id'],
            ]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $movement) {
                $available += (float)$movement['qty_in'] - (float)$movement['qty_out'];
            }
            $available = round($available, 3);
        }

        $groupKey = $group['product_id'] . '|' . $group['batch_no'] . '|' . (string)($group['expiry_date'] ?? '');
        $replacement = isset($replacementQty[$groupKey]) ? (float)$replacementQty[$groupKey] : 0.0;
        $finalAvailable = round($available - (float)$group['qty'] + $replacement, 3);
        if ($finalAvailable < 0) {
            json_error(
                'Purchase cannot be edited/cancelled because part of this stock has already been used.',
                409,
                ['stock' => 'This change would make stock negative by ' . number_format(abs($finalAvailable), 3) . '.']
            );
        }

        $group['batch_id'] = $batchId;
        $checks[] = $group;
    }

    $batchUpdate = $pdo->prepare(
        'UPDATE product_batches
         SET stock_qty=stock_qty-:qty,updated_by=:updated_by,updated_at=NOW()
         WHERE id=:id AND stock_qty>=:qty_required'
    );
    $stockStmt = $pdo->prepare(
        'INSERT INTO stock_transactions
         (branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at)
         VALUES (:branch_id,:product_id,:batch_id,5,:reference_type,:reference_id,:transaction_date,0,:qty_out,:rate,:created_by,NOW())'
    );

    foreach ($checks as $group) {
        if ($group['batch_id'] !== null) {
            $batchUpdate->execute([
                ':qty' => $group['qty'],
                ':updated_by' => $userId,
                ':id' => $group['batch_id'],
                ':qty_required' => $group['qty'],
            ]);
            if ($batchUpdate->rowCount() !== 1) {
                json_error('Purchase stock changed during editing or cancellation. Reload and try again.', 409);
            }
        }
        $stockStmt->execute([
            ':branch_id' => $branchId,
            ':product_id' => $group['product_id'],
            ':batch_id' => $group['batch_id'],
            ':reference_type' => $referenceType,
            ':reference_id' => $purchaseId,
            ':transaction_date' => $transactionDate,
            ':qty_out' => $group['qty'],
            ':rate' => $group['rate'],
            ':created_by' => $userId,
        ]);
    }
}

function purchase_create_payment(PDO $pdo, int $branchId, int $supplierId, int $purchaseId, string $purchaseDate, string $purchaseNo, array $payments, int $userId): float
{
    if (count($payments) < 1) {
        return 0.0;
    }

    $paymentNo = purchase_supplier_payment_number(
        $pdo,
        $branchId,
        $purchaseId
    );
    $stmt = $pdo->prepare(
        'INSERT INTO supplier_payments
         (
            branch_id,
            supplier_id,
            payment_no,
            payment_date,
            payment_for,
            target_purchase_id,
            status,
            created_by,
            updated_by,
            created_at,
            updated_at
         )
         VALUES
         (
            :branch_id,
            :supplier_id,
            :payment_no,
            :payment_date,
            3,
            :target_purchase_id,
            1,
            :created_by,
            :updated_by,
            NOW(),
            NOW()
         )'
    );
    $stmt->execute([
        ':branch_id' => $branchId,
        ':supplier_id' => $supplierId,
        ':payment_no' => $paymentNo,
        ':payment_date' => $purchaseDate,
        ':target_purchase_id' => $purchaseId,
        ':created_by' => $userId,
        ':updated_by' => $userId,
    ]);
    $paymentId = (int)$pdo->lastInsertId();

    $splitStmt = $pdo->prepare(
        'INSERT INTO supplier_payment_splits
         (supplier_payment_id,payment_mode,account_id,amount,reference_no,cheque_no,cheque_date,created_at)
         VALUES (:supplier_payment_id,:payment_mode,:account_id,:amount,:reference_no,:cheque_no,:cheque_date,NOW())'
    );
    $accountStmt = $pdo->prepare(
        'INSERT INTO account_transactions
         (branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at)
         VALUES (:branch_id,:account_id,2,\'supplier_payment_split\',:reference_id,:transaction_date,:amount,:created_by,NOW())'
    );

    $paidTotal = 0.0;
    foreach ($payments as $payment) {
        $splitStmt->execute([
            ':supplier_payment_id' => $paymentId,
            ':payment_mode' => $payment['mode'],
            ':account_id' => $payment['account_id'],
            ':amount' => $payment['amount'],
            ':reference_no' => $payment['reference_no'],
            ':cheque_no' => $payment['cheque_no'],
            ':cheque_date' => $payment['cheque_date'],
        ]);
        $splitId = (int)$pdo->lastInsertId();

        $accountStmt->execute([
            ':branch_id' => $branchId,
            ':account_id' => $payment['account_id'],
            ':reference_id' => $splitId,
            ':transaction_date' => $purchaseDate,
            ':amount' => $payment['amount'],
            ':created_by' => $userId,
        ]);
        $paidTotal += $payment['amount'];
    }
    $paidTotal = round($paidTotal, 2);

    $allocationStmt = $pdo->prepare(
        'INSERT INTO supplier_payment_allocations
         (
            supplier_payment_id,
            allocation_type,
            purchase_id,
            amount,
            settlement_discount_amount,
            created_at
         )
         VALUES
         (
            :supplier_payment_id,
            2,
            :purchase_id,
            :amount,
            0,
            NOW()
         )'
    );
    $allocationStmt->execute([
        ':supplier_payment_id' => $paymentId,
        ':purchase_id' => $purchaseId,
        ':amount' => $paidTotal,
    ]);

    return $paidTotal;
}

function purchase_allocate_credit(PDO $pdo, int $branchId, int $supplierId, int $purchaseId, float $requested, int $userId): float
{
    $requested = round($requested, 2);
    if ($requested <= 0) {
        return 0.0;
    }

    /* Serialize credit use for this supplier. */
    $supplierStmt = $pdo->prepare(
        'SELECT id,opening_balance,opening_balance_type
         FROM suppliers
         WHERE id=:supplier_id AND branch_id=:branch_id
         LIMIT 1 FOR UPDATE'
    );
    $supplierStmt->execute([':supplier_id' => $supplierId, ':branch_id' => $branchId]);
    $supplier = $supplierStmt->fetch(PDO::FETCH_ASSOC);
    if (!$supplier) {
        json_error('Supplier not found while applying credit.', 409);
    }

    $insert = $pdo->prepare(
        'INSERT INTO supplier_credit_allocations
         (branch_id,supplier_id,credit_source_type,purchase_return_id,additional_credit_id,allocation_type,purchase_id,amount,created_by,created_at)
         VALUES (:branch_id,:supplier_id,:source_type,:purchase_return_id,:additional_credit_id,2,:purchase_id,:amount,:created_by,NOW())'
    );

    $remaining = $requested;
    $allocated = 0.0;

    /* Source 1: Opening Advance. */
    if ((int)$supplier['opening_balance_type'] === 2 && $remaining > 0) {
        $usedStmt = $pdo->prepare(
            'SELECT amount FROM supplier_credit_allocations
             WHERE branch_id=:branch_id AND supplier_id=:supplier_id AND credit_source_type=1 FOR UPDATE'
        );
        $usedStmt->execute([':branch_id' => $branchId, ':supplier_id' => $supplierId]);
        $used = array_sum($usedStmt->fetchAll(PDO::FETCH_COLUMN));
        $available = max(0.0, round((float)$supplier['opening_balance'] - $used, 2));
        $take = min($remaining, $available);
        if ($take > 0) {
            $insert->execute([
                ':branch_id' => $branchId,
                ':supplier_id' => $supplierId,
                ':source_type' => 1,
                ':purchase_return_id' => null,
                ':additional_credit_id' => null,
                ':purchase_id' => $purchaseId,
                ':amount' => $take,
                ':created_by' => $userId,
            ]);
            $remaining = round($remaining - $take, 2);
            $allocated = round($allocated + $take, 2);
        }
    }

    /* Source 3: Additional supplier credits, oldest first. Supplier row is locked above. */
    if ($remaining > 0.009) {
        $sources = $pdo->prepare('SELECT id,amount FROM supplier_additional_credits
            WHERE branch_id=? AND supplier_id=? AND status=1 ORDER BY credit_date,id FOR UPDATE');
        $sources->execute([$branchId,$supplierId]);
        $rows = $sources->fetchAll(PDO::FETCH_ASSOC);
        $usedAdditional = $pdo->prepare('SELECT amount FROM supplier_credit_allocations
            WHERE branch_id=? AND supplier_id=? AND credit_source_type=3 AND additional_credit_id=? FOR UPDATE');
        foreach ($rows as $row) {
            if ($remaining <= 0.009) break;
            $usedAdditional->execute([$branchId,$supplierId,(int)$row['id']]);
            $used = array_sum($usedAdditional->fetchAll(PDO::FETCH_COLUMN));
            $take = min($remaining, max(0.0, round((float)$row['amount']-$used,2)));
            if ($take <= 0.009) continue;
            $insert->execute([
                ':branch_id'=>$branchId, ':supplier_id'=>$supplierId, ':source_type'=>3,
                ':purchase_return_id'=>null, ':additional_credit_id'=>(int)$row['id'],
                ':purchase_id'=>$purchaseId, ':amount'=>$take, ':created_by'=>$userId,
            ]);
            $remaining = round($remaining-$take,2);
            $allocated = round($allocated+$take,2);
        }
    }

    /* Source 2: Oldest active Store Credit returns. */
    if ($remaining > 0) {
        $returnStmt = $pdo->prepare(
            'SELECT pr.id,pr.store_credit_amount
             FROM purchase_returns pr
             INNER JOIN purchases p ON p.id=pr.purchase_id
             WHERE pr.branch_id=:branch_id AND p.supplier_id=:supplier_id
               AND pr.status=1 AND pr.store_credit_amount>0
             ORDER BY pr.return_date,pr.id
             FOR UPDATE'
        );
        $returnStmt->execute([':branch_id' => $branchId, ':supplier_id' => $supplierId]);
        $returns = $returnStmt->fetchAll(PDO::FETCH_ASSOC);

        $usedReturnStmt = $pdo->prepare(
            'SELECT amount FROM supplier_credit_allocations
             WHERE credit_source_type=2 AND purchase_return_id=:return_id FOR UPDATE'
        );

        foreach ($returns as $returnRow) {
            if ($remaining <= 0) {
                break;
            }
            $usedReturnStmt->execute([':return_id' => (int)$returnRow['id']]);
            $used = array_sum($usedReturnStmt->fetchAll(PDO::FETCH_COLUMN));
            $available = max(0.0, round((float)$returnRow['store_credit_amount'] - $used, 2));
            if ($available > 0.009) {
                // Legacy returns created before original-purchase-first settlement
                // may still have credit while their original invoice is unpaid.
                // Block spending it twice until those historical records are reconciled.
                $dueStmt = $pdo->prepare('SELECT COALESCE(v.balance_amount,0)
                    FROM purchase_returns pr
                    INNER JOIN purchases p ON p.id=pr.purchase_id AND p.branch_id=pr.branch_id
                    LEFT JOIN vw_purchase_outstanding v ON v.purchase_id=p.id
                    WHERE pr.id=:r AND pr.branch_id=:b AND p.supplier_id=:s LIMIT 1');
                $dueStmt->execute([':r' => (int)$returnRow['id'], ':b' => $branchId, ':s' => $supplierId]);
                if ((float)$dueStmt->fetchColumn() > 0.009) {
                    json_error('An older Purchase Return has unapplied credit while its original Purchase is unpaid. Reconcile that return before using Supplier Credit.', 409);
                }
                // A legacy return may also have unallocated credit while older
                // purchases/opening payable remain unpaid. Never spend it twice.
                $returnMeta=$pdo->prepare('SELECT pr.return_date FROM purchase_returns pr WHERE pr.id=? AND pr.branch_id=?');
                $returnMeta->execute([(int)$returnRow['id'],$branchId]);
                $returnDate=(string)$returnMeta->fetchColumn();
                $oldDue=$pdo->prepare('SELECT COALESCE(SUM(v.balance_amount),0) FROM purchases p JOIN vw_purchase_outstanding v ON v.purchase_id=p.id WHERE p.branch_id=? AND p.supplier_id=? AND p.status=1 AND p.purchase_date<=? AND p.id<>?');
                $oldDue->execute([$branchId,$supplierId,$returnDate,$purchaseId]);
                if((float)$oldDue->fetchColumn()>0.009)
                    json_error('Older supplier invoices remain outstanding while Purchase Return credit is available. Reconcile old balances first.',409);
                if((int)$supplier['opening_balance_type']===1 && (float)$supplier['opening_balance']>0){
                    $openingPaid=$pdo->prepare('SELECT COALESCE(SUM(a.amount+COALESCE(a.settlement_discount_amount,0)),0) FROM supplier_payment_allocations a JOIN supplier_payments sp ON sp.id=a.supplier_payment_id AND sp.status=1 WHERE sp.branch_id=? AND sp.supplier_id=? AND a.allocation_type=1');
                    $openingPaid->execute([$branchId,$supplierId]);
                    $openingCredits=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_credit_allocations WHERE branch_id=? AND supplier_id=? AND allocation_type=1');
                    $openingCredits->execute([$branchId,$supplierId]);
                    if((float)$supplier['opening_balance']-(float)$openingPaid->fetchColumn()-(float)$openingCredits->fetchColumn()>0.009)
                        json_error('Supplier opening payable must be settled before using Purchase Return credit on a new purchase.',409);
                }
            }
            $take = min($remaining, $available);
            if ($take <= 0) {
                continue;
            }

            $insert->execute([
                ':branch_id' => $branchId,
                ':supplier_id' => $supplierId,
                ':source_type' => 2,
                ':purchase_return_id' => (int)$returnRow['id'],
                ':additional_credit_id' => null,
                ':purchase_id' => $purchaseId,
                ':amount' => $take,
                ':created_by' => $userId,
            ]);
            $remaining = round($remaining - $take, 2);
            $allocated = round($allocated + $take, 2);
        }
    }

    if ($remaining > 0.009) {
        json_error('Available Supplier Credit is lower than the amount entered.', 409, ['credit_amount' => 'Reduce the Store Credit amount.']);
    }

    return $allocated;
}

function purchase_settlement_totals(PDO $pdo, int $purchaseId): array
{
    $stmt = $pdo->prepare(
        'SELECT
            COALESCE((
                SELECT SUM(spa.amount)
                FROM supplier_payment_allocations spa
                INNER JOIN supplier_payments sp ON sp.id=spa.supplier_payment_id AND sp.status=1
                WHERE spa.allocation_type=2 AND spa.purchase_id=:purchase_id1
            ),0) AS paid_total,
            COALESCE((
                SELECT SUM(COALESCE(spa.settlement_discount_amount,0))
                FROM supplier_payment_allocations spa
                INNER JOIN supplier_payments sp ON sp.id=spa.supplier_payment_id AND sp.status=1
                WHERE spa.allocation_type=2 AND spa.purchase_id=:purchase_id2
            ),0) AS settlement_discount_total,
            COALESCE((
                SELECT SUM(sca.amount)
                FROM supplier_credit_allocations sca
                WHERE sca.allocation_type=2 AND sca.purchase_id=:purchase_id3
            ),0) AS credit_total'
    );
    $stmt->execute([
        ':purchase_id1'=>$purchaseId,
        ':purchase_id2'=>$purchaseId,
        ':purchase_id3'=>$purchaseId,
    ]);
    $row=$stmt->fetch(PDO::FETCH_ASSOC)?:[];
    return [
        'paid_total'=>round((float)($row['paid_total']??0),2),
        'settlement_discount_total'=>round((float)($row['settlement_discount_total']??0),2),
        'credit_total'=>round((float)($row['credit_total']??0),2),
    ];
}



function purchase_record(int $branchId, int $purchaseId): array
{
    $stmt = db()->prepare(
        'SELECT p.*,s.supplier_code,s.supplier_name,
                COALESCE(v.paid_amount,0) AS paid_total,
                COALESCE(v.settlement_discount,0) AS settlement_discount_total,
                COALESCE(v.credit_used,0) AS credit_used,
                COALESCE(v.balance_amount,0) AS balance_total,
                COALESCE(v.payment_status,\'UNPAID\') AS payment_status
         FROM purchases p
         INNER JOIN suppliers s ON s.id=p.supplier_id AND s.branch_id=p.branch_id
         LEFT JOIN vw_purchase_outstanding v ON v.purchase_id=p.id
         WHERE p.id=:id AND p.branch_id=:branch_id
         LIMIT 1'
    );
    $stmt->execute([':id' => $purchaseId, ':branch_id' => $branchId]);
    $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$purchase) {
        json_error('Purchase not found.', 404);
    }

    $itemStmt = db()->prepare(
        'SELECT pi.*,pr.product_code,pr.product_name,pr.track_batch,pr.track_expiry,pr.mrp_unit_id AS master_mrp_unit_id,
                pu.unit_name AS primary_unit_name,pu.unit_symbol AS primary_unit_symbol,
                su.unit_name AS secondary_unit_name,su.unit_symbol AS secondary_unit_symbol,
                h.hsn_code,h.description AS hsn_description
         FROM purchase_items pi
         INNER JOIN products pr ON pr.id=pi.product_id
         INNER JOIN units pu ON pu.id=pi.primary_unit_id
         LEFT JOIN units su ON su.id=pi.secondary_unit_id
         LEFT JOIN hsn_master h ON h.id=pi.hsn_id AND h.branch_id=:branch_id
         WHERE pi.purchase_id=:purchase_id
         ORDER BY pi.id'
    );
    $itemStmt->execute([':purchase_id' => $purchaseId, ':branch_id' => $branchId]);
    $items = [];
    foreach ($itemStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $item['item_ref'] = encryptReference('purchase_item', (int)$item['id']);
        $item['product_ref'] = encryptReference('product', (int)$item['product_id']);
        $item['hsn_ref'] = $item['hsn_id'] === null ? '' : encryptReference('hsn', (int)$item['hsn_id']);
        $item['purchase_tax_type'] = (int)($item['purchase_tax_type'] ?? 2);
        $item['mrp_unit_legacy'] = $item['mrp_unit_id'] === null;
        $unit = (int)($item['mrp_unit_id'] ?? $item['master_mrp_unit_id'] ?? $item['primary_unit_id']);
        $item['mrp_unit_id'] = $unit;
        $item['mrp_unit_label'] = $unit === (int)$item['secondary_unit_id'] ? ($item['secondary_unit_symbol'] ?: $item['secondary_unit_name']) : ($item['primary_unit_symbol'] ?: $item['primary_unit_name']);
        unset($item['master_mrp_unit_id']);
        $item['effective_cost_per_stock_unit'] = purchase_effective_unit_cost($item);
        $bp=db()->prepare('SELECT bp.seller_type_id AS sales_type_id,bp.sale_price AS rate,st.seller_type_name AS name FROM product_batches b JOIN product_batch_sales_prices bp ON bp.branch_id=b.branch_id AND bp.product_id=b.product_id AND bp.batch_id=b.id JOIN sales_types st ON st.id=bp.seller_type_id AND st.branch_id=bp.branch_id WHERE b.branch_id=? AND b.product_id=? AND b.batch_no=? AND b.expiry_date <=> ? ORDER BY st.sort_order,st.id');
        $bp->execute([$branchId,$item['product_id'],$item['batch_no'],$item['expiry_date']]);$item['batch_selling_rates']=$bp->fetchAll(PDO::FETCH_ASSOC);

        unset($item['id'], $item['product_id'], $item['hsn_id']);
        $items[] = $item;
    }
    $purchase['items'] = $items;

    $paymentStmt = db()->prepare(
        'SELECT spa.amount AS allocated_amount,
                COALESCE(spa.settlement_discount_amount,0) AS settlement_discount_amount,
                sp.payment_no,sp.payment_date,sp.id AS supplier_payment_id,
                COALESCE(SUM(sps.amount),0) AS payment_total,
                GROUP_CONCAT(
                    CONCAT(
                        CASE sps.payment_mode WHEN 1 THEN \'Cash\' WHEN 2 THEN \'UPI\' WHEN 3 THEN \'Bank\' WHEN 4 THEN \'Cheque\' ELSE \'Payment\' END,
                        \' - \',a.account_name,\' - ₹\',FORMAT(sps.amount,2)
                    ) ORDER BY sps.id SEPARATOR \' + \'
                ) AS modes
         FROM supplier_payment_allocations spa
         INNER JOIN supplier_payments sp ON sp.id=spa.supplier_payment_id AND sp.status=1
         LEFT JOIN supplier_payment_splits sps ON sps.supplier_payment_id=sp.id
         LEFT JOIN accounts a ON a.id=sps.account_id
         WHERE spa.allocation_type=2 AND spa.purchase_id=:purchase_id
         GROUP BY spa.id,spa.amount,spa.settlement_discount_amount,sp.payment_no,sp.payment_date,sp.id
         ORDER BY sp.payment_date,sp.id'
    );
    $paymentStmt->execute([':purchase_id' => $purchaseId]);
    $purchase['payments'] = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);

    $creditStmt = db()->prepare(
        'SELECT sca.amount,sca.credit_source_type,pr.return_no,ac.id AS additional_credit_id,ac.remarks AS credit_remarks
         FROM supplier_credit_allocations sca
         LEFT JOIN purchase_returns pr ON pr.id=sca.purchase_return_id
         LEFT JOIN supplier_additional_credits ac ON ac.id=sca.additional_credit_id AND ac.branch_id=sca.branch_id AND ac.supplier_id=sca.supplier_id
         WHERE sca.allocation_type=2 AND sca.purchase_id=:purchase_id
         ORDER BY sca.id'
    );
    $creditStmt->execute([':purchase_id' => $purchaseId]);
    $purchase['credits'] = $creditStmt->fetchAll(PDO::FETCH_ASSOC);

    $purchase['supplier_ref'] = encryptReference('supplier', (int)$purchase['supplier_id']);
    $purchase['ref'] = encryptReference('purchase', (int)$purchase['id']);
    unset($purchase['id']);
    foreach (['subtotal','discount_total','overall_discount_amount','gst_total','round_off','grand_total','paid_total','settlement_discount_total','credit_used','balance_total'] as $key) {
        $purchase[$key] = round((float)$purchase[$key], 2);
    }
    $purchase['overall_discount_type'] = (int)($purchase['overall_discount_type'] ?? 1);
    $purchase['overall_discount_value'] = round((float)($purchase['overall_discount_value'] ?? 0), 4);
    $purchase['status'] = (int)$purchase['status'];
    return $purchase;
}

function purchase_has_any_return(PDO $pdo, int $purchaseId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM purchase_returns WHERE purchase_id=:purchase_id LIMIT 1');
    $stmt->execute([':purchase_id' => $purchaseId]);
    return (bool)$stmt->fetchColumn();
}

function purchase_has_active_return(PDO $pdo, int $purchaseId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM purchase_returns WHERE purchase_id=:purchase_id AND status=1 LIMIT 1');
    $stmt->execute([':purchase_id' => $purchaseId]);
    return (bool)$stmt->fetchColumn();
}

function purchase_has_active_payment(PDO $pdo, int $purchaseId): bool
{
    $stmt = $pdo->prepare(
        'SELECT spa.id
         FROM supplier_payment_allocations spa
         INNER JOIN supplier_payments sp ON sp.id=spa.supplier_payment_id AND sp.status=1
         WHERE spa.allocation_type=2 AND spa.purchase_id=:purchase_id
         LIMIT 1'
    );
    $stmt->execute([':purchase_id' => $purchaseId]);
    return (bool)$stmt->fetchColumn();
}

$method = request_method();

if ($method === 'GET' && isset($_GET['supplier_history'])) {
    $access = require_permission('purchase-list.php', ACTION_VIEW);
    $branch = purchase_context($access['user'])['branch_id'];
    $supplier = purchase_supplier_ref_id($_GET['supplier_ref'] ?? '');
    purchase_supplier($branch, $supplier);
    $product = purchase_product($branch, purchase_product_ref_id($_GET['product_ref'] ?? ''));
    $stmt = db()->prepare('SELECT pi.primary_unit_id,pi.secondary_unit_id,pi.secondary_conversion,
        pi.purchase_rate,pi.purchase_tax_type,pi.mrp,pi.mrp_unit_id,pi.hsn_id,p.purchase_date
        FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id
        WHERE p.branch_id=? AND p.supplier_id=? AND p.status=1 AND pi.product_id=?
        ORDER BY p.purchase_date DESC,p.id DESC,pi.id DESC LIMIT 1');
    $stmt->execute([$branch,$supplier,$product['id']]);
    $last=$stmt->fetch(PDO::FETCH_ASSOC);
    $compatible=$last && (int)$last['primary_unit_id']===(int)$product['primary_unit_id']
        && (int)$last['secondary_unit_id']===(int)$product['secondary_unit_id']
        && abs((float)$last['secondary_conversion']-(float)$product['secondary_conversion'])<.000001;
    // A rate in a different tax basis or HSN must not be silently reused.
    $rateCompatible=$compatible && (int)$last['purchase_tax_type']===(int)$product['purchase_tax_type']
        && (int)$last['hsn_id']===(int)$product['hsn_id'];
    json_success('Supplier purchase history.', ['history'=>$compatible?[
        'rate'=>$rateCompatible?(float)$last['purchase_rate']:null,
        'mrp'=>(float)$last['mrp'],'mrp_unit_id'=>$last['mrp_unit_id']===null?null:(int)$last['mrp_unit_id'],
        'purchase_date'=>$last['purchase_date']]:null]);
}

if ($method === 'GET' && isset($_GET['options'])) {
    $access = require_permission('purchase-list.php', ACTION_VIEW);
    $context = purchase_context($access['user']);
    $options = purchase_options($context['branch_id'], $context);
    $options['allowed_actions'] = $access['actions'];
    $options['can_edit_selling_rates'] = purchase_can_edit_selling_rates($access['user']);
    $productMenuStmt = db()->prepare("SELECT * FROM menus WHERE menu_path='product-form.php' AND status=1 LIMIT 1");
    $productMenuStmt->execute();
    $productMenu = $productMenuStmt->fetch(PDO::FETCH_ASSOC);
    $productActions = $productMenu ? effective_actions_for_menu($access['user'], $productMenu) : [];
    $options['can_create_products'] = in_array(ACTION_VIEW, $productActions, true) && in_array(ACTION_CREATE, $productActions, true);
    json_success('Purchase options loaded.', $options);
}

if ($method === 'GET' && isset($_GET['ref'])) {
    $access = require_permission('purchase-list.php', ACTION_VIEW);
    $context = purchase_context($access['user']);
    $purchaseId = purchase_ref_id($_GET['ref']);
    json_success('Purchase loaded.', [
        'purchase' => purchase_record($context['branch_id'], $purchaseId),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['datatable'])) {
    $access = require_permission('purchase-list.php', ACTION_VIEW);
    $context = purchase_context($access['user']);
    $branchId = $context['branch_id'];

    $draw = max(0, (int)($_GET['draw'] ?? 0));
    $start = max(0, (int)($_GET['start'] ?? 0));
    $lengthRaw = (int)($_GET['length'] ?? 10);
    $length = $lengthRaw < 0 ? 100000 : max(1, min(100000, $lengthRaw));
    $search = trim((string)($_GET['search']['value'] ?? ''));
    $from = trim((string)($_GET['from'] ?? ''));
    $to = trim((string)($_GET['to'] ?? ''));

    $where = ['p.branch_id=:branch_id'];
    $params = [':branch_id' => $branchId];
    if ($search !== '') {
        $where[] = '(p.purchase_no LIKE :s1 OR p.supplier_invoice_no LIKE :s2 OR s.supplier_name LIKE :s3 OR s.supplier_code LIKE :s4)';
        $sv = '%' . $search . '%';
        $params[':s1'] = $sv;
        $params[':s2'] = $sv;
        $params[':s3'] = $sv;
        $params[':s4'] = $sv;
    }
    if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = 'p.purchase_date>=:from';
        $params[':from'] = $from;
    }
    if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = 'p.purchase_date<=:to';
        $params[':to'] = $to;
    }
    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $stmt = db()->prepare('SELECT COUNT(*) FROM purchases p WHERE p.branch_id=:branch_id');
    $stmt->execute([':branch_id' => $branchId]);
    $total = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM purchases p INNER JOIN suppliers s ON s.id=p.supplier_id' . $whereSql);
    $stmt->execute($params);
    $filtered = (int)$stmt->fetchColumn();

    $stmt = db()->prepare(
        'SELECT
            SUM(CASE WHEN p.status=1 THEN 1 ELSE 0 END) AS total_purchases,
            COALESCE(SUM(CASE WHEN p.status=1 THEN p.grand_total ELSE 0 END),0) AS purchase_amount,
            COALESCE(SUM(CASE WHEN p.status=1 THEN v.paid_amount ELSE 0 END),0) AS paid_amount,
            COALESCE(SUM(CASE WHEN p.status=1 THEN v.settlement_discount ELSE 0 END),0) AS settlement_discount,
            COALESCE(SUM(CASE WHEN p.status=1 THEN v.credit_used ELSE 0 END),0) AS credit_used,
            COALESCE(SUM(CASE WHEN p.status=1 THEN v.balance_amount ELSE 0 END),0) AS balance_amount
         FROM purchases p
         INNER JOIN suppliers s ON s.id=p.supplier_id
         LEFT JOIN vw_purchase_outstanding v ON v.purchase_id=p.id' . $whereSql
    );
    $stmt->execute($params);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $sql = 'SELECT p.id,p.purchase_no,p.purchase_date,p.supplier_invoice_no,p.invoice_date,p.grand_total,p.status,
                   s.supplier_name,
                   COALESCE(v.paid_amount,0) AS paid_total,
                   COALESCE(v.settlement_discount,0) AS settlement_discount_total,
                   COALESCE(v.credit_used,0) AS credit_used,
                   COALESCE(v.balance_amount,0) AS balance_total,
                   COALESCE(v.payment_status,\'UNPAID\') AS payment_status
            FROM purchases p
            INNER JOIN suppliers s ON s.id=p.supplier_id
            LEFT JOIN vw_purchase_outstanding v ON v.purchase_id=p.id' . $whereSql . '
            ORDER BY p.id DESC LIMIT :start,:length';
    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row['ref'] = encryptReference('purchase', (int)$row['id']);
        unset($row['id']);
        foreach (['grand_total','paid_total','settlement_discount_total','credit_used','balance_total'] as $key) {
            $row[$key] = round((float)$row[$key], 2);
        }
        $row['status'] = (int)$row['status'];
        $rows[] = $row;
    }

    json_success('Purchases loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $rows,
        ],
        'summary' => [
            'total_purchases' => (int)($summary['total_purchases'] ?? 0),
            'purchase_amount' => (float)($summary['purchase_amount'] ?? 0),
            'paid_amount' => (float)($summary['paid_amount'] ?? 0),
            'settlement_discount' => (float)($summary['settlement_discount'] ?? 0),
            'credit_used' => (float)($summary['credit_used'] ?? 0),
            'balance_amount' => (float)($summary['balance_amount'] ?? 0),
        ],
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'POST') {
    $access = require_permission('purchase-list.php', ACTION_CREATE);
    $context = purchase_context($access['user']);
    $branchId = $context['branch_id'];
    $userId = (int)$access['user']['id'];
    $data = request_data();

    $purchaseDate = purchase_date_value($data['purchase_date'] ?? '', 'purchase_date', 'Purchase Date');
    $invoiceDate = purchase_date_value($data['invoice_date'] ?? '', 'invoice_date', 'Invoice Date');
    $context['purchase_date'] = $purchaseDate;

    $supplierId = purchase_supplier_ref_id($data['supplier_ref'] ?? '');
    $supplier = purchase_supplier($branchId, $supplierId, true);

    $invoiceNo = preg_replace('/\s+/', ' ', trim((string)($data['supplier_invoice_no'] ?? '')));
    if ($invoiceNo === '' || mb_strlen($invoiceNo) > 100) {
        json_error('Purchase validation failed.', 422, ['supplier_invoice_no' => 'Supplier Invoice No. is required.']);
    }

    $roundOff = 0.0;
    if (($data['round_off'] ?? '') !== '') {
        if (!is_numeric($data['round_off'])) {
            json_error('Purchase validation failed.', 422, ['round_off' => 'Round Off must be numeric.']);
        }
        $roundOff = round((float)$data['round_off'], 2);
        if (abs($roundOff) > 10) {
            json_error('Purchase validation failed.', 422, ['round_off' => 'Round Off must be between -10 and 10.']);
        }
    }

    $overallDiscountType = (int)($data['overall_discount_type'] ?? 1);
    if (!in_array($overallDiscountType, [1, 2], true)) {
        $overallDiscountType = 1;
    }
    $overallDiscountValue = purchase_nonnegative($data['overall_discount_value'] ?? 0, 'Overall Discount', 4);
    if ($overallDiscountType === 1 && $overallDiscountValue > 100) {
        json_error('Purchase validation failed.', 422, ['overall_discount_value' => 'Overall Discount % cannot exceed 100.']);
    }
    $rawItems = $data['items'] ?? [];
    if (!is_array($rawItems)) {
        $rawItems = [];
    }
    $calculation = purchase_calculate_items($context, $supplier, $rawItems, $overallDiscountType, $overallDiscountValue, $roundOff);

    $rawPayments = $data['payments'] ?? [];
    if (!is_array($rawPayments)) {
        $rawPayments = [];
    }
    $paymentData = purchase_clean_payments($branchId, $rawPayments);

    $creditAmount = purchase_nonnegative($data['credit_amount'] ?? 0, 'Store Credit', 2);
    if ($paymentData['total'] + $creditAmount > $calculation['grand_total'] + 0.01) {
        json_error('Purchase validation failed.', 422, ['payments' => 'Payment + Store Credit cannot exceed Grand Total.']);
    }

    $pdo = db();
    try {
        purchase_require_transactional_batch_schema($pdo);
        $pdo->beginTransaction();
        $branchLock=$pdo->prepare('SELECT id FROM branches WHERE id=? AND status=1 FOR UPDATE');$branchLock->execute([$branchId]);if(!$branchLock->fetchColumn())json_error('Branch unavailable.',409);

        $dupStmt = $pdo->prepare(
            'SELECT id FROM purchases
             WHERE branch_id=:branch_id AND supplier_id=:supplier_id AND supplier_invoice_no=:invoice_no
             LIMIT 1 FOR UPDATE'
        );
        $dupStmt->execute([
            ':branch_id' => $branchId,
            ':supplier_id' => $supplierId,
            ':invoice_no' => $invoiceNo,
        ]);
        if ($dupStmt->fetchColumn()) {
            json_error('This Supplier Invoice is already entered.', 409, [
                'supplier_invoice_no' => 'Duplicate Supplier Invoice No. for this Supplier.'
            ]);
        }

        if(!empty($data['selling_rate_changes']))json_error('Refresh Purchase Entry: batch pricing has replaced global price updates.',409);
        $calculation['items'] = purchase_prepare_batch_prices($pdo,$branchId,$access['user'],$calculation['items'],$rawItems);
        $purchaseNo = purchase_number($branchId);
        $stmt = $pdo->prepare(
            'INSERT INTO purchases
             (branch_id,purchase_no,purchase_date,supplier_id,supplier_invoice_no,invoice_date,
              subtotal,discount_total,overall_discount_type,overall_discount_value,overall_discount_amount,
              gst_total,round_off,grand_total,status,created_by,updated_by,created_at,updated_at)
             VALUES
             (:branch_id,:purchase_no,:purchase_date,:supplier_id,:supplier_invoice_no,:invoice_date,
              :subtotal,:discount_total,:overall_discount_type,:overall_discount_value,:overall_discount_amount,
              :gst_total,:round_off,:grand_total,1,:created_by,:updated_by,NOW(),NOW())'
        );
        $stmt->execute([
            ':branch_id' => $branchId,
            ':purchase_no' => $purchaseNo,
            ':purchase_date' => $purchaseDate,
            ':supplier_id' => $supplierId,
            ':supplier_invoice_no' => $invoiceNo,
            ':invoice_date' => $invoiceDate,
            ':subtotal' => $calculation['subtotal'],
            ':discount_total' => $calculation['discount_total'],
            ':overall_discount_type' => $calculation['overall_discount_type'],
            ':overall_discount_value' => $calculation['overall_discount_value'],
            ':overall_discount_amount' => $calculation['overall_discount_amount'],
            ':gst_total' => $calculation['gst_total'],
            ':round_off' => $calculation['round_off'],
            ':grand_total' => $calculation['grand_total'],
            ':created_by' => $userId,
            ':updated_by' => $userId,
        ]);
        $purchaseId = (int)$pdo->lastInsertId();

        $allocatedCredit = purchase_allocate_credit(
            $pdo,
            $branchId,
            $supplierId,
            $purchaseId,
            $creditAmount,
            $userId
        );


        purchase_insert_items_and_stock(
            $pdo,
            $branchId,
            $purchaseId,
            $purchaseDate,
            $calculation['items'],
            $userId
        );
        $priceSync = purchase_sync_latest_product_costs($pdo, $branchId,
            array_column($calculation['items'], 'product_id'));
        $priceSync['batch_prices_saved'] = array_sum(array_map(static fn($i)=>count($i['batch_prices']??[]),$calculation['items']));

        $paidTotal = purchase_create_payment(
            $pdo,
            $branchId,
            $supplierId,
            $purchaseId,
            $purchaseDate,
            $purchaseNo,
            $paymentData['rows'],
            $userId
        );

        if ($paidTotal + $allocatedCredit > $calculation['grand_total'] + 0.01) {
            json_error('Purchase settlement exceeds Grand Total.', 409);
        }

        $pdo->commit();

        audit_log($userId, ACTION_CREATE, [
            'company_id' => $context['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int)$access['menu']['id'],
            'record_id' => $purchaseId,
            'new_data' => [
                'purchase_no' => $purchaseNo,
                'grand_total' => $calculation['grand_total'],
                'paid_total' => $paidTotal,
                'credit_used' => $allocatedCredit,
                'batch_prices_saved' => $priceSync['batch_prices_saved'],
            ],
        ]);

        json_success('Purchase saved successfully.', [
            'purchase' => purchase_record($branchId, $purchaseId),
            'pricing_sync' => $priceSync,
        ], 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string)$e->getCode() === '23000' && stripos($e->getMessage(), 'uq_purchase_supplier_invoice') !== false) {
            json_error('This Supplier Invoice is already entered.', 409, [
                'supplier_invoice_no' => 'Duplicate Supplier Invoice No. for this Supplier.'
            ]);
        }
        throw $e;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if ($method === 'PUT') {
    $access = require_permission('purchase-list.php', ACTION_UPDATE);
    $context = purchase_context($access['user']);
    $branchId = $context['branch_id'];
    $userId = (int)$access['user']['id'];
    $data = request_data();
    $purchaseId = purchase_ref_id($data['ref'] ?? '');

    $pdo = db();
    try {
        purchase_require_transactional_batch_schema($pdo);
        $pdo->beginTransaction();
        $branchLock=$pdo->prepare('SELECT id FROM branches WHERE id=? AND status=1 FOR UPDATE');$branchLock->execute([$branchId]);if(!$branchLock->fetchColumn())json_error('Branch unavailable.',409);

        $stmt = $pdo->prepare(
            'SELECT * FROM purchases
             WHERE id=:id AND branch_id=:branch_id
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':id' => $purchaseId, ':branch_id' => $branchId]);
        $oldPurchase = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$oldPurchase) {
            json_error('Purchase not found.', 404);
        }
        if ((int)$oldPurchase['status'] !== 1) {
            json_error('Cancelled Purchase cannot be edited.', 409);
        }
        if (purchase_has_any_return($pdo, $purchaseId)) {
            json_error('Purchase cannot be edited because a Purchase Return exists. Cancel/remove the return first.', 409);
        }

        $supplierId = (int)$oldPurchase['supplier_id'];
        $supplier = purchase_supplier($branchId, $supplierId, false);
        $purchaseDate = purchase_date_value($data['purchase_date'] ?? '', 'purchase_date', 'Purchase Date');
        $invoiceDate = purchase_date_value($data['invoice_date'] ?? '', 'invoice_date', 'Invoice Date');
        $context['purchase_date'] = $purchaseDate;

        $invoiceNo = preg_replace('/\s+/', ' ', trim((string)($data['supplier_invoice_no'] ?? '')));
        if ($invoiceNo === '' || mb_strlen($invoiceNo) > 100) {
            json_error('Purchase validation failed.', 422, ['supplier_invoice_no' => 'Supplier Invoice No. is required.']);
        }

        $dupStmt = $pdo->prepare(
            'SELECT id FROM purchases
             WHERE branch_id=:branch_id AND supplier_id=:supplier_id AND supplier_invoice_no=:invoice_no AND id<>:id
             LIMIT 1 FOR UPDATE'
        );
        $dupStmt->execute([
            ':branch_id' => $branchId,
            ':supplier_id' => $supplierId,
            ':invoice_no' => $invoiceNo,
            ':id' => $purchaseId,
        ]);
        if ($dupStmt->fetchColumn()) {
            json_error('This Supplier Invoice is already entered.', 409, [
                'supplier_invoice_no' => 'Duplicate Supplier Invoice No. for this Supplier.'
            ]);
        }

        $roundOff = 0.0;
        if (($data['round_off'] ?? '') !== '') {
            if (!is_numeric($data['round_off'])) {
                json_error('Purchase validation failed.', 422, ['round_off' => 'Round Off must be numeric.']);
            }
            $roundOff = round((float)$data['round_off'], 2);
            if (abs($roundOff) > 10) {
                json_error('Purchase validation failed.', 422, ['round_off' => 'Round Off must be between -10 and 10.']);
            }
        }

        $overallDiscountType = (int)($data['overall_discount_type'] ?? 1);
        if (!in_array($overallDiscountType, [1, 2], true)) {
            $overallDiscountType = 1;
        }
        $overallDiscountValue = purchase_nonnegative($data['overall_discount_value'] ?? 0, 'Overall Discount', 4);
        if ($overallDiscountType === 1 && $overallDiscountValue > 100) {
            json_error('Purchase validation failed.', 422, ['overall_discount_value' => 'Overall Discount % cannot exceed 100.']);
        }
        $rawItems = $data['items'] ?? [];
        if (!is_array($rawItems)) {
            $rawItems = [];
        }
        $calculation = purchase_calculate_items(
            $context,
            $supplier,
            $rawItems,
            $overallDiscountType,
            $overallDiscountValue,
            $roundOff
        );

        if(!empty($data['selling_rate_changes']))json_error('Refresh Purchase Entry: batch pricing has replaced global price updates.',409);
        $calculation['items'] = purchase_prepare_batch_prices($pdo,$branchId,$access['user'],$calculation['items'],$rawItems,$purchaseId);

        $calculation['items'] = purchase_preserve_edit_batches(
            $pdo,
            $purchaseId,
            $calculation['items']
        );

        /*
         * Purchase Edit may create a NEW payment only when this Purchase
         * currently has no active settlement.
         */
        $rawPayments = $data['payments'] ?? [];

        if (!is_array($rawPayments)) {
            $rawPayments = [];
        }

        $paymentData = purchase_clean_payments(
            $branchId,
            $rawPayments
        );

        $creditAmount = purchase_nonnegative(
            $data['credit_amount'] ?? 0,
            'Store Credit',
            2
        );

        $newSettlementRequested = round(
            $paymentData['total'] + $creditAmount,
            2
        );

        $settlement = purchase_settlement_totals($pdo, $purchaseId);
        $settled = round(
            $settlement['paid_total']
            + $settlement['settlement_discount_total']
            + $settlement['credit_total'],
            2
        );

        if ($settled > 0.009 && $newSettlementRequested > 0.009) {
            json_error(
                'Purchase validation failed.',
                409,
                [
                    'payments' =>
                        'This Purchase already has an active settlement. '
                        . 'Edit/Delete the Supplier Payment first before adding another payment from Purchase Edit.'
                ]
            );
        }

        if (
            $settled <= 0.009
            && $newSettlementRequested > $calculation['grand_total'] + 0.01
        ) {
            json_error(
                'Purchase validation failed.',
                422,
                [
                    'payments' =>
                        'Payment + Store Credit cannot exceed the revised Grand Total ₹'
                        . number_format(
                            $calculation['grand_total'],
                            2,
                            '.',
                            ','
                        )
                        . '.'
                ]
            );
        }

        if ($settled > $calculation['grand_total'] + 0.01) {
            json_error(
                'Purchase cannot be saved because existing settlement is higher than the revised Grand Total.',
                409,
                [
                    'settlement' => 'Already settled ₹' . number_format($settled, 2)
                        . ' (Payment ₹' . number_format($settlement['paid_total'], 2)
                        . ' + Settlement Discount ₹' . number_format($settlement['settlement_discount_total'], 2)
                        . ' + Credit ₹' . number_format($settlement['credit_total'], 2)
                        . '). New Grand Total ₹' . number_format($calculation['grand_total'], 2) . '.'
                ]
            );
        }

        $newCreditUsed = 0.0;
        if ($settled <= 0.009 && $creditAmount > 0.009) {
            $newCreditUsed = purchase_allocate_credit($pdo,$branchId,$supplierId,$purchaseId,$creditAmount,$userId);
        }
        $oldItems = purchase_old_items($pdo, $purchaseId);
        /*
         * Database safety migration disallows transient negative batch stock.
         * In the same transaction, credit replacement stock FIRST, then reverse
         * old receipt movements and delete only the OLD purchase-item IDs.
         * A failed reverse rolls back both changes and leaves the journal intact.
         * This also handles edits when some of the original batch was sold.
         */
        purchase_insert_items_and_stock(
            $pdo,
            $branchId,
            $purchaseId,
            $purchaseDate,
            $calculation['items'],
            $userId
        );
        purchase_reverse_stock(
            $pdo,
            $branchId,
            $purchaseId,
            (string)$oldPurchase['purchase_date'],
            $oldItems,
            $userId,
            'purchase_edit_reverse'
        );
        $deleteOldItem = $pdo->prepare(
            'DELETE FROM purchase_items WHERE id=:id AND purchase_id=:purchase_id'
        );
        foreach ($oldItems as $oldItem) {
            $deleteOldItem->execute([
                ':id' => (int)$oldItem['id'],
                ':purchase_id' => $purchaseId,
            ]);
            if ($deleteOldItem->rowCount() !== 1) {
                json_error('Purchase changed during editing; reload and try again.', 409);
            }
        }

        $update = $pdo->prepare(
            'UPDATE purchases
             SET purchase_date=:purchase_date,supplier_invoice_no=:supplier_invoice_no,invoice_date=:invoice_date,
                 subtotal=:subtotal,discount_total=:discount_total,
                 overall_discount_type=:overall_discount_type,overall_discount_value=:overall_discount_value,
                 overall_discount_amount=:overall_discount_amount,gst_total=:gst_total,
                 round_off=:round_off,grand_total=:grand_total,updated_by=:updated_by,updated_at=NOW()
             WHERE id=:id AND branch_id=:branch_id'
        );
        $update->execute([
            ':purchase_date' => $purchaseDate,
            ':supplier_invoice_no' => $invoiceNo,
            ':invoice_date' => $invoiceDate,
            ':subtotal' => $calculation['subtotal'],
            ':discount_total' => $calculation['discount_total'],
            ':overall_discount_type' => $calculation['overall_discount_type'],
            ':overall_discount_value' => $calculation['overall_discount_value'],
            ':overall_discount_amount' => $calculation['overall_discount_amount'],
            ':gst_total' => $calculation['gst_total'],
            ':round_off' => $calculation['round_off'],
            ':grand_total' => $calculation['grand_total'],
            ':updated_by' => $userId,
            ':id' => $purchaseId,
            ':branch_id' => $branchId,
        ]);

        $affectedProducts = array_merge(array_column($oldItems, 'product_id'),
            array_column($calculation['items'], 'product_id'));
        $priceSync = purchase_sync_latest_product_costs($pdo, $branchId, $affectedProducts);
        $priceSync['batch_prices_saved'] = array_sum(array_map(static fn($i)=>count($i['batch_prices']??[]),$calculation['items']));

        $newPaidTotal = 0.0;
        if ($settled <= 0.009) {
            if ($paymentData['total'] > 0.009) {
                $newPaidTotal = purchase_create_payment(
                    $pdo,
                    $branchId,
                    $supplierId,
                    $purchaseId,
                    $purchaseDate,
                    (string)$oldPurchase['purchase_no'],
                    $paymentData['rows'],
                    $userId
                );
            }
        }

        $pdo->commit();

        audit_log($userId, ACTION_UPDATE, [
            'company_id' => $context['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int)$access['menu']['id'],
            'record_id' => $purchaseId,
            'old_data' => [
                'purchase_no' => $oldPurchase['purchase_no'],
                'grand_total' => (float)$oldPurchase['grand_total'],
            ],
            'new_data' => [
                'purchase_no' => $oldPurchase['purchase_no'],
                'grand_total' => $calculation['grand_total'],
                'existing_settlement' => $settled,
                'existing_payment' => $settlement['paid_total'],
                'existing_settlement_discount' => $settlement['settlement_discount_total'],
                'existing_credit' => $settlement['credit_total'],
                'new_payment_from_edit' => $newPaidTotal,
                'new_credit_from_edit' => $newCreditUsed,
                'batch_prices_saved' => $priceSync['batch_prices_saved'],
            ],
        ]);

        $message = 'Purchase updated successfully.';

        if ($newPaidTotal > 0.009 || $newCreditUsed > 0.009) {
            $message =
                'Purchase updated and new settlement posted successfully.';
        }

        json_success($message, [
            'purchase' => purchase_record(
                $branchId,
                $purchaseId
            ),
            'pricing_sync' => $priceSync,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if ($method === 'DELETE') {
    $access = require_permission('purchase-list.php', ACTION_DELETE);
    $context = purchase_context($access['user']);
    $branchId = $context['branch_id'];
    $userId = (int)$access['user']['id'];
    $data = request_data();
    $purchaseId = purchase_ref_id($data['ref'] ?? '');
    $pdo = db();

    try {
        purchase_require_transactional_batch_schema($pdo);
        $pdo->beginTransaction();
        $branchLock=$pdo->prepare('SELECT id FROM branches WHERE id=? AND status=1 FOR UPDATE');$branchLock->execute([$branchId]);if(!$branchLock->fetchColumn())json_error('Branch unavailable.',409);
        $stmt=$pdo->prepare('SELECT * FROM purchases WHERE id=:id AND branch_id=:branch_id LIMIT 1 FOR UPDATE');
        $stmt->execute([':id'=>$purchaseId,':branch_id'=>$branchId]);
        $purchase=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$purchase) json_error('Purchase not found.',404);
        if((int)$purchase['status']===0){
            $pdo->commit();
            json_success('Purchase is already deleted.',['purchase'=>purchase_record($branchId,$purchaseId)]);
        }
        if(purchase_has_active_return($pdo,$purchaseId)){
            json_error('Purchase cannot be deleted because an active Purchase Return exists. Delete/cancel the return first.',409);
        }
        if(purchase_has_active_payment($pdo,$purchaseId)){
            $settlement=purchase_settlement_totals($pdo,$purchaseId);
            json_error('Purchase cannot be deleted because an active Supplier Payment settlement is linked to it.',409,[
                'settlement'=>'Payment ₹'.number_format($settlement['paid_total'],2)
                    .' + Settlement Discount ₹'.number_format($settlement['settlement_discount_total'],2)
                    .'. Edit/Delete the Supplier Payment first.'
            ]);
        }

        $oldItems=purchase_old_items($pdo,$purchaseId);
        purchase_reverse_stock(
            $pdo,$branchId,$purchaseId,(string)$purchase['purchase_date'],$oldItems,$userId,'purchase_delete'
        );

        // Store Credit is non-cash, so release it back to its source.
        $pdo->prepare('DELETE FROM supplier_credit_allocations WHERE allocation_type=2 AND purchase_id=:purchase_id')
            ->execute([':purchase_id'=>$purchaseId]);

        $pdo->prepare('UPDATE purchases SET status=0,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND branch_id=:branch_id')
            ->execute([':updated_by'=>$userId,':id'=>$purchaseId,':branch_id'=>$branchId]);
        $priceSync = purchase_sync_latest_product_costs($pdo, $branchId,
            array_column($oldItems, 'product_id'));

        $pdo->commit();

        audit_log($userId,ACTION_DELETE,[
            'company_id'=>$context['company_id'],'branch_id'=>$branchId,
            'menu_id'=>(int)$access['menu']['id'],'record_id'=>$purchaseId,
            'old_data'=>['status'=>1,'purchase_no'=>$purchase['purchase_no'],'grand_total'=>(float)$purchase['grand_total']],
            'new_data'=>['status'=>0],
        ]);

        json_success('Purchase deleted. Items, batches, stock and outstanding were recalculated.',[
            'purchase'=>purchase_record($branchId,$purchaseId),
            'pricing_sync'=>$priceSync,
        ]);
    } catch(Throwable $e){
        if($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

if ($method === 'PATCH') {
    $access = require_permission('purchase-list.php', ACTION_CANCEL);
    $context = purchase_context($access['user']);
    $branchId = $context['branch_id'];
    $userId = (int)$access['user']['id'];
    $data = request_data();

    if (strtolower(trim((string)($data['action'] ?? ''))) !== 'cancel') {
        json_error('Unsupported Purchase action.', 422);
    }

    $purchaseId = purchase_ref_id($data['ref'] ?? '');
    $pdo = db();
    try {
        purchase_require_transactional_batch_schema($pdo);
        $pdo->beginTransaction();
        $branchLock=$pdo->prepare('SELECT id FROM branches WHERE id=? AND status=1 FOR UPDATE');$branchLock->execute([$branchId]);if(!$branchLock->fetchColumn())json_error('Branch unavailable.',409);

        $stmt = $pdo->prepare(
            'SELECT * FROM purchases
             WHERE id=:id AND branch_id=:branch_id
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':id' => $purchaseId, ':branch_id' => $branchId]);
        $purchase = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$purchase) {
            json_error('Purchase not found.', 404);
        }
        if ((int)$purchase['status'] === 0) {
            json_success('Purchase is already cancelled.', ['purchase' => purchase_record($branchId, $purchaseId)]);
        }

        if (purchase_has_active_return($pdo, $purchaseId)) {
            json_error('Purchase cannot be cancelled because an active Purchase Return exists. Cancel the return first.', 409);
        }
        if (purchase_has_active_payment($pdo, $purchaseId)) {
            json_error('Purchase cannot be cancelled because Supplier Payment is allocated to it. Reverse/reallocate the payment first.', 409);
        }

        $oldItems = purchase_old_items($pdo, $purchaseId);
        purchase_reverse_stock(
            $pdo,
            $branchId,
            $purchaseId,
            (string)$purchase['purchase_date'],
            $oldItems,
            $userId,
            'purchase_cancel'
        );

        /* Store Credit is not cash, so release it back to its source on cancel. */
        $deleteCredit = $pdo->prepare(
            'DELETE FROM supplier_credit_allocations
             WHERE allocation_type=2 AND purchase_id=:purchase_id'
        );
        $deleteCredit->execute([':purchase_id' => $purchaseId]);

        $update = $pdo->prepare(
            'UPDATE purchases
             SET status=0,updated_by=:updated_by,updated_at=NOW()
             WHERE id=:id AND branch_id=:branch_id'
        );
        $update->execute([
            ':updated_by' => $userId,
            ':id' => $purchaseId,
            ':branch_id' => $branchId,
        ]);
        $priceSync = purchase_sync_latest_product_costs($pdo, $branchId,
            array_column($oldItems, 'product_id'));

        $pdo->commit();

        audit_log($userId, ACTION_CANCEL, [
            'company_id' => $context['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int)$access['menu']['id'],
            'record_id' => $purchaseId,
            'old_data' => ['status' => 1],
            'new_data' => ['status' => 0, 'purchase_no' => $purchase['purchase_no']],
        ]);

        json_success('Purchase cancelled and stock reversed successfully.', [
            'purchase' => purchase_record($branchId, $purchaseId),
            'pricing_sync' => $priceSync,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

json_error('Unsupported request.', 405);
