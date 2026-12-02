<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

/*
 * Supplier Payment API
 *
 * Money movement:
 *   supplier_payments -> supplier_payment_splits -> account_transactions (Money OUT)
 *
 * Settlement:
 *   supplier_payment_allocations
 *     1 = Opening Balance
 *     2 = Purchase Invoice
 *
 * "Overall" is a UI strategy only. It is allocated as:
 *   Opening Payable first -> oldest unpaid purchase -> next unpaid purchase.
 *
 * Payment corrections soft-cancel the original, retain its split/allocation audit
 * details and create a replacement with a new payment number. All moves are atomic.
 * Cancellation reverses actual money only once; it is not a supplier refund.
 */

function sp_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('Supplier Payment is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id,b.company_id,b.branch_name,c.company_name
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
        'company_name' => (string)$row['company_name'],
    ];
}

function sp_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'supplier_payment');
    } catch (Throwable $e) {
        json_error('Invalid Supplier Payment reference.', 422);
    }
    return 0;
}

function sp_supplier_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'supplier');
    } catch (Throwable $e) {
        json_error('Invalid Supplier reference.', 422, ['supplier_ref' => 'Select a valid Supplier.']);
    }
    return 0;
}

function sp_purchase_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'purchase');
    } catch (Throwable $e) {
        json_error('Invalid Purchase reference.', 422, ['purchase_ref' => 'Select a valid Purchase Invoice.']);
    }
    return 0;
}

function sp_account_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'account');
    } catch (Throwable $e) {
        json_error('Invalid Account reference.', 422, ['payments' => 'Select a valid Account.']);
    }
    return 0;
}

function sp_date($value, string $field, string $label): string
{
    $value = trim((string)$value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        json_error('Supplier Payment validation failed.', 422, [$field => 'Enter a valid ' . $label . '.']);
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        json_error('Supplier Payment validation failed.', 422, [$field => 'Enter a valid ' . $label . '.']);
    }

    return $value;
}

function sp_amount($value, string $field, string $label): float
{
    if ($value === '' || $value === null || !is_numeric($value)) {
        json_error('Supplier Payment validation failed.', 422, [$field => $label . ' must be numeric.']);
    }

    $amount = round((float)$value, 2);
    if ($amount <= 0) {
        json_error('Supplier Payment validation failed.', 422, [$field => $label . ' must be greater than zero.']);
    }

    return $amount;
}

function sp_nonnegative_amount($value, string $field, string $label): float
{
    if ($value === '' || $value === null) {
        return 0.0;
    }

    if (!is_numeric($value)) {
        json_error('Supplier Payment validation failed.', 422, [
            $field => $label . ' must be numeric.',
        ]);
    }

    $amount = round((float)$value, 2);

    if ($amount < 0) {
        json_error('Supplier Payment validation failed.', 422, [
            $field => $label . ' must be zero or greater.',
        ]);
    }

    return $amount;
}

function sp_number(PDO $pdo, int $branchId): string
{
    $stmt = $pdo->prepare(
        "SELECT payment_no
         FROM supplier_payments
         WHERE branch_id=:branch_id
           AND payment_no REGEXP '^SP[0-9]+$'
         ORDER BY CAST(SUBSTRING(payment_no,3) AS UNSIGNED) DESC
         LIMIT 1"
    );
    $stmt->execute([':branch_id' => $branchId]);
    $last = (string)($stmt->fetchColumn() ?: '');

    $next = 1;
    if ($last !== '' && preg_match('/^SP([0-9]+)$/i', $last, $m)) {
        $next = ((int)$m[1]) + 1;
    }

    return 'SP' . str_pad((string)$next, 6, '0', STR_PAD_LEFT);
}

function sp_supplier(int $branchId, int $supplierId, bool $activeOnly = true, bool $forUpdate = false): array
{
    $sql = 'SELECT id,supplier_code,supplier_name,opening_balance,opening_balance_type,status
            FROM suppliers
            WHERE id=:id AND branch_id=:branch_id';

    if ($activeOnly) {
        $sql .= ' AND status=1';
    }

    $sql .= ' LIMIT 1';
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = db()->prepare($sql);
    $stmt->execute([':id' => $supplierId, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Supplier Payment validation failed.', 422, [
            'supplier_ref' => $activeOnly ? 'Select an active Supplier.' : 'Supplier not found.',
        ]);
    }

    return $row;
}

function sp_account(int $branchId, int $accountId): array
{
    $stmt = db()->prepare(
        'SELECT id,account_name,account_type,bank_name,upi_id,is_default_cash,status
         FROM accounts
         WHERE id=:id AND branch_id=:branch_id AND status=1
         LIMIT 1'
    );
    $stmt->execute([':id' => $accountId, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Supplier Payment validation failed.', 422, ['payments' => 'Select an active Account.']);
    }

    return $row;
}

function sp_opening_outstanding(
    PDO $pdo,
    int $branchId,
    int $supplierId,
    int $excludePaymentId = 0
): float {
    $supplierStmt = $pdo->prepare(
        'SELECT opening_balance,opening_balance_type
         FROM suppliers
         WHERE id=:supplier_id AND branch_id=:branch_id
         LIMIT 1'
    );
    $supplierStmt->execute([
        ':supplier_id' => $supplierId,
        ':branch_id' => $branchId,
    ]);
    $supplier = $supplierStmt->fetch(PDO::FETCH_ASSOC);

    if (!$supplier || (int)$supplier['opening_balance_type'] !== 1) {
        return 0.0;
    }

    $opening = round((float)$supplier['opening_balance'], 2);

    $sql =
        'SELECT COALESCE(SUM(
            spa.amount + COALESCE(spa.settlement_discount_amount,0)
         ),0)
         FROM supplier_payment_allocations spa
         INNER JOIN supplier_payments sp
           ON sp.id=spa.supplier_payment_id
          AND sp.status=1
         WHERE sp.branch_id=:branch_id
           AND sp.supplier_id=:supplier_id
           AND spa.allocation_type=1';

    $params = [
        ':branch_id' => $branchId,
        ':supplier_id' => $supplierId,
    ];

    if ($excludePaymentId > 0) {
        $sql .= ' AND sp.id<>:exclude_payment_id';
        $params[':exclude_payment_id'] = $excludePaymentId;
    }

    $paidStmt = $pdo->prepare($sql);
    $paidStmt->execute($params);
    $paid = (float)$paidStmt->fetchColumn();

    $creditStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0)
         FROM supplier_credit_allocations
         WHERE branch_id=:branch_id
           AND supplier_id=:supplier_id
           AND allocation_type=1'
    );
    $creditStmt->execute([
        ':branch_id' => $branchId,
        ':supplier_id' => $supplierId,
    ]);
    $credit = (float)$creditStmt->fetchColumn();

    return max(0.0, round($opening - $paid - $credit, 2));
}





