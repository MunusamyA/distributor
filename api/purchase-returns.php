<?php

declare(strict_types=1);



require_once dirname(__DIR__) . '/include/bootstrap.php';



function pr_ctx(array $user): array

{

    if ((int)($user['role_type'] ?? 0) === 2) {

        json_error('Purchase Return is available only for tenant users.', 403);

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



function pr_ref($value, string $type, string $label): int

{

    try {

        return decryptReference(trim((string)$value), $type);

    } catch (Throwable $e) {

        json_error('Invalid ' . $label . ' reference.', 422);

    }

    return 0;

}



function pr_date($value, string $field, string $label): string

{

    $value = trim((string)$value);

    $d = DateTime::createFromFormat('Y-m-d', $value);

    if (!$d || $d->format('Y-m-d') !== $value) {

        json_error('Purchase Return validation failed.', 422, [$field => $label . ' is invalid.']);

    }

    return $value;

}



function pr_num($value, string $field, string $label, int $decimals = 2): float

{

    if ($value === '' || $value === null) {

        return 0.0;

    }

    if (!is_numeric($value)) {

        json_error('Purchase Return validation failed.', 422, [$field => $label . ' must be numeric.']);

    }

    $n = round((float)$value, $decimals);

    if ($n < 0) {

        json_error('Purchase Return validation failed.', 422, [$field => $label . ' must be zero or greater.']);

    }

    return $n;

}



function pr_next_no(int $branchId): string

{

    $stmt = db()->prepare(

        "SELECT return_no

         FROM purchase_returns

         WHERE branch_id=:branch_id AND return_no REGEXP '^PR[0-9]+$'

         ORDER BY CAST(SUBSTRING(return_no,3) AS UNSIGNED) DESC

         LIMIT 1"

    );

    $stmt->execute([':branch_id' => $branchId]);

    $last = (string)($stmt->fetchColumn() ?: '');

    $next = 1;

    if ($last !== '' && preg_match('/^PR([0-9]+)$/i', $last, $m)) {

        $next = ((int)$m[1]) + 1;

    }

    return 'PR' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);

}



function pr_supplier(int $branchId, int $supplierId): array

{

    $stmt = db()->prepare(

        'SELECT id,supplier_code,supplier_name,state_code,status

         FROM suppliers

         WHERE id=:id AND branch_id=:branch_id AND status=1

         LIMIT 1'

    );

    $stmt->execute([':id' => $supplierId, ':branch_id' => $branchId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {

        json_error('Purchase Return validation failed.', 422, ['supplier_ref' => 'Select an active Supplier.']);

    }

    return $row;

}



function pr_purchase(int $branchId, int $purchaseId): array

{

    $stmt = db()->prepare(

        'SELECT p.*,s.supplier_code,s.supplier_name,

                COALESCE(v.paid_amount,0) AS paid_total,

                COALESCE(v.settlement_discount,0) AS settlement_discount_total,

                COALESCE(v.credit_used,0) AS credit_used,

                COALESCE(v.balance_amount,p.grand_total) AS balance_total,

                COALESCE(v.payment_status,\'UNPAID\') AS payment_status

         FROM purchases p

         INNER JOIN suppliers s ON s.id=p.supplier_id AND s.branch_id=p.branch_id

         LEFT JOIN vw_purchase_outstanding v ON v.purchase_id=p.id

         WHERE p.id=:id AND p.branch_id=:branch_id AND p.status=1

         LIMIT 1'

    );

    $stmt->execute([':id' => $purchaseId, ':branch_id' => $branchId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {

        json_error('Purchase not found or is inactive.', 404);

    }

    return $row;

}



function pr_account(int $branchId, int $accountId, int $mode): array

{

    $stmt = db()->prepare(

        'SELECT id,account_code,account_name,account_type,bank_name,upi_id,is_default_cash,status

         FROM accounts

         WHERE id=:id AND branch_id=:branch_id AND status=1

         LIMIT 1'

    );

    $stmt->execute([':id' => $accountId, ':branch_id' => $branchId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);



    if (!$row) {

        json_error('Purchase Return validation failed.', 422, ['refunds' => 'Select an active refund Account.']);

    }



    $type = (int)$row['account_type'];

    if ($mode === 1 && $type !== 1) {

        json_error('Purchase Return validation failed.', 422, ['refunds' => 'Cash refund requires a Cash Account.']);

    }

    if (in_array($mode, [2,3,4], true) && $type !== 2) {

        json_error('Purchase Return validation failed.', 422, ['refunds' => 'UPI / Bank / Cheque refund requires a Bank Account.']);

    }

    return $row;

}



function pr_options(int $branchId): array

{

    $stmt = db()->prepare(

        'SELECT id,supplier_code,supplier_name

         FROM suppliers

         WHERE branch_id=:branch_id AND status=1

         ORDER BY supplier_name,supplier_code'

    );

    $stmt->execute([':branch_id' => $branchId]);



    $suppliers = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

        $suppliers[] = [

            'ref' => encryptReference('supplier', (int)$r['id']),

            'code' => (string)$r['supplier_code'],

            'name' => (string)$r['supplier_name'],

        ];

    }



    $stmt = db()->prepare(

        'SELECT id,account_code,account_name,account_type,bank_name,upi_id,is_default_cash

         FROM accounts

         WHERE branch_id=:branch_id AND status=1

         ORDER BY account_type,account_name'

    );

    $stmt->execute([':branch_id' => $branchId]);



    $accounts = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

        $accounts[] = [

            'ref' => encryptReference('account', (int)$r['id']),

            'code' => (string)$r['account_code'],

            'name' => (string)$r['account_name'],

            'type' => (int)$r['account_type'],

            'bank_name' => (string)($r['bank_name'] ?? ''),

            'upi_id' => (string)($r['upi_id'] ?? ''),

            'default_cash' => (int)$r['is_default_cash'],

        ];

    }



    return [

        'next_return_no' => pr_next_no($branchId),

        'suppliers' => $suppliers,

        'accounts' => $accounts,

    ];

}



function pr_supplier_purchases(int $branchId, int $supplierId): array

{

    $stmt = db()->prepare(

        'SELECT id,purchase_no,purchase_date,supplier_invoice_no,invoice_date,grand_total

         FROM purchases

         WHERE branch_id=:branch_id AND supplier_id=:supplier_id AND status=1

         ORDER BY purchase_date DESC,id DESC'

    );

    $stmt->execute([':branch_id' => $branchId, ':supplier_id' => $supplierId]);



    $rows = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

        $rows[] = [

            'ref' => encryptReference('purchase', (int)$r['id']),

            'purchase_no' => (string)$r['purchase_no'],

            'purchase_date' => (string)$r['purchase_date'],

            'supplier_invoice_no' => (string)($r['supplier_invoice_no'] ?? ''),

            'invoice_date' => (string)($r['invoice_date'] ?? ''),

            'grand_total' => round((float)$r['grand_total'], 2),

        ];

    }

    return $rows;

}



function pr_returned_map(PDO $pdo, int $purchaseId, int $excludeReturnId = 0): array
{
    $sql = 'SELECT pri.purchase_item_id,
                   SUM(CASE WHEN pi.secondary_unit_id IS NULL THEN pri.primary_qty
                            ELSE pri.primary_qty*pi.secondary_conversion+pri.secondary_qty END) AS returned_paid_base,
                   SUM(CASE WHEN pi.secondary_unit_id IS NULL THEN pri.free_primary_qty
                            ELSE pri.free_primary_qty*pi.secondary_conversion+pri.free_secondary_qty END) AS returned_free_base
            FROM purchase_return_items pri
            INNER JOIN purchase_returns pr ON pr.id=pri.purchase_return_id AND pr.status=1
            INNER JOIN purchase_items pi ON pi.id=pri.purchase_item_id
            WHERE pr.purchase_id=:purchase_id';
    $params = [':purchase_id' => $purchaseId];
    if ($excludeReturnId > 0) {
        $sql .= ' AND pr.id<>:exclude_return_id';
        $params[':exclude_return_id'] = $excludeReturnId;
    }
    $sql .= ' GROUP BY pri.purchase_item_id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(int)$row['purchase_item_id']] = [
            'paid' => round((float)$row['returned_paid_base'], 3),
            'free' => round((float)$row['returned_free_base'], 3),
        ];
    }
    return $map;
}

function pr_stock(PDO $pdo, int $branchId, array $item, bool $lock = false): array

{

    $batchNo = trim((string)($item['batch_no'] ?? ''));

    if ($batchNo !== '') {

        $sql =

            'SELECT id,stock_qty

             FROM product_batches

             WHERE branch_id=:branch_id AND product_id=:product_id

               AND batch_no=:batch_no AND expiry_date <=> :expiry_date

             LIMIT 1' . ($lock ? ' FOR UPDATE' : '');

        $stmt = $pdo->prepare($sql);

        $stmt->execute([

            ':branch_id' => $branchId,

            ':product_id' => (int)$item['product_id'],

            ':batch_no' => $batchNo,

            ':expiry_date' => $item['expiry_date'],

        ]);

        $r = $stmt->fetch(PDO::FETCH_ASSOC);

        return $r

            ? ['batch_id' => (int)$r['id'], 'stock_qty' => round((float)$r['stock_qty'], 3)]

            : ['batch_id' => null, 'stock_qty' => 0.0];

    }



    $sql =

        'SELECT id,qty_in,qty_out

         FROM stock_transactions

         WHERE branch_id=:branch_id AND product_id=:product_id AND batch_id IS NULL'

        . ($lock ? ' FOR UPDATE' : '');

    $stmt = $pdo->prepare($sql);

    $stmt->execute([

        ':branch_id' => $branchId,

        ':product_id' => (int)$item['product_id'],

    ]);



    $qty = 0.0;

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

        $qty += (float)$r['qty_in'] - (float)$r['qty_out'];

    }

    return ['batch_id' => null, 'stock_qty' => round($qty, 3)];

}



function pr_purchase_detail(int $branchId, int $purchaseId, int $returnId = 0): array

{

    $pdo = db();

    $purchase = pr_purchase($branchId, $purchaseId);

    $returned = pr_returned_map($pdo, $purchaseId, $returnId);



    $edit = [];

    if ($returnId > 0) {
        $link = $pdo->prepare('SELECT id FROM purchase_returns WHERE id=:id AND branch_id=:branch_id AND purchase_id=:purchase_id AND status=1 LIMIT 1');
        $link->execute([':id' => $returnId, ':branch_id' => $branchId, ':purchase_id' => $purchaseId]);
        if (!$link->fetchColumn()) {
            json_error('Return reference does not belong to the selected Purchase.', 422);
        }

        $stmt = $pdo->prepare(

            'SELECT purchase_item_id,primary_qty,secondary_qty,free_primary_qty,free_secondary_qty,return_reason

             FROM purchase_return_items

             WHERE purchase_return_id=:return_id'

        );

        $stmt->execute([':return_id' => $returnId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

            $edit[(int)$r['purchase_item_id']] = [

                'primary_qty' => round((float)$r['primary_qty'], 3),

                'secondary_qty' => round((float)$r['secondary_qty'], 3),
                'free_primary_qty' => round((float)$r['free_primary_qty'], 3),
                'free_secondary_qty' => round((float)$r['free_secondary_qty'], 3),

                'reason' => (string)$r['return_reason'],

            ];

        }

    }



    $stmt = $pdo->prepare(

        'SELECT pi.*,p.product_code,p.product_name,p.track_batch,

                pu.unit_name AS primary_unit_name,pu.unit_symbol AS primary_unit_symbol,

                su.unit_name AS secondary_unit_name,su.unit_symbol AS secondary_unit_symbol

         FROM purchase_items pi

         INNER JOIN products p ON p.id=pi.product_id

         INNER JOIN units pu ON pu.id=pi.primary_unit_id

         LEFT JOIN units su ON su.id=pi.secondary_unit_id

         WHERE pi.purchase_id=:purchase_id

         ORDER BY pi.id'

    );

    $stmt->execute([':purchase_id' => $purchaseId]);



    $items = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

        $conv = $r['secondary_unit_id'] === null ? 1.0 : max(0.001, (float)$r['secondary_conversion']);

        $sourcePaidBase = $r['secondary_unit_id'] === null
            ? (float)$r['primary_qty']
            : ((float)$r['primary_qty']*$conv)+(float)$r['secondary_qty'];
        $sourceFreeBase = $r['secondary_unit_id'] === null
            ? (float)$r['free_primary_qty']
            : ((float)$r['free_primary_qty']*$conv)+(float)$r['free_secondary_qty'];
        $already = $returned[(int)$r['id']] ?? ['paid' => 0.0, 'free' => 0.0];
        $remainingPaid = max(0.0, round($sourcePaidBase-(float)$already['paid'], 3));
        $remainingFree = max(0.0, round($sourceFreeBase-(float)$already['free'], 3));
        $stock = pr_stock($pdo, $branchId, $r, false);
        $saved = $edit[(int)$r['id']] ?? null;
        $savedPaid = $saved ? ($r['secondary_unit_id'] === null
            ? (float)$saved['primary_qty']
            : ((float)$saved['primary_qty']*$conv)+(float)$saved['secondary_qty']) : 0.0;
        $savedFree = $saved ? ($r['secondary_unit_id'] === null
            ? (float)$saved['free_primary_qty']
            : ((float)$saved['free_primary_qty']*$conv)+(float)$saved['free_secondary_qty']) : 0.0;
        $availableStock = max(0.0, round((float)$stock['stock_qty']+$savedPaid+$savedFree, 3));
        $returnablePaid = max(0.0, min($remainingPaid, $availableStock));
        $returnableFree = max(0.0, min($remainingFree, $availableStock));
        if ($availableStock <= 0.0005 && !$saved) {
            continue;
        }
        if ($returnablePaid <= 0.0005 && $returnableFree <= 0.0005 && !$saved) {
            continue;
        }
        $moneyQty = $r['secondary_unit_id'] === null ? (float)$r['primary_qty'] : ($sourcePaidBase/$conv);
        $gross = round($moneyQty*(float)$r['purchase_rate'], 2);

        $items[] = [

            'item_ref' => encryptReference('purchase_item', (int)$r['id']),

            'product_code' => (string)$r['product_code'],

            'product_name' => (string)$r['product_name'],

            'primary_unit' => trim((string)($r['primary_unit_symbol'] ?: $r['primary_unit_name'])),

            'secondary_unit' => $r['secondary_unit_id'] === null

                ? ''

                : trim((string)($r['secondary_unit_symbol'] ?: $r['secondary_unit_name'])),

            'conversion' => round($conv, 3),

            'returnable_base_qty' => $returnablePaid,
            'returnable_paid_base_qty' => $returnablePaid,
            'returnable_free_base_qty' => $returnableFree,
            'available_stock_base_qty' => $availableStock,
            'source_paid_base_qty' => round($sourcePaidBase, 3),
            'source_free_base_qty' => round($sourceFreeBase, 3),
            'batch_no' => (string)($r['batch_no'] ?? ''),
            'expiry_date' => $r['expiry_date'],

            'gross_amount' => $gross,

            'discount_amount' => round((float)$r['discount_amount'], 2),

            'overall_discount_amount' => round((float)$r['overall_discount_amount'], 2),

            'taxable_amount' => round((float)$r['taxable_amount'], 2),

            'gst_rate' => round((float)$r['gst_rate'], 2),

            'cgst_amount' => round((float)$r['cgst_amount'], 2),

            'sgst_amount' => round((float)$r['sgst_amount'], 2),

            'igst_amount' => round((float)$r['igst_amount'], 2),

            'line_total' => round((float)$r['line_total'], 2),

            'edit_primary_qty' => $saved ? (float)$saved['primary_qty'] : 0.0,

            'edit_secondary_qty' => $saved ? (float)$saved['secondary_qty'] : 0.0,
            'edit_free_primary_qty' => $saved ? (float)$saved['free_primary_qty'] : 0.0,
            'edit_free_secondary_qty' => $saved ? (float)$saved['free_secondary_qty'] : 0.0,

            'edit_reason' => $saved ? (string)$saved['reason'] : '',

        ];

    }



    return [

        'purchase_ref' => encryptReference('purchase', (int)$purchase['id']),

        'supplier_ref' => encryptReference('supplier', (int)$purchase['supplier_id']),

        'supplier_code' => (string)$purchase['supplier_code'],

        'supplier_name' => (string)$purchase['supplier_name'],

        'purchase_no' => (string)$purchase['purchase_no'],

        'purchase_date' => (string)$purchase['purchase_date'],

        'supplier_invoice_no' => (string)($purchase['supplier_invoice_no'] ?? ''),

        'grand_total' => round((float)$purchase['grand_total'], 2),

        'paid_total' => round((float)$purchase['paid_total'], 2),

        'settlement_discount_total' => round((float)$purchase['settlement_discount_total'], 2),

        'credit_used' => round((float)$purchase['credit_used'], 2),

        'balance_total' => round((float)$purchase['balance_total'], 2),

        'payment_status' => (string)$purchase['payment_status'],

        'items' => $items,

    ];

}



/**
 * Original-purchase-first settlement.  The full return value less money
 * actually refunded is a supplier credit source; the part allocated to the
 * original purchase cannot be used again by a later purchase.
 * This function is pure and used by the regression test.
 */
function pr_original_first_split(float $returnTotal, float $originalDue, float $refund, float $olderDue=0.0): array
{
    $total = round(max(0.0, $returnTotal), 2);
    $due = round(max(0.0, $originalDue), 2);
    $old = round(max(0.0, $olderDue), 2);
    $paidBack = round(max(0.0, $refund), 2);
    $original = round(min($total, $due), 2);
    $older = round(min($total - $original, $old), 2);
    $excess = round($total - $original - $older, 2);
    if ($paidBack > $excess + 0.009) {
        json_error('Purchase Return must settle the original purchase, supplier opening payable, and older purchases before a refund.', 409, [
            'refunds' => 'Supplier refund cannot exceed ₹' . number_format($excess, 2, '.', ',') . ' after clearing all eligible older dues.',
        ]);
    }
    return [
        'original_adjustment' => $original,
        'older_adjustment' => $older,
        'total_adjustment' => round($original + $older, 2),
        'refundable_excess' => $excess,
        'refund' => $paidBack,
        // Credit source includes amounts allocated to old invoices (same as existing schema).
        'credit_source' => round($total - $paidBack, 2),
        'future_credit' => round($excess - $paidBack, 2),
        'original_balance_after' => round($due - $original, 2),
    ];
}
/** Supplier row must be locked in the caller's transaction. */
function pr_older_due_targets(PDO $pdo, int $branchId, int $supplierId, int $originalPurchaseId, string $returnDate): array
{
    $result=[];
    $supplier=$pdo->prepare('SELECT opening_balance,opening_balance_type FROM suppliers WHERE branch_id=? AND id=?');
    $supplier->execute([$branchId,$supplierId]);$row=$supplier->fetch(PDO::FETCH_ASSOC);
    if(!$row)json_error('Supplier is unavailable during return settlement.',409);
    if((int)$row['opening_balance_type']===1 && (float)$row['opening_balance']>0.009){
        $payments=$pdo->prepare('SELECT COALESCE(SUM(a.amount+COALESCE(a.settlement_discount_amount,0)),0) FROM supplier_payment_allocations a JOIN supplier_payments sp ON sp.id=a.supplier_payment_id AND sp.status=1 WHERE sp.branch_id=? AND sp.supplier_id=? AND a.allocation_type=1');
        $payments->execute([$branchId,$supplierId]);$paid=(float)$payments->fetchColumn();
        $credit=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_credit_allocations WHERE branch_id=? AND supplier_id=? AND allocation_type=1');
        $credit->execute([$branchId,$supplierId]);
        $due=round(max(0,(float)$row['opening_balance']-$paid-(float)$credit->fetchColumn()),2);
        if($due>0.009)$result[]=['type'=>1,'purchase_id'=>null,'due'=>$due];
    }
    // Lock all eligible purchase rows under supplier lock. Older purchases only,
    // never consume credit against a purchase issued after this return date.
    $locking=$pdo->prepare('SELECT id FROM purchases WHERE branch_id=? AND supplier_id=? AND status=1 AND id<>? AND purchase_date<=? ORDER BY purchase_date,id FOR UPDATE');
    $locking->execute([$branchId,$supplierId,$originalPurchaseId,$returnDate]);
    $locking->fetchAll(PDO::FETCH_COLUMN);
    $q=$pdo->prepare('SELECT p.id,COALESCE(v.balance_amount,p.grand_total) due FROM purchases p LEFT JOIN vw_purchase_outstanding v ON v.purchase_id=p.id WHERE p.branch_id=? AND p.supplier_id=? AND p.status=1 AND p.id<>? AND p.purchase_date<=? ORDER BY p.purchase_date,p.id');
    $q->execute([$branchId,$supplierId,$originalPurchaseId,$returnDate]);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $purchase){
        $due=round(max(0,(float)$purchase['due']),2);
        if($due>0.009)$result[]=['type'=>2,'purchase_id'=>(int)$purchase['id'],'due'=>$due];
    }
    return $result;
}
function pr_allocate_older_dues(PDO $pdo,int $branchId,int $supplierId,int $returnId,int $userId,float $available,array $targets): float
{
    $left=round(max(0,$available),2);$applied=0.0;
    $q=$pdo->prepare('INSERT INTO supplier_credit_allocations (branch_id,supplier_id,credit_source_type,purchase_return_id,allocation_type,purchase_id,amount,created_by,created_at) VALUES (?,?,2,?,?,?,?,?,NOW())');
    foreach($targets as $target){
        if($left<=0.009)break;
        $take=round(min($left,(float)$target['due']),2);
        if($take<=0.009)continue;
        $q->execute([$branchId,$supplierId,$returnId,(int)$target['type'],$target['purchase_id'],$take,$userId]);
        $applied=round($applied+$take,2);$left=round($left-$take,2);
    }
    return $applied;
}
function pr_other_adjusted(PDO $pdo,int $returnId,int $originalPurchase): float {
    $s=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_credit_allocations WHERE credit_source_type=2 AND purchase_return_id=? AND (allocation_type=1 OR (allocation_type=2 AND purchase_id<>?))');
    $s->execute([$returnId,$originalPurchase]);return round((float)$s->fetchColumn(),2);
}
/** Allow reversing our own old-debt allocation; block later purchase-credit use. */
function pr_future_credit_used(PDO $pdo,int $returnId,int $originalPurchase,string $date): float {
    $q=$pdo->prepare('SELECT COALESCE(SUM(a.amount),0) FROM supplier_credit_allocations a JOIN purchase_returns pr ON pr.id=a.purchase_return_id LEFT JOIN purchases p ON p.id=a.purchase_id WHERE a.credit_source_type=2 AND a.purchase_return_id=? AND a.allocation_type=2 AND a.purchase_id<>? AND (p.id IS NULL OR p.purchase_date>? OR p.created_at>pr.created_at)');
    $q->execute([$returnId,$originalPurchase,$date]);return round((float)$q->fetchColumn(),2);
}

