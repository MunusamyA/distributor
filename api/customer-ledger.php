<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

/** Live receivables ledger: DR increases debt, CR decreases debt. Allocations
 * match credits with debts but are NOT ledger movements (no double counting).
 */
function cl_rows(PDO $db, string $sql, array $args=[]): array {
    $q=$db->prepare($sql); $q->execute($args); return $q->fetchAll(PDO::FETCH_ASSOC);
}
function cl_date($value, string $name): ?string {
    $s=trim((string)$value); if ($s==='') return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
    if (!$d || $d->format('Y-m-d')!==$s) json_error("Invalid $name.",422,[$name=>'Enter a valid date.']);
    return $s;
}
function cl_ref($value): int {
    try { $v=(int)decryptReference(trim((string)$value),'customer'); if ($v>0) return $v; }
    catch (Throwable $e) {}
    json_error('Select a valid customer.',422,['customer_ref'=>'Select a valid customer.']); return 0;
}
function cl_add(array &$items,string $date,string $type,string $reference,string $particular,float $dr,float $cr,int $sort,string $url='',string $sortTime=''): void {
    $items[]=['date'=>$date,'sort_time'=>$sortTime,'type_key'=>$type,'type_label'=>ucwords(str_replace('_',' ',$type)),
        'reference'=>$reference,'particulars'=>$particular,'debit'=>round($dr,2),'credit'=>round($cr,2),
        'running_balance'=>0,'view_url'=>$url,'_sort'=>$sort];
}
function cl_view(string $file,string $kind,int $id): string {
    return $file.'?ref='.rawurlencode(encryptReference($kind,$id));
}
function cl_money(float $v): float { return round($v,2); }