function sp_invoice_outstanding(
    PDO $pdo,
    int $branchId,
    int $supplierId,
    int $excludePaymentId = 0
): array {
    $paymentFilter = '';
    $params = [
        ':branch_id' => $branchId,
        ':supplier_id' => $supplierId,
    ];

    if ($excludePaymentId > 0) {
        $paymentFilter = ' AND sp.id<>:exclude_payment_id';
        $params[':exclude_payment_id'] = $excludePaymentId;
    }

    $sql =
        'SELECT
            p.id,
            p.purchase_no,
            p.purchase_date,
            p.supplier_invoice_no,
            p.invoice_date,
            p.grand_total,
            COALESCE(pa.paid_amount,0) AS paid_amount,
            COALESCE(pa.settlement_discount,0) AS settlement_discount,
            COALESCE(ca.credit_used,0) AS credit_used,
            GREATEST(
                p.grand_total
                - COALESCE(pa.paid_amount,0)
                - COALESCE(pa.settlement_discount,0)
                - COALESCE(ca.credit_used,0),
                0
            ) AS balance_amount
         FROM purchases p
         LEFT JOIN (
             SELECT
                spa.purchase_id,
                SUM(spa.amount) AS paid_amount,
                SUM(COALESCE(spa.settlement_discount_amount,0)) AS settlement_discount
             FROM supplier_payment_allocations spa
             INNER JOIN supplier_payments sp
               ON sp.id=spa.supplier_payment_id
              AND sp.status=1
             WHERE spa.allocation_type=2' . $paymentFilter . '
             GROUP BY spa.purchase_id
         ) pa ON pa.purchase_id=p.id
         LEFT JOIN (
             SELECT purchase_id,SUM(amount) AS credit_used
             FROM supplier_credit_allocations
             WHERE allocation_type=2
             GROUP BY purchase_id
         ) ca ON ca.purchase_id=p.id
         WHERE p.branch_id=:branch_id
           AND p.supplier_id=:supplier_id
           AND p.status=1
         HAVING balance_amount > 0.009
         ORDER BY p.purchase_date ASC,p.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $paid = round((float)$row['paid_amount'], 2);
        $discount = round((float)$row['settlement_discount'], 2);
        $credit = round((float)$row['credit_used'], 2);
        $balance = round((float)$row['balance_amount'], 2);

        $rows[] = [
            'id' => (int)$row['id'],
            'ref' => encryptReference('purchase', (int)$row['id']),
            'purchase_no' => (string)$row['purchase_no'],
            'purchase_date' => (string)$row['purchase_date'],
            'supplier_invoice_no' => (string)$row['supplier_invoice_no'],
            'invoice_date' => (string)$row['invoice_date'],
            'grand_total' => round((float)$row['grand_total'], 2),
            'paid_amount' => $paid,
            'settlement_discount' => $discount,
            'credit_used' => $credit,
            'balance_amount' => $balance,
            'payment_status' => $balance <= 0.009
                ? 'PAID'
                : (($paid + $discount + $credit) > 0.009 ? 'PART PAID' : 'UNPAID'),
        ];
    }

    return $rows;
}





function sp_supplier_outstanding(PDO $pdo, int $branchId, int $supplierId, int $excludePaymentId = 0): array
{
    $supplier = sp_supplier($branchId, $supplierId, true);
    $opening = sp_opening_outstanding($pdo, $branchId, $supplierId, $excludePaymentId);
    $invoices = sp_invoice_outstanding($pdo, $branchId, $supplierId, $excludePaymentId);

    $purchaseOutstanding = 0.0;

    foreach ($invoices as $invoice) {
        $purchaseOutstanding += (float)$invoice['balance_amount'];
    }

    $purchaseOutstanding = round($purchaseOutstanding, 2);

    return [
        'supplier' => [
            'ref' => encryptReference('supplier', (int)$supplier['id']),
            'code' => (string)$supplier['supplier_code'],
            'name' => (string)$supplier['supplier_name'],
        ],
        'opening_outstanding' => $opening,
        'purchase_outstanding' => $purchaseOutstanding,
        'total_outstanding' => round($opening + $purchaseOutstanding, 2),
        'invoices' => $invoices,
    ];
}



