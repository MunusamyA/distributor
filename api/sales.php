<?php
declare(strict_types=1);
/**
 * Distributor ERP Sales API for distributor_sales_compact_v2.sql.
 * Routes: GET action=list|show|credit|batches|ledger
 *         POST action=save|post|receipt|return|refund
 * One endpoint, no new PHP helpers or tables. Requires sales.php menu permissions.
 * Financial writes require authenticated branch, permissions, row locking and DB transaction.
 * NOTE: promotion campaign auto-evaluation/free gifts and cancellation/reversal of posted
 * documents are intentionally NOT provided; unverified campaign discounts are blocked.
 */
require_once dirname(__DIR__) . '/include/bootstrap.php';

// Sales stock and price responses must not be cached.
header('Cache-Control: no-store, private');

function sale_fail(string $message, int $code=422): void { throw new DomainException($message, $code); }
/** Diagnostic checkpoint, never derived from untrusted invoice fields. */
function sale_diagnostic_stage(string $stage): void {
    $GLOBALS['sale_diagnostic_stage'] = $stage;
}
function sale_num($value, string $field, bool $zero=true, int $precision=4): float {
    if (!is_scalar($value) || !preg_match('/^\d{1,12}(?:\.\d{1,4})?$/D', str_replace(',', '', trim((string)$value)))) sale_fail("Invalid $field.");
    $n=(float)str_replace(',', '',trim((string)$value));
    if (!is_finite($n) || $n<0 || (!$zero && $n<=0) || round($n,$precision)!=$n) sale_fail("Invalid $field.");
    return $n;
}
function sale_money(float $value): float {return round($value,2);}
/** Calendar age of an open invoice; never use this display field for credit validation. */
function sale_list_pending_days(string $paymentStatus, string $documentDate, DateTimeImmutable $today): ?int {
    if(!in_array($paymentStatus,['UNPAID','PART_PAID'],true))return null;
    $invoiceDate=DateTimeImmutable::createFromFormat('!Y-m-d',$documentDate,$today->getTimezone());
    if(!$invoiceDate || $invoiceDate->format('Y-m-d')!==$documentDate)return null;
    return max(0,(int)$invoiceDate->diff($today)->format('%r%a'));
}
function sale_id($value, string $type): int {
    if (!is_string($value) || strpos($value,'r1.')!==0) sale_fail("Encrypted $type reference is required.");
    try {return decryptReference($value,$type);}catch(Throwable $e){sale_fail("Invalid $type reference.");}
}
function sale_optional_id($value,string $type): ?int {return $value===null || $value===''?null:sale_id($value,$type);}
function sale_date($v,string $field): string {
    $s=(string)$v;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
    if(!$d || $d->format('Y-m-d')!==$s) sale_fail("Invalid $field; use YYYY-MM-DD.");
    return $s;
}
function sale_row(PDO $pdo, string $sql,array $bind=[]): ?array {
    $s=$pdo->prepare($sql); $s->execute($bind);$v=$s->fetch(PDO::FETCH_ASSOC);return $v?:null;
}
function sale_rows(PDO $pdo,string $sql,array $bind=[]): array { $s=$pdo->prepare($sql);$s->execute($bind);return $s->fetchAll(PDO::FETCH_ASSOC); }
function sale_check_schema(PDO $pdo): void {
    $wanted=['sales_invoices','sales_invoice_items','sales_returns','sales_return_items','customer_transactions','customer_transaction_details','customer_transaction_allocations','stock_opening_movements','product_batch_sales_prices'];
    $marks=implode(',',array_fill(0,count($wanted),'?'));
    $s=$pdo->prepare("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($marks)");$s->execute($wanted);
    $found=$s->fetchAll(PDO::FETCH_COLUMN);
    if(count($found)!==count($wanted)) sale_fail('Please verify the Sales schema and install distributor-batch-sales-pricing.sql before using Sales. Missing: '.implode(', ',array_diff($wanted,$found)),409);
    // Distinguish the compact schema from earlier seven-table v1; do not write to mismatched columns.
    $s=$pdo->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_transactions' AND COLUMN_NAME='amount'");$s->execute();
    if(!$s->fetchColumn()) sale_fail('The installed Sales schema differs from compact v2; migrate it before using this API.',409);
    $column=sale_row($pdo,"SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_invoice_items' AND COLUMN_NAME='batch_price_group'");
    if(!$column)sale_fail('Import the batch pricing migration before using Sales.',409);
}
function sale_user(): array {
    $u=require_user();$b=(int)($u['branch_id']??0);
    if((int)($u['role_type']??0)===2 || $b<1) sale_fail('An active tenant branch is required.',403);
    return $u;
}
function sale_permission(int $action): void {require_permission('sales.php',$action);}
/** Read only the user's effective role/plan intersection. Never trust a client permission list. */
function sale_caps(): array {
    static $cached = null;
    if ($cached !== null) return $cached;
    $user = sale_user();
    $menu = menu_by_path('sales.php');
    $effective = effective_actions_for_menu($user, $menu);
    $names = [
        'quotation' => 'Sales: Quotation',
        'proforma' => 'Sales: Proforma',
        'sales_bill' => 'Sales: Sales Bill',
        'final_invoice' => 'Sales: Final Invoice',
        'line_sale' => 'Sales: Line Sale',
        'gst_toggle' => 'Sales: GST Switch',
        'add_product' => 'Sales: Add Product',
        'remove_product' => 'Sales: Remove Product',
        'quantity_edit' => 'Sales: Edit Quantity',
        'batch_edit' => 'Sales: Select Batch',
        'rate_edit' => 'Sales: Override Rate',
        'sales_type_edit' => 'Sales: Change Sales Type',
        'choose_line' => 'Sales: Choose Line',
        'quick_add_line' => 'Sales: Quick Add Line',
        'date_edit' => 'Sales: Change Date',
        'product_discount' => 'Sales: Product Discount',
        'overall_discount' => 'Sales: Overall Discount',
        'promotion_discount' => 'Sales: scheme Discount',
        'customer_credit' => 'Sales: Customer Credit',
        'round_off' => 'Sales: Round Off',
        'cash' => 'Sales: Cash Payment',
        'upi' => 'Sales: UPI Payment',
        'bank' => 'Sales: Bank Payment',
        'cheque' => 'Sales: Cheque Payment',
    ];
    $idByName = [];
    $stmt = db()->query("SELECT id,action_name FROM permission_actions WHERE status=1 AND action_name LIKE 'Sales: %'");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $idByName[$r['action_name']] = (int)$r['id'];
    $cached = [
        'view' => in_array(ACTION_VIEW, $effective, true),
        'save_draft' => in_array(ACTION_SAVE_DRAFT, $effective, true),
        'post' => in_array(ACTION_POST, $effective, true),
        'print' => in_array(ACTION_PRINT, $effective, true),
        'receive_payment' => in_array(ACTION_RECEIVE_PAYMENT, $effective, true),
        'allocate_payment' => in_array(ACTION_ALLOCATE_PAYMENT, $effective, true),
        'return' => in_array(ACTION_RETURN, $effective, true),
        'refund' => in_array(ACTION_REFUND, $effective, true),
        'apply_discount' => in_array(ACTION_APPLY_DISCOUNT, $effective, true),
    ];
    foreach ($names as $key => $actionName) {
        $cached[$key] = isset($idByName[$actionName]) && in_array($idByName[$actionName], $effective, true);
    }
    return $cached;
}
function sale_need(string $cap): void {
    if (empty(sale_caps()[$cap])) sale_fail('Sales permission denied: ' . str_replace('_', ' ', $cap), 403);
}
/** Menus are independent permissions. A filtered list never inherits access from its UI. */
function sale_list_permission(string $path): array {
    return require_permission($path, ACTION_VIEW);
}
function sale_list_caps(string $path): array {
    $u=sale_user();
    $menu=menu_by_path($path);
    $acts=effective_actions_for_menu($u,$menu);
    return [
        'view'=>in_array(ACTION_VIEW,$acts,true),
        'print'=>in_array(ACTION_PRINT,$acts,true),
        'edit'=>in_array(ACTION_UPDATE,$acts,true),
        'delete'=>in_array(4,$acts,true),
        'export_csv'=>in_array(6,$acts,true),
        'export_excel'=>in_array(7,$acts,true),
        'export_pdf'=>in_array(8,$acts,true),
        'return'=>!empty(sale_caps()['return']),
        'refund'=>!empty(sale_caps()['refund']),
        'post'=>!empty(sale_caps()['post']),
    ];
}
/** Standard DataTable export permissions 5/6/7/8/9 from Role & Permission. */
function sale_list_effective_export_actions(string $path): array {
    $user=sale_user();
    $menu=menu_by_path($path);
    $effective=effective_actions_for_menu($user,$menu);
    return array_values(array_intersect([5,6,7,8,9],array_map('intval',$effective)));
}
/**
 * POS distribution-line access is checked using the logged-in user, the
 * employee's direct line_id, and effective Sales permissions. It does not
 * depend on an employee-line assignment table or changes to functions.php.
 *
 * Ordinary staff are always limited to their own Employee Master line.
 * A tenant administrator/manager may access other branch lines only when
 * explicitly granted Sales: Choose Line. No line assigned => fail closed.
 */
function sale_line_policy(PDO $pdo,array $u,int $branch): array {
    static $cache=[];
    $key=(int)$u['id'].':'.$branch;
    if(isset($cache[$key]))return $cache[$key];
    // Branch admins may choose every active distribution line in their own branch.
    // Non-admin managers require the effective Sales: Choose Line permission.
    // Staff (role_type=3) are ALWAYS limited to the line on Employee Master.
    $role=(int)($u['role_type']??0);
    $all=$role===1 || ($role!==3 && !empty(sale_caps()['choose_line']));
    $record=sale_row($pdo, 'SELECT e.line_id FROM employees e
      INNER JOIN business_lines bl ON bl.id=e.line_id AND bl.branch_id=e.branch_id AND bl.status=1
      WHERE e.user_id=? AND e.branch_id=? AND e.status=1 LIMIT 1',[(int)$u['id'],$branch]);
    return $cache[$key]=['all'=>$all,'line_id'=>(int)($record['line_id']??0)];
}
function sale_line_scope_sql(PDO $pdo,array $u,int $branch,string $column): string {
    // Only SQL columns authored in this source file can be passed here.
    if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*$/D',$column))
        throw new LogicException('Invalid Sales line SQL column.');
    $scope=sale_line_policy($pdo,$u,$branch);
    if($scope['all'])return '1=1';
    return $scope['line_id']>0 ? $column.'='.(int)$scope['line_id'] : '1=0';
}
function sale_line_allowed(PDO $pdo,array $u,int $branch,int $lineId): bool {
    if($lineId<1 || $branch!==(int)($u['branch_id']??0))return false;
    $scope=sale_line_policy($pdo,$u,$branch);
    if(!$scope['all'] && $scope['line_id']!==$lineId)return false;
    return (bool)sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]);
}
function sale_available_lines(PDO $pdo,array $u,int $branch): array {
    $where=sale_line_scope_sql($pdo,$u,$branch,'bl.id');
    return sale_rows($pdo,'SELECT bl.id,bl.line_code,bl.line_name,bl.status FROM business_lines bl
      WHERE bl.branch_id=? AND bl.status=1 AND '.$where.' ORDER BY bl.sort_order,bl.line_name',[$branch]);
}
/**
 * Employee for billing is separate from the authenticated operator (created_by).
 * Only a branch administrator can attribute a sale to another logged-in employee.
 * Every selected employee must have an active user account in this branch.
 * A line-assigned employee can only be credited for customers in that line.
 */
function sale_can_choose_employee(array $user): bool {
    return (int)($user['role_type']??0)===1 && !empty(sale_caps()['view']);
}
function sale_resolve_salesperson(PDO $pdo,array $user,int $branch,array $body,int $customerLine,?int $saved=null): int {
    $requested=trim((string)($body['salesperson_ref']??''));
    if($requested==='') {
        // A correction without a selector must not overwrite historical attribution.
        $person=$saved??(int)$user['id'];
    } else {
        $person=sale_id($requested,'user');
        if(!sale_can_choose_employee($user) && $person!==(int)$user['id'])
            sale_fail('You cannot assign Sales to another employee.',403);
    }
    $record=sale_row($pdo,'SELECT u.id,u.status,e.line_id AS employee_line
       FROM users u LEFT JOIN employees e ON e.user_id=u.id AND e.branch_id=u.branch_id AND e.status=1
       WHERE u.id=? AND u.branch_id=? LIMIT 1',[$person,$branch]);
    if(!$record) sale_fail('Selected employee does not belong to your branch.',403);
    if((int)$record['status']!==1 && $saved!==$person)
        sale_fail('Selected employee login is inactive.',403);
    if(!sale_can_choose_employee($user) && $saved!==null && $person!==$saved)
        sale_fail('You cannot change the original Sales employee.',403);
    if(!sale_can_choose_employee($user) && $saved===null && $person!==(int)$user['id'])
        sale_fail('You can only save your own Sales.',403);
    // Existing invoices retain their original salesperson, even if that
    // employee's master record was later deactivated or reassigned.
    if($saved!==null && $person===$saved && $requested==='')return $person;
    $assigned=(int)($record['employee_line']??0);
    if($assigned>0 && $assigned!==$customerLine && !(sale_can_choose_employee($user) && $person===(int)$user['id']))
        sale_fail('Selected employee is assigned to a different Distribution Line.',422);
    if($person!==(int)$user['id'] && $assigned===0)
        sale_fail('Assign a Distribution Line to this employee in Employee Master before recording their sales.',422);
    return $person;
}
function sale_salesperson_options(PDO $pdo,array $user,int $branch): array {
    if(!sale_can_choose_employee($user)){
        return [['ref'=>encryptReference('user',(int)$user['id']),
                 'name'=>(string)($user['name']??'My Sales'),
                 'line_id'=>sale_line_policy($pdo,$user,$branch)['line_id']]];
    }
    $rows=sale_rows($pdo,"SELECT u.id,COALESCE(NULLIF(e.name,''),u.name) AS name,
      COALESCE(e.line_id,0) AS line_id
      FROM users u LEFT JOIN employees e ON e.user_id=u.id AND e.branch_id=u.branch_id AND e.status=1
      WHERE u.branch_id=? AND u.status=1 AND
        (e.id IS NOT NULL OR u.id=?)
      ORDER BY COALESCE(NULLIF(e.name,''),u.name),u.id",[$branch,(int)$user['id']]);
    foreach($rows as &$row){$row['ref']=encryptReference('user',(int)$row['id']);unset($row['id']);}unset($row);
    return $rows;
}
/** Employee means the logged-in account which CREATED the Sale/Return. */
function sale_employee_filter(PDO $pdo, int $branch, $reference): ?int {
    $reference=trim((string)($reference??''));
    if($reference==='')return null;
    $id=sale_id($reference,'user');
    if(!sale_row($pdo,'SELECT id FROM users WHERE id=? AND branch_id=?',[$id,$branch]))sale_fail('Invalid Employee filter.');
    return $id;
}
function sale_filter_lines_customers(PDO $pdo,int $branch,array $body,string $customerExpr,string $lineExpr,string &$where,array &$args): void {
    $lineInput=trim((string)($body['line_id']??''));
    $line=null;
    if($lineInput!==''){
        $line=filter_var($lineInput,FILTER_VALIDATE_INT);
        if(!$line || !sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$line,$branch]))sale_fail('Invalid Line filter.');
        $where.=' AND '.$lineExpr.'=?';$args[]=$line;
    }
    $customerInput=trim((string)($body['customer_ref']??''));
    if($customerInput!==''){
        $customerId=sale_id($customerInput,'customer');$cust=sale_customer($pdo,$branch,$customerId);
        if($line!==null && (int)$cust['line_id']!==(int)$line) sale_fail('Customer and Line do not match.');
        $where.=' AND '.$customerExpr.'=?';$args[]=$customerId;
    }
}
function sale_filter_dates(array $body,string $dateExpr,string &$where,array &$args): void {
    $from=trim((string)($body['from']??''));$to=trim((string)($body['to']??''));
    if($from!=='')$from=sale_date($from,'From Date');
    if($to!=='')$to=sale_date($to,'To Date');
    if($from!=='' && $to!=='' && $from>$to)sale_fail('From Date must be on or before To Date.');
    if($from!==''){$where.=' AND '.$dateExpr.'>=?';$args[]=$from;}
    if($to!==''){$where.=' AND '.$dateExpr.'<=?';$args[]=$to;}
}
function sale_document_cap(int $doc): string {
    $map = [1=>'quotation',2=>'proforma',3=>'sales_bill',4=>'final_invoice',5=>'line_sale'];
    if (!isset($map[$doc])) sale_fail('Invalid document type.');
    return $map[$doc];
}
function sale_check_payment_modes(array $payments): void {
    $modes = [1=>'cash',2=>'upi',3=>'bank',4=>'cheque'];
    foreach ($payments as $payment) {
        if (!is_array($payment)) sale_fail('Invalid payment row.');
        $mode = (int)($payment['mode'] ?? $payment['payment_mode'] ?? 0);
        if (!isset($modes[$mode])) sale_fail('Invalid payment mode.');
        sale_need($modes[$mode]);
    }
}

/**
 * Customer GSTIN and state are optional customer-master metadata.
 * GST supply classification is chosen explicitly for the posted invoice,
 * not inferred from missing or invalid customer/branch codes.
 */
function sale_customer(PDO $pdo,int $branch,int $id,bool $lock=false): array {
    $r=sale_row($pdo,'SELECT * FROM customers WHERE id=? AND branch_id=? AND status=1'.($lock?' FOR UPDATE':''),[$id,$branch]);
    if(!$r) sale_fail('Customer is not available in your branch.');
    if (!sale_line_allowed($pdo,sale_user(),$branch,(int)$r['line_id'])) sale_fail('Customer is not assigned to your employee login.',403);
    return $r;
}
function sale_require_invoice_line(PDO $pdo,int $branch,int $invoiceId): void {
    if(sale_line_policy($pdo,sale_user(),$branch)['all'])return;
    $line=sale_row($pdo,'SELECT COALESCE(si.line_id,c.line_id) line_id FROM sales_invoices si
     LEFT JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id
     WHERE si.id=? AND si.branch_id=?',[$invoiceId,$branch]);
    if(!$line || !sale_line_allowed($pdo,sale_user(),$branch,(int)$line['line_id']))sale_fail('This invoice is outside your assigned distribution lines.',403);
}
function sale_branch(PDO $pdo,int $id,bool $lock=false): array {
    $r=sale_row($pdo,'SELECT id,branch_name,state_code,status FROM branches WHERE id=? AND status=1'.($lock?' FOR UPDATE':''),[$id]);
    if(!$r) sale_fail('Your branch is inactive.',403);
    return $r;
}
function sale_product(PDO $pdo,int $branch,int $id): array {
    $r=sale_row($pdo,'SELECT p.*,h.hsn_code,h.gst_rate AS hsn_gst_rate,h.cgst_rate,h.sgst_rate,h.igst_rate,h.cess_rate,h.status AS hsn_status FROM products p LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id WHERE p.id=? AND p.branch_id=? AND p.status=1',[$id,$branch]);
    if(!$r) sale_fail('Product is unavailable in this branch.');
    if($r['hsn_id']!==null && $r['hsn_code']===null) sale_fail('Product '.$r['product_name'].' has an invalid HSN mapping. Select an HSN from this branch in Product Master.',409);
    return $r;
}
/** Convert an explicitly secondary-priced legacy product rate to Primary units. */
/**
 * Read-only cashier product details. No supplier cost or purchase rate is returned:
 * displaying it to a Sales-only role would disclose protected buying prices.
 * Stock is always branch-scoped and uses exactly the ledger/batch sources Sales posts to.
 */
function sale_product_insights(PDO $pdo,int $branch,int $productId,string $date,int $salesType,?int $selectedBatch=null): array {
    $p=sale_product($pdo,$branch,$productId);
    $conversion=(float)($p['secondary_conversion']??0);
    if($conversion<=0)$conversion=1.;
    {
        $where='WHERE branch_id=? AND product_id=? AND stock_qty>0';
        $args=[$branch,$productId];
        // Never advertise expired/undated expiry-tracked stock as sellable.
        if((int)$p['track_expiry']===1){$where.=' AND expiry_date>=?';$args[]=$date;}
        $total=sale_row($pdo,'SELECT COALESCE(SUM(stock_qty),0) qty FROM product_batches '.$where,$args);
        $stock=(float)($total['qty']??0);
    }
    if((int)$p['track_batch']!==1){
        $total=sale_row($pdo,'SELECT COALESCE(SUM(qty_in-qty_out),0) qty FROM stock_transactions WHERE branch_id=? AND product_id=? AND batch_id IS NULL',[$branch,$productId]);
        $stock+=max(0.,(float)($total['qty']??0));
    }
    $stock=round(max(0,$stock),3);
    $unit=sale_row($pdo,'SELECT COALESCE(NULLIF(u.unit_symbol,\'\'),u.unit_name) AS name FROM units u WHERE u.id=? AND u.branch_id=?',[(int)($p['secondary_unit_id']??$p['primary_unit_id']),$branch]);
    $unitLabel=(string)($unit['name']??'units');

    $purchases=sale_rows($pdo,'SELECT pu.id AS purchase_id,pu.purchase_no,pu.purchase_date,
        pi.mrp,pi.mrp_unit_id,pi.primary_unit_id,pi.secondary_unit_id,pi.secondary_conversion,pi.batch_no,pi.id AS item_id
        FROM purchase_items pi JOIN purchases pu ON pu.id=pi.purchase_id AND pu.branch_id=? AND pu.status=1
        WHERE pi.product_id=? AND pu.purchase_date<=?
        ORDER BY pu.purchase_date DESC,pu.id DESC,pi.id DESC LIMIT 30',[$branch,$productId,$date]);
    $latest=$purchases[0]??null;$previous=null;
    if($latest){foreach($purchases as $row){if((int)$row['purchase_id']!==(int)$latest['purchase_id']){$previous=$row;break;}}}
    // A previous invoice is only a comparison baseline; no actual cost is disclosed.
    // Compare equivalent primary-unit MRPs, not raw supplier numbers.
    // Legacy purchases never recorded the unit: retain master fallback, marked legacy.
    $masterMrp=(float)($p['enter_mrp']?:($p['final_mrp']?:$p['mrp']));
    $masterUnit=(int)($p['mrp_unit_id']?:$p['primary_unit_id']);
    $primaryUnit=(int)$p['primary_unit_id'];$secondaryUnit=(int)($p['secondary_unit_id']??0);
    $toPrimary=static function(float $mrp,int $unit,int $primary,int $secondary,float $conv): float {
        if($unit===$primary)return $mrp;
        return $secondary>0 && $unit===$secondary && $conv>0 ? $mrp*$conv : 0.;
    };
    $receiptPrimary=static function(array $row) use($masterUnit,$toPrimary,$primaryUnit,$secondaryUnit,$conversion): float {
        // Do not offer a price when the historical unit configuration changed.
        if((int)$row['primary_unit_id']!==$primaryUnit || (int)$row['secondary_unit_id']!==$secondaryUnit || ($secondaryUnit>0 && abs((float)$row['secondary_conversion']-$conversion)>.000001))return 0.;
        return $toPrimary((float)$row['mrp'],(int)($row['mrp_unit_id']??$masterUnit),$primaryUnit,$secondaryUnit,$conversion);
    };
    $latestMrp=$latest?(float)$latest['mrp']:0.;
    $mrpUnit=$latest?(int)($latest['mrp_unit_id']??$masterUnit):$masterUnit;
    $rateFromMrp=$latest?round($receiptPrimary($latest),2):0.;
    $priorMrp=$previous?$receiptPrimary($previous):0.;
    $reference=$priorMrp>0?$priorMrp:$toPrimary($masterMrp,$masterUnit,$primaryUnit,$secondaryUnit,$conversion);
    $mrpChanged=$rateFromMrp>0 && $reference>0 && abs($rateFromMrp-$reference)>=0.01;
    $unitBasis=$mrpUnit===$primaryUnit?'primary':($secondaryUnit>0 && $mrpUnit===$secondaryUnit?'secondary':'unknown');
    $unitName=sale_row($pdo,'SELECT COALESCE(NULLIF(unit_symbol,\'\'),unit_name) AS name FROM units WHERE id=? AND branch_id=?',[$mrpUnit,$branch]);
    $mrpLabel=(string)($unitName['name']??$unitBasis);
    // Previous MRP is displayed in the same unit as the latest MRP.
    if($unitBasis==='secondary'&&$conversion>0)$reference/=$conversion;

    $offers=sale_rows($pdo,"SELECT DISTINCT pr.id,pr.promotion_type,pr.buy_unit_basis,pr.buy_qty,
           pr.get_qty,pr.discount_value,pr.discount_percent,pr.min_amount,pr.promo_price,
           pr.credit_amount,pr.coupon_code,pr.valid_to
        FROM promotions pr
        WHERE pr.branch_id=? AND pr.status=1 AND pr.is_deleted=0
          AND pr.valid_from<=? AND pr.valid_to>=?
          AND EXISTS(SELECT 1 FROM promotion_scopes ps WHERE ps.promotion_id=pr.id
            AND (ps.scope_type='ALL_PRODUCTS'
              OR (ps.scope_type='PRODUCT' AND ps.scope_id=?)
              OR (ps.scope_type='CATEGORY' AND ps.scope_id=?)
              OR (ps.scope_type='SUBCATEGORY' AND ps.scope_id=?)
              OR (ps.scope_type='BRAND' AND ps.scope_id=?)
              OR (ps.scope_type='SALES_TYPE' AND ps.scope_id=? AND ?>0)))
        ORDER BY pr.id DESC LIMIT 8",[
          $branch,$date,$date,$productId,(int)$p['category_id'],(int)($p['subcategory_id']??0),
          (int)($p['brand_id']??0),$salesType,$salesType]);
    $safeOffers=[];
    foreach($offers as $o){
        $safeOffers[]=['type'=>(string)$o['promotion_type'],
            'buy_qty'=>$o['buy_qty']===null?null:(float)$o['buy_qty'],
            'get_qty'=>$o['get_qty']===null?null:(float)$o['get_qty'],
            'discount_value'=>$o['discount_value']===null?null:(float)$o['discount_value'],
            'discount_percent'=>$o['discount_percent']===null?null:(float)$o['discount_percent'],
            'min_amount'=>$o['min_amount']===null?null:(float)$o['min_amount'],
            'promo_price'=>$o['promo_price']===null?null:(float)$o['promo_price'],
            'coupon_required'=>strpos((string)$o['promotion_type'],'COUPON_')===0,
            'valid_to'=>(string)$o['valid_to']];
    }
    return [
        'stock_qty'=>$stock,'stock_unit'=>$unitLabel,'conversion'=>$conversion,
        'track_batch'=>(int)$p['track_batch'], 'track_expiry'=>(int)$p['track_expiry'],
        'has_purchase_prices'=>(bool)sale_row($pdo,'SELECT id FROM product_batch_sales_prices WHERE branch_id=? AND product_id=? LIMIT 1',[$branch,$productId]),
        'has_purchase_history'=>sale_has_purchase_history($pdo,$branch,$productId),
        'rate_quote'=>$salesType>0?sale_initial_purchase_quote($pdo,$branch,$p,$date,$salesType,$selectedBatch):null,
        'offers'=>$safeOffers,
        'purchase'=>$latest?['date'=>(string)$latest['purchase_date'],
            'number'=>(string)$latest['purchase_no'],'batch'=>(string)($latest['batch_no']??''),
            'mrp'=>round($latestMrp,2),'previous_mrp'=>round($reference,2),
            'mrp_changed'=>$mrpChanged,'rate_from_mrp'=>$rateFromMrp,
            'unit_basis'=>$unitBasis,'mrp_unit_label'=>$mrpLabel,'mrp_unit_legacy'=>$latest['mrp_unit_id']===null,'purchase_key'=>(string)$latest['item_id']]:null,
    ];
}

function sale_primary_rate(array $product,float $price): float {
    if($price<=0)return 0.;
    $pricingId=(int)($product['pricing_unit_id']??0);
    $secondaryId=(int)($product['secondary_unit_id']??0);
    if($pricingId>0 && $secondaryId>0 && $pricingId===$secondaryId){
        $conversion=(float)($product['secondary_conversion']??0);
        if($conversion<=0) sale_fail('Invalid product secondary conversion; cannot calculate primary selling rate.');
        return round($price*$conversion,2);
    }
    return round($price,2);
}
/** Product Master stores the final rate in its selected pricing unit, for
 * both Auto and Manual. A saved positive rate is authoritative; never infer
 * mode and recompute it from a later purchase cost or Sales Type rule. */
function sale_cost_based_rate(PDO $pdo,int $branch,int $salesType,array $p): float {
    $saved=sale_row($pdo,'SELECT markup_type,markup_value,sale_price FROM product_sales_prices
        WHERE branch_id=? AND product_id=? AND seller_type_id=? AND status=1 LIMIT 1',
        [$branch,(int)$p['id'],$salesType]);
    if($saved && (float)$saved['sale_price']>0)
        return sale_primary_rate($p,(float)$saved['sale_price']);
    $type=sale_row($pdo,'SELECT markup_type,markup_value,profit_gst_percent FROM sales_types
        WHERE branch_id=? AND id=? AND status=1',[$branch,$salesType]);
    $rule=$saved??$type;$cost=(float)($p['purchase_price']??0);
    $gst=max(0.,(float)($p['hsn_gst_rate']??$p['gst_rate']??0));
    if((int)($p['purchase_tax_type']??2)===1)$cost/=1+$gst/100;
    $cost=sale_money($cost);
    if(!$rule || $cost<=0 || !$type)return 0.;
    $profitPct=$type['profit_gst_percent']??null;
    if(!is_numeric($profitPct)||!is_finite((float)$profitPct)||(float)$profitPct<0||(float)$profitPct>100)
        sale_fail('Invalid Sales Type Profit GST configuration.');
    $markup=(float)$rule['markup_value'];
    $margin=(int)$rule['markup_type']===2?$markup:$cost*$markup/100;
    // Match Product Master: round in the selected rate unit BEFORE conversion.
    $ex=sale_money($cost+$margin+$margin*(float)$profitPct/100);
    return sale_primary_rate($p,(int)($p['sale_tax_type']??2)===1?sale_money($ex*(1+$gst/100)):$ex);
}
function sale_default_primary_rate(PDO $pdo,int $branch,int $salesType,array $p): float {
    $rate=sale_cost_based_rate($pdo,$branch,$salesType,$p);
    if($rate<=0)$rate=sale_primary_rate($p,(float)($p['base_selling_price']??0));
    if($rate<=0)$rate=sale_primary_rate($p,(float)($p['sale_price']??0));
    return $rate;
}
function sale_taxed_line(float $base,float $rate,int $taxType,int $mode,bool $interstate): array {
    if(!$mode || $rate<=0)return ['taxable'=>sale_money($base),'cgst'=>0.,'sgst'=>0.,'igst'=>0.];
    // Inclusive amount already contains GST. Compute GST as the residual
    // after rounding the taxable portion so the line NEVER gains/loses a paisa.
    $base=sale_money($base);
    $taxable=$taxType===1?sale_money($base/(1+$rate/100)):$base;
    $tax=$taxType===1?sale_money($base-$taxable):sale_money($taxable*$rate/100);
    if($interstate)return ['taxable'=>$taxable,'cgst'=>0.,'sgst'=>0.,'igst'=>$tax];
    $cgst=sale_money($tax/2);return ['taxable'=>$taxable,'cgst'=>$cgst,'sgst'=>sale_money($tax-$cgst),'igst'=>0.];
}
/** Invoice address is a document snapshot, never a Customer Master mutation. */
function sale_document_address(array $body, array $cust): string {
    $default = trim(implode(', ', array_filter([
        $cust['address_line1'] ?? '', $cust['address_line2'] ?? '',
        $cust['city'] ?? '', $cust['state_name'] ?? '', $cust['pincode'] ?? ''
    ], static fn($v) => trim((string)$v) !== '')));
    $value = (string)($body['customer_address'] ?? $default);
    $address = trim(preg_replace('/\s+/', ' ', $value) ?? '');
    if (mb_strlen($address) > 500) sale_fail('Customer Address must be within 500 characters.');
    return $address;
}
/**
 * scheme evaluation uses ONLY persisted master rules. No user-supplied discount
 * or gift is trusted. One winning promotional rule per eligible line; a group
 * promotion competes with line promotions instead of stacking silently.
 * Rule dates are inclusive. All amounts below are in selling-price basis.
 */
function sale_promo_split(float $amount,array $indices,array $lines): array {
    $amount=sale_money(max(0,$amount)); $base=0.;foreach($indices as $i)$base+=(float)$lines[$i]['base'];
    $out=[];$running=0.;$n=count($indices);
    foreach($indices as $k=>$i){$v=$k===$n-1?sale_money($amount-$running):($base>0?sale_money($amount*(float)$lines[$i]['base']/$base):0.);$out[$i]=max(0,$v);$running+=$v;}
    return $out;
}
function sale_promo_eval(PDO $pdo,int $branch,string $date,int $salesType,array $lines,string $coupon=''): array {
    $rules=sale_rows($pdo,'SELECT * FROM promotions WHERE branch_id=? AND status=1 AND is_deleted=0 AND valid_from<=? AND valid_to>=? ORDER BY id',[$branch,$date,$date]);
    $empty=['discounts'=>array_fill(0,count($lines),0.),'applications'=>[],'gifts'=>[],'cashback'=>0.,'total_discount'=>0.];
    if(!$rules)return $empty;
    $ids=array_map(static fn($r)=>(int)$r['id'],$rules);$marks=implode(',',array_fill(0,count($ids),'?'));
    $scopeRows=sale_rows($pdo,"SELECT promotion_id,scope_type,scope_id FROM promotion_scopes WHERE promotion_id IN ($marks)",$ids);
    $slabRows=sale_rows($pdo,"SELECT promotion_id,min_qty,max_qty,offer_price,free_qty FROM promotion_slabs WHERE promotion_id IN ($marks) ORDER BY min_qty,sort_order,id",$ids);
    $scopes=[];$slabs=[];
    foreach($scopeRows as $s)$scopes[(int)$s['promotion_id']][]=$s;
    foreach($slabRows as $s)$slabs[(int)$s['promotion_id']][]=$s;
    if(strlen($coupon)>60) sale_fail('Coupon Code must be within 60 characters.',422);
    $candidates=[];$matchedCoupon=false;
    $eligibleMap=[]; foreach($rules as $p){
        $pid=(int)$p['id'];$scope=$scopes[$pid]??[];if(!$scope)continue;
        $indices=[];
        foreach($lines as $i=>$l){$prod=$l['product'];foreach($scope as $s){
            $v=(int)$s['scope_id'];$type=(string)$s['scope_type'];
            if($type==='ALL_PRODUCTS' || ($type==='PRODUCT'&&$v===(int)$l['product_id']) || ($type==='CATEGORY'&&$v===(int)$prod['category_id']) || ($type==='SUBCATEGORY'&&$v===(int)($prod['subcategory_id']??0)) || ($type==='BRAND'&&$v===(int)($prod['brand_id']??0)) || ($type==='SALES_TYPE'&&$v===$salesType)){$indices[]=$i;break;}
        }}
        if(!$indices)continue;
        $type=(string)$p['promotion_type'];$isCoupon=in_array($type,['COUPON_FIXED','COUPON_PERCENT'],true);
        if($isCoupon){if($coupon===''||!hash_equals(strtoupper((string)$p['coupon_code']),strtoupper($coupon)))continue;$matchedCoupon=true;}
        $total=0.;$qualifiedBase=0.;$quantity=0.;$lineSavings=[];$gifts=[];$cashback=0.;
        foreach($indices as $i){$qualifiedBase+=(float)$lines[$i]['base'];$cv=max(1.,(float)($lines[$i]['product']['secondary_conversion']??1));$quantity+=($p['buy_unit_basis']==='SECONDARY')?(float)$lines[$i]['stock_qty']:(float)$lines[$i]['stock_qty']/$cv;}
        $min=(float)($p['min_amount']??0); if($min>0 && $qualifiedBase+.0001<$min)continue;
        $buy=(float)($p['buy_qty']??0);$get=(float)($p['get_qty']??0);$value=(float)($p['discount_value']??0);$pct=(float)($p['discount_percent']??0);
        $candidateQty=$quantity;
        $fixed = static fn(float $v,float $basis):float => sale_money(min($basis,max(0,$v)));
        $percent = static fn(float $v,float $basis):float => sale_money(min($basis,max(0,$basis*$v/100)));
        $giftCount=0.;$giftProduct=0;
        switch($type){
            case 'FIXED_DISCOUNT':case 'PERCENT_DISCOUNT':case 'PRICE_OVERRIDE':
            case 'QTY_FIXED_DISCOUNT':case 'QTY_PERCENT_DISCOUNT':
            case 'BUY_X_GET_Y_DISCOUNT':case 'NTH_ITEM_DISCOUNT':
            case 'DISCOUNT_WITH_CAP':
                foreach($indices as $i){
                    $l=$lines[$i];$cv=max(1.,(float)($l['product']['secondary_conversion']??1));$q=($p['buy_unit_basis']==='SECONDARY')?(float)$l['stock_qty']:(float)$l['stock_qty']/$cv;
                    if(strpos($type,'QTY_')===0&&$q+.0001<$buy)continue;
                    if($type==='BUY_X_GET_Y_DISCOUNT' && ($buy<=0 || $q+.0001<$buy+$get))continue;
                    if($type==='NTH_ITEM_DISCOUNT' && ($buy<=0 || $q+.0001<$buy))continue;
                    $basis=(float)$l['base'];$saving=0.;
                    if(in_array($type,['FIXED_DISCOUNT','QTY_FIXED_DISCOUNT'],true))$saving=$fixed($value,$basis);
                    elseif(in_array($type,['PERCENT_DISCOUNT','QTY_PERCENT_DISCOUNT','DISCOUNT_WITH_CAP'],true))$saving=$percent($pct,$basis);
                    elseif($type==='PRICE_OVERRIDE')$saving=$fixed(max(0,$basis-$q*(float)$p['promo_price']),$basis);
                    elseif($type==='BUY_X_GET_Y_DISCOUNT'){$count=(int)floor($q/max(.001,$buy+$get));$saving=$percent($pct,$basis*$get*$count/max(.001,$q));}
                    elseif($type==='NTH_ITEM_DISCOUNT'){$count=(int)floor($q/max(.001,$buy));$saving=$percent($pct,$basis*$count/max(.001,$q));}
                    if($type==='DISCOUNT_WITH_CAP')$saving=min($saving,(float)$p['max_discount']);
                    if($saving>0)$lineSavings[$i]=sale_money($saving);
                }
                break;
            case 'AMOUNT_FIXED_DISCOUNT':case 'COUPON_FIXED':
                if($qualifiedBase+.001<$min)break;
                $lineSavings=sale_promo_split($fixed($value,$qualifiedBase),$indices,$lines);break;
            case 'AMOUNT_PERCENT_DISCOUNT':case 'COUPON_PERCENT':
                if($qualifiedBase+.001<$min)break;
                $v=$percent($pct,$qualifiedBase);if($type==='COUPON_PERCENT' && (float)$p['max_discount']>0)$v=min($v,(float)$p['max_discount']);
                $lineSavings=sale_promo_split($v,$indices,$lines);break;
            case 'BUNDLE_PRICE':case 'COMBO_FIXED_PRICE':case 'MULTI_BUY_PRICE':case 'SLAB_PRICE':
                if($buy>0 && $quantity+.001<$buy)break;
                $price=(float)($p['promo_price']??0);
                if(in_array($type,['SLAB_PRICE','MULTI_BUY_PRICE'],true)){
                    $found=null;foreach($slabs[$pid]??[] as $sl)if($quantity+.001>=(float)$sl['min_qty']&&($sl['max_qty']===null||$quantity<=(float)$sl['max_qty']+.001))$found=$sl;
                    if(!$found)break;
                    $price=(float)$found['offer_price'];
                }
                if($type==='MULTI_BUY_PRICE'){$minQty=(float)$found['min_qty'];$cycles=max(1,(int)floor($quantity/max(.001,$minQty)));$price=$price*$cycles + $qualifiedBase*max(0,1-$minQty*$cycles/max(.001,$quantity));}
                $lineSavings=sale_promo_split($fixed($qualifiedBase-$price,$qualifiedBase),$indices,$lines);break;
            case 'CHEAPEST_ITEM_FREE':
                if($buy<=0||$quantity+.001<$buy)break;
                $cheapest=null;foreach($indices as $i){$l=$lines[$i];$unit=(float)$l['base']/max(.001,(float)$l['stock_qty']);if($cheapest===null||$unit<$cheapest['unit'])$cheapest=['i'=>$i,'unit'=>$unit];}
                if($cheapest!==null)$lineSavings[$cheapest['i']]=$fixed($cheapest['unit']*(int)floor($quantity/max(1,$buy)),(float)$lines[$cheapest['i']]['base']);break;
            case 'MIX_MATCH_QTY':
                if($buy<=0||$quantity+.001<$buy)break;
                $lineSavings=sale_promo_split($fixed($value,$qualifiedBase),$indices,$lines);break;
            case 'BUY_X_GET_Y_SAME':case 'BUY_X_GET_Y_OTHER':case 'MIX_MATCH_BOGO':case 'FREE_QTY_SLAB':
            case 'FREE_GIFT':case 'INVOICE_FREE_PRODUCT':
                if(in_array($type,['BUY_X_GET_Y_SAME','FREE_QTY_SLAB'],true)){
                    // "Same product"/quantity-slab rewards are checked separately
                    // for each qualifying product; NEVER pool unrelated quantities.
                    foreach($indices as $i){
                        $l=$lines[$i];$cv=max(1.,(float)($l['product']['secondary_conversion']??1));
                        $q=$p['buy_unit_basis']==='SECONDARY'?(float)$l['stock_qty']:(float)$l['stock_qty']/$cv;
                        if($type==='BUY_X_GET_Y_SAME')$giftCount=$buy>0?floor($q/$buy)*$get:0.;
                        else { $giftCount=0.;foreach($slabs[$pid]??[] as $sl)
                            if($q+.001>=(float)$sl['min_qty']&&($sl['max_qty']===null||$q<=(float)$sl['max_qty']+.001))$giftCount=(float)$sl['free_qty']; }
                        if($giftCount>0)$gifts[]=['product_id'=>(int)$l['product_id'],'count'=>round($giftCount,3),
                            'basis'=>$p['reward_unit_basis'],'parent_index'=>$i];
                    }
                    break;
                }
                $qualifies=$buy<=0 ? $qualifiedBase+.001 >= max(0,$min) : $quantity+.001 >= $buy;
                if(!$qualifies)break;
                $rewardProduct=(int)($p['reward_product_id']??0);
                if($type==='MIX_MATCH_BOGO')$rewardProduct=(int)$lines[$indices[0]]['product_id'];
                if($type==='BUY_X_GET_Y_OTHER' && $rewardProduct<1)break;
                if(in_array($type,['FREE_GIFT','INVOICE_FREE_PRODUCT'],true))$giftCount=(float)$p['reward_qty'];
                else $giftCount=$buy>0 ? floor($quantity/$buy)*$get : 0.;
                if($giftCount<=0 || $rewardProduct<1)break;
                $gifts[]=['product_id'=>$rewardProduct,'count'=>round($giftCount,3),'basis'=>$p['reward_unit_basis'],'parent_index'=>$indices[0]];
                break;
            case 'CASHBACK_CREDIT':
                $cashback=min($qualifiedBase,max(0,(float)$p['credit_amount']));break;
            default:break;
        }
        // Do not offer a promotion with no computed effect.
        $total=sale_money(array_sum($lineSavings));
        if($total<=0 && !$gifts && $cashback<=0)continue;
        $rewardValue=0.;foreach($gifts as $g){
            $rp=sale_product($pdo,$branch,(int)$g['product_id']);$cv=max(1.,(float)($rp['secondary_conversion']??1));
            $rewardValue+=(float)$g['count'] * (($g['basis']==='SECONDARY')? ((float)$rp['base_selling_price']/$cv):(float)$rp['base_selling_price']);
        }
        $productOffers=['FIXED_DISCOUNT','PERCENT_DISCOUNT','PRICE_OVERRIDE','QTY_FIXED_DISCOUNT',
            'QTY_PERCENT_DISCOUNT','BUY_X_GET_Y_DISCOUNT','NTH_ITEM_DISCOUNT','DISCOUNT_WITH_CAP'];
        if(in_array($type,$productOffers,true)){
            foreach($lineSavings as $i=>$discount){
                if($discount<=0)continue;
                $candidates[]=['id'=>$pid,'type'=>$type,'indices'=>[$i],'line_savings'=>[$i=>$discount],
                    'gifts'=>[],'cashback'=>0.,'benefit'=>$discount,'rule'=>$p,
                    'qualified_qty'=>$candidateQty,'normal_amount'=>sale_money((float)$lines[$i]['base'])];
            }
            continue;
        }
        if(in_array($type,['BUY_X_GET_Y_SAME','FREE_QTY_SLAB'],true)){
            foreach($gifts as $gift){
                $i=$gift['parent_index'];$rp=sale_product($pdo,$branch,(int)$gift['product_id']);
                $cv=max(1.,(float)($rp['secondary_conversion']??1));
                $benefit=(float)$gift['count']*(($gift['basis']==='SECONDARY')?(float)$rp['base_selling_price']/$cv:(float)$rp['base_selling_price']);
                $candidates[]=['id'=>$pid,'type'=>$type,'indices'=>[$i],'line_savings'=>[],
                    'gifts'=>[$gift],'cashback'=>0.,'benefit'=>max(.01,$benefit),'rule'=>$p,
                    'qualified_qty'=>$candidateQty,'normal_amount'=>sale_money((float)$lines[$i]['base'])];
            }
            continue;
        }
        $candidates[]=['id'=>$pid,'type'=>$type,'indices'=>$indices,'line_savings'=>$lineSavings,'gifts'=>$gifts,'cashback'=>sale_money($cashback),'benefit'=>$total+max(0,$rewardValue)+$cashback,'rule'=>$p,'qualified_qty'=>round($candidateQty,3),'normal_amount'=>sale_money($qualifiedBase)];
    }
    if($coupon!=='' && !$matchedCoupon) sale_fail('Coupon code is invalid, expired, inactive or unavailable for these products.',422);
    usort($candidates,static fn($a,$b)=>($b['benefit']<=>$a['benefit']) ?: ($a['id']<=>$b['id']));
    // Non-stacking. Choose the most valuable combination of non-overlapping rules.
    $taken=[];$apps=[];$discounts=array_fill(0,count($lines),0.);$gifts=[];$cashbackTotal=0.;
    foreach($candidates as $candidate){
        $touches=array_keys($candidate['line_savings']);
        if(!$touches)$touches=$candidate['indices'];
        if(array_intersect($touches,array_keys($taken)))continue;
        foreach($touches as $i)$taken[$i]=true;
        foreach($candidate['line_savings'] as $i=>$v)$discounts[$i]=sale_money($discounts[$i]+$v);
        foreach($candidate['gifts'] as $g)$gifts[]=$g+['promotion_id'=>$candidate['id']];
        $cashbackTotal=sale_money($cashbackTotal+$candidate['cashback']);
        $apps[]=$candidate;
    }
    return ['discounts'=>$discounts,'applications'=>$apps,'gifts'=>$gifts,'cashback'=>$cashbackTotal,'total_discount'=>sale_money(array_sum($discounts))];
}

/** Server owns prices, HSN/tax and rounding; client totals are never trusted. */
/** Default ON keeps the legacy conversion. OFF uses multiplication only when both inputs are positive. */
function sale_quantity_mode(int $branch): int {
    return strtolower((string)app_setting('sales_quantity_mode','on',$branch)) === 'off' ? 0 : 1;
}
/** Display preference only: NEVER changes the invoice GST mode, HSN rate or tax calculation. */
function sale_gst_column_mode(int $branch): string {
    return strtolower((string)app_setting('sales_gst_column_mode','on',$branch)) === 'off' ? 'off' : 'on';
}
/** Return quantities follow the ORIGINAL invoice item's stored entry mode.
 * Existing primary/secondary database fields remain normalized for every stock,
 * credit, refund, report, and partial-return calculation.
 * OFF inputs: both positive => P*S secondary units; only P => P*conversion;
 * only S => S. Historical/ON items continue with P*conversion+S.
 */
function sale_return_quantity_values(array $invoiceItem, array $submitted): array {
    $mode = isset($invoiceItem['quantity_mode']) && (int)$invoiceItem['quantity_mode']===0 ? 0 : 1;
    $p = sale_num($submitted['primary_qty']??0,'return primary quantity',true,3);
    $sec = sale_num($submitted['secondary_qty']??0,'return secondary quantity',true,3);
    if($sec>0 && empty($invoiceItem['secondary_unit_id'])) sale_fail('This invoice item has no Secondary unit.',422);
    $conv=max(1.,(float)($invoiceItem['secondary_conversion']??1));
    $bothOff = $mode===0 && $p>0 && $sec>0;
    $quantity = round($bothOff ? $p*$sec : $p*$conv+$sec,3);
    if($quantity<=0) sale_fail('Return quantity must be greater than zero.',422);
    // Preserve original entered P/S for editing while using normalized fields
    // for existing reconciliation and stock movement queries.
    return ['quantity'=>$quantity, 'primary_qty'=>$bothOff?0.:$p,
        'secondary_qty'=>$bothOff?$quantity:$sec,
        'input_primary_qty'=>$p, 'input_secondary_qty'=>$sec, 'quantity_mode'=>$mode];
}
/** Existing documents keep their original quantity interpretation, even if Settings change. */
function sale_existing_quantity_mode(PDO $pdo,int $invoiceId): int {
    $row=sale_row($pdo,'SELECT quantity_mode FROM sales_invoice_items WHERE sales_invoice_id=? AND is_free_item=0 ORDER BY id LIMIT 1',[$invoiceId]);
    return $row && (int)$row['quantity_mode']===0 ? 0 : 1;
}
/** Batch rates are snapshots in the purchase's configured pricing unit. */
function sale_batch_require_transactions(PDO $pdo): void {
    $bad=$pdo->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('branches','products','product_batches','stock_transactions','stock_opening_movements','sales_invoices','sales_invoice_items','sales_returns','sales_return_items','sales_promotion_applications','customer_transactions','customer_transaction_allocations','customer_transaction_details','account_transactions','promotions','product_batch_sales_prices','audit_logs') AND ENGINE<>'InnoDB'")->fetchAll(PDO::FETCH_COLUMN);
    if($bad)sale_fail('Convert transaction tables to InnoDB before posting: '.implode(', ',$bad),409);
}
function sale_batch_has_prices(PDO $pdo,int $branch,int $pid,int $type): bool {
    if($type<1)return false;
    // Any saved Sales Type snapshot marks the product as purchase-priced.
    return (bool)sale_row($pdo,'SELECT id FROM product_batch_sales_prices WHERE branch_id=? AND product_id=? LIMIT 1',[$branch,$pid]);
}
/** Detect receipt history for automatic stock allocation, including older stock. */
function sale_has_purchase_history(PDO $pdo,int $branch,int $pid): bool {
    return (bool)sale_row($pdo,'SELECT pi.id FROM purchase_items pi JOIN purchases pu ON pu.id=pi.purchase_id AND pu.branch_id=? AND pu.status=1 WHERE pi.product_id=? LIMIT 1',[$branch,$pid])
        || (bool)sale_row($pdo,"SELECT st.id FROM stock_transactions st WHERE st.branch_id=? AND st.product_id=? AND st.reference_type='purchase' AND st.qty_in>0 LIMIT 1",[$branch,$pid]);
}
/** Backward compatibility: old receipts have NULL receipt MRP unit after the
 * schema migration. The updated Purchase API saves a non-NULL MRP unit and
 * separate lot for every new receipt. Any existing snapshot also marks a lot
 * as purchase-priced. Missing Sales Type rates on these lots must NOT fall
 * back to Product Master. Old stock keeps its configured master rate; this
 * is a current selling rate, not a fabricated historical receipt price. */
function sale_missing_purchase_price_reason(PDO $pdo,int $branch,array $p,?int $batch): ?string {
    $pid=(int)$p['id'];
    if($batch!==null){
        $snapshot=sale_row($pdo,'SELECT id FROM product_batch_sales_prices WHERE branch_id=? AND product_id=? AND batch_id=? LIMIT 1',[$branch,$pid,$batch]);
        if($snapshot)return 'Purchased stock lot has no saved selling price for the selected Sales Type. Review its original purchase before billing.';
        $receipt=sale_row($pdo,'SELECT pu.purchase_no,b.batch_no FROM product_batches b JOIN purchase_items pi ON pi.product_id=b.product_id AND pi.batch_no=b.batch_no COLLATE utf8mb4_unicode_ci AND pi.expiry_date <=> b.expiry_date JOIN purchases pu ON pu.id=pi.purchase_id AND pu.branch_id=b.branch_id AND pu.status=1 WHERE b.branch_id=? AND b.product_id=? AND b.id=? AND pi.mrp_unit_id IS NOT NULL ORDER BY pu.id DESC LIMIT 1',[$branch,$pid,$batch]);
        if($receipt)return 'Purchase '.$receipt['purchase_no'].' / '.$receipt['batch_no'].' has no saved selling price for the selected Sales Type. Open that purchase, enter and apply its selling price, then save it.';
        $lot=sale_row($pdo,'SELECT id FROM product_batches WHERE branch_id=? AND product_id=? AND id=? AND mrp_unit_id IS NOT NULL',[$branch,$pid,$batch]);
        if($lot)return 'Purchased stock lot has no saved selling price for the selected Sales Type. Verify its original purchase before billing.';
        // No upgraded receipt marker or snapshot: legacy batch / opening lot.
        return null;
    }
    // Pre-migration receipts can be pooled with opening stock (batch_id NULL).
    // Do not force historical purchases to be edited or generate new stock.
    // A receipt written using the upgraded schema must have a separate lot.
    $receipt=sale_row($pdo,"SELECT pu.purchase_no FROM purchase_items pi JOIN purchases pu ON pu.id=pi.purchase_id AND pu.branch_id=? AND pu.status=1 WHERE pi.product_id=? AND pi.mrp_unit_id IS NOT NULL AND (pi.batch_no IS NULL OR TRIM(pi.batch_no)='') LIMIT 1",[$branch,$pid]);
    if($receipt)return 'Purchase '.$receipt['purchase_no'].' has no separate receipt lot. Verify its saved selling prices before billing.';
    return null;
}
function sale_batch_primary_price(PDO $pdo,int $branch,array $p,?int $batch,int $type,?bool &$savedSnapshot=null,bool $strictPurchase=false): float {
    // Legacy unbatched stock has no historical lot price.
    $r=$batch===null?null:sale_row($pdo,'SELECT bp.* FROM product_batch_sales_prices bp JOIN product_batches b ON b.id=bp.batch_id AND b.branch_id=bp.branch_id AND b.product_id=bp.product_id WHERE bp.branch_id=? AND bp.product_id=? AND bp.batch_id=? AND bp.seller_type_id=?',[$branch,(int)$p['id'],$batch,$type]);
    $savedSnapshot=(bool)$r;
    if($r){
        $primary=(int)$p['primary_unit_id'];$secondary=(int)($p['secondary_unit_id']??0);$conv=$secondary>0?(float)$p['secondary_conversion']:1.;
        if((int)$r['primary_unit_id']!==$primary||(int)$r['secondary_unit_id']!==$secondary||abs((float)$r['secondary_conversion']-$conv)>.000001)
            sale_fail('Batch pricing units changed for '.$p['product_name'].'. Reconcile the product units before billing.',409);
        $unit=(int)$r['pricing_unit_id'];if(!in_array($unit,array_filter([$primary,$secondary]),true)||$conv<=0)sale_fail('Invalid saved batch pricing unit.',409);
        $rate=sale_money((float)$r['sale_price']*($unit===$secondary?$conv:1));
    }else{
        // Opening and pre-migration receipt stock use the configured master rate.
        if($strictPurchase && ($reason=sale_missing_purchase_price_reason($pdo,$branch,$p,$batch))!==null) sale_fail($p['product_name'].': '.$reason,409);
        $rate=sale_default_primary_rate($pdo,$branch,$type,$p);
    }
    if($rate<=0)sale_fail('No valid selling rate for '.$p['product_name'].' / selected batch.',409);
    return $rate;
}
/** Cent-safe proportional allocation. The last residual never exceeds a line's capacity. */
function sale_batch_apportion(float $amount,array $indices,array $lines,string $field): array {
    $left=(int)round($amount*100);$base=0;foreach($indices as $i)$base+=(int)round($lines[$i][$field]*100);
    if($left<0||$left>$base)sale_fail('Discount exceeds eligible batch amount.');
    $out=[];$remainingBase=$base;
    foreach($indices as $i){$cap=(int)round($lines[$i][$field]*100);$share=$remainingBase>0?(int)round($left*$cap/$remainingBase):0;
        $share=min($cap,$left,max($share,$left-($remainingBase-$cap)));$out[$i]=$share/100;$left-=$share;$remainingBase-=$cap;}
    if($left!==0)sale_fail('Batch discount allocation failed.',409);return $out;
}
/** The existing promotions engine must evaluate the original logical line once,
 * not repeat fixed benefits or lose quantity thresholds when prices split. */
function sale_batch_promo_eval(PDO $pdo,int $branch,string $date,int $type,array $lines,string $coupon=''): array {
    if(!array_filter($lines,static fn($l)=>!empty($l['batch_price_group'])))return sale_promo_eval($pdo,$branch,$date,$type,$lines,$coupon);
    $logical=[];$map=[];$keys=[];
    foreach($lines as $i=>$line){$group=(int)($line['batch_price_group']??0);$key=$group>0?'g:'.$line['product_id'].':'.$group:'r:'.$i;
        if(!isset($keys[$key])){$j=count($logical);$keys[$key]=$j;$logical[$j]=$line;$map[$j]=[$i];}
        else{$j=$keys[$key];$map[$j][]=$i;foreach(['base','stock_qty','gross','discount'] as $f)if(isset($line[$f]))$logical[$j][$f]=($logical[$j][$f]??0)+$line[$f];}
    }
    $promo=sale_promo_eval($pdo,$branch,$date,$type,$logical,$coupon);
    $discounts=array_fill(0,count($lines),0.);
    foreach($promo['discounts'] as $j=>$v)foreach(sale_batch_apportion((float)$v,$map[$j],$lines,'base') as $i=>$amt)$discounts[$i]=$amt;
    foreach($promo['applications'] as &$app){$indices=[];$savings=[];foreach($app['indices'] as $j)$indices=array_merge($indices,$map[$j]);
        foreach($app['line_savings'] as $j=>$v)foreach(sale_batch_apportion((float)$v,$map[$j],$lines,'base') as $i=>$amt)$savings[$i]=$amt;
        $app['indices']=$indices;$app['line_savings']=$savings;foreach($app['gifts'] as &$gift)$gift['parent_index']=$map[$gift['parent_index']][0];unset($gift);
    }unset($app);
    foreach($promo['gifts'] as &$gift)$gift['parent_index']=$map[$gift['parent_index']][0];unset($gift);
    $promo['discounts']=$discounts;return $promo;
}
function sale_batch_preview_key(array $calc): string {
    $rows=[];foreach($calc['items'] as $l)$rows[]=[(int)$l['source_index'],(int)$l['product_id'],(int)($l['batch_id']??0),round((float)$l['stock_qty'],3),round((float)$l['rate'],4),round((float)$l['line_total'],2),(int)($l['batch_price_group']??0),array_map(static fn($m)=>[(int)($m['batch_id']??0),round((float)$m['amount'],3)],$l['allocated_moves']??[])];
    return hash('sha256',json_encode([$rows,array_map(static fn($l)=>[(int)$l['product_id'],array_map(static fn($m)=>[(int)($m['batch_id']??0),round((float)$m['amount'],3)],$l['allocated_moves']??[])],$calc['gift_plans']??[]),$calc['grand_total'],$calc['gst_total'],$calc['promotion_discount']],JSON_PRESERVE_ZERO_FRACTION));
}
function sale_batch_verify_preview(array $calc,array $body): void {
    if(empty($calc['batch_pricing_applied']) && empty($calc['allocation_checked']) && empty($calc['auto_pricing_checked']))return;
    if(!hash_equals(sale_batch_preview_key($calc),(string)($body['batch_preview_key']??'')))sale_fail('Batch stock or rates changed. Refresh the Sales pricing preview and review totals before saving.',409);
}

function sale_batch_column_enabled(int $branch): bool {
    return strtolower((string)app_setting('show_batch_column','on',$branch))!=='off';
}
/** Only new/changed manual choices depend on visibility. Saved historical allocations remain intact. */
function sale_validate_billing_batch_choice(int $branch,?int $batch,string $batchText,?array $prior,int $pid): void {
    if($prior && (int)$prior['product_id']===$pid && (int)($prior['batch_id']??0)===(int)($batch??0))return;
    if($batch===null && $batchText==='')return;
    if(!sale_batch_column_enabled($branch))sale_fail('Batch selection is disabled in Billing Settings. Use automatic stock allocation.',409);
    sale_need('batch_edit');
}
function sale_compute(PDO $pdo,int $branch,array $body,array $cust,array $branchRow,?int $quantityMode=null): array {
    $quantityMode = $quantityMode === null ? sale_quantity_mode($branch) : $quantityMode;
    if(!in_array($quantityMode,[0,1],true)) sale_fail('Invalid Sales quantity mode.');
    // Never let client payload switch the mode to obtain a different stock/price computation.
    if(isset($body['quantity_mode']) && (string)$body['quantity_mode']!==($quantityMode===1?'on':'off')) {
        sale_fail('Sales Quantity Mode has changed. Refresh Sales before saving to use the current branch mode.',409);
    }
    $doc=(int)($body['document_type']??4); if($doc<1||$doc>5) sale_fail('Invalid document type.');
    $mode=(int)($body['tax_mode']??1);if(!in_array($mode,[0,1],true))sale_fail('Invalid GST mode.');
    $discountType=(int)($body['overall_discount_type']??1);if(!in_array($discountType,[1,2],true))sale_fail('Invalid overall discount type.');
    $discountValue=sale_num($body['overall_discount_value']??0,'overall discount');
    if($discountType===1 && $discountValue>100) sale_fail('Overall discount cannot exceed 100%.');
    $campaign=sale_num($body['promotion_discount']??0,'promotion discount');
    if($campaign>0) sale_fail('scheme discounts are computed automatically; do not submit a manual promotional amount.');
    $lines=$body['items']??null;if(!is_array($lines)||!count($lines)||count($lines)>150) sale_fail('Enter 1–150 valid Sales items.');
    // Automatic GST routing using verified branch and customer GST State Codes.
    // Customer State Code is mandatory on the Customer Master; do not silently
    // produce CGST/SGST where the location of supply is unknown.
    $fromState = sale_state_snapshot($branchRow['state_code'] ?? null);
    $toState = sale_state_snapshot($cust['state_code'] ?? null);
    if ($mode === 1 && ($fromState === null || $toState === null)) {
        sale_fail('GST billing requires valid Branch and Customer State Codes. Update the respective masters.', 422);
    }
    $interstate = $mode === 1 && $fromState !== $toState;
    $supplyType = $mode === 1 ? ($interstate ? 2 : 1) : null;
    $out=[];$baseTotal=0.;$subtotal=0.;$seen=[];$reserved=[];$batchPricingApplied=false;$allocationChecked=false;$autoPricingChecked=false;
    $typeId=(int)($body['promotion_sales_type_id']??$cust['sales_type_id']);$docDate=sale_date($body['document_date']??date('Y-m-d'),'document date');
    $priorInvoice=(int)($body['_pricing_existing_invoice']??0);$priorRows=[];$groupCounter=0;
    if($priorInvoice>0){
        $priorHeader=sale_row($pdo,'SELECT sales_type_id,status FROM sales_invoices WHERE id=? AND branch_id=?',[$priorInvoice,$branch]);
        if(!$priorHeader)sale_fail('Invoice not found.',404);
        foreach(sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? AND is_free_item=0',[$priorInvoice]) as $old){$priorRows[(int)$old['id']]=$old;$groupCounter=max($groupCounter,(int)$old['batch_price_group']);}
    }
    foreach(array_values($lines) as $i=>$item){
        if(!is_array($item))sale_fail('Invalid item row.');
        $pid=sale_id($item['product_ref']??$item['ref']??null,'product');
        $p=sale_product($pdo,$branch,$pid);
        $conv=(float)($p['secondary_conversion']??1);if($conv<=0)$conv=1.;
        $prim=sale_num($item['primary_qty']??0,'primary quantity');$sec=sale_num($item['secondary_qty']??0,'secondary quantity');
        if($prim+$sec<=0) sale_fail('Quantity must be above zero on item '.($i+1));
        if(($p['secondary_unit_id']??null)===null && $sec>0) sale_fail('Product has no secondary unit.');
        // OFF: both entered => P*S pieces; P-only => P*conversion; S-only => S.
        // Existing primary_qty/secondary_qty columns MUST contain normalized units
        // because returns, inventory, stock movements and reports use them directly.
        $quantity=round($quantityMode===0 && $prim>0 && $sec>0 ? $prim*$sec : $prim*$conv+$sec,3);
        if($quantity<=0) sale_fail('Invalid normalized quantity.');
        $storedPrimary = $quantityMode===0 && $prim>0 && $sec>0 ? 0.0 : $prim;
        $storedSecondary = $quantityMode===0 && $prim>0 && $sec>0 ? $quantity : $sec;
        $rate=sale_num($item['rate']??0,'selling rate');
        $dt=(int)($item['discount_type']??1);if(!in_array($dt,[1,2],true))sale_fail('Invalid discount type.');
        $dv=sale_num($item['discount_value']??0,'product discount');
        if($dt===1&&$dv>100) sale_fail('Product discount exceeds 100%.');
        // rates are per PRIMARY unit by Sales form design
        // Same normalized quantity drives line price, GST, discounts and issued stock.
        // Preserve the existing ON-mode monetary formula exactly (before quantity rounding).
        $gross=sale_money(($quantityMode===1 ? ($prim+$sec/$conv) : ($quantity/$conv))*$rate);
        $disc=sale_money(min($gross,$dt===1?$gross*$dv/100:$dv));
        $base=sale_money($gross-$disc);
        $batch=null;$batchText=trim((string)($item['batch']??''));
        if($batchText!=='' && strlen($batchText)>100) sale_fail('Batch number too long.');
        if(!empty($item['batch_ref']))$batch=sale_optional_id($item['batch_ref'],'product_batch');
        if($batch===null&&$batchText!==''){
            $matches=sale_rows($pdo,'SELECT id FROM product_batches WHERE branch_id=? AND product_id=? AND batch_no=?',[$branch,$pid,$batchText]);
            if(count($matches)>1)sale_fail('Multiple batches have this number. Select exact batch/expiry.');
            $batch=$matches? (int)$matches[0]['id']:null;
        }
        if($batchText!=='' && $batch===null) sale_fail('Selected batch does not exist.');
        if($batch!==null){
            $check=sale_row($pdo,'SELECT id,batch_no,stock_qty,expiry_date FROM product_batches WHERE id=? AND product_id=? AND branch_id=?',[$batch,$pid,$branch]);
            if(!$check)sale_fail('Batch does not match product.');
            if($batchText!=='' && $batchText!==(string)$check['batch_no']) sale_fail('Batch reference does not match the selected batch number.');
            if((float)$check['stock_qty']<=0 && !$priorInvoice) sale_fail('Selected batch has no available stock.',409);
        }
        $prior=null;
        if(!empty($item['item_ref'])){
            $oldId=sale_id($item['item_ref'],'sales_invoice_item');$prior=$priorRows[$oldId]??null;
            if(!$prior)sale_fail('Sales item does not belong to this invoice.',409);
        }
        sale_validate_billing_batch_choice($branch,$batch,$batchText,$prior,$pid);
        $oldGroup=$prior && (int)$prior['product_id']===$pid ? (int)$prior['batch_price_group']:0;
        $keepGroup=$oldGroup>0 && abs((float)$prior['rate']-$rate)<.00001;
        if($keepGroup && (int)$priorHeader['sales_type_id']!==$typeId)sale_fail('Sales Type changed for a saved batch-price line. Remove it and select the product again.',409);
        // Client can request a manual rate only with the existing rate-edit permission.
        $hasPrices=$typeId>0 && (sale_batch_has_prices($pdo,$branch,$pid,$typeId) || sale_has_purchase_history($pdo,$branch,$pid));
        $samePrior=$prior && (int)$prior['product_id']===$pid;
        $autoBatch=$hasPrices && !$samePrior && ($item['batch_pricing']??'auto')!=='manual';
        if($hasPrices && !$samePrior && !$autoBatch)sale_need('rate_edit');
        if(!$priorInvoice && !$autoBatch && $typeId>0 && ($item['batch_pricing']??'')==='auto'){
            // Never accept a stale/zero browser rate for a new automatic line.
            // Preview and posting resolve the same server-side master price.
            $rate=sale_default_primary_rate($pdo,$branch,$typeId,$p);
            if($rate<=0)sale_fail('No valid selling rate for '.$p['product_name'].' / selected Sales Type.',409);
            $gross=sale_money(($quantityMode===1?($prim+$sec/$conv):($quantity/$conv))*$rate);
            $disc=sale_money(min($gross,$dt===1?$gross*$dv/100:$dv));$base=sale_money($gross-$disc);
            $autoPricingChecked=true;
        }

        if($autoBatch && $priorInvoice>0 && (int)$priorHeader['status']===2)
            sale_fail('Add new batch-priced products in a separate Sales invoice; posted invoice correction retains existing price groups.',409);
        if($autoBatch && $prior && (int)$prior['product_id']!==$pid)sale_fail('Remove the old item and add the batch-priced product as a new row.',409);
        $key=$pid.':'.($batch??'auto').($keepGroup?':g'.$oldGroup.':'.number_format($rate,4,'.',''):'');
        if(isset($seen[$key]))sale_fail('Duplicate product/batch price line; update quantity on the original line.');$seen[$key]=true;
        $gst=$mode?(float)($p['hsn_gst_rate']??0):0.;
        if($mode && $gst>0 && (float)($p['cess_rate']??0)>0) sale_fail('CESS tax products need additional invoice tax columns before posting.');
        // Per-invoice line Inclusive/Exclusive choice. Product Master supplies the default.
        $masterTaxType = (int)($p['sale_tax_type'] ?? 2);
        $taxType = (int)($item['sale_tax_type'] ?? $masterTaxType);
        if (!in_array($taxType, [1, 2], true)) sale_fail('Select Inclusive or Exclusive pricing for item '.($i+1));
        if ($taxType !== $masterTaxType) sale_need('gst_toggle');
        $line=['product'=>$p,'product_id'=>$pid,'batch_id'=>$batch,'primary_qty'=>$storedPrimary,'secondary_qty'=>$storedSecondary,
            'input_primary_qty'=>$prim,'input_secondary_qty'=>$sec,'quantity_mode'=>$quantityMode,'stock_qty'=>$quantity,'rate'=>$rate,'discount_type'=>$dt,'discount_value'=>$dv,'gross'=>$gross,'discount'=>$disc,'base'=>$base,'promo'=>0.,'overall'=>0.,'gst_rate'=>$gst,'sale_tax_type'=>$taxType,'source_index'=>$i,'batch_price_group'=>$keepGroup?$oldGroup:0,'batch_sales_type'=>$typeId,'server_batch_rate'=>false];
        $parts=[];
        if($autoBatch){
            if($priorInvoice>0 && array_filter($priorRows,static fn($r)=>(int)$r['product_id']===$pid))sale_fail('Edit the existing saved price group or add this product on a new Sales document.',409);
            // FIFO / FEFO allocation follows existing stock order and date/expiry rules.
            $moves=sale_item_assignments($pdo,$branch,$line,$docDate,$reserved);
            $groups=[];foreach($moves as $move){$bid=$move['batch_id']===null?null:(int)$move['batch_id'];$savedSnapshot=false;$r=sale_batch_primary_price($pdo,$branch,$p,$bid,$typeId,$savedSnapshot,true);$k=number_format($r,4,'.','');
                $reserveKey=$bid===null?'p:'.$pid:$bid;
                $reserved[$reserveKey]=round(($reserved[$reserveKey]??0)+(float)$move['amount'],3);
                if(!isset($groups[$k]))$groups[$k]=['rate'=>$r,'qty'=>0.,'moves'=>[],'sources'=>[]];$groups[$k]['qty']=round($groups[$k]['qty']+$move['amount'],3);$groups[$k]['moves'][]=$move;$groups[$k]['sources'][$savedSnapshot?'purchase':'legacy_master']=true;
            }
            $groupId=++$groupCounter;$batchPricingApplied=true;
            foreach($groups as $g){$part=$line;$part['rate']=$g['rate'];$part['stock_qty']=$g['qty'];$part['batch_price_group']=$groupId;$part['server_batch_rate']=true;$part['allocated_moves']=$g['moves'];$part['rate_source']=count($g['sources'])>1?'mixed':array_key_first($g['sources']);$allocationChecked=true;
                // Preserve entered unit representation if no split occurred. For splits,
                // secondary-only quantities avoid multiplication-mode ambiguity.
                if(count($groups)>1){$part['primary_qty']=$part['input_primary_qty']=$p['secondary_unit_id']!==null?0.:$g['qty'];$part['secondary_qty']=$part['input_secondary_qty']=$p['secondary_unit_id']!==null?$g['qty']:0.;}
                $part['gross']=sale_money(($g['qty']/$conv)*$g['rate']);$parts[]=$part;
            }
            if($dt===2){$indices=array_keys($parts);$shares=sale_batch_apportion($dv,$indices,$parts,'gross');}
            foreach($parts as $j=>&$part){$part['discount_value']=$dt===2?$shares[$j]:$dv;$part['discount']=sale_money($dt===2?$shares[$j]:$part['gross']*$dv/100);$part['base']=sale_money($part['gross']-$part['discount']);}unset($part);
        }else{
            if($rate<=0)sale_fail('Selling rate must be greater than zero.');
            if($dt===2 && $dv>$gross)sale_fail('Fixed discount exceeds product amount.');
            // Reserve other newly entered tracked rows as well, to avoid overlap
            // when a manual and automatic line use the same stock.
            if(!$priorInvoice && $typeId>0 && ($doc>=4 || $hasPrices)){
                $line['allocated_moves']=sale_item_assignments($pdo,$branch,$line,$docDate,$reserved);$allocationChecked=true;
                foreach($line['allocated_moves'] as $move){$key=$move['batch_id']===null?'p:'.$pid:(int)$move['batch_id'];$reserved[$key]=round(($reserved[$key]??0)+(float)$move['amount'],3);}
            }
            $parts=[$line];
        }
        foreach($parts as $part){$out[]=$part;$baseTotal+=$part['base'];$subtotal+=$part['gross'];}
        if(count($out)>150)sale_fail('Batch price groups exceed 150 invoice lines. Use fewer products.');
    }
    $baseTotal=sale_money($baseTotal);$subtotal=sale_money($subtotal);
    $promo=sale_batch_promo_eval($pdo,$branch,sale_date($body['document_date']??date('Y-m-d'),'document date'),
        (int)($body['promotion_sales_type_id']??$cust['sales_type_id']),$out,
        strtoupper(trim((string)($body['coupon_code']??''))));
    if($promo['total_discount']>0 || $promo['gifts'] || $promo['cashback']>0){sale_need('apply_discount');sale_need('promotion_discount');}
    $netBase=sale_money(max(0,$baseTotal-$promo['total_discount']));
    $overall=sale_money(min($netBase,$discountType===1?$netBase*$discountValue/100:$discountValue));
    if($discountType===2&&$discountValue>$netBase) sale_fail('Overall discount exceeds eligible amount.');
    $distributed=0.;$taxable=0.;$gstTotal=0.;$beforeRound=0.;
    foreach($out as $i=>&$r){
        $r['promo']=sale_money(min($r['base'],(float)($promo['discounts'][$i]??0)));
        $r['overall']=$i===count($out)-1?sale_money($overall-$distributed):($netBase>0?sale_money($overall*max(0,$r['base']-$r['promo'])/$netBase):0.);
        $distributed+=$r['overall'];
        $r['tax']=sale_taxed_line(sale_money(max(0,$r['base']-$r['promo']-$r['overall'])),$r['gst_rate'],$r['sale_tax_type'],$mode,(bool)$interstate);
        $r['line_total']=sale_money(array_sum($r['tax']));$taxable+=$r['tax']['taxable'];$gstTotal+=$r['tax']['cgst']+$r['tax']['sgst']+$r['tax']['igst'];$beforeRound+=$r['line_total'];
    }unset($r);
    $giftPlans=[];
    if(!$priorInvoice && $typeId>0 && $doc>=4){
        foreach($promo['gifts'] as $gift){$free=sale_promo_free_line($pdo,$branch,$gift);
            $free['allocated_moves']=sale_item_assignments($pdo,$branch,$free,$docDate,$reserved);
            foreach($free['allocated_moves'] as $move){$key=$move['batch_id']===null?'p:'.$free['product_id']:(int)$move['batch_id'];$reserved[$key]=round(($reserved[$key]??0)+(float)$move['amount'],3);}
            $giftPlans[]=$free;
        }
    }
    $beforeRound=sale_money($beforeRound);
    $rounding=!empty($body['round_off_enabled']);$round=$rounding?sale_money(round($beforeRound)-$beforeRound):0.;
    $grand=sale_money($beforeRound+$round);
    return ['document_type'=>$doc,'tax_mode'=>$mode,'gst_supply_type'=>$mode?(int)$supplyType:null,'overall_discount_type'=>$discountType,'overall_discount_value'=>$discountValue,'round_off'=>$round,'grand_total'=>$grand,'subtotal'=>$subtotal,'product_discount'=>sale_money($subtotal-$baseTotal),'overall_discount'=>$overall,'taxable_total'=>sale_money($taxable),'gst_total'=>sale_money($gstTotal),'promotion_discount'=>$promo['total_discount'],'promotion'=>$promo,'items'=>$out,'auto_pricing_checked'=>$autoPricingChecked,'batch_pricing_applied'=>$batchPricingApplied,'allocation_checked'=>$allocationChecked,'gift_plans'=>$giftPlans];
}
function sale_seq(PDO $pdo,int $branch,int $type,string $invoiceDate): string {
    // Must run inside an active transaction AFTER sale_branch(..., true).
    // Branch lock serializes saves; app_settings stores both format and serial.
    if (!$pdo->inTransaction()) sale_fail('A transaction is required for Sales numbering.', 500);
    $base = 'sales_doc_' . $type . '_';
    $prefix = strtoupper(trim((string) app_setting($base . 'prefix', 'SAL'.$type, $branch)));
    $format = (string) app_setting($base . 'format', 'ym', $branch);
    $separator = (string) app_setting($base . 'separator', '-', $branch);
    $digits = (int) app_setting($base . 'digits', '5', $branch);
    $start = (int) app_setting($base . 'start', '1', $branch);
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,17}$/D', $prefix)
        || !in_array($format, ['ym','fy','year','none'], true)
        || !in_array($separator, ['-','/'], true)
        || $digits<3 || $digits>8 || $start<1 || $start>99999999)
        sale_fail('Invalid Sales numbering configuration. Check Settings.', 409);

    $date = new DateTimeImmutable($invoiceDate);
    $period = '';
    $periodKey = 'ALL';
    if ($format === 'ym') {
        $period = $date->format('ym');
        $periodKey = 'M'.$date->format('Ym');
    } elseif ($format === 'year') {
        $period = $date->format('Y');
        $periodKey = 'Y'.$period;
    } elseif ($format === 'fy') {
        $fyStart = (string) app_setting('financial_year_start','04-01',$branch);
        if (!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/D',$fyStart))
            sale_fail('Invalid financial-year start date in Settings.', 409);
        $year = (int) $date->format('Y');
        $cutoff = DateTimeImmutable::createFromFormat('!Y-m-d', $year.'-'.$fyStart);
        if (!$cutoff) sale_fail('Invalid financial-year start date in Settings.', 409);
        if ($date < $cutoff) $year--;
        $period = sprintf('%02d-%02d',$year%100,($year+1)%100);
        $periodKey = 'FY'.$year;
    }
    $stem = $prefix . $separator . ($period !== '' ? $period . $separator : '');
    $counterKey = $base . 'last_' . $periodKey;
    $counter = sale_row($pdo,
        'SELECT id, setting_value FROM app_settings WHERE branch_id=? AND setting_key=? FOR UPDATE',
        [$branch,$counterKey]
    );
    $last = $counter ? max(0,(int)$counter['setting_value']) : 0;

    // Seed/verify against historical invoices so a prefix or period change cannot
    // silently reuse an old document number, including converted/cancelled records.
    $like = str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$stem) . '%';
    $existing = sale_rows($pdo,
        'SELECT document_no FROM sales_invoices WHERE branch_id=? AND document_type=? AND document_no LIKE ?',
        [$branch,$type,$like]
    );
    $pattern = '/^'.preg_quote($stem,'/').'([0-9]+)$/D';
    foreach ($existing as $invoice) {
        if (preg_match($pattern,(string)$invoice['document_no'],$m))
            $last = max($last,(int)$m[1]);
    }
    $next = max($last+1,$start);
    if ($next > 99999999) sale_fail('Sales numbering range exhausted; contact administrator.', 409);
    $documentNo = $stem . str_pad((string)$next,$digits,'0',STR_PAD_LEFT);
    if (strlen($documentNo)>60) sale_fail('Generated document number exceeds 60 characters.', 409);

    if ($counter) {
        $pdo->prepare('UPDATE app_settings SET setting_value=?,updated_at=NOW() WHERE id=?')
            ->execute([(string)$next,(int)$counter['id']]);
    } else {
        $pdo->prepare('INSERT INTO app_settings (branch_id,setting_key,setting_value,description,created_at,updated_at) VALUES (?,?,?, ?,NOW(),NOW())')
            ->execute([$branch,$counterKey,(string)$next,'Last committed Sales document serial (automatic).']);
    }
    return $documentNo;
}
function sale_new_transaction_no(PDO $pdo,int $branch,string $prefix): string {
    // Caller holds branch lock; unique ID is derived from last matching transaction under lock.
    $s=$pdo->prepare('SELECT transaction_no FROM customer_transactions WHERE branch_id=? AND transaction_no LIKE ? ORDER BY id DESC LIMIT 1');$s->execute([$branch,$prefix.'%']);
    $last=(string)($s->fetchColumn()?:'');$n=(preg_match('/-(\d+)$/',$last,$m)?(int)$m[1]:0)+1;
    return $prefix.str_pad((string)$n,6,'0',STR_PAD_LEFT);
}
function sale_save_line(PDO $pdo,int $invoiceId,array $l,?int $existing=null): int {
    $p=$l['product'];$t=$l['tax'];$data=[$l['product_id'],$l['batch_id'],(string)$p['product_name'],(string)($p['hsn_code']??''),(int)$p['primary_unit_id'],$p['secondary_unit_id']? (int)$p['secondary_unit_id']:null,($p['secondary_conversion']??null)>0?(float)$p['secondary_conversion']:1.,$l['primary_qty'],$l['secondary_qty'],(int)$p['primary_unit_id'],$l['rate'],$l['discount_type'],$l['discount_value'],$l['promo'],$l['overall'],$l['sale_tax_type'],$l['gst_rate'],$t['taxable'],$t['cgst'],$t['sgst'],$t['igst']];
    if($existing!==null){
        $data=array_merge($data,[(float)($l['input_primary_qty']??$l['primary_qty']),(float)($l['input_secondary_qty']??$l['secondary_qty']),(int)($l['quantity_mode']??1),(int)($l['batch_price_group']??0)]);
        $sql='UPDATE sales_invoice_items SET product_id=?,batch_id=?,product_name=?,hsn_code=?,primary_unit_id=?,secondary_unit_id=?,secondary_conversion=?,primary_qty=?,secondary_qty=?,rate_unit_id=?,rate=?,discount_type=?,discount_value=?,promotion_discount_amount=?,overall_discount_amount=?,sale_tax_type=?,gst_rate=?,taxable_amount=?,cgst_amount=?,sgst_amount=?,igst_amount=?,input_primary_qty=?,input_secondary_qty=?,quantity_mode=?,batch_price_group=? WHERE id=? AND sales_invoice_id=?';
        $s=$pdo->prepare($sql);$s->execute(array_merge($data,[$existing,$invoiceId]));return $existing;
    }
    $data=array_merge($data,[(float)($l['input_primary_qty']??$l['primary_qty']),(float)($l['input_secondary_qty']??$l['secondary_qty']),(int)($l['quantity_mode']??1),(int)($l['batch_price_group']??0)]);
    $sql='INSERT INTO sales_invoice_items(sales_invoice_id,product_id,batch_id,product_name,hsn_code,primary_unit_id,secondary_unit_id,secondary_conversion,primary_qty,secondary_qty,rate_unit_id,rate,discount_type,discount_value,promotion_discount_amount,overall_discount_amount,sale_tax_type,gst_rate,taxable_amount,cgst_amount,sgst_amount,igst_amount,input_primary_qty,input_secondary_qty,quantity_mode,batch_price_group) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
    $s=$pdo->prepare($sql);$s->execute(array_merge([$invoiceId],$data));return (int)$pdo->lastInsertId();
}
/** A free product is a real zero-price invoice item, always stock-issued on posting. */
function sale_promo_free_line(PDO $pdo,int $branch,array $gift): array {
    $p=sale_product($pdo,$branch,(int)$gift['product_id']);
    $cv=max(1.,(float)($p['secondary_conversion']??1));
    if($gift['basis']==='SECONDARY'){$primary=0.;$secondary=(float)$gift['count'];}
    else {$primary=(float)$gift['count'];$secondary=0.;}
    if($secondary>0 && empty($p['secondary_unit_id'])) sale_fail('Promotional reward has no secondary unit: '.$p['product_name']);
    $q=round($primary*$cv+$secondary,3);
    if($q<=0) sale_fail('Invalid free product quantity.');
    return ['product'=>$p,'product_id'=>(int)$p['id'],'batch_id'=>null,
      'primary_qty'=>$primary,'secondary_qty'=>$secondary,'stock_qty'=>$q,'rate'=>0.,
      'discount_type'=>1,'discount_value'=>0.,'gross'=>0.,'discount'=>0.,'base'=>0.,'promo'=>0.,'overall'=>0.,
      'gst_rate'=>0.,'sale_tax_type'=>2,'tax'=>['taxable'=>0.,'cgst'=>0.,'sgst'=>0.,'igst'=>0.]];
}
function sale_promo_record(PDO $pdo,int $branch,int $invoice,int $customer,string $date,int $user,array $promo,array $normalIds,bool $posting): void {
    // Saving a draft may replace its calculated discounts, but never creates a
    // cashback payment or a posted promotion application.
    if(!$posting)return;
    foreach($promo['applications'] as $app){
        $first=$app['indices'][0]??null;
        $itemId=$first!==null?($normalIds[$first]??null):null;
        $reward=$app['gifts'][0]??null;
        $rule=$app['rule'];$discount=sale_money(array_sum($app['line_savings']));
        $stmt=$pdo->prepare('INSERT INTO sales_promotion_applications
        (branch_id,sales_invoice_id,sales_invoice_item_id,customer_id,promotion_id,promotion_type,buy_unit_basis,reward_unit_basis,
         qualified_qty,normal_amount,discount_amount,free_qty,reward_product_id,promo_price,cashback_credit_amount,snapshot_json,status,created_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,NOW())');
        $stmt->execute([$branch,$invoice,$itemId,$customer,(int)$app['id'],$app['type'],(string)$rule['buy_unit_basis'],
          (string)$rule['reward_unit_basis'],$app['qualified_qty'],$app['normal_amount'],$discount,
          (float)($reward['count']??0),$reward['product_id']??null,$rule['promo_price']??null,$app['cashback'],
          json_encode(['date'=>$date,'qualified_qty'=>$app['qualified_qty'],'line_discount'=>$app['line_savings'],
            'reward'=>$app['gifts'],'rule'=>$app['rule']],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)]);
        $applicationId=(int)$pdo->lastInsertId();
        if((float)$app['cashback']>0){
            // Only the posted source contributes credit. No account money-in is created.
            $no=sale_new_transaction_no($pdo,$branch,'CBK-'.date('ym').'-');
            $s=$pdo->prepare('INSERT INTO customer_transactions
            (branch_id,customer_id,transaction_no,transaction_date,transaction_type,payment_for,promotion_application_id,
             reversal_of_id,amount,status,created_by,created_at)
             VALUES (?,?,?,?,3,NULL,?,NULL,?,1,?,NOW())');
            $s->execute([$branch,$customer,$no,$date,$applicationId,$app['cashback'],$user]);
        }
    }
}
/** As-of availability from the stock journal, anchored to locked current stock.
 * A compensated sale issue AND its reversal must be ignored as a pair: an
 * invoice edit replaces that issue and should not consume stock twice.
 * This does not alter any historical journal rows or product opening stock.
 */
function sale_batch_stock_on_date(PDO $pdo,int $branch,int $product,int $batch,string $documentDate,float $currentQty): float {
    $later=sale_row($pdo,"SELECT COALESCE(SUM(CASE
        WHEN st.reference_type='sales_issue_reversal' AND st.transaction_type=5 THEN 0
        WHEN st.reference_type='sales_invoice_item' AND st.transaction_type=2
          AND EXISTS(SELECT 1 FROM stock_transactions fix
            WHERE fix.branch_id=st.branch_id AND fix.reference_type='sales_issue_reversal'
              AND fix.transaction_type=5 AND fix.reference_id=st.id) THEN 0
        ELSE st.qty_in-st.qty_out END),0) net
        FROM stock_transactions st
        WHERE st.branch_id=? AND st.product_id=? AND st.batch_id=? AND st.transaction_date>?",
        [$branch,$product,$batch,$documentDate]);
    return round($currentQty-(float)($later['net']??0),3);
}
function sale_unbatched_stock_on_date(PDO $pdo,int $branch,int $product,string $documentDate): float {
    $r=sale_row($pdo,"SELECT COALESCE(SUM(CASE
        WHEN st.reference_type='sales_issue_reversal' AND st.transaction_type=5 THEN 0
        WHEN st.reference_type='sales_invoice_item' AND st.transaction_type=2
          AND EXISTS(SELECT 1 FROM stock_transactions fix
            WHERE fix.branch_id=st.branch_id AND fix.reference_type='sales_issue_reversal'
              AND fix.transaction_type=5 AND fix.reference_id=st.id) THEN 0
        ELSE st.qty_in-st.qty_out END),0) qty
        FROM stock_transactions st
        WHERE st.branch_id=? AND st.product_id=? AND st.batch_id IS NULL AND st.transaction_date<=?",
        [$branch,$product,$documentDate]);
    return round((float)($r['qty']??0),3);
}
/** Signed opening-source movements reference the SAME immutable stock transaction ID. */
function sale_opening_source(PDO $pdo,int $branch,int $product,int $transactionId,float $delta): void {
    $delta=round($delta,3);
    if (abs($delta)<.0005) return;
    $q=$pdo->prepare('INSERT INTO stock_opening_movements
        (branch_id,product_id,stock_transaction_id,qty_change,created_at) VALUES (?,?,?,?,NOW())');
    $q->execute([$branch,$product,$transactionId,$delta]);
}
function sale_opening_stock(PDO $pdo,int $branch,int $product,?string $asOf=null): float {
    $sql=$asOf===null
      ? 'SELECT COALESCE(SUM(om.qty_change),0) qty FROM stock_opening_movements om'
      : "SELECT COALESCE(SUM(CASE
           WHEN st.reference_type='sales_issue_reversal' AND st.transaction_type=5 THEN 0
           WHEN st.reference_type='sales_invoice_item' AND st.transaction_type=2
             AND EXISTS (SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=st.branch_id
                AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5
                AND fix.reference_id=st.id) THEN 0
           ELSE om.qty_change END),0) qty
           FROM stock_opening_movements om JOIN stock_transactions st ON st.id=om.stock_transaction_id";
    $args=[$branch,$product];
    $sql.=' WHERE om.branch_id=? AND om.product_id=?';
    if ($asOf!==null) {$sql.=' AND st.transaction_date<=?';$args[]=$asOf;}
    $r=sale_row($pdo,$sql,$args);
    return round((float)($r['qty']??0),3);
}
/** Original unbatched Sale item's opening allocation, net of replaced/reversed issues. */
function sale_item_opening_issued(PDO $pdo,int $branch,int $itemId): float {
    $r=sale_row($pdo,"SELECT COALESCE(SUM(om.qty_change),0) q
        FROM stock_opening_movements om JOIN stock_transactions st ON st.id=om.stock_transaction_id
        WHERE om.branch_id=? AND
         ((st.reference_type='sales_invoice_item' AND st.transaction_type=2 AND st.reference_id=?)
           OR (st.reference_type='sales_issue_reversal' AND st.transaction_type=5
               AND EXISTS(SELECT 1 FROM stock_transactions original
                   WHERE original.id=st.reference_id AND original.branch_id=st.branch_id
                      AND original.reference_type='sales_invoice_item' AND original.reference_id=?)))",
         [$branch,$itemId,$itemId]);
    return max(0,round(-(float)($r['q']??0),3));
}
/** Previously restored opening-source qty of same item, incl. edited/cancelled returns. */
function sale_item_opening_returned(PDO $pdo,int $branch,int $itemId): float {
    $r=sale_row($pdo,"SELECT COALESCE(SUM(om.qty_change),0) q FROM stock_opening_movements om
       JOIN stock_transactions st ON st.id=om.stock_transaction_id
       JOIN sales_return_items ri ON ri.id=st.reference_id
       WHERE om.branch_id=? AND ri.sales_invoice_item_id=?
         AND st.reference_type IN ('sales_return_item','sales_return_reverse')",[$branch,$itemId]);
    return max(0,round((float)($r['q']??0),3));
}
function sale_reversal_opening_source(PDO $pdo,int $branch,int $originalTxn): float {
    $r=sale_row($pdo,'SELECT COALESCE(SUM(qty_change),0) q FROM stock_opening_movements
        WHERE branch_id=? AND stock_transaction_id=?',[$branch,$originalTxn]);
    return round(-(float)($r['q']??0),3);
}
function sale_return_reversal_source(PDO $pdo,int $branch,int $product,int $returnItemId): float {
    // A return item can be edited repeatedly: choose its latest unmatched restock entry.
    $r=sale_row($pdo,"SELECT om.qty_change q FROM stock_transactions st
       JOIN stock_opening_movements om ON om.stock_transaction_id=st.id AND om.branch_id=st.branch_id
       WHERE st.branch_id=? AND st.product_id=? AND st.reference_type='sales_return_item'
         AND st.reference_id=? AND NOT EXISTS (
            SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=st.branch_id
             AND fix.reference_type='sales_return_reverse' AND fix.reference_id=st.reference_id
             AND fix.id>st.id AND NOT EXISTS(
                SELECT 1 FROM stock_transactions newer WHERE newer.branch_id=st.branch_id
                  AND newer.reference_type='sales_return_item' AND newer.reference_id=st.reference_id
                  AND newer.id>st.id AND newer.id<fix.id))
        ORDER BY st.id DESC LIMIT 1",[$branch,$product,$returnItemId]);
    return round(-(float)($r['q']??0),3);
}

function sale_item_assignments(PDO $pdo,int $branch,array $line,string $documentDate,array $reserved=[],bool $quoteOnly=false): array {
    $p=$line['product'];$qty=$line['stock_qty'];$pid=$line['product_id'];
    // Manual Batch Tracking controls the UI/expiry policy, not internal receipt lots.
    {
        $args=[$branch,$pid];$condition='';
        if($line['batch_id']!==null){$condition=' AND id=?';$args[]=$line['batch_id'];}
        $openingPriority="CASE WHEN batch_no=CONCAT('OPEN-',product_id) THEN 0 ELSE 1 END";
        $order=$openingPriority.', '.((int)($p['track_expiry']??0)===1?'CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date,id':'id');
        $batches=sale_rows($pdo,'SELECT id,batch_no,stock_qty,purchase_rate,expiry_date FROM product_batches WHERE branch_id=? AND product_id=?'.$condition.' ORDER BY '.$order.($quoteOnly?'':' FOR UPDATE'),$args);
        $moves=[];$need=$qty;$snapshot=null;
        // Consume eligible legacy stock first; do not migrate or duplicate old balances.
        if((int)$p['track_batch']!==1 && $line['batch_id']===null){
            $row=sale_row($pdo,'SELECT COALESCE(SUM(qty_in-qty_out),0) qty FROM stock_transactions WHERE branch_id=? AND product_id=? AND batch_id IS NULL',[$branch,$pid]);
            $historical=sale_unbatched_stock_on_date($pdo,$branch,$pid,$documentDate);
            $available=round(max(0,min((float)($row['qty']??0),$historical)-(float)($reserved['p:'.$pid]??0)),3);
            if($available>0 && (empty($line['batch_price_group']) || abs(sale_batch_primary_price($pdo,$branch,$p,null,(int)$line['batch_sales_type'],$snapshot,!empty($line['server_batch_rate']))-(float)$line['rate'])<=.00001)){
                $take=round(min($available,$need),3);
                if($take>0){$moves[]=['batch_id'=>null,'amount'=>$take,'rate'=>(float)$p['purchase_price'],'batch_no'=>'Legacy stock','available_before'=>$available];$need=round($need-$take,3);}
            }
        }
        foreach($batches as $b){
            if($need<=0)break;
            if((int)($p['track_expiry']??0)===1 && ($b['expiry_date']===null||$b['expiry_date']<$documentDate))continue;
            $current=round((float)$b['stock_qty'],3);
            if($current<=0)continue;
            $historical=sale_batch_stock_on_date($pdo,$branch,$pid,(int)$b['id'],$documentDate,$current);
            $available=round(max(0,min($current,max(0.,$historical))-(float)($reserved[(int)$b['id']]??0)),3);
            if($available<=0)continue;
            if(!empty($line['batch_price_group']) && abs(sale_batch_primary_price($pdo,$branch,$p,(int)$b['id'],(int)$line['batch_sales_type'],$snapshot,!empty($line['server_batch_rate']))-(float)$line['rate'])>.00001)continue;
            $take=round(min($available,$need),3);if($take<=0)continue;
            $moves[]=['batch_id'=>(int)$b['id'],'amount'=>$take,'rate'=>(float)$b['purchase_rate'],'batch_no'=>(string)$b['batch_no'],'available_before'=>$available];$need=round($need-$take,3);
            if($need<=0)break;
        }
        if(!$quoteOnly && $need>0.00001) sale_fail((!empty($line['batch_price_group'])?'Insufficient stock at the saved selling rate for ':'Insufficient batch stock on the invoice date for ').$p['product_name'].' (required '.round($qty,3).', available '.round($qty-$need,3).', shortage '.round($need,3).' in stock units).',409);
        return $moves;
    }

}
/** Read-only billing options include internal purchase lots even when physical tracking is off. */
function sale_billing_batch_options(PDO $pdo,int $branch,array $product,string $date,int $type): array {
    $pid=(int)$product['id'];
    $rows=sale_rows($pdo,'SELECT id,batch_no,expiry_date,stock_qty FROM product_batches WHERE branch_id=? AND product_id=? AND stock_qty>0 ORDER BY id',[$branch,$pid]);
    $out=[];
    foreach($rows as $r){
        $bid=(int)$r['id'];
        $moves=sale_item_assignments($pdo,$branch,['product'=>$product,'product_id'=>$pid,'batch_id'=>$bid,'stock_qty'=>.001],$date,[],true);
        if(!$moves)continue;
        $r['stock_qty']=(float)$moves[0]['available_before'];
        $r['rate']=null;$r['price_status']='pending';
        if($type>0){
            $saved=false;
            try{$r['rate']=sale_batch_primary_price($pdo,$branch,$product,$bid,$type,$saved,true);$r['price_status']=$saved?'purchase':'legacy_master';}
            catch(DomainException $e){$r['price_status']='missing';}
        }
        $r['ref']=encryptReference('product_batch',$bid);unset($r['id']);$out[]=$r;
    }
    return $out;
}
/** First eligible receipt price before a quantity is entered. Use the exact
 * posting allocator's date, expiry and FIFO/FEFO policy in read-only mode.
 * A minimum stock-unit probe selects the first eligible lot, without reserving
 * or issuing any stock. Do not return the acquisition cost to the cashier. */
function sale_initial_purchase_quote(PDO $pdo,int $branch,array $p,string $date,int $type,?int $batch=null): ?array {
    $moves=sale_item_assignments($pdo,$branch,['product'=>$p,'product_id'=>(int)$p['id'],'batch_id'=>$batch,'stock_qty'=>.001],$date,[],true);
    if(!$moves)return null;
    $first=$moves[0];$saved=false;
    $bid=$first['batch_id']===null?null:(int)$first['batch_id'];
    try {$rate=sale_batch_primary_price($pdo,$branch,$p,$bid,$type,$saved,true);}
    catch(DomainException $e){
        // Return a stock-aware missing-price status rather than a misleading master quote.
        return ['rate'=>null,'source'=>'missing','message'=>$e->getMessage(),'batch_no'=>(string)$first['batch_no'],'available'=>(float)$first['available_before']];
    }
    return ['rate'=>$rate,'source'=>$saved?'purchase':'legacy_master','batch_no'=>(string)$first['batch_no'],'available'=>(float)$first['available_before']];
}
/** Valid two-digit GST state code. Legacy customer data may have unusable values. */
function sale_state_snapshot($value): ?string {
    $s=trim((string)($value??''));
    return preg_match('/^(0[1-9]|[12][0-9]|3[0-8])$/D',$s)?$s:null;
}
/** Guaranteed transaction-local audit event using the EXISTING audit_logs table.
 * audit_log() is best-effort; financial provenance must instead fail the transaction if not recorded.
 */
function sale_history_event(PDO $pdo,int $branch,int $user,int $invoice,int $action,array $data): void {
    $menu=menu_by_path('sales.php');
    $s=$pdo->prepare('INSERT INTO audit_logs(company_id,branch_id,user_id,menu_id,action_id,record_id,old_data,new_data,ip_address,created_at) VALUES ((SELECT company_id FROM branches WHERE id=?),?,?,?,?,?,NULL,?,?,NOW())');
    $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $s->execute([$branch,$branch,$user,isset($menu['id'])?(int)$menu['id']:null,$action,$invoice,$json,request_ip()]);
}
/** Store explicit tax choice without adding a field. Includes original states when usable. */
function sale_save_tax_choice(PDO $pdo,int $branch,int $user,int $invoice,array $calc,array $cust,array $branchRow,int $action): void {
    sale_history_event($pdo,$branch,$user,$invoice,$action,[
      'event'=>'sales_tax_snapshot','tax_mode'=>(int)$calc['tax_mode'],
      'gst_supply_type'=>(int)$calc['tax_mode']===1?(int)$calc['gst_supply_type']:null,
      'customer_state_code'=>sale_state_snapshot($cust['state_code']??null),
      'branch_state_code'=>sale_state_snapshot($branchRow['state_code']??null),
    ]);
}
/** Lookup the latest authoritative supply mode captured at save, not inferred from tax amounts. */
function sale_saved_tax_choice(PDO $pdo,int $branch,int $invoice): ?int {
    $rows=sale_rows($pdo,"SELECT new_data FROM audit_logs WHERE branch_id=? AND record_id=? AND new_data LIKE '%sales_tax_snapshot%' ORDER BY id DESC LIMIT 10",[$branch,$invoice]);
    foreach($rows as $row){
        $j=json_decode((string)$row['new_data'],true);
        if(is_array($j)&&($j['event']??'')==='sales_tax_snapshot'&&in_array($j['gst_supply_type']??null,[1,2],true))
            return (int)$j['gst_supply_type'];
    }
    return null;
}
/** Coupon provenance uses existing audit_logs, never a new invoice column. */
function sale_coupon_snapshot(PDO $pdo,int $branch,int $user,int $invoice,string $coupon,int $action): void {
    sale_history_event($pdo,$branch,$user,$invoice,$action,['event'=>'sales_coupon_snapshot','coupon_code'=>strtoupper(trim($coupon))]);
}
function sale_saved_coupon(PDO $pdo,int $branch,int $invoice): string {
    $rows=sale_rows($pdo,"SELECT new_data FROM audit_logs WHERE branch_id=? AND record_id=? AND new_data LIKE '%sales_coupon_snapshot%' ORDER BY id DESC LIMIT 10",[$branch,$invoice]);
    foreach($rows as $row){$v=json_decode((string)$row['new_data'],true);
        if(is_array($v) && ($v['event']??'')==='sales_coupon_snapshot')return (string)($v['coupon_code']??'');}
    return '';
}
/** A homogeneous, reconciled receipt pool has a verifiable acquisition cost.
 * Old unbatched receipts can be costed only when the journal proves their source.
 * Never assume FIFO within an old pooled balance with different purchase costs.
 * No latest-purchase / Product Master cost fallback is permitted. */
function sale_issue_unit_cost(PDO $pdo,int $branch,int $product,?int $batch,?string $date=null,float $requiredQty=0.): ?float {
    $date=$date??date('Y-m-d');
    $p=sale_row($pdo,'SELECT primary_unit_id,secondary_unit_id,secondary_conversion,opening_stock_small_qty FROM products WHERE branch_id=? AND id=?',[$branch,$product]);
    if(!$p)return null;
    if($batch===null && abs((float)$p['opening_stock_small_qty'])>.0005)return null;
    $primary=(int)$p['primary_unit_id'];$secondary=(int)($p['secondary_unit_id']??0);
    $conversion=$secondary>0?(float)$p['secondary_conversion']:1.;
    if($conversion<=0)return null;
    $receiptSql="SELECT pu.id AS purchase_id,pi.primary_unit_id,pi.secondary_unit_id,pi.secondary_conversion,
       pi.primary_qty,pi.secondary_qty,pi.free_primary_qty,pi.free_secondary_qty,pi.taxable_amount
       FROM purchase_items pi JOIN purchases pu ON pu.id=pi.purchase_id AND pu.status=1
       WHERE pu.branch_id=? AND pi.product_id=? AND pu.purchase_date<=?";
    $args=[$branch,$product,$date];
    if($batch===null){$receiptSql.=" AND (pi.batch_no IS NULL OR TRIM(pi.batch_no)='')";}
    else{$receiptSql.=" AND EXISTS (SELECT 1 FROM product_batches pb WHERE pb.branch_id=pu.branch_id AND pb.product_id=pi.product_id AND pb.id=? AND pi.batch_no=pb.batch_no COLLATE utf8mb4_unicode_ci AND pi.expiry_date <=> pb.expiry_date)";$args[]=$batch;}
    $receipts=sale_rows($pdo,$receiptSql,$args);
    $adjustmentOrigin=null;
    if($batch!==null){
        $lot=sale_row($pdo,'SELECT batch_no FROM product_batches WHERE branch_id=? AND product_id=? AND id=?',[$branch,$product,$batch]);
        if($lot && strpos((string)$lot['batch_no'],'ADJ-')===0){
            // New adjustment lots never masquerade as supplier receipts. Only
            // the posted adjustment and its immutable stock movement verify cost.
            if($receipts)return null;
            $origins=sale_rows($pdo,"SELECT i.id,i.primary_unit_id,i.secondary_unit_id,i.conversion,i.qty_change,i.cost_per_stock_unit,i.movement_id FROM stock_adjustment_items i JOIN stock_adjustments h ON h.id=i.adjustment_id AND h.branch_id=i.branch_id WHERE i.branch_id=? AND i.product_id=? AND i.batch_id=? AND i.qty_change>0 AND h.status=1 AND h.adjustment_date<=?",[$branch,$product,$batch,$date]);
            if(count($origins)!==1)return null;
            $adjustmentOrigin=$origins[0];$o=$adjustmentOrigin;
            if((int)$o['primary_unit_id']!==$primary||(int)($o['secondary_unit_id']??0)!==$secondary||abs((float)$o['conversion']-$conversion)>.000001||$o['cost_per_stock_unit']===null||(float)$o['cost_per_stock_unit']<=0)return null;
        }
    }
    if(!$receipts&&!$adjustmentOrigin)return null;
    $expected=[];$totalNet=0.;$totalUnits=0.;$unit=null;
    if($adjustmentOrigin){$unit=(float)$adjustmentOrigin['cost_per_stock_unit'];$totalUnits=(float)$adjustmentOrigin['qty_change'];$totalNet=$unit*$totalUnits;}
    foreach($receipts as $r){
        $conv=(int)($r['secondary_unit_id']??0)>0?(float)$r['secondary_conversion']:1.;
        if((int)$r['primary_unit_id']!==$primary||(int)($r['secondary_unit_id']??0)!==$secondary||abs($conv-$conversion)>.000001)return null;
        $qty=((float)$r['primary_qty']+(float)$r['free_primary_qty'])*$conv+(float)$r['secondary_qty']+(float)$r['free_secondary_qty'];
        $net=(float)$r['taxable_amount'];
        if($qty<=0||$r['taxable_amount']===null||$net<0)return null;
        $u=$net/$qty;
        if($unit!==null&&abs($unit-$u)>0.00000001)return null;
        $unit=$u;$id=(int)$r['purchase_id'];$expected[$id]=($expected[$id]??0.)+$qty;
        $totalNet+=$net;$totalUnits+=$qty;
    }
    // Check all receipts are backed by matching journal quantities. Unexplained
    // inbound stock, opening adjustments or an ambiguous receipt edit withhold cost.
    $sql="SELECT id,transaction_type,reference_type,reference_id,qty_in,qty_out FROM stock_transactions WHERE branch_id=? AND product_id=? AND transaction_date<=? AND ".($batch===null?'batch_id IS NULL':'batch_id=?')." ORDER BY transaction_date,id";
    $args=[$branch,$product,$date];if($batch!==null)$args[]=$batch;
    $journal=sale_rows($pdo,$sql,$args);$received=[];$issues=[];$balance=0.;$originSeen=false;
    foreach($journal as $m){
        $in=(float)$m['qty_in'];$out=(float)$m['qty_out'];$ref=(int)$m['reference_id'];$kind=(string)$m['reference_type'];$type=(int)$m['transaction_type'];
        if($in<0||$out<0||($in>0&&$out>0))return null;
        if($kind==='purchase'&&$type===1&&$in>0&&$out==0){$received[$ref]=($received[$ref]??0.)+$in;}
        elseif($kind==='purchase_edit_reverse'&&$type===5&&$out>0&&$in==0){$received[$ref]=($received[$ref]??0.)-$out;}
        elseif($kind==='sales_invoice_item'&&$type===2&&$out>0&&$in==0){$issues[(int)$m['id']]=$out;}
        elseif($kind==='sales_issue_reversal'&&$type===5&&$in>0&&$out==0&&isset($issues[$ref])&&abs($issues[$ref]-$in)<.0005){unset($issues[$ref]);}
        elseif($kind==='purchase_return_item'&&$type===3&&$out>0&&$in==0){/* Removal does not change homogeneous acquisition cost. */}
        elseif($type===5&&in_array($kind,['stock_adjustment_item','stock_adjustment_reversal'],true)){
            $adjust=sale_row($pdo,'SELECT qty_change,movement_id,reversal_id FROM stock_adjustment_items WHERE id=? AND branch_id=? AND product_id=? AND batch_id <=> ?',[$ref,$branch,$product,$batch]);
            if(!$adjust)return null;
            $delta=(float)$adjust['qty_change'];
            if($kind==='stock_adjustment_item'){
                if((int)$adjust['movement_id']!==(int)$m['id']||abs(($in-$out)-$delta)>.0005)return null;
                if($delta>0){if(!$adjustmentOrigin||$originSeen||$ref!==(int)$adjustmentOrigin['id']||(int)$m['id']!==(int)$adjustmentOrigin['movement_id'])return null;$originSeen=true;}
            }else{
                if($delta>=0||(int)$adjust['reversal_id']!==(int)$m['id']||abs(($in-$out)+$delta)>.0005)return null;
            }
        }
        else{return null;}
        $balance+=$in-$out;
        // Purchase edits may temporarily reverse stock before rebooking. Their
        // final receipt totals must match the current purchase items below.
    }
    if(($adjustmentOrigin&&!$originSeen)||$balance<-.0005||$balance+.0005<$requiredQty)return null;
    foreach($received as $id=>$qty){if(abs($qty-($expected[$id]??0.))>.0005)return null;}
    foreach($expected as $id=>$qty){if(abs($qty-($received[$id]??0.))>.0005)return null;}
    return $totalUnits>0?$totalNet/$totalUnits:null;
}
/** An active historical sale issue is one without a matching explicit compensation. */
function sale_active_issue_sql(string $alias='st'): string {
    if(!in_array($alias,['st','m'],true))sale_fail('Invalid issue alias.',500);
    return "NOT EXISTS(SELECT 1 FROM stock_transactions fix
      WHERE fix.branch_id={$alias}.branch_id AND fix.reference_type='sales_issue_reversal'
        AND fix.transaction_type=5 AND fix.reference_id={$alias}.id)";
}
function sale_stock_out(PDO $pdo,int $branch,int $user,int $invoiceId,int $itemId,array $l,string $date): void {
    $moves=sale_item_assignments($pdo,$branch,$l,$date);
    if(isset($l['allocated_moves'])){
        $signature=static fn(array $rows)=>array_map(static fn($m)=>[(int)($m['batch_id']??0),round((float)$m['amount'],3)],$rows);
        if($signature($moves)!==$signature($l['allocated_moves']))sale_fail('Batch stock or rates changed. Review the Sales pricing preview.',409);
    }
    foreach($moves as $m){
        $verifiedUnitCost=sale_issue_unit_cost($pdo,$branch,(int)$l['product_id'],$m['batch_id'],$date,(float)$m['amount']);
        if($m['batch_id']!==null){$s=$pdo->prepare('UPDATE product_batches SET stock_qty=stock_qty-?,updated_by=? WHERE id=? AND branch_id=? AND stock_qty>=?');$s->execute([$m['amount'],$user,$m['batch_id'],$branch,$m['amount']]);if($s->rowCount()!==1)sale_fail('Batch stock changed during posting.',409);}
        $s=$pdo->prepare("INSERT INTO stock_transactions(branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at) VALUES (?,?,?,2,'sales_invoice_item',?,?,0,?,?,?,NOW())");
        $s->execute([$branch,$l['product_id'],$m['batch_id'],$itemId,$date,$m['amount'],$m['rate'],$user]);
        $movementId=(int)$pdo->lastInsertId();
        if ($m['batch_id']===null) {
            // Opening first, then purchased/returned inventory. Record exact opening
            // attribution so invoices, edits and returns cannot silently reclassify it.
            $openingNow=max(0,sale_opening_stock($pdo,$branch,(int)$l['product_id']));
            $openingDated=max(0,sale_opening_stock($pdo,$branch,(int)$l['product_id'],$date));
            $openingTake=round(min((float)$m['amount'],$openingNow,$openingDated),3);
            sale_opening_source($pdo,$branch,(int)$l['product_id'],$movementId,-$openingTake);
        }
        // Existing audit_logs keeps the locked posting-time cost. Never overload stock_transactions.rate.
        sale_diagnostic_stage('Capture purchased batch cost for posted Sales item');
        sale_history_event($pdo,$branch,$user,$invoiceId,ACTION_POST,[
           'event'=>'sales_stock_cost_snapshot','stock_transaction_id'=>$movementId,
           'sales_invoice_item_id'=>$itemId,'product_id'=>(int)$l['product_id'],
           'batch_id'=>$m['batch_id'],'cost_per_base_unit'=>$verifiedUnitCost,
        ]);
    }
}
/** Customer ledger source credit available after allocations. Caller must own customer row lock. */

/** Read-only invoice credit breakdown, local to Sales API. */
/**
 * Read-only posted-invoice return-credit attribution. No new tables or columns.
 * Only active source_type=2 (Sales Return item), target_type=2 (invoice)
 * allocations can be called "previous return credit" on a printed bill.
 * Never re-run FIFO to guess what was used: return the saved allocations.
 */
function sale_return_credit_breakdown(PDO $pdo,int $branch,int $customer,int $invoiceId): array {
    $stmt=$pdo->prepare("SELECT a.id AS allocation_id, a.amount AS applied_amount,
        sr.return_no, sr.return_date, sr.sales_invoice_id AS source_invoice_id, oi.document_no AS original_invoice,
        sri.primary_qty, sri.secondary_qty, sri.input_primary_qty, sri.input_secondary_qty, sri.quantity_mode, sri.return_amount,
        sii.product_name, COALESCE(pu.unit_symbol,'') AS primary_unit,
        COALESCE(su.unit_symbol,'') AS secondary_unit
      FROM customer_transaction_allocations a
      JOIN sales_return_items sri ON sri.id=a.source_id AND sri.settlement_type=1
      JOIN sales_returns sr ON sr.id=sri.sales_return_id AND sr.branch_id=a.branch_id AND sr.status=1
      JOIN sales_invoices oi ON oi.id=sr.sales_invoice_id AND oi.branch_id=sr.branch_id AND oi.customer_id=a.customer_id
      JOIN sales_invoice_items sii ON sii.id=sri.sales_invoice_item_id AND sii.sales_invoice_id=oi.id
      LEFT JOIN units pu ON pu.id=sii.primary_unit_id
      LEFT JOIN units su ON su.id=sii.secondary_unit_id
     WHERE a.branch_id=? AND a.customer_id=? AND a.source_type=2
       AND a.target_type=2 AND a.target_id=? AND a.status=1
     ORDER BY sr.return_date,sr.id,sri.id,a.id");
    $stmt->execute([$branch,$customer,$invoiceId]);
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    $items=[];$returnTotal=0.0;$sameInvoiceReturn=0.0;$priorInvoiceReturn=0.0;
    foreach($rows as $row){
        $applied=round((float)$row['applied_amount'],2);
        if($applied<=0)continue;
        $qty=[];
        $p=round((float)($row['input_primary_qty']??$row['primary_qty']),3);
        $q=round((float)($row['input_secondary_qty']??$row['secondary_qty']),3);
        $fmtQty=static fn(float $val): string => rtrim(rtrim(number_format($val,3,'.',''),'0'),'.');
        if((int)$row['quantity_mode']===0 && $p>0 && $q>0){
            $qty[]=$fmtQty($p).' P × '.$fmtQty($q).' S';
        }else{
            if($p>0)$qty[]=$fmtQty($p).' '.(string)($row['primary_unit']?:'P');
            if($q>0)$qty[]=$fmtQty($q).' '.(string)($row['secondary_unit']?:'S');
        }
        $items[]=['original_invoice'=>(string)$row['original_invoice'],
          'return_no'=>(string)$row['return_no'],'return_date'=>(string)$row['return_date'],
          'product_name'=>(string)$row['product_name'],
          'returned_qty'=>implode(' + ',$qty), // FULL returned qty, not claimed as qty credited
          'return_amount'=>round((float)$row['return_amount'],2),
          'credit_used'=>$applied,
          'is_original_invoice_return'=>(int)$row['source_invoice_id']===$invoiceId];
        $returnTotal=round($returnTotal+$applied,2);
        if((int)$row['source_invoice_id']===$invoiceId)$sameInvoiceReturn=round($sameInvoiceReturn+$applied,2);
        else $priorInvoiceReturn=round($priorInvoiceReturn+$applied,2);
    }
    // Active invoice settlement amounts include receipt/advance/other sources.
    // Do not mistake them for Sales Return credits or subtract twice.
    $stmt=$pdo->prepare("SELECT source_type,COALESCE(SUM(amount),0) AS amount
      FROM customer_transaction_allocations
      WHERE branch_id=? AND customer_id=? AND target_type=2 AND target_id=? AND status=1
      GROUP BY source_type");
    $stmt->execute([$branch,$customer,$invoiceId]);
    $allocated=0.0;$receipts=0.0;$otherCredit=0.0;$returnAllocated=0.0;
    foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){
        $amount=round((float)$row['amount'],2);$type=(int)$row['source_type'];
        $allocated=round($allocated+$amount,2);
        if($type===1)$receipts=round($receipts+$amount,2);
        elseif($type===2)$returnAllocated=round($returnAllocated+$amount,2);
        else $otherCredit=round($otherCredit+$amount,2);
    }
    // If an orphan or legacy allocation is untraceable, fail rather than print
    // a misleading product-level breakdown as if the full amount were explained.
    if(abs($returnAllocated-$returnTotal)>0.009){
        throw new RuntimeException('Sales Return credit allocation cannot be traced to active return items; reconcile the invoice before printing.');
    }
    return ['items'=>$items,'return_credit_used'=>$returnTotal,
        'same_invoice_return_adjustment'=>$sameInvoiceReturn,
        'previous_invoice_return_credit_used'=>$priorInvoiceReturn,
        'receipt_used'=>$receipts,
        'other_credit_used'=>$otherCredit,'total_settled'=>$allocated];
}

function sale_credit_sources(PDO $pdo,int $branch,int $customer,array $cust): array {
    $sources=[];
    if((int)$cust['opening_balance_type']===2 && (float)$cust['opening_balance']>0)$sources[]=['type'=>3,'id'=>$customer,'amount'=>(float)$cust['opening_balance'],'date'=>'1900-01-01'];
    foreach(sale_rows($pdo,"SELECT sri.id,sri.return_amount AS amount,sr.return_date AS issued FROM sales_return_items sri JOIN sales_returns sr ON sr.id=sri.sales_return_id JOIN sales_invoices si ON si.id=sr.sales_invoice_id WHERE sr.branch_id=? AND si.customer_id=? AND sr.status=1 AND sri.settlement_type=1 ORDER BY sr.return_date,sri.id",[$branch,$customer]) as $r)$sources[]=['type'=>2,'id'=>(int)$r['id'],'amount'=>(float)$r['amount'],'date'=>$r['issued']];
    foreach(sale_rows($pdo,'SELECT id,amount,transaction_date,transaction_type FROM customer_transactions WHERE branch_id=? AND customer_id=? AND status=1 AND transaction_type IN (1,3) ORDER BY transaction_date,id',[$branch,$customer]) as $r)$sources[]=['type'=>(int)$r['transaction_type']===3?4:1,'id'=>(int)$r['id'],'amount'=>(float)$r['amount'],'date'=>$r['transaction_date']];
    // Receipt credits are ONLY unallocated excess; use all receipt allocations against invoice/opening to determine remainder.
    foreach($sources as &$s){
        $q=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) used FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND source_type=? AND source_id=? AND status=1',[$branch,$customer,$s['type'],$s['id']]);
        $s['available']=sale_money(max(0,$s['amount']-(float)$q['used']));
    }unset($s);
    $sources=array_values(array_filter($sources,static function($x){return $x['available']>0.00001;}));
    usort($sources,static function($a,$b){return [$a['date'],$a['type'],$a['id']]<=>[$b['date'],$b['type'],$b['id']];});
    return $sources;
}
function sale_alloc(PDO $pdo,int $branch,int $customer,int $sourceType,int $sourceId,int $targetType,?int $targetId,float $amount): void {
    if($amount<=0)return;
    $s=$pdo->prepare('INSERT INTO customer_transaction_allocations(branch_id,customer_id,source_type,source_id,target_type,target_id,amount,status,created_at) VALUES (?,?,?,?,?,?,?,1,NOW())');
    $s->execute([$branch,$customer,$sourceType,$sourceId,$targetType,$targetId,sale_money($amount)]);
}
/** Refund FIFO uses ONLY valid, still-available Sales Return item credit sources.
 * Customer row must be locked before calling this helper inside a write transaction.
 * Sorting uses posted return date then return-item id, matching invoice credit use.
 */
function sale_refund_fifo_sources(PDO $pdo,int $branch,int $customer,array $cust,string $refundDate): array {
    return array_values(array_filter(sale_credit_sources($pdo,$branch,$customer,$cust),
        static fn(array $source): bool => $source['type']===2 && $source['date']<=$refundDate));
}
/** Block unreconciled OLD return credit from going to a different invoice.
 * All new returns are automatically adjusted before they become credit sources.
 * Do not rewrite historical bank transactions or already-used allocations.
 */
function sale_validate_return_credit_source(PDO $pdo,int $branch,int $customer,array $source): void {
    if((int)$source['type']!==2)return;
    $original=sale_row($pdo,'SELECT sr.sales_invoice_id AS invoice_id FROM sales_return_items sri JOIN sales_returns sr ON sr.id=sri.sales_return_id JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id WHERE sri.id=? AND sr.branch_id=? AND si.customer_id=? AND sr.status=1',[(int)$source['id'],$branch,$customer]);
    if(!$original)sale_fail('Sales Return credit source is unavailable. Reconcile the return before using its credit.',409);
    $meta=sale_row($pdo,'SELECT sr.return_date FROM sales_return_items sri JOIN sales_returns sr ON sr.id=sri.sales_return_id WHERE sri.id=?',[(int)$source['id']]);
    $targets=sale_return_due_targets($pdo,$branch,$customer,(int)$original['invoice_id'],(string)$meta['return_date']);
    if($targets)
        sale_fail('This Sales Return has available credit while older customer dues remain. Reconcile the older invoices/opening balance before using or refunding it.',409);
}
function sale_apply_credit(PDO $pdo,int $branch,int $customer,array $cust,int $invoiceId,float $amount): float {
    $need=sale_money($amount);if($need<=0)return 0.;
    foreach(sale_credit_sources($pdo,$branch,$customer,$cust) as $src){
        sale_validate_return_credit_source($pdo,$branch,$customer,$src);
        $use=sale_money(min($need,$src['available']));sale_alloc($pdo,$branch,$customer,$src['type'],$src['id'],2,$invoiceId,$use);$need=sale_money($need-$use);
        if($need<=0)break;
    }
    if($need>0) sale_fail('Customer credit has changed or is insufficient.',409);
    return $amount;
}
function sale_receipt(PDO $pdo,int $branch,int $user,int $customer,string $date,array $payments,int $paymentFor,?int $invoice=null): array {
    if(!$payments)return ['receipt_id'=>null,'paid'=>0.];
    if(count($payments)>20)sale_fail('Maximum 20 payment modes per receipt.');
    $prepared=[];$sum=0.;
    foreach($payments as $p){
        if(!is_array($p))sale_fail('Invalid payment detail.');
        $mode=(int)($p['mode']??$p['payment_mode']??0);if($mode<1||$mode>4)sale_fail('Invalid payment mode.');
        $aid=sale_id($p['account_ref']??null,'account');$account=sale_row($pdo,'SELECT id,account_type,status FROM accounts WHERE id=? AND branch_id=?',[$aid,$branch]);
        if(!$account || (int)$account['status']!==1 || (int)$account['account_type']!==($mode===1?1:2))sale_fail('Payment account is invalid for this mode.');
        $amount=sale_num($p['amount']??0,'payment amount',false,2);$ref=trim((string)($p['reference']??$p['reference_no']??''));
        if(strlen($ref)>100)sale_fail('Payment reference too long.');
        if($mode!==1&&$ref==='')sale_fail('Reference number is required for UPI, Bank and Cheque.');
        $cheque=$mode===4?sale_date($p['cheque_date']??'','cheque date'):null;
        $prepared[]=[$mode,$aid,$amount,$ref,$cheque];$sum+=$amount;
    }
    $sum=sale_money($sum);$number=sale_new_transaction_no($pdo,$branch,'RCT-'.date('ym').'-');
    $s=$pdo->prepare('INSERT INTO customer_transactions(branch_id,customer_id,transaction_no,transaction_date,transaction_type,payment_for,amount,status,created_by,created_at) VALUES (?,?,?,?,1,?,?,1,?,NOW())');
    $s->execute([$branch,$customer,$number,$date,$paymentFor,$sum,$user]);$id=(int)$pdo->lastInsertId();
    foreach($prepared as $r){
        $s=$pdo->prepare('INSERT INTO customer_transaction_details(transaction_id,payment_mode,account_id,amount,reference_no,cheque_date) VALUES (?,?,?,?,?,?)');
        $s->execute(array_merge([$id],$r));$detail=(int)$pdo->lastInsertId();
        $s=$pdo->prepare("INSERT INTO account_transactions(branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at) VALUES (?,?,1,'customer_transaction_detail',?,?,?, ?,NOW())");
        $s->execute([$branch,$r[1],$detail,$date,$r[2],$user]);
    }
    return ['receipt_id'=>$id,'paid'=>$sum,'receipt_no'=>$number];
}
/**
 * Amount of a return must clear old receivables BEFORE a cash refund or advance.
 * Priority: original invoice -> debit opening -> earlier posted invoices FIFO.
 * Other dues are calculated from active allocations, never from a cached balance.
 */
function sale_return_split(float $returnTotal,float $originalDue,float $cashRefund=0.0,float $otherDue=0.0): array {
    $total=sale_money(max(0.0,$returnTotal));
    $due=sale_money(max(0.0,$originalDue));
    $other=sale_money(max(0.0,$otherDue));
    $refund=sale_money(max(0.0,$cashRefund));
    $original=sale_money(min($total,$due));
    $older=sale_money(min($total-$original,$other));
    $refundable=sale_money($total-$original-$older);
    if($refund>$refundable+0.001)
        sale_fail('Sales Return must first clear the original invoice and older outstanding balances. Maximum refund is '.number_format($refundable,2,'.','').'.',409);
    return ['adjustment'=>$original,'older_adjustment'=>$older,'total_adjustment'=>sale_money($original+$older),
        'refundable'=>$refundable,'refund'=>$refund,'customer_credit'=>sale_money($refundable-$refund),
        'original_due_after'=>sale_money($due-$original)];
}
/** Use inside an active transaction with branch + customer rows locked. */
function sale_return_due_targets(PDO $pdo,int $branch,int $customer,int $original,string $returnDate): array {
    $targets=[];
    $originalDue=sale_invoice_outstanding($pdo,$branch,$customer,$original);
    if($originalDue>0.005)$targets[]=['type'=>2,'id'=>$original,'due'=>$originalDue,'is_original'=>true];
    $c=sale_customer($pdo,$branch,$customer);
    if((int)$c['opening_balance_type']===1 && (float)$c['opening_balance']>0.005){
        $used=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) amt FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=1 AND status=1',[$branch,$customer]);
        $due=sale_money(max(0,(float)$c['opening_balance']-(float)$used['amt']));
        if($due>0.005)$targets[]=['type'=>1,'id'=>null,'due'=>$due];
    }
    $rows=sale_rows($pdo,'SELECT id FROM sales_invoices WHERE branch_id=? AND customer_id=? AND id<>? AND status=2 AND document_type IN (4,5) AND document_date<=? ORDER BY document_date,id',[$branch,$customer,$original,$returnDate]);
    foreach($rows as $r){
        $due=sale_invoice_outstanding($pdo,$branch,$customer,(int)$r['id']);
        if($due>0.005)$targets[]=['type'=>2,'id'=>(int)$r['id'],'due'=>$due];
    }
    return $targets;
}
function sale_return_allocate_old_dues(PDO $pdo,int $branch,int $customer,array $items,array $targets): array {
    $remaining=[];
    foreach($items as $source)$remaining[(int)$source['id']]=sale_money((float)$source['amount']);
    $totals=['original'=>0.0,'older'=>0.0];
    foreach($targets as $index=>$target){
        $due=sale_money((float)$target['due']);
        foreach($remaining as $itemId=>&$available){
            if($due<=0.005)break;
            $take=sale_money(min($due,$available));
            if($take<=0.005)continue;
            sale_alloc($pdo,$branch,$customer,2,$itemId,(int)$target['type'],$target['id'],$take);
            $available=sale_money($available-$take);$due=sale_money($due-$take);
            $key=!empty($target['is_original'])?'original':'older';
            $totals[$key]=sale_money($totals[$key]+$take);
        }unset($available);
    }
    return $totals;
}
function sale_return_other_adjusted(PDO $pdo,int $branch,int $returnId,int $original): float {
    $r=sale_row($pdo,'SELECT COALESCE(SUM(a.amount),0) amount FROM customer_transaction_allocations a JOIN sales_return_items sri ON sri.id=a.source_id WHERE sri.sales_return_id=? AND a.branch_id=? AND a.source_type=2 AND a.status=1 AND (a.target_type=1 OR (a.target_type=2 AND a.target_id<>?))',[$returnId,$branch,$original]);
    return sale_money((float)($r['amount']??0));
}
function sale_invoice_outstanding(PDO $pdo,int $branch,int $customer,int $invoice): float {
    $r=sale_row($pdo,'SELECT id,grand_total FROM sales_invoices WHERE id=? AND branch_id=? AND customer_id=? AND status=2 AND document_type IN (4,5)',[$invoice,$branch,$customer]);
    if(!$r)sale_fail('Posted invoice is not available for this customer.');
    $used=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) amt FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=2 AND target_id=? AND status=1',[$branch,$customer,$invoice]);
    return sale_money(max(0,(float)$r['grand_total']-(float)$used['amt']));
}
/**
 * Determine expired invoice balances from the same ACTIVE allocations used by
 * Sales/Customer Payments. This is deliberately customer + branch scoped.
 * A due date is overdue on the NEXT day (due_date < today), not on its due date.
 * New invoices save their due_date snapshot; older invoices without due_date
 * use the customer's current credit_days as a backward-compatible fallback.
 * 0 credit days means payment was due on the invoice date.
 */
function sale_customer_overdue_status(PDO $pdo, int $branch, int $customerId, array $customer): array {
    $days=max(0, (int)($customer['credit_days']??0));
    $today=date('Y-m-d');
    $rows=sale_rows($pdo, 'SELECT si.id,si.document_no,
            COALESCE(si.due_date, DATE_ADD(si.document_date, INTERVAL ? DAY)) AS effective_due_date,
            GREATEST(0, si.grand_total-COALESCE(ap.total_applied,0)) AS remaining
        FROM sales_invoices si
        LEFT JOIN (
            SELECT a.target_id,SUM(a.amount) AS total_applied
            FROM customer_transaction_allocations a
            WHERE a.branch_id=? AND a.customer_id=?
              AND a.target_type=2 AND a.status=1
            GROUP BY a.target_id
        ) ap ON ap.target_id=si.id
        WHERE si.branch_id=? AND si.customer_id=?
          AND si.status=2 AND si.document_type IN (4,5)
          AND COALESCE(si.due_date, DATE_ADD(si.document_date, INTERVAL ? DAY)) < ?
        ORDER BY effective_due_date,si.id',
        [$days,$branch,$customerId,$branch,$customerId,$days,$today]);
    $total=0.0;$count=0;$oldest=null;$firstInvoice=null;
    foreach($rows as $row){
        $remaining=sale_money((float)$row['remaining']);
        if($remaining<=0.005)continue;
        $total=sale_money($total+$remaining);
        ++$count;
        if($oldest===null){
            $oldest=(string)$row['effective_due_date'];
            $firstInvoice=(string)$row['document_no'];
        }
    }
    return [
        'blocked'=>$count>0,'overdue_amount'=>$total,'overdue_invoice_count'=>$count,
        'oldest_due_date'=>$oldest,'oldest_invoice_no'=>$firstInvoice,
        'credit_days'=>$days,'checked_date'=>$today
    ];
}
/**
 * Real-time customer credit usage. This is the combined exposure of:
 *   - Unsettled opening receivable
 *   - Posted Final Invoices / Line Sales after ACTIVE allocations
 *   - Issued, not-yet-converted Sales Bills (committed orders)
 * A pending Sales Bill is a credit reservation, not an accounting receivable.
 * Counting it prevents issuing unlimited orders while waiting for dispatch.
 * When a Sales Bill converts to a Final Invoice it leaves the pending sum and
 * enters posted receivables: it is never counted twice.
 * A zero Customer Master credit_limit means no numeric cap was configured,
 * preserving the ERP's existing data/defaults. credit_days is still enforced.
 */
function sale_credit_restriction_enabled(array $customer): bool {
    // Only an explicit stored 0 disables checks. Missing values remain restricted.
    return !in_array($customer['credit_restriction'] ?? 1, [0, '0'], true);
}
function sale_customer_credit_status(PDO $pdo,int $branch,int $customerId,array $customer): array {
    $overdue=sale_customer_overdue_status($pdo,$branch,$customerId,$customer);
    $opening=0.0;
    if((int)($customer['opening_balance_type']??0)===1){
        $alloc=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) paid FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=1 AND status=1',[$branch,$customerId]);
        $opening=sale_money(max(0,(float)$customer['opening_balance']-(float)($alloc['paid']??0)));
    }
    $posted=sale_row($pdo,'SELECT COALESCE(SUM(GREATEST(0,si.grand_total-COALESCE(a.paid,0))),0) amount
      FROM sales_invoices si LEFT JOIN (
        SELECT target_id,SUM(amount) paid FROM customer_transaction_allocations
        WHERE branch_id=? AND customer_id=? AND target_type=2 AND status=1 GROUP BY target_id
      ) a ON a.target_id=si.id
      WHERE si.branch_id=? AND si.customer_id=? AND si.status=2 AND si.document_type IN (4,5)',
      [$branch,$customerId,$branch,$customerId]);
    $bills=sale_row($pdo,'SELECT COALESCE(SUM(grand_total),0) amount,COUNT(*) bill_count
      FROM sales_invoices WHERE branch_id=? AND customer_id=? AND document_type=3
        AND status=1 AND source_invoice_id IS NULL',[$branch,$customerId]);
    $postedAmount=sale_money((float)($posted['amount']??0));
    $pendingAmount=sale_money((float)($bills['amount']??0));
    $used=sale_money($opening+$postedAmount+$pendingAmount);
    $limit=sale_money(max(0,(float)($customer['credit_limit']??0)));
    $restricted=sale_credit_restriction_enabled($customer);
    $limitApplies=$restricted && $limit>0;
    return array_merge($overdue,[
       'credit_restriction'=>$restricted?1:0,
       'blocked'=>$restricted && $overdue['blocked'],
       'credit_limit'=>$limit,'credit_limit_applies'=>$limitApplies,
       'opening_receivable'=>$opening,'posted_outstanding'=>$postedAmount,
       'pending_sales_bill_amount'=>$pendingAmount,
       'pending_sales_bill_count'=>(int)($bills['bill_count']??0),
       'credit_used'=>$used,'credit_available'=>$limitApplies?sale_money(max(0,$limit-$used)):null,
       'credit_limit_reached'=>$limitApplies && $used>=$limit-.005,
       'credit_limit_exceeded'=>$limitApplies && $used>$limit+.005,
    ]);
}
/** Validate AFTER all invoice/payment/allocation changes, BEFORE commit.
 * The customer row is locked by each calling transaction. Existing legacy
 * over-limit exposure can be corrected or converted, but not increased.
 */
function sale_require_credit_limit_not_increased(PDO $pdo,int $branch,int $customerId,array $customer,array $before): void {
    if(!sale_credit_restriction_enabled($customer))return;
    $limit=sale_money(max(0,(float)($customer['credit_limit']??0)));
    if($limit<=0)return;
    $after=sale_customer_credit_status($pdo,$branch,$customerId,$customer);
    $previous=sale_money((float)($before['credit_used']??0));
    $new=sale_money((float)$after['credit_used']);
    if($new>$limit+.005 && $new>$previous+.005){
        sale_fail('Customer credit limit exceeded. Limit ₹'.number_format($limit,2,'.',',').
            ', outstanding plus pending orders ₹'.number_format($new,2,'.',',').
            ', permitted balance before this transaction ₹'.number_format(max(0,$limit-$previous),2,'.',',').
            '. Collect and allocate a customer payment or reduce this Sales Bill before proceeding.',409);
    }
}

/** Must run while holding the locked customer row, in the Sales transaction. */
function sale_require_no_overdue_customer_invoice(PDO $pdo,int $branch,int $customerId,array $customer): void {
    if(!sale_credit_restriction_enabled($customer))return;
    $check=sale_customer_overdue_status($pdo,$branch,$customerId,$customer);
    if(!$check['blocked'])return;
    sale_fail(
        'Billing blocked: customer has '.(int)$check['overdue_invoice_count'].' overdue unpaid invoice(s), ₹'.
        number_format((float)$check['overdue_amount'],2,'.',',').
        ' outstanding (oldest due '.(string)$check['oldest_due_date'].'). '.
        'Receive and allocate payment to all overdue invoices before creating another bill.',409);
}

function sale_settle_fifo(PDO $pdo,int $branch,int $customer,int $sourceType,int $sourceId,float $amount,int $paymentFor,?int $specific=null): float {
    $remaining=sale_money($amount);
    if($paymentFor===4)return $remaining;
    if($paymentFor===1||$paymentFor===2){
        $c=sale_customer($pdo,$branch,$customer);
        if((int)$c['opening_balance_type']===1 && (float)$c['opening_balance']>0){
            $s=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) paid FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=1 AND status=1',[$branch,$customer]);
            $due=sale_money(max(0,(float)$c['opening_balance']-(float)$s['paid']));$use=sale_money(min($due,$remaining));
            sale_alloc($pdo,$branch,$customer,$sourceType,$sourceId,1,null,$use);$remaining=sale_money($remaining-$use);
        }
    }
    if($paymentFor===3 && $specific===null) sale_fail('Select the invoice for individual payment.');
    if($paymentFor!==1 && $remaining>0 && $paymentFor!==4){
        $invoices=$specific!==null?sale_rows($pdo,'SELECT id FROM sales_invoices WHERE id=? AND branch_id=? AND customer_id=? AND status=2',[$specific,$branch,$customer]):sale_rows($pdo,'SELECT id FROM sales_invoices WHERE branch_id=? AND customer_id=? AND status=2 AND document_type IN(4,5) ORDER BY document_date,id',[$branch,$customer]);
        foreach($invoices as $invoice){$id=(int)$invoice['id'];$due=sale_invoice_outstanding($pdo,$branch,$customer,$id);$used=sale_money(min($remaining,$due));sale_alloc($pdo,$branch,$customer,$sourceType,$sourceId,2,$id,$used);$remaining=sale_money($remaining-$used);if($remaining<=0)break;}
    }
    return $remaining;
}
function sale_audit(array $u,int $action,int $id,string $message): void {
    audit_log((int)$u['id'],$action,['company_id'=>(int)($u['company_id']??0),'branch_id'=>(int)($u['branch_id']??0),'menu_id'=>(int)(menu_by_path('sales.php')['id']??0)?:null,'record_id'=>$id,'new_data'=>['type'=>'sales','action'=>$message]]);
}
/** Document corrections: preserve customer receipts, avoid changing linked return/refund records. */
function sale_editable_invoice(PDO $pdo,int $branch,int $invoiceId): array {
    $inv=sale_row($pdo,'SELECT * FROM sales_invoices WHERE branch_id=? AND id=? FOR UPDATE',[$branch,$invoiceId]);
    if(!$inv || !in_array((int)$inv['status'],[0,1,2],true))sale_fail('Invoice is missing, cancelled, or already converted.',409);
    // Dispatch reuses an existing Sales Bill header, so even a single-order
    // conversion must be immutable; the linked-order check alone is insufficient.
    if ((int)($inv['document_type']??0)===4 && str_starts_with((string)($inv['reference_no']??''),'Orders: '))
        sale_fail('This Final Invoice was generated from Sales Bills. Use a controlled reversal before editing or cancelling.',409);
    if(sale_row($pdo,'SELECT id FROM sales_invoices WHERE branch_id=? AND source_invoice_id=? AND document_type=3 AND status=4 LIMIT 1',[$branch,$invoiceId]))
        sale_fail('This Final Invoice consolidates Sales Bills. Use a controlled reversal workflow before editing or cancelling.',409);
    // Settlement discounts are non-cash write-offs tied to a Customer Receipt.
    // The invoice must not be edited/cancelled and silently turn those amounts
    // into Customer Credit. Correct/cancel the receipt first.
    if(sale_row($pdo,'SELECT id FROM customer_transaction_allocations WHERE branch_id=? AND target_type=2 AND target_id=? AND source_type=5 AND status=1 LIMIT 1',[$branch,$invoiceId]))
        sale_fail('This invoice has a Customer Payment Settlement Discount. Correct or cancel the linked Customer Receipt before editing or cancelling the Sales invoice.',409);
    if(sale_row($pdo,'SELECT id FROM sales_returns WHERE sales_invoice_id=? LIMIT 1',[$invoiceId]))
        sale_fail('This invoice has linked Sales Returns. Reverse/reconcile all related return records before modifying the original sale.',409);
    if(sale_row($pdo,'SELECT id FROM sales_invoices WHERE source_invoice_id=? LIMIT 1',[$invoiceId]))
        sale_fail('This sale has documents converted from it. Editing or cancelling would break their history.',409);
    // scheme applications and free lines are reversed transactionally by the edit/cancel handlers.
    // Cashback already used by later invoices will block the correction.
    return $inv;
}
/** Reverse active promotional benefits. Applied cashback cannot be undone after it
 * has been allocated to another document. This operation runs under invoice/branch
 * row locks, and is rolled back together with stock, tax and receipt changes. */
function sale_promo_reverse(PDO $pdo,int $branch,int $invoiceId): void {
    $apps=sale_rows($pdo,'SELECT id FROM sales_promotion_applications WHERE branch_id=? AND sales_invoice_id=? AND status=1 FOR UPDATE',[$branch,$invoiceId]);
    foreach($apps as $app){
        $txn=sale_rows($pdo,'SELECT id FROM customer_transactions WHERE branch_id=? AND promotion_application_id=? AND transaction_type=3 AND status=1 FOR UPDATE',[$branch,(int)$app['id']]);
        foreach($txn as $t){
            $used=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) used FROM customer_transaction_allocations WHERE branch_id=? AND source_type=4 AND source_id=? AND status=1',[$branch,(int)$t['id']]);
            if((float)($used['used']??0)>.005) sale_fail('Cashback credit from this invoice has already been used. Reconcile its allocations before editing or cancelling.',409);
            $pdo->prepare('UPDATE customer_transactions SET status=2 WHERE id=? AND branch_id=? AND transaction_type=3 AND status=1')->execute([(int)$t['id'],$branch]);
        }
    }
    $pdo->prepare('UPDATE sales_promotion_applications SET status=0 WHERE branch_id=? AND sales_invoice_id=? AND status=1')->execute([$branch,$invoiceId]);
}
function sale_reverse_issued(PDO $pdo,int $branch,int $user,int $invoiceId,bool $editing): void {
    $where=sale_active_issue_sql('st');
    $moves=sale_rows($pdo,"SELECT st.* FROM stock_transactions st
        JOIN sales_invoice_items it ON it.id=st.reference_id
        WHERE it.sales_invoice_id=? AND st.branch_id=? AND st.reference_type='sales_invoice_item'
         AND st.transaction_type=2 AND $where ORDER BY st.id FOR UPDATE",[$invoiceId,$branch]);
    $original=sale_rows($pdo,'SELECT id,primary_qty,secondary_qty,secondary_conversion FROM sales_invoice_items WHERE sales_invoice_id=? FOR UPDATE',[$invoiceId]);
    $issued=[];
    foreach($moves as $m)$issued[(int)$m['reference_id']]=($issued[(int)$m['reference_id']]??0)+(float)$m['qty_out'];
    foreach($original as $item){
        $qty=round((float)$item['primary_qty']*max(1,(float)$item['secondary_conversion'])+(float)$item['secondary_qty'],3);
        if(abs(($issued[(int)$item['id']]??0)-$qty)>.001)
            sale_fail('Active Sales stock issues do not match the posted item. Reconcile before editing or cancelling.',409);
    }
    foreach($moves as $m){
        $qty=(float)$m['qty_out']; if($qty<=0)continue;
        if($m['batch_id']!==null){
            $q=$pdo->prepare('UPDATE product_batches SET stock_qty=stock_qty+?,updated_by=? WHERE id=? AND branch_id=? AND product_id=?');
            $q->execute([$qty,$user,$m['batch_id'],$branch,$m['product_id']]);
            if($q->rowCount()!==1)sale_fail('Original batch missing; cannot reverse stock.',409);
        }
        // reference_id of a sales_issue_reversal points to stock_transactions.id, NOT the invoice item.
        // This makes repeated edits distinguishable without extra database columns or tables.
        $q=$pdo->prepare("INSERT INTO stock_transactions
          (branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,
           qty_in,qty_out,rate,created_by,created_at)
          VALUES (?,?,?,5,'sales_issue_reversal',?,?,?,0,?,?,NOW())");
        $q->execute([$branch,$m['product_id'],$m['batch_id'],$m['id'],date('Y-m-d'),$qty,$m['rate'],$user]);
        if ($m['batch_id']===null) {
            sale_opening_source($pdo,$branch,(int)$m['product_id'],(int)$pdo->lastInsertId(),
                sale_reversal_opening_source($pdo,$branch,(int)$m['id']));
        }
    }
}
function sale_reallocate_invoice(PDO $pdo,int $branch,int $customer,int $invoiceId,float $newTotal): void {
    // Actual money is never deleted/refunded by changing an invoice. Any excess receipt becomes unallocated advance.
    $alloc=sale_rows($pdo,'SELECT * FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=2 AND target_id=? AND status=1 ORDER BY id FOR UPDATE',[$branch,$customer,$invoiceId]);
    if(!$alloc)return;
    $stmt=$pdo->prepare('UPDATE customer_transaction_allocations SET status=0 WHERE branch_id=? AND customer_id=? AND target_type=2 AND target_id=? AND status=1');$stmt->execute([$branch,$customer,$invoiceId]);
    $available=max(0,sale_money($newTotal));
    foreach($alloc as $row){
        if($available<=0)break;
        $take=sale_money(min($available,(float)$row['amount']));
        if($take>0){sale_alloc($pdo,$branch,$customer,(int)$row['source_type'],(int)$row['source_id'],2,$invoiceId,$take);$available=sale_money($available-$take);}
    }
}
/** Read all active allocations and the exact original receipt payment details.
 * A receipt allocated elsewhere or partly held as advance cannot be corrected in
 * an invoice edit because it would change other financial transactions.
 */
/** Return posted receipt allocations, not the gross receipt amount.
 * A correction can leave part of a receipt as advance without cancelling any cash/bank entry.
 */
function sale_edit_settlement(PDO $pdo,int $branch,int $customer,int $invoiceId): array {
    $allocations=sale_rows($pdo,'SELECT source_type,source_id,amount FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=2 AND target_id=? AND status=1 ORDER BY id FOR UPDATE',[$branch,$customer,$invoiceId]);
    $creditTotal=0.0;$receiptTotal=0.0;
    foreach($allocations as $alloc){
        if((int)$alloc['source_type']!==1){$creditTotal+=(float)$alloc['amount'];continue;}
        $receipt=sale_row($pdo,'SELECT id,amount,status FROM customer_transactions WHERE id=? AND branch_id=? AND customer_id=? AND transaction_type=1 FOR UPDATE',[(int)$alloc['source_id'],$branch,$customer]);
        if(!$receipt || (int)$receipt['status']!==1) sale_fail('This invoice has an allocation from a cancelled or missing receipt. Reconcile Customer Payments first.',409);
        $receiptTotal+=(float)$alloc['amount'];
    }
    return ['receipts'=>[], 'payments'=>[], 'credit'=>sale_money($creditTotal),
        'paid'=>sale_money($receiptTotal),'allocations'=>$allocations];
}
function sale_check_return_reverse(PDO $pdo,int $branch,int $rid,int $original): array {
    $parts=sale_rows($pdo,'SELECT ri.*,it.product_id,it.secondary_conversion FROM sales_return_items ri JOIN sales_invoice_items it ON it.id=ri.sales_invoice_item_id WHERE ri.sales_return_id=? ORDER BY ri.id FOR UPDATE',[$rid]);
    if(!$parts)sale_fail('Return has no items to correct.',409);
    foreach($parts as $p){
        $alloc=sale_rows($pdo,'SELECT * FROM customer_transaction_allocations WHERE branch_id=? AND source_type=2 AND source_id=? AND (status=1 OR target_type=3) FOR UPDATE',[$branch,$p['id']]);
        foreach($alloc as $a){
            if((int)$a['target_type']===3) sale_fail('A refund was already paid against this return. Reverse/refund-settle it separately before editing or cancelling.',409);
            if((int)$a['target_type']===1)continue; // old debit opening balance is reversible
            if((int)$a['target_type']===2 && (int)$a['target_id']===$original)continue;
            if((int)$a['target_type']===2){
                $target=sale_row($pdo,'SELECT si.document_date,sr.return_date,si.created_at AS invoice_created,sr.created_at AS return_created FROM sales_invoices si JOIN sales_returns sr ON sr.id=? WHERE si.id=? AND si.branch_id=?',[$rid,(int)$a['target_id'],$branch]);
                if($target && (string)$target['document_date']<=(string)$target['return_date'] && (string)$target['invoice_created']<=(string)$target['return_created'])continue;
            }
            sale_fail('Return credit was already used on a later invoice. Reconcile that credit before editing or cancelling.',409);
        }
        if((int)$p['restock']===1){
            $q=round((float)$p['primary_qty']*max(1,(float)$p['secondary_conversion'])+(float)$p['secondary_qty'],3);
            if($p['batch_id']!==null){
                $b=sale_row($pdo,'SELECT stock_qty FROM product_batches WHERE id=? AND branch_id=? FOR UPDATE',[$p['batch_id'],$branch]);
                if(!$b || (float)$b['stock_qty']+0.00001<$q)sale_fail('Returned stock has since been sold or consumed. Cannot undo return; recover/reconcile batch stock first.',409);
            }else{
                $balance=sale_row($pdo,'SELECT COALESCE(SUM(qty_in-qty_out),0) qty FROM stock_transactions WHERE branch_id=? AND product_id=? AND batch_id IS NULL',[$branch,$p['product_id']]);
                if((float)$balance['qty']+0.00001<$q)sale_fail('Unbatched returned stock is no longer available to reverse.',409);
            }
        }
    }
    return $parts;
}
function sale_reverse_return(PDO $pdo,int $branch,int $user,int $rid,array $parts): void {
    foreach($parts as $p){
        $qty=round((float)$p['primary_qty']*max(1,(float)$p['secondary_conversion'])+(float)$p['secondary_qty'],3);
        if((int)$p['restock']===1 && $qty>0){
            $costRow=sale_row($pdo,"SELECT COALESCE(SUM(rate*qty_out)/NULLIF(SUM(qty_out),0),0) cost FROM stock_transactions WHERE branch_id=? AND reference_type='sales_invoice_item' AND reference_id=? AND batch_id <=> ? AND transaction_type=2 AND NOT EXISTS(SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=stock_transactions.branch_id AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5 AND fix.reference_id=stock_transactions.id)",[$branch,$p['sales_invoice_item_id'],$p['batch_id']]);
            $cost=(float)($costRow['cost']??0);
            if($p['batch_id']!==null){
                $s=$pdo->prepare('UPDATE product_batches SET stock_qty=stock_qty-?,updated_by=? WHERE id=? AND branch_id=? AND stock_qty>=?');
                $s->execute([$qty,$user,$p['batch_id'],$branch,$qty]);if($s->rowCount()!==1)sale_fail('Return reversal cannot deduct batch stock.',409);
            }
            $s=$pdo->prepare("INSERT INTO stock_transactions(branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at) VALUES (?,?,?,5,'sales_return_reverse',?,?,0,?,?,?,NOW())");
            $sourceDelta=$p['batch_id']===null ? sale_return_reversal_source($pdo,$branch,(int)$p['product_id'],(int)$p['id']) : 0.;
            if ($p['batch_id']===null && $sourceDelta<0 && sale_opening_stock($pdo,$branch,(int)$p['product_id'])+.00001<-$sourceDelta) {
                sale_fail('Returned opening stock has since been sold. Cannot reverse return without stock reconciliation.',409);
            }
            $s->execute([$branch,$p['product_id'],$p['batch_id'],$p['id'],date('Y-m-d'),$qty,$cost,$user]);
            if ($p['batch_id']===null) sale_opening_source($pdo,$branch,(int)$p['product_id'],(int)$pdo->lastInsertId(),$sourceDelta);
        }
        $s=$pdo->prepare('UPDATE customer_transaction_allocations SET status=0 WHERE branch_id=? AND source_type=2 AND source_id=? AND status=1');$s->execute([$branch,$p['id']]);
    }
}

/**
 * Dispatch consolidation creates a separate posted invoice and preserves every
 * original Sales Bill and item. Link history survives controlled cancellation
 * and subsequent invoice generation. Partial delivery is not supported.
 */
function sale_dispatch_schema(PDO $pdo): void {
    // Legacy driver assignments are retained; new dispatches use dispatched_at.
    $required=['source_invoice_id','driver_employee_id','dispatched_at','dispatch_status'];
    $q=$pdo->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_invoices' AND COLUMN_NAME IN (?,?,?,?)");
    $q->execute($required);
    $found=$q->fetchAll(PDO::FETCH_COLUMN);
    if(count($found)!==count($required))sale_fail('Install sales-dispatch-migration.sql once before using Order Dispatch.',409);
    if(!sale_row($pdo,"SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_dispatch_attempts'"))
        sale_fail('Install sales-dispatch-attempts-migration.sql before using Order Dispatch.',409);
    if(!sale_row($pdo,"SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales_dispatch_order_links'"))
        sale_fail('Install sales-dispatch-regeneration-migration.sql before using Order Dispatch.',409);
}
function sale_dispatch_filters(PDO $pdo,array $user,int $branch,array $body): array {
    $where='si.branch_id=? AND si.document_type=3 AND si.status=1 AND si.source_invoice_id IS NULL AND '.sale_line_scope_sql($pdo,$user,$branch,'si.line_id');
    $params=[$branch];
    $from=trim((string)($body['from']??''));$to=trim((string)($body['to']??''));
    if($from!==''){$where.=' AND (si.document_date>=? OR EXISTS(SELECT 1 FROM sales_dispatch_order_links dl WHERE dl.branch_id=si.branch_id AND dl.sales_bill_id=si.id AND dl.restored_at IS NOT NULL))';$params[]=sale_date($from,'From Date');}
    if($to!==''){$where.=' AND COALESCE((SELECT DATE(MAX(dl.restored_at)) FROM sales_dispatch_order_links dl WHERE dl.branch_id=si.branch_id AND dl.sales_bill_id=si.id),si.document_date)<=?';$params[]=sale_date($to,'To Date');}
    if($from!==''&&$to!==''&&$from>$to)sale_fail('From Date must not exceed To Date.');
    $line=trim((string)($body['line_id']??''));
    if($line!==''){$lid=filter_var($line,FILTER_VALIDATE_INT);if(!$lid||!sale_line_allowed($pdo,$user,$branch,(int)$lid))sale_fail('Invalid or unauthorized Line.',403);$where.=' AND si.line_id=?';$params[]=(int)$lid;}
    $customer=trim((string)($body['customer_ref']??''));
    if($customer!==''){$cid=sale_id($customer,'customer');$c=sale_customer($pdo,$branch,$cid);$where.=' AND si.customer_id=?';$params[]=$cid;}
    return [$where,$params];
}
/** Dispatch stock preview is advisory: posting still locks stock and validates again. */
function sale_dispatch_stock_date(): string {
    return (new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
}
function sale_dispatch_stock_items(PDO $pdo,int $branch,array $ids): array {
    if(!$ids)return [];
    $marks=implode(',',array_fill(0,count($ids),'?'));
    return sale_rows($pdo,"SELECT it.*,si.sales_type_id AS batch_sales_type,si.document_no AS bill_no,COALESCE(NULLIF(su.unit_symbol,''),NULLIF(pu.unit_symbol,''),'Units') stock_unit,
       COALESCE(NULLIF(pu.unit_symbol,''),'Primary') primary_symbol,COALESCE(su.unit_symbol,'') secondary_symbol
       FROM sales_invoice_items it JOIN sales_invoices si ON si.id=it.sales_invoice_id AND si.branch_id=?
       LEFT JOIN units pu ON pu.id=it.primary_unit_id AND pu.branch_id=si.branch_id
       LEFT JOIN units su ON su.id=it.secondary_unit_id AND su.branch_id=si.branch_id
       WHERE it.sales_invoice_id IN ($marks) ORDER BY it.sales_invoice_id,it.id",array_merge([$branch],$ids));
}
function sale_dispatch_stock_pool(PDO $pdo,int $branch,int $pid,string $date,array &$cache): array {
    if(isset($cache[$pid]))return $cache[$pid];
    $p=sale_row($pdo,'SELECT id,product_code,product_name,track_batch,track_expiry,status FROM products WHERE branch_id=? AND id=?',[$branch,$pid]);
    $pool=['active'=>$p&&(int)$p['status']===1,'code'=>$p['product_code']??'', 'tracked'=>!empty($p['track_batch']), 'batches'=>[]];
    if(!$pool['active'])return $cache[$pid]=$pool;
    if(!$pool['tracked']){
        $r=sale_row($pdo,'SELECT COALESCE(SUM(qty_in-qty_out),0) qty FROM stock_transactions WHERE branch_id=? AND product_id=? AND batch_id IS NULL',[$branch,$pid]);
        $current=round((float)($r['qty']??0),3);$historical=sale_unbatched_stock_on_date($pdo,$branch,$pid,$date);
        $pool['batches'][0]=['key'=>0,'name'=>'Legacy stock','expiry'=>null,'current'=>$current,'as_of'=>$historical,'available'=>round(max(0.,min($current,$historical)),3),'reason'=>''];
    }
    {
        $order="CASE WHEN batch_no=CONCAT('OPEN-',product_id) THEN 0 ELSE 1 END, ".((int)$p['track_expiry']===1?'CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date,id':'id');
        $batches=sale_rows($pdo,'SELECT id,batch_no,expiry_date,stock_qty FROM product_batches WHERE branch_id=? AND product_id=? ORDER BY '.$order,[$branch,$pid]);
        foreach($batches as $b){
            $id=(int)$b['id'];$current=round((float)$b['stock_qty'],3);
            $historical=sale_batch_stock_on_date($pdo,$branch,$pid,$id,$date,$current);
            $expiryBlocked=(int)$p['track_expiry']===1&&($b['expiry_date']===null||$b['expiry_date']<$date);
            $usable=$expiryBlocked?0.:max(0.,min($current,$historical));
            $pool['batches'][$id]=['key'=>$id,'name'=>$b['batch_no'],'expiry'=>$b['expiry_date'],'current'=>$current,'as_of'=>$historical,'available'=>round($usable,3),
                'reason'=>$expiryBlocked?'Expired or missing expiry':($current<=0?'No current stock':($historical<=0?'No stock on invoice date':''))];
        }
    }
    return $cache[$pid]=$pool;
}
function sale_dispatch_stock_preview(PDO $pdo,int $branch,array $items,string $date,array &$cache,bool $details=true): array {
    $remaining=[];$rows=[];$short=0;
    // Match generation order: original bill IDs then original item IDs. Include free items.
    foreach($items as $it){
        $pid=(int)$it['product_id'];$pool=sale_dispatch_stock_pool($pdo,$branch,$pid,$date,$cache);
        $qty=round((float)$it['primary_qty']*max(1.,(float)$it['secondary_conversion'])+(float)$it['secondary_qty'],3);
        $need=$qty;$available=0.;$batches=[];$requested=$it['batch_id']===null?null:(int)$it['batch_id'];
        foreach($pool['batches'] as $key=>$b){
            if($requested!==null&&$requested!==$key)continue;
            if(!empty($it['batch_price_group'])&&($remaining[$pid][$key]??$b['available'])>0){
                $product=sale_product($pdo,$branch,$pid);
                if(abs(sale_batch_primary_price($pdo,$branch,$product,$key===0?null:(int)$key,(int)$it['batch_sales_type'])-(float)$it['rate'])>.00001)continue;
            }
            $left=$remaining[$pid][$key]??$b['available'];$available+=$left;
            $take=round(min(max(0.,$need),$left),3);$need=round($need-$take,3);$remaining[$pid][$key]=round($left-$take,3);
            if($details){unset($b['key']);$b['remaining_before_line']=$left;$b['allocated']=$take;$batches[]=$b;}
        }
        $reason=!$pool['active']?'Product inactive or missing':($qty<=0?'Invalid order quantity':($need>.00001?($pool['tracked']&&$requested!==null&&!$batches&&$details?'Selected batch unavailable':'Insufficient usable stock'):''));
        if($reason!=='')$short++;
        if($details)$rows[]=['bill_no'=>$it['bill_no'],'product_name'=>$it['product_name'],'product_code'=>$pool['code'],'unit'=>$it['stock_unit'],'required'=>$qty,'available'=>round($available,3),'shortage'=>round(max(0.,$need),3),'reason'=>$reason,'free'=>(int)$it['is_free_item']===1,'batches'=>$batches];
    }
    return ['status'=>!$items?'unknown':($short?'shortage':'available'),'shortage_count'=>$short,'date'=>$date,'rows'=>$rows];
}
function sale_dispatch_selected_bills(PDO $pdo,array $user,int $branch,array $refs): array {
    if(count($refs)<1||count($refs)>100)sale_fail('Select 1–100 pending Sales Bills.');
    $ids=[];foreach($refs as $ref){$id=sale_id($ref,'sales_invoice');if(in_array($id,$ids,true))sale_fail('Duplicate Sales Bill selected.');$ids[]=$id;}
    sort($ids,SORT_NUMERIC);$marks=implode(',',array_fill(0,count($ids),'?'));
    $bills=sale_rows($pdo,"SELECT * FROM sales_invoices WHERE branch_id=? AND id IN ($marks) AND document_type=3 AND status=1 AND source_invoice_id IS NULL ORDER BY id",array_merge([$branch],$ids));
    if(count($bills)!==count($ids))sale_fail('A Sales Bill is no longer pending. Refresh the list.',409);
    foreach($bills as $b)if(!sale_line_allowed($pdo,$user,$branch,(int)$b['line_id']))sale_fail('Sales Bill is outside your permitted Line.',403);
    return $bills;
}
function sale_dispatch_can_edit(): bool {
    $c=sale_list_caps('sales-list.php');$s=sale_caps();
    return !empty($c['view'])&&!empty($c['edit'])&&!empty($s['save_draft'])&&!empty($s['sales_bill'])&&(!empty($s['quantity_edit'])||!empty($s['batch_edit'])||!empty($s['remove_product']));
}
function sale_dispatch_edit_revision(array $bill,array $items): string {
    return hash_hmac('sha256',json_encode([$bill,$items],JSON_THROW_ON_ERROR),encryption_key());
}
function sale_dispatch_edit_load(PDO $pdo,array $u,int $branch,array $body): array {
    require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
    if(!sale_dispatch_can_edit())sale_fail('Sales List Edit and Sales Bill correction permissions are required.',403);
    $bill=sale_dispatch_selected_bills($pdo,$u,$branch,[$body['ref']??null])[0];
    $items=sale_dispatch_stock_items($pdo,$branch,[(int)$bill['id']]);$cache=[];$date=sale_dispatch_stock_date();$rows=[];
    foreach($items as $it){
        if((int)$it['is_free_item']===1)continue;
        $pool=sale_dispatch_stock_pool($pdo,$branch,(int)$it['product_id'],$date,$cache);$batches=[];$selected='';
        foreach($pool['batches'] as $b){if(!$pool['tracked'])continue;$ref=encryptReference('product_batch',(int)$b['key']);if((int)$it['batch_id']===(int)$b['key'])$selected=$ref;
            $batches[]=['ref'=>$ref,'name'=>$b['name'],'expiry'=>$b['expiry'],'available'=>$b['available']];}
        if($it['batch_id']!==null&&$selected===''){$selected=encryptReference('product_batch',(int)$it['batch_id']);$batches[]=['ref'=>$selected,'name'=>'Original batch unavailable','expiry'=>null,'available'=>0];}
        $rows[]=['ref'=>encryptReference('sales_invoice_item',(int)$it['id']),'name'=>$it['product_name'],'code'=>$pool['code'],'primary'=>$it['input_primary_qty']??$it['primary_qty'],
          'secondary'=>$it['input_secondary_qty']??$it['secondary_qty'],'primary_unit'=>$it['primary_symbol'],'secondary_unit'=>$it['secondary_symbol'],'batch_ref'=>$selected,'tracked'=>$pool['tracked'],'batches'=>$batches];
    }
    $caps=sale_caps();return ['document_no'=>$bill['document_no'],'customer'=>$bill['customer_name'],'revision'=>sale_dispatch_edit_revision($bill,$items),'rows'=>$rows,'permissions'=>['quantity'=>!empty($caps['quantity_edit']),'batch'=>!empty($caps['batch_edit']),'remove'=>!empty($caps['remove_product'])]];
}
/** Rebuild the standard correction payload from locked, saved data. Only quantity,
 * batch and permitted removals may be changed from the dispatch modal. */
function sale_dispatch_edit_body(PDO $pdo,array $u,int $branch,array $bill,array $body): array {
    require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
    if(!sale_dispatch_can_edit())sale_fail('Sales Bill correction permission denied.',403);
    if((int)$bill['document_type']!==3||(int)$bill['status']!==1||$bill['source_invoice_id']!==null||!sale_line_allowed($pdo,$u,$branch,(int)$bill['line_id']))sale_fail('Only pending Sales Bills can be edited here.',409);
    $id=(int)$bill['id'];$items=sale_dispatch_stock_items($pdo,$branch,[$id]);
    if(!hash_equals(sale_dispatch_edit_revision($bill,$items),(string)($body['revision']??'')))sale_fail('Sales Bill changed. Close and reopen the edit modal.',409);
    if(!is_array($body['items']??null)||!count($body['items'])||count($body['items'])>150)sale_fail('Keep at least one product.');
    $original=[];foreach($items as $it)if((int)$it['is_free_item']===0)$original[(int)$it['id']]=$it;
    $out=[];$seen=[];
    foreach($body['items'] as $row){
        $iid=sale_id($row['item_ref']??null,'sales_invoice_item');if(!isset($original[$iid])||isset($seen[$iid]))sale_fail('Invalid or duplicate Sales Bill item.');$seen[$iid]=true;$it=$original[$iid];
        $p=sale_num($row['primary_qty']??0,'primary quantity');$q=sale_num($row['secondary_qty']??0,'secondary quantity');
        if(abs($p-(float)($it['input_primary_qty']??$it['primary_qty']))>.00001||abs($q-(float)($it['input_secondary_qty']??$it['secondary_qty']))>.00001)sale_need('quantity_edit');
        $batch=empty($row['batch_ref'])?null:sale_id($row['batch_ref'],'product_batch');$prior=$it['batch_id']===null?null:(int)$it['batch_id'];if($batch!==$prior)sale_need('batch_edit');
        $out[]=['item_ref'=>encryptReference('sales_invoice_item',$iid),'product_ref'=>encryptReference('product',(int)$it['product_id']),'batch_ref'=>$batch===null?'':encryptReference('product_batch',$batch),
          'primary_qty'=>$p,'secondary_qty'=>$q,'rate'=>$it['rate'],'sale_tax_type'=>$it['sale_tax_type'],'discount_type'=>$it['discount_type'],'discount_value'=>$it['discount_value']];
    }
    if(count($seen)<count($original))sale_need('remove_product');
    return ['ref'=>$body['ref'],'confirm_correction'=>'CORRECT','document_intent'=>'issue','document_type'=>3,'document_date'=>$bill['document_date'],'customer_ref'=>encryptReference('customer',(int)$bill['customer_id']),
        'customer_address'=>$bill['customer_address'],'line_id'=>$bill['line_id'],'sales_type_ref'=>$bill['sales_type_id'],'tax_mode'=>$bill['tax_mode'],'quantity_mode'=>sale_existing_quantity_mode($pdo,$id)===1?'on':'off',
        'overall_discount_type'=>$bill['overall_discount_type'],'overall_discount_value'=>$bill['overall_discount_value'],'promotion_discount'=>0,'coupon_code'=>sale_saved_coupon($pdo,$branch,$id),
        'round_off_enabled'=>abs((float)$bill['round_off'])>.001?1:0,'credit_applied'=>0,'payments'=>[],'items'=>$out];
}
function sale_dispatch_read(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
    [$where,$params]=sale_dispatch_filters($pdo,$user,$branch,$body);
    $rows=sale_rows($pdo,"SELECT si.id,si.document_no,si.document_date,si.customer_name,
          si.customer_id,si.line_id,si.salesperson_user_id,si.created_by,si.sales_type_id,si.tax_mode,si.grand_total,
          (SELECT dl.restored_at FROM sales_dispatch_order_links dl WHERE dl.branch_id=si.branch_id AND dl.sales_bill_id=si.id AND dl.restored_at IS NOT NULL ORDER BY dl.id DESC LIMIT 1) restored_at,
          (SELECT dl.next_dispatch_date FROM sales_dispatch_order_links dl WHERE dl.branch_id=si.branch_id AND dl.sales_bill_id=si.id AND dl.restored_at IS NOT NULL ORDER BY dl.id DESC LIMIT 1) next_dispatch_date,
          COALESCE(bl.line_name,'') AS line_name,
          COALESCE((SELECT COUNT(*) FROM sales_invoice_items sli WHERE sli.sales_invoice_id=si.id AND sli.is_free_item=0),0) AS item_count
          FROM sales_invoices si LEFT JOIN business_lines bl ON bl.id=si.line_id AND bl.branch_id=si.branch_id
          WHERE $where ORDER BY si.document_date DESC,si.id DESC LIMIT 500",$params);
    $cache=[];$date=sale_dispatch_stock_date();$byBill=[];
    foreach(sale_dispatch_stock_items($pdo,$branch,array_map('intval',array_column($rows,'id'))) as $it)$byBill[(int)$it['sales_invoice_id']][]=$it;
    foreach($rows as &$r){$preview=sale_dispatch_stock_preview($pdo,$branch,$byBill[(int)$r['id']]??[],$date,$cache,false);$r['stock_status']=$preview['status'];$r['stock_shortage_count']=$preview['shortage_count'];}unset($r);
    foreach($rows as &$r){$r['ref']=encryptReference('sales_invoice',(int)$r['id']);$r['customer_ref']=encryptReference('customer',(int)$r['customer_id']);$r['salesperson_ref']=encryptReference('user',(int)($r['salesperson_user_id']??$r['created_by']));$r['customer_key']=hash_hmac('sha256',$branch.':customer:'.(int)$r['customer_id'],encryption_key());$r['salesperson_key']=hash_hmac('sha256',$branch.':user:'.(int)($r['salesperson_user_id']??$r['created_by']),encryption_key());unset($r['id'],$r['customer_id'],$r['salesperson_user_id'],$r['created_by']);}unset($r);
    $total=sale_row($pdo,"SELECT COUNT(*) n,COALESCE(SUM(si.grand_total),0) amount FROM sales_invoices si WHERE $where",$params);
    return ['can_edit_bills'=>sale_dispatch_can_edit(),'stock_date'=>$date,'rows'=>$rows,'total'=>(int)($total['n']??0),'amount'=>sale_money((float)($total['amount']??0)),'limited'=>((int)($total['n']??0)>500)];
}
/** Dispatched invoice history and Line Sale lookup: only posted Final Invoices
 * confirmed as dispatched (or legacy assigned driver). Read-only; never re-post stock. */
function sale_dispatch_history(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_VIEW); sale_permission(ACTION_VIEW);
    $includeCancelled=($body['include_cancelled']??'')==='1' && in_array((string)($body['delivery_filter']??''),['','failed'],true);
    $state=$includeCancelled?'(si.status=2 OR (si.status=3 AND EXISTS(SELECT 1 FROM sales_dispatch_order_links dl WHERE dl.branch_id=si.branch_id AND dl.final_invoice_id=si.id AND dl.restored_at IS NOT NULL)))':'si.status=2';
    $where='si.branch_id=? AND si.document_type=4 AND '.$state.' AND (si.dispatched_at IS NOT NULL OR si.driver_employee_id IS NOT NULL) AND '.sale_line_scope_sql($pdo,$user,$branch,'si.line_id');
    $params=[$branch];
    // One latest attempt per invoice; legacy dispatched rows have virtual attempt 1.
    $join=' LEFT JOIN sales_dispatch_attempts da ON da.branch_id=si.branch_id AND da.sales_invoice_id=si.id AND da.attempt_no=(SELECT MAX(a.attempt_no) FROM sales_dispatch_attempts a WHERE a.branch_id=si.branch_id AND a.sales_invoice_id=si.id) ';
    $outcome='COALESCE(da.delivery_status,CASE WHEN si.dispatch_status=2 THEN 1 ELSE 0 END)';
    $mode=(string)($body['delivery_filter']??'');
    if(!in_array($mode,['','pending','failed','delivered'],true))sale_fail('Invalid delivery filter.');
    if($mode!=='')$where.=' AND '.$outcome.'='.(['pending'=>0,'delivered'=>1,'failed'=>2][$mode]);
    // Collection uses successful delivery date; legacy dates are best available fallback.
    $dateExpr=$mode==='delivered'?'DATE(COALESCE(da.completed_at,da.dispatched_at,si.dispatched_at,si.document_date))':'DATE(COALESCE(da.dispatched_at,si.dispatched_at,si.document_date))';
    $from=trim((string)($body['from']??''));$to=trim((string)($body['to']??''));
    if($from!==''){$where.=' AND '.$dateExpr.'>=?';$params[]=sale_date($from,'From Date');}
    if($to!==''){$where.=' AND '.$dateExpr.'<=?';$params[]=sale_date($to,'To Date');}
    if($from!==''&&$to!==''&&$from>$to)sale_fail('From Date cannot be after To Date.');
    $line=trim((string)($body['line_id']??''));
    if($line!==''){
        $lid=filter_var($line,FILTER_VALIDATE_INT);
        if(!$lid||!sale_line_allowed($pdo,$user,$branch,(int)$lid))sale_fail('Invalid or unauthorized distribution line.',403);
        $where.=' AND si.line_id=?';$params[]=(int)$lid;
    }
    $customer=trim((string)($body['customer_ref']??''));
    if($customer!==''){$cid=sale_id($customer,'customer');sale_customer($pdo,$branch,$cid);$where.=' AND si.customer_id=?';$params[]=$cid;}
    if(!empty($body['only_due']))$where.=' AND si.grand_total > COALESCE((SELECT SUM(x.amount) FROM customer_transaction_allocations x WHERE x.branch_id=si.branch_id AND x.target_type=2 AND x.target_id=si.id AND x.status=1),0) + 0.005';
    $total=sale_row($pdo,"SELECT COUNT(*) n,COALESCE(SUM(si.grand_total),0) amount FROM sales_invoices si $join WHERE $where",$params);
    $rows=sale_rows($pdo,"SELECT si.id,si.document_no,si.document_date,si.grand_total,si.customer_id,si.customer_name,
      si.driver_employee_id,si.dispatch_status,si.status AS invoice_status,si.line_id,COALESCE(da.attempt_no,1) attempt_no,$outcome delivery_outcome,COALESCE(da.dispatched_at,si.dispatched_at) attempt_dispatched_at,da.completed_at,da.failure_reason,da.remarks,da.next_dispatch_date,COALESCE(bl.line_name,'') line_name,COALESCE(e.name,'') driver_name,
      COALESCE((SELECT SUM(x.amount) FROM customer_transaction_allocations x WHERE x.branch_id=si.branch_id AND x.target_type=2 AND x.target_id=si.id AND x.status=1),0) allocated
      FROM sales_invoices si
      LEFT JOIN business_lines bl ON bl.id=si.line_id AND bl.branch_id=si.branch_id
      LEFT JOIN employees e ON e.id=si.driver_employee_id AND e.branch_id=si.branch_id
      $join WHERE $where ORDER BY $dateExpr DESC,si.id DESC LIMIT 500",$params);
    foreach($rows as &$r){
        $r['balance']=(int)$r['invoice_status']===3?0.0:sale_money(max(0,(float)$r['grand_total']-(float)$r['allocated']));
        $r['paid']=sale_money((float)$r['allocated']);
        $r['ref']=encryptReference('sales_invoice',(int)$r['id']);
        $r['customer_ref']=encryptReference('customer',(int)$r['customer_id']);
        // Encrypted references have random IVs, so they change for the same customer.
        // This HMAC is stable within the branch but does not expose a database ID.
        $r['customer_key']=hash_hmac('sha256',$branch.':'.(int)$r['customer_id'],encryption_key());
        if(!empty($r['driver_employee_id'])) $r['driver_ref']=encryptReference('employee',(int)$r['driver_employee_id']);
        unset($r['id'],$r['customer_id'],$r['driver_employee_id']);
    }unset($r);
    return ['rows'=>$rows,'total'=>(int)($total['n']??0),'amount'=>sale_money((float)($total['amount']??0)),'limited'=>(int)($total['n']??0)>500,
      'can_print'=>!empty(sale_caps()['print']),
      'can_update_delivery'=>sale_dispatch_delivery_allowed($user),'can_reverse_delivery'=>sale_dispatch_reverse_allowed($user)];
}
/** Final Invoices posted from Sales Bills, but NOT yet confirmed as dispatched.
 * This is the second checkbox list. No new invoice or stock posting occurs here. */
function sale_dispatch_ready(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
    $where="si.branch_id=? AND si.document_type=4 AND si.status=2 AND si.dispatched_at IS NULL AND si.driver_employee_id IS NULL AND si.reference_no LIKE 'Orders: %' AND ".sale_line_scope_sql($pdo,$user,$branch,'si.line_id');
    $params=[$branch];
    $from=trim((string)($body['from']??''));$to=trim((string)($body['to']??''));
    if($from!==''){$where.=' AND si.document_date>=?';$params[]=sale_date($from,'From Date');}
    if($to!==''){$where.=' AND si.document_date<=?';$params[]=sale_date($to,'To Date');}
    if($from!==''&&$to!==''&&$from>$to)sale_fail('From Date cannot exceed To Date.');
    $line=trim((string)($body['line_id']??''));
    if($line!==''){$lid=filter_var($line,FILTER_VALIDATE_INT);if(!$lid||!sale_line_allowed($pdo,$user,$branch,(int)$lid))sale_fail('Invalid Line.',403);$where.=' AND si.line_id=?';$params[]=(int)$lid;}
    $customer=trim((string)($body['customer_ref']??''));
    if($customer!==''){$cid=sale_id($customer,'customer');sale_customer($pdo,$branch,$cid);$where.=' AND si.customer_id=?';$params[]=$cid;}
    $total=sale_row($pdo,"SELECT COUNT(*) n,COALESCE(SUM(si.grand_total),0) amount FROM sales_invoices si WHERE $where",$params);
    $rows=sale_rows($pdo,"SELECT si.id,si.document_no,si.document_date,si.customer_name,si.customer_id,si.line_id,si.grand_total,COALESCE(bl.line_name,'') line_name
       FROM sales_invoices si LEFT JOIN business_lines bl ON bl.id=si.line_id AND bl.branch_id=si.branch_id
       WHERE $where ORDER BY si.document_date DESC,si.id DESC LIMIT 500",$params);
    foreach($rows as &$r){$r['ref']=encryptReference('sales_invoice',(int)$r['id']);$r['customer_ref']=encryptReference('customer',(int)$r['customer_id']);unset($r['id'],$r['customer_id']);}unset($r);
    return ['rows'=>$rows,'total'=>(int)($total['n']??0),'amount'=>sale_money((float)($total['amount']??0)),'limited'=>(int)($total['n']??0)>500];
}

/** Second step: confirm checked Final Invoices as dispatched, safely once.
 * First step already posted stock and receivable. This only records the dispatch confirmation time.
 */
function sale_dispatch_confirm(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_POST);sale_permission(ACTION_POST);sale_need('final_invoice');
    $refs=$body['invoices']??null;
    if(!is_array($refs)||!count($refs)||count($refs)>100)sale_fail('Check 1–100 Final Invoices to dispatch.');
    $ids=[];
    foreach($refs as $ref){
        $id=sale_id($ref,'sales_invoice');
        if(in_array($id,$ids,true))sale_fail('Same Final Invoice selected twice.');
        $ids[]=$id;
    }
    sort($ids,SORT_NUMERIC);
    sale_batch_require_transactions($pdo);$pdo->beginTransaction();
    try {
        sale_branch($pdo,$branch,true);
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        $rows=sale_rows($pdo,"SELECT id,document_no,line_id,grand_total,document_type,status,driver_employee_id,dispatched_at,reference_no
          FROM sales_invoices WHERE branch_id=? AND id IN ($placeholders) ORDER BY id FOR UPDATE",array_merge([$branch],$ids));
        if(count($rows)!==count($ids))sale_fail('An invoice no longer exists. Refresh the list.',409);
        $line=(int)$rows[0]['line_id'];
        if($line<1||!sale_line_allowed($pdo,$user,$branch,$line))sale_fail('Unauthorized distribution line.',403);
        $total=0.;$numbers=[];
        $update=$pdo->prepare('UPDATE sales_invoices SET dispatched_at=NOW(),dispatch_status=1,updated_at=NOW()
          WHERE id=? AND branch_id=? AND document_type=4 AND status=2 AND driver_employee_id IS NULL AND dispatched_at IS NULL');
        foreach($rows as $inv){
            if((int)$inv['document_type']!==4||(int)$inv['status']!==2||$inv['driver_employee_id']!==null||$inv['dispatched_at']!==null||!str_starts_with((string)$inv['reference_no'],'Orders: '))
                sale_fail('One or more invoices are already dispatched or not generated from Sales Bills. Refresh the list.',409);
            if((int)$inv['line_id']!==$line||!sale_line_allowed($pdo,$user,$branch,(int)$inv['line_id']))
                sale_fail('Select invoices from the same permitted Line.',409);
            $update->execute([(int)$inv['id'],$branch]);
            if($update->rowCount()!==1)sale_fail('Invoice dispatch was already confirmed in another session.',409);
            $pdo->prepare('INSERT INTO sales_dispatch_attempts (branch_id,sales_invoice_id,attempt_no,dispatched_at,delivery_status,dispatched_by) SELECT branch_id,id,1,dispatched_at,0,? FROM sales_invoices WHERE branch_id=? AND id=?')->execute([(int)$user['id'],$branch,(int)$inv['id']]);
            $total+=(float)$inv['grand_total'];$numbers[]=(string)$inv['document_no'];
            sale_history_event($pdo,$branch,(int)$user['id'],(int)$inv['id'],ACTION_POST,[
               'event'=>'final_invoice_dispatch_confirmed','invoice_number'=>$inv['document_no']]);
        }
        $pdo->commit();
        return ['count'=>count($rows),'amount'=>sale_money($total),'invoices'=>$numbers];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Delivery confirmation is operational; non-delivery invokes a separately authorized stock/invoice reversal. */
function sale_dispatch_delivery_allowed(array $user): bool {
    $actions=effective_actions_for_menu($user,menu_by_path('sales-dispatch.php'));
    $caps=sale_caps();
    return in_array(ACTION_POST,$actions,true)&&!empty($caps['post'])&&!empty($caps['final_invoice']);
}
function sale_dispatch_reverse_allowed(array $user): bool {
    return sale_dispatch_delivery_allowed($user)&&!empty(sale_caps()['sales_bill'])&&in_array(4,effective_actions_for_menu($user,menu_by_path('sales-list.php')),true);
}
// Lock invoice first for all dispatch writes. This serializes attempts and rejects stale clients.
function sale_dispatch_locked_invoice(PDO $pdo,array $user,int $branch,int $id): array {
    $inv=sale_row($pdo,'SELECT * FROM sales_invoices WHERE branch_id=? AND id=? AND document_type=4 AND status=2 AND (dispatched_at IS NOT NULL OR driver_employee_id IS NOT NULL) FOR UPDATE',[$branch,$id]);
    if(!$inv)sale_fail('Dispatched Final Invoice not found. Refresh the list.',404);
    if(!sale_line_allowed($pdo,$user,$branch,(int)$inv['line_id']))sale_fail('Unauthorized distribution line.',403);
    return $inv;
}
function sale_dispatch_latest(PDO $pdo,int $branch,array $inv,bool $seed=false): array {
    $row=sale_row($pdo,'SELECT * FROM sales_dispatch_attempts WHERE branch_id=? AND sales_invoice_id=? ORDER BY attempt_no DESC LIMIT 1 FOR UPDATE',[$branch,(int)$inv['id']]);
    if($row)return $row;
    $outcome=(int)$inv['dispatch_status']===2?1:0;
    if($seed)$pdo->prepare('INSERT INTO sales_dispatch_attempts (branch_id,sales_invoice_id,attempt_no,dispatched_at,delivery_status) VALUES (?,?,1,?,?)')->execute([$branch,(int)$inv['id'],$inv['dispatched_at'],$outcome]);
    return ['attempt_no'=>1,'delivery_status'=>$outcome,'dispatched_at'=>$inv['dispatched_at'],'next_dispatch_date'=>null];
}
function sale_dispatch_write_permissions(PDO $pdo): void {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_VIEW);require_permission('sales-dispatch.php',ACTION_POST);sale_permission(ACTION_VIEW);sale_permission(ACTION_POST);sale_need('final_invoice');
}

/** Recover older conversions only when audit provenance and original line copies agree. */
function sale_dispatch_recover_legacy(PDO $pdo,int $branch,int $user,array $inv): array {
    $id=(int)$inv['id'];
    $events=sale_rows($pdo,"SELECT new_data FROM audit_logs WHERE branch_id=? AND record_id=? AND new_data LIKE '%sales_order_final_invoice_generated%' ORDER BY id DESC LIMIT 20",[$branch,$id]);
    $event=null;foreach($events as $e){$v=json_decode((string)$e['new_data'],true);if(is_array($v)&&($v['event']??'')==='sales_order_final_invoice_generated'&&($v['invoice_number']??'')===$inv['document_no']){$event=$v;break;}}
    $ids=$event['source_order_ids']??[];$numbers=$event['source_order_numbers']??[];
    if(!$event||!is_array($ids)||!is_array($numbers)||count($ids)!==count($numbers)||!$ids||(int)$ids[0]!==$id||!empty($event['separate_invoice']))sale_fail('Original Sales Bill history cannot be verified. Contact an administrator for reconciliation.',409);
    $oldNo=(string)$numbers[0];$oldDate=sale_date($event['first_sales_bill_original_date']??'','original Sales Bill date');
    if($oldNo===''||$oldNo!==($event['first_sales_bill_original_no']??'')||sale_row($pdo,'SELECT id FROM sales_invoices WHERE branch_id=? AND document_type=3 AND document_no=? FOR UPDATE',[$branch,$oldNo]))sale_fail('Original Sales Bill number is missing or already in use. Reconcile manually.',409);
    $children=sale_rows($pdo,'SELECT * FROM sales_invoices WHERE branch_id=? AND source_invoice_id=? ORDER BY id FOR UPDATE',[$branch,$id]);
    if(array_map('intval',array_column($children,'id'))!==array_map('intval',array_slice($ids,1)))sale_fail('Original consolidated orders do not match audit history. Reconcile manually.',409);
    $lines=sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id FOR UPDATE',[$id]);
    if(count($lines)!==(int)($event['items']??0)||abs((float)$event['amount']-(float)$inv['grand_total'])>.005)sale_fail('Original invoice items or totals have changed. Reconcile manually.',409);
    $suffix=[];$otherTotal=0.;$otherRound=0.;
    foreach($children as $i=>$bill){
        if((int)$bill['status']!==4||(int)$bill['document_type']!==3||(string)$bill['document_no']!==(string)$numbers[$i+1]||(int)$bill['customer_id']!==(int)$inv['customer_id']||(int)$bill['line_id']!==(int)$inv['line_id'])sale_fail('A linked Sales Bill has changed. Reconcile manually.',409);
        $childLines=sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id FOR UPDATE',[(int)$bill['id']]);
        if(!$childLines)sale_fail('A linked Sales Bill has no items.',409);
        foreach($childLines as $it)$suffix[]=$it;
        $otherTotal+=(float)$bill['grand_total'];$otherRound+=(float)$bill['round_off'];
    }
    $firstCount=count($lines)-count($suffix);if($firstCount<1)sale_fail('Cannot identify original first Sales Bill items.',409);
    $map=[];foreach($suffix as $i=>$it)$map[(int)$it['id']]=(int)$lines[$firstCount+$i]['id'];
    foreach($suffix as $i=>$it){$copy=$lines[$firstCount+$i];$parent=$it['parent_item_id']===null?null:($map[(int)$it['parent_item_id']]??-1);if(($copy['parent_item_id']===null?null:(int)$copy['parent_item_id'])!==$parent)sale_fail('Copied promotion parent does not match the original order.',409);foreach($it as $k=>$v){if(in_array($k,['id','sales_invoice_id','parent_item_id'],true))continue;if((string)$copy[$k]!== (string)$v)sale_fail('Copied order items differ from the original Sales Bill. Reconcile manually.',409);}}
    $firstLines=array_slice($lines,0,$firstCount);$round=sale_money((float)$inv['round_off']-$otherRound);$total=sale_money((float)$inv['grand_total']-$otherTotal);$net=0.;$discount=0.;
    foreach($firstLines as $it){$net+=(float)$it['taxable_amount']+(float)$it['cgst_amount']+(float)$it['sgst_amount']+(float)$it['igst_amount'];$discount+=(float)$it['overall_discount_amount'];}
    if(abs(sale_money($net+$round)-$total)>.005||$total<0)sale_fail('Reconstructed Sales Bill amount does not reconcile.',409);
    $q=$pdo->prepare('INSERT INTO sales_invoices (branch_id,document_type,document_no,document_date,reference_no,customer_id,line_id,sales_type_id,salesman_id,customer_name,customer_gstin,customer_address,customer_state_code,branch_state_code,tax_mode,overall_discount_type,overall_discount_value,round_off,grand_total,status,dispatch_status,created_by,salesperson_user_id) SELECT branch_id,3,?,?,?,customer_id,line_id,sales_type_id,salesman_id,customer_name,customer_gstin,customer_address,customer_state_code,branch_state_code,tax_mode,2,?,?,?,4,0,created_by,salesperson_user_id FROM sales_invoices WHERE branch_id=? AND id=?');
    $q->execute([$oldNo,$oldDate,($event['first_sales_bill_original_reference']??'')?:null,round($discount,4),$round,$total,$branch,$id]);$newBill=(int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE sales_invoices SET source_invoice_id=? WHERE branch_id=? AND id=?')->execute([$id,$branch,$newBill]);
    $clone=$pdo->prepare('INSERT INTO sales_invoice_items(sales_invoice_id,product_id,batch_id,parent_item_id,is_free_item,product_name,hsn_code,primary_unit_id,secondary_unit_id,secondary_conversion,primary_qty,secondary_qty,rate_unit_id,rate,discount_type,discount_value,promotion_discount_amount,overall_discount_amount,sale_tax_type,gst_rate,taxable_amount,cgst_amount,sgst_amount,igst_amount,input_primary_qty,input_secondary_qty,quantity_mode) SELECT ?,product_id,batch_id,NULL,is_free_item,product_name,hsn_code,primary_unit_id,secondary_unit_id,secondary_conversion,primary_qty,secondary_qty,rate_unit_id,rate,discount_type,discount_value,promotion_discount_amount,overall_discount_amount,sale_tax_type,gst_rate,taxable_amount,cgst_amount,sgst_amount,igst_amount,input_primary_qty,input_secondary_qty,quantity_mode FROM sales_invoice_items WHERE id=? AND sales_invoice_id=?');
    $parents=[];foreach($firstLines as $it){$clone->execute([$newBill,(int)$it['id'],$id]);if($clone->rowCount()!==1)sale_fail('Cannot recover original item.',409);$parents[(int)$it['id']]=(int)$pdo->lastInsertId();}
    foreach($firstLines as $it)if($it['parent_item_id']!==null){$parent=$parents[(int)$it['parent_item_id']]??null;if(!$parent)sale_fail('Original order has an unresolved promotional parent.',409);$pdo->prepare('UPDATE sales_invoice_items SET parent_item_id=? WHERE id=? AND sales_invoice_id=?')->execute([$parent,$parents[(int)$it['id']],$newBill]);}
    sale_coupon_snapshot($pdo,$branch,$user,$newBill,sale_saved_coupon($pdo,$branch,$id),ACTION_POST);
    $restored=array_merge([$newBill],array_map('intval',array_column($children,'id')));
    $q=$pdo->prepare('INSERT INTO sales_dispatch_order_links(branch_id,final_invoice_id,sales_bill_id) VALUES (?,?,?)');foreach($restored as $bid)$q->execute([$branch,$id,$bid]);
    sale_history_event($pdo,$branch,$user,$id,ACTION_POST,['event'=>'legacy_dispatch_order_recovered','original_order_number'=>$oldNo,'restored_bill_id'=>$newBill]);
    return $restored;
}
/** Controlled cancellation: preserve invoice and lines, reverse original stock once, restore orders. */
function sale_dispatch_restore_orders(PDO $pdo,array $user,int $branch,array $inv,?string $next): array {
    if(!sale_dispatch_reverse_allowed($user))sale_fail('Not Delivered reversal requires Sales Bill access and Sales List cancellation permission.',403);
    $id=(int)$inv['id'];$uid=(int)$user['id'];$customer=(int)$inv['customer_id'];
    if(!str_starts_with((string)$inv['reference_no'],'Orders: '))sale_fail('Only Final Invoices generated from Sales Bills can be returned to Dispatch Orders.',409);
    // Do not release, refund or change any receipt or return automatically.
    $cust=sale_customer($pdo,$branch,$customer,true);
    if(sale_row($pdo,'SELECT id FROM customer_transaction_allocations WHERE branch_id=? AND target_type=2 AND target_id=? AND status=1 LIMIT 1 FOR UPDATE',[$branch,$id]))sale_fail('Invoice has payment/credit allocations. Reconcile or reverse them before marking Not Delivered.',409);
    if(sale_row($pdo,'SELECT id FROM sales_returns WHERE branch_id=? AND sales_invoice_id=? LIMIT 1 FOR UPDATE',[$branch,$id]))sale_fail('Invoice has linked Sales Returns. Reconcile them before reversal.',409);
    if(sale_row($pdo,'SELECT id FROM eway_bills WHERE branch_id=? AND sales_invoice_id=? AND status=1 LIMIT 1 FOR UPDATE',[$branch,$id]))sale_fail('Invoice has an active E-Way Bill. Complete the required cancellation/reconciliation before reversal.',409);
    $links=sale_rows($pdo,'SELECT * FROM sales_dispatch_order_links WHERE branch_id=? AND final_invoice_id=? ORDER BY id FOR UPDATE',[$branch,$id]);
    if(!$links){sale_dispatch_recover_legacy($pdo,$branch,$uid,$inv);$links=sale_rows($pdo,'SELECT * FROM sales_dispatch_order_links WHERE branch_id=? AND final_invoice_id=? ORDER BY id FOR UPDATE',[$branch,$id]);}
    if(!$links)sale_fail('No verifiable source orders for this invoice.',409);
    $billIds=[];$billNumbers=[];$sum=0.;
    foreach($links as $link){if($link['restored_at']!==null)sale_fail('Orders have already been restored.',409);$bill=sale_row($pdo,'SELECT * FROM sales_invoices WHERE branch_id=? AND id=? FOR UPDATE',[$branch,(int)$link['sales_bill_id']]);if(!$bill||(int)$bill['document_type']!==3||(int)$bill['status']!==4||(int)$bill['source_invoice_id']!==$id||(int)$bill['customer_id']!==$customer||(int)$bill['line_id']!==(int)$inv['line_id'])sale_fail('A linked Sales Bill is no longer valid for reversal.',409);$billIds[]=(int)$bill['id'];$billNumbers[]=$bill['document_no'];$sum+=(float)$bill['grand_total'];}
    if(abs(sale_money($sum)-(float)$inv['grand_total'])>.005)sale_fail('Source order totals do not match invoice.',409);
    $actual=sale_rows($pdo,'SELECT id FROM sales_invoices WHERE branch_id=? AND source_invoice_id=? ORDER BY id FOR UPDATE',[$branch,$id]);$actualIds=array_map('intval',array_column($actual,'id'));$expected=$billIds;sort($expected,SORT_NUMERIC);if($actualIds!==$expected)sale_fail('Unexpected linked documents exist. Reconcile before reversal.',409);
    sale_promo_reverse($pdo,$branch,$id); // blocks used cashback
    sale_reverse_issued($pdo,$branch,$uid,$id,false); // original batch and opening attribution
    $q=$pdo->prepare('UPDATE sales_invoices SET status=3,updated_at=NOW() WHERE branch_id=? AND id=? AND document_type=4 AND status=2');$q->execute([$branch,$id]);if($q->rowCount()!==1)sale_fail('Invoice was already cancelled.',409);
    $q=$pdo->prepare('UPDATE sales_invoices SET status=1,source_invoice_id=NULL,final_invoice_id=NULL,dispatch_status=0,dispatched_at=NULL,driver_employee_id=NULL,updated_at=NOW() WHERE branch_id=? AND id=? AND document_type=3 AND status=4 AND source_invoice_id=?');foreach($billIds as $bid){$q->execute([$branch,$bid,$id]);if($q->rowCount()!==1)sale_fail('Linked order changed during reversal.',409);}
    $pdo->prepare('UPDATE sales_dispatch_order_links SET restored_at=NOW(),next_dispatch_date=? WHERE branch_id=? AND final_invoice_id=? AND restored_at IS NULL')->execute([$next,$branch,$id]);
    sale_history_event($pdo,$branch,$uid,$id,4,['event'=>'dispatch_invoice_cancelled_orders_restored','cancelled_invoice_no'=>$inv['document_no'],'source_order_ids'=>$billIds,'source_order_numbers'=>$billNumbers,'next_dispatch_date'=>$next,'stock_reversed'=>true]);
    return $billNumbers;
}

function sale_dispatch_delivery(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_write_permissions($pdo);
    $id=sale_id($body['ref']??null,'sales_invoice');
    $attempt=filter_var($body['attempt_no']??null,FILTER_VALIDATE_INT);
    $status=$body['delivery_status']??null;
    if(!$attempt||$attempt<1||!in_array($status,[1,2,'1','2'],true))sale_fail('Invalid delivery outcome or attempt. Refresh the page.');
    $status=(int)$status; // 1=Not Delivered (failed), 2=Delivered (request values)
    $reason=trim((string)($body['failure_reason']??''));$remarks=trim((string)($body['remarks']??''));
    $next=trim((string)($body['next_dispatch_date']??''));
    if($status===1){
        if(($body['goods_returned_confirmed']??false)!==true)sale_fail('Confirm that all goods have physically returned and required tax document reconciliation has been addressed.');
        if(!in_array($reason,['Shop Closed','Customer Unavailable','Customer Requested Another Day','Vehicle Issue','Other'],true))sale_fail('Select a non-delivery reason.');
        if($reason==='Other'&&$remarks==='')sale_fail('Enter remarks for Other reason.');
        if($next!==''){$next=sale_date($next,'next dispatch date');if($next<date('Y-m-d'))sale_fail('Next dispatch date cannot be in the past.');}
    }else{$reason='';$next='';}
    if(mb_strlen($remarks,'UTF-8')>500)sale_fail('Remarks must not exceed 500 characters.');
    sale_batch_require_transactions($pdo);$pdo->beginTransaction();
    try{
        sale_branch($pdo,$branch,true);
        $inv=sale_dispatch_locked_invoice($pdo,$user,$branch,$id);
        $latest=sale_dispatch_latest($pdo,$branch,$inv,true);
        if((int)$latest['attempt_no']!==$attempt||!in_array((int)$latest['delivery_status'],$status===1?[0,2]:[0],true))sale_fail('This attempt is already closed or has changed. Refresh the list.',409);
        $wasFailed=(int)$latest['delivery_status']===2;
        $restored=$status===1?sale_dispatch_restore_orders($pdo,$user,$branch,$inv,$next?:null):[];
        $outcome=$status===2?1:2;
        $q=$pdo->prepare('UPDATE sales_dispatch_attempts SET delivery_status=?,failure_reason=?,remarks=?,next_dispatch_date=?,completed_at=COALESCE(completed_at,NOW()),updated_by=? WHERE branch_id=? AND sales_invoice_id=? AND attempt_no=? AND delivery_status=?');
        $q->execute([$outcome,$reason?:null,$remarks?:null,$next?:null,(int)$user['id'],$branch,$id,$attempt,$wasFailed?2:0]);
        if(!$wasFailed&&$q->rowCount()!==1)sale_fail('Attempt has changed. Refresh the list.',409);
        $pdo->prepare('UPDATE sales_invoices SET dispatch_status=?,updated_at=NOW() WHERE branch_id=? AND id=?')->execute([$status,$branch,$id]);
        sale_history_event($pdo,$branch,(int)$user['id'],$id,ACTION_POST,['event'=>'dispatch_attempt_closed','attempt_no'=>$attempt,'delivery_outcome'=>$outcome,'failure_reason'=>$reason,'next_dispatch_date'=>$next,'goods_returned_confirmed'=>$status===1,'previous_failed_attempt'=>$wasFailed?['failure_reason'=>$latest['failure_reason']??null,'remarks'=>$latest['remarks']??null,'next_dispatch_date'=>$latest['next_dispatch_date']??null]:null]);
        $pdo->commit();return ['dispatch_status'=>$status,'delivery_outcome'=>$outcome,'document_no'=>$inv['document_no'],'restored_orders'=>$restored];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function sale_dispatch_retry(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_write_permissions($pdo);
    sale_fail('Direct re-dispatch is disabled. Restore Not Delivered orders, then generate a new Final Invoice.',409);
}
function sale_dispatch_attempt_history(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
    $id=sale_id($body['ref']??null,'sales_invoice');
    $inv=sale_row($pdo,'SELECT id,document_no,line_id,dispatch_status,dispatched_at FROM sales_invoices WHERE branch_id=? AND id=? AND document_type=4 AND status IN (2,3) AND (dispatched_at IS NOT NULL OR driver_employee_id IS NOT NULL)',[$branch,$id]);
    if(!$inv)sale_fail('Dispatched invoice not found.',404);
    if(!sale_line_allowed($pdo,$user,$branch,(int)$inv['line_id']))sale_fail('Unauthorized distribution line.',403);
    $rows=sale_rows($pdo,'SELECT a.attempt_no,a.dispatched_at,a.delivery_status,a.failure_reason,a.remarks,a.next_dispatch_date,a.completed_at,i.document_no FROM sales_dispatch_attempts a JOIN sales_invoices i ON i.id=a.sales_invoice_id AND i.branch_id=a.branch_id WHERE a.branch_id=? AND i.line_id=? AND (i.id=? OR EXISTS(SELECT 1 FROM sales_dispatch_order_links l JOIN sales_dispatch_order_links origin ON origin.branch_id=l.branch_id AND origin.sales_bill_id=l.sales_bill_id WHERE l.branch_id=a.branch_id AND l.final_invoice_id=i.id AND origin.final_invoice_id=?)) ORDER BY a.dispatched_at,a.id',[$branch,(int)$inv['line_id'],$id,$id]);
    if(!$rows)$rows=[['attempt_no'=>1,'dispatched_at'=>$inv['dispatched_at'],'delivery_status'=>(int)$inv['dispatch_status']===2?1:0,'legacy'=>true]];
    return ['rows'=>$rows,'document_no'=>$inv['document_no'],'can_print'=>!empty(sale_caps()['print'])];
}

function sale_dispatch_masters(PDO $pdo,array $user,int $branch): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
    $lines=sale_available_lines($pdo,$user,$branch);
    $where=sale_line_scope_sql($pdo,$user,$branch,'c.line_id');
    $customers=sale_rows($pdo,'SELECT c.id,c.customer_name,c.customer_code,c.line_id FROM customers c WHERE c.branch_id=? AND c.status=1 AND '.$where.' ORDER BY c.customer_name,c.id',[$branch]);
    foreach($customers as &$c){$c['ref']=encryptReference('customer',(int)$c['id']);unset($c['id']);}unset($c);
    $scope=sale_line_policy($pdo,$user,$branch);
    $driverWhere=$scope['all']?'1=1':($scope['line_id']>0?'(e.line_id IS NULL OR e.line_id=?)':'1=0');
    $args=[$branch];if(!$scope['all']&&$scope['line_id']>0)$args[]=$scope['line_id'];
    $employees=sale_rows($pdo,'SELECT e.id,e.employee_code,e.name,e.line_id FROM employees e
         INNER JOIN users u ON u.id=e.user_id AND u.branch_id=e.branch_id AND u.status=1
         WHERE e.branch_id=? AND e.status=1 AND '.$driverWhere.' ORDER BY e.name,e.id',$args);
    foreach($employees as &$e){$e['ref']=encryptReference('employee',(int)$e['id']);unset($e['id']);}unset($e);
    return ['lines'=>$lines,'customers'=>$customers,'drivers'=>$employees,
      'can_generate'=>!empty(sale_caps()['post'])&&!empty(sale_caps()['final_invoice'])];
}
/** Replay source Sales Bill scheme rules so cashback and gifts cannot be dropped.
 * If the promotion was edited since order issue, block rather than silently
 * altering agreed order prices. Only saved offers are posted exactly once.
 */
function sale_dispatch_source_promotions(PDO $pdo,int $branch,array $bill,array $source): array {
    $paid=[];$paidIds=[];$actualGifts=[];
    foreach($source as $line){
        $p=sale_product($pdo,$branch,(int)$line['product_id']);
        $cv=max(1.,(float)$line['secondary_conversion']);
        $quantity=round((float)$line['primary_qty']*$cv+(float)$line['secondary_qty'],3);
        if((int)$line['is_free_item']===1){
            $pid=(int)$line['product_id'];
            $actualGifts[$pid]=round(($actualGifts[$pid]??0.)+$quantity,3);
            continue;
        }
        $gross=sale_money(((float)$line['primary_qty']+(float)$line['secondary_qty']/$cv)*(float)$line['rate']);
        $discountType=(int)$line['discount_type'];$value=(float)$line['discount_value'];
        $discount=sale_money(min($gross,$discountType===1?$gross*$value/100:$value));
        $paid[]=['product'=>$p,'product_id'=>(int)$line['product_id'],'stock_qty'=>$quantity,
                 'base'=>sale_money($gross-$discount),'batch_price_group'=>(int)$line['batch_price_group']];
        $paidIds[]=(int)$line['id'];
    }
    $promo=sale_batch_promo_eval($pdo,$branch,(string)$bill['document_date'],(int)$bill['sales_type_id'],
         $paid,sale_saved_coupon($pdo,$branch,(int)$bill['id']));
    foreach($source as $line){
        if((int)$line['is_free_item']===1)continue;
        $index=array_search((int)$line['id'],$paidIds,true);
        if($index===false || abs((float)$line['promotion_discount_amount']-(float)($promo['discounts'][$index]??0.))>.02)
            sale_fail('scheme rules changed for Sales Bill '.$bill['document_no'].'. Review the original order before invoicing.',409);
    }
    $wantedGifts=[];
    foreach($promo['gifts'] as $g){
        $p=sale_product($pdo,$branch,(int)$g['product_id']);
        $count=(float)$g['count'];
        $quantity=($g['basis']==='SECONDARY')?$count:$count*max(1.,(float)($p['secondary_conversion']??1));
        $pid=(int)$g['product_id'];
        $wantedGifts[$pid]=round(($wantedGifts[$pid]??0)+$quantity,3);
    }
    if(count($wantedGifts)!==count($actualGifts))
        sale_fail('Saved free gifts have changed for Sales Bill '.$bill['document_no'].'. Review it in Sales Billing.',409);
    foreach($wantedGifts as $pid=>$qty){
        if(abs($qty-($actualGifts[$pid]??0))>.001)
            sale_fail('Free gift quantities changed for Sales Bill '.$bill['document_no'].'. Review it before invoicing.',409);
    }
    return ['promo'=>$promo,'paid_ids'=>$paidIds];
}
/** Return selected orders under the SAME row/branch locks used when posting. */
function sale_dispatch_post(PDO $pdo,array $user,int $branch,array $body): array {
    sale_dispatch_schema($pdo);require_permission('sales-dispatch.php',ACTION_POST);sale_permission(ACTION_POST);sale_need('final_invoice');
    $refs=$body['orders']??null;
    if(!is_array($refs)||count($refs)<1||count($refs)>100)sale_fail('Select 1–100 pending Sales Bills.');
    $ids=[];
    foreach($refs as $ref){$id=sale_id($ref,'sales_invoice');if(in_array($id,$ids,true))sale_fail('Duplicate Sales Bill selected.');$ids[]=$id;}
    sort($ids,SORT_NUMERIC);
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    sale_batch_require_transactions($pdo);$pdo->beginTransaction();
    try {
        // Branch row is the numbering/dispatch mutex: concurrent dispatch clicks
        // cannot race against Sales' existing numbering transaction.
        $br=sale_branch($pdo,$branch,true);
        $placeholders=implode(',',array_fill(0,count($ids),'?'));
        $rows=sale_rows($pdo,"SELECT * FROM sales_invoices WHERE branch_id=? AND id IN ($placeholders) ORDER BY id FOR UPDATE",array_merge([$branch],$ids));
        if(count($rows)!==count($ids))sale_fail('An order no longer exists in this branch. Refresh the list.',409);
        $first=$rows[0];$customer=(int)$first['customer_id'];$line=(int)$first['line_id'];
        if($customer<1||$line<1||!sale_line_allowed($pdo,$user,$branch,$line))sale_fail('Orders are outside your permitted Line.',403);
        $cust=sale_customer($pdo,$branch,$customer,true);
        $creditBefore=sale_customer_credit_status($pdo,$branch,$customer,$cust);
        sale_require_no_overdue_customer_invoice($pdo,$branch,$customer,$cust);
        if(strpos((string)($cust['customer_code']??''),'WALKIN-L')===0)
            sale_fail('Walk-in Sales require full payment. Use normal Sales Billing for Walk-in invoices.',409);
        if((int)$cust['line_id']!==$line)sale_fail('Customer Line changed; correct Sales Bills first.',409);
        $tax=(int)$first['tax_mode'];$type=(int)$first['sales_type_id'];
        if($tax===0)sale_need('gst_toggle');
        $billIds=[];$billNumbers=[];$items=[];$promoByBill=[];$sum=0.;$round=0.;$overall=0.;
        foreach($rows as $bill){
            if((int)$bill['document_type']!==3||(int)$bill['status']!==1||$bill['source_invoice_id']!==null)
                sale_fail('An order has already been invoiced or is not issued. Reload pending Sales Bills.',409);
            $schedule=sale_row($pdo,'SELECT next_dispatch_date FROM sales_dispatch_order_links WHERE branch_id=? AND sales_bill_id=? AND restored_at IS NOT NULL ORDER BY id DESC LIMIT 1',[$branch,(int)$bill['id']]);
            if(!empty($schedule['next_dispatch_date'])&&$schedule['next_dispatch_date']>$today)sale_fail('Sales Bill '.$bill['document_no'].' is scheduled for '.$schedule['next_dispatch_date'].'.',409);
            if((int)$bill['customer_id']!==$customer||(int)$bill['line_id']!==$line||(int)$bill['tax_mode']!==$tax||(int)$bill['sales_type_id']!==$type)
                sale_fail('Combine only orders of the same Customer, Line, Sales Type and GST mode.',422);
            if((int)($bill['salesperson_user_id']??$bill['created_by'])!==(int)($first['salesperson_user_id']??$first['created_by']))
                sale_fail('Combine Sales Bills belonging to the same salesperson. Different salespeople need separate invoices.',422);
            if(sale_state_snapshot($bill['customer_state_code'])!==sale_state_snapshot($first['customer_state_code']) || sale_state_snapshot($bill['branch_state_code'])!==sale_state_snapshot($first['branch_state_code']))
                sale_fail('Selected orders have differing GST State snapshots. Generate separate invoices.',422);
            if((int)$tax===1 && (sale_state_snapshot($cust['state_code'])===null || sale_state_snapshot($br['state_code'])===null || sale_state_snapshot($bill['customer_state_code'])!==sale_state_snapshot($cust['state_code']) || sale_state_snapshot($bill['branch_state_code'])!==sale_state_snapshot($br['state_code'])))
                sale_fail('GST State data has changed. Update the Sales Bills before invoicing.',409);
            $allocation=sale_row($pdo,'SELECT id FROM customer_transaction_allocations WHERE branch_id=? AND target_type=2 AND target_id=? AND status=1 LIMIT 1',[$branch,(int)$bill['id']]);
            if($allocation)sale_fail('A Sales Bill already has a settlement. Reconcile before consolidation.',409);
            $original=sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id FOR UPDATE',[(int)$bill['id']]);
            if(!$original)sale_fail('Sales Bill '.$bill['document_no'].' has no items.',409);
            $promoByBill[(int)$bill['id']]=sale_dispatch_source_promotions($pdo,$branch,$bill,$original);
            $lineTotal=0.;
            foreach($original as $it){
                $lineTotal+=(float)$it['taxable_amount']+(float)$it['cgst_amount']+(float)$it['sgst_amount']+(float)$it['igst_amount'];
                $overall+=(float)$it['overall_discount_amount'];
                $items[]=['order_id'=>(int)$bill['id'],'data'=>$it];
            }
            if(abs(sale_money($lineTotal+(float)$bill['round_off'])-(float)$bill['grand_total'])>.05)
                sale_fail('Saved totals are inconsistent for '.$bill['document_no'].'. Correct the Sales Bill before invoicing.',409);
            $sum+=(float)$bill['grand_total'];$round+=(float)$bill['round_off'];
            $billIds[]=(int)$bill['id'];$billNumbers[]=(string)$bill['document_no'];
        }
        if(count($items)>150)sale_fail('Selected Sales Bills exceed 150 invoice items. Process fewer orders.',422);
        // Stock batches and today's tax master must be usable. Original snapshots
        // remain authoritative for amounts; never silently reprice the order.
        $productCache=[];
        foreach($items as $t){
            $it=$t['data'];$pid=(int)$it['product_id'];
            if(!isset($productCache[$pid]))$productCache[$pid]=sale_product($pdo,$branch,$pid);
            $p=$productCache[$pid];
            if($tax===1 && abs((float)($p['hsn_gst_rate']??0)-(float)$it['gst_rate'])>.001 && (int)$it['is_free_item']===0)
                sale_fail('GST rate changed for '.$p['product_name'].'. Update the Sales Bill before invoicing.',409);
            $qty=round((float)$it['primary_qty']*max(1.,(float)$it['secondary_conversion'])+(float)$it['secondary_qty'],3);
            if($qty<=0)sale_fail('A Sales Bill has invalid product quantity.',409);
        }
        $newTotal=sale_money($sum);$rounded=sale_money($round);
        $invoiceNo=sale_seq($pdo,$branch,4,$today);
        // Keep the original Sales Bills and the new legal invoice as independent records.
        $previousNumber=(string)$first['document_no'];
        $reference=substr('Orders: '.implode(', ',$billNumbers),0,100);
        $insert=$pdo->prepare('INSERT INTO sales_invoices
          (branch_id,document_type,document_no,document_date,reference_no,customer_id,line_id,sales_type_id,salesman_id,customer_name,customer_gstin,customer_address,customer_state_code,branch_state_code,due_date,tax_mode,overall_discount_type,overall_discount_value,round_off,grand_total,status,dispatch_status,created_by,salesperson_user_id)
          VALUES (?,4,?,?,?,?,?,?,?,?,?,?,?,?,DATE_ADD(?,INTERVAL ? DAY),?,2,?,?,?,2,0,?,?)');
        $insert->execute([$branch,$invoiceNo,$today,$reference,$customer,$line,$type,$first['salesman_id'],$cust['customer_name'],$cust['gstin']?:null,$first['customer_address'],sale_state_snapshot($cust['state_code']),sale_state_snapshot($br['state_code']),$today,max(0,(int)$cust['credit_days']),$tax,round($overall,4),$rounded,$newTotal,(int)$user['id'],(int)($first['salesperson_user_id']??$first['created_by'])]);
        $newInvoice=(int)$pdo->lastInsertId();
        // Clone every line; the original order lines and parent/free-item relationships remain intact.
        $clone=$pdo->prepare('INSERT INTO sales_invoice_items(sales_invoice_id,product_id,batch_id,parent_item_id,is_free_item,product_name,hsn_code,primary_unit_id,secondary_unit_id,
          secondary_conversion,primary_qty,secondary_qty,rate_unit_id,rate,discount_type,discount_value,promotion_discount_amount,overall_discount_amount,
          sale_tax_type,gst_rate,taxable_amount,cgst_amount,sgst_amount,igst_amount,input_primary_qty,input_secondary_qty,quantity_mode,batch_price_group)
          SELECT ?,product_id,batch_id,NULL,is_free_item,product_name,hsn_code,primary_unit_id,secondary_unit_id,
          secondary_conversion,primary_qty,secondary_qty,rate_unit_id,rate,discount_type,discount_value,promotion_discount_amount,overall_discount_amount,
          sale_tax_type,gst_rate,taxable_amount,cgst_amount,sgst_amount,igst_amount,input_primary_qty,input_secondary_qty,quantity_mode,?
          FROM sales_invoice_items WHERE id=? AND sales_invoice_id=?');
        $itemMapping=[];$saved=[];$dispatchGroups=[];
        foreach($items as $t){
            $it=$t['data'];$sourceOrder=(int)$t['order_id'];
            $group=(int)$it['batch_price_group'];$newGroup=0;
            if($group>0){$key=$sourceOrder.':'.$group;if(!isset($dispatchGroups[$key]))$dispatchGroups[$key]=count($dispatchGroups)+1;$newGroup=$dispatchGroups[$key];}
            $clone->execute([$newInvoice,$newGroup,(int)$it['id'],$sourceOrder]);
            if($clone->rowCount()!==1)sale_fail('Order item changed during dispatch. Retry.',409);
            $destItem=(int)$pdo->lastInsertId();
            $itemMapping[(int)$it['id']]=$destItem;
            $saved[]=['source'=>$it,'new_id'=>$destItem,'source_order'=>$sourceOrder];
        }
        foreach($saved as $r){
            // Every cloned free item needs its new parent ID.
            $it=$r['source'];
            if($it['parent_item_id']!==null){
                $parent=$itemMapping[(int)$it['parent_item_id']]??null;
                if(!$parent)sale_fail('Promotional free item has a missing parent. Correct this Sales Bill.',409);
                $pdo->prepare('UPDATE sales_invoice_items SET parent_item_id=? WHERE id=? AND sales_invoice_id=?')
                    ->execute([$parent,$r['new_id'],$newInvoice]);
            }
        }
        foreach($saved as $r){
            $it=$r['source'];$pid=(int)$it['product_id'];
            sale_stock_out($pdo,$branch,(int)$user['id'],$newInvoice,(int)$r['new_id'],[
                'product'=>$productCache[$pid],'product_id'=>$pid,
                'batch_id'=>$it['batch_id']===null?null:(int)$it['batch_id'],
                'batch_price_group'=>(int)$it['batch_price_group'],'batch_sales_type'=>$type,'rate'=>(float)$it['rate'],
                'stock_qty'=>round((float)$it['primary_qty']*max(1.,(float)$it['secondary_conversion'])+(float)$it['secondary_qty'],3)
            ],$today);
        }
        // Write official scheme applications and any cashback from EACH original
        // Sales Bill, but associate them with the one posted Final Invoice.
        // Replaying previously-issued snapshots prevents free gifts/cashback loss.
        foreach($promoByBill as $bid=>$info){
            $destIds=[];
            foreach($info['paid_ids'] as $srcId){
                if(!isset($itemMapping[$srcId]))sale_fail('Promotion source item link is missing.',409);
                $destIds[]=$itemMapping[$srcId];
            }
            $billIndex=array_search((int)$bid,$billIds,true);
            if($billIndex===false) sale_fail('Invalid promotion source order.',409);
            $sourceBill=$rows[$billIndex];
            if($info['promo']['total_discount']>0 || $info['promo']['gifts'] || $info['promo']['cashback']>0){
                sale_need('apply_discount');sale_need('promotion_discount');
            }
            sale_promo_record($pdo,$branch,$newInvoice,$customer,$today,(int)$user['id'],
                $info['promo'],$destIds,true);
        }
        $change=$pdo->prepare('UPDATE sales_invoices SET status=4,source_invoice_id=?,updated_at=NOW()
          WHERE branch_id=? AND id=? AND document_type=3 AND status=1 AND source_invoice_id IS NULL');
        $link=$pdo->prepare('INSERT INTO sales_dispatch_order_links(branch_id,final_invoice_id,sales_bill_id) VALUES (?,?,?)');
        foreach($billIds as $bid){
            $change->execute([$newInvoice,$branch,$bid]);
            if($change->rowCount()!==1)sale_fail('Order was concurrently invoiced. Try again.',409);
            $link->execute([$branch,$newInvoice,$bid]);
        }
        sale_save_tax_choice($pdo,$branch,(int)$user['id'],$newInvoice,
           ['tax_mode'=>$tax,'gst_supply_type'=>$tax===1?(sale_state_snapshot($br['state_code'])===sale_state_snapshot($cust['state_code'])?1:2):null],$cust,$br,ACTION_POST);
        sale_require_credit_limit_not_increased($pdo,$branch,$customer,$cust,$creditBefore);
        // Full order/driver provenance in existing audit_logs (no extra table).
        sale_history_event($pdo,$branch,(int)$user['id'],$newInvoice,ACTION_POST,[
           'event'=>'sales_order_final_invoice_generated','separate_invoice'=>true,'source_order_ids'=>$billIds,'source_order_numbers'=>$billNumbers,'first_sales_bill_original_no'=>$previousNumber,'first_sales_bill_original_date'=>(string)$first['document_date'],'first_sales_bill_original_reference'=>(string)($first['reference_no']??''),
           'invoice_number'=>$invoiceNo,'invoice_date'=>$today,
           'amount'=>$newTotal,'items'=>count($saved)]);
        $pdo->commit();
        try{sale_audit($user,ACTION_POST,$newInvoice,'dispatch_orders');}catch(Throwable $e){error_log('Dispatch supplementary audit failed: '.$e->getMessage());}
        return ['ref'=>encryptReference('sales_invoice',$newInvoice),'invoice_no'=>$invoiceNo,
          'invoice_date'=>$today,'amount'=>$newTotal,'orders'=>count($rows),'ready_for_dispatch'=>true];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Profit is sensitive commercial information. Existing Product-wise Report VIEW is
 * the single entitlement for revealing acquisition costs in the Sales screen. */
function sale_profit_allowed(array $u,string $path): bool {
    $s=db()->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');
    $s->execute([$path]);$menu=$s->fetch(PDO::FETCH_ASSOC);
    return $menu && in_array(ACTION_VIEW,effective_actions_for_menu($u,$menu),true);
}
/** Profit uses only the current server allocation and verified acquisition costs.
 * Unavailable provenance or deferred tax never produces a numeric margin. */
function sale_allocated_profit(PDO $pdo,int $branch,array $line,string $date,bool $deferredTax=false): array {
    $net=$deferredTax?null:(float)($line['profit_taxable_override']??$line['tax']['taxable']??0);
    $moves=$line['allocated_moves']??[];$cost=0.;$sources=[];
    $known=!$deferredTax && !empty($moves) && abs(array_sum(array_column($moves,'amount'))-(float)$line['stock_qty'])<.0005;
    if($known)foreach($moves as $m){
        $bid=$m['batch_id']===null?null:(int)$m['batch_id'];
        $unit=sale_issue_unit_cost($pdo,$branch,(int)$line['product_id'],$bid,$date,(float)$m['amount']);
        if($unit===null){$known=false;break;}
        $cost+=(float)$m['amount']*$unit;
        $sources[$bid===null?'Verified legacy purchase cost':(strpos((string)($m['batch_no']??''),'ADJ-')===0?'Confirmed adjustment cost':'Verified purchase lot cost')]=true;
    }
    $cost=$known?sale_money($cost):null;$profit=$known?sale_money($net-$cost):null;
    return ['net'=>$net,'cost'=>$cost,'profit'=>$profit,'estimated'=>false,'verified'=>$known,
        'cost_source'=>$known?implode(' + ',array_keys($sources)):'Purchase cost or allocation unverified',
        'margin'=>$known&&$net>0?sale_money($profit/$net*100):null,
        'markup'=>$known&&$cost>0?sale_money($profit/$cost*100):null];
}
function sale_http(): void {
    $u=sale_user();$branch=(int)$u['branch_id'];$user=(int)$u['id'];$pdo=db();sale_check_schema($pdo);
    $method=request_method();$body=$method==='GET'?$_GET:request_data();$action=strtolower(trim((string)($body['action']??($method==='GET'?'list':'save'))));
    if($method==='GET'){
        if(!in_array($action,['list_permissions','return_list_permissions','list_employees','sales_list','return_list','return_detail','list_lines','list_customers','sales_edit_load','return_edit_load','edit_products','edit_batches'],true))sale_permission(ACTION_VIEW);
        if($action==='dispatch_masters')json_success('Order dispatch masters',sale_dispatch_masters($pdo,$u,$branch));
        if($action==='dispatch_bill_edit_load')json_success('Sales Bill for correction',sale_dispatch_edit_load($pdo,$u,$branch,$body));
        if($action==='dispatch_orders')json_success('Pending Sales Bills',sale_dispatch_read($pdo,$u,$branch,$body));
        if($action==='dispatch_ready')json_success('Final Invoices awaiting dispatch',sale_dispatch_ready($pdo,$u,$branch,$body));
        if($action==='dispatch_invoices')json_success('Dispatched Final Invoices',sale_dispatch_history($pdo,$u,$branch,$body));
        if($action==='dispatch_attempt_history')json_success('Dispatch attempts',sale_dispatch_attempt_history($pdo,$u,$branch,$body));
        if($action==='permissions') json_success('Sales permissions', ['permissions'=>sale_caps(), 'quantity_mode'=>sale_quantity_mode($branch)===1?'on':'off', 'gst_column_mode'=>sale_gst_column_mode($branch), 'show_batch_column'=>sale_batch_column_enabled($branch)?'on':'off']);
        if($action==='profit_access'){
            $access=sale_profit_allowed($u,'product-wise-report.php');
            $brand=sale_profit_allowed($u,'brand-wise-report.php');
            json_success('Profit access', ['allowed'=>$access,'brand_report'=>$brand]);
        }
        if($action==='product_insights'){
            $productId=sale_id($body['product_ref']??null,'product');
            $date=sale_date($body['date']??date('Y-m-d'),'invoice date');
            $saleType=filter_var($body['sales_type_id']??0,FILTER_VALIDATE_INT);
            if($saleType===false || $saleType<0) sale_fail('Invalid Sales Type.');
            // A customer-aware quote must match the same Sales Type and permissions
            // used by promotion preview and posting. No default Master price for type 0.
            if(!empty($body['customer_ref'])){
                $customer=sale_customer($pdo,$branch,sale_id($body['customer_ref'],'customer'));
                if($saleType===0)$saleType=(int)$customer['sales_type_id'];
                if($saleType>0 && $saleType!==(int)$customer['sales_type_id'])sale_need('sales_type_edit');
            }
            if($saleType>0 && !sale_row($pdo,'SELECT id FROM sales_types WHERE id=? AND branch_id=? AND status=1',[$saleType,$branch]))
                sale_fail('Sales Type unavailable.');
            $selectedBatch=sale_optional_id($body['batch_ref']??null,'product_batch');
            json_success('Product stock, schemes, purchase rate and latest MRP',sale_product_insights($pdo,$branch,$productId,$date,(int)$saleType,$selectedBatch));
        }

        if($action==='list_permissions'){
            sale_list_permission('sales-list.php');
            json_success('Sales List permissions',['permissions'=>sale_list_caps('sales-list.php')]);
        }
        if($action==='return_list_permissions'){
            sale_list_permission('sales-return-list.php');
            json_success('Sales Return List permissions',['permissions'=>sale_list_caps('sales-return-list.php')]);
        }
        if($action==='list_lines'||$action==='list_customers'){
            $scope=trim((string)($body['scope']??'sales'));
            if(!in_array($scope,['sales','return'],true))sale_fail('Invalid list scope.');
            sale_list_permission($scope==='return'?'sales-return-list.php':'sales-list.php');
            if($action==='list_lines'){
                $rows=sale_available_lines($pdo,$u,$branch);
                json_success('Lines',['lines'=>$rows]);
            }
            $line=trim((string)($body['line_id']??''));
            $lineId=null;
            if($line!==''){
                $lineId=filter_var($line,FILTER_VALIDATE_INT);
                if(!$lineId || !sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]))sale_fail('Invalid Line filter.');
            }
            $q=trim((string)($body['q']??($body['search']['value']??'')));if(strlen($q)>150)sale_fail('Search query is too long.');
            $where='WHERE c.branch_id=? AND c.status=1 AND '.sale_line_scope_sql($pdo,$u,$branch,'c.line_id');$args=[$branch];
            if($lineId!==null){$where.=' AND c.line_id=?';$args[]=$lineId;}
            if($q!==''){$where.=' AND (c.customer_name LIKE ? OR c.customer_code LIKE ? OR c.mobile LIKE ?)';$like='%'.$q.'%';array_push($args,$like,$like,$like);}
            $rows=sale_rows($pdo,"SELECT c.id,c.customer_code,c.customer_name,c.mobile,c.line_id FROM customers c $where ORDER BY c.customer_name,c.id LIMIT 100",$args);
            foreach($rows as &$c){$c['ref']=encryptReference('customer',(int)$c['id']);unset($c['id']);}unset($c);
            json_success('Customers',['customers'=>$rows]);
        }
        if($action==='list_employees'){
            $target=trim((string)($body['scope']??'sales'));
            if(!in_array($target,['sales','return'],true))sale_fail('Invalid Employee scope.');
            sale_list_permission($target==='return'?'sales-return-list.php':'sales-list.php');
            // Employee dropdown is limited to invoices/returns in permitted lines.
            $lineScope=sale_line_scope_sql($pdo,$u,$branch,'c.line_id');
            $link=$target==='return'
                ? 'FROM sales_returns d JOIN sales_invoices si ON si.id=d.sales_invoice_id AND si.branch_id=d.branch_id JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id'
                : 'FROM sales_invoices d JOIN customers c ON c.id=d.customer_id AND c.branch_id=d.branch_id';
            $rows=sale_rows($pdo,"SELECT DISTINCT u.id,u.name AS account_name,COALESCE(NULLIF(e.name,''),u.name) AS employee_name,e.employee_code
                 FROM users u LEFT JOIN employees e ON e.user_id=u.id AND e.branch_id=?
                 WHERE u.branch_id=? AND EXISTS(SELECT 1 $link WHERE d.created_by=u.id AND d.branch_id=? AND $lineScope)
                 ORDER BY employee_name,u.id",[$branch,$branch,$branch]);
            foreach($rows as &$r){$r['ref']=encryptReference('user',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Employees',['employees'=>$rows]);
        }
        if($action==='edit_products'){
            require_permission('sales-list.php',ACTION_UPDATE);
            $q=trim((string)($body['q']??''));if(strlen($q)>120)sale_fail('Search term too long.');
            $term='%'.$q.'%';$saleType=(int)($body['sales_type_id']??0);
            $rows=sale_rows($pdo,"SELECT p.id,p.product_name,p.product_code,p.secondary_conversion,p.track_batch,p.track_expiry,CASE WHEN p.hsn_id IS NOT NULL AND h.id IS NULL THEN NULL ELSE COALESCE(h.gst_rate,0) END gst_rate,p.sale_price,p.base_selling_price,COALESCE(NULLIF(spp.sale_price,0),NULLIF(p.base_selling_price,0),p.sale_price) AS suggested_rate FROM products p LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id LEFT JOIN product_sales_prices spp ON spp.product_id=p.id AND spp.branch_id=p.branch_id AND spp.seller_type_id=? AND spp.status=1 WHERE p.branch_id=? AND p.status=1 AND (p.product_name LIKE ? OR p.product_code LIKE ? OR p.barcode LIKE ?) ORDER BY p.product_name LIMIT 100",[$saleType,$branch,$term,$term,$term]);
            foreach($rows as &$p){$p['ref']=encryptReference('product',(int)$p['id']);unset($p['id']);}unset($p);
            json_success('Products available',['products'=>$rows]);
        }
        if($action==='edit_batches'){
            require_permission('sales-list.php',ACTION_UPDATE);
            $pid=sale_id($body['product_ref']??null,'product');sale_product($pdo,$branch,$pid);
            $rows=sale_rows($pdo,'SELECT id,batch_no,expiry_date,stock_qty FROM product_batches WHERE branch_id=? AND product_id=? ORDER BY expiry_date,id',[$branch,$pid]);
            foreach($rows as &$r){$r['ref']=encryptReference('product_batch',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Batches',['batches'=>$rows]);
        }
        if($action==='sales_edit_load'){
            sale_list_permission('sales-list.php');
            $id=sale_id($body['ref']??null,'sales_invoice');
            sale_require_invoice_line($pdo,$branch,$id);
            $r=sale_row($pdo,"SELECT si.*,c.mobile,c.customer_code,c.line_id AS customer_line_id,COALESCE(bl.line_name,'') line_name FROM sales_invoices si LEFT JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id LEFT JOIN business_lines bl ON bl.id=c.line_id AND bl.branch_id=si.branch_id WHERE si.id=? AND si.branch_id=?",[$id,$branch]);
            if(!$r)sale_fail('Invoice not found.',404);
            $items=sale_rows($pdo,"SELECT it.*,COALESCE(pb.batch_no,'') batch_no FROM sales_invoice_items it LEFT JOIN product_batches pb ON pb.id=it.batch_id WHERE it.sales_invoice_id=? ORDER BY it.id",[$id]);
            foreach($items as &$editItem){
                $pid=(int)$editItem['product_id'];
                $pr=sale_row($pdo,'SELECT p.*,h.hsn_code,h.gst_rate AS hsn_gst_rate FROM products p LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id WHERE p.id=? AND p.branch_id=?',[$pid,$branch]);
                if(!$pr)$pr=['product_name'=>$editItem['product_name'],'product_code'=>'','secondary_conversion'=>$editItem['secondary_conversion'],'track_batch'=>0,'track_expiry'=>0,'hsn_gst_rate'=>$editItem['gst_rate'],'hsn_code'=>$editItem['hsn_code']??'','sale_tax_type'=>$editItem['sale_tax_type'],'base_selling_price'=>$editItem['rate']];
                $pr['ref']=encryptReference('product',$pid);
                $pr=[
                    'ref'=>$pr['ref'], 'product_name'=>$pr['product_name'], 'product_code'=>$pr['product_code'],
                    'secondary_conversion'=>$pr['secondary_conversion'],
                    'primary_unit_id'=>$pr['primary_unit_id']??$editItem['primary_unit_id'],
                    'secondary_unit_id'=>$pr['secondary_unit_id']??$editItem['secondary_unit_id'],
                    'pricing_unit_id'=>$pr['pricing_unit_id']??null,
                    'track_batch'=>$pr['track_batch'], 'track_expiry'=>$pr['track_expiry'],
                    'gst_rate'=>(float)($pr['hsn_gst_rate']??0),
                    'hsn_code'=>$pr['hsn_code']??'', 'sale_tax_type'=>(int)$editItem['sale_tax_type'],
                    'base_selling_price'=>$pr['base_selling_price'],
                ];
                $prices=sale_rows($pdo,'SELECT seller_type_id,markup_type,markup_value,sale_price FROM product_sales_prices WHERE product_id=? AND branch_id=? AND status=1',[$pid,$branch]);
                $pr['sale_prices']=$prices;
                $editItem['product']=$pr;
            }unset($editItem);
            $moves=sale_rows($pdo,"SELECT st.reference_id item_id,COALESCE(b.batch_no,'Unbatched') batch_no,SUM(st.qty_out) issued_qty FROM stock_transactions st JOIN sales_invoice_items it ON it.id=st.reference_id LEFT JOIN product_batches b ON b.id=st.batch_id WHERE it.sales_invoice_id=? AND st.branch_id=? AND st.reference_type='sales_invoice_item' AND st.transaction_type=2 AND NOT EXISTS(SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=st.branch_id AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5 AND fix.reference_id=st.id) GROUP BY st.reference_id,st.batch_id,b.batch_no",[$id,$branch]);
            $issues=[];foreach($moves as $move)$issues[(int)$move['item_id']][]=['batch_no'=>$move['batch_no'],'qty'=>$move['issued_qty']];
            $hasIGST=false;
            foreach($items as &$item){$item['issued_batches']=$issues[(int)$item['id']]??[];$item['ref']=encryptReference('sales_invoice_item',(int)$item['id']);$item['product_ref']=encryptReference('product',(int)$item['product_id']);$item['batch_ref']=$item['batch_id']!==null?encryptReference('product_batch',(int)$item['batch_id']):'';$hasIGST=$hasIGST||(float)$item['igst_amount']>0;unset($item['id'],$item['product_id'],$item['batch_id'],$item['sales_invoice_id'],$item['parent_item_id']);}unset($item);
            $paid=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) amount FROM customer_transaction_allocations WHERE branch_id=? AND target_type=2 AND target_id=? AND status=1',[$branch,$id]);
            $r['allocated_amount']=sale_money((float)$paid['amount']);$r['outstanding_amount']=sale_money(max(0,(float)$r['grand_total']-(float)$paid['amount']));
            $savedSupply=sale_saved_tax_choice($pdo,$branch,$id);
            $customerState=sale_state_snapshot($r['customer_state_code']??null);
            $branchState=sale_state_snapshot($r['branch_state_code']??null);
            $hasIntra=false;foreach($items as $taxItem)if((float)$taxItem['cgst_amount']>0 || (float)$taxItem['sgst_amount']>0)$hasIntra=true;
            $inferred=$customerState!==null && $branchState!==null?($customerState===$branchState?1:2):($hasIGST?2:($hasIntra?1:null));
            $r['coupon_code']=sale_saved_coupon($pdo,$branch,$id);
            $r['gst_supply_type']=(string)($savedSupply??$inferred??1);
            $r['gst_supply_unknown']=(int)$r['tax_mode']===1 && $savedSupply===null && $inferred===null;
            $originalSettlements=sale_edit_settlement($pdo,$branch,(int)$r['customer_id'],$id);
            // This GET is read-only, the POST performs all edits with row locks.
            $r['receipt_amount']=$originalSettlements['paid'];
            $r['credit_applied']=$originalSettlements['credit'];
            $r['ref']=encryptReference('sales_invoice',$id);
            $r['customer_ref']= $r['customer_id']?encryptReference('customer',(int)$r['customer_id']):'';
            $r['salesperson_ref']=encryptReference('user',(int)($r['salesperson_user_id']??$r['created_by']));
            $rCustomerId=(int)$r['customer_id'];
            unset($r['id'],$r['customer_id'],$r['branch_id'],$r['created_by'],$r['updated_by'],
                  $r['source_invoice_id'],$r['salesman_id'],$r['salesperson_user_id']);
            $applied=sale_rows($pdo,'SELECT promotion_type,discount_amount,free_qty,cashback_credit_amount FROM sales_promotion_applications WHERE branch_id=? AND sales_invoice_id=? AND status=1 ORDER BY id',[$branch,$id]);
            $returnBreakdown=sale_return_credit_breakdown($pdo,$branch,(int)$rCustomerId,$id);
            json_success('Invoice for correction',['invoice'=>$r,'items'=>$items,'return_credit_breakdown'=>$returnBreakdown,'payments'=>$originalSettlements['payments'],
                'applied_promotions'=>$applied,'permissions'=>sale_list_caps('sales-list.php')]);
        }
        if($action==='return_edit_load'){
            sale_list_permission('sales-return-list.php');
            $rid=sale_id($body['ref']??null,'sales_return');
            $r=sale_row($pdo,'SELECT sr.*,si.document_no,si.customer_name,si.document_date FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id WHERE sr.id=? AND sr.branch_id=?',[$rid,$branch]);
            if(!$r)sale_fail('Sales Return not found.',404);
            sale_require_invoice_line($pdo,$branch,(int)$r['sales_invoice_id']);
            $parts=sale_rows($pdo,"SELECT ri.*,it.product_name,it.secondary_conversion,COALESCE(pb.batch_no,'No batch') batch_no FROM sales_return_items ri JOIN sales_invoice_items it ON it.id=ri.sales_invoice_item_id LEFT JOIN product_batches pb ON pb.id=ri.batch_id WHERE ri.sales_return_id=? ORDER BY ri.id",[$rid]);
            foreach($parts as &$part){
                $part['ref']=encryptReference('sales_return_item',(int)$part['id']);
                $part['invoice_item_ref']=encryptReference('sales_invoice_item',(int)$part['sales_invoice_item_id']);
                $part['batch_ref']=$part['batch_id']!==null?encryptReference('product_batch',(int)$part['batch_id']):'';
                unset($part['id'],$part['sales_invoice_item_id'],$part['batch_id']);
            }unset($part);
            $historical=sale_row($pdo,'SELECT COALESCE(SUM(a.amount),0) amount FROM customer_transaction_allocations a JOIN sales_return_items sri ON sri.id=a.source_id WHERE sri.sales_return_id=? AND a.branch_id=? AND a.source_type=2 AND a.target_type=2 AND a.target_id=? AND a.status=1',[$rid,$branch,$r['sales_invoice_id']]);
            $originalAdjusted=sale_money((float)($historical['amount']??0));
            $r['ref']=encryptReference('sales_return',$rid);
            $r['invoice_ref']=encryptReference('sales_invoice',(int)$r['sales_invoice_id']);
            unset($r['id'],$r['sales_invoice_id']);
            json_success('Return for correction',['return'=>$r,'items'=>$parts,'original_adjusted'=>$originalAdjusted,'older_adjusted'=>sale_return_other_adjusted($pdo,$branch,$rid,(int)$r['sales_invoice_id']),'permissions'=>sale_list_caps('sales-return-list.php')]);
        }
        if($action==='sales_list'){
            sale_list_permission('sales-list.php');
            $q=trim((string)($body['q']??($body['search']['value']??'')));if(strlen($q)>150)sale_fail('Search query is too long.');
            $where='WHERE si.branch_id=? AND '.sale_line_scope_sql($pdo,$u,$branch,'c.line_id');$args=[$branch];
            if($q!==''){$where.=' AND (si.document_no LIKE ? OR si.customer_name LIKE ? OR c.mobile LIKE ? OR u.name LIKE ?)';$like='%'.$q.'%';array_push($args,$like,$like,$like,$like);}
            sale_filter_lines_customers($pdo,$branch,$body,'si.customer_id','c.line_id',$where,$args);
            $employee=sale_employee_filter($pdo,$branch,$body['employee_ref']??'');
            if($employee!==null){$where.=' AND si.created_by=?';$args[]=$employee;}
            $doc=trim((string)($body['document_type']??''));
            if($doc==='invoices'){
                // All Invoices includes converted Sales Bills as conversion history.
                // Unconverted Sales Bills remain excluded; summary amounts exclude status 4.
                // Keep status, tenant, date and other list filters independent.
                $where.=' AND (si.document_type IN (4,5) OR (si.document_type=3 AND si.status=4))';
            }elseif($doc!==''){
                if(!in_array($doc,['1','2','3','4','5'],true))sale_fail('Invalid Document Type filter.');
                $where.=' AND si.document_type=?';$args[]=(int)$doc;
            }
            $status=trim((string)($body['status']??''));
            if($status!==''){
                if(!in_array($status,['0','1','2','3','4'],true))sale_fail('Invalid Status filter.');
                $where.=' AND si.status=?';$args[]=(int)$status;
            }
            // Show original converted Sales Bills alongside their Final Invoices.
            // The summary amount excludes converted rows to avoid counting the same sale twice.
            sale_filter_dates($body,'si.document_date',$where,$args);
            $joins='FROM sales_invoices si LEFT JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id LEFT JOIN users u ON u.id=si.created_by AND u.branch_id=si.branch_id ';
            $summary=sale_row($pdo,"SELECT COUNT(*) total_invoices,COALESCE(SUM(CASE WHEN si.status IN (0,1,2) THEN si.grand_total ELSE 0 END),0) total_amount,COALESCE(SUM(CASE WHEN si.status=2 THEN si.grand_total ELSE 0 END),0) posted_amount,COUNT(CASE WHEN si.status=0 THEN 1 END) draft_count $joins $where",$args);
            $dt=((string)($body['datatable']??'')==='1');
            $length=(int)($body['length']??10);
            $limit=$dt?max(1,min(100000,$length)) : max(1,min(100,(int)($body['limit']??20)));
            $offset=max(0,min(1000000,(int)($dt?($body['start']??0):($body['offset']??0))));
            // Payment status is from CURRENT active allocations, never from a cached invoice flag.
            // Includes receipts and any explicitly applied return/advance credits.
            $invoiceSettledSql="(SELECT COALESCE(SUM(ca.amount),0) FROM customer_transaction_allocations ca
                WHERE ca.branch_id=si.branch_id AND ca.customer_id=si.customer_id
                  AND ca.target_type=2 AND ca.target_id=si.id AND ca.status=1)";
            $rows=sale_rows($pdo,"SELECT si.id,si.customer_id,si.document_no,si.document_date,si.document_type,si.status,si.customer_name,si.grand_total,si.tax_mode,
                COALESCE(u.name,'Unknown') employee_name,COALESCE(bl.line_name,'—') line_name,
                COALESCE(c.mobile,'') mobile,COALESCE(c.customer_code,'') customer_code,
                $invoiceSettledSql AS settled_amount,
                COALESCE(fi.document_no,legacy_fi.document_no) AS converted_invoice_no
                $joins LEFT JOIN business_lines bl ON bl.id=c.line_id AND bl.branch_id=si.branch_id
                LEFT JOIN sales_invoices fi ON si.document_type=3 AND si.status=4
                  AND fi.id=si.source_invoice_id AND fi.branch_id=si.branch_id
                  AND fi.customer_id=si.customer_id AND fi.line_id <=> si.line_id AND fi.document_type=4
                LEFT JOIN sales_invoices legacy_fi ON si.document_type=3 AND si.status=4
                  AND legacy_fi.id=si.final_invoice_id AND legacy_fi.branch_id=si.branch_id
                  AND legacy_fi.customer_id=si.customer_id AND legacy_fi.line_id <=> si.line_id AND legacy_fi.document_type=4
                $where ORDER BY si.document_date DESC,si.id DESC LIMIT $limit OFFSET $offset",$args);
            $listToday=new DateTimeImmutable('today'); // Uses the configured application timezone.
            foreach($rows as &$r){
                $gross=sale_money((float)$r['grand_total']);
                $settled=sale_money((float)$r['settled_amount']);
                $eligible=(int)$r['status']===2 && in_array((int)$r['document_type'],[4,5],true);
                $balance=$eligible?sale_money(max(0,$gross-$settled)):0.;
                $r['payment_status']=!$eligible?'NOT_APPLICABLE':(
                    $settled>$gross+0.005?'OVERPAID':(
                    $balance<=0.005?'PAID':($settled>0.005?'PART_PAID':'UNPAID')));
                $r['settled_amount']=$eligible?$settled:0.;
                $r['outstanding_amount']=$balance;
                $r['pending_days']=sale_list_pending_days($r['payment_status'],(string)$r['document_date'],$listToday);
                $r['customer_ref']=$r['customer_id']?encryptReference('customer',(int)$r['customer_id']):null;
                $r['ref']=encryptReference('sales_invoice',(int)$r['id']);
                unset($r['id'],$r['customer_id']);
            }unset($r);
            $salesSummary=['total_invoices'=>(int)($summary['total_invoices']??0),'total_amount'=>sale_money((float)($summary['total_amount']??0)),'posted_amount'=>sale_money((float)($summary['posted_amount']??0)),'draft_count'=>(int)($summary['draft_count']??0)];
            if($dt){
                $scope=sale_line_scope_sql($pdo,$u,$branch,'c.line_id');
                $count=sale_row($pdo,'SELECT COUNT(*) AS c FROM sales_invoices si JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id WHERE si.branch_id=? AND '.$scope,[$branch]);
                $actions=sale_list_effective_export_actions('sales-list.php');
                json_success('Sales List',['datatable'=>['draw'=>max(0,(int)($body['draw']??0)),'recordsTotal'=>(int)($count['c']??0),'recordsFiltered'=>(int)$salesSummary['total_invoices'],'data'=>$rows],'summary'=>$salesSummary,'allowed_actions'=>$actions]);
            }
            json_success('Sales List',['rows'=>$rows,'summary'=>$salesSummary,'limit'=>$limit,'offset'=>$offset]);
        }
        if($action==='pos_employees'){
            sale_permission(ACTION_VIEW);
            json_success('Employees available for Sales.',[
                'employees'=>sale_salesperson_options($pdo,$u,$branch),
                'can_choose_employee'=>sale_can_choose_employee($u),
                'current_employee_ref'=>encryptReference('user',(int)$u['id'])
            ]);
        }
        if($action==='pos_customers'){
            // POS-specific lookup. No Customer Master View permission is needed;
            // Sales View permission and the employee's saved line are required.
            sale_permission(ACTION_VIEW);
            $raw=trim((string)($body['line_id']??''));
            $selectedLine=0;
            if($raw!==''){
                $selectedLine=filter_var($raw,FILTER_VALIDATE_INT);
                if(!$selectedLine || !sale_line_allowed($pdo,$u,$branch,(int)$selectedLine))
                    sale_fail('You cannot access customers from the selected distribution line.',403);
            }
            $term=trim((string)($body['search']['value']??($body['q']??'')));
            if(mb_strlen($term)>150)sale_fail('Customer search is too long.');
            $start=max(0,min(100000,(int)($body['start']??0)));
            $limit=max(1,min(100,(int)($body['length']??65)));
            $condition=' WHERE c.branch_id=? AND c.status=1 AND '.sale_line_scope_sql($pdo,$u,$branch,'c.line_id');
            $args=[$branch];
            if($selectedLine>0){$condition.=' AND c.line_id=?';$args[]=(int)$selectedLine;}
            if($term!==''){
                $condition.=' AND (c.customer_name LIKE ? OR c.customer_code LIKE ? OR c.mobile LIKE ?)';
                $like='%'.$term.'%';array_push($args,$like,$like,$like);
            }
            $total=sale_row($pdo,'SELECT COUNT(*) AS c FROM customers c'.$condition,$args);
            $rows=sale_rows($pdo,'SELECT c.id,c.customer_code,c.customer_name,c.mobile,c.status,c.line_id,
                c.sales_type_id,c.gstin,c.address_line1,c.address_line2,c.city,c.state_name,
                c.state_code,c.pincode,c.credit_limit,c.credit_days,c.credit_restriction
                FROM customers c'.$condition.' ORDER BY c.customer_name,c.id LIMIT '.$limit.' OFFSET '.$start,$args);
            foreach($rows as &$r){$r['ref']=encryptReference('customer',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Customers permitted for POS.', ['datatable'=>[
                'draw'=>max(0,(int)($body['draw']??0)),
                'recordsTotal'=>(int)($total['c']??0),
                'recordsFiltered'=>(int)($total['c']??0),
                'data'=>$rows
            ]]);
        }
        if($action==='lines'){
            // Line Master options are scoped to the authenticated branch and read-only.
            // Sales View is sufficient; separate Line Master editing rights are not required.
            $lines = sale_available_lines($pdo,$u,$branch);
            // Creation is governed by Line Master Create permission (server POST
            // checks again), and only users who may choose branch lines may add
            // a new line from Sales or from its Add Customer modal.
            $scope=sale_line_policy($pdo,$u,$branch);
            $lineMenu=menu_by_path('lines.php');
            $lineActions=is_array($lineMenu) ? effective_actions_for_menu($u,$lineMenu) : [];
            $mayAddLine=$scope['all'] && in_array(ACTION_CREATE,$lineActions,true);
            json_success('Sales lines loaded.', [
                'lines'=>$lines,'can_quick_add_line'=>$mayAddLine,
                'can_choose_line'=>$scope['all']
            ]);
        }
        if($action==='walkin_customer'){
            // Read-only lookup. A dedicated customer belongs to exactly one line.
            $lineId=(int)($body['line_id']??0);
            if($lineId<1)sale_fail('Select a Line for Walk-in Customer.');
            if(!sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]) || !sale_line_allowed($pdo,$u,$branch,$lineId)) sale_fail('Selected Line is not available to your login.',403);
            $code='WALKIN-L'.$lineId;
            $r=sale_row($pdo,'SELECT id,customer_code,customer_name,mobile,sales_type_id,line_id,status FROM customers WHERE branch_id=? AND customer_code=? AND status=1',[$branch,$code]);
            if(!$r)json_success('Walk-in account is not configured for this Line.',['customer'=>null]);
            $r['ref']=encryptReference('customer',(int)$r['id']);unset($r['id']);
            json_success('Walk-in Customer',['customer'=>$r]);
        }
        if($action==='discount_defaults'){
            // Customer-specific reusable billing defaults, derived from SAVED sales.
            // No database migration, stored preferences or manual master-price changes.
            sale_need('apply_discount');
            $caps=sale_caps();
            $customerId=sale_id($body['customer_ref']??null,'customer');
            $cust=sale_customer($pdo,$branch,$customerId);
            // Walk-in accounts are shared between unrelated customers: never leak discounts.
            if(str_starts_with((string)($cust['customer_code']??''),'WALKIN-L')) {
                json_success('Walk-in discounts default to zero.',['overall'=>null,'product'=>null]);
            }
            $overall=null;$productDiscount=null;
            if(!empty($caps['overall_discount']) && empty($body['product_ref'])){
                $last=sale_row($pdo,'SELECT overall_discount_type,overall_discount_value
                    FROM sales_invoices
                    WHERE branch_id=? AND customer_id=? AND status IN (1,2) AND document_type IN (3,4,5)
                    ORDER BY updated_at DESC,id DESC LIMIT 1',[$branch,$customerId]);
                if($last) $overall=['type'=>(int)$last['overall_discount_type'],'value'=>(float)$last['overall_discount_value']];
            }
            // Lookup only the requested product: zero means an intentional override,
            // and an unrelated product's discount must never be copied.
            if(!empty($caps['product_discount']) && isset($body['product_ref']) && trim((string)$body['product_ref'])!==''){
                $productId=sale_id($body['product_ref'],'product');
                sale_product($pdo,$branch,$productId);
                $last=sale_row($pdo,'SELECT it.discount_type,it.discount_value
                    FROM sales_invoice_items it
                    JOIN sales_invoices si ON si.id=it.sales_invoice_id
                    WHERE si.branch_id=? AND si.customer_id=? AND si.status IN (1,2)
                      AND si.document_type IN (3,4,5) AND it.product_id=? AND it.is_free_item=0
                    ORDER BY si.updated_at DESC,si.id DESC,it.id DESC LIMIT 1',[$branch,$customerId,$productId]);
                if($last) $productDiscount=['type'=>(int)$last['discount_type'],'value'=>(float)$last['discount_value']];
            }
            json_success('Last saved customer discounts.',['overall'=>$overall,'product'=>$productDiscount]);
        }
        if($action==='credit_days_status'){
            // Do NOT require the optional Customer Credit allocation permission:
            // every Sales View user must receive the mandatory billing restriction.
            $customer=sale_id($body['customer_ref']??null,'customer');
            $cust=sale_customer($pdo,$branch,$customer);
            json_success('Customer credit amount and days checked.',
                sale_customer_credit_status($pdo,$branch,$customer,$cust));
        }
        if($action==='credit'){
            sale_need('customer_credit');
            $customer=sale_id($body['customer_ref']??null,'customer');$cust=sale_customer($pdo,$branch,$customer);
            $sources=sale_credit_sources($pdo,$branch,$customer,$cust);$returnCredit=0.;$all=0.;
            foreach($sources as $s){$all+=$s['available'];if($s['type']===2)$returnCredit+=$s['available'];}
            json_success('Credit balance',['available_credit'=>sale_money($all),'available_return_credit'=>sale_money($returnCredit)]);
        }
        if($action==='batches'){
            sale_need('batch_edit');
            $p=sale_id($body['product_ref']??null,'product');$product=sale_product($pdo,$branch,$p);
            if((string)($body['billing_options']??'')==='1'){
                if(!sale_batch_column_enabled($branch))json_success('Automatic batch allocation',['batches'=>[]]);
                $date=sale_date($body['date']??date('Y-m-d'),'invoice date');
                $type=filter_var($body['sales_type_id']??0,FILTER_VALIDATE_INT);
                if($type===false || $type<0)sale_fail('Invalid Sales Type.');
                if(!empty($body['customer_ref'])){
                    $customer=sale_customer($pdo,$branch,sale_id($body['customer_ref'],'customer'));
                    if($type===0)$type=(int)$customer['sales_type_id'];
                    if($type>0 && $type!==(int)$customer['sales_type_id'])sale_need('sales_type_edit');
                }
                if($type>0&&!sale_row($pdo,'SELECT id FROM sales_types WHERE id=? AND branch_id=? AND status=1',[$type,$branch]))sale_fail('Sales Type unavailable.');
                json_success('Available purchase lots',['batches'=>sale_billing_batch_options($pdo,$branch,$product,$date,(int)$type)]);
            }
            $expiryCondition=(int)($product['track_expiry']??0)===1 ? ' AND expiry_date IS NOT NULL AND expiry_date>=CURDATE()' : '';
            $rows=sale_rows($pdo,'SELECT id,batch_no,expiry_date,stock_qty,mrp,mrp_unit_id FROM product_batches WHERE branch_id=? AND product_id=? AND stock_qty>0'.$expiryCondition.' ORDER BY CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END,expiry_date,id',[$branch,$p]);
            foreach($rows as &$r){$r['ref']=encryptReference('product_batch',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Available batches',['batches'=>$rows]);
        }
        if($action==='show'){
            $id=sale_id($body['ref']??null,'sales_invoice');sale_require_invoice_line($pdo,$branch,$id);$invoice=sale_row($pdo,'SELECT * FROM sales_invoices WHERE id=? AND branch_id=?',[$id,$branch]);if(!$invoice)sale_fail('Sales document not found.',404);
            $items=sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id',[$id]);
            $invoice['ref']=encryptReference('sales_invoice',$id);
            $invoice['salesperson_ref']=encryptReference('user',(int)($invoice['salesperson_user_id']??$invoice['created_by']));
            unset($invoice['id'],$invoice['salesperson_user_id']);
            foreach($items as &$r){$r['ref']=encryptReference('sales_invoice_item',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Sales document',['invoice'=>$invoice,'items'=>$items]);
        }
        if($action==='ledger'){
            $id=sale_id($body['customer_ref']??null,'customer');$c=sale_customer($pdo,$branch,$id);
            $records=[];$opening=(int)$c['opening_balance_type']===1?(float)$c['opening_balance']:-(float)$c['opening_balance'];
            foreach(sale_rows($pdo,'SELECT id,document_date AS dt,document_no AS ref,grand_total AS amount FROM sales_invoices WHERE branch_id=? AND customer_id=? AND status=2 AND document_type IN(4,5)',[$branch,$id]) as $r)$records[]=['date'=>$r['dt'],'reference'=>$r['ref'],'debit'=>(float)$r['amount'],'credit'=>0.];
            foreach(sale_rows($pdo,'SELECT sr.id,sr.return_date AS dt,sr.return_no AS ref,COALESCE(SUM(ri.return_amount),0) AS amount FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id JOIN sales_return_items ri ON ri.sales_return_id=sr.id WHERE sr.branch_id=? AND si.customer_id=? AND sr.status=1 GROUP BY sr.id,sr.return_date,sr.return_no',[$branch,$id]) as $r)$records[]=['date'=>$r['dt'],'reference'=>$r['ref'],'debit'=>0.,'credit'=>(float)$r['amount']];
            foreach(sale_rows($pdo,'SELECT transaction_date AS dt,transaction_no AS ref,transaction_type,amount FROM customer_transactions WHERE branch_id=? AND customer_id=? AND status=1',[$branch,$id]) as $r)$records[]=['date'=>$r['dt'],'reference'=>$r['ref'],'debit'=>in_array((int)$r['transaction_type'],[2],true)?(float)$r['amount']:0.,'credit'=>in_array((int)$r['transaction_type'],[1,3],true)?(float)$r['amount']:0.];
            usort($records,static function($a,$b){return [$a['date'],$a['reference']]<=>[$b['date'],$b['reference']];});$balance=$opening;
            foreach($records as &$r){$balance=sale_money($balance+$r['debit']-$r['credit']);$r['balance']=$balance;}unset($r);
            json_success('Customer ledger',['opening_balance'=>$opening,'entries'=>$records,'closing_balance'=>$balance]);
        }
        // Purchase-like return workflow, but sourced ONLY from posted Sales invoices.
        // Return form customer search. Authenticated branch and Sales Return permission required.
        if($action==='return_lines'){
            sale_need('return');
            $lines=sale_available_lines($pdo,$u,$branch);
            json_success('Return Lines',['lines'=>$lines]);
        }
        if($action==='return_customers'){
            sale_need('return');
            $q=trim((string)($body['q']??''));
            if(strlen($q)>150)sale_fail('Customer search query is too long.');
            $lineId=filter_var($body['line_id']??0,FILTER_VALIDATE_INT);
            if(($body['line_id']??'')!=='' && ($lineId===false || $lineId<1))sale_fail('Select a valid Line.');
            $where='WHERE c.branch_id=? AND c.status=1 AND '.sale_line_scope_sql($pdo,$u,$branch,'c.line_id');$args=[$branch];
            if($lineId){
                $line=sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]);
                if(!$line)sale_fail('Selected Line is not available in your branch.');
                $where.=' AND c.line_id=?';$args[]=$lineId;
            }
            if($q!==''){
                $where.=' AND (c.customer_name LIKE ? OR c.customer_code LIKE ? OR c.mobile LIKE ?)';
                $like='%'.$q.'%';array_push($args,$like,$like,$like);
            }
            $limit=max(1,min(100,(int)($body['limit']??60)));
            $rows=sale_rows($pdo,"SELECT c.id,c.customer_code,c.customer_name,c.mobile,c.line_id,bl.line_name FROM customers c LEFT JOIN business_lines bl ON bl.id=c.line_id AND bl.branch_id=c.branch_id $where ORDER BY c.customer_name,c.id LIMIT $limit",$args);
            foreach($rows as &$r){$r['ref']=encryptReference('customer',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Return customers',['customers'=>$rows]);
        }
        if($action==='return_invoices'){
            sale_need('return');
            $customerId=sale_id($body['customer_ref']??null,'customer');
            $cust=sale_customer($pdo,$branch,$customerId);
            $lineId=filter_var($body['line_id']??0,FILTER_VALIDATE_INT);
            if(($body['line_id']??'')!=='' && ($lineId===false || $lineId<1 || $lineId!==(int)$cust['line_id']))sale_fail('Selected Customer does not belong to the selected Line.');
            $q=trim((string)($body['q']??''));
            if(strlen($q)>150)sale_fail('Invoice search query is too long.');
            $limit=max(1,min(100,(int)($body['limit']??50)));
            $args=[$branch,$customerId];
            $where='WHERE branch_id=? AND customer_id=? AND status=2 AND document_type IN (4,5)';
            if($q!==''){$where.=' AND document_no LIKE ?';$args[]='%'.$q.'%';}
            $found=sale_rows($pdo,"SELECT id,document_no,document_date,customer_name,grand_total,document_type FROM sales_invoices $where ORDER BY document_date DESC,id DESC LIMIT $limit",$args);
            foreach($found as &$row){$row['ref']=encryptReference('sales_invoice',(int)$row['id']);unset($row['id']);}unset($row);
            json_success('Posted customer invoices',['invoices'=>$found]);
        }
        // Direct posted-invoice search, independent of Customer or Line selectors.
        // The selected invoice itself is the authoritative customer/line reference.
        if($action==='return_invoice_search'){
            sale_need('return');
            $q=trim((string)($body['q']??''));
            if(mb_strlen($q)>150)sale_fail('Invoice search is too long.');
            $limit=max(1,min(100,(int)($body['limit']??40)));
            $bind=[$branch];
            $sql="SELECT si.id,si.document_no,si.document_date,si.customer_name,si.grand_total,si.document_type,c.customer_code,c.mobile,bl.line_name
                  FROM sales_invoices si
                  JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id
                  LEFT JOIN business_lines bl ON bl.id=c.line_id AND bl.branch_id=c.branch_id
                  WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (4,5) AND ".sale_line_scope_sql($pdo,$u,$branch,'c.line_id');
            if($q!==''){
                $sql.=' AND (si.document_no LIKE ? OR c.customer_name LIKE ? OR c.customer_code LIKE ? OR c.mobile LIKE ?)';
                $like='%'.$q.'%';array_push($bind,$like,$like,$like,$like);
            }
            $lineRaw=trim((string)($body['line_id']??''));
            if($lineRaw!==''){
                $lineId=filter_var($lineRaw,FILTER_VALIDATE_INT);
                if(!$lineId || !sale_row($pdo,'SELECT id FROM business_lines WHERE branch_id=? AND id=? AND status=1',[$branch,$lineId]))sale_fail('Invalid Line selection.');
                $sql.=' AND c.line_id=?';$bind[]=$lineId;
            }
            if(!empty($body['customer_ref'])){
                $customerId=sale_id($body['customer_ref'],'customer');
                $customer=sale_customer($pdo,$branch,$customerId);
                if($lineRaw!=='' && (int)$customer['line_id']!==(int)$lineId)sale_fail('Selected Customer does not belong to the selected Line.');
                $sql.=' AND si.customer_id=?';$bind[]=$customerId;
            }
            $sql.=" ORDER BY si.document_date DESC,si.id DESC LIMIT $limit";
            $found=sale_rows($pdo,$sql,$bind);
            foreach($found as &$invoice){
                $invoice['ref']=encryptReference('sales_invoice',(int)$invoice['id']);
                unset($invoice['id']);
            }unset($invoice);
            json_success('Posted Sales invoices',['invoices'=>$found]);
        }
        if($action==='return_accounts'){
            sale_need('refund');
            $accounts=sale_rows($pdo,'SELECT id,account_name,account_type,upi_id FROM accounts WHERE branch_id=? AND status=1 ORDER BY account_type,account_name',[$branch]);
            foreach($accounts as &$a){$a['ref']=encryptReference('account',(int)$a['id']);unset($a['id']);}unset($a);
            json_success('Refund accounts',['accounts'=>$accounts]);
        }
        if($action==='return_invoice'){
            sale_need('return');
            $id=sale_id($body['ref']??null,'sales_invoice');
            sale_require_invoice_line($pdo,$branch,$id);
            $invoice=sale_row($pdo,'SELECT si.id,si.customer_id,si.document_no,si.document_date,si.customer_name,si.grand_total,si.document_type,si.tax_mode,c.customer_code,c.mobile,c.line_id,bl.line_name FROM sales_invoices si JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id LEFT JOIN business_lines bl ON bl.id=c.line_id AND bl.branch_id=c.branch_id WHERE si.id=? AND si.branch_id=? AND si.status=2 AND si.document_type IN (4,5)',[$id,$branch]);
            if(!$invoice)sale_fail('Posted Sales invoice was not found.',404);
            $complexPromo=sale_row($pdo,"SELECT id FROM sales_promotion_applications WHERE sales_invoice_id=? AND branch_id=? AND status=1 AND (free_qty>0 OR cashback_credit_amount>0) LIMIT 1",[$id,$branch]);
            if($complexPromo) sale_fail('This invoice contains a free-product or cashback promotion. Reconcile the linked reward before creating a Sales Return.',409);
            $editReturnId=null;
            if(!empty($body['edit_return_ref'])){
                sale_list_permission('sales-return-list.php');
                if(empty(sale_list_caps('sales-return-list.php')['edit']))sale_fail('Sales Return List Edit permission required.',403);
                $editReturnId=sale_id($body['edit_return_ref'],'sales_return');
                $editReturn=sale_row($pdo,'SELECT id FROM sales_returns WHERE id=? AND branch_id=? AND sales_invoice_id=? AND status=1',[$editReturnId,$branch,$id]);
                if(!$editReturn)sale_fail('This return is not attached to the original posted invoice.',409);
            }
            $rows=sale_rows($pdo,'SELECT sii.*,pu.unit_symbol AS primary_symbol,pu.unit_name AS primary_name,su.unit_symbol AS secondary_symbol,su.unit_name AS secondary_name FROM sales_invoice_items sii JOIN units pu ON pu.id=sii.primary_unit_id LEFT JOIN units su ON su.id=sii.secondary_unit_id WHERE sii.sales_invoice_id=? AND sii.is_free_item=0 ORDER BY sii.id',[$id]);
            $items=[];
            foreach($rows as $r){
                $itemId=(int)$r['id'];$conv=max(1.,(float)$r['secondary_conversion']);
                $sold=round((float)$r['primary_qty']*$conv+(float)$r['secondary_qty'],3);
                if($sold<=0)continue;
                $previous=sale_row($pdo,'SELECT COALESCE(SUM(ri.primary_qty*?+ri.secondary_qty),0) AS qty FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id WHERE ri.sales_invoice_item_id=? AND sr.status=1',[$conv,$itemId]);
                $remaining=max(0,round($sold-(float)$previous['qty'],3));
                $issues=sale_rows($pdo,"SELECT st.batch_id,SUM(st.qty_out) AS issued,pb.batch_no,pb.expiry_date FROM stock_transactions st LEFT JOIN product_batches pb ON pb.id=st.batch_id WHERE st.branch_id=? AND st.reference_type='sales_invoice_item' AND st.reference_id=? AND st.transaction_type=2 AND NOT EXISTS(SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=st.branch_id AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5 AND fix.reference_id=st.id) GROUP BY st.batch_id,pb.batch_no,pb.expiry_date ORDER BY CASE WHEN pb.expiry_date IS NULL THEN 1 ELSE 0 END,pb.expiry_date,st.batch_id",[$branch,$itemId]);
                $batches=[];
                foreach($issues as $b){
                    $batch=(int)($b['batch_id']??0);
                    $priorBatch=sale_row($pdo,'SELECT COALESCE(SUM(ri.primary_qty*?+ri.secondary_qty),0) qty FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id WHERE ri.sales_invoice_item_id=? AND ri.batch_id <=> ? AND sr.status=1',[$conv,$itemId,$b['batch_id']]);
                    $legacy=0.;
                    if($batch>0){
                        $legacyRow=sale_row($pdo,"SELECT COALESCE(SUM(st.qty_in),0) qty FROM stock_transactions st JOIN sales_return_items ri ON ri.id=st.reference_id JOIN sales_returns sr ON sr.id=ri.sales_return_id WHERE st.branch_id=? AND st.reference_type='sales_return_item' AND st.transaction_type=4 AND st.batch_id=? AND ri.sales_invoice_item_id=? AND ri.batch_id IS NULL AND sr.status=1",[$branch,$batch,$itemId]);
                        $legacy=(float)$legacyRow['qty'];
                    }
                    $left=max(0,round((float)$b['issued']-(float)$priorBatch['qty']-$legacy,3));
                    $batches[]=['ref'=>$batch>0?encryptReference('product_batch',$batch):'','batch_no'=>$b['batch_no']?:'Unbatched','expiry_date'=>$b['expiry_date'],'issued_qty'=>round((float)$b['issued'],3),'returnable_qty'=>$left];
                }
                $items[]=['ref'=>encryptReference('sales_invoice_item',$itemId),'product_name'=>(string)$r['product_name'],'hsn_code'=>(string)($r['hsn_code']??''),'primary_unit'=>trim((string)($r['primary_symbol']?:$r['primary_name'])),'secondary_unit'=>$r['secondary_unit_id']===null?'':trim((string)($r['secondary_symbol']?:$r['secondary_name'])),'conversion'=>$conv,'quantity_mode'=>isset($r['quantity_mode']) && (int)$r['quantity_mode']===0?0:1,'sold_input_primary_qty'=>(float)($r['input_primary_qty']??$r['primary_qty']),'sold_input_secondary_qty'=>(float)($r['input_secondary_qty']??$r['secondary_qty']),'sold_base'=>$sold,'returned_base'=>round((float)$previous['qty'],3),'returnable_base'=>$remaining,'rate'=>round((float)$r['rate'],4),'gst_rate'=>round((float)$r['gst_rate'],2),'taxable_amount'=>round((float)$r['taxable_amount'],2),'cgst_amount'=>round((float)$r['cgst_amount'],2),'sgst_amount'=>round((float)$r['sgst_amount'],2),'igst_amount'=>round((float)$r['igst_amount'],2),'batches'=>$batches];
                if($editReturnId!==null){
                    $old=sale_row($pdo,'SELECT ri.*,pb.batch_no FROM sales_return_items ri LEFT JOIN product_batches pb ON pb.id=ri.batch_id WHERE ri.sales_return_id=? AND ri.sales_invoice_item_id=?',[$editReturnId,$itemId]);
                    if($old){
                        $selectedBatchRef='';
                        foreach($issues as $issuedBatch){
                            if(($issuedBatch['batch_id']===null?null:(int)$issuedBatch['batch_id'])===($old['batch_id']===null?null:(int)$old['batch_id'])){
                                foreach($batches as $candidate){
                                    if($candidate['batch_no']===($issuedBatch['batch_no']?:'Unbatched')){$selectedBatchRef=$candidate['ref'];break;}
                                }
                                break;
                            }
                        }
                        $items[count($items)-1]['edit_item']=[
                            'ref'=>encryptReference('sales_return_item',(int)$old['id']),
                            'primary_qty'=>(float)($old['input_primary_qty']??$old['primary_qty']),
                            'secondary_qty'=>(float)($old['input_secondary_qty']??$old['secondary_qty']),
                            'stored_primary_qty'=>(float)$old['primary_qty'],
                            'stored_secondary_qty'=>(float)$old['secondary_qty'],
                            'quantity_mode'=>isset($old['quantity_mode']) && (int)$old['quantity_mode']===0?0:1,
                            'return_reason'=>(string)($old['return_reason']??''),
                            'restock'=>(int)$old['restock'],
                            'settlement_type'=>(int)$old['settlement_type'],
                            'batch_ref'=>$selectedBatchRef,
                        ];
                    }
                }
            }
            $invoice['outstanding']=sale_invoice_outstanding($pdo,$branch,(int)$invoice['customer_id'],$id);
            $otherTargets=sale_return_due_targets($pdo,$branch,(int)$invoice['customer_id'],$id,date('Y-m-d'));
            $otherDue=0.0;
            foreach($otherTargets as $target){if((int)$target['type']!==2 || $target['id']!==$id)$otherDue+=(float)$target['due'];}
            $invoice['other_outstanding']=sale_money($otherDue);
            if($editReturnId!==null)$invoice['other_outstanding']=sale_money($otherDue+sale_return_other_adjusted($pdo,$branch,$editReturnId,$id));
            $invoice['ref']=encryptReference('sales_invoice',$id);
            $invoice['customer_ref']=encryptReference('customer',(int)$invoice['customer_id']);
            unset($invoice['id'],$invoice['customer_id']);
            json_success('Original invoice return items',['invoice'=>$invoice,'items'=>$items]);
        }
        if($action==='return_list'){
            sale_list_permission('sales-return-list.php');
            $q=trim((string)($body['q']??($body['search']['value']??'')));if(strlen($q)>150)sale_fail('Search query is too long.');
            $where='WHERE sr.branch_id=? AND sr.status=1 AND '.sale_line_scope_sql($pdo,$u,$branch,'c.line_id');$args=[$branch];
            if($q!==''){$where.=' AND (sr.return_no LIKE ? OR si.document_no LIKE ? OR si.customer_name LIKE ?)';$like='%'.$q.'%';array_push($args,$like,$like,$like);}
            $lineInput=trim((string)($body['line_id']??''));
            if($lineInput!==''){
                $line=filter_var($lineInput,FILTER_VALIDATE_INT);
                if(!$line || !sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$line,$branch]))sale_fail('Invalid Line filter.');
                $where.=' AND c.line_id=?';$args[]=$line;
            }
            $customerInput=trim((string)($body['customer_ref']??''));
            if($customerInput!==''){
                $customerId=sale_id($customerInput,'customer');$cust=sale_customer($pdo,$branch,$customerId);
                if($lineInput!=='' && (int)$cust['line_id']!==(int)$line)sale_fail('Customer and Line do not match.');
                $where.=' AND si.customer_id=?';$args[]=$customerId;
            }
            $employee=sale_employee_filter($pdo,$branch,$body['employee_ref']??'');
            if($employee!==null){$where.=' AND sr.created_by=?';$args[]=$employee;}
            $from=trim((string)($body['from']??''));
            $to=trim((string)($body['to']??''));
            if($from!==''){$from=sale_date($from,'From Date');$where.=' AND sr.return_date>=?';$args[]=$from;}
            if($to!==''){$to=sale_date($to,'To Date');$where.=' AND sr.return_date<=?';$args[]=$to;}
            if($from!=='' && $to!=='' && $from>$to)sale_fail('From Date must be on or before To Date.');
            $joins='FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id JOIN customers c ON c.id=si.customer_id AND c.branch_id=sr.branch_id JOIN sales_return_items ri ON ri.sales_return_id=sr.id LEFT JOIN users u ON u.id=sr.created_by AND u.branch_id=sr.branch_id ';
            $summary=sale_row($pdo,"SELECT COUNT(DISTINCT sr.id) AS total_returns,COALESCE(SUM(ri.return_amount),0) AS return_amount,COALESCE(SUM(CASE WHEN ri.settlement_type=1 THEN GREATEST(0,ri.return_amount-COALESCE((SELECT SUM(ca.amount) FROM customer_transaction_allocations ca WHERE ca.branch_id=sr.branch_id AND ca.source_type=2 AND ca.source_id=ri.id AND ca.status=1),0)) ELSE 0 END),0) AS store_credit_amount,COALESCE(SUM(COALESCE((SELECT SUM(ca.amount) FROM customer_transaction_allocations ca WHERE ca.branch_id=sr.branch_id AND ca.source_type=2 AND ca.source_id=ri.id AND ca.status=1 AND ca.target_type=3),0)),0) AS refund_requested_amount $joins $where",$args);
            $dt=((string)($body['datatable']??'')==='1');
            $length=(int)($body['length']??10);
            $limit=$dt?max(1,min(100000,$length)) : max(1,min(100,(int)($body['limit']??20)));
            $offset=max(0,min(1000000,(int)($dt?($body['start']??0):($body['offset']??0))));
            // Each row uses the same posted-return and active-allocation rules as the
            // summary KPI and the customer-credit source ledger. No cached totals.
            $rows=sale_rows($pdo,"SELECT sr.id,sr.return_no,sr.return_date,si.document_no,si.customer_name,
                 COALESCE(u.name,'Unknown') employee_name,
                 COALESCE(SUM(ri.return_amount),0) AS total,
                 COALESCE(SUM(CASE WHEN ri.settlement_type=1 THEN GREATEST(0,ri.return_amount-
                    COALESCE((SELECT SUM(ca.amount) FROM customer_transaction_allocations ca
                      WHERE ca.branch_id=sr.branch_id AND ca.source_type=2 AND ca.source_id=ri.id AND ca.status=1),0))
                   ELSE 0 END),0) AS store_credit_remaining,
                 COALESCE(SUM(COALESCE((SELECT SUM(ca.amount) FROM customer_transaction_allocations ca
                      WHERE ca.branch_id=sr.branch_id AND ca.source_type=2 AND ca.source_id=ri.id
                        AND ca.target_type=3 AND ca.status=1),0)),0) AS refund_paid
                 $joins $where
                 GROUP BY sr.id,sr.return_no,sr.return_date,si.document_no,si.customer_name,u.name
                 ORDER BY sr.id DESC LIMIT $limit OFFSET $offset",$args);
            foreach($rows as &$r){$r['ref']=encryptReference('sales_return',(int)$r['id']);unset($r['id']);}unset($r);
            $returnSummary=['total_returns'=>(int)($summary['total_returns']??0),'return_amount'=>sale_money((float)($summary['return_amount']??0)),'store_credit_amount'=>sale_money((float)($summary['store_credit_amount']??0)),'refund_requested_amount'=>sale_money((float)($summary['refund_requested_amount']??0))];
            if($dt){
                $scope=sale_line_scope_sql($pdo,$u,$branch,'c.line_id');
                $count=sale_row($pdo,'SELECT COUNT(*) AS c FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id WHERE sr.branch_id=? AND sr.status=1 AND '.$scope,[$branch]);
                $actions=sale_list_effective_export_actions('sales-return-list.php');
                json_success('Sales Returns',['datatable'=>['draw'=>max(0,(int)($body['draw']??0)),'recordsTotal'=>(int)($count['c']??0),'recordsFiltered'=>(int)$returnSummary['total_returns'],'data'=>$rows],'summary'=>$returnSummary,'allowed_actions'=>$actions]);
            }
            json_success('Sales Returns',['returns'=>$rows,'summary'=>$returnSummary,'limit'=>$limit,'offset'=>$offset]);
        }
        if($action==='return_detail'){
            sale_list_permission('sales-return-list.php');
            $rid=sale_id($body['ref']??null,'sales_return');
            $r=sale_row($pdo,'SELECT sr.id,sr.return_no,sr.return_date,sr.status,si.id AS invoice_id,si.document_no,si.customer_name,si.customer_id,c.customer_code,c.mobile,c.line_id FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id WHERE sr.id=? AND sr.branch_id=?',[$rid,$branch]);
            if(!$r)sale_fail('Sales Return not found.',404);
            sale_require_invoice_line($pdo,$branch,(int)$r['sales_invoice_id']);
            $parts=sale_rows($pdo,'SELECT sri.*,sii.product_name,sii.secondary_conversion,pb.batch_no,COALESCE((SELECT SUM(ca.amount) FROM customer_transaction_allocations ca WHERE ca.source_type=2 AND ca.source_id=sri.id AND ca.branch_id=? AND ca.customer_id=? AND ca.status=1),0) AS used_amount,
                   COALESCE((SELECT SUM(cx.amount) FROM customer_transaction_allocations cx WHERE cx.source_type=2 AND cx.source_id=sri.id AND cx.branch_id=sr.branch_id AND cx.target_type=3 AND cx.status=1),0) AS refund_paid,
                   COALESCE((SELECT SUM(cx.amount) FROM customer_transaction_allocations cx WHERE cx.source_type=2 AND cx.source_id=sri.id AND cx.branch_id=sr.branch_id AND cx.target_type=2 AND cx.target_id=sr.sales_invoice_id AND cx.status=1),0) AS adjusted_original FROM sales_return_items sri JOIN sales_returns sr ON sr.id=sri.sales_return_id JOIN sales_invoice_items sii ON sii.id=sri.sales_invoice_item_id LEFT JOIN product_batches pb ON pb.id=sri.batch_id WHERE sri.sales_return_id=? ORDER BY sri.id',[$branch,(int)$r['customer_id'],$rid]);
            $cust=sale_customer($pdo,$branch,(int)$r['customer_id']);
            $fifo=sale_refund_fifo_sources($pdo,$branch,(int)$r['customer_id'],$cust,date('Y-m-d'));
            $fifoFirstId=$fifo?(int)$fifo[0]['id']:0;
            $fifoAvailable=sale_money(array_sum(array_column($fifo,'available')));
            $total=0.;foreach($parts as &$p){$p['input_primary_qty']=(float)($p['input_primary_qty']??$p['primary_qty']);$p['input_secondary_qty']=(float)($p['input_secondary_qty']??$p['secondary_qty']);$p['quantity_mode']=isset($p['quantity_mode']) && (int)$p['quantity_mode']===0?0:1;$p['ref']=encryptReference('sales_return_item',(int)$p['id']);$p['refund_remaining']=max(0,sale_money((float)$p['return_amount']-(float)$p['used_amount']));$p['store_credit_remaining']=(int)$p['settlement_type']===1?$p['refund_remaining']:0.;$total+=(float)$p['return_amount'];unset($p['id']);}unset($p);
            $originalIdForReturn=(int)$r['invoice_id'];
            $r['ref']=encryptReference('sales_return',$rid);$r['customer_ref']=encryptReference('customer',(int)$r['customer_id']);$r['invoice_ref']=encryptReference('sales_invoice',(int)$r['invoice_id']);unset($r['id'],$r['customer_id'],$r['invoice_id']);
            json_success('Sales Return detail',['return'=>$r,'items'=>$parts,'total'=>sale_money($total),
                'older_dues_adjusted'=>sale_return_other_adjusted($pdo,$branch,$rid,$originalIdForReturn),
                'fifo_refund_item_ref'=>$fifoFirstId?encryptReference('sales_return_item',$fifoFirstId):null,
                'fifo_refund_available'=>$fifoAvailable]);
        }
        $limit=max(1,min(100,(int)($body['limit']??40)));$rows=sale_rows($pdo,"SELECT id,document_type,document_no,document_date,customer_name,tax_mode,grand_total,status FROM sales_invoices WHERE branch_id=? ORDER BY id DESC LIMIT $limit",[$branch]);
        foreach($rows as &$r){$r['ref']=encryptReference('sales_invoice',(int)$r['id']);unset($r['id']);}unset($r);json_success('Sales documents',['rows'=>$rows]);
    }
    if($method!=='POST')json_error('Method not allowed.',405);
    $actionAliases=['draft'=>'save','create'=>'save'];if(isset($actionAliases[$action]))$action=$actionAliases[$action];
    if($action==='dispatch_stock_preview'){
        require_permission('sales-dispatch.php',ACTION_VIEW);sale_permission(ACTION_VIEW);
        if(!is_array($body['orders']??null))sale_fail('Select Sales Bills.');
        $bills=sale_dispatch_selected_bills($pdo,$u,$branch,$body['orders']);$cache=[];
        $items=sale_dispatch_stock_items($pdo,$branch,array_map('intval',array_column($bills,'id')));
        json_success('Dispatch stock availability',sale_dispatch_stock_preview($pdo,$branch,$items,sale_dispatch_stock_date(),$cache));
    }
    $dispatchEdit=$action==='dispatch_bill_edit';
    if($dispatchEdit)$action='edit_sale';
    if($action==='dispatch_generate'){
        $result=sale_dispatch_post($pdo,$u,$branch,$body);
        json_success('Final Invoice generated. Select its checkbox again to dispatch.',$result,200);
    }
    if($action==='dispatch_confirm')json_success('Selected Final Invoices dispatched.',sale_dispatch_confirm($pdo,$u,$branch,$body));
    if($action==='dispatch_delivery')json_success('Delivery status updated.',sale_dispatch_delivery($pdo,$u,$branch,$body));
    if($action==='dispatch_retry')json_success('Selected invoices re-dispatched.',sale_dispatch_retry($pdo,$u,$branch,$body));
    if($action==='profit_preview'){sale_permission(ACTION_VIEW);if(!sale_profit_allowed($u,'product-wise-report.php'))sale_fail('Profit information is restricted to Product-wise Report viewers.',403);sale_fail('Use the verified Sales allocation preview for profitability.',409);}
    if($action==='promotion_preview'){
        sale_permission(ACTION_VIEW);
        // A promotion preview is READ-ONLY and may run before Customer selection.
        // With no customer, Sales Type-specific rules must not match (type ID 0),
        // while Product/Category/Subcategory/Brand/All Products rules can match.
        // No synthetic customer is ever persisted to an invoice or ledger.
        $customerRef=trim((string)($body['customer_ref']??''));
        $withoutCustomer=$customerRef==='';
        $branchRow=sale_branch($pdo,$branch);
        if($withoutCustomer){
            $cust=['sales_type_id'=>0,'state_code'=>null];
            $typeId=0;
        }else{
            $customerId=sale_id($customerRef,'customer');
            $cust=sale_customer($pdo,$branch,$customerId);
            $typeId=empty($body['sales_type_ref'])?(int)$cust['sales_type_id']:(int)$body['sales_type_ref'];
            if(!sale_row($pdo,'SELECT id FROM sales_types WHERE id=? AND branch_id=? AND status=1',[$typeId,$branch]))sale_fail('Invalid Sales Type.');
            if($typeId!==(int)$cust['sales_type_id'])sale_need('sales_type_edit');
        }
        $body['promotion_sales_type_id']=$typeId;
        // Without valid GST state codes, only the promotion values are previewed.
        // The actual Post/Issue/Edit paths still enforce both state codes and
        // recompute full tax amounts; never manufacture CGST/SGST/IGST here.
        $deferredTax=(int)($body['tax_mode']??1)===1 &&
            (sale_state_snapshot($branchRow['state_code']??null)===null ||
             sale_state_snapshot($cust['state_code']??null)===null);
        $computeBody=$body;unset($computeBody['_pricing_existing_invoice']);
        if($deferredTax) $computeBody['tax_mode']=0;
        $previewMode=sale_quantity_mode($branch);
        if(!empty($body['edit_ref'])) {
            $previewInvoice=sale_id($body['edit_ref'],'sales_invoice');
            if(!sale_row($pdo,'SELECT id FROM sales_invoices WHERE id=? AND branch_id=?',[$previewInvoice,$branch])) sale_fail('Invoice not found for promotion preview.',404);
            sale_require_invoice_line($pdo,$branch,$previewInvoice);
            $computeBody['_pricing_existing_invoice']=$previewInvoice;
            $previewMode=sale_existing_quantity_mode($pdo,$previewInvoice);
        }
        $allowProfit=sale_profit_allowed($u,'product-wise-report.php');
        $partial=false;$excluded=[];$fullError=null;$sourceMap=[];
        try {$calc=sale_compute($pdo,$branch,$computeBody,$cust,$branchRow,$previewMode);}
        catch(DomainException $e){
            // Only the read-only preview may omit invalid rows. Never issue a posting key
            // for a subset, or let a failed invoice appear valid. Keep combined allocations.
            if(!$allowProfit || empty($body['allow_partial_profit']) || !empty($body['edit_ref']) || $withoutCustomer || $e->getCode()===403 || count($computeBody['items']??[])>30)throw $e;
            $fullError=$e->getMessage();$accepted=[];
            foreach(($computeBody['items']??[]) as $originalIndex=>$candidate){
                $trial=$computeBody;$trial['items']=array_merge($accepted,[$candidate]);
                try {sale_compute($pdo,$branch,$trial,$cust,$branchRow,$previewMode);$accepted[]=$candidate;$sourceMap[]=$originalIndex;}
                catch(DomainException $lineError){if($lineError->getCode()===403)throw $lineError;$excluded[]=['source_index'=>$originalIndex,'message'=>$lineError->getMessage()];}
            }
            if(!$accepted || !$excluded)throw $e;
            $subset=$computeBody;$subset['items']=$accepted;
            $calc=sale_compute($pdo,$branch,$subset,$cust,$branchRow,$previewMode);$partial=true;
        }
        // GST jurisdiction is needed for posting, not to calculate net revenue.
        // When state codes are missing, derive net from the verified price and HSN,
        // without inventing CGST/SGST/IGST or enabling posting.
        $profitTaxDeferred=$deferredTax && $withoutCustomer;
        if($deferredTax && !$withoutCustomer){
            foreach($calc['items'] as &$profitLine){
                $product=$profitLine['product'];
                if((float)($product['cess_rate']??0)>0){$profitTaxDeferred=true;break;}
                $profitLine['profit_taxable_override']=sale_taxed_line(sale_money(max(0,$profitLine['base']-$profitLine['promo']-$profitLine['overall'])),(float)($product['hsn_gst_rate']??0),(int)$profitLine['sale_tax_type'],1,false)['taxable'];
            }unset($profitLine);
        }
        $profitDate=sale_date($body['document_date']??date('Y-m-d'),'document date');
        $items=[];foreach($calc['items'] as $i=>$l){$previewRow=['product_ref'=>encryptReference('product',(int)$l['product_id']),
          'source_index'=>$partial?(int)$sourceMap[(int)$l['source_index']]:(int)$l['source_index'],'batch_price_group'=>(int)$l['batch_price_group'],'stock_qty'=>(float)$l['stock_qty'],'rate'=>(float)$l['rate'],'rate_source'=>$l['rate_source']??(!empty($l['server_batch_rate'])?'purchase':'other'),
          'gross'=>$l['gross'],'discount'=>$l['discount'],'base'=>$l['base'],'overall'=>$l['overall'],'taxable'=>$l['tax']['taxable'],'tax'=>sale_money($l['tax']['cgst']+$l['tax']['sgst']+$l['tax']['igst']),
          'promotion_discount'=>sale_money($l['promo']),'line_total'=>$deferredTax?null:$l['line_total'],
          'allocations'=>array_map(static fn($m)=>['batch_no'=>$m['batch_no']??'','qty'=>(float)$m['amount'],'available'=>(float)($m['available_before']??0)],$l['allocated_moves']??[])];
          if($allowProfit)$previewRow['profit_detail']=sale_allocated_profit($pdo,$branch,$l,$profitDate,$profitTaxDeferred);
          $items[]=$previewRow;
        }
        $giftCost=null;$giftEstimated=false;
        if($allowProfit){$giftCost=0.;if(count($calc['gift_plans'])!==count($calc['promotion']['gifts']))$giftCost=null;
          else foreach($calc['gift_plans'] as $giftLine){$gp=sale_allocated_profit($pdo,$branch,$giftLine,$profitDate,$profitTaxDeferred);$giftEstimated=$giftEstimated||!$gp['verified'];if($gp['cost']===null){$giftCost=null;break;}$giftCost+=$gp['cost'];}
        }

        $offers=[];foreach($calc['promotion']['applications'] as $a)$offers[]=['promotion_type'=>$a['type'],
          'promotion_id'=>(int)$a['id'],'discount'=>sale_money(array_sum($a['line_savings'])),'free_products'=>$a['gifts'],'cashback'=>$a['cashback']];
        $giftPreview=[];foreach($calc['promotion']['gifts'] as $gift){
            $rewardProduct=sale_product($pdo,$branch,(int)$gift['product_id']);
            $giftPreview[]=['product_name'=>(string)$rewardProduct['product_name'],
                'quantity'=>(float)$gift['count'],'unit_basis'=>(string)$gift['basis']];
        }
        json_success('scheme preview',['promotion_discount'=>$calc['promotion_discount'],
          // Do not return invented GST totals while the customer's state is unknown.
          'grand_total'=>$deferredTax?null:$calc['grand_total'],
          'taxable_total'=>$deferredTax?null:$calc['taxable_total'],
          'gst_total'=>$deferredTax?null:$calc['gst_total'],
          'tax_preview_deferred'=>$deferredTax,'profit_tax_deferred'=>$profitTaxDeferred,'partial_profit'=>$partial,'excluded_items'=>$excluded,'full_error'=>$fullError,'customer_required_to_post'=>$withoutCustomer,
          'items'=>$items,'offers'=>$offers,'gifts'=>$giftPreview,'cashback_credit'=>$calc['promotion']['cashback'],
          'allocation_checked'=>$calc['allocation_checked'],'gift_cost'=>$giftCost,'gift_estimated'=>$giftEstimated,'batch_pricing_applied'=>$calc['batch_pricing_applied'],'batch_preview_key'=>($deferredTax||$partial)?null:sale_batch_preview_key($calc)]);
    }
    if($action==='edit_sale'){
        require_permission('sales-list.php', ACTION_UPDATE);
        $iid=sale_id($body['ref']??null,'sales_invoice');sale_require_invoice_line($pdo,$branch,$iid);
        if(empty($body['confirm_correction']) || (string)$body['confirm_correction']!=='CORRECT')sale_fail('Confirm the Sales correction before saving.');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);
            $inv=sale_editable_invoice($pdo,$branch,$iid);
            if($dispatchEdit)$body=sale_dispatch_edit_body($pdo,$u,$branch,$inv,$body);
            $oldCustomer=(int)$inv['customer_id'];
            $originalCust=sale_customer($pdo,$branch,$oldCustomer,true);
            $newCustomer=sale_id($body['customer_ref']??null,'customer');
            $cust=sale_customer($pdo,$branch,$newCustomer,true);
            $lineId=(int)($body['line_id']??$cust['line_id']);
            if($lineId!==(int)$cust['line_id'])sale_fail('The selected Customer does not belong to that Line. Select a customer from the new Line.');
            if(!sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]))sale_fail('The selected Line is inactive.');
            $salespersonId=sale_resolve_salesperson($pdo,$u,$branch,$body,(int)$cust['line_id'],(int)($inv['salesperson_user_id']??$inv['created_by']));
            $doc=(int)($body['document_type']??$inv['document_type']);
            if(!in_array($doc,[1,2,3,4,5],true))sale_fail('Invalid document type.');
            sale_need(sale_document_cap($doc));
            $posted=in_array($doc,[4,5],true);
            $requestedStatus=(string)($body['document_intent']??($posted?'post':'issue'));
            if (!in_array($requestedStatus,['draft','issue','post'],true)) sale_fail('Invalid document action.');
            if($posted && $requestedStatus==='issue') sale_fail('A taxable invoice must be posted, not issued as an unposted document.');
            if(!$posted && $requestedStatus==='post') sale_fail('A Quotation, Proforma or Sales Bill cannot post stock.');
            if($posted && $requestedStatus==='draft' && (int)$inv['status']===2)
                sale_fail('Posted invoices cannot become drafts without reversing their accounting.',409);
            $newStatus=$requestedStatus==='draft'?0:($posted?2:1);
            $creditBefore=sale_customer_credit_status($pdo,$branch,$newCustomer,$cust);
            // Same-page Sales Edit can convert an old draft/quotation into a
            // new posted bill. Enforce the identical overdue restriction there;
            // simple corrections of an already-posted invoice remain allowed.
            if($doc>=3 && ((int)$inv['status']!==2 || $newCustomer!==$oldCustomer)){
                sale_require_no_overdue_customer_invoice($pdo,$branch,$newCustomer,$cust);
            }
            if($newStatus===2)sale_permission(ACTION_POST);
            else sale_permission(ACTION_SAVE_DRAFT);
            $typeId=(int)($body['sales_type_ref']??0);
            if($typeId<1 || !sale_row($pdo,'SELECT id FROM sales_types WHERE id=? AND branch_id=? AND status=1',[$typeId,$branch]))sale_fail('Select an active Sales Type.');
            if($typeId!==(int)$inv['sales_type_id'])sale_need('sales_type_edit');
            $date=sale_date($body['document_date']??$inv['document_date'],'document date');
            if($date!==(string)$inv['document_date'])sale_need('date_edit');
            if((int)($body['tax_mode']??$inv['tax_mode'])!==(int)$inv['tax_mode'])sale_need('gst_toggle');
            if((int)($body['overall_discount_type']??$inv['overall_discount_type'])!==(int)$inv['overall_discount_type'] || abs((float)($body['overall_discount_value']??$inv['overall_discount_value'])-(float)$inv['overall_discount_value'])>.0001){sale_need('apply_discount');sale_need('overall_discount');}
            if((bool)($body['round_off_enabled']??false)!==(abs((float)$inv['round_off'])>.001))sale_need('round_off');
            $settlement=sale_edit_settlement($pdo,$branch,$oldCustomer,$iid);
            $oldItems=sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id FOR UPDATE',[$iid]);
            if(!$oldItems)sale_fail('Invoice has no items to update.',409);
            $before=['invoice'=>['document_no'=>$inv['document_no'],'customer_id'=>$oldCustomer,'sales_type_id'=>$inv['sales_type_id'],'document_type'=>$inv['document_type'],'grand_total'=>$inv['grand_total'],'status'=>$inv['status']], 'items'=>$oldItems,'paid'=>$settlement['paid'],'credit'=>$settlement['credit']];
            $payData=$body['payments']??[];
            if(!is_array($payData))sale_fail('Invalid payments.');
            if($newStatus!==2 && count($payData)>0)sale_fail('Quotation, Proforma and Sales Bill cannot record payments. Remove payments first.');
            if($payData){sale_need('receive_payment');sale_check_payment_modes($payData);}
            $requestedCredit=sale_num($body['credit_applied']??0,'customer credit',true,2);
            if($newStatus!==2 && $requestedCredit>0)sale_fail('Non-posted Sales cannot apply customer credit.');
            if($requestedCredit>0){sale_need('customer_credit');sale_need('allocate_payment');}
            if($newCustomer!==$oldCustomer && $requestedCredit>0 && $settlement['credit']>0){
                // Credits owned by the old customer are released, NEVER transferred to a new customer.
                // The new credit must belong to the NEW customer and pass sale_apply_credit().
                sale_customer($pdo,$branch,$newCustomer,true);
            }
            $grossPaid=0.;foreach($payData as $p){$grossPaid+=sale_num($p['amount']??0,'payment amount',false,2);}
            $body['document_type']=$doc;
            $br=sale_branch($pdo,$branch);
            $body['promotion_sales_type_id']=$typeId;
            $body['_pricing_existing_invoice']=$iid;
            $calc=sale_compute($pdo,$branch,$body,$cust,$br,sale_existing_quantity_mode($pdo,$iid));
            sale_batch_verify_preview($calc,$body);
            // Never reverse actual money just because Sales quantities/totals were edited.
            // Existing receipt/credit allocations are reattached to the corrected invoice
            // up to its new value. Excess receipt money remains unapplied advance; excess
            // return credit becomes available again from its ORIGINAL return item.
            $hasSettlements=count($settlement['allocations'])>0;
            if($hasSettlements && $newCustomer!==$oldCustomer)
                sale_fail('This invoice has posted settlements. Reconcile or release them in Customer Payments before changing the customer.',409);
            if($hasSettlements && $newStatus!==2)
                sale_fail('A settled invoice cannot become a draft or non-posted document. Reconcile the payments first.',409);
            if($hasSettlements && ($grossPaid>0.009 || $requestedCredit>0.009))
                sale_fail('Existing invoice settlements are preserved automatically. Clear payment/credit inputs in Sales Edit; use Customer Payments for additional receipts or refunds.',409);
            if(sale_money($grossPaid+$requestedCredit)>$calc['grand_total']+.009)
                sale_fail('New payment plus credit exceeds the corrected invoice total.',409);
            $isWalkin=strpos((string)$cust['customer_code'],'WALKIN-L')===0;
            if($newStatus===2 && $isWalkin){
                if($hasSettlements){
                    $alreadySettled=sale_money($settlement['paid']+$settlement['credit']);
                    if($alreadySettled>$calc['grand_total']+.009)
                        sale_fail('Walk-in invoice would have excess paid money. Reconcile/refund it in Customer Payments before reducing the invoice.',409);
                } elseif (abs($grossPaid-$calc['grand_total'])>.009 || $requestedCredit>0)
                    sale_fail('Walk-in Sales must be paid in full and cannot use customer credit.',409);
            }
            // Reverses stock issue exactly once; all changes stay inside this one transaction.
            sale_promo_reverse($pdo,$branch,$iid);
            if((int)$inv['status']===2)sale_reverse_issued($pdo,$branch,$user,$iid,true);
            // A free-item self-FK points at its paid parent. Remove children first
            // before any correction could replace a paid product line.
            $pdo->prepare('DELETE FROM sales_invoice_items WHERE sales_invoice_id=? AND is_free_item=1')->execute([$iid]);
            $itemById=[];foreach($oldItems as $item)$itemById[(int)$item['id']]=$item;
            $used=[];$promoItemIds=[];
            foreach($calc['items'] as $index=>$line){
                $raw=$body['items'][$line['source_index']]??[];
                $oldId=!empty($raw['item_ref'])?sale_id($raw['item_ref'],'sales_invoice_item'):null;
                if($oldId!==null && (!isset($itemById[$oldId])||isset($used[$oldId])))sale_fail('The selected Sales item does not belong to this invoice or is duplicated.');
                if($oldId!==null){
                    $used[$oldId]=true;
                    $prior=$itemById[$oldId];
                    if((int)$prior['product_id']!==(int)$line['product_id']){sale_need('remove_product');sale_need('add_product');}
                    $previousQty=round((float)$prior['primary_qty']*max(1,(float)$prior['secondary_conversion'])+(float)$prior['secondary_qty'],3);
                    if(abs($previousQty-(float)$line['stock_qty'])>.0001
                       || abs((float)($prior['input_primary_qty']??$prior['primary_qty'])-(float)$line['input_primary_qty'])>.0001
                       || abs((float)($prior['input_secondary_qty']??$prior['secondary_qty'])-(float)$line['input_secondary_qty'])>.0001)sale_need('quantity_edit');
                    if(abs((float)$prior['rate']-(float)$line['rate'])>.0001)sale_need('rate_edit');
                    if((int)$prior['sale_tax_type'] !== (int)$line['sale_tax_type'])sale_need('gst_toggle');
                    if($line['batch_id']!==null && (int)$prior['batch_id']!==(int)$line['batch_id'])sale_need('batch_edit');
                    if((int)$prior['discount_type']!==(int)$line['discount_type'] || abs((float)$prior['discount_value']-(float)$line['discount_value'])>.0001){sale_need('apply_discount');sale_need('product_discount');}
                }else{sale_need('add_product');}
                $itemId=sale_save_line($pdo,$iid,$line,$oldId);$promoItemIds[]=$itemId;
                if($newStatus===2)sale_stock_out($pdo,$branch,$user,$iid,$itemId,$line,$date);
            }
            foreach($oldItems as $oldItem){if(isset($used[(int)$oldItem['id']]) || (int)($oldItem['is_free_item']??0)===1)continue;
                sale_need('remove_product');
                $pdo->prepare('DELETE FROM sales_invoice_items WHERE id=? AND sales_invoice_id=?')->execute([$oldItem['id'],$iid]);
            }
            if(!empty($calc['promotion']['gifts'])){
                foreach($calc['promotion']['gifts'] as $gift){
                    $free=sale_promo_free_line($pdo,$branch,$gift);
                    $freeId=sale_save_line($pdo,$iid,$free);
                    $parent=$promoItemIds[(int)$gift['parent_index']]??null;
                    if(!$parent)sale_fail('Promotional item parent missing.',409);
                    $pdo->prepare('UPDATE sales_invoice_items SET is_free_item=1,parent_item_id=? WHERE id=? AND sales_invoice_id=?')->execute([$parent,$freeId,$iid]);
                    if($newStatus===2)sale_stock_out($pdo,$branch,$user,$iid,$freeId,$free,$date);
                }
            }
            $newNo=$doc===(int)$inv['document_type']?(string)$inv['document_no']:sale_seq($pdo,$branch,$doc,$date);
            $address=sale_document_address($body,$cust);
            $s=$pdo->prepare('UPDATE sales_invoices SET document_type=?,document_no=?,document_date=?,customer_id=?,line_id=?,salesperson_user_id=?,sales_type_id=?,customer_name=?,customer_gstin=?,customer_address=?,customer_state_code=?,branch_state_code=?,tax_mode=?,overall_discount_type=?,overall_discount_value=?,round_off=?,grand_total=?,status=?,updated_at=NOW() WHERE id=? AND branch_id=?');
            $s->execute([$doc,$newNo,$date,$newCustomer,(int)$cust['line_id'],$salespersonId,$typeId,$cust['customer_name'],$cust['gstin']?:null,$address,sale_state_snapshot($cust['state_code']??null),sale_state_snapshot($br['state_code']??null),$calc['tax_mode'],$calc['overall_discount_type'],$calc['overall_discount_value'],$calc['round_off'],$calc['grand_total'],$newStatus,$iid,$branch]);
            // Reallocate existing settlement sources WITHOUT reversing account movements
            // or cancelling customer_transactions. All inside this transaction.
            if($hasSettlements) sale_reallocate_invoice($pdo,$branch,$oldCustomer,$iid,$calc['grand_total']);
            $newReceipt=null;
            if($newStatus===2 && !$hasSettlements){
                if($requestedCredit>0)sale_apply_credit($pdo,$branch,$newCustomer,$cust,$iid,$requestedCredit);
                if(count($payData)>0){
                    $newReceipt=sale_receipt($pdo,$branch,$user,$newCustomer,$date,$payData,3,$iid);
                    $remainder=sale_settle_fifo($pdo,$branch,$newCustomer,1,(int)$newReceipt['receipt_id'],$newReceipt['paid'],3,$iid);
                    if($remainder>.009)sale_fail('New payment was not fully allocated. Reduce payment to invoice balance.',409);
                }
            }
            sale_promo_record($pdo,$branch,$iid,$newCustomer,$date,$user,$calc['promotion'],$promoItemIds,$newStatus===2);
            sale_save_tax_choice($pdo,$branch,$user,$iid,$calc,$cust,$br,ACTION_UPDATE);
            sale_coupon_snapshot($pdo,$branch,$user,$iid,(string)($body['coupon_code']??''),ACTION_UPDATE);
            audit_log($user,ACTION_UPDATE,['company_id'=>(int)($u['company_id']??0),'branch_id'=>$branch,'menu_id'=>(int)(menu_by_path('sales-list.php')['id']??0)?:null,'record_id'=>$iid,'old_data'=>$before,'new_data'=>['action'=>'full_sales_correction','document_no'=>$newNo,'customer_id'=>$newCustomer,'sales_type_id'=>$typeId,'document_type'=>$doc,'status'=>$newStatus,'total'=>$calc['grand_total'],'new_payment'=>$grossPaid,'new_credit'=>$requestedCredit,'old_receipts_preserved'=>true,'replacement_receipt'=>$newReceipt['receipt_no']??null]]);
            sale_require_credit_limit_not_increased($pdo,$branch,$newCustomer,$cust,$creditBefore);
            $pdo->commit();json_success('Sales updated. Posted customer receipts preserved; settlement excess released as original-source advance or credit.',['ref'=>encryptReference('sales_invoice',$iid),'document_no'=>$newNo,'grand_total'=>$calc['grand_total'],'paid'=>sale_money($grossPaid),'credit_applied'=>$requestedCredit,'status'=>$newStatus]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='cancel_sale'){
        require_permission('sales-list.php', 4);
        $iid=sale_id($body['ref']??null,'sales_invoice');sale_require_invoice_line($pdo,$branch,$iid);
        if(trim((string)($body['confirm']??''))!=='CANCEL')sale_fail('Confirm cancellation of the Sales document.');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);$inv=sale_editable_invoice($pdo,$branch,$iid);sale_customer($pdo,$branch,(int)$inv['customer_id'],true);
            $isWalkin=sale_row($pdo,'SELECT customer_code FROM customers WHERE id=? AND branch_id=?',[$inv['customer_id'],$branch]);
            if(strpos((string)($isWalkin['customer_code']??''),'WALKIN-L')===0){
                $paid=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) amount FROM customer_transaction_allocations WHERE branch_id=? AND target_type=2 AND target_id=? AND status=1',[$branch,$iid]);
                if((float)$paid['amount']>0)sale_fail('Paid Walk-in sales cannot be cancelled into a shared customer advance. Arrange a documented customer refund first.',409);
            }
            sale_promo_reverse($pdo,$branch,$iid);
            if((int)$inv['status']===2)sale_reverse_issued($pdo,$branch,$user,$iid,false);
            // Do not reverse real cash/bank receipts here: it would incorrectly claim money was refunded.
            // Release invoice-specific allocations; receipt money remains as customer unapplied credit.
            $pdo->prepare('UPDATE customer_transaction_allocations SET status=0 WHERE branch_id=? AND target_type=2 AND target_id=? AND status=1')->execute([$branch,$iid]);
            $pdo->prepare('UPDATE sales_invoices SET status=3,updated_at=NOW() WHERE id=? AND branch_id=?')->execute([$iid,$branch]);
            audit_log($user,4,['company_id'=>(int)($u['company_id']??0),'branch_id'=>$branch,'record_id'=>$iid,'old_data'=>['status'=>$inv['status'],'grand_total'=>$inv['grand_total']],'new_data'=>['action'=>'cancel_sale','stock_reversed'=>(int)$inv['status']===2,'cash_payments_preserved'=>true]]);
            $pdo->commit();json_success('Sale cancelled. Sold batch stock restored and invoice allocations released. Received money has NOT been refunded; reconcile as customer advance or issue refund separately.');
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='cancel_return'){
        require_permission('sales-return-list.php', 4);
        $rid=sale_id($body['ref']??null,'sales_return');
        if(trim((string)($body['confirm']??''))!=='CANCEL')sale_fail('Confirm cancellation of the Sales Return.');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);
            $r=sale_row($pdo,'SELECT sr.*,si.customer_id FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id WHERE sr.id=? AND sr.branch_id=? FOR UPDATE',[$rid,$branch]);
            if(!$r||(int)$r['status']!==1)sale_fail('Only posted Sales Returns can be cancelled.',409);
            sale_customer($pdo,$branch,(int)$r['customer_id'],true);
            $parts=sale_check_return_reverse($pdo,$branch,$rid,(int)$r['sales_invoice_id']);
            $removedCredit=0.0;
            foreach($parts as $part){
                if((int)$part['settlement_type']!==1)continue;
                $used=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) AS amount FROM customer_transaction_allocations WHERE branch_id=? AND source_type=2 AND source_id=? AND status=1',[$branch,$part['id']]);
                $removedCredit+=max(0,sale_money((float)$part['return_amount']-(float)($used['amount']??0)));
            }
            $removedCredit=sale_money($removedCredit);
            sale_reverse_return($pdo,$branch,$user,$rid,$parts);
            $pdo->prepare('UPDATE sales_returns SET status=2 WHERE id=? AND branch_id=?')->execute([$rid,$branch]);
            audit_log($user,4,['company_id'=>(int)($u['company_id']??0),'branch_id'=>$branch,'record_id'=>$rid,'new_data'=>['action'=>'cancel_sales_return','stock_and_credit_reversed'=>true,'customer_credit_removed'=>$removedCredit]]);
            $pdo->commit();json_success('Sales Return cancelled. Customer credit and return stock were reversed; the original Sales invoice remains unchanged.',[
                'customer_credit_removed'=>$removedCredit
            ]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='edit_return'){
        require_permission('sales-return-list.php', ACTION_UPDATE);
        $rid=sale_id($body['ref']??null,'sales_return');$date=sale_date($body['return_date']??date('Y-m-d'),'return date');
        $incoming=$body['items']??null;if(!is_array($incoming)||!$incoming) sale_fail('Select at least one return item.');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);
            $r=sale_row($pdo,'SELECT sr.*,si.customer_id,si.document_date,si.tax_mode AS invoice_tax_mode FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id WHERE sr.id=? AND sr.branch_id=? FOR UPDATE',[$rid,$branch]);
            if(!$r||(int)$r['status']!==1)sale_fail('Only posted Sales Returns can be edited.',409);
            if($date<(string)$r['document_date'])sale_fail('Return date cannot precede original invoice date.');
            $customer=(int)$r['customer_id'];$original=(int)$r['sales_invoice_id'];sale_customer($pdo,$branch,$customer,true);
            $old=sale_check_return_reverse($pdo,$branch,$rid,$original);
            $byId=[];foreach($old as $p)$byId[(int)$p['id']]=$p;
            if(count($incoming)!==count($old))sale_fail('Edit each existing return item; add a new return separately.');
            $used=[];$calcs=[];
            foreach($incoming as $item){
                if(!is_array($item))sale_fail('Invalid return row.');
                $id=sale_id($item['return_item_ref']??null,'sales_return_item');
                if(!isset($byId[$id])||isset($used[$id]))sale_fail('Unexpected or duplicate return item.');$used[$id]=true;
            }
            // Exclude this return from outstanding/partial-return calculations during recalculation.
            $pdo->prepare('UPDATE sales_returns SET status=0 WHERE id=? AND branch_id=?')->execute([$rid,$branch]);
            sale_reverse_return($pdo,$branch,$user,$rid,$old);
            foreach($incoming as $input){
                $id=sale_id($input['return_item_ref'],'sales_return_item');$priorItem=$byId[$id];
                $invoiceItem=sale_row($pdo,'SELECT * FROM sales_invoice_items WHERE id=? AND sales_invoice_id=? FOR UPDATE',[$priorItem['sales_invoice_item_id'],$original]);
                if(!$invoiceItem)sale_fail('Original invoice item is unavailable.',409);
                $conv=max(1,(float)$invoiceItem['secondary_conversion']);
                $qtyData=sale_return_quantity_values($invoiceItem,$input);
                $prim=$qtyData['primary_qty'];$sec=$qtyData['secondary_qty'];$qty=$qtyData['quantity'];
                $sold=round((float)$invoiceItem['primary_qty']*$conv+(float)$invoiceItem['secondary_qty'],3);
                $prev=sale_row($pdo,'SELECT COALESCE(SUM(ri.primary_qty*sii.secondary_conversion+ri.secondary_qty),0) qty,COALESCE(SUM(ri.taxable_amount),0) taxable,COALESCE(SUM(ri.cgst_amount),0) cgst,COALESCE(SUM(ri.sgst_amount),0) sgst,COALESCE(SUM(ri.igst_amount),0) igst FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id JOIN sales_invoice_items sii ON sii.id=ri.sales_invoice_item_id WHERE ri.sales_invoice_item_id=? AND sr.status=1',[$invoiceItem['id']]);
                if($qty+(float)$prev['qty']>$sold+0.0001)sale_fail('Return quantity exceeds remaining quantity sold.',409);
                $issued=sale_rows($pdo,"SELECT batch_id,SUM(qty_out) qty FROM stock_transactions WHERE branch_id=? AND reference_type='sales_invoice_item' AND reference_id=? AND transaction_type=2 AND NOT EXISTS(SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=stock_transactions.branch_id AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5 AND fix.reference_id=stock_transactions.id) GROUP BY batch_id",[$branch,$invoiceItem['id']]);
                $batchId=$priorItem['batch_id']===null?null:(int)$priorItem['batch_id'];$issuedBatch=0.;foreach($issued as $move)if(($move['batch_id']===null?null:(int)$move['batch_id'])===$batchId)$issuedBatch+=(float)$move['qty'];
                if($issuedBatch<=0)sale_fail('Original issued batch is missing.',409);
                $usedBatch=sale_row($pdo,'SELECT COALESCE(SUM(ri.primary_qty*?+ri.secondary_qty),0) qty FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id WHERE ri.sales_invoice_item_id=? AND ri.batch_id <=> ? AND sr.status=1',[$conv,$invoiceItem['id'],$batchId]);
                if($qty+(float)$usedBatch['qty']>$issuedBatch+0.0001)sale_fail('Return quantity exceeds remaining stock issued from this batch.',409);
                if((int)$r['invoice_tax_mode']===1 && (float)$invoiceItem['gst_rate']>0.001 && (float)$invoiceItem['taxable_amount']>0.005 &&
                   sale_money((float)$invoiceItem['cgst_amount']+(float)$invoiceItem['sgst_amount']+(float)$invoiceItem['igst_amount'])<0.005)
                    sale_fail('Original Sales invoice GST snapshot is missing. Correct the original invoice before editing this Return.',409);
                $portion=$qty/$sold;$final=abs(($sold-(float)$prev['qty'])-$qty)<0.0001;
                $tax=[];foreach(['taxable_amount'=>'taxable','cgst_amount'=>'cgst','sgst_amount'=>'sgst','igst_amount'=>'igst'] as $col=>$alias){$remain=max(0,(float)$invoiceItem[$col]-(float)$prev[$alias]);$tax[$col]=$final?sale_money($remain):sale_money(min($remain,(float)$invoiceItem[$col]*$portion));}
                $amount=sale_money(array_sum($tax));
                // Edit keeps the same return-item IDs, but resets eligible non-refunded
                // legacy items to the credit-source settlement type. Paid refunds and
                // externally allocated credits were checked before any stock changes.
                $settlement=1;
                $restock=!empty($input['restock'])?1:0;
                if($restock && strcasecmp(trim((string)($input['reason']??'')),'Expired')===0)
                    sale_fail('Expired products cannot be restocked into saleable batch inventory.',422);
                if($restock && $batchId!==null){$s=$pdo->prepare('UPDATE product_batches SET stock_qty=stock_qty+?,updated_by=? WHERE id=? AND branch_id=?');$s->execute([$qty,$user,$batchId,$branch]);if($s->rowCount()!==1)sale_fail('Batch not found for return.',409);}
                if($restock){
                    $costRow=sale_row($pdo,"SELECT COALESCE(SUM(rate*qty_out)/NULLIF(SUM(qty_out),0),0) cost FROM stock_transactions WHERE branch_id=? AND reference_type='sales_invoice_item' AND reference_id=? AND batch_id <=> ? AND transaction_type=2 AND NOT EXISTS(SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=stock_transactions.branch_id AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5 AND fix.reference_id=stock_transactions.id)",[$branch,$invoiceItem['id'],$batchId]);
                    $cost=(float)($costRow['cost']??0);
                    $s=$pdo->prepare("INSERT INTO stock_transactions(branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at) VALUES (?,?,?,4,'sales_return_item',?,?,?,0,?,?,NOW())");
                    $s->execute([$branch,$invoiceItem['product_id'],$batchId,$id,$date,$qty,$cost,$user]);
                    if ($batchId===null) sale_opening_source($pdo,$branch,(int)$invoiceItem['product_id'],(int)$pdo->lastInsertId(),
                        min($qty,max(0,sale_item_opening_issued($pdo,$branch,(int)$invoiceItem['id'])-sale_item_opening_returned($pdo,$branch,(int)$invoiceItem['id']))));
                }
                $s=$pdo->prepare('UPDATE sales_return_items SET primary_qty=?,secondary_qty=?,taxable_amount=?,cgst_amount=?,sgst_amount=?,igst_amount=?,return_amount=?,settlement_type=?,restock=?,return_reason=?,input_primary_qty=?,input_secondary_qty=?,quantity_mode=? WHERE id=? AND sales_return_id=?');
                $s->execute([$prim,$sec,$tax['taxable_amount'],$tax['cgst_amount'],$tax['sgst_amount'],$tax['igst_amount'],$amount,$settlement,$restock,substr(trim((string)($input['reason']??'')),0,100),$qtyData['input_primary_qty'],$qtyData['input_secondary_qty'],$qtyData['quantity_mode'],$id,$rid]);
                $calcs[]=['id'=>$id,'amount'=>$amount];
            }
            $pdo->prepare('UPDATE sales_returns SET return_date=?,status=1 WHERE id=? AND branch_id=?')->execute([$date,$rid,$branch]);
            $newTotal=sale_money(array_sum(array_column($calcs,'amount')));
            // Old allocations from this return have been reversed. Rebuild the
            // original + opening + older invoices in FIFO order atomically.
            $targets=sale_return_due_targets($pdo,$branch,$customer,$original,$date);
            $due=0.0;$other=0.0;
            foreach($targets as $t){if((int)$t['type']===2 && $t['id']===$original)$due+=(float)$t['due'];else $other+=(float)$t['due'];}
            $split=sale_return_split($newTotal,$due,0.0,$other);
            $adj=$split['adjustment'];
            $applied=sale_return_allocate_old_dues($pdo,$branch,$customer,$calcs,$targets);
            if(abs($applied['original']-$adj)>0.005 || abs($applied['older']-$split['older_adjustment'])>0.005)
                sale_fail('Old customer outstanding could not be recalculated.',409);
            audit_log($user,ACTION_UPDATE,['company_id'=>(int)($u['company_id']??0),'branch_id'=>$branch,'record_id'=>$rid,'old_data'=>['return_date'=>$r['return_date'],'items'=>$old],'new_data'=>['action'=>'edit_sales_return','return_total'=>sale_money(array_sum(array_column($calcs,'amount')))]]);
            $newCredit=$split['customer_credit'];
            $pdo->commit();json_success('Sales Return updated. Stock, GST and customer credit have been recalculated.',[
                'ref'=>encryptReference('sales_return',$rid),
                'total'=>$newTotal,
                'refund_paid'=>0.0,
                'invoice_adjustment'=>$adj,
                'older_dues_adjustment'=>$split['older_adjustment'],
                'customer_credit'=>$newCredit
            ]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    if($action==='ensure_walkin_customer'){
        // Explicit Walk-in action is scoped to a branch and Line and requires Sales Post.
        // Reuse one account per Line: no fake mobile, GSTIN, or State Code is created.
        sale_permission(ACTION_POST);
        $lineId=(int)($body['line_id']??0);
        if($lineId<1)sale_fail('Select a Line before using Walk-in Customer.');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();
        try{
            sale_branch($pdo,$branch,true); // Serializes first-time account creation.
            if(!sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]) || !sale_line_allowed($pdo,$u,$branch,$lineId)) sale_fail('Selected Line is not available to your login.',403);
            $code='WALKIN-L'.$lineId;
            $r=sale_row($pdo,'SELECT id,customer_code,customer_name,mobile,sales_type_id,line_id,status FROM customers WHERE branch_id=? AND customer_code=? FOR UPDATE',[$branch,$code]);
            if(!$r){
                $type=sale_row($pdo,'SELECT id FROM sales_types WHERE branch_id=? AND status=1 ORDER BY id LIMIT 1',[$branch]);
                if(!$type)sale_fail('Create an active Sales Type before billing Walk-in Customers.');
                $stmt=$pdo->prepare("INSERT INTO customers (branch_id,customer_code,customer_name,mobile,gstin,sales_type_id,line_id,state_name,state_code,opening_balance,opening_balance_type,credit_limit,credit_days,status,created_by,updated_by) VALUES (?,?,?,'',NULL,?,?,NULL,NULL,0,1,0,0,1,?,?)");
                $stmt->execute([$branch,$code,'Walk-in Customer',(int)$type['id'],$lineId,$user,$user]);
                $r=sale_row($pdo,'SELECT id,customer_code,customer_name,mobile,sales_type_id,line_id,status FROM customers WHERE id=? AND branch_id=?',[(int)$pdo->lastInsertId(),$branch]);
            }
            if((int)$r['status']!==1)sale_fail('Walk-in Customer is inactive for this Line. Activate it in Customer Master.');
            $r['ref']=encryptReference('customer',(int)$r['id']);unset($r['id']);
            $pdo->commit();
            json_success('Walk-in Customer ready. Collect full payment before posting.',['customer'=>$r]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if(in_array($action,['save','post','issue'],true)){
        sale_diagnostic_stage('Validate Sales request and permissions');
        $posting=$action==='post';
        $issuing=$action==='issue';
        sale_permission($posting?ACTION_POST:ACTION_SAVE_DRAFT);
        $documentType=(int)($body['document_type']??4);
        if($posting && !in_array($documentType,[4,5],true))sale_fail('Only Final Invoice or Line Sale can post stock.');
        if($issuing && !in_array($documentType,[1,2,3],true))sale_fail('Only Quotation, Proforma or Sales Bill can be issued without stock posting.');
        sale_need(sale_document_cap($documentType));
        if((int)($body['tax_mode']??1)===0) sale_need('gst_toggle');
        if(!empty($body['round_off_enabled']))sale_need('round_off');
        if((float)($body['overall_discount_value']??0)>0){sale_need('apply_discount');sale_need('overall_discount');}
        if((float)($body['promotion_discount']??0)>0){sale_need('apply_discount');sale_need('promotion_discount');}
        if((float)($body['credit_applied']??0)>0){sale_need('customer_credit');sale_need('allocate_payment');}
        if(($body['document_date']??date('Y-m-d'))!==date('Y-m-d'))sale_need('date_edit');
        $customer=sale_id($body['customer_ref']??null,'customer');$docDate=sale_date($body['document_date']??date('Y-m-d'),'document date');
        $ref=trim((string)($body['ref']??''));$existing=$ref!==''?sale_id($ref,'sales_invoice'):null;
        sale_diagnostic_stage('Start Sales database transaction');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();
        try{
            sale_diagnostic_stage('Lock and validate branch and customer');
            sale_branch($pdo,$branch,true);$cust=sale_customer($pdo,$branch,$customer,true);$br=sale_branch($pdo,$branch);
            $creditBefore=sale_customer_credit_status($pdo,$branch,$customer,$cust);
            // Block every NEW Sales Bill / Final Invoice / Line Sale (Cash, UPI,
            // Bank, Cheque, and Credit). Quotation/Proforma remain permitted.
            // This also rechecks a previously saved draft when it is issued/posted.
            if($documentType>=3){
                sale_diagnostic_stage('Verify overdue customer credit days before billing');
                sale_require_no_overdue_customer_invoice($pdo,$branch,$customer,$cust);
            }
            // Invoice line is derived from Customer Master. Reject a mismatched UI line.
            if(isset($body['line_id']) && $body['line_id'] !== '') {
                $lineId = positive_id($body['line_id'], 'line_id');
                if($lineId !== (int)$cust['line_id']) sale_fail('Selected line does not match this customer.');
                $line = sale_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$lineId,$branch]);
                if(!$line) sale_fail('Selected line is not active in your branch.');
            }
            // Employee assignment is checked inside the same transaction as posting.
            $existingSeller=null;
            if($existing!==null){
                $sellerOld=sale_row($pdo,'SELECT salesperson_user_id,created_by FROM sales_invoices WHERE id=? AND branch_id=? FOR UPDATE',[$existing,$branch]);
                if(!$sellerOld) sale_fail('Sales document not found.',404);
                $existingSeller=(int)($sellerOld['salesperson_user_id']??$sellerOld['created_by']);
            }
            $salespersonId=sale_resolve_salesperson($pdo,$u,$branch,$body,(int)$cust['line_id'],$existingSeller);
            $saleType=(int)$cust['sales_type_id'];if(!empty($body['sales_type_ref'])){$saleType=positive_id($body['sales_type_ref'],'sales_type_id');}
            $typeRow=sale_row($pdo,'SELECT id FROM sales_types WHERE id=? AND branch_id=? AND status=1',[$saleType,$branch]);if(!$typeRow)sale_fail('Invalid Sales Type.');
            if($saleType !== (int)$cust['sales_type_id'])sale_need('sales_type_edit');
            $body['promotion_sales_type_id']=$saleType;
            sale_diagnostic_stage('Calculate product pricing, promotions and GST');
            if($existing!==null && sale_row($pdo,'SELECT it.id FROM sales_invoice_items it JOIN sales_invoices si ON si.id=it.sales_invoice_id WHERE si.id=? AND si.branch_id=? AND it.batch_price_group>0 LIMIT 1',[$existing,$branch]))sale_fail('Open this saved batch-priced document from Sales List to edit or convert it.',409);
            $body['_pricing_existing_invoice']=$existing??0;
            $calc=sale_compute($pdo,$branch,$body,$cust,$br,$existing!==null?sale_existing_quantity_mode($pdo,$existing):sale_quantity_mode($branch));
            sale_batch_verify_preview($calc,$body);
            sale_diagnostic_stage('Generate or verify Sales document number');
            if($existing!==null){
                $inv=sale_row($pdo,'SELECT * FROM sales_invoices WHERE id=? AND branch_id=? FOR UPDATE',[$existing,$branch]);
                if(!$inv || !in_array((int)$inv['status'],[0,1],true)) sale_fail('Only unposted documents can be updated or converted.',409);
                sale_require_invoice_line($pdo,$branch,$existing);
                // Conversion changes type on the SAME document row and assigns the new type's number.
                $id=$existing;$number=(int)$inv['document_type']===$documentType?$inv['document_no']:sale_seq($pdo,$branch,$documentType,$docDate);
            }else{$id=null;$number=sale_seq($pdo,$branch,$documentType,$docDate);}
            $documentAddress=sale_document_address($body,$cust);
            $params=[$branch,$documentType,$number,$docDate,$customer,$saleType,$cust['customer_name'],($cust['gstin'] ?: null),$documentAddress,sale_state_snapshot($cust['state_code']??null),sale_state_snapshot($br['state_code']??null),$calc['tax_mode'],$calc['overall_discount_type'],$calc['overall_discount_value'],$calc['round_off'],$calc['grand_total'],$posting?2:($issuing?1:0),$user];
            sale_diagnostic_stage('Insert or update Sales invoice header');
            if($id===null){
                $s=$pdo->prepare('INSERT INTO sales_invoices(branch_id,document_type,document_no,document_date,customer_id,line_id,salesperson_user_id,sales_type_id,customer_name,customer_gstin,customer_address,customer_state_code,branch_state_code,tax_mode,overall_discount_type,overall_discount_value,round_off,grand_total,status,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())');
                $paramsWithLine=$params;array_splice($paramsWithLine,5,0,[(int)$cust['line_id'],$salespersonId]);
                $s->execute($paramsWithLine);$id=(int)$pdo->lastInsertId();
            }else{
                $s=$pdo->prepare('UPDATE sales_invoices SET document_type=?,document_no=?,document_date=?,customer_id=?,line_id=?,salesperson_user_id=?,sales_type_id=?,customer_name=?,customer_gstin=?,customer_address=?,customer_state_code=?,branch_state_code=?,tax_mode=?,overall_discount_type=?,overall_discount_value=?,round_off=?,grand_total=?,status=?,updated_at=NOW() WHERE id=? AND branch_id=? AND status IN (0,1)');
                $s->execute([$documentType,$number,$docDate,$customer,(int)$cust['line_id'],$salespersonId,$saleType,$cust['customer_name'],($cust['gstin'] ?: null),$params[8],sale_state_snapshot($cust['state_code']??null),sale_state_snapshot($br['state_code']??null),$calc['tax_mode'],$calc['overall_discount_type'],$calc['overall_discount_value'],$calc['round_off'],$calc['grand_total'],$posting?2:($issuing?1:0),$id,$branch]);
            }
            // Freeze the due date on the new/current unposted bill so later changes
            // to Customer Master credit days do not retroactively move this bill.
            if($documentType>=3){
                $pdo->prepare('UPDATE sales_invoices SET due_date=DATE_ADD(document_date, INTERVAL ? DAY) WHERE id=? AND branch_id=?')
                    ->execute([max(0,(int)$cust['credit_days']),$id,$branch]);
            }
            sale_diagnostic_stage('Validate and save Sales invoice items');
            // Old unposted reward rows are preview-only; replace them from current
            // rules rather than treating a free row as a user-entered paid product.
            if($existing!==null)$pdo->prepare('DELETE FROM sales_invoice_items WHERE sales_invoice_id=? AND is_free_item=1')->execute([$id]);
            $old=$existing!==null?sale_rows($pdo,'SELECT * FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id',[$id]):[];
            // The UI cannot grant permissions: verify each submitted line against the persisted draft.
            $oldById = [];
            foreach ($old as $originalLine) $oldById[(int)$originalLine['id']] = $originalLine;
            $itemRows = $body['items'] ?? [];
            foreach ($calc['items'] as $i => $line) {
                $raw = $itemRows[$line['source_index']] ?? [];
                $existingId = !empty($raw['item_ref']) ? sale_id($raw['item_ref'], 'sales_invoice_item') : (isset($old[$i]) ? (int)$old[$i]['id'] : null);
                $before = $existingId && isset($oldById[$existingId]) ? $oldById[$existingId] : null;
                if (!$before || (int)$before['product_id'] !== (int)$line['product_id']) sale_need('add_product');
                if ($before) {
                    if (abs((float)$before['primary_qty']-$line['primary_qty'])>0.0001 || abs((float)$before['secondary_qty']-$line['secondary_qty'])>0.0001
                        || abs((float)($before['input_primary_qty']??$before['primary_qty'])-(float)$line['input_primary_qty'])>0.0001
                        || abs((float)($before['input_secondary_qty']??$before['secondary_qty'])-(float)$line['input_secondary_qty'])>0.0001) sale_need('quantity_edit');
                    if ((int)($before['batch_id']??0)!==(int)($line['batch_id']??0)) sale_need('batch_edit');
                } else {
                    // Adding a product initializes exactly one primary unit when quantity editing is forbidden.
                    if (abs((float)($raw['primary_qty']??0)-1)>0.0001 || abs((float)($raw['secondary_qty']??0))>0.0001) sale_need('quantity_edit');
                    if ($line['batch_id'] !== null || trim((string)($raw['batch']??''))!=='' || !empty($raw['batch_ref'])) sale_need('batch_edit');
                }
                if (empty($line['server_batch_rate']) && (!$before || abs((float)$before['rate']-$line['rate']) > .009)) {
                    $expectedRate=sale_default_primary_rate($pdo,$branch,$saleType,$line['product']);
                    if(abs($expectedRate-$line['rate'])>.009)sale_need('rate_edit');
                }
                if ($line['discount_value'] > 0) {sale_need('apply_discount');sale_need('product_discount');}
            }
            if ($existing !== null && count($old) > count($calc['items'])) sale_need('remove_product');
            $newIds=[];
            foreach($calc['items'] as $idx=>$l){
                // Existing client line IDs may be supplied for safe UPDATE; otherwise draft rows are reused by position.
                $itemRef=$body['items'][$l['source_index']]['item_ref']??null;
                $oldId=$itemRef?sale_id($itemRef,'sales_invoice_item'):(empty($l['server_batch_rate'])&&isset($old[$idx])?(int)$old[$idx]['id']:null);
                if($oldId!==null && !in_array($oldId,array_map('intval',array_column($old,'id')),true))sale_fail('Item does not belong to this draft.');
                sale_diagnostic_stage('Save Sales invoice item '.($idx + 1));
                $iid=sale_save_line($pdo,$id,$l,$oldId);$newIds[]=$iid;
                if($posting){
                    sale_diagnostic_stage('Issue stock for Sales item '.($idx + 1));
                    sale_stock_out($pdo,$branch,$user,$id,$iid,$l,$docDate);
                }
            }
            foreach($old as $r){if(!in_array((int)$r['id'],$newIds,true)){sale_need('remove_product');$s=$pdo->prepare('DELETE FROM sales_invoice_items WHERE sales_invoice_id=? AND id=?');$s->execute([$id,$r['id']]);}}
            // Save actual free lines on posting, with a parent link to the
            // qualifying paid item. Zero price must not be included in revenue.
            if(!empty($calc['promotion']['gifts'])){
                foreach($calc['promotion']['gifts'] as $giftIndex=>$gift){
                    $free=$calc['gift_plans'][$giftIndex]??sale_promo_free_line($pdo,$branch,$gift);
                    $freeId=sale_save_line($pdo,$id,$free);
                    $parent=$newIds[(int)$gift['parent_index']]??null;
                    if(!$parent) sale_fail('scheme parent item missing.',409);
                    $pdo->prepare('UPDATE sales_invoice_items SET is_free_item=1,parent_item_id=? WHERE id=? AND sales_invoice_id=?')->execute([$parent,$freeId,$id]);
                    if($posting)sale_stock_out($pdo,$branch,$user,$id,$freeId,$free,$docDate);
                }
            }
            $receipt=null;$creditApplied=0.;
            sale_diagnostic_stage('Post stock and process Sales settlement');
            if($posting){
                $payData=$body['payments']??[];
                if(!is_array($payData))sale_fail('Invalid payments.');
                if($payData){sale_need('receive_payment');sale_check_payment_modes($payData);}
                $requestCredit=sale_num($body['credit_applied']??0,'credit used',true,2);
                if($requestCredit>$calc['grand_total'])sale_fail('Credit exceeds the invoice total.');
                if($requestCredit>0)$creditApplied=sale_apply_credit($pdo,$branch,$customer,$cust,$id,$requestCredit);
                $payData=$body['payments']??[];if(!is_array($payData))sale_fail('Invalid payments.');
                $receipt=sale_receipt($pdo,$branch,$user,$customer,$docDate,$payData,3,$id);
                $paid=$receipt['paid'];$owed=sale_money($calc['grand_total']-$creditApplied);
                if(strpos((string)$cust['customer_code'],'WALKIN-L')===0 && ($creditApplied>0 || $paid+0.009<$calc['grand_total']))
                    sale_fail('Walk-in Customer requires full payment; customer credit and unpaid Walk-in invoices are not allowed.');
                if($paid>0){$applied=min($owed,$paid);sale_alloc($pdo,$branch,$customer,1,$receipt['receipt_id'],2,$id,$applied);}
                // Excess receipt remains unapplied advance; this is deliberate.
            }else if(!empty($body['payments']) || sale_num($body['credit_applied']??0,'credit',true,2)>0){sale_fail('Draft cannot record payments or use customer credit.');}
            // Cashback is created AFTER the current invoice's settlements, so it
            // can be used only on a future invoice—not on its own generating sale.
            sale_diagnostic_stage('Save promotions and Sale audit snapshots');
            sale_promo_record($pdo,$branch,$id,$customer,$docDate,$user,$calc['promotion'],$newIds,$posting);
            sale_save_tax_choice($pdo,$branch,$user,$id,$calc,$cust,$br,$posting?ACTION_POST:ACTION_SAVE_DRAFT);
            sale_coupon_snapshot($pdo,$branch,$user,$id,(string)($body['coupon_code']??''),$posting?ACTION_POST:ACTION_SAVE_DRAFT);
            sale_diagnostic_stage('Verify customer credit amount and days');
            if($documentType>=3) sale_require_credit_limit_not_increased($pdo,$branch,$customer,$cust,$creditBefore);
            sale_diagnostic_stage('Commit Sales transaction');
            $pdo->commit();
            // A nonessential, best-effort UI activity record must never change the
            // outcome of an already committed invoice.
            try { sale_audit($u,$posting?ACTION_POST:ACTION_SAVE_DRAFT,$id,$action); }
            catch (Throwable $auditError) { error_log('Sales supplementary audit failed: '.$auditError->getMessage()); }
            sale_diagnostic_stage('Sales save committed');
            json_success($posting?'Sales invoice posted.':($issuing?'Sales document generated.':'Draft saved.'),['ref'=>encryptReference('sales_invoice',$id),'document_no'=>$number,'status'=>$posting?2:($issuing?1:0),'totals'=>['grand_total'=>$calc['grand_total'],'round_off'=>$calc['round_off'],'paid'=>$receipt['paid']??0.,'credit_applied'=>$creditApplied],'receipt_no'=>$receipt['receipt_no']??null],$existing===null?201:200);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='receipt'){
        sale_permission(ACTION_RECEIVE_PAYMENT);
        if(!is_array($body['payments']??null))sale_fail('Invalid payments.');
        sale_check_payment_modes($body['payments']);
        $id=sale_id($body['customer_ref']??null,'customer');$method=(int)($body['payment_for']??2);if(!in_array($method,[1,2,3,4],true))sale_fail('Invalid settlement option.');
        $target=$method===3?sale_id($body['invoice_ref']??null,'sales_invoice'):null;
        $date=sale_date($body['transaction_date']??date('Y-m-d'),'receipt date');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);sale_customer($pdo,$branch,$id,true);
            if($target!==null)sale_invoice_outstanding($pdo,$branch,$id,$target);
            $receipt=sale_receipt($pdo,$branch,$user,$id,$date,$body['payments']??[],$method,$target);
            if(!$receipt['receipt_id'])sale_fail('A receipt needs at least one payment detail.');
            $remaining=sale_settle_fifo($pdo,$branch,$id,1,$receipt['receipt_id'],$receipt['paid'],$method,$target);
            $pdo->commit();sale_audit($u,ACTION_RECEIVE_PAYMENT,$receipt['receipt_id'],'receipt');
            json_success('Customer receipt posted.',['receipt_no'=>$receipt['receipt_no'],'received'=>$receipt['paid'],'unallocated_advance'=>$remaining]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='return'){
        sale_permission(ACTION_RETURN);
        $original=sale_id($body['invoice_ref']??null,'sales_invoice');sale_require_invoice_line($pdo,$branch,$original);$date=sale_date($body['return_date']??date('Y-m-d'),'return date');
        $rows=$body['items']??null;if(!is_array($rows)||!$rows||count($rows)>100)sale_fail('Return items required.');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);
            $inv=sale_row($pdo,'SELECT * FROM sales_invoices WHERE id=? AND branch_id=? AND status=2 AND document_type IN (4,5) FOR UPDATE',[$original,$branch]);if(!$inv)sale_fail('Return needs a posted sale.');
            if(sale_row($pdo,'SELECT id FROM sales_promotion_applications WHERE sales_invoice_id=? AND branch_id=? AND status=1 AND (free_qty>0 OR cashback_credit_amount>0) LIMIT 1',[$original,$branch]))
                sale_fail('Refund/return requires reconciling the free-product or cashback promotional reward first.',409);
            if($date<(string)$inv['document_date'])sale_fail('Return date cannot precede the original invoice date.');
            $customer=(int)$inv['customer_id'];$cust=sale_customer($pdo,$branch,$customer,true);
            if(!empty($body['customer_ref']) && sale_id($body['customer_ref'],'customer')!==$customer)sale_fail('Selected Invoice does not belong to this Customer.');
            // Return number serialized by branch lock.
            $pre='SR-'.date('ym').'-';$n=sale_row($pdo,'SELECT return_no FROM sales_returns WHERE branch_id=? AND return_no LIKE ? ORDER BY id DESC LIMIT 1',[$branch,$pre.'%']);$last=$n['return_no']??'';$seq=preg_match('/-(\d+)$/',$last,$m)?(int)$m[1]+1:1;$num=$pre.str_pad((string)$seq,5,'0',STR_PAD_LEFT);
            $s=$pdo->prepare('INSERT INTO sales_returns(branch_id,sales_invoice_id,return_no,return_date,status,created_by,created_at) VALUES (?,?,?,?,1,?,NOW())');$s->execute([$branch,$original,$num,$date,$user]);$returnId=(int)$pdo->lastInsertId();
            $usedItems=[];$total=0.;$refundSources=[];

            foreach($rows as $rr){
                if(!is_array($rr))sale_fail('Invalid return item.');
                $itemId=sale_id($rr['item_ref']??null,'sales_invoice_item');if(isset($usedItems[$itemId]))sale_fail('Duplicate return item.');$usedItems[$itemId]=true;
                $item=sale_row($pdo,'SELECT * FROM sales_invoice_items WHERE id=? AND sales_invoice_id=? FOR UPDATE',[$itemId,$original]);if(!$item || (int)$item['is_free_item']===1)sale_fail('Return item is not from this invoice.');
                $qtyData=sale_return_quantity_values($item,$rr);$prim=$qtyData['primary_qty'];$sec=$qtyData['secondary_qty'];$conv=max(1,(float)$item['secondary_conversion']);$returnQty=$qtyData['quantity'];
                $soldQty=round((float)$item['primary_qty']*$conv+(float)$item['secondary_qty'],3);
                $prior=sale_row($pdo,'SELECT COALESCE(SUM(ri.primary_qty*sii.secondary_conversion+ri.secondary_qty),0) qty,COALESCE(SUM(ri.taxable_amount),0) taxable,COALESCE(SUM(ri.cgst_amount),0) cgst,COALESCE(SUM(ri.sgst_amount),0) sgst,COALESCE(SUM(ri.igst_amount),0) igst FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id JOIN sales_invoice_items sii ON sii.id=ri.sales_invoice_item_id WHERE ri.sales_invoice_item_id=? AND sr.status=1',[$itemId]);
                if($returnQty+(float)$prior['qty']>$soldQty+0.0001)sale_fail('Returned quantity exceeds sold quantity.');
                // Historical tax snapshot; round-to-item line according to returned ratio.
                $portion=$returnQty/$soldQty;
                $isFinal=abs(($soldQty-(float)$prior['qty'])-$returnQty)<0.0001;
                // Each historical tax bucket can only be returned once. The final partial
                // return absorbs any 1-paisa rounding residual from previous returns.
                $taxable=$isFinal?sale_money(max(0,(float)$item['taxable_amount']-(float)$prior['taxable'])):sale_money(min(max(0,(float)$item['taxable_amount']-(float)$prior['taxable']),(float)$item['taxable_amount']*$portion));
                $cg=$isFinal?sale_money(max(0,(float)$item['cgst_amount']-(float)$prior['cgst'])):sale_money(min(max(0,(float)$item['cgst_amount']-(float)$prior['cgst']),(float)$item['cgst_amount']*$portion));
                $sg=$isFinal?sale_money(max(0,(float)$item['sgst_amount']-(float)$prior['sgst'])):sale_money(min(max(0,(float)$item['sgst_amount']-(float)$prior['sgst']),(float)$item['sgst_amount']*$portion));
                $ig=$isFinal?sale_money(max(0,(float)$item['igst_amount']-(float)$prior['igst'])):sale_money(min(max(0,(float)$item['igst_amount']-(float)$prior['igst']),(float)$item['igst_amount']*$portion));
                if((int)$inv['tax_mode']===1 && (float)$item['gst_rate']>0.001 && (float)$item['taxable_amount']>0.005 &&
                   sale_money((float)$item['cgst_amount']+(float)$item['sgst_amount']+(float)$item['igst_amount'])<0.005)
                    sale_fail('Original posted Sales invoice has a GST rate but zero tax snapshot on an item. Correct the original invoice GST before returning it.',409);
                $amount=sale_money($taxable+$cg+$sg+$ig);
                // Every new return item is a source of customer credit, even when the
                // customer pays nothing and no refund rows are supplied. Actual refunds
                // consume that credit via customer_transaction_allocations (target_type=3).
                // Do not accept a client-selected refund-only settlement type, which
                // would otherwise leave an unpaid return unavailable as store credit.
                $type=1;
                // Real issued batches are authoritative. Multi-batch Sales lines require an explicit
                // original issued batch; otherwise one return may silently restore the wrong lot.
                $issued=sale_rows($pdo,"SELECT batch_id,SUM(qty_out) issued,MAX(rate) rate FROM stock_transactions WHERE branch_id=? AND reference_type='sales_invoice_item' AND reference_id=? AND transaction_type=2 AND NOT EXISTS(SELECT 1 FROM stock_transactions fix WHERE fix.branch_id=stock_transactions.branch_id AND fix.reference_type='sales_issue_reversal' AND fix.transaction_type=5 AND fix.reference_id=stock_transactions.id) GROUP BY batch_id ORDER BY batch_id",[$branch,$itemId]);
                if(!$issued)sale_fail('Original Sales stock movement is missing. Reconcile the invoice first.',409);
                $requested=!empty($rr['batch_ref'])?sale_id($rr['batch_ref'],'product_batch'):null;
                if(count($issued)>1 && $requested===null)sale_fail('This item used multiple batches. Select the original issued batch before returning.');
                $batchId=$requested??($issued[0]['batch_id']===null?null:(int)$issued[0]['batch_id']);
                $issuedLine=null;
                foreach($issued as $m){
                    if(($m['batch_id']===null?null:(int)$m['batch_id'])===$batchId){$issuedLine=$m;break;}
                }
                if(!$issuedLine)sale_fail('Selected batch was not issued on this Sales item.');
                $previousBatch=sale_row($pdo,'SELECT COALESCE(SUM(ri.primary_qty*?+ri.secondary_qty),0) qty FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id WHERE ri.sales_invoice_item_id=? AND ri.batch_id <=> ? AND sr.status=1',[$conv,$itemId,$batchId]);
                // Historic auto-multi-batch restocks are identifiable by stock movements.
                $legacyAuto=sale_row($pdo,"SELECT COALESCE(SUM(st.qty_in),0) qty FROM stock_transactions st JOIN sales_return_items ri ON ri.id=st.reference_id JOIN sales_returns sr ON sr.id=ri.sales_return_id WHERE st.branch_id=? AND st.reference_type='sales_return_item' AND st.transaction_type=4 AND st.batch_id <=> ? AND ri.sales_invoice_item_id=? AND ri.batch_id IS NULL AND sr.status=1",[$branch,$batchId,$itemId]);
                $availableBatch=max(0,round((float)$issuedLine['issued']-(float)$previousBatch['qty']-(float)$legacyAuto['qty'],3));
                // When the original issue had one unbatched line, legacy NULL return rows
                // are counted in previousBatch; do not double-subtract their stock movements.
                if($batchId===null)$availableBatch=max(0,round((float)$issuedLine['issued']-(float)$previousBatch['qty'],3));
                if($returnQty>$availableBatch+0.0001)sale_fail('Return Qty exceeds stock originally issued from this batch, after previous returns.',409);
                $restock=!isset($rr['restock'])||(int)$rr['restock']===1;
                if($restock && strcasecmp(trim((string)($rr['reason']??'')),'Expired')===0)
                    sale_fail('Expired products cannot be restocked into saleable batch inventory.',422);
                $s=$pdo->prepare('INSERT INTO sales_return_items(sales_return_id,sales_invoice_item_id,batch_id,primary_qty,secondary_qty,taxable_amount,cgst_amount,sgst_amount,igst_amount,return_amount,settlement_type,restock,return_reason,input_primary_qty,input_secondary_qty,quantity_mode) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $s->execute([$returnId,$itemId,$batchId,$prim,$sec,$taxable,$cg,$sg,$ig,$amount,$type,$restock?1:0,substr(trim((string)($rr['reason']??'')),0,100),$qtyData['input_primary_qty'],$qtyData['input_secondary_qty'],$qtyData['quantity_mode']]);
                $returnItemId=(int)$pdo->lastInsertId();
                if($restock){
                    if($batchId!==null){
                        $s=$pdo->prepare('UPDATE product_batches SET stock_qty=stock_qty+?,updated_by=? WHERE id=? AND branch_id=?');
                        $s->execute([$returnQty,$user,$batchId,$branch]);
                        if($s->rowCount()!==1)sale_fail('Original batch is missing. Return could not be saved.',409);
                    }
                    $s=$pdo->prepare("INSERT INTO stock_transactions(branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by,created_at) VALUES (?,?,?,4,'sales_return_item',?,?,?,0,?,?,NOW())");
                    $s->execute([$branch,$item['product_id'],$batchId,$returnItemId,$date,$returnQty,$issuedLine['rate'],$user]);
                    if ($batchId===null) sale_opening_source($pdo,$branch,(int)$item['product_id'],(int)$pdo->lastInsertId(),
                        min($returnQty,max(0,sale_item_opening_issued($pdo,$branch,$itemId)-sale_item_opening_returned($pdo,$branch,$itemId))));
                }
                // Do NOT offset the invoice yet. The form may request some money
                // as a refund and some as customer credit; allocate after validating
                // the entire return (not per item, not twice).
                $refundSources[]=['id'=>$returnItemId,'amount'=>$amount,'available'=>$amount];
                $total+=$amount;
            }
            // Plan allocations before ANY cash/bank or customer-credit ledger write.
            // The same return money cannot be both a debt reduction and a refund.
            $immediate=$body['refund_payments']??[];
            if(!is_array($immediate)||count($immediate)>20)sale_fail('Invalid refund rows.');
            $requestedRefund=0.;
            foreach($immediate as $payment){
                if(!is_array($payment))sale_fail('Invalid refund payment row.');
                $requestedRefund+=sale_num($payment['amount']??null,'refund amount',false,2);
            }
            $requestedRefund=sale_money($requestedRefund);
            $total=sale_money($total);
            $targets=sale_return_due_targets($pdo,$branch,$customer,$original,$date);
            $originalDue=0.0;$otherDue=0.0;
            foreach($targets as $target){
                if((int)$target['type']===2 && $target['id']===$original)$originalDue+=(float)$target['due'];
                else $otherDue+=(float)$target['due'];
            }
            $split=sale_return_split($total,$originalDue,$requestedRefund,$otherDue);
            $adjustment=$split['adjustment'];
            $applied=sale_return_allocate_old_dues($pdo,$branch,$customer,$refundSources,$targets);
            if(abs($applied['original']-$adjustment)>0.005 || abs($applied['older']-$split['older_adjustment'])>0.005)
                sale_fail('Could not reconcile old customer dues; return rolled back.',409);
            foreach($refundSources as &$source){
                $used=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) used FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND source_type=2 AND source_id=? AND status=1',[$branch,$customer,$source['id']]);
                $source['available']=sale_money(max(0,$source['amount']-(float)$used['used']));
            }unset($source);
            // Optional refund on the same Sales Return, mirroring Purchase Return payments.
            // All writes, including batch restoration and bank/cash entries, are atomic.
            $refunded=0.;$refundNo=null;
            if($immediate){
                sale_permission(ACTION_REFUND);
                $parts=[];$modesUsed=[];
                foreach($immediate as $p){
                    if(!is_array($p))sale_fail('Invalid refund payment row.');
                    $mode=(int)($p['mode']??0);
                    if(!in_array($mode,[1,2,3,4],true))sale_fail('Invalid refund mode.');
                    if(isset($modesUsed[$mode]))sale_fail('Duplicate refund mode. Add only one row per mode.');$modesUsed[$mode]=true;
                    $account=sale_id($p['account_ref']??null,'account');
                    $acc=sale_row($pdo,'SELECT account_type FROM accounts WHERE branch_id=? AND id=? AND status=1',[$branch,$account]);
                    if(!$acc||(int)$acc['account_type']!==($mode===1?1:2))sale_fail('Select a valid refund account for the selected mode.');
                    $amt=sale_num($p['amount']??null,'refund amount',false,2);
                    $reference=trim((string)($p['reference']??''));
                    if($mode!==1&&$reference==='')sale_fail('Enter a UPI / Bank / Cheque reference.');
                    $chequeDate=$mode===4?sale_date($p['cheque_date']??'','cheque date'):null;
                    $parts[]=[$mode,$account,$amt,$reference,$chequeDate];
                    $refunded+=$amt;
                }
                $refunded=sale_money($refunded);
                $available=sale_money(array_sum(array_column($refundSources,'available')));
                if($refunded>$available+0.001)sale_fail('Refund cannot exceed the return value left after adjusting the original invoice.',409);
                if($refunded>0){
                    $refundNo=sale_new_transaction_no($pdo,$branch,'REF-'.date('ym').'-');
                    $s=$pdo->prepare('INSERT INTO customer_transactions(branch_id,customer_id,transaction_no,transaction_date,transaction_type,amount,status,created_by,created_at) VALUES (?,?,?,?,2,?,1,?,NOW())');
                    $s->execute([$branch,$customer,$refundNo,$date,$refunded,$user]);
                    $refundId=(int)$pdo->lastInsertId();
                    foreach($parts as $p){
                        $s=$pdo->prepare('INSERT INTO customer_transaction_details(transaction_id,payment_mode,account_id,amount,reference_no,cheque_date) VALUES (?,?,?,?,?,?)');
                        $s->execute(array_merge([$refundId],$p));$detailId=(int)$pdo->lastInsertId();
                        $s=$pdo->prepare("INSERT INTO account_transactions(branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at) VALUES (?,?,2,'customer_transaction_detail',?,?,?, ?,NOW())");
                        $s->execute([$branch,$p[1],$detailId,$date,$p[2],$user]);
                    }
                    // Refund from the customer's OLDEST eligible return items,
                    // including earlier posted returns. Invoice-credit usage uses
                    // exactly the same source FIFO and remaining-allocation ledger.
                    $fifoRefundSources=sale_refund_fifo_sources($pdo,$branch,$customer,$cust,$date);
                    $still=$refunded;
                    foreach($fifoRefundSources as $source){
                        sale_validate_return_credit_source($pdo,$branch,$customer,$source);
                        $allocate=sale_money(min((float)$source['available'],$still));
                        if($allocate>0)sale_alloc($pdo,$branch,$customer,2,(int)$source['id'],3,$refundId,$allocate);
                        $still=sale_money($still-$allocate);
                        if($still<0.001)break;
                    }
                    if($still>0.001)sale_fail('Refund allocation failed; nothing has been saved.',409);
                }
            }
            // Report the actual available credit FROM THIS RETURN after global FIFO
            // refunds. An immediate refund can legally consume an older return
            // before the new return, so total-adjustment-refund may describe the
            // customer net but not this document's remaining item-wise credit.
            $newReturnCredit=0.0;
            foreach($refundSources as $source){
                $taken=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) AS used FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND source_type=2 AND source_id=? AND status=1',[$branch,$customer,$source['id']]);
                $newReturnCredit+=max(0,sale_money($source['amount']-(float)($taken['used']??0)));
            }
            $pdo->commit();sale_audit($u,ACTION_RETURN,$returnId,'return');
            json_success('Sales Return saved. Original invoice outstanding adjusted first; eligible refund and remaining customer credit recorded.',['ref'=>encryptReference('sales_return',$returnId),'return_no'=>$num,'total'=>sale_money($total),'refund_paid'=>$refunded,'invoice_adjustment'=>$adjustment,'older_dues_adjustment'=>$split['older_adjustment'],'customer_credit'=>sale_money($newReturnCredit),'original_invoice_due_after'=>$split['original_due_after'],'refund_no'=>$refundNo]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    if($action==='refund'){
        sale_permission(ACTION_REFUND);
        if(!is_array($body['payments']??null))sale_fail('Invalid payments.');
        sale_check_payment_modes($body['payments']);
        $returnItem=sale_id($body['return_item_ref']??null,'sales_return_item');$date=sale_date($body['transaction_date']??date('Y-m-d'),'refund date');
        sale_batch_require_transactions($pdo);$pdo->beginTransaction();try{
            sale_branch($pdo,$branch,true);
            $ri=sale_row($pdo,'SELECT ri.*,sr.status,si.customer_id FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id JOIN sales_invoices si ON si.id=sr.sales_invoice_id WHERE ri.id=? AND sr.branch_id=? FOR UPDATE',[$returnItem,$branch]);
            if(!$ri||(int)$ri['status']!==1||!in_array((int)$ri['settlement_type'],[1,2],true))sale_fail('Return item is not approved for cash refund.');
            $originalReturnDate=sale_row($pdo,'SELECT return_date FROM sales_returns WHERE id=? AND branch_id=?',[$ri['sales_return_id'],$branch]);
            if($originalReturnDate && $date<(string)$originalReturnDate['return_date'])sale_fail('Refund date cannot precede the Sales Return date.');
            $customer=(int)$ri['customer_id'];$cust=sale_customer($pdo,$branch,$customer,true);
            $fifo=sale_refund_fifo_sources($pdo,$branch,$customer,$cust,$date);
            if(!$fifo)sale_fail('No available Sales Return credit exists on the refund date.',409);
            if((int)$fifo[0]['id']!==$returnItem)
                sale_fail('FIFO refund must start with the oldest unspent Sales Return item. Open the older return first.',409);
            sale_validate_return_credit_source($pdo,$branch,$customer,$fifo[0]);
            $allocated=sale_row($pdo,'SELECT COALESCE(SUM(amount),0) paid FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND source_type=2 AND source_id=? AND status=1',[$branch,$customer,$returnItem]);
            $available=sale_money((float)$ri['return_amount']-(float)$allocated['paid']);
            if($available<=0)sale_fail('This return item has no refundable balance.');
            $pay=$body['payments']??[];if(!is_array($pay)||!$pay)sale_fail('Refund payment details required.');
            // Receipt helper cannot issue Money OUT; refund is recorded separately below.
            $sum=0.;$parts=[];
            foreach($pay as $p){$mode=(int)($p['mode']??0);if($mode<1||$mode>4)sale_fail('Invalid refund payment mode.');$account=sale_id($p['account_ref']??null,'account');$ar=sale_row($pdo,'SELECT * FROM accounts WHERE id=? AND branch_id=? AND status=1',[$account,$branch]);if(!$ar||(int)$ar['account_type']!==($mode===1?1:2))sale_fail('Invalid refund account.');$amt=sale_num($p['amount']??0,'refund amount',false,2);$ref=trim((string)($p['reference']??''));if($mode!==1&&$ref==='')sale_fail('Refund reference required.');$cheque=$mode===4?sale_date($p['cheque_date']??'','cheque date'):null;$sum+=$amt;$parts[]=[$mode,$account,$amt,$ref,$cheque];}
            $sum=sale_money($sum);
            $fifoAvailable=sale_money(array_sum(array_column($fifo,'available')));
            if($sum>$fifoAvailable+0.001) sale_fail('Refund exceeds available FIFO Sales Return credit.',409);
            $no=sale_new_transaction_no($pdo,$branch,'REF-'.date('ym').'-');
            $s=$pdo->prepare('INSERT INTO customer_transactions(branch_id,customer_id,transaction_no,transaction_date,transaction_type,amount,status,created_by,created_at) VALUES (?,?,?,?,2,?,1,?,NOW())');$s->execute([$branch,$customer,$no,$date,$sum,$user]);$refundId=(int)$pdo->lastInsertId();
            foreach($parts as $p){
                $s=$pdo->prepare('INSERT INTO customer_transaction_details(transaction_id,payment_mode,account_id,amount,reference_no,cheque_date) VALUES (?,?,?,?,?,?)');$s->execute(array_merge([$refundId],$p));$detailId=(int)$pdo->lastInsertId();
                $s=$pdo->prepare("INSERT INTO account_transactions(branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at) VALUES (?,?,2,'customer_transaction_detail',?,?,?, ?,NOW())");$s->execute([$branch,$p[1],$detailId,$date,$p[2],$user]);
            }
            $remain=$sum;
            foreach($fifo as $source){
                if($remain<=0)break;
                $take=sale_money(min($remain,(float)$source['available']));
                if($take<=0)continue;
                sale_alloc($pdo,$branch,$customer,2,(int)$source['id'],3,$refundId,$take);
                $remain=sale_money($remain-$take);
            }
            if($remain>0.001)sale_fail('FIFO refund sources changed; no payment was saved.',409);
            $pdo->commit();sale_audit($u,ACTION_REFUND,$refundId,'refund');json_success('Refund paid.',['refund_no'=>$no,'amount'=>$sum]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    json_error('Unsupported Sales action.',400);
}
/**
 * Convert failures to helpful, safe messages. The driver error text is never
 * returned in normal production responses because it can contain SQL/schema
 * details. The full exception is logged with a reference ID for diagnosis.
 */
function sale_error_information(Throwable $e): array {
    $mysql = 0;
    $sqlState = '';
    if ($e instanceof PDOException) {
        $info = $e->errorInfo ?? [];
        $mysql = isset($info[1]) ? (int)$info[1] : 0;
        $sqlState = (string)($info[0] ?? $e->getCode());
        $reasons = [
            1062 => ['The Sales document number or another unique value already exists. Check Sales Numbering in Settings and retry.',409],
            1451 => ['This Sales record is referenced by another record and cannot be changed.',409],
            1452 => ['One of the selected Sales records no longer exists or belongs to another branch. Refresh the customer, product, account and batch selections.',422],
            1048 => ['A mandatory Sales field was empty. Check the invoice header, products and payment details.',422],
            1364 => ['A required Sales database field has no value. The database schema may not match the current Sales API.',500],
            1054 => ['The Sales API expects a database column that is missing. Update the Distributor database schema to match the project.',500],
            1146 => ['A required Distributor Sales database table is missing. Verify that the correct database is selected and imported.',500],
            1267 => ['Sales could not compare text fields because database collations differ. Contact your administrator with the save stage and error reference.',500],
            1064 => ['A Sales database query contains invalid SQL. Check the Sales API query against your installed MariaDB version.',500],
            1136 => ['The Sales API is supplying a different number of values from the database columns. Check the Sales INSERT query.',500],
            1292 => ['A Sales date, quantity or other field has an invalid database value. Check the selected date and number fields.',422],
            1366 => ['A Sales field contains a value with an incompatible database type. Check dates, numeric fields and text encoding.',422],
            1265 => ['A Sales value would be truncated when stored. Check field sizes and input formats.',422],
            1449 => ['A database view, trigger, or routine references a missing database user. Ask the administrator to correct its DEFINER.',500],
            1305 => ['A required database function or stored procedure is missing. Verify the Distributor database schema.',500],
            3819 => ['A Sales value does not satisfy a database CHECK constraint. Review the selected values.',422],
            4025 => ['A Sales value does not satisfy a database CHECK constraint. Review the selected values.',422],
            1114 => ['The database cannot store more Sales data because its storage is full. Ask the administrator to check database capacity.',507],
            1406 => ['A Sales value is longer than its permitted database field. Check invoice reference, document number and text entries.',422],
            1264 => ['A Sales quantity, rate or total exceeds the allowed database range.',422],
            1205 => ['The Sales database is busy or a record is locked. Please retry saving.',503],
            1213 => ['Another Sales transaction conflicted with this one. Please retry saving.',503],
            1045 => ['The database account is not authorized. Check the Distributor database credentials and privileges.',500],
            1049 => ['The configured Distributor database does not exist. Check DB_NAME in the server configuration.',500],
            1040 => ['The database has reached its connection limit. Please retry shortly.',503],
            2006 => ['The database connection closed during Sales processing. Please retry after the connection is restored.',503],
            2013 => ['The database connection was lost during Sales processing. Please check the connection before retrying.',503],
        ];
        if (isset($reasons[$mysql])) {
            return ['message'=>$reasons[$mysql][0], 'http_status'=>$reasons[$mysql][1], 'error_code'=>'SALES_DB_'.$mysql, 'sqlstate'=>$sqlState];
        }
        $byState = [
            'HY093' => ['The Sales API provided an incorrect number of SQL parameters. This is a server-code issue; check the query at the logged save stage.',500,'SALES_PARAMETER_MISMATCH'],
            '42S22' => ['The Sales API requested a database column that is missing. Compare the installed schema with the project.',500,'SALES_MISSING_COLUMN'],
            '42S02' => ['A required Sales table or view is missing in the selected database.',500,'SALES_MISSING_TABLE'],
            '22001' => ['A Sales input is longer than its database column permits.',422,'SALES_DATA_TOO_LONG'],
            '22003' => ['A Sales amount or quantity is outside the database column range.',422,'SALES_NUMBER_OUT_OF_RANGE'],
            '22007' => ['A Sales date/time field has an invalid value.',422,'SALES_INVALID_DATE'],
            '23000' => ['A Sales database constraint was violated. Check the document number and selected records.',409,'SALES_DB_CONSTRAINT'],
        ];
        if (isset($byState[$sqlState])) {
            return ['message'=>$byState[$sqlState][0], 'http_status'=>$byState[$sqlState][1], 'error_code'=>$byState[$sqlState][2], 'sqlstate'=>$sqlState];
        }
        return ['message'=>'The database rejected this Sales operation. Check the reported save stage and diagnostic codes.', 'http_status'=>500, 'error_code'=>'SALES_DATABASE_ERROR', 'sqlstate'=>$sqlState];
    }
    if ($e instanceof ErrorException || $e instanceof TypeError || $e instanceof Error) {
        return ['message'=>'The Sales server encountered a PHP processing error. Give the reference to your administrator.', 'http_status'=>500, 'error_code'=>'SALES_PHP_ERROR', 'sqlstate'=>''];
    }
    return ['message'=>'A Sales processing error prevented saving. Give the reference to your administrator.', 'http_status'=>500, 'error_code'=>'SALES_PROCESSING_ERROR', 'sqlstate'=>''];
}

function sale_report_error(Throwable $e): void {
    try {
        $pdo = db();
        if ($pdo->inTransaction()) $pdo->rollBack();
    } catch (Throwable $rollbackError) {
        error_log('Sales error rollback: '.$rollbackError->getMessage());
    }
    try { $reference = 'SAL-'.date('YmdHis').'-'.strtoupper(bin2hex(random_bytes(4))); }
    catch (Throwable $randomError) { $reference = 'SAL-'.date('YmdHis').'-'.substr(md5(uniqid('',true)),0,8); }
    $details = sale_error_information($e);
    $stage = (string)($GLOBALS['sale_diagnostic_stage'] ?? 'Process Sales request');
    $driverCode = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
    $sqlState = (string)($details['sqlstate'] ?? '');
    // The stage and numeric database codes are safe to give support staff.
    // The exact SQL exception stays in server logs or the opt-in debug response.
    $codes = [];
    if ($sqlState !== '') $codes[] = 'SQLSTATE '.$sqlState;
    if ($driverCode > 0) $codes[] = 'MySQL '.$driverCode;
    $summary = $details['message'] . ' Stage: ' . $stage . '.';
    if ($codes) $summary .= ' ['.implode(' / ', $codes).']';
    error_log(sprintf('[Sales %s] Stage=%s; Exception=%s; Driver=%d; SQLSTATE=%s; Message=%s; File=%s:%d; Trace=%s',
        $reference, $stage, get_class($e), $driverCode, $sqlState,
        $e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()));
    $message = $summary.' (Error Ref: '.$reference.')';
    $response = [
        'success'=>false,
        'message'=>$message,
        'error_code'=>$details['error_code'],
        'error_reference'=>$reference,
        'failed_stage'=>$stage,
        'sqlstate'=>$sqlState !== '' ? $sqlState : null,
        'db_error_number'=>$driverCode ?: null,
    ];
    // For temporary troubleshooting only: both flags must be enabled in .env.
    // Never leave the diagnostic switch enabled on a public production server.
    if ((string)env_value('APP_DEBUG', '0')==='1'
        && (string)env_value('SALES_SHOW_ERROR_DETAILS', '0')==='1') {
        // The existing Sales screen displays only response.message. In debug
        // mode include the actual exception here as well as in structured JSON.
        $response['message'] .= ' Technical: '.get_class($e).': '.$e->getMessage();
        $response['technical_details'] = [
            'exception'=>get_class($e),
            'reason'=>$e->getMessage(),
            'file'=>basename($e->getFile()),
            'line'=>$e->getLine(),
            'sqlstate'=>$details['sqlstate'],
            'driver_code'=>$driverCode,
            'stage'=>$stage,
        ];
    }
    json_response($response, $details['http_status']);
}

try {
    sale_http();
} catch (DomainException $e) {
    // All intentional business validations remain visible to the cashier.
    json_error($e->getMessage(), $e->getCode()>=400&&$e->getCode()<600 ? $e->getCode() : 422);
} catch (Throwable $e) {
    sale_report_error($e);
}

        