/** Serialize return and supplier credit changes, then lock the original purchase. */
function pr_lock_settlement(PDO $pdo, int $branchId, int $supplierId, int $purchaseId): array
{
    $s = $pdo->prepare('SELECT id FROM suppliers WHERE branch_id=:b AND id=:s FOR UPDATE');
    $s->execute([':b' => $branchId, ':s' => $supplierId]);
    if (!$s->fetchColumn()) json_error('Supplier no longer exists.', 409);
    $s = $pdo->prepare('SELECT id FROM purchases WHERE branch_id=:b AND supplier_id=:s AND id=:p AND status=1 FOR UPDATE');
    $s->execute([':b' => $branchId, ':s' => $supplierId, ':p' => $purchaseId]);
    if (!$s->fetchColumn()) json_error('Purchase is unavailable for return settlement.', 409);
    return pr_purchase($branchId, $purchaseId);
}

function pr_original_adjusted(PDO $pdo, int $returnId, int $purchaseId): float
{
    $s = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_credit_allocations
        WHERE credit_source_type=2 AND purchase_return_id=:r AND allocation_type=2 AND purchase_id=:p');
    $s->execute([':r' => $returnId, ':p' => $purchaseId]);
    return round((float)$s->fetchColumn(), 2);
}

/** Applied only after return header exists and while original purchase row is locked. */
function pr_apply_original_adjustment(PDO $pdo, int $branchId, int $supplierId, int $purchaseId, int $returnId, float $amount, int $userId): void
{
    if ($amount <= 0.009) return;
    $s = $pdo->prepare('INSERT INTO supplier_credit_allocations
        (branch_id,supplier_id,credit_source_type,purchase_return_id,allocation_type,purchase_id,amount,created_by,created_at)
        VALUES (:b,:s,2,:r,2,:p,:a,:u,NOW())');
    $s->execute([':b' => $branchId, ':s' => $supplierId, ':r' => $returnId,
        ':p' => $purchaseId, ':a' => round($amount, 2), ':u' => $userId]);
}

function pr_credit_used(PDO $pdo, int $returnId): float

{

    $stmt = $pdo->prepare(

        'SELECT COALESCE(SUM(amount),0)

         FROM supplier_credit_allocations

         WHERE credit_source_type=2 AND purchase_return_id=:return_id'

    );

    $stmt->execute([':return_id' => $returnId]);

    return round((float)$stmt->fetchColumn(), 2);

}



function pr_record(int $branchId, int $returnId): array

{

    $pdo = db();



    $stmt = $pdo->prepare(

        'SELECT pr.*,p.purchase_no,p.purchase_date,p.supplier_invoice_no,p.supplier_id,

                s.supplier_code,s.supplier_name,

                COALESCE(rr.refund_total,0) AS refund_total

         FROM purchase_returns pr

         INNER JOIN purchases p ON p.id=pr.purchase_id

         INNER JOIN suppliers s ON s.id=p.supplier_id

         LEFT JOIN (

            SELECT purchase_return_id,SUM(amount) AS refund_total

            FROM purchase_return_refunds

            GROUP BY purchase_return_id

         ) rr ON rr.purchase_return_id=pr.id

         WHERE pr.id=:id AND pr.branch_id=:branch_id

         LIMIT 1'

    );

    $stmt->execute([':id' => $returnId, ':branch_id' => $branchId]);

    $r = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$r) {

        json_error('Purchase Return not found.', 404);

    }



    $stmt = $pdo->prepare(

        'SELECT pri.*,pi.secondary_unit_id,pi.batch_no,pi.expiry_date,p.product_code,p.product_name,

                pu.unit_name AS primary_unit_name,pu.unit_symbol AS primary_unit_symbol,

                su.unit_name AS secondary_unit_name,su.unit_symbol AS secondary_unit_symbol

         FROM purchase_return_items pri

         INNER JOIN purchase_items pi ON pi.id=pri.purchase_item_id

         INNER JOIN products p ON p.id=pi.product_id

         INNER JOIN units pu ON pu.id=pi.primary_unit_id

         LEFT JOIN units su ON su.id=pi.secondary_unit_id

         WHERE pri.purchase_return_id=:return_id

         ORDER BY pri.id'

    );

    $stmt->execute([':return_id' => $returnId]);

    $items = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $x) {

        $items[] = [

            'product_code' => (string)$x['product_code'],

            'product_name' => (string)$x['product_name'],
            'batch_no' => (string)($x['batch_no'] ?? ''),
            'expiry_date' => $x['expiry_date'],
            'free_primary_qty' => round((float)$x['free_primary_qty'], 3),
            'free_secondary_qty' => round((float)$x['free_secondary_qty'], 3),

            'primary_unit' => trim((string)($x['primary_unit_symbol'] ?: $x['primary_unit_name'])),

            'secondary_unit' => $x['secondary_unit_id'] === null

                ? ''

                : trim((string)($x['secondary_unit_symbol'] ?: $x['secondary_unit_name'])),

            'primary_qty' => round((float)$x['primary_qty'], 3),

            'secondary_qty' => round((float)$x['secondary_qty'], 3),

            'reason' => (string)$x['return_reason'],

            'gross_amount' => round((float)$x['gross_amount'], 2),

            'discount_amount' => round((float)$x['discount_amount'], 2),

            'overall_discount_amount' => round((float)$x['overall_discount_amount'], 2),

            'taxable_amount' => round((float)$x['taxable_amount'], 2),

            'gst_rate' => round((float)$x['gst_rate'], 2),

            'cgst_amount' => round((float)$x['cgst_amount'], 2),

            'sgst_amount' => round((float)$x['sgst_amount'], 2),

            'igst_amount' => round((float)$x['igst_amount'], 2),

            'line_total' => round((float)$x['line_total'], 2),

        ];

    }



    $stmt = $pdo->prepare(

        'SELECT rr.*,a.account_code,a.account_name,a.bank_name,a.upi_id

         FROM purchase_return_refunds rr

         INNER JOIN accounts a ON a.id=rr.account_id

         WHERE rr.purchase_return_id=:return_id

         ORDER BY rr.id'

    );

    $stmt->execute([':return_id' => $returnId]);

    $refunds = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $x) {

        $refunds[] = [

            'mode' => (int)$x['refund_mode'],

            'account_ref' => encryptReference('account', (int)$x['account_id']),

            'account_code' => (string)$x['account_code'],

            'account_name' => (string)$x['account_name'],

            'amount' => round((float)$x['amount'], 2),

            'reference_no' => (string)($x['reference_no'] ?? ''),

            'cheque_no' => (string)($x['cheque_no'] ?? ''),

            'cheque_date' => $x['cheque_date'],

        ];

    }
    $originalAdjusted = pr_original_adjusted($pdo, $returnId, (int)$r['purchase_id']);
    $usedTotal = pr_credit_used($pdo, $returnId);
    $grand = round((float)$r['grand_total'], 2);

    $refund = round((float)$r['refund_total'], 2);

    $credit = round((float)$r['store_credit_amount'], 2);

    $settled = round($refund+$credit, 2);

    $pending = max(0.0, round($grand-$settled, 2));



    return [

        'ref' => encryptReference('purchase_return', (int)$r['id']),

        'return_no' => (string)$r['return_no'],

        'return_date' => (string)$r['return_date'],

        'reference_no' => (string)($r['reference_no'] ?? ''),

        'notes' => (string)($r['notes'] ?? ''),

        'purchase_ref' => encryptReference('purchase', (int)$r['purchase_id']),

        'purchase_no' => (string)$r['purchase_no'],

        'purchase_date' => (string)$r['purchase_date'],

        'supplier_invoice_no' => (string)($r['supplier_invoice_no'] ?? ''),

        'supplier_ref' => encryptReference('supplier', (int)$r['supplier_id']),

        'supplier_code' => (string)$r['supplier_code'],

        'supplier_name' => (string)$r['supplier_name'],

        'subtotal' => round((float)$r['subtotal'], 2),

        'discount_total' => round((float)$r['discount_total'], 2),

        'gst_total' => round((float)$r['gst_total'], 2),

        'round_off' => round((float)$r['round_off'], 2),

        'grand_total' => $grand,

        'refund_total' => $refund,

        'store_credit_amount' => $credit,

        'settled_total' => $settled,

        'pending_total' => $pending,

        'store_credit_used' => $usedTotal,
        'original_purchase_adjusted' => $originalAdjusted,
        'older_dues_adjusted' => pr_other_adjusted($pdo,$returnId,(int)$r['purchase_id']),
        'future_credit_created' => max(0.0, round($credit - $originalAdjusted - pr_other_adjusted($pdo,$returnId,(int)$r['purchase_id']), 2)),
        'future_credit_remaining' => (int)$r['status'] === 1 ? max(0.0, round($credit - $usedTotal, 2)) : 0.0,

        'settlement_type' => (int)$r['settlement_type'],

        'settlement_status' => $settled <= 0.009 ? 'PENDING' : ($pending <= 0.009 ? 'SETTLED' : 'PARTIAL'),

        'status' => (int)$r['status'],

        'status_label' => (int)$r['status'] === 1 ? 'Posted' : 'Deleted',

        'created_at' => (string)$r['created_at'],

        'updated_at' => (string)$r['updated_at'],

        'items' => $items,

        'refunds' => $refunds,

    ];

}