function sp_options(PDO $pdo, int $branchId): array
{
    $supplierStmt = $pdo->prepare(
        'SELECT id,supplier_code,supplier_name
         FROM suppliers
         WHERE branch_id=:branch_id AND status=1
         ORDER BY supplier_name,supplier_code'
    );
    $supplierStmt->execute([':branch_id' => $branchId]);

    $suppliers = [];
    foreach ($supplierStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $suppliers[] = [
            'ref' => encryptReference('supplier', (int)$row['id']),
            'code' => (string)$row['supplier_code'],
            'name' => (string)$row['supplier_name'],
        ];
    }

    $accountStmt = $pdo->prepare(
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

    return [
        'next_payment_no' => sp_number($pdo, $branchId),
        'suppliers' => $suppliers,
        'accounts' => $accounts,
    ];
}

function sp_clean_splits(int $branchId, array $rawSplits): array
{
    if ($rawSplits === []) {
        json_error('Supplier Payment validation failed.', 422, ['payments' => 'Add at least one payment mode.']);
    }

    $rows = [];
    $seenMode = [];

    foreach ($rawSplits as $index => $raw) {
        if (!is_array($raw)) {
            continue;
        }

        $mode = (int)($raw['mode'] ?? 0);
        if (!in_array($mode, [1, 2, 3, 4], true)) {
            json_error('Supplier Payment validation failed.', 422, ['payments' => 'Payment row ' . ($index + 1) . ': select a valid payment mode.']);
        }

        if (isset($seenMode[$mode])) {
            json_error('Supplier Payment validation failed.', 422, ['payments' => 'The same payment mode cannot be added twice.']);
        }
        $seenMode[$mode] = true;

        $accountId = sp_account_ref_id($raw['account_ref'] ?? '');
        $account = sp_account($branchId, $accountId);

        if ($mode === 1 && (int)$account['account_type'] !== 1) {
            json_error('Supplier Payment validation failed.', 422, ['payments' => 'Cash payment must use a Cash account.']);
        }
        if (in_array($mode, [2, 3, 4], true) && (int)$account['account_type'] !== 2) {
            json_error('Supplier Payment validation failed.', 422, ['payments' => 'UPI, Bank and Cheque must use a Bank account.']);
        }
        $amount = sp_amount($raw['amount'] ?? '', 'payments', 'Payment amount');
        $referenceNo = trim((string)($raw['reference_no'] ?? ''));
        $chequeNo = trim((string)($raw['cheque_no'] ?? ''));
        $chequeDate = null;

        if ($mode === 4) {
            if ($chequeNo === '') {
                json_error('Supplier Payment validation failed.', 422, ['payments' => 'Cheque No. is required for Cheque payment.']);
            }
            $chequeDate = sp_date($raw['cheque_date'] ?? '', 'payments', 'Cheque Date');
        }

        $rows[] = [
            'mode' => $mode,
            'account_id' => $accountId,
            'account_name' => (string)$account['account_name'],
            'amount' => $amount,
            'reference_no' => $referenceNo === '' ? null : $referenceNo,
            'cheque_no' => $chequeNo === '' ? null : $chequeNo,
            'cheque_date' => $chequeDate,
        ];
    }

    if ($rows === []) {
        json_error('Supplier Payment validation failed.', 422, ['payments' => 'Enter a payment amount.']);
    }

    return $rows;
}

function sp_payment_record(int $branchId, int $paymentId): array
{
    $stmt = db()->prepare(
        'SELECT
            sp.id,
            sp.branch_id,
            sp.supplier_id,
            sp.payment_no,
            sp.payment_date,
            sp.payment_for,
            sp.target_purchase_id,
            sp.status,
            sp.created_at,
            sp.updated_at,
            s.supplier_code,
            s.supplier_name,
            COALESCE(t.total_amount,0) AS total_amount,
            COALESCE(a.settlement_discount_total,0) AS settlement_discount_total
         FROM supplier_payments sp
         INNER JOIN suppliers s
           ON s.id=sp.supplier_id
          AND s.branch_id=sp.branch_id
         LEFT JOIN (
             SELECT supplier_payment_id,SUM(amount) AS total_amount
             FROM supplier_payment_splits
             GROUP BY supplier_payment_id
         ) t ON t.supplier_payment_id=sp.id
         LEFT JOIN (
             SELECT
                supplier_payment_id,
                SUM(COALESCE(settlement_discount_amount,0)) AS settlement_discount_total
             FROM supplier_payment_allocations
             GROUP BY supplier_payment_id
         ) a ON a.supplier_payment_id=sp.id
         WHERE sp.id=:id
           AND sp.branch_id=:branch_id
         LIMIT 1'
    );
    $stmt->execute([
        ':id' => $paymentId,
        ':branch_id' => $branchId,
    ]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        json_error('Supplier Payment not found.', 404);
    }

    $splitStmt = db()->prepare(
        'SELECT
            sps.id,
            sps.payment_mode,
            sps.account_id,
            sps.amount,
            sps.reference_no,
            sps.cheque_no,
            sps.cheque_date,
            a.account_code,
            a.account_name,
            a.bank_name,
            a.upi_id
         FROM supplier_payment_splits sps
         INNER JOIN accounts a ON a.id=sps.account_id
         WHERE sps.supplier_payment_id=:payment_id
         ORDER BY sps.id'
    );
    $splitStmt->execute([':payment_id' => $paymentId]);

    $splits = [];
    foreach ($splitStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $splits[] = [
            'mode' => (int)$row['payment_mode'],
            'mode_label' => [1=>'Cash',2=>'UPI',3=>'Bank',4=>'Cheque'][(int)$row['payment_mode']] ?? 'Payment',
            'account_ref' => encryptReference('account', (int)$row['account_id']),
            'account_code' => (string)$row['account_code'],
            'account_name' => (string)$row['account_name'],
            'bank_name' => (string)($row['bank_name'] ?? ''),
            'upi_id' => (string)($row['upi_id'] ?? ''),
            'amount' => round((float)$row['amount'], 2),
            'reference_no' => (string)($row['reference_no'] ?? ''),
            'cheque_no' => (string)($row['cheque_no'] ?? ''),
            'cheque_date' => $row['cheque_date'],
        ];
    }

    $allocationStmt = db()->prepare(
        'SELECT
            spa.id,
            spa.allocation_type,
            spa.purchase_id,
            spa.amount,
            COALESCE(spa.settlement_discount_amount,0) AS settlement_discount_amount,
            p.purchase_no,
            p.supplier_invoice_no,
            p.purchase_date
         FROM supplier_payment_allocations spa
         LEFT JOIN purchases p ON p.id=spa.purchase_id
         WHERE spa.supplier_payment_id=:payment_id
         ORDER BY spa.id'
    );
    $allocationStmt->execute([':payment_id' => $paymentId]);

    $allocations = [];
    foreach ($allocationStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $amount = round((float)$row['amount'], 2);
        $discount = round((float)$row['settlement_discount_amount'], 2);
        $allocations[] = [
            'type' => (int)$row['allocation_type'],
            'type_label' => (int)$row['allocation_type'] === 1 ? 'Opening Balance' : 'Purchase Invoice',
            'purchase_ref' => $row['purchase_id'] === null ? '' : encryptReference('purchase', (int)$row['purchase_id']),
            'purchase_no' => (string)($row['purchase_no'] ?? ''),
            'supplier_invoice_no' => (string)($row['supplier_invoice_no'] ?? ''),
            'purchase_date' => $row['purchase_date'],
            'amount' => $amount,
            'settlement_discount_amount' => $discount,
            'total_settlement' => round($amount + $discount, 2),
        ];
    }

    $paymentAmount = round((float)$payment['total_amount'], 2);
    $discountTotal = round((float)$payment['settlement_discount_total'], 2);

    return [
        'ref' => encryptReference('supplier_payment', (int)$payment['id']),
        'payment_no' => (string)$payment['payment_no'],
        'payment_date' => (string)$payment['payment_date'],
        'payment_for' => (int)$payment['payment_for'],
        'target_purchase_ref' => $payment['target_purchase_id'] === null ? '' : encryptReference('purchase', (int)$payment['target_purchase_id']),
        'supplier_ref' => encryptReference('supplier', (int)$payment['supplier_id']),
        'supplier_code' => (string)$payment['supplier_code'],
        'supplier_name' => (string)$payment['supplier_name'],
        'status' => (int)$payment['status'],
        'status_label' => (int)$payment['status'] === 1 ? 'Posted' : 'Cancelled',
        'total_amount' => $paymentAmount,
        'settlement_discount_total' => $discountTotal,
        'total_settlement' => round($paymentAmount + $discountTotal, 2),
        'created_at' => (string)$payment['created_at'],
        'updated_at' => (string)$payment['updated_at'],
        'splits' => $splits,
        'allocations' => $allocations,
    ];
}






function sp_lock_supplier_purchases(PDO $pdo, int $branchId, int $supplierId): void
{
    $stmt = $pdo->prepare(
        'SELECT id
         FROM purchases
         WHERE branch_id=:branch_id
           AND supplier_id=:supplier_id
           AND status=1
         ORDER BY id
         FOR UPDATE'
    );
    $stmt->execute([
        ':branch_id' => $branchId,
        ':supplier_id' => $supplierId,
    ]);
    $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function sp_validate_target(
    PDO $pdo,
    int $branchId,
    int $supplierId,
    int $paymentFor,
    int $purchaseId,
    float $paymentTotal,
    float $settlementDiscount
): array {
    $openingOutstanding = sp_opening_outstanding($pdo, $branchId, $supplierId);
    $invoices = sp_invoice_outstanding($pdo, $branchId, $supplierId);

    $invoiceMap = [];
    $purchaseOutstanding = 0.0;
    foreach ($invoices as $invoice) {
        $invoiceMap[(int)$invoice['id']] = $invoice;
        $purchaseOutstanding += (float)$invoice['balance_amount'];
    }

    $purchaseOutstanding = round($purchaseOutstanding, 2);
    $totalOutstanding = round($openingOutstanding + $purchaseOutstanding, 2);
    $totalSettlement = round($paymentTotal + $settlementDiscount, 2);

    if ($settlementDiscount > 0.009 && $paymentTotal <= 0.009) {
        json_error('Supplier Payment validation failed.', 422, [
            'settlement_discount' => 'Settlement Discount requires an actual payment amount.',
        ]);
    }

    if ($paymentFor === 1) {
        if ($settlementDiscount > 0.009) {
            json_error('Supplier Payment validation failed.', 422, [
                'settlement_discount' => 'Settlement Discount can be applied only to a Purchase Invoice, not Opening Balance.',
            ]);
        }
        if ($openingOutstanding <= 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'payment_for' => 'This supplier has no Opening Payable balance.',
            ]);
        }
        if ($paymentTotal > $openingOutstanding + 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'payments' => 'Payment cannot exceed Opening Balance outstanding of ₹' . number_format($openingOutstanding, 2, '.', ',') . '.',
            ]);
        }
    } elseif ($paymentFor === 2) {
        if ($totalOutstanding <= 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'payment_for' => 'This supplier has no outstanding payable.',
            ]);
        }
        if ($totalSettlement > $totalOutstanding + 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'settlement_discount' => 'Payment + Settlement Discount cannot exceed Total Outstanding of ₹' . number_format($totalOutstanding, 2, '.', ',') . '.',
            ]);
        }
    } elseif ($paymentFor === 3) {
        if (!isset($invoiceMap[$purchaseId])) {
            json_error('Supplier Payment validation failed.', 409, [
                'purchase_ref' => 'Selected Purchase Invoice is already paid, deleted or does not belong to this Supplier.',
            ]);
        }
        $invoiceBalance = (float)$invoiceMap[$purchaseId]['balance_amount'];
        if ($totalSettlement > $invoiceBalance + 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'settlement_discount' => 'Payment + Settlement Discount cannot exceed selected invoice balance of ₹' . number_format($invoiceBalance, 2, '.', ',') . '.',
            ]);
        }
    }

    return [
        'opening_outstanding' => $openingOutstanding,
        'purchase_outstanding' => $purchaseOutstanding,
        'total_outstanding' => $totalOutstanding,
        'invoices' => $invoices,
    ];
}



