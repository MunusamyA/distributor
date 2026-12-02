<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

if (!defined('ACTION_VIEW')) {
    define('ACTION_VIEW', 1);
}

const SUPPLIER_LEDGER_PERMISSION_PATH = 'supplier-ledger.php';

/*
 * Supplier Ledger is 100% LIVE.
 *
 * No supplier_ledger table is used.
 *
 * Accounting convention:
 *   CREDIT = Supplier payable increases
 *   DEBIT  = Supplier payable decreases
 *
 * Sources:
 *   Opening Payable           -> Credit
 *   Opening Advance           -> Debit
 *   Purchase                  -> Credit
 *   Supplier Payment          -> Debit
 *   Settlement Discount       -> Debit
 *   Purchase Return           -> Debit
 *   Return Refund Received    -> Credit
 *
 * Supplier Credit allocations / Payment allocations are matching records only.
 * They are NOT posted again to the ledger because that would double count.
 */

function sl_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('Supplier Ledger is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);

    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT
            b.id AS branch_id,
            b.company_id,
            b.branch_name,
            c.company_name
         FROM branches b
         INNER JOIN companies c
            ON c.id=b.company_id
         WHERE b.id=:branch_id
           AND b.status=1
           AND c.status=1
         LIMIT 1'
    );

    $stmt->execute([
        ':branch_id' => $branchId,
    ]);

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

function sl_optional_date($value, string $field): ?string
{
    $value = trim((string)($value ?? ''));

    if ($value === '') {
        return null;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    $errors = DateTime::getLastErrors();

    if (
        !$date ||
        (
            $errors !== false &&
            (
                (int)$errors['warning_count'] > 0 ||
                (int)$errors['error_count'] > 0
            )
        ) ||
        $date->format('Y-m-d') !== $value
    ) {
        json_error(
            'Enter a valid date.',
            422,
            [
                $field => 'Enter a valid date.',
            ]
        );
    }

    return $value;
}

function sl_supplier_id($value): int
{
    $value = trim((string)$value);

    if ($value === '') {
        json_error('Supplier reference is required.', 422);
    }

    try {
        $id = (int)decryptReference(
            $value,
            'supplier'
        );
    } catch (Throwable $e) {
        json_error('Invalid Supplier reference.', 422);
    }

    if ($id < 1) {
        json_error('Invalid Supplier reference.', 422);
    }

    return $id;
}

function sl_suppliers(int $branchId): array
{
    $stmt = db()->prepare(
        'SELECT
            id,
            supplier_code,
            supplier_name,
            mobile
         FROM suppliers
         WHERE branch_id=:branch_id
           AND status=1
         ORDER BY
            supplier_name,
            supplier_code,
            id'
    );

    $stmt->execute([
        ':branch_id' => $branchId,
    ]);

    $rows = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'ref' => encryptReference(
                'supplier',
                (int)$row['id']
            ),
            'supplier_code' =>
                (string)$row['supplier_code'],
            'supplier_name' =>
                (string)$row['supplier_name'],
            'mobile' =>
                (string)($row['mobile'] ?? ''),
        ];
    }

    return $rows;
}