function pr_request_map(array $rawItems): array

{

    $map = [];

    foreach ($rawItems as $raw) {

        if (!is_array($raw)) {

            continue;

        }



        $ref = trim((string)($raw['purchase_item_ref'] ?? ''));

        if ($ref === '') {

            continue;

        }



        $itemId = pr_ref($ref, 'purchase_item', 'Purchase Item');

        $primary = pr_num($raw['return_primary_qty'] ?? 0, 'items', 'Return Qty', 3);

        $secondary = pr_num($raw['return_secondary_qty'] ?? 0, 'items', 'Secondary Return Qty', 3);
        $freePrimary = pr_num($raw['return_free_primary_qty'] ?? 0, 'items', 'Free Return Qty', 3);
        $freeSecondary = pr_num($raw['return_free_secondary_qty'] ?? 0, 'items', 'Free Secondary Return Qty', 3);

        if ($primary <= 0.0005 && $secondary <= 0.0005 && $freePrimary <= 0.0005 && $freeSecondary <= 0.0005) {

            continue;

        }



        $reason = preg_replace('/\s+/', ' ', trim((string)($raw['reason'] ?? '')));

        if ($reason === '') {

            json_error('Purchase Return validation failed.', 422, ['items' => 'Return Reason is required for each returned Product.']);

        }



        if (isset($map[$itemId])) {
            json_error('Purchase Return validation failed.', 422, ['items' => 'The same Purchase Item was included twice.']);
        }
        $map[$itemId] = [
            'purchase_item_id' => $itemId,
            'primary_qty' => $primary,
            'secondary_qty' => $secondary,
            'free_primary_qty' => $freePrimary,
            'free_secondary_qty' => $freeSecondary,

            'reason' => mb_substr($reason, 0, 100),

        ];

    }



    if (!$map) {

        json_error('Purchase Return validation failed.', 422, ['items' => 'Enter Return Qty for at least one Product.']);

    }

    return $map;

}