function sp_insert_splits(
    PDO $pdo,
    int $branchId,
    int $paymentId,
    string $paymentDate,
    int $userId,
    array $splits
): void {
    $splitStmt = $pdo->prepare(
        'INSERT INTO supplier_payment_splits
         (
            supplier_payment_id,
            payment_mode,
            account_id,
            amount,
            reference_no,
            cheque_no,
            cheque_date,
            created_at
         )
         VALUES
         (
            :supplier_payment_id,
            :payment_mode,
            :account_id,
            :amount,
            :reference_no,
            :cheque_no,
            :cheque_date,
            NOW()
         )'
    );

    $accountStmt = $pdo->prepare(
        'INSERT INTO account_transactions
         (
            branch_id,
            account_id,
            transaction_type,
            reference_type,
            reference_id,
            transaction_date,
            amount,
            created_by,
            created_at
         )
         VALUES
         (
            :branch_id,
            :account_id,
            2,
            \'supplier_payment_split\',
            :reference_id,
            :transaction_date,
            :amount,
            :created_by,
            NOW()
         )'
    );

    foreach ($splits as $split) {
        $splitStmt->execute([
            ':supplier_payment_id' => $paymentId,
            ':payment_mode' => $split['mode'],
            ':account_id' => $split['account_id'],
            ':amount' => $split['amount'],
            ':reference_no' => $split['reference_no'],
            ':cheque_no' => $split['cheque_no'],
            ':cheque_date' => $split['cheque_date'],
        ]);

        $splitId = (int)$pdo->lastInsertId();

        $accountStmt->execute([
            ':branch_id' => $branchId,
            ':account_id' => $split['account_id'],
            ':reference_id' => $splitId,
            ':transaction_date' => $paymentDate,
            ':amount' => $split['amount'],
            ':created_by' => $userId,
        ]);
    }
}