function sl_supplier(
    PDO $pdo,
    int $branchId,
    int $supplierId
): array {
    $stmt = $pdo->prepare(
        'SELECT
            id,
            supplier_code,
            supplier_name,
            mobile,
            email,
            gstin,
            opening_balance,
            opening_balance_type,
            created_at,
            status
         FROM suppliers
         WHERE id=:supplier_id
           AND branch_id=:branch_id
         LIMIT 1'
    );

    $stmt->execute([
        ':supplier_id' => $supplierId,
        ':branch_id' => $branchId,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Supplier was not found in your branch.', 404);
    }

    $openingAmount =
        round(
            (float)$row['opening_balance'],
            2
        );

    $openingType =
        (int)$row['opening_balance_type'];

    /*
     * Signed balance:
     * +ve = Cr / Payable
     * -ve = Dr / Supplier Advance
     */
    $openingSigned =
        $openingType === 2
            ? -$openingAmount
            : $openingAmount;

    return [
        'id' => (int)$row['id'],
        'ref' => encryptReference(
            'supplier',
            (int)$row['id']
        ),
        'supplier_code' =>
            (string)$row['supplier_code'],
        'supplier_name' =>
            (string)$row['supplier_name'],
        'mobile' =>
            (string)($row['mobile'] ?? ''),
        'email' =>
            (string)($row['email'] ?? ''),
        'gstin' =>
            (string)($row['gstin'] ?? ''),
        'opening_balance' =>
            $openingAmount,
        'opening_balance_type' =>
            $openingType,
        'opening_balance_signed' =>
            round($openingSigned, 2),
        'opening_balance_label' =>
            $openingSigned > 0.009
                ? 'Cr'
                : (
                    $openingSigned < -0.009
                        ? 'Dr'
                        : 'Settled'
                ),
        'created_date' =>
            substr(
                (string)$row['created_at'],
                0,
                10
            ),
        'status' =>
            (int)$row['status'],
    ];
}

function sl_payment_mode_label(int $mode): string
{
    switch ($mode) {
        case 1:
            return 'Cash';
        case 2:
            return 'UPI';
        case 3:
            return 'Bank';
        case 4:
            return 'Cheque';
        default:
            return 'Payment';
    }
}

function sl_payment_for_label(int $paymentFor): string
{
    switch ($paymentFor) {
        case 1:
            return 'Opening Balance';
        case 3:
            return 'Particular Invoice';
        case 2:
        default:
            return 'Overall';
    }
}

function sl_refund_mode_label(int $mode): string
{
    switch ($mode) {
        case 1:
            return 'Cash Refund';
        case 2:
            return 'UPI Refund';
        case 3:
            return 'Bank Refund';
        case 4:
            return 'Cheque Refund';
        default:
            return 'Return Refund';
    }
}

function sl_transactions(
    PDO $pdo,
    int $branchId,
    int $supplierId
): array {
    $transactions = [];

    /* ========================================================
       PURCHASES
       Credit -> increases payable
    ======================================================== */
    $stmt = $pdo->prepare(
        'SELECT
            id,
            purchase_no,
            purchase_date,
            supplier_invoice_no,
            grand_total,
            created_at
         FROM purchases
         WHERE branch_id=:purchase_branch_id
           AND supplier_id=:purchase_supplier_id
           AND status=1
         ORDER BY purchase_date,id'
    );

    $stmt->execute([
        ':purchase_branch_id' => $branchId,
        ':purchase_supplier_id' => $supplierId,
    ]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $invoice =
            trim(
                (string)(
                    $row['supplier_invoice_no'] ?? ''
                )
            );

        $transactions[] = [
            'date' =>
                (string)$row['purchase_date'],
            'sort_time' =>
                (string)$row['created_at'],
            'sort_order' => 10,
            'sort_id' =>
                (int)$row['id'],
            'type_key' =>
                'purchase',
            'type_label' =>
                'Purchase',
            'reference' =>
                (string)$row['purchase_no'],
            'particulars' =>
                $invoice !== ''
                    ? 'Supplier Invoice: ' . $invoice
                    : 'Purchase Invoice',
            'debit' => 0.0,
            'credit' =>
                round(
                    (float)$row['grand_total'],
                    2
                ),
            'running_balance' => 0.0,
            'view_url' =>
                'purchase-view.php?ref='
                . rawurlencode(
                    encryptReference(
                        'purchase',
                        (int)$row['id']
                    )
                ),
        ];
    }

    /* ========================================================
       SUPPLIER PAYMENTS + SETTLEMENT DISCOUNT
       Debit -> decreases payable
    ======================================================== */
    $stmt = $pdo->prepare(
        'SELECT
            sp.id,
            sp.payment_no,
            sp.payment_date,
            sp.payment_for,
            sp.target_purchase_id,
            sp.created_at,
            COALESCE(ps.payment_amount,0) AS payment_amount,
            COALESCE(ps.mode_list,\'\') AS mode_list,
            COALESCE(ps.account_list,\'\') AS account_list,
            COALESCE(pa.discount_amount,0) AS discount_amount,
            tp.purchase_no AS target_purchase_no,
            tp.supplier_invoice_no AS target_invoice_no
         FROM supplier_payments sp

         LEFT JOIN (
            SELECT
                sps.supplier_payment_id,
                SUM(sps.amount) AS payment_amount,
                GROUP_CONCAT(
                    DISTINCT
                    CASE sps.payment_mode
                        WHEN 1 THEN \'Cash\'
                        WHEN 2 THEN \'UPI\'
                        WHEN 3 THEN \'Bank\'
                        WHEN 4 THEN \'Cheque\'
                        ELSE \'Payment\'
                    END
                    ORDER BY sps.payment_mode
                    SEPARATOR \', \'
                ) AS mode_list,
                GROUP_CONCAT(
                    DISTINCT a.account_name
                    ORDER BY a.account_name
                    SEPARATOR \', \'
                ) AS account_list
            FROM supplier_payment_splits sps
            LEFT JOIN accounts a
                ON a.id=sps.account_id
            GROUP BY sps.supplier_payment_id
         ) ps
            ON ps.supplier_payment_id=sp.id

         LEFT JOIN (
            SELECT
                spa.supplier_payment_id,
                SUM(
                    COALESCE(
                        spa.settlement_discount_amount,
                        0
                    )
                ) AS discount_amount
            FROM supplier_payment_allocations spa
            GROUP BY spa.supplier_payment_id
         ) pa
            ON pa.supplier_payment_id=sp.id

         LEFT JOIN purchases tp
            ON tp.id=sp.target_purchase_id

         WHERE sp.branch_id=:payment_branch_id
           AND sp.supplier_id=:payment_supplier_id
           AND sp.status=1

         ORDER BY
            sp.payment_date,
            sp.id'
    );

    $stmt->execute([
        ':payment_branch_id' => $branchId,
        ':payment_supplier_id' => $supplierId,
    ]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $paymentAmount =
            round(
                (float)$row['payment_amount'],
                2
            );

        $discountAmount =
            round(
                (float)$row['discount_amount'],
                2
            );

        $parts = [];

        $paymentFor =
            (int)$row['payment_for'];

        $parts[] =
            sl_payment_for_label(
                $paymentFor
            );

        if (
            $paymentFor === 3 &&
            !empty($row['target_purchase_no'])
        ) {
            $target =
                (string)$row['target_purchase_no'];

            if (
                trim(
                    (string)(
                        $row['target_invoice_no'] ?? ''
                    )
                ) !== ''
            ) {
                $target .=
                    ' / '
                    . (string)$row['target_invoice_no'];
            }

            $parts[] = $target;
        }

        if (
            trim(
                (string)$row['mode_list']
            ) !== ''
        ) {
            $parts[] =
                (string)$row['mode_list'];
        }

        if (
            trim(
                (string)$row['account_list']
            ) !== ''
        ) {
            $parts[] =
                (string)$row['account_list'];
        }

        $viewUrl =
            'supplier-payment-view.php?ref='
            . rawurlencode(
                encryptReference(
                    'supplier_payment',
                    (int)$row['id']
                )
            );

        if ($paymentAmount > 0.009) {
            $transactions[] = [
                'date' =>
                    (string)$row['payment_date'],
                'sort_time' =>
                    (string)$row['created_at'],
                'sort_order' => 30,
                'sort_id' =>
                    (int)$row['id'],
                'type_key' =>
                    'supplier_payment',
                'type_label' =>
                    'Supplier Payment',
                'reference' =>
                    (string)$row['payment_no'],
                'particulars' =>
                    implode(
                        ' · ',
                        $parts
                    ),
                'debit' =>
                    $paymentAmount,
                'credit' => 0.0,
                'running_balance' => 0.0,
                'view_url' =>
                    $viewUrl,
            ];
        }

        if ($discountAmount > 0.009) {
            $discountParts = [
                'Supplier Settlement Discount',
                sl_payment_for_label(
                    $paymentFor
                ),
            ];

            if (
                $paymentFor === 3 &&
                !empty(
                    $row['target_purchase_no']
                )
            ) {
                $discountParts[] =
                    (string)$row['target_purchase_no'];
            }

            $transactions[] = [
                'date' =>
                    (string)$row['payment_date'],
                'sort_time' =>
                    (string)$row['created_at'],
                'sort_order' => 31,
                'sort_id' =>
                    (int)$row['id'],
                'type_key' =>
                    'settlement_discount',
                'type_label' =>
                    'Settlement Discount',
                'reference' =>
                    (string)$row['payment_no'],
                'particulars' =>
                    implode(
                        ' · ',
                        $discountParts
                    ),
                'debit' =>
                    $discountAmount,
                'credit' => 0.0,
                'running_balance' => 0.0,
                'view_url' =>
                    $viewUrl,
            ];
        }
    }

    /* ========================================================
       PURCHASE RETURNS
       Debit -> supplier owes value / payable reduces
    ======================================================== */
    $stmt = $pdo->prepare(
        'SELECT
            pr.id,
            pr.return_no,
            pr.return_date,
            pr.grand_total,
            pr.store_credit_amount,
            pr.created_at,
            p.purchase_no,
            p.supplier_invoice_no,
            COALESCE(rr.refund_total,0) AS refund_total
         FROM purchase_returns pr
         INNER JOIN purchases p
            ON p.id=pr.purchase_id
         LEFT JOIN (
            SELECT
                purchase_return_id,
                SUM(amount) AS refund_total
            FROM purchase_return_refunds
            GROUP BY purchase_return_id
         ) rr
            ON rr.purchase_return_id=pr.id
         WHERE pr.branch_id=:return_branch_id
           AND p.supplier_id=:return_supplier_id
           AND pr.status=1
         ORDER BY
            pr.return_date,
            pr.id'
    );

    $stmt->execute([
        ':return_branch_id' => $branchId,
        ':return_supplier_id' => $supplierId,
    ]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $refund =
            round(
                (float)$row['refund_total'],
                2
            );

        $credit =
            round(
                (float)$row['store_credit_amount'],
                2
            );

        $returnTotal =
            round(
                (float)$row['grand_total'],
                2
            );

        $pending =
            max(
                0.0,
                round(
                    $returnTotal
                    - $refund
                    - $credit,
                    2
                )
            );

        $statusLabel =
            ($refund + $credit) <= 0.009
                ? 'Pending Settlement'
                : (
                    $pending <= 0.009
                        ? 'Settled'
                        : 'Partially Settled'
                );

        $parts = [
            'Against '
            . (string)$row['purchase_no'],
        ];

        if (
            trim(
                (string)(
                    $row['supplier_invoice_no'] ?? ''
                )
            ) !== ''
        ) {
            $parts[] =
                'Invoice '
                . (string)$row['supplier_invoice_no'];
        }

        $parts[] =
            $statusLabel;

        $transactions[] = [
            'date' =>
                (string)$row['return_date'],
            'sort_time' =>
                (string)$row['created_at'],
            'sort_order' => 20,
            'sort_id' =>
                (int)$row['id'],
            'type_key' =>
                'purchase_return',
            'type_label' =>
                'Purchase Return',
            'reference' =>
                (string)$row['return_no'],
            'particulars' =>
                implode(
                    ' · ',
                    $parts
                ),
            'debit' =>
                $returnTotal,
            'credit' => 0.0,
            'running_balance' => 0.0,
            'view_url' =>
                'purchase-return-view.php?ref='
                . rawurlencode(
                    encryptReference(
                        'purchase_return',
                        (int)$row['id']
                    )
                ),
        ];
    }

    /* ========================================================
       RETURN REFUNDS RECEIVED
       Credit -> clears supplier debit created by Purchase Return

       Refund date:
       purchase_return_refunds currently has no explicit refund_date.
       DATE(created_at) is used so a refund added later appears on the
       day it was actually entered/recorded.
    ======================================================== */
    $stmt = $pdo->prepare(
        'SELECT
            prr.id,
            prr.refund_mode,
            prr.amount,
            prr.reference_no,
            prr.cheque_no,
            prr.cheque_date,
            prr.created_at,
            a.account_name,
            pr.id AS return_id,
            pr.return_no,
            p.purchase_no
         FROM purchase_return_refunds prr
         INNER JOIN purchase_returns pr
            ON pr.id=prr.purchase_return_id
           AND pr.status=1
         INNER JOIN purchases p
            ON p.id=pr.purchase_id
         INNER JOIN accounts a
            ON a.id=prr.account_id
         WHERE pr.branch_id=:refund_branch_id
           AND p.supplier_id=:refund_supplier_id
         ORDER BY
            prr.created_at,
            prr.id'
    );

    $stmt->execute([
        ':refund_branch_id' => $branchId,
        ':refund_supplier_id' => $supplierId,
    ]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $parts = [
            sl_refund_mode_label(
                (int)$row['refund_mode']
            ),
        ];

        if (
            trim(
                (string)(
                    $row['account_name'] ?? ''
                )
            ) !== ''
        ) {
            $parts[] =
                (string)$row['account_name'];
        }

        if (
            (int)$row['refund_mode'] === 4 &&
            trim(
                (string)(
                    $row['cheque_no'] ?? ''
                )
            ) !== ''
        ) {
            $parts[] =
                'Cheque '
                . (string)$row['cheque_no'];
        } elseif (
            trim(
                (string)(
                    $row['reference_no'] ?? ''
                )
            ) !== ''
        ) {
            $parts[] =
                'Ref '
                . (string)$row['reference_no'];
        }

        $parts[] =
            'Return '
            . (string)$row['return_no'];

        $transactions[] = [
            'date' =>
                substr(
                    (string)$row['created_at'],
                    0,
                    10
                ),
            'sort_time' =>
                (string)$row['created_at'],
            'sort_order' => 40,
            'sort_id' =>
                (int)$row['id'],
            'type_key' =>
                'return_refund',
            'type_label' =>
                'Return Refund',
            'reference' =>
                (string)$row['return_no'],
            'particulars' =>
                implode(
                    ' · ',
                    $parts
                ),
            'debit' => 0.0,
            'credit' =>
                round(
                    (float)$row['amount'],
                    2
                ),
            'running_balance' => 0.0,
            'view_url' =>
                'purchase-return-view.php?ref='
                . rawurlencode(
                    encryptReference(
                        'purchase_return',
                        (int)$row['return_id']
                    )
                ),
        ];
    }

    // Additional credit is a non-cash reduction of the supplier balance.
    // Allocations are matching records only; do not post them again.
    $extra = $pdo->prepare('SELECT id,credit_date,amount,remarks,created_at
        FROM supplier_additional_credits WHERE branch_id=? AND supplier_id=? AND status=1');
    $extra->execute([$branchId,$supplierId]);
    foreach ($extra->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $transactions[] = [
            'date'=>(string)$row['credit_date'], 'sort_time'=>(string)$row['created_at'],
            'sort_order'=>25, 'sort_id'=>(int)$row['id'], 'type_key'=>'additional_credit',
            'type_label'=>'Supplier Additional Credit', 'reference'=>'SCR'.str_pad((string)$row['id'],8,'0',STR_PAD_LEFT),
            'particulars'=>(string)$row['remarks'], 'debit'=>round((float)$row['amount'],2),
            'credit'=>0.0, 'running_balance'=>0.0, 'view_url'=>'',
        ];
    }
    usort(
        $transactions,
        static function (
            array $a,
            array $b
        ): int {
            $dateCompare =
                strcmp(
                    $a['date'],
                    $b['date']
                );

            if ($dateCompare !== 0) {
                return $dateCompare;
            }

            $timeCompare =
                strcmp(
                    (string)$a['sort_time'],
                    (string)$b['sort_time']
                );

            if ($timeCompare !== 0) {
                return $timeCompare;
            }

            $orderCompare =
                (int)$a['sort_order']
                <=>
                (int)$b['sort_order'];

            if ($orderCompare !== 0) {
                return $orderCompare;
            }

            return
                (int)$a['sort_id']
                <=>
                (int)$b['sort_id'];
        }
    );

    return $transactions;
}

function sl_available_credit(
    PDO $pdo,
    int $branchId,
    int $supplierId
): array {
    $stmt = $pdo->prepare(
        'SELECT
            opening_advance,
            return_credit,
            credit_used,
            available_credit
         FROM vw_supplier_available_credit
         WHERE supplier_id=:credit_supplier_id
           AND branch_id=:credit_branch_id
         LIMIT 1'
    );

    $stmt->execute([
        ':credit_supplier_id' => $supplierId,
        ':credit_branch_id' => $branchId,
    ]);

    $row =
        $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return [
            'opening_advance' => 0.0,
            'return_credit' => 0.0,
            'credit_used' => 0.0,
            'available_credit' => 0.0,
        ];
    }

    return [
        'opening_advance' =>
            round(
                (float)$row['opening_advance'],
                2
            ),
        'return_credit' =>
            round(
                (float)$row['return_credit'],
                2
            ),
        'credit_used' =>
            round(
                (float)$row['credit_used'],
                2
            ),
        'available_credit' =>
            round(
                (float)$row['available_credit'],
                2
            ),
    ];
}

$method = request_method();

if ($method !== 'GET') {
    json_error('Method not allowed.', 405);
}

$access =
    require_permission(
        SUPPLIER_LEDGER_PERMISSION_PATH,
        ACTION_VIEW
    );

$context =
    sl_context(
        $access['user']
    );

$branchId =
    (int)$context['branch_id'];

$pdo = db();

$suppliers =
    sl_suppliers(
        $branchId
    );

$transactionTypes = [
    [
        'value' => '',
        'label' => 'All Transactions',
    ],
    ['value'=>'additional_credit','label'=>'Supplier Additional Credit'],
    [
        'value' => 'opening',
        'label' => 'Opening / Brought Forward',
    ],
    [
        'value' => 'purchase',
        'label' => 'Purchase',
    ],
    [
        'value' => 'supplier_payment',
        'label' => 'Supplier Payment',
    ],
    [
        'value' => 'settlement_discount',
        'label' => 'Settlement Discount',
    ],
    [
        'value' => 'purchase_return',
        'label' => 'Purchase Return',
    ],
    [
        'value' => 'return_refund',
        'label' => 'Return Refund',
    ],
];

if (isset($_GET['options'])) {
    json_success(
        'Supplier Ledger options loaded.',
        [
            'suppliers' =>
                $suppliers,
            'transaction_types' =>
                $transactionTypes,
            'allowed_actions' =>
                $access['actions'],
        ]
    );
}

$supplierRef =
    trim(
        (string)(
            $_GET['supplier_ref'] ?? ''
        )
    );

if ($supplierRef === '') {
    json_success(
        'Select a Supplier to view Ledger.',
        [
            'supplier' => null,
            'transactions' => [],
            'summary' => [
                'opening_balance' => 0.0,
                'purchases' => 0.0,
                'payments' => 0.0,
                'settlement_discount' => 0.0,
                'purchase_returns' => 0.0,
                'additional_credit' => 0.0,
                'return_refunds' => 0.0,
                'total_debit' => 0.0,
                'total_credit' => 0.0,
                'closing_balance' => 0.0,
                'available_credit' => 0.0,
            ],
            'suppliers' =>
                $suppliers,
            'transaction_types' =>
                $transactionTypes,
            'allowed_actions' =>
                $access['actions'],
        ]
    );
}

$dateFrom =
    sl_optional_date(
        $_GET['date_from'] ?? '',
        'date_from'
    );

$dateTo =
    sl_optional_date(
        $_GET['date_to'] ?? '',
        'date_to'
    );

if (
    $dateFrom !== null &&
    $dateTo !== null &&
    $dateFrom > $dateTo
) {
    json_error(
        'From Date cannot be after To Date.',
        422,
        [
            'date_from' =>
                'From Date cannot be after To Date.',
        ]
    );
}

$transactionType =
    strtolower(
        trim(
            (string)(
                $_GET['transaction_type'] ?? ''
            )
        )
    );

$allowedTypeKeys = [
    'additional_credit',
    '',
    'opening',
    'purchase',
    'supplier_payment',
    'settlement_discount',
    'purchase_return',
    'return_refund',
];

if (
    !in_array(
        $transactionType,
        $allowedTypeKeys,
        true
    )
) {
    json_error('Invalid transaction type.', 422);
}

$supplierId =
    sl_supplier_id(
        $supplierRef
    );

$supplier =
    sl_supplier(
        $pdo,
        $branchId,
        $supplierId
    );

$allTransactions =
    sl_transactions(
        $pdo,
        $branchId,
        $supplierId
    );

$openingSigned =
    round(
        (float)$supplier['opening_balance_signed'],
        2
    );

/*
 * Calculate full chronological running balance first.
 * Running balance never changes because of display filters.
 */
$running =
    $openingSigned;

foreach ($allTransactions as &$transaction) {
    $running =
        round(
            $running
            + (float)$transaction['credit']
            - (float)$transaction['debit'],
            2
        );

    $transaction['running_balance'] =
        $running;

    $transaction['balance_label'] =
        $running > 0.009
            ? 'Cr'
            : (
                $running < -0.009
                    ? 'Dr'
                    : 'Settled'
            );
}
unset($transaction);

/*
 * Brought Forward = opening + every transaction before From Date.
 */
$openingBroughtForward =
    $openingSigned;

if ($dateFrom !== null) {
    foreach ($allTransactions as $transaction) {
        if ($transaction['date'] >= $dateFrom) {
            break;
        }

        $openingBroughtForward =
            round(
                $openingBroughtForward
                + (float)$transaction['credit']
                - (float)$transaction['debit'],
                2
            );
    }
}

/*
 * Date period.
 */
$periodRows =
    array_values(
        array_filter(
            $allTransactions,
            static function (
                array $row
            ) use (
                $dateFrom,
                $dateTo
            ): bool {
                if (
                    $dateFrom !== null &&
                    $row['date'] < $dateFrom
                ) {
                    return false;
                }

                if (
                    $dateTo !== null &&
                    $row['date'] > $dateTo
                ) {
                    return false;
                }

                return true;
            }
        )
    );

$periodPurchases = 0.0;
$periodPayments = 0.0;
$periodDiscount = 0.0;
$periodReturns = 0.0;
$periodRefunds = 0.0;
$periodAdditionalCredit = 0.0;
$totalDebit = 0.0;
$totalCredit = 0.0;

foreach ($periodRows as $row) {
    $totalDebit +=
        (float)$row['debit'];

    $totalCredit +=
        (float)$row['credit'];

    switch ($row['type_key']) {
        case 'additional_credit':
            $periodAdditionalCredit += (float)$row['debit'];
            break;
        case 'purchase':
            $periodPurchases +=
                (float)$row['credit'];
            break;

        case 'supplier_payment':
            $periodPayments +=
                (float)$row['debit'];
            break;

        case 'settlement_discount':
            $periodDiscount +=
                (float)$row['debit'];
            break;

        case 'purchase_return':
            $periodReturns +=
                (float)$row['debit'];
            break;

        case 'return_refund':
            $periodRefunds +=
                (float)$row['credit'];
            break;
    }
}

$totalDebit =
    round(
        $totalDebit,
        2
    );

$totalCredit =
    round(
        $totalCredit,
        2
    );

$closingBalance =
    round(
        $openingBroughtForward
        + $totalCredit
        - $totalDebit,
        2
    );

/*
 * Filter only the displayed rows by Transaction Type.
 * Summary and running balance remain true to the full period.
 */
$visibleRows =
    array_values(
        array_filter(
            $periodRows,
            static function (
                array $row
            ) use (
                $transactionType
            ): bool {
                if ($transactionType === '') {
                    return true;
                }

                return
                    $row['type_key']
                    ===
                    $transactionType;
            }
        )
    );

/*
 * Add a virtual Opening / Brought Forward row.
 * It is a display row only and does not enter period Debit/Credit totals.
 */
$openingRow = [
    'date' =>
        $dateFrom !== null
            ? $dateFrom
            : (
                $supplier['created_date']
                !== ''
                    ? $supplier['created_date']
                    : ''
            ),
    'type_key' =>
        'opening',
    'type_label' =>
        $dateFrom !== null
            ? 'Brought Forward'
            : 'Opening Balance',
    'reference' =>
        $dateFrom !== null
            ? 'B/F'
            : 'OPENING',
    'particulars' =>
        $openingBroughtForward > 0.009
            ? 'Supplier Payable'
            : (
                $openingBroughtForward < -0.009
                    ? 'Supplier Advance'
                    : 'No Opening Balance'
            ),
    'debit' =>
        $openingBroughtForward < -0.009
            ? abs(
                $openingBroughtForward
            )
            : 0.0,
    'credit' =>
        $openingBroughtForward > 0.009
            ? $openingBroughtForward
            : 0.0,
    'running_balance' =>
        $openingBroughtForward,
    'balance_label' =>
        $openingBroughtForward > 0.009
            ? 'Cr'
            : (
                $openingBroughtForward < -0.009
                    ? 'Dr'
                    : 'Settled'
            ),
    'view_url' => '',
];

if (
    $transactionType === '' ||
    $transactionType === 'opening'
) {
    array_unshift(
        $visibleRows,
        $openingRow
    );
}

foreach ($visibleRows as &$row) {
    unset(
        $row['sort_time'],
        $row['sort_order'],
        $row['sort_id']
    );
}
unset($row);

$creditInfo =
    sl_available_credit(
        $pdo,
        $branchId,
        $supplierId
    );

json_success(
    'Supplier Ledger loaded.',
    [
        'supplier' =>
            $supplier,

        'transactions' =>
            $visibleRows,

        'summary' => [
            'opening_balance' =>
                round(
                    $openingBroughtForward,
                    2
                ),
            'purchases' =>
                round(
                    $periodPurchases,
                    2
                ),
            'payments' =>
                round(
                    $periodPayments,
                    2
                ),
            'settlement_discount' =>
                round(
                    $periodDiscount,
                    2
                ),
            'purchase_returns' =>
                round(
                    $periodReturns,
                    2
                ),
            'return_refunds' =>
                round(
                    $periodRefunds,
                    2
                ),
            'additional_credit' => round($periodAdditionalCredit,2),
            'total_debit' =>
                $totalDebit,
            'total_credit' =>
                $totalCredit,
            'closing_balance' =>
                $closingBalance,
            'closing_label' =>
                $closingBalance > 0.009
                    ? 'Cr'
                    : (
                        $closingBalance < -0.009
                            ? 'Dr'
                            : 'Settled'
                    ),
            'opening_advance' =>
                $creditInfo['opening_advance'],
            'return_credit' =>
                $creditInfo['return_credit'],
            'credit_used' =>
                $creditInfo['credit_used'],
            'available_credit' =>
                $creditInfo['available_credit'],
        ],

        'suppliers' =>
            $suppliers,

        'transaction_types' =>
            $transactionTypes,

        'allowed_actions' =>
            $access['actions'],
    ]
);
