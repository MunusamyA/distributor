<?php

declare(strict_types=1);



require_once dirname(__DIR__) . '/include/bootstrap.php';



function customer_tenant_context(array $user): array

{

    if ((int)($user['role_type'] ?? 0) === 2) {

        json_error('Customer Master is available only for tenant users.', 403);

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

            b.state_code,

            c.company_name

         FROM branches b

         INNER JOIN companies c

            ON c.id = b.company_id

         WHERE b.id = :branch_id

           AND b.status = 1

           AND c.status = 1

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

        'branch_id'    => (int)$row['branch_id'],

        'company_id'   => (int)$row['company_id'],

        'branch_name'  => (string)$row['branch_name'],

        'state_code'   => (string)($row['state_code'] ?? ''),

        'company_name' => (string)$row['company_name'],

    ];

}






function customer_gst_states(): array
{
    return [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
        '97' => 'Other Territory',
        '99' => 'Other Country',
    ];
}

function customer_ref_id($value): int

{

    try {

        return decryptReference(

            trim((string)$value),

            'customer'

        );

    } catch (Throwable $e) {

        json_error(

            'Invalid Customer reference.',

            422

        );

    }



    return 0;

}





function customer_next_code(int $branchId): string

{

    $stmt = db()->prepare(

        "SELECT customer_code

         FROM customers

         WHERE branch_id = :branch_id

           AND customer_code REGEXP '^CUS[0-9]+$'

         ORDER BY

            CAST(

                SUBSTRING(customer_code, 4)

                AS UNSIGNED

            ) DESC

         LIMIT 1"

    );



    $stmt->execute([

        ':branch_id' => $branchId,

    ]);



    $last = (string)($stmt->fetchColumn() ?: '');



    $next = 1;



    if (

        $last !== '' &&

        preg_match(

            '/^CUS([0-9]+)$/i',

            $last,

            $matches

        )

    ) {

        $next = ((int)$matches[1]) + 1;

    }



    return 'CUS' .

        str_pad(

            (string)$next,

            4,

            '0',

            STR_PAD_LEFT

        );

}