function sp_insert_allocations(
    PDO $pdo,
    int $paymentId,
    int $paymentFor,
    int $purchaseId,
    float $paymentTotal,
    float $settlementDiscount,
    float $openingOutstanding,
    array $invoices
): void {
    $insert = $pdo->prepare(
        'INSERT INTO supplier_payment_allocations
         (supplier_payment_id,allocation_type,purchase_id,amount,settlement_discount_amount,created_at)
         VALUES (:supplier_payment_id,:allocation_type,:purchase_id,:amount,:settlement_discount_amount,NOW())'
    );

    if ($paymentFor === 1) {
        $insert->execute([
            ':supplier_payment_id' => $paymentId,
            ':allocation_type' => 1,
            ':purchase_id' => null,
            ':amount' => $paymentTotal,
            ':settlement_discount_amount' => 0,
        ]);
        return;
    }

    if ($paymentFor === 3) {
        $invoice = null;
        foreach ($invoices as $row) {
            if ((int)$row['id'] === $purchaseId) { $invoice = $row; break; }
        }
        if (!$invoice) json_error('Selected Purchase Invoice is no longer outstanding.', 409);
        if ($paymentTotal + $settlementDiscount > (float)$invoice['balance_amount'] + 0.009) {
            json_error('Supplier Payment settlement exceeds selected invoice outstanding.', 409);
        }
        $insert->execute([
            ':supplier_payment_id' => $paymentId,
            ':allocation_type' => 2,
            ':purchase_id' => $purchaseId,
            ':amount' => $paymentTotal,
            ':settlement_discount_amount' => $settlementDiscount,
        ]);
        return;
    }

    // Overall: money first; discount only on the final Purchase Invoice that received money.
    $remaining = $paymentTotal;
    $rows = [];
    $lastInvoiceIndex = null;

    if ($openingOutstanding > 0.009 && $remaining > 0.009) {
        $take = min($remaining, $openingOutstanding);
        $rows[] = [
            'allocation_type'=>1,'purchase_id'=>null,'amount'=>round($take,2),'discount'=>0.0,
            'invoice_balance'=>null,'invoice_label'=>'Opening Balance'
        ];
        $remaining = round($remaining - $take, 2);
    }

    foreach ($invoices as $invoice) {
        if ($remaining <= 0.009) break;
        $balance = (float)$invoice['balance_amount'];
        if ($balance <= 0.009) continue;
        $take = min($remaining, $balance);
        $rows[] = [
            'allocation_type'=>2,'purchase_id'=>(int)$invoice['id'],'amount'=>round($take,2),'discount'=>0.0,
            'invoice_balance'=>round($balance,2),'invoice_label'=>(string)$invoice['purchase_no']
        ];
        $lastInvoiceIndex = count($rows)-1;
        $remaining = round($remaining - $take, 2);
    }

    if ($remaining > 0.009) {
        json_error('Supplier Payment allocation could not be completed. Reload balances and try again.', 409);
    }

    if ($settlementDiscount > 0.009) {
        if ($lastInvoiceIndex === null) {
            json_error('Supplier Payment validation failed.', 409, [
                'settlement_discount' => 'Overall Settlement Discount requires the payment to reach a Purchase Invoice. The current payment is fully used against Opening Balance.',
            ]);
        }
        $last = $rows[$lastInvoiceIndex];
        $capacity = round((float)$last['invoice_balance'] - (float)$last['amount'], 2);
        if ($capacity <= 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'settlement_discount' => 'The final invoice receiving payment is already fully paid. Reduce Payment Amount before entering Settlement Discount.',
            ]);
        }
        if ($settlementDiscount > $capacity + 0.009) {
            json_error('Supplier Payment validation failed.', 409, [
                'settlement_discount' => 'Settlement Discount cannot exceed the remaining ₹' . number_format($capacity, 2, '.', ',') . ' of ' . $last['invoice_label'] . '.',
            ]);
        }
        $rows[$lastInvoiceIndex]['discount'] = $settlementDiscount;
    }

    foreach ($rows as $row) {
        $insert->execute([
            ':supplier_payment_id'=>$paymentId,
            ':allocation_type'=>$row['allocation_type'],
            ':purchase_id'=>$row['purchase_id'],
            ':amount'=>$row['amount'],
            ':settlement_discount_amount'=>$row['discount'],
        ]);
    }
}



/** Reverse supplier cash/bank postings exactly once, checking all originals first.
 * Old split rows must survive cancellation/replacement: account ledger reversal
 * reference_id always points to their original immutable split ID. */
function sp_reverse_current_splits(
    PDO $pdo,
    int $branchId,
    int $paymentId,
    string $transactionDate,
    int $userId,
    string $referenceType
): array {
    if (!in_array($referenceType, ['supplier_payment_edit_reversal','supplier_payment_delete_reversal'], true)) {
        json_error('Unknown supplier payment reversal type.', 409);
    }
    $splitStmt = $pdo->prepare(
        'SELECT id,account_id,amount FROM supplier_payment_splits
         WHERE supplier_payment_id=:payment_id ORDER BY id FOR UPDATE'
    );
    $splitStmt->execute([':payment_id'=>$paymentId]);
    $splits = $splitStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$splits) json_error('Supplier payment has no saved payment splits. Reconcile before editing or cancelling.',409);
    $total=0.;
    foreach ($splits as $split) {
        $amount=round((float)$split['amount'],2);
        if ($amount <= 0.) json_error('Supplier payment has an invalid split amount.',409);
        $total=round($total+$amount,2);
        $posted=$pdo->prepare(
            "SELECT id,account_id,transaction_type,amount FROM account_transactions
             WHERE branch_id=? AND reference_type='supplier_payment_split' AND reference_id=? FOR UPDATE"
        );
        $posted->execute([$branchId,(int)$split['id']]);
        $orig=$posted->fetchAll(PDO::FETCH_ASSOC);
        if (count($orig)!==1 || (int)$orig[0]['account_id']!==(int)$split['account_id']
            || (int)$orig[0]['transaction_type']!==2 || abs((float)$orig[0]['amount']-$amount)>.005) {
            json_error('Supplier cash/bank posting is missing or mismatched. Reconcile before editing or cancelling.',409);
        }
        $prior=$pdo->prepare(
            "SELECT id FROM account_transactions WHERE branch_id=?
             AND reference_type IN ('supplier_payment_edit_reversal','supplier_payment_delete_reversal')
             AND reference_id=? LIMIT 1 FOR UPDATE"
        );
        $prior->execute([$branchId,(int)$split['id']]);
        if ($prior->fetchColumn()) json_error('This supplier payment has already been reversed.',409);
    }
    $allocStmt=$pdo->prepare(
        'SELECT allocation_type,purchase_id,amount,settlement_discount_amount
         FROM supplier_payment_allocations WHERE supplier_payment_id=? FOR UPDATE'
    );
    $allocStmt->execute([$paymentId]);
    $allocations=$allocStmt->fetchAll(PDO::FETCH_ASSOC);
    $paymentOwner=$pdo->prepare('SELECT supplier_id FROM supplier_payments WHERE id=? AND branch_id=? FOR UPDATE');
    $paymentOwner->execute([$paymentId,$branchId]);
    $supplierId=(int)$paymentOwner->fetchColumn();
    if ($supplierId <= 0) json_error('Supplier payment owner is missing. Manual reconciliation required.',409);
    $purchaseOwner=$pdo->prepare('SELECT id FROM purchases WHERE id=? AND branch_id=? AND supplier_id=? AND status=1 FOR UPDATE');
    $allocated=0.;
    foreach($allocations as $a){
        if(!in_array((int)$a['allocation_type'],[1,2],true) ||
           ((int)$a['allocation_type']===1 && $a['purchase_id']!==null) ||
           ((int)$a['allocation_type']===2 && $a['purchase_id']===null) ||
           (float)$a['amount'] < 0. || (float)$a['settlement_discount_amount'] < 0.) {
            json_error('Supplier payment allocations are invalid. Reconcile before editing or cancelling.',409);
        }
        if ((int)$a['allocation_type']===2) {
            $purchaseOwner->execute([(int)$a['purchase_id'],$branchId,$supplierId]);
            if (!$purchaseOwner->fetchColumn())
                json_error('Supplier payment has an allocation to a missing, cancelled or other-supplier purchase.',409);
        }
        $allocated=round($allocated+(float)$a['amount'],2);
    }
    if (abs($allocated-$total)>.005) {
        json_error('Supplier payment splits do not match allocated cash. Reconcile before editing or cancelling.',409);
    }
    $reverse=$pdo->prepare(
        'INSERT INTO account_transactions
         (branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at)
         VALUES (?,?,1,?,?,?,?,?,NOW())'
    );
    foreach($splits as $split){
        $reverse->execute([$branchId,(int)$split['account_id'],$referenceType,(int)$split['id'],
                           $transactionDate,round((float)$split['amount'],2),$userId]);
    }
    return $splits;
}

