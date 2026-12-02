<?php

declare(strict_types=1);



require_once dirname(__DIR__) . '/include/bootstrap.php';



if (!defined('ACTION_VIEW')) define('ACTION_VIEW', 1);

if (!defined('ACTION_CREATE')) define('ACTION_CREATE', 2);

if (!defined('ACTION_UPDATE')) define('ACTION_UPDATE', 3);

if (!defined('ACTION_DELETE')) define('ACTION_DELETE', 4);



const PROMO_FORM = 'promotion-form.php';

const PROMO_LIST = 'promotion-list.php';
const PROMO_TODAY = 'today-promotions.php';



function promo_ctx(array $user): array

{

    if ((int)($user['role_type'] ?? 0) === 2) {

        json_error('scheme is available only for tenant users.', 403);

    }



    $branchId = (int)($user['branch_id'] ?? 0);

    if ($branchId < 1) {

        json_error('No active branch is assigned to your account.', 403);

    }



    $stmt = db()->prepare(

        'SELECT b.id AS branch_id,b.company_id

         FROM branches b

         INNER JOIN companies c ON c.id=b.company_id

         WHERE b.id=:ctx_branch_id

           AND b.status=1

           AND c.status=1

         LIMIT 1'

    );

    $stmt->execute([':ctx_branch_id'=>$branchId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);



    if (!$row) {

        json_error('Your assigned branch is invalid or inactive.', 403);

    }



    return [

        'branch_id'=>(int)$row['branch_id'],

        'company_id'=>(int)$row['company_id'],

    ];

}



function promo_types(): array

{

    return [

        'FIXED_DISCOUNT' => 'Fixed Discount',

        'PERCENT_DISCOUNT' => 'Percent Discount',

        'QTY_FIXED_DISCOUNT' => 'Qty Fixed Discount',

        'QTY_PERCENT_DISCOUNT' => 'Qty Percent Discount',

        'BUY_X_GET_Y_SAME' => 'Buy X Get Y Same',

        'BUY_X_GET_Y_OTHER' => 'Buy X Get Y Other',

        'BUNDLE_PRICE' => 'Bundle Price',

        'SLAB_PRICE' => 'Slab Price',

        'AMOUNT_FIXED_DISCOUNT' => 'Amount Fixed Discount',

        'AMOUNT_PERCENT_DISCOUNT' => 'Amount Percent Discount',

        'BUY_X_GET_Y_DISCOUNT' => 'Buy X Get Y Discount',

        'NTH_ITEM_DISCOUNT' => 'Nth Item Discount',

        'CHEAPEST_ITEM_FREE' => 'Cheapest Item Free',

        'MIX_MATCH_QTY' => 'Mix & Match Qty',

        'MIX_MATCH_BOGO' => 'Mix & Match BOGO',

        'COMBO_FIXED_PRICE' => 'Combo Fixed Price',

        'FREE_GIFT' => 'Free Gift',

        'CASHBACK_CREDIT' => 'Cashback Credit',

        'COUPON_FIXED' => 'Coupon Fixed',

        'COUPON_PERCENT' => 'Coupon Percent',

        'PRICE_OVERRIDE' => 'Price Override',

        'MULTI_BUY_PRICE' => 'Multi Buy Price',

        'FREE_QTY_SLAB' => 'Free Qty Slab',

        'DISCOUNT_WITH_CAP' => 'Discount With Cap',

        'INVOICE_FREE_PRODUCT' => 'Invoice Free Product',

    ];

}



function promo_scope_types(): array

{

    return [

        'ALL_PRODUCTS'=>'All Products',

        'PRODUCT'=>'Product',

        'CATEGORY'=>'Category',

        'SUBCATEGORY'=>'Sub Category',

        'BRAND'=>'Brand',

        'SALES_TYPE'=>'Sales Type',

    ];

}



function promo_quantity_offer_types(): array

{

    return [

        'QTY_FIXED_DISCOUNT',

        'QTY_PERCENT_DISCOUNT',

        'BUY_X_GET_Y_SAME',

        'BUY_X_GET_Y_OTHER',

        'BUNDLE_PRICE',

        'SLAB_PRICE',

        'BUY_X_GET_Y_DISCOUNT',

        'NTH_ITEM_DISCOUNT',

        'CHEAPEST_ITEM_FREE',

        'MIX_MATCH_QTY',

        'MIX_MATCH_BOGO',

        'MULTI_BUY_PRICE',

        'FREE_QTY_SLAB',

    ];

}



function promo_reward_unit_types(): array

{

    return [

        'BUY_X_GET_Y_SAME',

        'BUY_X_GET_Y_OTHER',

        'MIX_MATCH_BOGO',

        'FREE_QTY_SLAB',

        'FREE_GIFT',

        'INVOICE_FREE_PRODUCT',

    ];

}



function promo_ref_id($value, string $type, string $label): int

{

    try {

        $id=(int)decryptReference(trim((string)$value), $type);

    } catch (Throwable $e) {

        json_error('Invalid '.$label.' reference.', 422);

    }



    if ($id < 1) json_error('Invalid '.$label.' reference.', 422);

    return $id;

}



function promo_id($value): int

{

    return promo_ref_id($value,'promotion','scheme');

}



function promo_date($value,string $field): string

{

    $value=trim((string)$value);

    $date=DateTime::createFromFormat('Y-m-d',$value);

    $errors=DateTime::getLastErrors();



    if (

        !$date ||

        ($errors!==false && ((int)$errors['warning_count']>0 || (int)$errors['error_count']>0)) ||

        $date->format('Y-m-d')!==$value

    ) {

        json_error('scheme validation failed.',422,[$field=>'Enter a valid date.']);

    }

    return $value;

}



function promo_num(array $data,string $key,int $scale=2): ?float

{

    if (!array_key_exists($key,$data) || trim((string)$data[$key])==='') return null;

    if (!is_numeric($data[$key])) {

        json_error('scheme validation failed.',422,[$key=>'Enter a valid number.']);

    }

    return round((float)$data[$key],$scale);

}



function promo_product_unit_info(PDO $pdo,int $branchId,int $productId): array

{

    /*

     * IMPORTANT:

     * scheme does NOT maintain another Product Unit table.

     *

     * Product Master is the source of truth:

     * products.primary_unit_id

     * products.secondary_unit_id

     * products.secondary_conversion

     *

     * 1 Primary Unit = secondary_conversion x Secondary Unit

     */

    $stmt=$pdo->prepare(

        'SELECT

            p.id,

            p.product_code,

            p.product_name,

            p.primary_unit_id,

            p.secondary_unit_id,

            p.secondary_conversion,



            pu.unit_name AS primary_unit_name,

            pu.unit_symbol AS primary_unit_symbol,



            su.unit_name AS secondary_unit_name,

            su.unit_symbol AS secondary_unit_symbol



         FROM products p



         INNER JOIN units pu

            ON pu.id=p.primary_unit_id

           AND pu.branch_id=p.branch_id



         LEFT JOIN units su

            ON su.id=p.secondary_unit_id

           AND su.branch_id=p.branch_id



         WHERE p.id=:unit_product_id

           AND p.branch_id=:unit_branch_id

           AND p.status=1

         LIMIT 1'

    );



    $stmt->execute([

        ':unit_product_id'=>$productId,

        ':unit_branch_id'=>$branchId,

    ]);



    $row=$stmt->fetch(PDO::FETCH_ASSOC);



    if (!$row) {

        json_error('Selected Product is invalid or inactive.',422);

    }



    $conversion=$row['secondary_conversion']===null

        ? null

        : (float)$row['secondary_conversion'];



    return [

        'id'=>(int)$row['id'],

        'product_code'=>(string)$row['product_code'],

        'product_name'=>(string)$row['product_name'],



        'primary_unit_id'=>(int)$row['primary_unit_id'],

        'primary_unit_name'=>(string)($row['primary_unit_name']??''),

        'primary_unit_symbol'=>(string)($row['primary_unit_symbol']??''),



        'secondary_unit_id'=>$row['secondary_unit_id']===null

            ? null

            : (int)$row['secondary_unit_id'],

        'secondary_unit_name'=>(string)($row['secondary_unit_name']??''),

        'secondary_unit_symbol'=>(string)($row['secondary_unit_symbol']??''),



        'secondary_conversion'=>$conversion,



        'has_primary'=>(int)$row['primary_unit_id']>0,

        'has_secondary'=>

            $row['secondary_unit_id']!==null &&

            (int)$row['secondary_unit_id']>0 &&

            $conversion!==null &&

            $conversion>0,

    ];

}



function promo_options(PDO $pdo,int $branchId): array

{

    $result=[

        'promotion_types'=>[],

        'scope_types'=>[],

        'products'=>[],

        'categories'=>[],

        'subcategories'=>[],

        'brands'=>[],

        'sales_types'=>[],



        /*

         * These are NOT Unit Master rows.

         * They tell scheme which already-configured Product unit to use.

         */

        'unit_basis'=>[

            ['value'=>'PRIMARY','label'=>'Primary / Base Unit'],

            ['value'=>'SECONDARY','label'=>'Secondary / Sales Unit'],

        ],

    ];



    foreach (promo_types() as $value=>$label) {

        $result['promotion_types'][]=[

            'value'=>$value,

            'label'=>$label,

        ];

    }



    foreach (promo_scope_types() as $value=>$label) {

        $result['scope_types'][]=[

            'value'=>$value,

            'label'=>$label,

        ];

    }



    /*

     * Product scope comes completely from existing Product Master.

     * No duplicate Unit / Conversion data is created for scheme.

     */

    $stmt=$pdo->prepare(

        'SELECT

            p.id,

            p.product_code,

            p.product_name,

            p.primary_unit_id,

            p.secondary_unit_id,

            p.secondary_conversion,



            pu.unit_name AS primary_unit_name,

            pu.unit_symbol AS primary_unit_symbol,



            su.unit_name AS secondary_unit_name,

            su.unit_symbol AS secondary_unit_symbol



         FROM products p



         INNER JOIN units pu

            ON pu.id=p.primary_unit_id

           AND pu.branch_id=p.branch_id



         LEFT JOIN units su

            ON su.id=p.secondary_unit_id

           AND su.branch_id=p.branch_id



         WHERE p.branch_id=:product_branch_id

           AND p.status=1



         ORDER BY p.product_name,p.product_code,p.id'

    );



    $stmt->execute([

        ':product_branch_id'=>$branchId,

    ]);



    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $primaryName=trim(

            (string)(

                $row['primary_unit_symbol']

                ?: $row['primary_unit_name']

                ?: 'Primary'

            )

        );



        $secondaryName=trim(

            (string)(

                $row['secondary_unit_symbol']

                ?: $row['secondary_unit_name']

                ?: ''

            )

        );



        $conversion=$row['secondary_conversion']===null

            ? null

            : (float)$row['secondary_conversion'];



        $text=(string)$row['product_code']

            .' - '

            .(string)$row['product_name']

            .' | Primary: '

            .$primaryName;



        if (

            $row['secondary_unit_id']!==null &&

            (int)$row['secondary_unit_id']>0 &&

            $secondaryName!=='' &&

            $conversion!==null &&

            $conversion>0

        ) {

            $text.=' | Secondary: '

                .$secondaryName

                .' | 1 '

                .$primaryName

                .' = '

                .rtrim(rtrim(number_format($conversion,3,'.',''),'0'),'.')

                .' '

                .$secondaryName;

        }



        $result['products'][]=[

            'id'=>(int)$row['id'],

            'ref'=>encryptReference(

                'product',

                (int)$row['id']

            ),

            'text'=>$text,



            'product_code'=>(string)$row['product_code'],

            'product_name'=>(string)$row['product_name'],



            'primary_unit_id'=>(int)$row['primary_unit_id'],

            'primary_unit_name'=>(string)($row['primary_unit_name']??''),

            'primary_unit_symbol'=>(string)($row['primary_unit_symbol']??''),



            'secondary_unit_id'=>$row['secondary_unit_id']===null

                ? null

                : (int)$row['secondary_unit_id'],

            'secondary_unit_name'=>(string)($row['secondary_unit_name']??''),

            'secondary_unit_symbol'=>(string)($row['secondary_unit_symbol']??''),



            'secondary_conversion'=>$conversion,



            'has_secondary'=>

                $row['secondary_unit_id']!==null &&

                (int)$row['secondary_unit_id']>0 &&

                $conversion!==null &&

                $conversion>0

                    ? 1

                    : 0,

        ];

    }



    /*

     * Current Product Master stores Category + Subcategory

     * in the same categories table:

     * parent_id IS NULL     => Category

     * parent_id IS NOT NULL => Subcategory

     */

    $stmt=$pdo->prepare(

        'SELECT id,category_name

         FROM categories

         WHERE branch_id=:category_branch_id

           AND parent_id IS NULL

           AND status=1

         ORDER BY category_name,id'

    );



    $stmt->execute([

        ':category_branch_id'=>$branchId,

    ]);



    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $result['categories'][]=[

            'id'=>(int)$row['id'],

            'ref'=>encryptReference(

                'category',

                (int)$row['id']

            ),

            'text'=>(string)$row['category_name'],

        ];

    }



    $stmt=$pdo->prepare(

        'SELECT

            s.id,

            s.category_name AS subcategory_name,

            p.category_name AS parent_category_name



         FROM categories s



         INNER JOIN categories p

            ON p.id=s.parent_id

           AND p.branch_id=s.branch_id

           AND p.parent_id IS NULL

           AND p.status=1



         WHERE s.branch_id=:subcategory_branch_id

           AND s.parent_id IS NOT NULL

           AND s.status=1



         ORDER BY p.category_name,s.category_name,s.id'

    );



    $stmt->execute([

        ':subcategory_branch_id'=>$branchId,

    ]);



    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $result['subcategories'][]=[

            /*

             * Subcategory is also a categories table row,

             * therefore it uses category reference encryption.

             */

            'ref'=>encryptReference(

                'category',

                (int)$row['id']

            ),

            'text'=>(string)$row['parent_category_name']

                .' / '

                .(string)$row['subcategory_name'],

        ];

    }



    $stmt=$pdo->prepare(

        'SELECT id,brand_name

         FROM brands

         WHERE branch_id=:brand_branch_id

           AND status=1

         ORDER BY brand_name,id'

    );



    $stmt->execute([

        ':brand_branch_id'=>$branchId,

    ]);



    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $result['brands'][]=[

            'id'=>(int)$row['id'],

            'ref'=>encryptReference(

                'brand',

                (int)$row['id']

            ),

            'text'=>(string)$row['brand_name'],

        ];

    }



    $stmt=$pdo->prepare(

        'SELECT id,seller_type_name

         FROM sales_types

         WHERE branch_id=:sales_type_branch_id

           AND status=1

         ORDER BY sort_order,seller_type_name,id'

    );



    $stmt->execute([

        ':sales_type_branch_id'=>$branchId,

    ]);



    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $result['sales_types'][]=[

            'id'=>(int)$row['id'],

            'ref'=>encryptReference(

                'sales_type',

                (int)$row['id']

            ),

            'text'=>(string)$row['seller_type_name'],

        ];

    }



    return $result;

}