function customer_sales_types(

    int $branchId,

    bool $activeOnly = false

): array {

    $sql =

        'SELECT

            id,

            CONCAT(\'STY\', LPAD(id, 4, \'0\')) AS sales_type_code,

            seller_type_name,

            status

         FROM sales_types

         WHERE branch_id = :branch_id';



    if ($activeOnly) {

        $sql .= ' AND status = 1';

    }



    $sql .=

        ' ORDER BY

            sort_order,

            seller_type_name';



    $stmt = db()->prepare($sql);



    $stmt->execute([

        ':branch_id' => $branchId,

    ]);



    $rows = $stmt->fetchAll(

        PDO::FETCH_ASSOC

    );



    foreach ($rows as &$row) {

        $row['id'] = (int)$row['id'];

        $row['status'] = (int)$row['status'];

    }



    unset($row);



    return $rows;

}





function customer_lines(

    int $branchId,

    bool $activeOnly = false

): array {

    $sql =

        'SELECT

            id,

            line_code,

            line_name,

            status

         FROM business_lines

         WHERE branch_id = :branch_id';



    if ($activeOnly) {

        $sql .= ' AND status = 1';

    }



    $sql .=

        ' ORDER BY

            sort_order,

            line_name';



    $stmt = db()->prepare($sql);



    $stmt->execute([

        ':branch_id' => $branchId,

    ]);



    $rows = $stmt->fetchAll(

        PDO::FETCH_ASSOC

    );



    foreach ($rows as &$row) {

        $row['id'] = (int)$row['id'];

        $row['status'] = (int)$row['status'];

    }



    unset($row);



    return $rows;

}





function customer_record(

    int $branchId,

    int $customerId

): array {

    $stmt = db()->prepare(

        'SELECT

            c.id,

            c.branch_id,

            c.customer_code,

            c.customer_name,

            c.mobile,

            c.email,

            c.gstin,

            c.sales_type_id,

            CONCAT(\'STY\', LPAD(st.id, 4, \'0\')) AS sales_type_code,

            st.seller_type_name AS sales_type_name,



            c.line_id,

            bl.line_code,

            bl.line_name,



            c.address_line1,

            c.address_line2,

            c.city,

            c.state_name,

            c.state_code,

            c.pincode,



            c.opening_balance,

            c.opening_balance_type,

            c.credit_limit,

            c.credit_days,
            c.credit_restriction,



            c.status,

            c.created_at,

            c.updated_at



         FROM customers c



         INNER JOIN sales_types st

            ON st.id = c.sales_type_id

           AND st.branch_id = c.branch_id



         INNER JOIN business_lines bl

            ON bl.id = c.line_id

           AND bl.branch_id = c.branch_id



         WHERE c.id = :id

           AND c.branch_id = :branch_id



         LIMIT 1'

    );



    $stmt->execute([

        ':id'        => $customerId,

        ':branch_id' => $branchId,

    ]);



    $row = $stmt->fetch(

        PDO::FETCH_ASSOC

    );



    if (!$row) {

        json_error(

            'Customer not found.',

            404

        );

    }



    $row['ref'] = encryptReference(

        'customer',

        (int)$row['id']

    );



    unset($row['id']);



    $row['sales_type_id'] =

        (int)$row['sales_type_id'];



    $row['line_id'] =

        (int)$row['line_id'];



    $row['opening_balance'] =

        (float)$row['opening_balance'];



    $row['opening_balance_type'] =

        (int)$row['opening_balance_type'];



    $row['credit_limit'] =

        (float)$row['credit_limit'];



    $row['credit_days'] =

        (int)$row['credit_days'];
    $row['credit_restriction'] = (int)$row['credit_restriction'];



    $row['status'] =

        (int)$row['status'];



    return $row;

}





function customer_clean(

    array $data,

    array $context

): array {

    $errors = [];

    // Existing and new customers are restricted unless explicitly set to No.
    $restrictionRaw = array_key_exists('credit_restriction', $data)
        ? $data['credit_restriction'] : 1;
    if (!in_array($restrictionRaw, [0, 1, '0', '1'], true)) {
        $errors['credit_restriction'] = 'Select Yes or No for Credit Restriction.';
    }




    $customerName =

        preg_replace(

            '/\s+/',

            ' ',

            trim(

                (string)(

                    $data['customer_name'] ?? ''

                )

            )

        );



    $mobile =

        preg_replace(

            '/\D/',

            '',

            trim(

                (string)(

                    $data['mobile'] ?? ''

                )

            )

        );



    $email =

        strtolower(

            trim(

                (string)(

                    $data['email'] ?? ''

                )

            )

        );



    $gstin =

        strtoupper(

            preg_replace(

                '/\s+/',

                '',

                trim(

                    (string)(

                        $data['gstin'] ?? ''

                    )

                )

            )

        );



    $salesTypeId =

        (int)(

            $data['sales_type_id'] ?? 0

        );



    $lineId =

        (int)(

            $data['line_id'] ?? 0

        );



    $addressLine1 =

        preg_replace(

            '/\s+/',

            ' ',

            trim(

                (string)(

                    $data['address_line1'] ?? ''

                )

            )

        );



    $addressLine2 =

        preg_replace(

            '/\s+/',

            ' ',

            trim(

                (string)(

                    $data['address_line2'] ?? ''

                )

            )

        );



    $city =

        preg_replace(

            '/\s+/',

            ' ',

            trim(

                (string)(

                    $data['city'] ?? ''

                )

            )

        );



    $stateName =

        preg_replace(

            '/\s+/',

            ' ',

            trim(

                (string)(

                    $data['state_name'] ?? ''

                )

            )

        );



    $stateCode =

        preg_replace(

            '/\D/',

            '',

            trim(

                (string)(

                    $data['state_code'] ?? ''

                )

            )

        );



    $pincode =

        preg_replace(

            '/\D/',

            '',

            trim(

                (string)(

                    $data['pincode'] ?? ''

                )

            )

        );



    $openingRaw =

        (string)(

            $data['opening_balance'] ?? '0'

        );



    $openingType =

        (int)(

            $data['opening_balance_type'] ?? 1

        );



    $creditLimitRaw =

        (string)(

            $data['credit_limit'] ?? '0'

        );



    $creditDays =

        (int)(

            $data['credit_days'] ?? 0

        );



    $status =

        normalize_status(

            $data['status'] ?? 1

        );





    if (

        $customerName === '' ||

        mb_strlen($customerName) > 150

    ) {

        $errors['customer_name'] =

            'Customer Name is required and must be within 150 characters.';

    }





    if (

        !preg_match(

            '/^[6-9][0-9]{9}$/',

            $mobile

        )

    ) {

        $errors['mobile'] =

            'Enter a valid 10 digit mobile number.';

    }





    if (

        $email !== '' &&

        !filter_var(

            $email,

            FILTER_VALIDATE_EMAIL

        )

    ) {

        $errors['email'] =

            'Enter a valid email address.';

    }





    if (

        $gstin !== '' &&

        !preg_match(

            '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',

            $gstin

        )

    ) {

        $errors['gstin'] =

            'Enter a valid 15 character GSTIN.';

    }





    if ($salesTypeId < 1) {

        $errors['sales_type_id'] =

            'Sales Type is required.';

    }





    if ($lineId < 1) {

        $errors['line_id'] =

            'Line is required.';

    }





    if (

        $addressLine1 !== '' &&

        mb_strlen($addressLine1) > 255

    ) {

        $errors['address_line1'] =

            'Address Line 1 must be within 255 characters.';

    }





    if (

        $addressLine2 !== '' &&

        mb_strlen($addressLine2) > 255

    ) {

        $errors['address_line2'] =

            'Address Line 2 must be within 255 characters.';

    }





    if (

        $city !== '' &&

        mb_strlen($city) > 100

    ) {

        $errors['city'] =

            'City must be within 100 characters.';

    }





    if (

        $stateName !== '' &&

        mb_strlen($stateName) > 100

    ) {

        $errors['state_name'] =

            'State must be within 100 characters.';

    }





    $gstStates = customer_gst_states();
    if (!isset($gstStates[$stateCode])) {
        $errors['state_code'] = 'Select a valid State / UT from the GST State dropdown.';
    } else {
        // Never trust mismatched state names sent by a client.
        $stateName = $gstStates[$stateCode];
    }





    if (

        $pincode !== '' &&

        !preg_match(

            '/^[1-9][0-9]{5}$/',

            $pincode

        )

    ) {

        $errors['pincode'] =

            'Enter a valid 6 digit pincode.';

    }





    if (

        !is_numeric($openingRaw) ||

        (float)$openingRaw < 0

    ) {

        $errors['opening_balance'] =

            'Opening Balance must be zero or greater.';

    }





    if (

        !in_array(

            $openingType,

            [1, 2],

            true

        )

    ) {

        $errors['opening_balance_type'] =

            'Select Receivable or Advance.';

    }





    if (

        !is_numeric($creditLimitRaw) ||

        (float)$creditLimitRaw < 0

    ) {

        $errors['credit_limit'] =

            'Credit Limit must be zero or greater.';

    }





    if (

        $creditDays < 0 ||

        $creditDays > 3650

    ) {

        $errors['credit_days'] =

            'Credit Days must be between 0 and 3650.';

    }





    if (

        $gstin !== '' &&

        $stateCode !== '' &&

        strlen($gstin) >= 2 &&

        substr($gstin, 0, 2) !==

            $stateCode

    ) {

        $errors['gstin'] =

            'GSTIN state code must match the selected State Code.';

    }





    $salesStmt = db()->prepare(

        'SELECT

            id,

            status

         FROM sales_types

         WHERE id = :id

           AND branch_id = :branch_id

         LIMIT 1'

    );



    $salesStmt->execute([

        ':id'        => $salesTypeId,

        ':branch_id' => $context['branch_id'],

    ]);



    $salesType =

        $salesStmt->fetch(

            PDO::FETCH_ASSOC

        );



    if (!$salesType) {

        $errors['sales_type_id'] =

            'Selected Sales Type is invalid.';

    }





    $lineStmt = db()->prepare(

        'SELECT

            id,

            status

         FROM business_lines

         WHERE id = :id

           AND branch_id = :branch_id

         LIMIT 1'

    );



    $lineStmt->execute([

        ':id'        => $lineId,

        ':branch_id' => $context['branch_id'],

    ]);



    $line =

        $lineStmt->fetch(

            PDO::FETCH_ASSOC

        );



    if (!$line) {

        $errors['line_id'] =

            'Selected Line is invalid.';

    }





    if ($errors) {

        json_error(

            'Customer validation failed.',

            422,

            $errors

        );

    }





    return [

        'customer_name' =>

            $customerName,



        'mobile' =>

            $mobile,



        'email' =>

            $email !== ''

                ? $email

                : null,



        'gstin' =>

            $gstin !== ''

                ? $gstin

                : null,



        'sales_type_id' =>

            $salesTypeId,



        'line_id' =>

            $lineId,



        'address_line1' =>

            $addressLine1 !== ''

                ? $addressLine1

                : null,



        'address_line2' =>

            $addressLine2 !== ''

                ? $addressLine2

                : null,



        'city' =>

            $city !== ''

                ? $city

                : null,



        'state_name' =>

            $stateName !== ''

                ? $stateName

                : null,



        'state_code' =>

            $stateCode !== ''

                ? $stateCode

                : null,



        'pincode' =>

            $pincode !== ''

                ? $pincode

                : null,



        'opening_balance' =>

            round(

                (float)$openingRaw,

                2

            ),



        'opening_balance_type' =>

            $openingType,



        'credit_limit' =>

            round(

                (float)$creditLimitRaw,

                2

            ),



        'credit_days' =>

            $creditDays,

        'credit_restriction' => (int)$restrictionRaw,



        'status' =>

            $status,

    ];

}





function customer_validate_unique(

    int $branchId,

    ?string $gstin,

    int $excludeId = 0

): void {

    if ($gstin === null) {

        return;

    }



    $sql =

        'SELECT id

         FROM customers

         WHERE branch_id = :branch_id

           AND gstin = :gstin';



    $params = [

        ':branch_id' => $branchId,

        ':gstin'     => $gstin,

    ];



    if ($excludeId > 0) {

        $sql .= ' AND id <> :id';



        $params[':id'] =

            $excludeId;

    }



    $sql .= ' LIMIT 1';



    $stmt = db()->prepare($sql);



    $stmt->execute($params);



    if ($stmt->fetchColumn()) {

        json_error(

            'Customer validation failed.',

            409,

            [

                'gstin' =>

                    'This GSTIN is already assigned to another customer.',

            ]

        );

    }

}





$method = request_method();





/*

|--------------------------------------------------------------------------

| Form options

|--------------------------------------------------------------------------

*/

if (

    $method === 'GET' &&

    isset($_GET['options'])

) {

    $access =

        require_permission(

            'customer-list.php',

            ACTION_VIEW

        );



    $context =

        customer_tenant_context(

            $access['user']

        );



    json_success(

        'Customer options loaded.',

        [

            'next_customer_code' =>

                customer_next_code(

                    $context['branch_id']

                ),



            'branch' =>

                $context,



            'sales_types' =>

                customer_sales_types(

                    $context['branch_id'],

                    false

                ),



            'lines' =>

                customer_lines(

                    $context['branch_id'],

                    false

                ),



            'allowed_actions' =>

                $access['actions'],

        ]

    );

}





/*

|--------------------------------------------------------------------------

| Single customer

|--------------------------------------------------------------------------

*/

if (

    $method === 'GET' &&

    isset($_GET['ref'])

) {

    $access =

        require_permission(

            'customer-list.php',

            ACTION_VIEW

        );



    $context =

        customer_tenant_context(

            $access['user']

        );



    $customerId =

        customer_ref_id(

            $_GET['ref']

        );



    json_success(

        'Customer loaded.',

        [

            'customer' =>

                customer_record(

                    $context['branch_id'],

                    $customerId

                ),



            'sales_types' =>

                customer_sales_types(

                    $context['branch_id'],

                    false

                ),



            'lines' =>

                customer_lines(

                    $context['branch_id'],

                    false

                ),



            'allowed_actions' =>

                $access['actions'],

        ]

    );

}





/*

|--------------------------------------------------------------------------

| DataTable

|--------------------------------------------------------------------------

*/


/**
 * Customer List financial position, using the same postings as Customer Ledger.
 * Positive debit adds debt; active receipts, returns, cashback, and settlement
 * write-offs reduce it. Allocation links are NOT counted as payment again.
 * Query one page of customers at a time (including export batches).
 */
function customer_live_amounts(PDO $pdo, int $branch, array $ids): array
{
    $results = [];
    foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 250) as $chunk) {
        if (!$chunk) continue;
        $in = implode(',', array_fill(0, count($chunk), '?'));
        $sql = "SELECT entries.customer_id,
                    COALESCE(SUM(CASE WHEN entries.kind=1 THEN entries.amount ELSE 0 END),0) AS billed,
                    COALESCE(SUM(entries.signed_amount),0) AS movement
                FROM (
                    SELECT s.customer_id, 1 AS kind, s.grand_total AS amount,
                           s.grand_total AS signed_amount
                    FROM sales_invoices s
                    WHERE s.branch_id=? AND s.customer_id IN ($in)
                      AND s.status=2 AND s.document_type IN (4,5)
                    UNION ALL
                    SELECT si.customer_id, 2 AS kind, sri.return_amount AS amount,
                           -sri.return_amount AS signed_amount
                    FROM sales_return_items sri
                    JOIN sales_returns sr ON sr.id=sri.sales_return_id AND sr.status=1
                    JOIN sales_invoices si ON si.id=sr.sales_invoice_id
                                           AND si.branch_id=sr.branch_id
                    WHERE sr.branch_id=? AND si.customer_id IN ($in) AND si.status=2
                    UNION ALL
                    SELECT ct.customer_id, 3 AS kind, ct.amount AS amount,
                           CASE WHEN ct.transaction_type=2 THEN ct.amount ELSE -ct.amount END AS signed_amount
                    FROM customer_transactions ct
                    WHERE ct.branch_id=? AND ct.customer_id IN ($in)
                      AND ct.status=1 AND ct.transaction_type IN (1,2,3)
                    UNION ALL
                    SELECT a.customer_id, 4 AS kind, a.amount AS amount,
                           -a.amount AS signed_amount
                    FROM customer_transaction_allocations a
                    JOIN customer_transactions ct ON ct.id=a.source_id
                       AND ct.branch_id=a.branch_id AND ct.customer_id=a.customer_id
                       AND ct.status=1 AND ct.transaction_type=1
                    WHERE a.branch_id=? AND a.customer_id IN ($in)
                      AND a.source_type=5 AND a.status=1
                ) entries
                GROUP BY entries.customer_id";
        $params = [];
        for ($part=0; $part<4; $part++) {
            $params[]=$branch;
            foreach ($chunk as $id) $params[]=$id;
        }
        $stmt=$pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $results[(int)$row['customer_id']] = [
                'billed'=>(float)$row['billed'],
                'movement'=>(float)$row['movement']
            ];
        }
    }
    return $results;
}

