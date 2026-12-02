<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';
if (request_method() !== 'GET') json_error('Method not allowed.', 405);
$access = require_permission('dashboard.php', ACTION_VIEW);
$user = $access['user'];
$pdo = db();
header('Cache-Control: private, no-store, max-age=0');

function dash_rows(PDO $pdo, string $sql, array $args = []): array {
    $stmt = $pdo->prepare($sql); $stmt->execute($args);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
function dash_one(PDO $pdo, string $sql, array $args = []): array {
    $stmt = $pdo->prepare($sql); $stmt->execute($args);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}
function dash_amount($value): float {return round((float)($value ?? 0), 2);}

// Preserve the distinct platform-account dashboard. Platform users do not have
// a tenant branch; never run branch finance SQL without a branch scope.
if ((int)($user['role_type'] ?? 0) === 2) {
    $summary = dash_one($pdo, 'SELECT
        (SELECT COUNT(*) FROM companies) AS businesses,
        (SELECT COUNT(*) FROM branches) AS branches,
        (SELECT COUNT(*) FROM employees) AS employees,
        (SELECT COUNT(*) FROM roles WHERE status=1) AS roles');
    $recent = dash_rows($pdo, 'SELECT a.created_at, u.name AS user_name,
        COALESCE(m.menu_name,"System") AS menu_name,
        COALESCE(pa.action_name, CONCAT("Action ",a.action_id)) AS action_name
        FROM audit_logs a JOIN users u ON u.id=a.user_id
        LEFT JOIN menus m ON m.id=a.menu_id
        LEFT JOIN permission_actions pa ON pa.id=a.action_id
        ORDER BY a.id DESC LIMIT 8');
    json_success('Platform dashboard loaded.', [
        'mode'=>'platform', 'summary'=>$summary,'recent'=>$recent,
        'scope'=>['branch_name'=>'Platform Administration'],
        'generated_at'=>date('Y-m-d H:i:s')
    ]);
}
$branchId = (int)($user['branch_id'] ?? 0);
if ($branchId < 1) json_error('No branch assigned to this user.', 403);

$today = new DateTimeImmutable('today');
$end = $today;
$start = $today;
$period = strtolower(trim((string)($_GET['period'] ?? 'month')));
$allowed = ['today','yesterday','week','month','fy','custom'];
if (!in_array($period,$allowed,true)) $period='month';
switch ($period) {
    case 'yesterday': $start=$today->modify('-1 day');$end=$start;break;
    case 'week': $start=$today->modify('monday this week');break;
    case 'month': $start=$today->modify('first day of this month');break;
    case 'fy': $year=(int)$today->format('Y');if((int)$today->format('n')<4)$year--; $start=new DateTimeImmutable($year.'-04-01');break;
    case 'custom':
        $s=trim((string)($_GET['from']??''));$e=trim((string)($_GET['to']??''));
        $ds=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
        $de=DateTimeImmutable::createFromFormat('!Y-m-d',$e);
        if (!$ds||!$de||$ds->format('Y-m-d')!==$s||$de->format('Y-m-d')!==$e||$ds>$de||$de>$today||$ds->diff($de)->days>366) {
            json_error('Choose a valid custom range within 367 days ending today.',422);
        }
        $start=$ds;$end=$de;break;
}
$from=$start->format('Y-m-d');$to=$end->format('Y-m-d');
$days=(int)$start->diff($end)->days+1;
$prevEnd=$start->modify('-1 day');$prevStart=$prevEnd->modify('-'.($days-1).' days');
$priorFrom=$prevStart->format('Y-m-d');$priorTo=$prevEnd->format('Y-m-d');

// Sales: only POSTED Final Invoice (4) / Line Sale (5). Never include
// Quotes, Proformas, Sales Bills, drafts, cancelled or converted documents.
$sales = dash_one($pdo, 'SELECT COUNT(*) AS invoice_count,
       COALESCE(SUM(grand_total),0) AS amount,
       COALESCE(AVG(grand_total),0) AS average_invoice
       FROM sales_invoices WHERE branch_id=? AND status=2
       AND document_type IN (4,5) AND document_date BETWEEN ? AND ?',[$branchId,$from,$to]);
$previous = dash_one($pdo,'SELECT COALESCE(SUM(grand_total),0) AS amount
       FROM sales_invoices WHERE branch_id=? AND status=2 AND document_type IN (4,5)
       AND document_date BETWEEN ? AND ?',[$branchId,$priorFrom,$priorTo]);
$returns = dash_one($pdo,'SELECT COUNT(DISTINCT sr.id) AS return_count,
       COALESCE(SUM(sri.return_amount),0) AS amount
       FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id
          AND si.branch_id=sr.branch_id AND si.status=2 AND si.document_type IN (4,5)
       JOIN sales_return_items sri ON sri.sales_return_id=sr.id
       WHERE sr.branch_id=? AND sr.status=1 AND sr.return_date BETWEEN ? AND ?',[$branchId,$from,$to]);
$previousReturns = dash_one($pdo,'SELECT COALESCE(SUM(sri.return_amount),0) AS amount
       FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id
          AND si.branch_id=sr.branch_id AND si.status=2 AND si.document_type IN (4,5)
       JOIN sales_return_items sri ON sri.sales_return_id=sr.id
       WHERE sr.branch_id=? AND sr.status=1 AND sr.return_date BETWEEN ? AND ?',[$branchId,$priorFrom,$priorTo]);
$gross=dash_amount($sales['amount']??0);$returnAmount=dash_amount($returns['amount']??0);
$net=dash_amount($gross-$returnAmount);
$priorNet=dash_amount(($previous['amount']??0)-($previousReturns['amount']??0));
$growth = abs($priorNet)>0.009 ? round(($net-$priorNet)/abs($priorNet)*100,1) : null;

// Receipts ONLY; invoice payment allocations are never added again.
// Refund and cashback are independently reported to avoid inflated collection.
$receipts=dash_one($pdo,'SELECT
       COALESCE(SUM(CASE WHEN transaction_type=1 THEN amount ELSE 0 END),0) AS receipts,
       COALESCE(SUM(CASE WHEN transaction_type=2 THEN amount ELSE 0 END),0) AS refunds,
       COALESCE(SUM(CASE WHEN transaction_type=3 THEN amount ELSE 0 END),0) AS cashback
       FROM customer_transactions WHERE branch_id=? AND status=1
       AND transaction_type IN (1,2,3) AND transaction_date BETWEEN ? AND ?',[$branchId,$from,$to]);
$paymentMix=dash_rows($pdo,'SELECT d.payment_mode,COALESCE(SUM(d.amount),0) AS amount
       FROM customer_transaction_details d
       JOIN customer_transactions t ON t.id=d.transaction_id AND t.status=1 AND t.transaction_type=1
       WHERE t.branch_id=? AND t.transaction_date BETWEEN ? AND ?
       GROUP BY d.payment_mode ORDER BY d.payment_mode',[$branchId,$from,$to]);
$paymentNames=[1=>'Cash',2=>'UPI',3=>'Bank',4=>'Cheque'];
$methods=[];foreach($paymentMix as $p){$methods[]=['name'=>$paymentNames[(int)$p['payment_mode']]??'Other','value'=>dash_amount($p['amount'])];}

$purchases = dash_one($pdo,'SELECT COUNT(*) AS purchase_count,COALESCE(SUM(grand_total),0) AS amount
       FROM purchases WHERE branch_id=? AND status=1 AND purchase_date BETWEEN ? AND ?',[$branchId,$from,$to]);
$expenses = dash_one($pdo,'SELECT COUNT(*) AS expense_count,COALESCE(SUM(total_amount),0) AS amount
       FROM expenses WHERE branch_id=? AND status=1 AND posting_status=1 AND expense_date BETWEEN ? AND ?',[$branchId,$from,$to]);
$customers=dash_one($pdo,'SELECT COUNT(*) AS total_customers,
       COALESCE(SUM(status=1),0) AS active_customers,
       COALESCE(SUM(status=1 AND DATE(created_at) BETWEEN ? AND ?),0) AS new_customers
       FROM customers WHERE branch_id=?',[$from,$to,$branchId]);
$products=dash_one($pdo,'SELECT COUNT(*) AS total_products,COALESCE(SUM(status=1),0) AS active_products
       FROM products WHERE branch_id=?',[$branchId]);

// All-time per-customer ledger, matches Customer List: opening Dr/Cr,
// posted billing, active posted returns, active receipts/refunds/cashback
// and active type-5 settlement writeoffs. Never count allocations twice.
$ledger=dash_rows($pdo,'SELECT c.id,c.customer_name,
          (CASE WHEN c.opening_balance_type=1 THEN c.opening_balance ELSE -c.opening_balance END)
          + COALESCE(m.movement,0) AS net_balance
       FROM customers c LEFT JOIN (
           SELECT z.customer_id,SUM(z.amount) AS movement FROM (
               SELECT s.customer_id,s.grand_total AS amount
               FROM sales_invoices s WHERE s.branch_id=? AND s.status=2
               AND s.document_type IN (4,5) AND s.customer_id IS NOT NULL
               UNION ALL
               SELECT si.customer_id,-ri.return_amount AS amount
               FROM sales_return_items ri
               JOIN sales_returns sr ON sr.id=ri.sales_return_id AND sr.status=1
               JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id AND si.status=2
               WHERE sr.branch_id=? AND si.customer_id IS NOT NULL
               UNION ALL
               SELECT ct.customer_id,
                 (CASE WHEN ct.transaction_type=2 THEN ct.amount ELSE -ct.amount END) AS amount
               FROM customer_transactions ct WHERE ct.branch_id=? AND ct.status=1
               AND ct.transaction_type IN (1,2,3)
               UNION ALL
               SELECT a.customer_id,-a.amount AS amount
               FROM customer_transaction_allocations a
               JOIN customer_transactions ct ON ct.id=a.source_id AND ct.branch_id=a.branch_id
                 AND ct.customer_id=a.customer_id AND ct.status=1 AND ct.transaction_type=1
               WHERE a.branch_id=? AND a.source_type=5 AND a.status=1
           ) z GROUP BY z.customer_id
       ) m ON m.customer_id=c.id
       WHERE c.branch_id=?',[$branchId,$branchId,$branchId,$branchId,$branchId]);
$receivable=0.0;$customerAdvance=0.0;$overdueCustomerCount=0;$topDebtors=[];
foreach($ledger as $r){$balance=dash_amount($r['net_balance']);
 if($balance>0.009){$receivable+=$balance;$overdueCustomerCount++;$topDebtors[]=['name'=>(string)$r['customer_name'],'amount'=>$balance];}
 if($balance< -0.009)$customerAdvance+=abs($balance);
}
usort($topDebtors,static fn($a,$b)=>$b['amount']<=>$a['amount']);$topDebtors=array_slice($topDebtors,0,6);

// Purchase outstanding uses the existing authoritative settlement view.
$payable=dash_one($pdo,'SELECT COALESCE(SUM(balance_amount),0) AS amount,
       COALESCE(SUM(balance_amount>0.009),0) AS open_purchases
       FROM vw_purchase_outstanding WHERE branch_id=?',[$branchId]);

// Product List logic: non-tracked products may have disjoint receipt lots and legacy stock;
// stock_qty is normalized smallest-unit quantity. Respect expiry tracking.
$stock=dash_rows($pdo,'SELECT p.id,p.product_code,p.product_name,p.reorder_small_qty,
       p.secondary_conversion,bu.unit_symbol AS base_unit,
       su.unit_symbol AS secondary_unit,
       (CASE WHEN p.track_batch=1 THEN COALESCE(bs.available,0)
             ELSE COALESCE(bs.available,0)+GREATEST(COALESCE(us.available,0),0) END) AS available
       FROM products p
       LEFT JOIN units bu ON bu.id=p.primary_unit_id
       LEFT JOIN units su ON su.id=p.secondary_unit_id
       LEFT JOIN (
           SELECT pb.product_id, SUM(CASE
                WHEN prod.track_expiry=1 AND (pb.expiry_date IS NULL OR pb.expiry_date<CURDATE()) THEN 0
                ELSE GREATEST(pb.stock_qty,0) END) AS available
           FROM product_batches pb JOIN products prod ON prod.id=pb.product_id AND prod.branch_id=pb.branch_id
           WHERE pb.branch_id=? GROUP BY pb.product_id
       ) bs ON bs.product_id=p.id
       LEFT JOIN (
           SELECT product_id,SUM(qty_in-qty_out) AS available
           FROM stock_transactions WHERE branch_id=? AND batch_id IS NULL GROUP BY product_id
       ) us ON us.product_id=p.id
       WHERE p.branch_id=? AND p.status=1',[$branchId,$branchId,$branchId]);
$lowStock=[];$outOfStock=0;
foreach($stock as $item){$available=max(0,(float)$item['available']);$reorder=max(0,(float)$item['reorder_small_qty']);
 if($available<0.0005)$outOfStock++;
 if($available<0.0005 || ($reorder>0 && $available<=$reorder+0.0005)){
   $lowStock[]=['name'=>(string)$item['product_name'],'code'=>(string)$item['product_code'],
      'available'=>round($available,3),'reorder'=>round($reorder,3),
      'conversion'=>(float)($item['secondary_conversion']??0),
      'base_unit'=>(string)($item['base_unit']??''),'secondary_unit'=>(string)($item['secondary_unit']??''),
      'ref'=>encryptReference('product',(int)$item['id'])];
 }
}
usort($lowStock,static fn($a,$b)=>($a['available']<=>$b['available'])?:($b['reorder']<=>$a['reorder']));
$lowStockCount=count($lowStock);$lowStock=array_slice($lowStock,0,7);

// Net daily chart over the selected interval, capped at 31 days for speed.
$chartFrom=$start;
if($days>31)$chartFrom=$end->modify('-30 days');
$chartRows=dash_rows($pdo,'SELECT v.day,SUM(v.amount) AS amount FROM (
       SELECT document_date AS day,grand_total AS amount FROM sales_invoices
       WHERE branch_id=? AND status=2 AND document_type IN (4,5) AND document_date BETWEEN ? AND ?
       UNION ALL
       SELECT sr.return_date AS day,-ri.return_amount AS amount
       FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id
         AND si.branch_id=sr.branch_id AND si.status=2 AND si.document_type IN (4,5)
       JOIN sales_return_items ri ON ri.sales_return_id=sr.id
       WHERE sr.branch_id=? AND sr.status=1 AND sr.return_date BETWEEN ? AND ?
       ) v GROUP BY v.day ORDER BY v.day',[
         $branchId,$chartFrom->format('Y-m-d'),$to,$branchId,$chartFrom->format('Y-m-d'),$to]);
$chartMap=[];foreach($chartRows as $r)$chartMap[$r['day']]=dash_amount($r['amount']);
$trend=[];for($date=$chartFrom;$date<=$end;$date=$date->modify('+1 day')){$day=$date->format('Y-m-d');$trend[]=['date'=>$day,'sales'=>$chartMap[$day]??0.0];}

// Product performance uses saved historical taxable+tax values; gross
// posted sales only (sales returns are separately reported in net KPIs).
$topProducts=dash_rows($pdo,'SELECT i.product_id,MAX(i.product_name) AS name,
       SUM(i.primary_qty+(CASE WHEN i.secondary_conversion>0 THEN i.secondary_qty/i.secondary_conversion ELSE 0 END)) AS base_qty,
       SUM(i.taxable_amount+i.cgst_amount+i.sgst_amount+i.igst_amount) AS sales_amount
       FROM sales_invoice_items i JOIN sales_invoices s ON s.id=i.sales_invoice_id
       WHERE s.branch_id=? AND s.status=2 AND s.document_type IN (4,5)
       AND s.document_date BETWEEN ? AND ? AND i.is_free_item=0
       GROUP BY i.product_id ORDER BY sales_amount DESC LIMIT 7',[$branchId,$from,$to]);
foreach($topProducts as &$row){$row['base_qty']=round((float)$row['base_qty'],3);$row['sales_amount']=dash_amount($row['sales_amount']);$row['ref']=encryptReference('product',(int)$row['product_id']);unset($row['product_id']);}unset($row);

// Actual invoice creator is used when salesman_id isn't populated.
$salesPeople=dash_rows($pdo,'SELECT u.name AS name,COUNT(*) AS invoices,SUM(s.grand_total) AS amount
       FROM sales_invoices s JOIN users u ON u.id=COALESCE(s.salesman_id,s.created_by)
       WHERE s.branch_id=? AND s.status=2 AND s.document_type IN (4,5)
       AND s.document_date BETWEEN ? AND ? GROUP BY u.id,u.name ORDER BY amount DESC LIMIT 6',[$branchId,$from,$to]);
foreach($salesPeople as &$r){$r['amount']=dash_amount($r['amount']);$r['invoices']=(int)$r['invoices'];}unset($r);

$recent=dash_rows($pdo,'SELECT s.id,s.document_no,s.document_date,s.customer_name,
       s.grand_total,s.document_type,s.status FROM sales_invoices s
       WHERE s.branch_id=? AND s.status=2 AND s.document_type IN (4,5)
       ORDER BY s.document_date DESC,s.id DESC LIMIT 7',[$branchId]);
foreach($recent as &$row){$row['ref']=encryptReference('sales_invoice',(int)$row['id']);unset($row['id']);$row['grand_total']=dash_amount($row['grand_total']);}unset($row);

// Role-aware quick links: a permitted parent does not automatically grant
// access to hidden Create pages. Evaluate each target menu explicitly.
$quickMap=[
 ['label'=>'New Sale','path'=>'sales.php','icon'=>'plus-circle','action'=>ACTION_CREATE],
 ['label'=>'Sales List','path'=>'sales-list.php','icon'=>'receipt','action'=>ACTION_VIEW],
 ['label'=>'New Purchase','path'=>'purchase-form.php','icon'=>'shopping-cart','action'=>ACTION_CREATE],
 ['label'=>'Customer Payment','path'=>'customer-payment-form.php','icon'=>'wallet','action'=>ACTION_CREATE],
 ['label'=>'Sales Return','path'=>'sales-return.php','icon'=>'rotate-ccw','action'=>ACTION_CREATE],
 ['label'=>'Products','path'=>'product-list.php','icon'=>'package','action'=>ACTION_VIEW],
 ['label'=>'Customers','path'=>'customer-list.php','icon'=>'users','action'=>ACTION_VIEW],
 ['label'=>'Reports','path'=>'day-wise-report.php','icon'=>'chart-column','action'=>ACTION_VIEW]
];
$quick=[];
$stmt=$pdo->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');
foreach($quickMap as $m){$stmt->execute([$m['path']]);$menu=$stmt->fetch(PDO::FETCH_ASSOC);
 if($menu){
   $granted=effective_actions_for_menu($user,$menu);
   if(!in_array(ACTION_VIEW,$granted,true) || !in_array($m['action'],$granted,true)) continue;
    $quick[]=['label'=>$m['label'],'path'=>$m['path'],'icon'=>$m['icon']];
 }
}
$scope=dash_one($pdo,'SELECT branch_name FROM branches WHERE id=?',[$branchId]);
json_success('Live dashboard loaded.',[
 'mode'=>'tenant','period'=>$period,'from'=>$from,'to'=>$to,
 'scope'=>['branch_name'=>$scope['branch_name']??'Branch'],
 'summary'=>[
   'gross_sales'=>$gross,'net_sales'=>$net,'returns'=>$returnAmount,'previous_net_sales'=>$priorNet,
   'growth_percent'=>$growth,'invoice_count'=>(int)($sales['invoice_count']??0),
   'average_invoice'=>dash_amount($sales['average_invoice']??0),
   'collections'=>dash_amount($receipts['receipts']??0),
   'refunds'=>dash_amount($receipts['refunds']??0),
   'cashback'=>dash_amount($receipts['cashback']??0),
   'purchase_amount'=>dash_amount($purchases['amount']??0),
   'purchase_count'=>(int)($purchases['purchase_count']??0),
   'expense_amount'=>dash_amount($expenses['amount']??0),
   'receivables'=>dash_amount($receivable),'customer_advance'=>dash_amount($customerAdvance),
   'receivable_customers'=>$overdueCustomerCount,
   'purchase_payable'=>dash_amount($payable['amount']??0),
   'open_purchases'=>(int)($payable['open_purchases']??0),
   'customers'=>(int)($customers['total_customers']??0),
   'active_customers'=>(int)($customers['active_customers']??0),
   'new_customers'=>(int)($customers['new_customers']??0),
   'products'=>(int)($products['total_products']??0),
   'active_products'=>(int)($products['active_products']??0),
   'low_stock_count'=>$lowStockCount,'out_of_stock'=>$outOfStock
 ],
 'charts'=>['sales'=>$trend,'payments'=>$methods],
 'recent_invoices'=>$recent,
 'top_products'=>$topProducts,
 'stock_alerts'=>$lowStock,
 'staff_sales'=>$salesPeople,
 'top_debtors'=>$topDebtors,
 'quick_links'=>$quick,
 'generated_at'=>date('Y-m-d H:i:s')
]);