function promo_scope_target(PDO $pdo,int $branchId,string $scopeType,string $ref): int

{

    if ($scopeType==='PRODUCT') {

        $id=promo_ref_id(

            $ref,

            'product',

            'Product'

        );



        $sql=

            'SELECT id

             FROM products

             WHERE id=:scope_id

               AND branch_id=:scope_branch_id

               AND status=1

             LIMIT 1';



    } elseif ($scopeType==='CATEGORY') {

        $id=promo_ref_id(

            $ref,

            'category',

            'Category'

        );



        $sql=

            'SELECT id

             FROM categories

             WHERE id=:scope_id

               AND branch_id=:scope_branch_id

               AND parent_id IS NULL

               AND status=1

             LIMIT 1';



    } elseif ($scopeType==='SUBCATEGORY') {

        /*

         * Subcategory is a child row in categories.

         */

        $id=promo_ref_id(

            $ref,

            'category',

            'Sub Category'

        );



        $sql=

            'SELECT s.id

             FROM categories s

             INNER JOIN categories p

                ON p.id=s.parent_id

               AND p.branch_id=s.branch_id

               AND p.parent_id IS NULL

               AND p.status=1

             WHERE s.id=:scope_id

               AND s.branch_id=:scope_branch_id

               AND s.parent_id IS NOT NULL

               AND s.status=1

             LIMIT 1';



    } elseif ($scopeType==='BRAND') {

        $id=promo_ref_id(

            $ref,

            'brand',

            'Brand'

        );



        $sql=

            'SELECT id

             FROM brands

             WHERE id=:scope_id

               AND branch_id=:scope_branch_id

               AND status=1

             LIMIT 1';



    } elseif ($scopeType==='SALES_TYPE') {

        $id=promo_ref_id(

            $ref,

            'sales_type',

            'Sales Type'

        );



        $sql=

            'SELECT id

             FROM sales_types

             WHERE id=:scope_id

               AND branch_id=:scope_branch_id

               AND status=1

             LIMIT 1';



    } else {

        json_error(

            'Invalid scheme scope type.',

            422

        );

    }



    $stmt=$pdo->prepare($sql);



    $stmt->execute([

        ':scope_id'=>$id,

        ':scope_branch_id'=>$branchId,

    ]);



    if (!$stmt->fetchColumn()) {

        json_error(

            'Selected scheme scope value is invalid or inactive.',

            422

        );

    }



    return $id;

}