function pr_calculate(PDO $pdo, int $branchId, int $purchaseId, array $map, int $excludeReturnId = 0): array

{

    $purchase = pr_purchase($branchId, $purchaseId);

    // Serialize all returns against the original purchase items before reading
    // already-returned amounts; the previous order allowed concurrent over-returns.
    $lockItems = $pdo->prepare(
        'SELECT id FROM purchase_items WHERE purchase_id=:purchase_id ORDER BY id FOR UPDATE'
    );
    $lockItems->execute([':purchase_id' => $purchaseId]);
    $lockItems->fetchAll(PDO::FETCH_COLUMN);
    $returned = pr_returned_map($pdo, $purchaseId, $excludeReturnId);

    $stmt = $pdo->prepare(

        'SELECT pi.*,p.product_code,p.product_name,p.track_batch

         FROM purchase_items pi

         INNER JOIN products p ON p.id=pi.product_id

         WHERE pi.id=:id AND pi.purchase_id=:purchase_id

         LIMIT 1 FOR UPDATE'

    );



    $items = [];

    $subtotal = $discount = $gst = $total = 0.0;



    foreach ($map as $itemId => $req) {

        $stmt->execute([':id' => $itemId, ':purchase_id' => $purchaseId]);

        $r = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$r) {

            json_error('Purchase Return validation failed.', 422, ['items' => 'One Product does not belong to this Purchase.']);

        }



        $conv = $r['secondary_unit_id'] === null ? 1.0 : max(0.001, (float)$r['secondary_conversion']);
        if ($r['secondary_unit_id'] === null &&
            ((float)$req['secondary_qty'] > 0.0005 || (float)$req['free_secondary_qty'] > 0.0005)) {
            json_error('Purchase Return validation failed.', 422, ['items' => $r['product_name'] . ' has no Secondary Unit.']);
        }
        if ($r['secondary_unit_id'] !== null &&
            ((float)$req['secondary_qty'] >= $conv+0.0005 || (float)$req['free_secondary_qty'] >= $conv+0.0005)) {
            json_error('Purchase Return validation failed.', 422, ['items' => $r['product_name'] . ' Secondary Qty must be smaller than one Primary Unit.']);
        }
        $sourcePaidBase = round($r['secondary_unit_id'] === null
            ? (float)$r['primary_qty']
            : ((float)$r['primary_qty']*$conv)+(float)$r['secondary_qty'], 3);
        $sourceFreeBase = round($r['secondary_unit_id'] === null
            ? (float)$r['free_primary_qty']
            : ((float)$r['free_primary_qty']*$conv)+(float)$r['free_secondary_qty'], 3);
        $returnPaidBase = round($r['secondary_unit_id'] === null
            ? (float)$req['primary_qty']
            : ((float)$req['primary_qty']*$conv)+(float)$req['secondary_qty'], 3);
        $returnFreeBase = round($r['secondary_unit_id'] === null
            ? (float)$req['free_primary_qty']
            : ((float)$req['free_primary_qty']*$conv)+(float)$req['free_secondary_qty'], 3);
        $already = $returned[$itemId] ?? ['paid' => 0.0, 'free' => 0.0];
        $remainingPaid = max(0.0, round($sourcePaidBase-(float)$already['paid'], 3));
        $remainingFree = max(0.0, round($sourceFreeBase-(float)$already['free'], 3));
        if ($returnPaidBase > $remainingPaid+0.0005 || $returnFreeBase > $remainingFree+0.0005) {
            json_error('Purchase Return validation failed.', 409, ['items' => $r['product_name'] . ' return exceeds its remaining paid or free purchased quantity.']);
        }
        $returnBase = round($returnPaidBase+$returnFreeBase, 3);
        $stock = pr_stock($pdo, $branchId, $r, true);
        if ($returnBase > (float)$stock['stock_qty']+0.0005) {
            json_error('Purchase Return validation failed.', 409, ['items' => $r['product_name'] . ' return exceeds current batch stock. Available: ' . number_format((float)$stock['stock_qty'], 3) . '.']);
        }
        $ratio = $sourcePaidBase > 0 ? $returnPaidBase/$sourcePaidBase : 0.0;
        $moneyQty = $r['secondary_unit_id'] === null ? (float)$r['primary_qty'] : ($sourcePaidBase/$conv);
        $sourceGross = round($moneyQty*(float)$r['purchase_rate'], 2);
        $gross = round($sourceGross*$ratio, 2);
        $itemDiscount = round((float)$r['discount_amount']*$ratio, 2);
        $overallDiscount = round((float)$r['overall_discount_amount']*$ratio, 2);
        $taxable = round((float)$r['taxable_amount']*$ratio, 2);
        $cgst = round((float)$r['cgst_amount']*$ratio, 2);
        $sgst = round((float)$r['sgst_amount']*$ratio, 2);
        $igst = round((float)$r['igst_amount']*$ratio, 2);
        $line = round((float)$r['line_total']*$ratio, 2);

        $items[] = [

            'purchase_item_id' => $itemId,

            'product_id' => (int)$r['product_id'],

            'product_name' => (string)$r['product_name'],

            'batch_id' => $stock['batch_id'],

            'purchase_rate' => (float)$r['purchase_rate'],

            'primary_qty' => round((float)$req['primary_qty'], 3),

            'secondary_qty' => round((float)$req['secondary_qty'], 3),
            'free_primary_qty' => round((float)$req['free_primary_qty'], 3),
            'free_secondary_qty' => round((float)$req['free_secondary_qty'], 3),

            'normalized_qty' => $returnBase,

            'reason' => (string)$req['reason'],

            'gross' => $gross,

            'discount' => $itemDiscount,

            'overall_discount' => $overallDiscount,

            'taxable' => $taxable,

            'gst_rate' => round((float)$r['gst_rate'], 2),

            'cgst' => $cgst,

            'sgst' => $sgst,

            'igst' => $igst,

            'line' => $line,

        ];



        $subtotal += $gross;

        $discount += $itemDiscount+$overallDiscount;

        $gst += $cgst+$sgst+$igst;

        $total += $line;

    }



    $otherTargets=pr_older_due_targets($pdo,$branchId,(int)$purchase['supplier_id'],$purchaseId,date('Y-m-d'));
    $otherDue=array_sum(array_column($otherTargets,'due'));
    if ($excludeReturnId > 0) {
        $otherDue += pr_other_adjusted($pdo, $excludeReturnId, $purchaseId);
    }
    $purchase['older_balance_due']=round($otherDue,2);
    return [

        'purchase' => $purchase,

        'items' => $items,

        'subtotal' => round($subtotal, 2),

        'discount_total' => round($discount, 2),

        'gst_total' => round($gst, 2),

        'round_off' => 0.0,

        'grand_total' => round($total, 2),

    ];

}