if (request_method()!=='GET') json_error('Method not allowed.',405);
$access=require_permission('customer-ledger.php',ACTION_VIEW);
$user=$access['user']; $branch=(int)($user['branch_id']??0);
if ((int)($user['role_type']??0)===2 || $branch<1) json_error('Active tenant branch required.',403);
$db=db();
$b=cl_rows($db,'SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1',[$branch]);
if (!$b) json_error('Branch is unavailable.',403);
$types=[['value'=>'','label'=>'All Transactions']];
foreach (['opening'=>'Opening','sale'=>'Sales Invoice','receipt'=>'Customer Receipt','sales_return'=>'Sales Return','refund'=>'Refund to Customer','cashback'=>'Cashback','settlement_discount'=>'Settlement Discount'] as $k=>$v) $types[]=['value'=>$k,'label'=>$v];
if (isset($_GET['options'])) {
    $selectedCode=null;
    if(trim((string)($_GET['selected_ref']??''))!==''){
       $selectedId=cl_ref($_GET['selected_ref']);
       $row=cl_rows($db,'SELECT customer_code FROM customers WHERE id=? AND branch_id=?',[$selectedId,$branch]);
       if($row)$selectedCode=$row[0]['customer_code'];
    }
    $customers=cl_rows($db,'SELECT c.id,c.customer_code,c.customer_name,c.mobile,c.line_id,COALESCE(l.line_name,\'\') line_name FROM customers c LEFT JOIN business_lines l ON l.id=c.line_id AND l.branch_id=c.branch_id WHERE c.branch_id=? ORDER BY c.customer_name,c.id',[$branch]);
    foreach ($customers as &$c) { $c['ref']=encryptReference('customer',(int)$c['id']);unset($c['id']); }unset($c);
    json_success('Customer Ledger options.', ['customers'=>$customers,'selected_customer_code'=>$selectedCode,'transaction_types'=>$types,'allowed_actions'=>$access['actions']]);
}
$ref=trim((string)($_GET['customer_ref']??''));
if ($ref==='') json_success('Select a customer.', ['customer'=>null,'transactions'=>[],'summary'=>null,'allowed_actions'=>$access['actions']]);
$id=cl_ref($ref);
$cs=cl_rows($db,'SELECT id,customer_code,customer_name,mobile,opening_balance,opening_balance_type,created_at FROM customers WHERE branch_id=? AND id=? LIMIT 1',[$branch,$id]);
if (!$cs) json_error('Customer not found in this branch.',404);
$c=$cs[0];
$start=cl_date($_GET['date_from']??'','date_from'); $end=cl_date($_GET['date_to']??'','date_to');
if ($start!==null&&$end!==null&&$start>$end) json_error('From Date must not exceed To Date.',422);
$type=trim((string)($_GET['transaction_type']??''));
if (!in_array($type,['','opening','sale','receipt','sales_return','refund','cashback','settlement_discount'],true)) json_error('Invalid transaction filter.',422);
$opening=(int)$c['opening_balance_type']===2?-(float)$c['opening_balance']:(float)$c['opening_balance'];
$items=[];
// Only genuine posted sales are recognised. Proforma/quotation are not receivables.
$rows=cl_rows($db,"SELECT id,document_no,document_date,created_at,document_type,grand_total FROM sales_invoices
    WHERE branch_id=? AND customer_id=? AND status=2 AND document_type IN (3,4,5)
    ORDER BY document_date,id",[$branch,$id]);
foreach ($rows as $r) cl_add($items,$r['document_date'],'sale',$r['document_no'],'Posted Sales Invoice', (float)$r['grand_total'],0,10,
    cl_view('sales-view.php','sales_invoice',(int)$r['id']),$r['created_at']);

$rows=cl_rows($db,"SELECT sr.id,sr.return_no,sr.return_date,sr.created_at,si.document_no,
    COALESCE(SUM(sri.return_amount),0) total
    FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
    JOIN sales_return_items sri ON sri.sales_return_id=sr.id
    WHERE sr.branch_id=? AND si.customer_id=? AND si.status=2 AND sr.status=1
    GROUP BY sr.id,sr.return_no,sr.return_date,sr.created_at,si.document_no
    ORDER BY sr.return_date,sr.id",[$branch,$id]);
foreach ($rows as $r) cl_add($items,$r['return_date'],'sales_return',$r['return_no'],'Return against '.$r['document_no'],0,(float)$r['total'],20,
    cl_view('sales-return-view.php','sales_return',(int)$r['id']),$r['created_at']);

$rows=cl_rows($db,"SELECT ct.id,ct.transaction_no,ct.transaction_date,ct.created_at,ct.transaction_type,ct.amount,
    COALESCE((SELECT GROUP_CONCAT(DISTINCT CASE d.payment_mode WHEN 1 THEN 'Cash' WHEN 2 THEN 'UPI' WHEN 3 THEN 'Bank' WHEN 4 THEN 'Cheque' END SEPARATOR ', ') FROM customer_transaction_details d WHERE d.transaction_id=ct.id),'') modes
    FROM customer_transactions ct WHERE ct.branch_id=? AND ct.customer_id=? AND ct.status=1 AND ct.transaction_type IN (1,2,3)
    ORDER BY ct.transaction_date,ct.id",[$branch,$id]);
foreach ($rows as $r) {
    $tx=(int)$r['transaction_type']; $key=$tx===1?'receipt':($tx===2?'refund':'cashback');
    // Cashback source_type=4 is issued to a customer as credit, not an outgoing
    // refund by default. The signed receipt/cashback accounting reflects that.
    $debit=$tx===2?(float)$r['amount']:0.0;
    $credit=$tx===1 || $tx===3?(float)$r['amount']:0.0;
    $url=$tx===1?cl_view('customer-payment-view.php','customer_transaction',(int)$r['id']):'';
    cl_add($items,$r['transaction_date'],$key,$r['transaction_no'],($r['modes']?:($tx===3?'Customer cashback / credit':'Payment')),$debit,$credit,30,$url,$r['created_at']);
}
// Only source_type=5 is an actual write-off in its own right; source_type=1,2,3,4
// allocations are settlement links, not separate revenue/cash postings.
$discountRows=cl_rows($db,"SELECT ct.id,ct.transaction_no,ct.transaction_date,ct.created_at,COALESCE(SUM(a.amount),0) discount
  FROM customer_transactions ct JOIN customer_transaction_allocations a
  ON a.branch_id=ct.branch_id AND a.customer_id=ct.customer_id
    AND a.source_type=5 AND a.source_id=ct.id AND a.status=1
  WHERE ct.branch_id=? AND ct.customer_id=? AND ct.transaction_type=1 AND ct.status=1
  GROUP BY ct.id,ct.transaction_no,ct.transaction_date,ct.created_at ORDER BY ct.transaction_date,ct.id",[$branch,$id]);
foreach($discountRows as $d){
  if((float)$d['discount']<=0)continue;
  cl_add($items,$d['transaction_date'],'settlement_discount',$d['transaction_no'],
     'Customer settlement write-off',0,(float)$d['discount'],31,
     cl_view('customer-payment-view.php','customer_transaction',(int)$d['id']),$d['created_at']);
}
// All other customer_transaction_allocations are links, not separate postings.
usort($items,static fn($a,$b)=>[$a['date'],$a['_sort'],$a['sort_time'],$a['reference']]<=>[$b['date'],$b['_sort'],$b['sort_time'],$b['reference']]);
$begin=$opening;
$period=['sale'=>0.,'receipt'=>0.,'sales_return'=>0.,'refund'=>0.,'cashback'=>0.,'settlement_discount'=>0.];
foreach ($items as $r) if ($start!==null && $r['date']<$start) $begin+=($r['debit']-$r['credit']);
$running=cl_money($begin);$visible=[];$debits=0.;$credits=0.;
$visible[]=['date'=>$start?:substr((string)$c['created_at'],0,10),'type_key'=>'opening','type_label'=>$start?'Brought Forward':'Opening Balance',
  'reference'=>$start?'B/F':'OPENING','particulars'=>$running>=0?'Receivable (Dr)':'Advance / Credit (Cr)',
  'debit'=>$running>0?cl_money($running):0.,'credit'=>$running<0?cl_money(-$running):0.,
  'running_balance'=>$running,'view_url'=>''];
foreach ($items as $r) {
    if ($start!==null&&$r['date']<$start) continue;
    if ($end!==null&&$r['date']>$end) continue;
    $running=cl_money($running+$r['debit']-$r['credit']);
    $r['running_balance']=$running;
    $debits+=$r['debit'];$credits+=$r['credit'];
    $period[$r['type_key']]+=$r['debit']+$r['credit'];
    unset($r['_sort'],$r['sort_time']);
    if ($type===''||$type===$r['type_key']) $visible[]=$r;
}
if ($type!==''&&$type!=='opening') $visible=array_values(array_filter($visible,static fn($r)=>$r['type_key']!=='opening'));
if ($type==='opening') $visible=array_slice($visible,0,1);

// Available credit is an allocation-based position, not extra ledger turnover.
// Opening advances: source 3. Return credits: source 2. Receipt advances: source 1.
$sourceTotals=cl_rows($db,"SELECT 3 source_type,c.id source_id,c.opening_balance amount FROM customers c
    WHERE c.branch_id=? AND c.id=? AND c.opening_balance_type=2 AND c.opening_balance>0
    UNION ALL SELECT 2,sri.id,sri.return_amount FROM sales_return_items sri
      JOIN sales_returns sr ON sr.id=sri.sales_return_id
      JOIN sales_invoices si ON si.id=sr.sales_invoice_id
      WHERE sr.branch_id=? AND si.customer_id=? AND sr.status=1 AND sri.settlement_type=1
    UNION ALL SELECT CASE ct.transaction_type WHEN 3 THEN 4 ELSE 1 END,ct.id,ct.amount
      FROM customer_transactions ct WHERE ct.branch_id=? AND ct.customer_id=? AND ct.status=1 AND ct.transaction_type IN(1,3)",[$branch,$id,$branch,$id,$branch,$id]);
$used=cl_rows($db,'SELECT source_type,source_id,SUM(amount) used FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND status=1 GROUP BY source_type,source_id',[$branch,$id]);
$applied=[];foreach ($used as $u) $applied[$u['source_type'].':'.$u['source_id']]=(float)$u['used'];
$available=0.; foreach ($sourceTotals as $s) $available+=max(0,(float)$s['amount']-($applied[$s['source_type'].':'.$s['source_id']]??0));
$sum=['opening_balance'=>cl_money($begin),'sales'=>cl_money($period['sale']),'receipts'=>cl_money($period['receipt']),
  'returns'=>cl_money($period['sales_return']),'refunds'=>cl_money($period['refund']),'cashback'=>cl_money($period['cashback']),'settlement_discount'=>cl_money($period['settlement_discount']),
  'total_debit'=>cl_money($debits),'total_credit'=>cl_money($credits),
  'closing_balance'=>cl_money($running),'available_credit_now'=>cl_money($available),
  'balance_type'=>$running>0.004?'Dr':($running<-.004?'Cr':'Settled')];
unset($c['id'],$c['opening_balance'],$c['opening_balance_type'],$c['created_at']);
json_success('Live Customer Ledger loaded.',['customer'=>$c,'transactions'=>$visible,'summary'=>$sum,
  'credit_note'=>'Available credit is calculated as of now from active allocations, not a historic period balance.',
  'allowed_actions'=>$access['actions']]);