function promo_scopes(PDO $pdo,int $branchId,$raw): array

{

    if (!is_array($raw) || !$raw) {

        json_error('scheme validation failed.',422,[

            'scopes'=>'Add at least one scope.'

        ]);

    }



    $valid=promo_scope_types();

    $bucket=[];

    $allProducts=false;



    foreach ($raw as $index=>$scope) {

        if (!is_array($scope)) continue;



        $type=strtoupper(trim((string)($scope['scope_type']??'')));



        if (!isset($valid[$type])) {

            json_error('scheme validation failed.',422,[

                'scopes'=>'Invalid Scope Type in row '.((int)$index+1).'.'

            ]);

        }



        if ($type==='ALL_PRODUCTS') {

            $allProducts=true;

            $bucket=['ALL_PRODUCTS'=>[0=>0]];

            continue;

        }



        if ($allProducts) {

            json_error('scheme validation failed.',422,[

                'scopes'=>'All Products cannot be combined with another scope.'

            ]);

        }



        $values=$scope['values']??[];

        if (!is_array($values) || !$values) {

            json_error('scheme validation failed.',422,[

                'scopes'=>$valid[$type].' requires at least one value.'

            ]);

        }



        if (!isset($bucket[$type])) $bucket[$type]=[];



        foreach ($values as $ref) {

            $id=promo_scope_target($pdo,$branchId,$type,(string)$ref);

            $bucket[$type][$id]=$id;

        }

    }



    $rows=[];

    foreach ($bucket as $type=>$ids) {

        foreach ($ids as $id) {

            $rows[]=['scope_type'=>$type,'scope_id'=>(int)$id];

        }

    }



    if (!$rows) {

        json_error('scheme validation failed.',422,[

            'scopes'=>'Add at least one valid scope.'

        ]);

    }



    return $rows;

}



function promo_validate_direct_product_units(

    PDO $pdo,

    int $branchId,

    array $scopes,

    string $buyBasis,

    string $rewardBasis

): void {

    foreach ($scopes as $scope) {

        if ($scope['scope_type']!=='PRODUCT') continue;



        $unit=promo_product_unit_info($pdo,$branchId,(int)$scope['scope_id']);



        if ($buyBasis==='SECONDARY' && !$unit['has_secondary']) {

            json_error(

                $unit['product_code'].' - '.$unit['product_name'].' has no Secondary Unit.',

                422,

                ['buy_unit_basis'=>'Secondary Unit is not available for every selected Product.']

            );

        }



        if ($rewardBasis==='SECONDARY' && !$unit['has_secondary']) {

            json_error(

                $unit['product_code'].' - '.$unit['product_name'].' has no Secondary Unit.',

                422,

                ['reward_unit_basis'=>'Secondary Unit is not available for every selected Product.']

            );

        }

    }

}



function promo_reward_product(PDO $pdo,int $branchId,$ref,string $basis): ?int

{

    $ref=trim((string)$ref);

    if ($ref==='') return null;



    $id=promo_ref_id($ref,'product','Free Product');

    $unit=promo_product_unit_info($pdo,$branchId,$id);



    if ($basis==='SECONDARY' && !$unit['has_secondary']) {

        json_error('Free Product has no Secondary Unit.',422,[

            'reward_unit_basis'=>'Secondary Unit is not available for the Free Product.'

        ]);

    }



    return $id;

}



function promo_slabs(string $type,$raw): array

{

    if (!in_array($type,['SLAB_PRICE','MULTI_BUY_PRICE','FREE_QTY_SLAB'],true)) {

        return [];

    }



    if (!is_array($raw) || !$raw) {

        json_error('scheme validation failed.',422,['slabs'=>'Add at least one slab.']);

    }



    $rows=[];



    foreach ($raw as $index=>$row) {

        $min=isset($row['min_qty']) && $row['min_qty']!=='' ? (float)$row['min_qty'] : 0.0;

        $max=isset($row['max_qty']) && $row['max_qty']!=='' ? (float)$row['max_qty'] : null;

        $price=isset($row['offer_price']) && $row['offer_price']!=='' ? (float)$row['offer_price'] : null;

        $free=isset($row['free_qty']) && $row['free_qty']!=='' ? (float)$row['free_qty'] : null;



        if ($min<=0) {

            json_error('scheme validation failed.',422,[

                'slabs'=>'Qty must be greater than zero in row '.((int)$index+1).'.'

            ]);

        }



        if ($max!==null && $max<$min) {

            json_error('scheme validation failed.',422,[

                'slabs'=>'Qty To cannot be less than Qty From in row '.((int)$index+1).'.'

            ]);

        }



        if (in_array($type,['SLAB_PRICE','MULTI_BUY_PRICE'],true) && ($price===null || $price<0)) {

            json_error('scheme validation failed.',422,[

                'slabs'=>'Offer Price is required in row '.((int)$index+1).'.'

            ]);

        }



        if ($type==='FREE_QTY_SLAB' && ($free===null || $free<=0)) {

            json_error('scheme validation failed.',422,[

                'slabs'=>'Free Qty is required in row '.((int)$index+1).'.'

            ]);

        }



        if ($type==='MULTI_BUY_PRICE') $max=null;



        $rows[]=[

            'min_qty'=>round($min,3),

            'max_qty'=>$max===null?null:round($max,3),

            'offer_price'=>$price===null?null:round($price,2),

            'free_qty'=>$free===null?null:round($free,3),

            'sort_order'=>((int)$index+1),

        ];

    }



    return $rows;

}