if (

    $method === 'GET' &&

    isset($_GET['datatable'])

) {

    $access =

        require_permission(

            'customer-list.php',

            ACTION_VIEW

        );



    $context =

        customer_tenant_context(

            $access['user']

        );



    $branchId =

        $context['branch_id'];



    $draw =

        max(

            0,

            (int)($_GET['draw'] ?? 0)

        );



    $start =

        max(

            0,

            (int)($_GET['start'] ?? 0)

        );



    $lengthRaw =

        (int)($_GET['length'] ?? 10);



    $length =

        $lengthRaw < 0

            ? 100000

            : max(

                1,

                min(

                    100000,

                    $lengthRaw

                )

            );



    $search =

        trim(

            (string)(

                $_GET['search']['value']

                ?? ''

            )

        );



    $salesTypeId =

        ($_GET['sales_type_id'] ?? '') === ''

            ? null

            : (int)$_GET['sales_type_id'];



    $lineId =

        ($_GET['line_id'] ?? '') === ''

            ? null

            : (int)$_GET['line_id'];



    $status =

        ($_GET['status'] ?? '') === ''

            ? null

            : normalize_status(

                $_GET['status']

            );





    $where = [

        'c.branch_id = :branch_id',

    ];



    $params = [

        ':branch_id' => $branchId,

    ];





    if ($search !== '') {

        $where[] =

            '(

                c.customer_code LIKE :s1

                OR c.customer_name LIKE :s2

                OR c.mobile LIKE :s3

                OR COALESCE(c.gstin, \'\') LIKE :s4

                OR c.city LIKE :s5

                OR st.seller_type_name LIKE :s6

                OR bl.line_name LIKE :s7

            )';



        foreach (

            [

                ':s1',

                ':s2',

                ':s3',

                ':s4',

                ':s5',

                ':s6',

                ':s7',

            ]

            as $key

        ) {

            $params[$key] =

                '%' . $search . '%';

        }

    }





    if (

        $salesTypeId !== null &&

        $salesTypeId > 0

    ) {

        $where[] =

            'c.sales_type_id = :sales_type_id';



        $params[':sales_type_id'] =

            $salesTypeId;

    }





    if (

        $lineId !== null &&

        $lineId > 0

    ) {

        $where[] =

            'c.line_id = :line_id';



        $params[':line_id'] =

            $lineId;

    }





    if ($status !== null) {

        $where[] =

            'c.status = :status';



        $params[':status'] =

            $status;

    }





    $whereSql =

        ' WHERE ' .

        implode(

            ' AND ',

            $where

        );





    $stmt = db()->prepare(

        'SELECT COUNT(*)

         FROM customers

         WHERE branch_id = :branch_id'

    );



    $stmt->execute([

        ':branch_id' => $branchId,

    ]);



    $total =

        (int)$stmt->fetchColumn();





    $stmt = db()->prepare(

        'SELECT COUNT(*)



         FROM customers c



         INNER JOIN sales_types st

            ON st.id = c.sales_type_id

           AND st.branch_id = c.branch_id



         INNER JOIN business_lines bl

            ON bl.id = c.line_id

           AND bl.branch_id = c.branch_id



         ' . $whereSql

    );



    $stmt->execute($params);



    $filtered =

        (int)$stmt->fetchColumn();





    $stmt = db()->prepare(

        'SELECT

            COUNT(*) AS total_customers,



            SUM(c.status = 1)

                AS active_customers,



            SUM(c.credit_limit > 0)

                AS credit_customers,



            COALESCE(

                SUM(

                    CASE

                        WHEN c.opening_balance_type = 1

                            THEN c.opening_balance

                        ELSE 0

                    END

                ),

                0

            )

                AS opening_receivable



         FROM customers c



         INNER JOIN sales_types st

            ON st.id = c.sales_type_id

           AND st.branch_id = c.branch_id



         INNER JOIN business_lines bl

            ON bl.id = c.line_id

           AND bl.branch_id = c.branch_id



         ' . $whereSql

    );



    $stmt->execute($params);



    $summary =

        $stmt->fetch(

            PDO::FETCH_ASSOC

        ) ?: [];





    $stmt = db()->prepare(

        'SELECT

            c.id,

            c.customer_code,

            c.customer_name,

            c.mobile,

            c.gstin,

            c.sales_type_id,

            st.seller_type_name AS sales_type_name,

            c.line_id,

            bl.line_name,

            c.address_line1,

            c.address_line2,

            c.city,

            c.state_name,

            c.state_code,

            c.pincode,

            c.opening_balance,

            c.opening_balance_type,

            c.credit_limit,

            c.credit_days,
            c.credit_restriction,

            c.status



         FROM customers c



         INNER JOIN sales_types st

            ON st.id = c.sales_type_id

           AND st.branch_id = c.branch_id



         INNER JOIN business_lines bl

            ON bl.id = c.line_id

           AND bl.branch_id = c.branch_id



         ' . $whereSql . '



         ORDER BY

            c.id DESC



         LIMIT

            :start,

            :length'

    );





    foreach (

        $params as $key => $value

    ) {

        $stmt->bindValue(

            $key,

            $value,

            is_int($value)

                ? PDO::PARAM_INT

                : PDO::PARAM_STR

        );

    }





    $stmt->bindValue(

        ':start',

        $start,

        PDO::PARAM_INT

    );



    $stmt->bindValue(

        ':length',

        $length,

        PDO::PARAM_INT

    );



    $stmt->execute();





    $rows = [];
    $rawCustomers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $liveAmounts = customer_live_amounts(db(), $branchId, array_column($rawCustomers, 'id'));

    foreach ($rawCustomers as $row) {

        $row['ref'] =

            encryptReference(

                'customer',

                (int)$row['id']

            );



        $cid = (int)$row['id'];
        $activity = $liveAmounts[$cid] ?? ['billed'=>0.0,'movement'=>0.0];
        $openingDr = (int)$row['opening_balance_type'] === 1
            ? (float)$row['opening_balance'] : 0.0;
        $openingCr = (int)$row['opening_balance_type'] === 2
            ? (float)$row['opening_balance'] : 0.0;
        $net = round($openingDr - $openingCr + $activity['movement'], 2);
        $row['overall_amount'] = round($openingDr + $activity['billed'], 2);
        $row['overall_pending_amount'] = max(0.0, $net);
        $row['overall_available_credit'] = max(0.0, -$net);

        unset($row['id']);



        $row['sales_type_id'] =

            (int)$row['sales_type_id'];



        $row['line_id'] =

            (int)$row['line_id'];



        $row['opening_balance'] =

            (float)$row['opening_balance'];



        $row['opening_balance_type'] =

            (int)$row['opening_balance_type'];



        $row['credit_limit'] =

            (float)$row['credit_limit'];



        $row['credit_days'] =

            (int)$row['credit_days'];
        $row['credit_restriction'] = (int)$row['credit_restriction'];



        $row['status'] =

            (int)$row['status'];



        $rows[] = $row;

    }





    json_success(

        'Customers loaded.',

        [

            'datatable' => [

                'draw' =>

                    $draw,



                'recordsTotal' =>

                    $total,



                'recordsFiltered' =>

                    $filtered,



                'data' =>

                    $rows,

            ],



            'summary' => [

                'total_customers' =>

                    (int)(

                        $summary['total_customers']

                        ?? 0

                    ),



                'active_customers' =>

                    (int)(

                        $summary['active_customers']

                        ?? 0

                    ),



                'credit_customers' =>

                    (int)(

                        $summary['credit_customers']

                        ?? 0

                    ),



                'opening_receivable' =>

                    (float)(

                        $summary['opening_receivable']

                        ?? 0

                    ),

            ],



            'sales_types' =>

                customer_sales_types(

                    $branchId,

                    false

                ),



            'lines' =>

                customer_lines(

                    $branchId,

                    false

                ),



            'allowed_actions' =>

                $access['actions'],

        ]

    );

}