function pr_old_items(PDO $pdo, int $returnId): array

{

    $stmt = $pdo->prepare(

        'SELECT pri.id AS return_item_id,pri.purchase_item_id,pri.primary_qty,pri.secondary_qty,
                pri.free_primary_qty,pri.free_secondary_qty,pri.return_reason,

                pi.product_id,pi.batch_no,pi.expiry_date,pi.secondary_unit_id,pi.secondary_conversion,pi.purchase_rate,

                p.track_batch

         FROM purchase_return_items pri

         INNER JOIN purchase_items pi ON pi.id=pri.purchase_item_id

         INNER JOIN products p ON p.id=pi.product_id

         WHERE pri.purchase_return_id=:return_id

         ORDER BY pri.id'

    );

    $stmt->execute([':return_id' => $returnId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);

}



function pr_maps_same(array $oldItems, array $newMap): array

{

    if (count($oldItems) !== count($newMap)) {

        return ['qty' => false, 'reason' => false];

    }



    $qtySame = true;

    $reasonSame = true;

    foreach ($oldItems as $old) {

        $id = (int)$old['purchase_item_id'];

        if (!isset($newMap[$id])) {

            return ['qty' => false, 'reason' => false];

        }

        $new = $newMap[$id];

        if (abs((float)$old['primary_qty']-(float)$new['primary_qty']) > 0.0005 ||
            abs((float)$old['secondary_qty']-(float)$new['secondary_qty']) > 0.0005 ||
            abs((float)$old['free_primary_qty']-(float)$new['free_primary_qty']) > 0.0005 ||
            abs((float)$old['free_secondary_qty']-(float)$new['free_secondary_qty']) > 0.0005) {

            $qtySame = false;

        }

        if ((string)$old['return_reason'] !== (string)$new['reason']) {

            $reasonSame = false;

        }

    }

    return ['qty' => $qtySame, 'reason' => $reasonSame];

}



function pr_reverse_stock(PDO $pdo, int $branchId, string $date, array $oldItems, int $userId, string $referenceType): void

{

    $batchUpdate = $pdo->prepare(

        'UPDATE product_batches

         SET stock_qty=stock_qty+:qty,updated_by=:updated_by,updated_at=NOW()

         WHERE id=:id'

    );

    $stockInsert = $pdo->prepare(

        'INSERT INTO stock_transactions

         (branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at)

         VALUES (:branch_id,:product_id,:batch_id,5,:reference_type,:reference_id,:transaction_date,:qty_in,0,:rate,:created_by,NOW())'

    );



    foreach ($oldItems as $x) {

        $conv = $x['secondary_unit_id'] === null ? 1.0 : max(0.001, (float)$x['secondary_conversion']);

        $qty = $x['secondary_unit_id'] === null
            ? (float)$x['primary_qty']+(float)$x['free_primary_qty']
            : (((float)$x['primary_qty']+(float)$x['free_primary_qty'])*$conv)
              +(float)$x['secondary_qty']+(float)$x['free_secondary_qty'];

        $qty = round($qty, 3);

        if ($qty <= 0.0005) {

            continue;

        }



        $batchId = null;

        if (trim((string)$x['batch_no']) !== '') {

            $stmt = $pdo->prepare(

                'SELECT id FROM product_batches

                 WHERE branch_id=:branch_id AND product_id=:product_id

                   AND batch_no=:batch_no AND expiry_date <=> :expiry_date

                 LIMIT 1 FOR UPDATE'

            );

            $stmt->execute([

                ':branch_id' => $branchId,

                ':product_id' => (int)$x['product_id'],

                ':batch_no' => (string)$x['batch_no'],

                ':expiry_date' => $x['expiry_date'],

            ]);

            $batchId = (int)($stmt->fetchColumn() ?: 0);

            if ($batchId < 1) {

                json_error('Purchase Return Batch record is missing.', 409);

            }

            $batchUpdate->execute([

                ':qty' => $qty,

                ':updated_by' => $userId,

                ':id' => $batchId,

            ]);

        }



        $stockInsert->execute([

            ':branch_id' => $branchId,

            ':product_id' => (int)$x['product_id'],

            ':batch_id' => $batchId ?: null,

            ':reference_type' => $referenceType,

            ':reference_id' => (int)$x['return_item_id'],

            ':transaction_date' => $date,

            ':qty_in' => $qty,

            ':rate' => (float)$x['purchase_rate'],

            ':created_by' => $userId,

        ]);

    }

}



function pr_insert_items(PDO $pdo, int $branchId, int $returnId, string $date, array $items, int $userId): void

{

    $itemInsert = $pdo->prepare(

        'INSERT INTO purchase_return_items

         (purchase_return_id,purchase_item_id,primary_qty,secondary_qty,free_primary_qty,free_secondary_qty,

          return_reason,gross_amount,discount_amount,overall_discount_amount,taxable_amount,gst_rate,

          cgst_amount,sgst_amount,igst_amount,line_total,created_at)

         VALUES

         (:purchase_return_id,:purchase_item_id,:primary_qty,:secondary_qty,:free_primary_qty,:free_secondary_qty,

          :return_reason,:gross_amount,:discount_amount,:overall_discount_amount,:taxable_amount,:gst_rate,

          :cgst_amount,:sgst_amount,:igst_amount,:line_total,NOW())'

    );

    $batchUpdate = $pdo->prepare(

        'UPDATE product_batches

         SET stock_qty=stock_qty-:qty_subtract,updated_by=:updated_by,updated_at=NOW()

         WHERE id=:id AND stock_qty>=:qty_required'

    );

    $stockInsert = $pdo->prepare(

        'INSERT INTO stock_transactions

         (branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at)

         VALUES (:branch_id,:product_id,:batch_id,3,\'purchase_return_item\',:reference_id,:transaction_date,0,:qty_out,:rate,:created_by,NOW())'

    );



    foreach ($items as $x) {

        $itemInsert->execute([

            ':purchase_return_id' => $returnId,

            ':purchase_item_id' => $x['purchase_item_id'],

            ':primary_qty' => $x['primary_qty'],

            ':secondary_qty' => $x['secondary_qty'],
            ':free_primary_qty' => $x['free_primary_qty'],
            ':free_secondary_qty' => $x['free_secondary_qty'],

            ':return_reason' => $x['reason'],

            ':gross_amount' => $x['gross'],

            ':discount_amount' => $x['discount'],

            ':overall_discount_amount' => $x['overall_discount'],

            ':taxable_amount' => $x['taxable'],

            ':gst_rate' => $x['gst_rate'],

            ':cgst_amount' => $x['cgst'],

            ':sgst_amount' => $x['sgst'],

            ':igst_amount' => $x['igst'],

            ':line_total' => $x['line'],

        ]);

        $returnItemId = (int)$pdo->lastInsertId();



        if ($x['batch_id'] !== null) {

            $batchUpdate->execute([

                ':qty_subtract' => $x['normalized_qty'],

                ':updated_by' => $userId,

                ':id' => $x['batch_id'],


                ':qty_required' => $x['normalized_qty'],

            ]);

            if ($batchUpdate->rowCount() !== 1) {

                json_error('Purchase Return stock changed while saving. Reload and try again.', 409);

            }

        }



        $stockInsert->execute([

            ':branch_id' => $branchId,

            ':product_id' => $x['product_id'],

            ':batch_id' => $x['batch_id'],

            ':reference_id' => $returnItemId,

            ':transaction_date' => $date,

            ':qty_out' => $x['normalized_qty'],

            ':rate' => $x['purchase_rate'],

            ':created_by' => $userId,

        ]);

    }

}



function pr_clean_refunds(int $branchId, array $raw): array

{

    $rows = [];

    $total = 0.0;



    foreach ($raw as $x) {

        if (!is_array($x)) {

            continue;

        }

        $amount = pr_num($x['amount'] ?? 0, 'refunds', 'Refund Amount', 2);

        if ($amount <= 0.009) {

            continue;

        }



        $mode = (int)($x['mode'] ?? 0);

        if (!in_array($mode, [1,2,3,4], true)) {

            json_error('Purchase Return validation failed.', 422, ['refunds' => 'Invalid Refund Mode.']);

        }



        $accountId = pr_ref($x['account_ref'] ?? '', 'account', 'Account');

        pr_account($branchId, $accountId, $mode);



        $reference = preg_replace('/\s+/', ' ', trim((string)($x['reference_no'] ?? '')));

        $chequeNo = preg_replace('/\s+/', ' ', trim((string)($x['cheque_no'] ?? '')));

        $chequeDate = trim((string)($x['cheque_date'] ?? ''));



        if ($mode === 4) {

            if ($chequeNo === '') {

                json_error('Purchase Return validation failed.', 422, ['refunds' => 'Cheque No. is required.']);

            }

            $chequeDate = pr_date($chequeDate, 'refunds', 'Cheque Date');

        } else {

            $chequeNo = '';

            $chequeDate = '';

        }



        $rows[] = [

            'mode' => $mode,

            'account_id' => $accountId,

            'amount' => $amount,

            'reference_no' => mb_substr($reference, 0, 100),

            'cheque_no' => mb_substr($chequeNo, 0, 100),

            'cheque_date' => $chequeDate === '' ? null : $chequeDate,

        ];

        $total += $amount;

    }



    return ['rows' => $rows, 'total' => round($total, 2)];

}



function pr_old_refunds(PDO $pdo, int $returnId): array

{

    $stmt = $pdo->prepare(

        'SELECT id,refund_mode,account_id,amount,reference_no,cheque_no,cheque_date

         FROM purchase_return_refunds

         WHERE purchase_return_id=:return_id

         ORDER BY id'

    );

    $stmt->execute([':return_id' => $returnId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);

}



function pr_refunds_same(array $old, array $new): bool

{

    if (count($old) !== count($new)) {

        return false;

    }

    foreach ($old as $i => $a) {

        $b = $new[$i];

        if ((int)$a['refund_mode'] !== (int)$b['mode'] ||

            (int)$a['account_id'] !== (int)$b['account_id'] ||

            abs((float)$a['amount']-(float)$b['amount']) > 0.009 ||

            trim((string)($a['reference_no'] ?? '')) !== trim((string)$b['reference_no']) ||

            trim((string)($a['cheque_no'] ?? '')) !== trim((string)$b['cheque_no']) ||

            (string)($a['cheque_date'] ?? '') !== (string)($b['cheque_date'] ?? '')) {

            return false;

        }

    }

    return true;

}



function pr_reverse_refunds(PDO $pdo, int $branchId, string $date, array $old, int $userId, string $type): void

{

    $stmt = $pdo->prepare(

        'INSERT INTO account_transactions

         (branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at)

         VALUES (:branch_id,:account_id,2,:reference_type,:reference_id,:transaction_date,:amount,:created_by,NOW())'

    );



    foreach ($old as $x) {

        $stmt->execute([

            ':branch_id' => $branchId,

            ':account_id' => (int)$x['account_id'],

            ':reference_type' => $type,

            ':reference_id' => (int)$x['id'],

            ':transaction_date' => $date,

            ':amount' => round((float)$x['amount'], 2),

            ':created_by' => $userId,

        ]);

    }

}



function pr_insert_refunds(PDO $pdo, int $branchId, int $returnId, string $date, array $rows, int $userId): void

{

    $refund = $pdo->prepare(

        'INSERT INTO purchase_return_refunds

         (purchase_return_id,refund_mode,account_id,amount,reference_no,cheque_no,cheque_date,created_at)

         VALUES (:purchase_return_id,:refund_mode,:account_id,:amount,:reference_no,:cheque_no,:cheque_date,NOW())'

    );

    $txn = $pdo->prepare(

        'INSERT INTO account_transactions

         (branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at)

         VALUES (:branch_id,:account_id,1,\'purchase_return_refund\',:reference_id,:transaction_date,:amount,:created_by,NOW())'

    );



    foreach ($rows as $x) {

        $refund->execute([

            ':purchase_return_id' => $returnId,

            ':refund_mode' => $x['mode'],

            ':account_id' => $x['account_id'],

            ':amount' => $x['amount'],

            ':reference_no' => $x['reference_no'] === '' ? null : $x['reference_no'],

            ':cheque_no' => $x['cheque_no'] === '' ? null : $x['cheque_no'],

            ':cheque_date' => $x['cheque_date'],

        ]);

        $refundId = (int)$pdo->lastInsertId();



        $txn->execute([

            ':branch_id' => $branchId,

            ':account_id' => $x['account_id'],

            ':reference_id' => $refundId,

            ':transaction_date' => $date,

            ':amount' => $x['amount'],

            ':created_by' => $userId,

        ]);

    }

}



function pr_settlement_type(float $refund, float $credit): int

{

    $r = $refund > 0.009;

    $c = $credit > 0.009;

    if (!$r && !$c) return 0;

    if (!$r && $c) return 1;

    if ($r && !$c) return 2;

    return 3;

}



$method = request_method();



if ($method === 'GET' && isset($_GET['options'])) {

    $access = require_permission('purchase-return-list.php', ACTION_VIEW);

    $ctx = pr_ctx($access['user']);

    json_success('Purchase Return options loaded.', [

        'options' => pr_options($ctx['branch_id']),

        'allowed_actions' => $access['actions'],

    ]);

}



if ($method === 'GET' && isset($_GET['purchases'])) {

    $access = require_permission('purchase-return-list.php', ACTION_VIEW);

    $ctx = pr_ctx($access['user']);

    $supplierId = pr_ref($_GET['supplier_ref'] ?? '', 'supplier', 'Supplier');

    pr_supplier($ctx['branch_id'], $supplierId);

    json_success('Supplier Purchases loaded.', [

        'purchases' => pr_supplier_purchases($ctx['branch_id'], $supplierId),

    ]);

}



if ($method === 'GET' && isset($_GET['purchase'])) {

    $access = require_permission('purchase-return-list.php', ACTION_VIEW);

    $ctx = pr_ctx($access['user']);

    $purchaseId = pr_ref($_GET['purchase_ref'] ?? '', 'purchase', 'Purchase');

    $returnId = 0;

    if (!empty($_GET['return_ref'])) {

        $returnId = pr_ref($_GET['return_ref'], 'purchase_return', 'Purchase Return');

    }

    json_success('Purchase Return source loaded.', [

        'purchase' => pr_purchase_detail($ctx['branch_id'], $purchaseId, $returnId),

    ]);

}



if ($method === 'GET' && isset($_GET['ref']) && !isset($_GET['datatable'])) {

    $access = require_permission('purchase-return-list.php', ACTION_VIEW);

    $ctx = pr_ctx($access['user']);

    $returnId = pr_ref($_GET['ref'], 'purchase_return', 'Purchase Return');

    json_success('Purchase Return loaded.', [

        'purchase_return' => pr_record($ctx['branch_id'], $returnId),

        'allowed_actions' => $access['actions'],

    ]);

}



if ($method === 'GET' && isset($_GET['datatable'])) {

    $access = require_permission('purchase-return-list.php', ACTION_VIEW);

    $ctx = pr_ctx($access['user']);

    $branchId = $ctx['branch_id'];



    $draw = max(0, (int)($_GET['draw'] ?? 0));

    $start = max(0, (int)($_GET['start'] ?? 0));

    $lengthRaw = (int)($_GET['length'] ?? 10);

    $length = $lengthRaw < 0 ? 100000 : max(1, min(100000, $lengthRaw));

    $search = trim((string)($_GET['search']['value'] ?? ''));

    $status = trim((string)($_GET['status'] ?? ''));



    $where = ['pr.branch_id=:branch_id'];

    $params = [':branch_id' => $branchId];



    if ($search !== '') {

        $where[] = '(pr.return_no LIKE :s1 OR p.purchase_no LIKE :s2 OR p.supplier_invoice_no LIKE :s3 OR s.supplier_name LIKE :s4 OR s.supplier_code LIKE :s5)';

        $like = '%' . $search . '%';

        foreach ([':s1',':s2',':s3',':s4',':s5'] as $k) {

            $params[$k] = $like;

        }

    }



    if ($status !== '') {

        $where[] = 'pr.status=:status';

        $params[':status'] = (int)$status;

    }



    $whereSql = ' WHERE ' . implode(' AND ', $where);



    $stmt = db()->prepare('SELECT COUNT(*) FROM purchase_returns WHERE branch_id=:branch_id');

    $stmt->execute([':branch_id' => $branchId]);

    $total = (int)$stmt->fetchColumn();



    $stmt = db()->prepare(

        'SELECT COUNT(*)

         FROM purchase_returns pr

         INNER JOIN purchases p ON p.id=pr.purchase_id

         INNER JOIN suppliers s ON s.id=p.supplier_id' . $whereSql

    );

    $stmt->execute($params);

    $filtered = (int)$stmt->fetchColumn();



    $summaryStmt = db()->prepare(

        'SELECT COUNT(*) AS total_returns,

                COALESCE(SUM(CASE WHEN pr.status=1 THEN pr.grand_total ELSE 0 END),0) AS return_amount,

                COALESCE(SUM(CASE WHEN pr.status=1 THEN COALESCE(rr.refund_total,0) ELSE 0 END),0) AS refund_amount,

                COALESCE(SUM(CASE WHEN pr.status=1 THEN pr.store_credit_amount ELSE 0 END),0) AS store_credit_amount,

                COALESCE(SUM(CASE WHEN pr.status=1

                    THEN GREATEST(pr.grand_total-COALESCE(rr.refund_total,0)-pr.store_credit_amount,0)

                    ELSE 0 END),0) AS pending_amount

         FROM purchase_returns pr

         INNER JOIN purchases p ON p.id=pr.purchase_id

         INNER JOIN suppliers s ON s.id=p.supplier_id

         LEFT JOIN (

            SELECT purchase_return_id,SUM(amount) AS refund_total

            FROM purchase_return_refunds

            GROUP BY purchase_return_id

         ) rr ON rr.purchase_return_id=pr.id' . $whereSql

    );

    $summaryStmt->execute($params);

    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];



    $sql =

        'SELECT pr.id,pr.return_no,pr.return_date,pr.grand_total,pr.store_credit_amount,pr.status,

                p.purchase_no,p.supplier_invoice_no,s.supplier_code,s.supplier_name,

                COALESCE(rr.refund_total,0) AS refund_total

         FROM purchase_returns pr

         INNER JOIN purchases p ON p.id=pr.purchase_id

         INNER JOIN suppliers s ON s.id=p.supplier_id

         LEFT JOIN (

            SELECT purchase_return_id,SUM(amount) AS refund_total

            FROM purchase_return_refunds

            GROUP BY purchase_return_id

         ) rr ON rr.purchase_return_id=pr.id'

         . $whereSql .

        ' ORDER BY pr.id DESC LIMIT :start,:length';



    $stmt = db()->prepare($sql);

    foreach ($params as $k => $v) {

        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);

    }

    $stmt->bindValue(':start', $start, PDO::PARAM_INT);

    $stmt->bindValue(':length', $length, PDO::PARAM_INT);

    $stmt->execute();



    $rows = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {

        $grand = round((float)$r['grand_total'], 2);

        $refund = round((float)$r['refund_total'], 2);

        $credit = round((float)$r['store_credit_amount'], 2);

        $pending = max(0.0, round($grand-$refund-$credit, 2));

        $settled = round($refund+$credit, 2);



        $rows[] = [

            'ref' => encryptReference('purchase_return', (int)$r['id']),

            'return_no' => (string)$r['return_no'],

            'return_date' => (string)$r['return_date'],

            'supplier_code' => (string)$r['supplier_code'],

            'supplier_name' => (string)$r['supplier_name'],

            'purchase_no' => (string)$r['purchase_no'],

            'supplier_invoice_no' => (string)($r['supplier_invoice_no'] ?? ''),

            'grand_total' => $grand,

            'refund_total' => $refund,

            'store_credit_amount' => $credit,

            'pending_total' => $pending,

            'settlement_status' => $settled <= 0.009 ? 'PENDING' : ($pending <= 0.009 ? 'SETTLED' : 'PARTIAL'),

            'status' => (int)$r['status'],

        ];

    }



    json_success('Purchase Returns loaded.', [

        'datatable' => [

            'draw' => $draw,

            'recordsTotal' => $total,

            'recordsFiltered' => $filtered,

            'data' => $rows,

        ],

        'summary' => [

            'total_returns' => (int)($summary['total_returns'] ?? 0),

            'return_amount' => round((float)($summary['return_amount'] ?? 0), 2),

            'refund_amount' => round((float)($summary['refund_amount'] ?? 0), 2),

            'store_credit_amount' => round((float)($summary['store_credit_amount'] ?? 0), 2),

            'pending_amount' => round((float)($summary['pending_amount'] ?? 0), 2),

        ],

        'allowed_actions' => $access['actions'],

    ]);

}



if ($method === 'POST') {

    $access = require_permission('purchase-return-list.php', ACTION_CREATE);

    $ctx = pr_ctx($access['user']);

    $branchId = $ctx['branch_id'];

    $userId = (int)$access['user']['id'];

    $data = request_data();



    $date = pr_date($data['return_date'] ?? '', 'return_date', 'Return Date');

    $supplierId = pr_ref($data['supplier_ref'] ?? '', 'supplier', 'Supplier');

    pr_supplier($branchId, $supplierId);

    $purchaseId = pr_ref($data['purchase_ref'] ?? '', 'purchase', 'Purchase');

    $purchase = pr_purchase($branchId, $purchaseId);



    if ((int)$purchase['supplier_id'] !== $supplierId) {
        json_error('Purchase Return validation failed.', 422, ['purchase_ref' => 'Selected Purchase does not belong to this Supplier.']);
    }
    if ($date < (string)$purchase['purchase_date']) {
        json_error('Purchase Return validation failed.', 422, ['return_date' => 'Return Date cannot precede Purchase Date.']);
    }

    $map = pr_request_map(is_array($data['items'] ?? null) ? $data['items'] : []);

    $refunds = pr_clean_refunds($branchId, is_array($data['refunds'] ?? null) ? $data['refunds'] : []);

    $credit = pr_num($data['store_credit'] ?? 0, 'store_credit', 'Store Credit', 2);

    $reference = preg_replace('/\s+/', ' ', trim((string)($data['reference_no'] ?? '')));

    $notes = trim((string)($data['notes'] ?? ''));



    $pdo = db();

    try {

        $pdo->beginTransaction();



        $lockedPurchase = pr_lock_settlement($pdo, $branchId, $supplierId, $purchaseId);
        $calc = pr_calculate($pdo, $branchId, $purchaseId, $map, 0);
        $olderTargets=pr_older_due_targets($pdo,$branchId,$supplierId,$purchaseId,$date);
        $olderDue=array_sum(array_column($olderTargets,'due'));
        $split = pr_original_first_split($calc['grand_total'], (float)$lockedPurchase['balance_total'], $refunds['total'], $olderDue);
        $credit = $split['credit_source'];

        if ($refunds['total']+$credit > $calc['grand_total']+0.01) {

            json_error('Purchase Return validation failed.', 422, ['settlement' => 'Refund + Store Credit cannot exceed Return Total.']);

        }



        $returnNo = pr_next_no($branchId);

        $stmt = $pdo->prepare(

            'INSERT INTO purchase_returns

             (branch_id,purchase_id,return_no,return_date,reference_no,notes,

              subtotal,discount_total,gst_total,round_off,grand_total,store_credit_amount,

              settlement_type,status,created_by,updated_by,created_at,updated_at)

             VALUES

             (:branch_id,:purchase_id,:return_no,:return_date,:reference_no,:notes,

              :subtotal,:discount_total,:gst_total,:round_off,:grand_total,:store_credit_amount,

              :settlement_type,1,:created_by,:updated_by,NOW(),NOW())'

        );

        $stmt->execute([

            ':branch_id' => $branchId,

            ':purchase_id' => $purchaseId,

            ':return_no' => $returnNo,

            ':return_date' => $date,

            ':reference_no' => $reference === '' ? null : mb_substr($reference,0,100),

            ':notes' => $notes === '' ? null : $notes,

            ':subtotal' => $calc['subtotal'],

            ':discount_total' => $calc['discount_total'],

            ':gst_total' => $calc['gst_total'],

            ':round_off' => $calc['round_off'],

            ':grand_total' => $calc['grand_total'],

            ':store_credit_amount' => $credit,

            ':settlement_type' => pr_settlement_type($refunds['total'],$credit),

            ':created_by' => $userId,

            ':updated_by' => $userId,

        ]);



        $returnId = (int)$pdo->lastInsertId();

        pr_insert_items($pdo,$branchId,$returnId,$date,$calc['items'],$userId);
        pr_insert_refunds($pdo,$branchId,$returnId,$date,$refunds['rows'],$userId);
        pr_apply_original_adjustment($pdo, $branchId, $supplierId, $purchaseId, $returnId, $split['original_adjustment'], $userId);
        $olderAllocated=pr_allocate_older_dues($pdo,$branchId,$supplierId,$returnId,$userId,
            round($credit-$split['original_adjustment'],2),$olderTargets);
        if(abs($olderAllocated-$split['older_adjustment'])>0.009)
            json_error('Older supplier dues could not be fully reconciled. Return rolled back.',409);

        $pdo->commit();



        audit_log($userId,ACTION_CREATE,[

            'company_id'=>$ctx['company_id'],

            'branch_id'=>$branchId,

            'menu_id'=>(int)$access['menu']['id'],

            'record_id'=>$returnId,

            'new_data'=>[

                'return_no'=>$returnNo,

                'purchase_no'=>$purchase['purchase_no'],

                'grand_total'=>$calc['grand_total'],

                'refund_total'=>$refunds['total'],

                'store_credit_amount'=>$credit,
                'original_purchase_adjusted'=>$split['original_adjustment'],
                'older_dues_adjusted'=>$split['older_adjustment'],
                'future_credit'=>$split['future_credit'],
            ],

        ]);



        json_success('Purchase Return saved successfully.', [

            'purchase_return' => pr_record($branchId,$returnId),

        ], 201);

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) $pdo->rollBack();

        throw $e;

    }

}



if ($method === 'PUT') {

    $access = require_permission('purchase-return-list.php', ACTION_UPDATE);

    $ctx = pr_ctx($access['user']);

    $branchId = $ctx['branch_id'];

    $userId = (int)$access['user']['id'];

    $data = request_data();



    $returnId = pr_ref($data['ref'] ?? '', 'purchase_return', 'Purchase Return');

    $date = pr_date($data['return_date'] ?? '', 'return_date', 'Return Date');

    $map = pr_request_map(is_array($data['items'] ?? null) ? $data['items'] : []);

    $refunds = pr_clean_refunds($branchId, is_array($data['refunds'] ?? null) ? $data['refunds'] : []);

    $credit = pr_num($data['store_credit'] ?? 0, 'store_credit', 'Store Credit', 2);

    $reference = preg_replace('/\s+/', ' ', trim((string)($data['reference_no'] ?? '')));

    $notes = trim((string)($data['notes'] ?? ''));



    $pdo = db();

    try {

        $pdo->beginTransaction();



        $stmt = $pdo->prepare(

            'SELECT * FROM purchase_returns

             WHERE id=:id AND branch_id=:branch_id

             LIMIT 1 FOR UPDATE'

        );

        $stmt->execute([':id'=>$returnId,':branch_id'=>$branchId]);

        $oldReturn = $stmt->fetch(PDO::FETCH_ASSOC);



        if (!$oldReturn) json_error('Purchase Return not found.',404);

        if ((int)$oldReturn['status'] !== 1) json_error('Deleted Purchase Return cannot be edited.',409);



        $purchaseId = (int)$oldReturn['purchase_id'];
        $originalPurchase = pr_purchase($branchId, $purchaseId);
        if ($date < (string)$originalPurchase['purchase_date']) {
            json_error('Purchase Return validation failed.', 422, ['return_date' => 'Return Date cannot precede Purchase Date.']);
        }

        if (!empty($data['purchase_ref'])) {

            $requestedPurchase = pr_ref($data['purchase_ref'],'purchase','Purchase');

            if ($requestedPurchase !== $purchaseId) {

                json_error('Purchase cannot be changed on Purchase Return Edit.',409);

            }

        }



        $lockedPurchase = pr_lock_settlement($pdo, $branchId, (int)$originalPurchase['supplier_id'], $purchaseId);
        $originalAdjustedBefore = pr_original_adjusted($pdo, $returnId, $purchaseId);
        $futureUsed=pr_future_credit_used($pdo,$returnId,$purchaseId,(string)$oldReturn['return_date']);
        if($futureUsed>0.009)
            json_error('Purchase Return credit was used on a later purchase. Reconcile that later invoice before editing.',409);



        $oldItems = pr_old_items($pdo,$returnId);

        $same = pr_maps_same($oldItems,$map);

        $dateChanged = (string)$oldReturn['return_date'] !== $date;

        $stockRebuild = !$same['qty'] || $dateChanged;



        if ($stockRebuild) {

            pr_reverse_stock($pdo,$branchId,(string)$oldReturn['return_date'],$oldItems,$userId,'purchase_return_edit_reverse');

            $calc = pr_calculate($pdo,$branchId,$purchaseId,$map,$returnId);

        } else {

            $calc = [

                'subtotal'=>round((float)$oldReturn['subtotal'],2),

                'discount_total'=>round((float)$oldReturn['discount_total'],2),

                'gst_total'=>round((float)$oldReturn['gst_total'],2),

                'round_off'=>round((float)$oldReturn['round_off'],2),

                'grand_total'=>round((float)$oldReturn['grand_total'],2),

                'items'=>[],

            ];

        }



        // Existing original allocation is currently included in the purchase's
        // outstanding figure. Add back only that allocation to recover the balance
        // before this return, without undoing other purchases or other returns.
        // Release only this return's allocations, including opening/older purchases.
        // Payment and cash/bank records are NOT touched.
        $pdo->prepare('DELETE FROM supplier_credit_allocations WHERE credit_source_type=2 AND purchase_return_id=?')
            ->execute([$returnId]);
        $beforeReturnDue=(float)pr_purchase($branchId,$purchaseId)['balance_total'];
        $olderTargets=pr_older_due_targets($pdo,$branchId,(int)$originalPurchase['supplier_id'],$purchaseId,$date);
        $split=pr_original_first_split($calc['grand_total'],$beforeReturnDue,$refunds['total'],array_sum(array_column($olderTargets,'due')));
        $credit=$split['credit_source'];



        $oldRefunds = pr_old_refunds($pdo,$returnId);

        $refundRebuild = $dateChanged || !pr_refunds_same($oldRefunds,$refunds['rows']);



        if ($refundRebuild && $oldRefunds) {

            pr_reverse_refunds($pdo,$branchId,(string)$oldReturn['return_date'],$oldRefunds,$userId,'purchase_return_edit_refund_reverse');

            $pdo->prepare('DELETE FROM purchase_return_refunds WHERE purchase_return_id=:id')

                ->execute([':id'=>$returnId]);

        }



        if ($stockRebuild) {

            $pdo->prepare('DELETE FROM purchase_return_items WHERE purchase_return_id=:id')

                ->execute([':id'=>$returnId]);

            pr_insert_items($pdo,$branchId,$returnId,$date,$calc['items'],$userId);

        } elseif (!$same['reason']) {

            $up = $pdo->prepare(

                'UPDATE purchase_return_items

                 SET return_reason=:reason

                 WHERE purchase_return_id=:return_id AND purchase_item_id=:item_id'

            );

            foreach ($map as $itemId=>$x) {

                $up->execute([

                    ':reason'=>$x['reason'],

                    ':return_id'=>$returnId,

                    ':item_id'=>$itemId,

                ]);

            }

        }



        if ($refundRebuild) {
            pr_insert_refunds($pdo,$branchId,$returnId,$date,$refunds['rows'],$userId);
        }
        pr_apply_original_adjustment($pdo, $branchId, (int)$originalPurchase['supplier_id'], $purchaseId, $returnId, $split['original_adjustment'], $userId);
        $olderAllocated=pr_allocate_older_dues($pdo,$branchId,(int)$originalPurchase['supplier_id'],$returnId,$userId,
            round($credit-$split['original_adjustment'],2),$olderTargets);
        if(abs($olderAllocated-$split['older_adjustment'])>0.009)
            json_error('Supplier old dues could not be reconciled during edit.',409);
        $stmt = $pdo->prepare(

            'UPDATE purchase_returns

             SET return_date=:return_date,reference_no=:reference_no,notes=:notes,

                 subtotal=:subtotal,discount_total=:discount_total,gst_total=:gst_total,

                 round_off=:round_off,grand_total=:grand_total,

                 store_credit_amount=:store_credit_amount,settlement_type=:settlement_type,

                 updated_by=:updated_by,updated_at=NOW()

             WHERE id=:id AND branch_id=:branch_id'

        );

        $stmt->execute([

            ':return_date'=>$date,

            ':reference_no'=>$reference===''?null:mb_substr($reference,0,100),

            ':notes'=>$notes===''?null:$notes,

            ':subtotal'=>$calc['subtotal'],

            ':discount_total'=>$calc['discount_total'],

            ':gst_total'=>$calc['gst_total'],

            ':round_off'=>$calc['round_off'],

            ':grand_total'=>$calc['grand_total'],

            ':store_credit_amount'=>$credit,

            ':settlement_type'=>pr_settlement_type($refunds['total'],$credit),

            ':updated_by'=>$userId,

            ':id'=>$returnId,

            ':branch_id'=>$branchId,

        ]);



        $pdo->commit();



        audit_log($userId,ACTION_UPDATE,[

            'company_id'=>$ctx['company_id'],

            'branch_id'=>$branchId,

            'menu_id'=>(int)$access['menu']['id'],

            'record_id'=>$returnId,

            'old_data'=>[

                'grand_total'=>(float)$oldReturn['grand_total'],

                'store_credit_amount'=>(float)$oldReturn['store_credit_amount'],

            ],

            'new_data'=>[

                'grand_total'=>$calc['grand_total'],

                'refund_total'=>$refunds['total'],

                'store_credit_amount'=>$credit,
                'original_purchase_adjusted'=>$split['original_adjustment'],
                'older_dues_adjusted'=>$split['older_adjustment'],
                'future_credit'=>$split['future_credit'],
                'stock_rebuilt'=>$stockRebuild,

                'refund_rebuilt'=>$refundRebuild,

            ],

        ]);



        json_success('Purchase Return updated and recalculated successfully.',[

            'purchase_return'=>pr_record($branchId,$returnId),

        ]);

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) $pdo->rollBack();

        throw $e;

    }

}