function promo_main(PDO $pdo,int $branchId,array $data,array $scopes): array

{

    $type=strtoupper(trim((string)($data['promotion_type']??'')));



    if (!isset(promo_types()[$type])) {

        json_error('scheme validation failed.',422,[

            'promotion_type'=>'Select a valid Offer Type.'

        ]);

    }



    $validFrom=promo_date($data['valid_from']??'','valid_from');

    $validTo=promo_date($data['valid_to']??'','valid_to');



    if ($validFrom>$validTo) {

        json_error('scheme validation failed.',422,[

            'valid_to'=>'To Date cannot be before From Date.'

        ]);

    }



    $status=(int)($data['status']??1);

    if (!in_array($status,[0,1],true)) {

        json_error('scheme validation failed.',422,['status'=>'Select a valid Status.']);

    }



    $buyBasis=strtoupper(trim((string)($data['buy_unit_basis']??'NONE')));

    $rewardBasis=strtoupper(trim((string)($data['reward_unit_basis']??'NONE')));



    $quantityTypes=promo_quantity_offer_types();

    $rewardUnitTypes=promo_reward_unit_types();



    if (in_array($type,$quantityTypes,true)) {

        if (!in_array($buyBasis,['PRIMARY','SECONDARY'],true)) {

            json_error('scheme validation failed.',422,[

                'buy_unit_basis'=>'Select Buy Unit.'

            ]);

        }

    } else {

        $buyBasis='NONE';

    }



    if (in_array($type,$rewardUnitTypes,true)) {

        if (!in_array($rewardBasis,['PRIMARY','SECONDARY'],true)) {

            json_error('scheme validation failed.',422,[

                'reward_unit_basis'=>'Select Free / Reward Unit.'

            ]);

        }

    } else {

        $rewardBasis='NONE';

    }



    promo_validate_direct_product_units(

        $pdo,

        $branchId,

        $scopes,

        $buyBasis,

        $rewardBasis

    );



    $buyQty=promo_num($data,'buy_qty',3);

    $getQty=promo_num($data,'get_qty',3);

    $minAmount=promo_num($data,'min_amount',2);

    $discountValue=promo_num($data,'discount_value',2);

    $discountPercent=promo_num($data,'discount_percent',3);

    $maxDiscount=promo_num($data,'max_discount',2);

    $promoPrice=promo_num($data,'promo_price',2);

    $rewardQty=promo_num($data,'reward_qty',3);

    $creditAmount=promo_num($data,'credit_amount',2);

    $couponCode=strtoupper(trim((string)($data['coupon_code']??'')));



    $rewardProductId=promo_reward_product(

        $pdo,

        $branchId,

        $data['reward_product_ref']??'',

        $rewardBasis

    );



    $positive=function($value,string $field,string $message): void {

        if ($value===null || $value<=0) {

            json_error('scheme validation failed.',422,[$field=>$message]);

        }

    };



    $nonNegative=function($value,string $field,string $message): void {

        if ($value===null || $value<0) {

            json_error('scheme validation failed.',422,[$field=>$message]);

        }

    };



    $percent=function($value): void {

        if ($value===null || $value<=0 || $value>100) {

            json_error('scheme validation failed.',422,[

                'discount_percent'=>'Discount % must be greater than 0 and not more than 100.'

            ]);

        }

    };



    switch ($type) {

        case 'FIXED_DISCOUNT':

            $positive($discountValue,'discount_value','Discount Amount is required.');

            break;



        case 'PERCENT_DISCOUNT':

            $percent($discountPercent);

            break;



        case 'QTY_FIXED_DISCOUNT':

            $positive($buyQty,'buy_qty','Buy Qty is required.');

            $positive($discountValue,'discount_value','Discount Amount is required.');

            break;



        case 'QTY_PERCENT_DISCOUNT':

            $positive($buyQty,'buy_qty','Buy Qty is required.');

            $percent($discountPercent);

            break;



        case 'BUY_X_GET_Y_SAME':

            $positive($buyQty,'buy_qty','Buy Qty is required.');

            $positive($getQty,'get_qty','Free Qty is required.');

            break;



        case 'BUY_X_GET_Y_OTHER':

            $positive($buyQty,'buy_qty','Buy Qty is required.');

            if ($rewardProductId===null) {

                json_error('scheme validation failed.',422,[

                    'reward_product_ref'=>'Free Product is required.'

                ]);

            }

            $positive($rewardQty,'reward_qty','Free Qty is required.');

            break;



        case 'BUNDLE_PRICE':

            $positive($buyQty,'buy_qty','Bundle Qty is required.');

            $nonNegative($promoPrice,'promo_price','Bundle Price is required.');

            break;



        case 'AMOUNT_FIXED_DISCOUNT':

            $positive($minAmount,'min_amount','Minimum Amount is required.');

            $positive($discountValue,'discount_value','Discount Amount is required.');

            break;



        case 'AMOUNT_PERCENT_DISCOUNT':

            $positive($minAmount,'min_amount','Minimum Amount is required.');

            $percent($discountPercent);

            break;



        case 'BUY_X_GET_Y_DISCOUNT':

            $positive($buyQty,'buy_qty','Buy Qty is required.');

            $positive($getQty,'get_qty','Discounted Qty is required.');

            $percent($discountPercent);

            break;



        case 'NTH_ITEM_DISCOUNT':

            $positive($buyQty,'buy_qty','Nth Item Qty is required.');

            $percent($discountPercent);

            break;



        case 'CHEAPEST_ITEM_FREE':

            $positive($buyQty,'buy_qty','Qualifying Qty is required.');

            break;



        case 'MIX_MATCH_QTY':

            $positive($buyQty,'buy_qty','Qualifying Qty is required.');

            $positive($discountValue,'discount_value','Discount Amount is required.');

            break;



        case 'MIX_MATCH_BOGO':

            $positive($buyQty,'buy_qty','Buy Qty is required.');

            $positive($getQty,'get_qty','Free Qty is required.');

            break;



        case 'COMBO_FIXED_PRICE':

            $nonNegative($promoPrice,'promo_price','Combo Price is required.');

            break;



        case 'FREE_GIFT':

        case 'INVOICE_FREE_PRODUCT':

            $positive($minAmount,'min_amount','Minimum Amount is required.');

            if ($rewardProductId===null) {

                json_error('scheme validation failed.',422,[

                    'reward_product_ref'=>'Free Product is required.'

                ]);

            }

            $positive($rewardQty,'reward_qty','Free Qty is required.');

            break;



        case 'CASHBACK_CREDIT':

            $positive($minAmount,'min_amount','Minimum Amount is required.');

            $positive($creditAmount,'credit_amount','Customer Credit is required.');

            break;



        case 'COUPON_FIXED':

            if ($couponCode==='') {

                json_error('scheme validation failed.',422,['coupon_code'=>'Coupon Code is required.']);

            }

            $positive($discountValue,'discount_value','Discount Amount is required.');

            break;



        case 'COUPON_PERCENT':

            if ($couponCode==='') {

                json_error('scheme validation failed.',422,['coupon_code'=>'Coupon Code is required.']);

            }

            $percent($discountPercent);

            break;



        case 'PRICE_OVERRIDE':

            $nonNegative($promoPrice,'promo_price','Promotional Selling Price is required.');

            break;



        case 'DISCOUNT_WITH_CAP':

            $percent($discountPercent);

            $positive($maxDiscount,'max_discount','Maximum Discount is required.');

            break;

    }



    return [

        'promotion_type'=>$type,

        'buy_unit_basis'=>$buyBasis,

        'reward_unit_basis'=>$rewardBasis,

        'valid_from'=>$validFrom,

        'valid_to'=>$validTo,

        'buy_qty'=>$buyQty,

        'get_qty'=>$getQty,

        'min_amount'=>$minAmount,

        'discount_value'=>$discountValue,

        'discount_percent'=>$discountPercent,

        'max_discount'=>$maxDiscount,

        'promo_price'=>$promoPrice,

        'reward_product_id'=>$rewardProductId,

        'reward_qty'=>$rewardQty,

        'credit_amount'=>$creditAmount,

        'coupon_code'=>$couponCode===''?null:$couponCode,

        'status'=>$status,

    ];

}