/*

|--------------------------------------------------------------------------

| Activate / Deactivate

|--------------------------------------------------------------------------

*/

if ($method === 'PATCH') {

    $data = request_data();



    $status =

        normalize_status(

            $data['status'] ?? 1

        );



    $action =

        $status === 1

            ? ACTION_ACTIVATE

            : ACTION_DEACTIVATE;



    $access =

        require_permission(

            'customer-list.php',

            $action

        );



    $context =

        customer_tenant_context(

            $access['user']

        );



    $customerId =

        customer_ref_id(

            $data['ref'] ?? ''

        );



    $old =

        customer_record(

            $context['branch_id'],

            $customerId

        );



    db()->prepare(

        'UPDATE customers

         SET

            status = :status,

            updated_by = :updated_by,

            updated_at = NOW()

         WHERE id = :id

           AND branch_id = :branch_id'

    )->execute([

        ':status' =>

            $status,



        ':updated_by' =>

            (int)$access['user']['id'],



        ':id' =>

            $customerId,



        ':branch_id' =>

            $context['branch_id'],

    ]);





    audit_log(

        (int)$access['user']['id'],

        $action,

        [

            'company_id' =>

                $context['company_id'],



            'branch_id' =>

                $context['branch_id'],



            'menu_id' =>

                (int)$access['menu']['id'],



            'record_id' =>

                $customerId,



            'old_data' =>

                $old,

        ]

    );





    json_success(

        $status === 1

            ? 'Customer activated.'

            : 'Customer deactivated.'

    );

}