$method = request_method();

if ($method === 'GET' && isset($_GET['options'])) {
    $access = require_permission('supplier-payment-list.php', ACTION_VIEW);
    $context = sp_context($access['user']);

    json_success('Supplier Payment options loaded.', [
        'branch' => $context,
        'allowed_actions' => $access['actions'],
        'options' => sp_options(db(), $context['branch_id']),
    ]);
}

if ($method === 'GET' && isset($_GET['outstanding'])) {
    $access = require_permission('supplier-payment-list.php', ACTION_VIEW);
    $context = sp_context($access['user']);
    $supplierId = sp_supplier_ref_id($_GET['supplier_ref'] ?? '');

    $excludePaymentId = 0;
    $excludeRef = trim((string)($_GET['exclude_payment_ref'] ?? ''));

    if ($excludeRef !== '') {
        $excludePaymentId = sp_ref_id($excludeRef);
        $verify=db()->prepare('SELECT id FROM supplier_payments WHERE id=? AND branch_id=? AND supplier_id=? AND status=1');
        $verify->execute([$excludePaymentId,$context['branch_id'],$supplierId]);
        if (!$verify->fetchColumn()) {
            json_error('Only an active payment from this Supplier can be excluded in edit preview.',409);
        }
    }

    json_success('Supplier outstanding loaded.', [
        'outstanding' => sp_supplier_outstanding(
            db(),
            $context['branch_id'],
            $supplierId,
            $excludePaymentId
        ),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['ref'])) {
    $access = require_permission('supplier-payment-list.php', ACTION_VIEW);
    $context = sp_context($access['user']);
    $paymentId = sp_ref_id($_GET['ref']);

    json_success('Supplier Payment loaded.', [
        'payment' => sp_payment_record($context['branch_id'], $paymentId),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['datatable'])) {
    $access = require_permission('supplier-payment-list.php', ACTION_VIEW);
    $context = sp_context($access['user']);
    $branchId = $context['branch_id'];

    $draw = max(0, (int)($_GET['draw'] ?? 0));
    $start = max(0, (int)($_GET['start'] ?? 0));
    $lengthRaw = (int)($_GET['length'] ?? 10);
    $length = $lengthRaw < 0 ? 100000 : max(1, min(100000, $lengthRaw));
    $search = trim((string)($_GET['search']['value'] ?? ''));
    $statusRaw = trim((string)($_GET['status'] ?? ''));
    $supplierRef = trim((string)($_GET['supplier_ref'] ?? ''));
    $dateFrom = trim((string)($_GET['date_from'] ?? ''));
    $dateTo = trim((string)($_GET['date_to'] ?? ''));

    $where = ['sp.branch_id=:branch_id'];
    $params = [':branch_id' => $branchId];

    if ($search !== '') {
        $where[] = '(sp.payment_no LIKE :s1 OR s.supplier_code LIKE :s2 OR s.supplier_name LIKE :s3)';
        $params[':s1'] = '%' . $search . '%';
        $params[':s2'] = '%' . $search . '%';
        $params[':s3'] = '%' . $search . '%';
    }

    if ($statusRaw !== '') {
        $status = (int)$statusRaw;
        if (in_array($status, [0, 1], true)) {
            $where[] = 'sp.status=:status';
            $params[':status'] = $status;
        }
    }

    if ($supplierRef !== '') {
        $supplierId = sp_supplier_ref_id($supplierRef);
        $where[] = 'sp.supplier_id=:supplier_id';
        $params[':supplier_id'] = $supplierId;
    }

    if ($dateFrom !== '') {
        $where[] = 'sp.payment_date>=:date_from';
        $params[':date_from'] = sp_date($dateFrom, 'date_from', 'From Date');
    }

    if ($dateTo !== '') {
        $where[] = 'sp.payment_date<=:date_to';
        $params[':date_to'] = sp_date($dateTo, 'date_to', 'To Date');
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $totalStmt = db()->prepare('SELECT COUNT(*) FROM supplier_payments WHERE branch_id=:branch_id');
    $totalStmt->execute([':branch_id' => $branchId]);
    $recordsTotal = (int)$totalStmt->fetchColumn();

    $filteredStmt = db()->prepare(
        'SELECT COUNT(*)
         FROM supplier_payments sp
         INNER JOIN suppliers s ON s.id=sp.supplier_id AND s.branch_id=sp.branch_id' . $whereSql
    );
    $filteredStmt->execute($params);
    $recordsFiltered = (int)$filteredStmt->fetchColumn();

    $sql =
        'SELECT sp.id,sp.payment_no,sp.payment_date,sp.status,
                s.supplier_code,s.supplier_name,
                COALESCE(t.total_amount,0) AS total_amount,
                COALESCE(a.settlement_discount_total,0) AS settlement_discount_total,
                COALESCE(a.allocation_count,0) AS allocation_count
         FROM supplier_payments sp
         INNER JOIN suppliers s ON s.id=sp.supplier_id AND s.branch_id=sp.branch_id
         LEFT JOIN (
             SELECT supplier_payment_id,SUM(amount) AS total_amount
             FROM supplier_payment_splits
             GROUP BY supplier_payment_id
         ) t ON t.supplier_payment_id=sp.id
         LEFT JOIN (
             SELECT
                supplier_payment_id,
                COUNT(*) AS allocation_count,
                SUM(COALESCE(settlement_discount_amount,0)) AS settlement_discount_total
             FROM supplier_payment_allocations
             GROUP BY supplier_payment_id
         ) a ON a.supplier_payment_id=sp.id' .
         $whereSql .
        ' ORDER BY sp.payment_date DESC,sp.id DESC
          LIMIT ' . (int)$length . ' OFFSET ' . (int)$start;

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'ref' => encryptReference('supplier_payment', (int)$row['id']),
            'payment_no' => (string)$row['payment_no'],
            'payment_date' => (string)$row['payment_date'],
            'supplier_code' => (string)$row['supplier_code'],
            'supplier_name' => (string)$row['supplier_name'],
            'total_amount' => round((float)$row['total_amount'], 2),
            'settlement_discount_total' => round((float)$row['settlement_discount_total'], 2),
            'total_settlement' => round((float)$row['total_amount'] + (float)$row['settlement_discount_total'], 2),
            'allocation_count' => (int)$row['allocation_count'],
            'status' => (int)$row['status'],
        ];
    }

    $summaryStmt = db()->prepare(
        'SELECT
            COUNT(*) AS payment_count,
            COALESCE(SUM(CASE WHEN sp.status=1 THEN COALESCE(t.total_amount,0) ELSE 0 END),0) AS posted_amount,
            COALESCE(SUM(CASE WHEN sp.status=1 THEN COALESCE(a.settlement_discount_total,0) ELSE 0 END),0) AS settlement_discount_amount,
            COALESCE(SUM(CASE WHEN sp.status=1 AND sp.payment_date=CURDATE() THEN COALESCE(t.total_amount,0) ELSE 0 END),0) AS today_amount,
            COALESCE(SUM(CASE WHEN sp.status=1 AND YEAR(sp.payment_date)=YEAR(CURDATE()) AND MONTH(sp.payment_date)=MONTH(CURDATE()) THEN COALESCE(t.total_amount,0) ELSE 0 END),0) AS month_amount
         FROM supplier_payments sp
         LEFT JOIN (
             SELECT supplier_payment_id,SUM(amount) AS total_amount
             FROM supplier_payment_splits
             GROUP BY supplier_payment_id
         ) t ON t.supplier_payment_id=sp.id
         LEFT JOIN (
             SELECT supplier_payment_id,SUM(COALESCE(settlement_discount_amount,0)) AS settlement_discount_total
             FROM supplier_payment_allocations
             GROUP BY supplier_payment_id
         ) a ON a.supplier_payment_id=sp.id
         WHERE sp.branch_id=:branch_id'
    );
    $summaryStmt->execute([':branch_id' => $branchId]);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    json_success('Supplier Payments loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ],
        'summary' => [
            'payment_count' => (int)($summary['payment_count'] ?? 0),
            'posted_amount' => round((float)($summary['posted_amount'] ?? 0), 2),
            'settlement_discount_amount' => round((float)($summary['settlement_discount_amount'] ?? 0), 2),
            'today_amount' => round((float)($summary['today_amount'] ?? 0), 2),
            'month_amount' => round((float)($summary['month_amount'] ?? 0), 2),
        ],
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'POST' || $method === 'PUT') {
    $isUpdate = $method === 'PUT';

    $access = require_permission(
        'supplier-payment-list.php',
        $isUpdate ? ACTION_UPDATE : ACTION_MAKE_PAYMENT
    );

    $context = sp_context($access['user']);
    $branchId = $context['branch_id'];
    $userId = (int)$access['user']['id'];
    $data = request_data();

    $paymentId = $isUpdate
        ? sp_ref_id($data['ref'] ?? '')
        : 0;

    $supplierId = sp_supplier_ref_id($data['supplier_ref'] ?? '');
    $paymentDate = sp_date(
        $data['payment_date'] ?? '',
        'payment_date',
        'Payment Date'
    );

    $paymentFor = (int)($data['payment_for'] ?? 0);

    if (!in_array($paymentFor, [1, 2, 3], true)) {
        json_error('Supplier Payment validation failed.', 422, [
            'payment_for' => 'Select Opening Balance, Overall or Particular Invoice.',
        ]);
    }

    $rawSplits = is_array($data['payments'] ?? null)
        ? $data['payments']
        : [];

    $splits = sp_clean_splits($branchId, $rawSplits);
    $paymentTotal = round(array_sum(array_column($splits, 'amount')), 2);
    $settlementDiscount = sp_nonnegative_amount(
        $data['settlement_discount'] ?? 0,
        'settlement_discount',
        'Settlement Discount'
    );

    if ($paymentTotal <= 0) {
        json_error('Supplier Payment validation failed.', 422, [
            'payments' => 'Payment total must be greater than zero.',
        ]);
    }

    $purchaseId = 0;

    if ($paymentFor === 3) {
        $purchaseId = sp_purchase_ref_id($data['purchase_ref'] ?? '');
    }

    $pdo = db();
    $oldAudit = null;
    $paymentNo = '';

    try {
        $pdo->beginTransaction();
        // Consistent lock order with other money operations prevents double allocation.
        $branchLock = $pdo->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');
        $branchLock->execute([$branchId]);
        if (!$branchLock->fetchColumn()) json_error('Branch is unavailable.',403);

        if ($isUpdate) {
            $oldStmt = $pdo->prepare(
                'SELECT *
                 FROM supplier_payments
                 WHERE id=:id
                   AND branch_id=:branch_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $oldStmt->execute([
                ':id' => $paymentId,
                ':branch_id' => $branchId,
            ]);
            $oldPayment = $oldStmt->fetch(PDO::FETCH_ASSOC);

            if (!$oldPayment) {
                json_error('Supplier Payment not found.', 404);
            }

            if ((int)$oldPayment['status'] !== 1) {
                json_error(
                    'Cancelled or replaced Supplier Payment cannot be edited.',
                    409
                );
            }

            if ((int)$oldPayment['supplier_id'] !== $supplierId) {
                json_error('Changing the Supplier on a posted payment is not permitted. Use a controlled reconciliation.',409);
            }
            $oldAudit = [
                'replaced_payment_id' => $paymentId,
                'payment_no' => (string)$oldPayment['payment_no'],
                'supplier_id' => (int)$oldPayment['supplier_id'],
                'payment_date' => (string)$oldPayment['payment_date'],
                'payment_for' => (int)$oldPayment['payment_for'],
                'target_purchase_id' => $oldPayment['target_purchase_id'] === null
                    ? null
                    : (int)$oldPayment['target_purchase_id'],
            ];

            // Keep original payment splits/allocations for historical audit.
            // Only its posted status changes; live outstanding calculations ignore it.
            $pdo->prepare(
                'UPDATE supplier_payments SET status=0,updated_by=?,updated_at=NOW()
                 WHERE id=? AND branch_id=? AND status=1'
            )->execute([$userId,$paymentId,$branchId]);
            sp_reverse_current_splits($pdo,$branchId,$paymentId,date('Y-m-d'),$userId,
                'supplier_payment_edit_reversal');
            // A correction is a NEW posted document with its own ID and number.
            $paymentNo=sp_number($pdo,$branchId);
        } else {
            $paymentNo=sp_number($pdo,$branchId);
        }

        /*
         * Lock supplier and all active purchases so another payment cannot
         * allocate against the same balances at the same time.
         */
        sp_supplier($branchId, $supplierId, true, true);
        sp_lock_supplier_purchases($pdo, $branchId, $supplierId);

        $target = sp_validate_target(
            $pdo,
            $branchId,
            $supplierId,
            $paymentFor,
            $purchaseId,
            $paymentTotal,
            $settlementDiscount
        );

        $headerStmt = $pdo->prepare(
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
                :payment_for,
                :target_purchase_id,
                1,
                :created_by,
                :updated_by,
                NOW(),
                NOW()
             )'
        );

        $headerStmt->execute([
            ':branch_id' => $branchId,
            ':supplier_id' => $supplierId,
            ':payment_no' => $paymentNo,
            ':payment_date' => $paymentDate,
            ':payment_for' => $paymentFor,
            ':target_purchase_id' => $paymentFor === 3 ? $purchaseId : null,
            ':created_by' => $userId,
            ':updated_by' => $userId,
        ]);

        $paymentId = (int)$pdo->lastInsertId();

        sp_insert_splits(
            $pdo,
            $branchId,
            $paymentId,
            $paymentDate,
            $userId,
            $splits
        );

        sp_insert_allocations(
            $pdo,
            $paymentId,
            $paymentFor,
            $purchaseId,
            $paymentTotal,
            $settlementDiscount,
            (float)$target['opening_outstanding'],
            $target['invoices']
        );

        $pdo->commit();

        audit_log(
            $userId,
            $isUpdate ? ACTION_UPDATE : ACTION_MAKE_PAYMENT,
            [
                'company_id' => $context['company_id'],
                'branch_id' => $branchId,
                'menu_id' => (int)$access['menu']['id'],
                'record_id' => $paymentId,
                'old_data' => $oldAudit,
                'new_data' => [
                    'payment_no' => $paymentNo,
                    'replaces_payment_id' => $isUpdate ? (int)$oldAudit['replaced_payment_id'] : null,
                    'supplier_id' => $supplierId,
                    'payment_date' => $paymentDate,
                    'payment_for' => $paymentFor,
                    'target_purchase_id' => $paymentFor === 3
                        ? $purchaseId
                        : null,
                    'amount' => $paymentTotal,
                    'settlement_discount' => $settlementDiscount,
                    'total_settlement' => round($paymentTotal + $settlementDiscount, 2),
                ],
            ]
        );

        json_success(
            $isUpdate
                ? 'Supplier Payment corrected: previous payment cancelled and new replacement posted.'
                : 'Supplier Payment posted successfully.',
            [
                'payment' => sp_payment_record($branchId, $paymentId),
                'outstanding' => sp_supplier_outstanding(
                    db(),
                    $branchId,
                    $supplierId
                ),
            ]
        );
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if ($method === 'DELETE') {
    $access = require_permission(
        'supplier-payment-list.php',
        ACTION_DELETE
    );

    $context = sp_context($access['user']);
    $branchId = $context['branch_id'];
    $userId = (int)$access['user']['id'];
    $data = request_data();

    $paymentId = sp_ref_id($data['ref'] ?? '');
    $pdo = db();

    try {
        $pdo->beginTransaction();
        $branchLock = $pdo->prepare('SELECT id FROM branches WHERE id=? FOR UPDATE');
        $branchLock->execute([$branchId]);
        if (!$branchLock->fetchColumn()) json_error('Branch is unavailable.',403);

        $stmt = $pdo->prepare(
            'SELECT *
             FROM supplier_payments
             WHERE id=:id
               AND branch_id=:branch_id
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([
            ':id' => $paymentId,
            ':branch_id' => $branchId,
        ]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            json_error('Supplier Payment not found.', 404);
        }

        if ((int)$payment['status'] === 0) {
            $pdo->commit();

            json_success('Supplier Payment is already cancelled.', [
                'payment' => sp_payment_record($branchId, $paymentId),
            ]);
        }

        sp_reverse_current_splits(
            $pdo,
            $branchId,
            $paymentId,
            date('Y-m-d'),
            $userId,
            'supplier_payment_delete_reversal'
        );

        /*
         * Keep allocations/splits for audit history.
         * status=0 makes all live outstanding queries ignore this payment.
         */
        $pdo->prepare(
            'UPDATE supplier_payments
             SET status=0,updated_by=:updated_by,updated_at=NOW()
             WHERE id=:id AND branch_id=:branch_id'
        )->execute([
            ':updated_by' => $userId,
            ':id' => $paymentId,
            ':branch_id' => $branchId,
        ]);

        $pdo->commit();

        audit_log(
            $userId,
            ACTION_DELETE,
            [
                'company_id' => $context['company_id'],
                'branch_id' => $branchId,
                'menu_id' => (int)$access['menu']['id'],
                'record_id' => $paymentId,
                'old_data' => [
                    'payment_no' => $payment['payment_no'],
                    'supplier_id' => $payment['supplier_id'],
                    'payment_date' => $payment['payment_date'],
                    'status' => 1,
                ],
                'new_data' => [
                    'status' => 0,
                ],
            ]
        );

        json_success(
            'Supplier Payment cancelled, account entries reversed and outstanding recalculated. No physical refund was issued.',
            [
                'payment' => sp_payment_record($branchId, $paymentId),
                'outstanding' => sp_supplier_outstanding(
                    db(),
                    $branchId,
                    (int)$payment['supplier_id']
                ),
            ]
        );
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/*
 * Backward compatibility for older Cancel buttons.
 * It now performs the same safe soft-delete recalculation.
 */
if ($method === 'PATCH') {
    $data = request_data();

    if (strtolower(trim((string)($data['action'] ?? ''))) === 'cancel') {
        json_error(
            'Use Delete for Supplier Payment removal.',
            422
        );
    }
}

json_error('Unsupported request.', 405);