function promo_insert_scopes(PDO $pdo,int $promotionId,array $scopes): void

{

    $stmt=$pdo->prepare(

        'INSERT INTO promotion_scopes

         (promotion_id,scope_type,scope_id,created_at)

         VALUES

         (:scope_promotion_id,:scope_type,:scope_id,NOW())'

    );



    foreach ($scopes as $scope) {

        $stmt->execute([

            ':scope_promotion_id'=>$promotionId,

            ':scope_type'=>$scope['scope_type'],

            ':scope_id'=>$scope['scope_id'],

        ]);

    }

}



function promo_insert_slabs(PDO $pdo,int $promotionId,array $slabs): void

{

    if (!$slabs) return;



    $stmt=$pdo->prepare(

        'INSERT INTO promotion_slabs

         (promotion_id,min_qty,max_qty,offer_price,free_qty,sort_order,created_at)

         VALUES

         (:slab_promotion_id,:min_qty,:max_qty,:offer_price,:free_qty,:sort_order,NOW())'

    );



    foreach ($slabs as $row) {

        $stmt->execute([

            ':slab_promotion_id'=>$promotionId,

            ':min_qty'=>$row['min_qty'],

            ':max_qty'=>$row['max_qty'],

            ':offer_price'=>$row['offer_price'],

            ':free_qty'=>$row['free_qty'],

            ':sort_order'=>$row['sort_order'],

        ]);

    }

}



function promo_scope_ref(string $type,int $id): string

{

    if ($type==='PRODUCT') {

        return encryptReference('product',$id);

    }



    if ($type==='CATEGORY' || $type==='SUBCATEGORY') {

        return encryptReference('category',$id);

    }



    if ($type==='BRAND') {

        return encryptReference('brand',$id);

    }



    if ($type==='SALES_TYPE') {

        return encryptReference('sales_type',$id);

    }



    return '';

}



function promo_scope_name(PDO $pdo,int $branchId,string $type,int $id): string

{

    if ($type==='ALL_PRODUCTS') {

        return 'All Products';

    }



    if ($type==='PRODUCT') {

        $sql=

            'SELECT CONCAT(product_code,\' - \',product_name)

             FROM products

             WHERE id=:name_id

               AND branch_id=:name_branch_id';



    } elseif ($type==='CATEGORY') {

        $sql=

            'SELECT category_name

             FROM categories

             WHERE id=:name_id

               AND branch_id=:name_branch_id

               AND parent_id IS NULL';



    } elseif ($type==='SUBCATEGORY') {

        $sql=

            'SELECT CONCAT(p.category_name,\' / \',s.category_name)

             FROM categories s

             INNER JOIN categories p

                ON p.id=s.parent_id

               AND p.branch_id=s.branch_id

               AND p.parent_id IS NULL

             WHERE s.id=:name_id

               AND s.branch_id=:name_branch_id

               AND s.parent_id IS NOT NULL';



    } elseif ($type==='BRAND') {

        $sql=

            'SELECT brand_name

             FROM brands

             WHERE id=:name_id

               AND branch_id=:name_branch_id';



    } else {

        $sql=

            'SELECT seller_type_name

             FROM sales_types

             WHERE id=:name_id

               AND branch_id=:name_branch_id';

    }



    $stmt=$pdo->prepare($sql);



    $stmt->execute([

        ':name_id'=>$id,

        ':name_branch_id'=>$branchId,

    ]);



    return (string)(

        $stmt->fetchColumn()

        ?: ''

    );

}



function promo_load(PDO $pdo,int $branchId,int $promotionId): array

{

    $stmt=$pdo->prepare(

        'SELECT

            p.*,

            rp.product_code AS reward_product_code,

            rp.product_name AS reward_product_name

         FROM promotions p

         LEFT JOIN products rp ON rp.id=p.reward_product_id

         WHERE p.id=:load_promotion_id

           AND p.branch_id=:load_branch_id

           AND p.is_deleted=0

         LIMIT 1'

    );

    $stmt->execute([

        ':load_promotion_id'=>$promotionId,

        ':load_branch_id'=>$branchId,

    ]);



    $row=$stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) json_error('scheme was not found.',404);



    $scopeStmt=$pdo->prepare(

        'SELECT scope_type,scope_id

         FROM promotion_scopes

         WHERE promotion_id=:load_scope_promotion_id

         ORDER BY id'

    );

    $scopeStmt->execute([':load_scope_promotion_id'=>$promotionId]);



    $grouped=[];

    foreach ($scopeStmt->fetchAll(PDO::FETCH_ASSOC) as $scope) {

        $type=(string)$scope['scope_type'];

        $id=(int)$scope['scope_id'];



        if (!isset($grouped[$type])) {

            $grouped[$type]=[

                'scope_type'=>$type,

                'values'=>[],

            ];

        }



        if ($type!=='ALL_PRODUCTS') {

            $grouped[$type]['values'][]=[

                'id'=>$id,

                'ref'=>promo_scope_ref($type,$id),

                'name'=>promo_scope_name($pdo,$branchId,$type,$id),

            ];

        }

    }



    $slabStmt=$pdo->prepare(

        'SELECT min_qty,max_qty,offer_price,free_qty

         FROM promotion_slabs

         WHERE promotion_id=:load_slab_promotion_id

         ORDER BY sort_order,id'

    );

    $slabStmt->execute([':load_slab_promotion_id'=>$promotionId]);



    $slabs=[];

    foreach ($slabStmt->fetchAll(PDO::FETCH_ASSOC) as $slab) {

        $slabs[]=[

            'min_qty'=>(float)$slab['min_qty'],

            'max_qty'=>$slab['max_qty']===null?null:(float)$slab['max_qty'],

            'offer_price'=>$slab['offer_price']===null?null:(float)$slab['offer_price'],

            'free_qty'=>$slab['free_qty']===null?null:(float)$slab['free_qty'],

        ];

    }



    return [

        'ref'=>encryptReference('promotion',(int)$row['id']),

        'promotion_type'=>(string)$row['promotion_type'],

        'buy_unit_basis'=>(string)($row['buy_unit_basis']??'NONE'),

        'reward_unit_basis'=>(string)($row['reward_unit_basis']??'NONE'),

        'valid_from'=>(string)$row['valid_from'],

        'valid_to'=>(string)$row['valid_to'],

        'buy_qty'=>$row['buy_qty']===null?null:(float)$row['buy_qty'],

        'get_qty'=>$row['get_qty']===null?null:(float)$row['get_qty'],

        'min_amount'=>$row['min_amount']===null?null:(float)$row['min_amount'],

        'discount_value'=>$row['discount_value']===null?null:(float)$row['discount_value'],

        'discount_percent'=>$row['discount_percent']===null?null:(float)$row['discount_percent'],

        'max_discount'=>$row['max_discount']===null?null:(float)$row['max_discount'],

        'promo_price'=>$row['promo_price']===null?null:(float)$row['promo_price'],

        'reward_product_id'=>$row['reward_product_id']===null?null:(int)$row['reward_product_id'],

        'reward_product_ref'=>$row['reward_product_id']===null?'':encryptReference('product',(int)$row['reward_product_id']),

        'reward_qty'=>$row['reward_qty']===null?null:(float)$row['reward_qty'],

        'credit_amount'=>$row['credit_amount']===null?null:(float)$row['credit_amount'],

        'coupon_code'=>(string)($row['coupon_code']??''),

        'status'=>(int)$row['status'],

        'scopes'=>array_values($grouped),

        'slabs'=>$slabs,

    ];

}