/*

|--------------------------------------------------------------------------

| Create / Update

|--------------------------------------------------------------------------

*/

if (

    $method === 'POST' ||

    $method === 'PUT'

) {

    $isUpdate =

        $method === 'PUT';





    $access =

        require_permission(

            'customer-list.php',

            $isUpdate

                ? ACTION_UPDATE

                : ACTION_CREATE

        );





    $context =

        customer_tenant_context(

            $access['user']

        );





    $data =

        request_data();





    $customerId =

        $isUpdate

            ? customer_ref_id(

                $data['ref'] ?? ''

            )

            : 0;





    $old =

        $isUpdate

            ? customer_record(

                $context['branch_id'],

                $customerId

            )

            : null;





    $clean =

        customer_clean(

            $data,

            $context

        );





    customer_validate_unique(

        $context['branch_id'],

        $clean['gstin'],

        $customerId

    );





    /*

     * If status is changed through the form,

     * respect activate/deactivate permission too.

     */

    if (

        $isUpdate &&

        $old &&

        (int)$old['status'] !==

            (int)$clean['status']

    ) {

        require_permission(

            'customer-list.php',

            (int)$clean['status'] === 1

                ? ACTION_ACTIVATE

                : ACTION_DEACTIVATE

        );

    }





    if (

        !$isUpdate &&

        (int)$clean['status'] === 0

    ) {

        require_permission(

            'customer-list.php',

            ACTION_DEACTIVATE

        );

    }





    if ($isUpdate) {
        // Opening balance is a source/target in the customer allocation ledger.
        // Never rewrite it underneath already-settled amounts without releasing
        // excess allocations to their original sources.
        $openingPdo = db();
        $openingPdo->beginTransaction();
        try {
            $openingLock=$openingPdo->prepare('SELECT opening_balance,opening_balance_type,credit_restriction FROM customers WHERE id=? AND branch_id=? FOR UPDATE');
            $openingLock->execute([$customerId,$context['branch_id']]);
            $savedOpening=$openingLock->fetch(PDO::FETCH_ASSOC);
            if(!$savedOpening) throw new DomainException('Customer was removed during editing.');
            // Older clients may omit this new field; retain the locked database value.
            if (!array_key_exists('credit_restriction', $data)) {
                $clean['credit_restriction'] = (int)$savedOpening['credit_restriction'];
            }
            $oldType=(int)$savedOpening['opening_balance_type'];
            $newType=(int)$clean['opening_balance_type'];
            $newOpening=round((float)$clean['opening_balance'],2);
            $oldOpening=round((float)$savedOpening['opening_balance'],2);
            if($newType!==$oldType || abs($newOpening-$oldOpening)>0.009){
                $allocationSql=$oldType===1
                    ? 'SELECT * FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=1 AND status=1 ORDER BY id FOR UPDATE'
                    : 'SELECT * FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND source_type=3 AND source_id=? AND status=1 ORDER BY id FOR UPDATE';
                $a=$openingPdo->prepare($allocationSql);
                $a->execute($oldType===1?[$context['branch_id'],$customerId]:[$context['branch_id'],$customerId,$customerId]);
                $applied=$a->fetchAll(PDO::FETCH_ASSOC);
                if($newType!==$oldType && $applied)
                    throw new DomainException('Opening balance type cannot change while opening payments or advances are allocated. Reconcile the linked transactions first.');
                if($newType===$oldType && $newOpening<$oldOpening){
                    // Money/refunds already issued cannot be reversed merely by editing a master.
                    $remaining=$newOpening;
                    $reverse=$openingPdo->prepare('UPDATE customer_transaction_allocations SET status=0 WHERE id=? AND branch_id=? AND customer_id=? AND status=1');
                    $repost=$openingPdo->prepare('INSERT INTO customer_transaction_allocations(branch_id,customer_id,source_type,source_id,target_type,target_id,amount,status,created_at) VALUES(?,?,?,?,?,?,?,1,?)');
                    foreach($applied as $entry){
                        $amount=round((float)$entry['amount'],2);
                        $keep=round(min($amount,max(0.0,$remaining)),2);
                        $remaining=round(max(0.0,$remaining-$keep),2);
                        if($keep+0.009>=$amount)continue;
                        if($oldType===2 && (int)$entry['target_type']===3)
                            throw new DomainException('Opening advance has already been refunded. Reconcile the real refund before reducing the opening balance.');
                        if($oldType===1 && (int)$entry['source_type']===5)
                            throw new DomainException('Opening balance includes a settlement write-off. Reconcile that discount before reducing the balance.');
                        $reverse->execute([(int)$entry['id'],$context['branch_id'],$customerId]);
                        if($reverse->rowCount()!==1)throw new DomainException('Opening settlement was changed concurrently. Retry.');
                        if($keep>0.009){
                            $repost->execute([$context['branch_id'],$customerId,$entry['source_type'],$entry['source_id'],$entry['target_type'],$entry['target_id'],$keep,$entry['created_at']]);
                        }
                        // The excess is now available from its unchanged original source.
                    }
                }
            }

        $sql =

            'UPDATE customers



             SET

                customer_name =

                    :customer_name,



                mobile =

                    :mobile,



                email =

                    :email,



                gstin =

                    :gstin,



                sales_type_id =

                    :sales_type_id,



                line_id =

                    :line_id,



                address_line1 =

                    :address_line1,



                address_line2 =

                    :address_line2,



                city =

                    :city,



                state_name =

                    :state_name,



                state_code =

                    :state_code,



                pincode =

                    :pincode,



                opening_balance =

                    :opening_balance,



                opening_balance_type =

                    :opening_balance_type,



                credit_limit =

                    :credit_limit,



                credit_days =

                    :credit_days,

                credit_restriction = :credit_restriction,



                status =

                    :status,



                updated_by =

                    :updated_by,



                updated_at =

                    NOW()



             WHERE id =

                    :id



               AND branch_id =

                    :branch_id';





        $params = [];



        foreach (

            $clean as $key => $value

        ) {

            $params[':' . $key] =

                $value;

        }



        $params[':updated_by'] =

            (int)$access['user']['id'];



        $params[':id'] =

            $customerId;



        $params[':branch_id'] =

            $context['branch_id'];





        $openingPdo->prepare($sql)

            ->execute($params);
        $openingPdo->commit();
        } catch (Throwable $openingError) {
            if ($openingPdo->inTransaction()) $openingPdo->rollBack();
            if ($openingError instanceof DomainException)
                json_error($openingError->getMessage(),409);
            throw $openingError;
        }

    } else {

        $customerCode =

            customer_next_code(

                $context['branch_id']

            );





        $sql =

            'INSERT INTO customers

            (

                branch_id,

                customer_code,

                customer_name,

                mobile,

                email,

                gstin,

                sales_type_id,

                line_id,



                address_line1,

                address_line2,

                city,

                state_name,

                state_code,

                pincode,



                opening_balance,

                opening_balance_type,

                credit_limit,

                credit_days,
                credit_restriction,



                status,

                created_by,

                updated_by,

                created_at,

                updated_at

            )

            VALUES

            (

                :branch_id,

                :customer_code,

                :customer_name,

                :mobile,

                :email,

                :gstin,

                :sales_type_id,

                :line_id,



                :address_line1,

                :address_line2,

                :city,

                :state_name,

                :state_code,

                :pincode,



                :opening_balance,

                :opening_balance_type,

                :credit_limit,

                :credit_days,
                :credit_restriction,



                :status,

                :created_by,

                :updated_by,

                NOW(),

                NOW()

            )';





        $params = [

            ':branch_id' =>

                $context['branch_id'],



            ':customer_code' =>

                $customerCode,



            ':created_by' =>

                (int)$access['user']['id'],



            ':updated_by' =>

                (int)$access['user']['id'],

        ];





        foreach (

            $clean as $key => $value

        ) {

            $params[':' . $key] =

                $value;

        }





        db()->prepare($sql)

            ->execute($params);





        $customerId =

            (int)db()->lastInsertId();

    }





    $new =

        customer_record(

            $context['branch_id'],

            $customerId

        );





    audit_log(

        (int)$access['user']['id'],

        $isUpdate

            ? ACTION_UPDATE

            : ACTION_CREATE,

        [

            'company_id' =>

                $context['company_id'],



            'branch_id' =>

                $context['branch_id'],



            'menu_id' =>

                (int)$access['menu']['id'],



            'record_id' =>

                $customerId,



            'old_data' =>

                $old,



            'new_data' =>

                $new,

        ]

    );





    json_success(

        $isUpdate

            ? 'Customer updated successfully.'

            : 'Customer created successfully.',

        [

            'customer' =>

                $new,

        ],

        $isUpdate

            ? 200

            : 201

    );

}





json_error(

    'Unsupported request.',

    405

);
    