if ($method === 'DELETE') {

    $access = require_permission('purchase-return-list.php', ACTION_DELETE);

    $ctx = pr_ctx($access['user']);

    $branchId = $ctx['branch_id'];

    $userId = (int)$access['user']['id'];

    $data = request_data();

    $returnId = pr_ref($data['ref'] ?? '', 'purchase_return', 'Purchase Return');



    $pdo = db();

    try {

        $pdo->beginTransaction();



        $stmt = $pdo->prepare(

            'SELECT * FROM purchase_returns

             WHERE id=:id AND branch_id=:branch_id

             LIMIT 1 FOR UPDATE'

        );

        $stmt->execute([':id'=>$returnId,':branch_id'=>$branchId]);

        $r = $stmt->fetch(PDO::FETCH_ASSOC);



        if (!$r) json_error('Purchase Return not found.',404);

        if ((int)$r['status'] === 0) {

            $pdo->commit();

            json_success('Purchase Return is already deleted.');

        }



        $originalPurchase = pr_purchase($branchId, (int)$r['purchase_id']);
        pr_lock_settlement($pdo, $branchId, (int)$originalPurchase['supplier_id'], (int)$r['purchase_id']);
        $futureUsed=pr_future_credit_used($pdo,$returnId,(int)$r['purchase_id'],(string)$r['return_date']);
        if($futureUsed>0.009)
            json_error('Purchase Return credit was already used on a later Purchase. Reconcile that Purchase first.',409);
        $pdo->prepare('DELETE FROM supplier_credit_allocations WHERE credit_source_type=2 AND purchase_return_id=?')
            ->execute([$returnId]);



        $oldItems = pr_old_items($pdo,$returnId);

        pr_reverse_stock($pdo,$branchId,(string)$r['return_date'],$oldItems,$userId,'purchase_return_delete_reverse');



        $oldRefunds = pr_old_refunds($pdo,$returnId);

        if ($oldRefunds) {

            pr_reverse_refunds($pdo,$branchId,(string)$r['return_date'],$oldRefunds,$userId,'purchase_return_delete_refund_reverse');

        }



        $pdo->prepare(

            'UPDATE purchase_returns

             SET status=0,updated_by=:updated_by,updated_at=NOW()

             WHERE id=:id AND branch_id=:branch_id'

        )->execute([

            ':updated_by'=>$userId,

            ':id'=>$returnId,

            ':branch_id'=>$branchId,

        ]);



        $pdo->commit();



        audit_log($userId,ACTION_DELETE,[

            'company_id'=>$ctx['company_id'],

            'branch_id'=>$branchId,

            'menu_id'=>(int)$access['menu']['id'],

            'record_id'=>$returnId,

            'old_data'=>['status'=>1,'grand_total'=>(float)$r['grand_total']],

            'new_data'=>['status'=>0],

        ]);



        json_success('Purchase Return deleted. Stock, refund accounts and Supplier Credit were recalculated.');

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) $pdo->rollBack();

        throw $e;

    }

}



json_error('Unsupported Purchase Return request.',405);