function promo_status(array $row): array

{

    if ((int)$row['status']!==1) return ['key'=>'inactive','label'=>'Inactive'];



    $today=date('Y-m-d');



    if ((string)$row['valid_from']>$today) return ['key'=>'upcoming','label'=>'Upcoming'];

    if ((string)$row['valid_to']<$today) return ['key'=>'expired','label'=>'Expired'];



    return ['key'=>'active','label'=>'Active'];

}



function promo_unit_rule(array $row): string

{

    $buy=(string)($row['buy_unit_basis']??'NONE');

    $reward=(string)($row['reward_unit_basis']??'NONE');



    $label=function(string $value): string {

        if ($value==='PRIMARY') return 'Primary';

        if ($value==='SECONDARY') return 'Secondary';

        return '—';

    };



    if ($reward!=='NONE') {

        return $label($buy).' → '.$label($reward);

    }



    return $label($buy);

}



function promo_list(PDO $pdo,int $branchId): array

{

    $stmt=$pdo->prepare(

        'SELECT

            id,promotion_type,

            buy_unit_basis,reward_unit_basis,

            valid_from,valid_to,status,

            buy_qty,get_qty,min_amount,discount_value,discount_percent,

            max_discount,promo_price,reward_qty,credit_amount,coupon_code

         FROM promotions

         WHERE branch_id=:list_branch_id

           AND is_deleted=0

         ORDER BY id DESC'

    );

    $stmt->execute([':list_branch_id'=>$branchId]);



    $summary=[

        'total'=>0,

        'active'=>0,

        'upcoming'=>0,

        'expired'=>0,

    ];



    $rows=[];

    $types=promo_types();

    $scopeLabels=promo_scope_types();



    $scopeStmt=$pdo->prepare(

        'SELECT scope_type,scope_id

         FROM promotion_scopes

         WHERE promotion_id=:list_scope_promotion_id

         ORDER BY id'

    );



    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $status=promo_status($row);

        $summary['total']++;



        if (isset($summary[$status['key']])) {

            $summary[$status['key']]++;

        }



        $scopeStmt->execute([

            ':list_scope_promotion_id'=>(int)$row['id'],

        ]);



        $parts=[];

        $firstScope='';

        foreach ($scopeStmt->fetchAll(PDO::FETCH_ASSOC) as $scope) {

            if ($firstScope==='') $firstScope=(string)$scope['scope_type'];

            $type=(string)$scope['scope_type'];

            if ($type==='ALL_PRODUCTS') {

                $parts[]='All Products';

                continue;

            }



            $name=promo_scope_name(

                $pdo,

                $branchId,

                $type,

                (int)$scope['scope_id']

            );



            if ($name!=='') {

                $parts[]=($scopeLabels[$type]??$type).': '.$name;

            }

        }



        $ref=encryptReference('promotion',(int)$row['id']);



        $details=[];

        $amountLabels=[

            'buy_qty'=>'Buy Qty', 'get_qty'=>'Get Qty',

            'min_amount'=>'Min ₹', 'discount_value'=>'Discount ₹',

            'discount_percent'=>'Discount %', 'max_discount'=>'Cap ₹',

            'promo_price'=>'Promo Price ₹', 'reward_qty'=>'Reward Qty',

            'credit_amount'=>'Credit ₹',

        ];

        foreach ($amountLabels as $column=>$label) {

            if ($row[$column]!==null && (string)$row[$column]!=='') {

                $details[]=$label.': '.rtrim(rtrim(number_format((float)$row[$column],3,'.',''),'0'),'.');

            }

        }

        if (trim((string)($row['coupon_code']??''))!=='') {

            $details[]='Coupon: '.(string)$row['coupon_code'];

        }



        $rows[]=[

            'ref'=>$ref,

            'valid_from'=>(string)$row['valid_from'],

            'valid_to'=>(string)$row['valid_to'],

            'status'=>(int)$row['status'],

            'scope_type_label'=>$scopeLabels[$firstScope]??($firstScope?:'—'),

            'offer_summary'=>implode(' · ',$details),

                'promotion_type_label'=>$types[$row['promotion_type']]??(string)$row['promotion_type'],

            'applies_to'=>implode(', ',$parts),

            'unit_rule'=>promo_unit_rule($row),

            'validity'=>date('d-m-Y',strtotime((string)$row['valid_from']))

                .' → '

                .date('d-m-Y',strtotime((string)$row['valid_to'])),

            'status_label'=>$status['label'],

            'edit_url'=>'promotion-form.php?ref='.rawurlencode($ref),

        ];

    }



    return [

        'rows'=>$rows,

        'summary'=>$summary,

    ];

}



$method=request_method();

$pdo=db();



/*
 * Today's Promotions: independent, read-only View permission.
 * Do not reuse scheme Form's access check, otherwise users with
 * Today's Promotions View only would incorrectly receive HTTP 403.
 */
if ($method==='GET' && isset($_GET['today_list'])) {
    $access=require_permission(PROMO_TODAY,ACTION_VIEW);
    $ctx=promo_ctx($access['user']);

    $list=promo_list($pdo,$ctx['branch_id']);
    foreach ($list['rows'] as &$row) {
        // Management URL is not required in a read-only report response.
        unset($row['edit_url']);
    }
    unset($row);

    // Access to manage promotions must independently belong to the form.
    $formActions=effective_actions_for_menu($access['user'],menu_by_path(PROMO_FORM));
    $canManage=in_array(ACTION_VIEW,$formActions,true)
        && (in_array(ACTION_CREATE,$formActions,true)
            || in_array(ACTION_UPDATE,$formActions,true)
            || in_array(ACTION_DELETE,$formActions,true));

    json_success('Today scheme Rules loaded.',[
        'rows'=>$list['rows'],
        'summary'=>$list['summary'],
        'allowed_actions'=>$access['actions'],
        'can_manage'=>$canManage,
    ]);
}

if ($method==='GET' && isset($_GET['today_ref'])) {
    $access=require_permission(PROMO_TODAY,ACTION_VIEW);
    $ctx=promo_ctx($access['user']);
    json_success('Today scheme details loaded.',[
        'promotion'=>promo_load($pdo,$ctx['branch_id'],promo_id($_GET['today_ref'])),
        'allowed_actions'=>$access['actions'],
    ]);
}

if ($method==='GET' && isset($_GET['options'])) {

    $access=require_permission(PROMO_FORM,ACTION_VIEW);

    $ctx=promo_ctx($access['user']);



    json_success('scheme Rule options loaded.',[

        'options'=>promo_options($pdo,$ctx['branch_id']),

        'allowed_actions'=>$access['actions'],

    ]);

}



/* Single-page scheme Form: show saved rules in its existing table.

 * Read permission belongs to promotion-form.php; the legacy list page is

 * not required. Existing list endpoint remains compatible.

 */

if ($method==='GET' && isset($_GET['inline_list'])) {

    $access=require_permission(PROMO_FORM,ACTION_VIEW);

    $ctx=promo_ctx($access['user']);

    $list=promo_list($pdo,$ctx['branch_id']);

    // Existing rows are editable immediately when the user has Update permission.

    // Reuse the existing schema and promo_load() response; no extra client requests.

    $canUpdate=in_array(ACTION_UPDATE, array_map('intval', (array)$access['actions']), true);

    foreach ($list['rows'] as &$item) {

        $id=promo_id($item['ref']);

        // Stable render key, NOT a permission/auth reference. Mutations still require encrypted ref.

        $item['row_key']=(string)$id;

        if ($canUpdate) {

            $detail=promo_load($pdo,$ctx['branch_id'],$id);

            // Preserve the encrypted list reference used by the client API operations.

            $detail['ref']=$item['ref'];

            $item['promotion']=$detail;

        }

    }

    unset($item);

    json_success('scheme Rules loaded.',[

        'rows'=>$list['rows'],

        'summary'=>$list['summary'],

        'allowed_actions'=>$access['actions'],

    ]);

}



if ($method==='GET' && isset($_GET['list'])) {

    $access=require_permission(PROMO_LIST,ACTION_VIEW);

    $ctx=promo_ctx($access['user']);



    $formActions=effective_actions_for_menu(

        $access['user'],

        menu_by_path(PROMO_FORM)

    );



    $list=promo_list($pdo,$ctx['branch_id']);

    $options=promo_options($pdo,$ctx['branch_id']);



    json_success('scheme Rules loaded.',[

        'rows'=>$list['rows'],

        'summary'=>$list['summary'],

        'promotion_types'=>$options['promotion_types'],

        'list_actions'=>$access['actions'],

        'form_actions'=>$formActions,

    ]);

}



if ($method==='GET' && isset($_GET['ref'])) {

    $access=require_permission(PROMO_FORM,ACTION_VIEW);

    $ctx=promo_ctx($access['user']);



    json_success('scheme Rule loaded.',[

        'promotion'=>promo_load(

            $pdo,

            $ctx['branch_id'],

            promo_id($_GET['ref'])

        ),

        'options'=>promo_options($pdo,$ctx['branch_id']),

        'allowed_actions'=>$access['actions'],

    ]);

}





/*

|--------------------------------------------------------------------------

| Batch Create scheme Rules

|--------------------------------------------------------------------------

| One selected Product / Category / Sub Category / Brand / Sales Type

| is saved as one independent scheme row.

|

| Therefore each selected value owns its own:

| - Offer Type

| - From Date

| - To Date

| - Status

| - Unit basis

| - Offer details

|--------------------------------------------------------------------------

*/

if ($method==='POST') {

    $batchData=request_data();



    if (isset($batchData['rules']) && is_array($batchData['rules'])) {

        $access=require_permission(PROMO_FORM,ACTION_CREATE);

        $ctx=promo_ctx($access['user']);



        $branchId=$ctx['branch_id'];

        $userId=(int)$access['user']['id'];

        $rules=$batchData['rules'];



        if (!$rules) {

            json_error(

                'Add at least one scheme Rule.',

                422,

                ['rules'=>'Add at least one scheme Rule.']

            );

        }



        $prepared=[];



        foreach ($rules as $index=>$rule) {

            if (!is_array($rule)) {

                json_error(

                    'Invalid scheme Rule in row '.((int)$index+1).'.',

                    422

                );

            }



            $scopeType=strtoupper(

                trim((string)($rule['scope_type']??''))

            );



            $scopeRef=trim(

                (string)($rule['scope_ref']??'')

            );



            if ($scopeType==='ALL_PRODUCTS') {

                $rawScopes=[

                    [

                        'scope_type'=>'ALL_PRODUCTS',

                        'values'=>[]

                    ]

                ];

            } else {

                if ($scopeRef==='') {

                    json_error(

                        'scheme Rule '.((int)$index+1).' requires a Scope value.',

                        422

                    );

                }



                $rawScopes=[

                    [

                        'scope_type'=>$scopeType,

                        'values'=>[$scopeRef]

                    ]

                ];

            }



            $scopes=promo_scopes(

                $pdo,

                $branchId,

                $rawScopes

            );



            $main=promo_main(

                $pdo,

                $branchId,

                $rule,

                $scopes

            );



            $slabs=promo_slabs(

                $main['promotion_type'],

                $rule['slabs']??[]

            );



            $prepared[]=[

                'scopes'=>$scopes,

                'main'=>$main,

                'slabs'=>$slabs

            ];

        }



        $createdIds=[];



        try {

            $pdo->beginTransaction();



            foreach ($prepared as $preparedRule) {

                $main=$preparedRule['main'];



                $stmt=$pdo->prepare(

                    'INSERT INTO promotions

                     (

                        branch_id,promotion_type,

                        buy_unit_basis,reward_unit_basis,

                        valid_from,valid_to,

                        buy_qty,get_qty,min_amount,

                        discount_value,discount_percent,max_discount,promo_price,

                        reward_product_id,reward_qty,credit_amount,coupon_code,

                        status,is_deleted,

                        created_by,updated_by,created_at,updated_at

                     )

                     VALUES

                     (

                        :batch_branch_id,:batch_type,

                        :batch_buy_basis,:batch_reward_basis,

                        :batch_valid_from,:batch_valid_to,

                        :batch_buy_qty,:batch_get_qty,:batch_min_amount,

                        :batch_discount_value,:batch_discount_percent,:batch_max_discount,:batch_promo_price,

                        :batch_reward_product_id,:batch_reward_qty,:batch_credit_amount,:batch_coupon_code,

                        :batch_status,0,

                        :batch_created_by,:batch_updated_by,NOW(),NOW()

                     )'

                );



                $stmt->execute([

                    ':batch_branch_id'=>$branchId,

                    ':batch_type'=>$main['promotion_type'],

                    ':batch_buy_basis'=>$main['buy_unit_basis'],

                    ':batch_reward_basis'=>$main['reward_unit_basis'],

                    ':batch_valid_from'=>$main['valid_from'],

                    ':batch_valid_to'=>$main['valid_to'],

                    ':batch_buy_qty'=>$main['buy_qty'],

                    ':batch_get_qty'=>$main['get_qty'],

                    ':batch_min_amount'=>$main['min_amount'],

                    ':batch_discount_value'=>$main['discount_value'],

                    ':batch_discount_percent'=>$main['discount_percent'],

                    ':batch_max_discount'=>$main['max_discount'],

                    ':batch_promo_price'=>$main['promo_price'],

                    ':batch_reward_product_id'=>$main['reward_product_id'],

                    ':batch_reward_qty'=>$main['reward_qty'],

                    ':batch_credit_amount'=>$main['credit_amount'],

                    ':batch_coupon_code'=>$main['coupon_code'],

                    ':batch_status'=>$main['status'],

                    ':batch_created_by'=>$userId,

                    ':batch_updated_by'=>$userId,

                ]);



                $promotionId=(int)$pdo->lastInsertId();



                promo_insert_scopes(

                    $pdo,

                    $promotionId,

                    $preparedRule['scopes']

                );



                promo_insert_slabs(

                    $pdo,

                    $promotionId,

                    $preparedRule['slabs']

                );



                $createdIds[]=$promotionId;

            }



            $pdo->commit();



            foreach ($createdIds as $createdId) {

                audit_log(

                    $userId,

                    ACTION_CREATE,

                    [

                        'company_id'=>$ctx['company_id'],

                        'branch_id'=>$branchId,

                        'menu_id'=>(int)$access['menu']['id'],

                        'record_id'=>$createdId,

                    ]

                );

            }



            $refs=[];

            foreach ($createdIds as $createdId) {

                $refs[]=encryptReference(

                    'promotion',

                    $createdId

                );

            }



            json_success(

                count($createdIds).' scheme Rule(s) created successfully.',

                [

                    'count'=>count($createdIds),

                    'refs'=>$refs

                ]

            );



        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();

            }



            throw $e;

        }

    }

}



if ($method==='POST' || $method==='PUT') {

    $permission=$method==='POST'?ACTION_CREATE:ACTION_UPDATE;

    $access=require_permission(PROMO_FORM,$permission);

    $ctx=promo_ctx($access['user']);



    $branchId=$ctx['branch_id'];

    $userId=(int)$access['user']['id'];

    $data=request_data();



    $promotionId=0;

    $old=null;



    if ($method==='PUT') {

        $promotionId=promo_id($data['ref']??'');

        $old=promo_load($pdo,$branchId,$promotionId);

    }



    $scopes=promo_scopes($pdo,$branchId,$data['scopes']??[]);

    $main=promo_main($pdo,$branchId,$data,$scopes);

    $slabs=promo_slabs($main['promotion_type'],$data['slabs']??[]);



    try {

        $pdo->beginTransaction();



        if ($method==='POST') {

            $stmt=$pdo->prepare(

                'INSERT INTO promotions

                 (

                    branch_id,promotion_type,

                    buy_unit_basis,reward_unit_basis,

                    valid_from,valid_to,

                    buy_qty,get_qty,min_amount,

                    discount_value,discount_percent,max_discount,promo_price,

                    reward_product_id,reward_qty,credit_amount,coupon_code,

                    status,is_deleted,

                    created_by,updated_by,created_at,updated_at

                 )

                 VALUES

                 (

                    :create_branch_id,:create_type,

                    :create_buy_basis,:create_reward_basis,

                    :create_valid_from,:create_valid_to,

                    :create_buy_qty,:create_get_qty,:create_min_amount,

                    :create_discount_value,:create_discount_percent,:create_max_discount,:create_promo_price,

                    :create_reward_product_id,:create_reward_qty,:create_credit_amount,:create_coupon_code,

                    :create_status,0,

                    :create_created_by,:create_updated_by,NOW(),NOW()

                 )'

            );



            $stmt->execute([

                ':create_branch_id'=>$branchId,

                ':create_type'=>$main['promotion_type'],

                ':create_buy_basis'=>$main['buy_unit_basis'],

                ':create_reward_basis'=>$main['reward_unit_basis'],

                ':create_valid_from'=>$main['valid_from'],

                ':create_valid_to'=>$main['valid_to'],

                ':create_buy_qty'=>$main['buy_qty'],

                ':create_get_qty'=>$main['get_qty'],

                ':create_min_amount'=>$main['min_amount'],

                ':create_discount_value'=>$main['discount_value'],

                ':create_discount_percent'=>$main['discount_percent'],

                ':create_max_discount'=>$main['max_discount'],

                ':create_promo_price'=>$main['promo_price'],

                ':create_reward_product_id'=>$main['reward_product_id'],

                ':create_reward_qty'=>$main['reward_qty'],

                ':create_credit_amount'=>$main['credit_amount'],

                ':create_coupon_code'=>$main['coupon_code'],

                ':create_status'=>$main['status'],

                ':create_created_by'=>$userId,

                ':create_updated_by'=>$userId,

            ]);



            $promotionId=(int)$pdo->lastInsertId();

        } else {

            $stmt=$pdo->prepare(

                'UPDATE promotions

                 SET

                    promotion_type=:update_type,

                    buy_unit_basis=:update_buy_basis,

                    reward_unit_basis=:update_reward_basis,

                    valid_from=:update_valid_from,

                    valid_to=:update_valid_to,

                    buy_qty=:update_buy_qty,

                    get_qty=:update_get_qty,

                    min_amount=:update_min_amount,

                    discount_value=:update_discount_value,

                    discount_percent=:update_discount_percent,

                    max_discount=:update_max_discount,

                    promo_price=:update_promo_price,

                    reward_product_id=:update_reward_product_id,

                    reward_qty=:update_reward_qty,

                    credit_amount=:update_credit_amount,

                    coupon_code=:update_coupon_code,

                    status=:update_status,

                    updated_by=:update_updated_by,

                    updated_at=NOW()

                 WHERE id=:update_promotion_id

                   AND branch_id=:update_branch_id

                   AND is_deleted=0'

            );



            $stmt->execute([

                ':update_type'=>$main['promotion_type'],

                ':update_buy_basis'=>$main['buy_unit_basis'],

                ':update_reward_basis'=>$main['reward_unit_basis'],

                ':update_valid_from'=>$main['valid_from'],

                ':update_valid_to'=>$main['valid_to'],

                ':update_buy_qty'=>$main['buy_qty'],

                ':update_get_qty'=>$main['get_qty'],

                ':update_min_amount'=>$main['min_amount'],

                ':update_discount_value'=>$main['discount_value'],

                ':update_discount_percent'=>$main['discount_percent'],

                ':update_max_discount'=>$main['max_discount'],

                ':update_promo_price'=>$main['promo_price'],

                ':update_reward_product_id'=>$main['reward_product_id'],

                ':update_reward_qty'=>$main['reward_qty'],

                ':update_credit_amount'=>$main['credit_amount'],

                ':update_coupon_code'=>$main['coupon_code'],

                ':update_status'=>$main['status'],

                ':update_updated_by'=>$userId,

                ':update_promotion_id'=>$promotionId,

                ':update_branch_id'=>$branchId,

            ]);



            $pdo->prepare(

                'DELETE FROM promotion_scopes

                 WHERE promotion_id=:delete_scope_promotion_id'

            )->execute([

                ':delete_scope_promotion_id'=>$promotionId,

            ]);



            $pdo->prepare(

                'DELETE FROM promotion_slabs

                 WHERE promotion_id=:delete_slab_promotion_id'

            )->execute([

                ':delete_slab_promotion_id'=>$promotionId,

            ]);

        }



        promo_insert_scopes($pdo,$promotionId,$scopes);

        promo_insert_slabs($pdo,$promotionId,$slabs);



        $pdo->commit();



        audit_log($userId,$permission,[

            'company_id'=>$ctx['company_id'],

            'branch_id'=>$branchId,

            'menu_id'=>(int)$access['menu']['id'],

            'record_id'=>$promotionId,

            'old_data'=>$old,

        ]);



        json_success(

            $method==='POST'

                ? 'scheme Rule created successfully.'

                : 'scheme Rule updated successfully.',

            ['ref'=>encryptReference('promotion',$promotionId)]

        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) $pdo->rollBack();

        throw $e;

    }

}



if ($method==='DELETE') {

    $access=require_permission(PROMO_FORM,ACTION_DELETE);

    $ctx=promo_ctx($access['user']);

    $data=request_data();



    $promotionId=promo_id($data['ref']??'');

    $old=promo_load($pdo,$ctx['branch_id'],$promotionId);



    $stmt=$pdo->prepare(

        'UPDATE promotions

         SET

            status=0,

            is_deleted=1,

            updated_by=:delete_updated_by,

            updated_at=NOW()

         WHERE id=:delete_promotion_id

           AND branch_id=:delete_branch_id

           AND is_deleted=0'

    );

    $stmt->execute([

        ':delete_updated_by'=>(int)$access['user']['id'],

        ':delete_promotion_id'=>$promotionId,

        ':delete_branch_id'=>$ctx['branch_id'],

    ]);



    if ($stmt->rowCount()<1) {

        json_error('scheme Rule was not found or already deleted.',404);

    }



    audit_log((int)$access['user']['id'],ACTION_DELETE,[

        'company_id'=>$ctx['company_id'],

        'branch_id'=>$ctx['branch_id'],

        'menu_id'=>(int)$access['menu']['id'],

        'record_id'=>$promotionId,

        'old_data'=>$old,

    ]);



    json_success('scheme Rule deleted successfully.');

}



json_error('Unsupported scheme request.',404);
