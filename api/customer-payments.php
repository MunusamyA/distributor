<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

/**
 * Customer Receipts. Uses existing customer_transactions/details/allocations,
 * account_transactions and posted sales_invoices.  No new accounting tables.
 * Edit = cancel original with auditable reversals, post a replacement.
 * Cancellation = audit-safe accounting reversal, never physical cash refund.
 */
final class CustomerPaymentError extends RuntimeException {
    public function __construct(string $message, public array $fields = [], public int $http = 422) {
        parent::__construct($message);
    }
}
function cp_fail(string $message, array $fields = [], int $http = 422): never { throw new CustomerPaymentError($message, $fields, $http); }
function cp_rows(PDO $pdo,string $sql,array $bind=[]): array { $s=$pdo->prepare($sql);$s->execute($bind);return $s->fetchAll(PDO::FETCH_ASSOC); }
function cp_row(PDO $pdo,string $sql,array $bind=[]): ?array { $s=$pdo->prepare($sql);$s->execute($bind);$v=$s->fetch(PDO::FETCH_ASSOC);return $v?:null; }
function cp_money(float $v): float { return round($v,2); }
function cp_ref(string $kind, $value): int {
    try {$id=decryptReference(trim((string)$value),$kind); if($id>0)return (int)$id;} catch(Throwable $e){}
    cp_fail('Invalid or missing '.str_replace('_',' ',$kind).' reference.',[],422);
}
function cp_date($value,string $label): string {
    $v=trim((string)$value);$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    if(!$d || $d->format('Y-m-d')!==$v)cp_fail("Enter a valid {$label}.",[$label=>'Invalid date.']);
    return $v;
}
function cp_ctx(array $u): array {
    $id=(int)($u['branch_id']??0);
    if((int)($u['role_type']??0)===2 || $id<=0)json_error('Customer Payments require an active tenant branch.',403);
    $branch=cp_row(db(),'SELECT b.id,b.company_id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1',[$id]);
    if(!$branch)json_error('Branch is inactive or unavailable.',403);
    return ['branch'=>(int)$branch['id'],'company'=>(int)$branch['company_id'],'user'=>(int)$u['id']];
}
function cp_customer(PDO $pdo,int $branch,int $id,bool $lock=false): array {
    $r=cp_row($pdo,'SELECT c.*,l.line_name FROM customers c LEFT JOIN business_lines l ON l.id=c.line_id AND l.branch_id=c.branch_id WHERE c.branch_id=? AND c.id=?'.($lock?' FOR UPDATE':''),[$branch,$id]);
    if(!$r || (int)$r['status']!==1)cp_fail('Choose an active customer in your branch.', ['customer_ref'=>'Invalid customer.']);
    return $r;
}
function cp_open_due(PDO $pdo,int $branch,array $c,int $exclude=0): float {
    if((int)$c['opening_balance_type']!==1)return 0.;
    $sql='SELECT COALESCE(SUM(a.amount),0) paid FROM customer_transaction_allocations a WHERE a.branch_id=? AND a.customer_id=? AND a.target_type=1 AND a.status=1';
    $bind=[$branch,(int)$c['id']];
    if($exclude){$sql.=' AND NOT (a.source_type IN (1,5) AND a.source_id=?)';$bind[]=$exclude;}
    $r=cp_row($pdo,$sql,$bind);
    return cp_money(max(0,(float)$c['opening_balance']-(float)$r['paid']));
}
function cp_invoices(PDO $pdo,int $branch,int $customer,int $exclude=0): array {
    $bind=[];
    $ex=$exclude?' AND NOT (a.source_type IN (1,5) AND a.source_id=?)':'';
    if($exclude)$bind[]=$exclude;
    $rows=cp_rows($pdo,"SELECT s.id,s.document_no,s.document_date,s.grand_total,
        COALESCE((SELECT SUM(a.amount) FROM customer_transaction_allocations a
         WHERE a.branch_id=s.branch_id AND a.customer_id=s.customer_id AND a.target_type=2
           AND a.target_id=s.id AND a.status=1 $ex),0) AS allocated
        FROM sales_invoices s WHERE s.branch_id=? AND s.customer_id=? AND s.status=2
          AND s.document_type IN (4,5) ORDER BY s.document_date,s.id",array_merge($bind,[ $branch,$customer]));
    foreach($rows as &$r){$r['balance']=cp_money(max(0,(float)$r['grand_total']-(float)$r['allocated']));$r['ref']=encryptReference('sales_invoice',(int)$r['id']);unset($r['id']);}unset($r);
    return $rows;
}
function cp_invoice_due(PDO $pdo,int $branch,int $customer,int $invoice,int $exclude=0): float {
    $row=cp_row($pdo,'SELECT id,grand_total FROM sales_invoices WHERE branch_id=? AND customer_id=? AND id=? AND status=2 AND document_type IN (4,5)',[$branch,$customer,$invoice]);
    if(!$row)cp_fail('The selected posted invoice does not belong to this customer.', ['invoice_ref'=>'Choose a valid posted invoice.']);
    $sql='SELECT COALESCE(SUM(amount),0) paid FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND target_type=2 AND target_id=? AND status=1';
    $args=[$branch,$customer,$invoice];
    if($exclude){$sql.=' AND NOT (source_type IN (1,5) AND source_id=?)';$args[]=$exclude;}
    $q=cp_row($pdo,$sql,$args);
    return cp_money(max(0,(float)$row['grand_total']-(float)$q['paid']));
}
function cp_balances(PDO $pdo,int $branch,array $c,int $exclude=0): array {
    $opening=cp_open_due($pdo,$branch,$c,$exclude);
    $invoices=cp_invoices($pdo,$branch,(int)$c['id'],$exclude);
    $sales=0.;foreach($invoices as $r)$sales+=(float)$r['balance'];
    return ['opening_outstanding'=>$opening,'invoice_outstanding'=>cp_money($sales),'total_outstanding'=>cp_money($opening+$sales),'invoices'=>$invoices];
}
/** Stable, non-reversible branch-scoped customer identity for row deduplication. */
function cp_customer_key(int $branch,int $customer): string {
    return hash_hmac('sha256',$branch.':'.$customer,encryption_key());
}
function cp_options(PDO $pdo,int $branch): array {
    $customers=cp_rows($pdo,'SELECT id,customer_code,customer_name,mobile,line_id FROM customers WHERE branch_id=? AND status=1 ORDER BY customer_name,id',[$branch]);
    foreach($customers as &$c){$c['customer_key']=cp_customer_key($branch,(int)$c['id']);$c['ref']=encryptReference('customer',(int)$c['id']);unset($c['id']);}unset($c);
    $accounts=cp_rows($pdo,'SELECT id,account_name,account_code,account_type,status FROM accounts WHERE branch_id=? AND status=1 ORDER BY account_type,account_name',[$branch]);
    foreach($accounts as &$a){$a['ref']=encryptReference('account',(int)$a['id']);unset($a['id']);}unset($a);
    $lines=cp_rows($pdo,'SELECT id,line_name,line_code FROM business_lines WHERE branch_id=? AND status=1 ORDER BY sort_order,line_name',[$branch]);
    return ['customers'=>$customers,'accounts'=>$accounts,'lines'=>$lines];
}
/** Bulk read-only balances for Evening Collection. Matches cp_open_due + cp_invoices.
 * Uses one aggregated query instead of an API request for every customer. */
function cp_dispatch_balances(PDO $pdo,int $branch,int $line=0): array {
    $params=[$branch,$branch,$branch,$branch];
    $where='c.branch_id=? AND c.status=1';
    if($line>0){
        $valid=cp_row($pdo,'SELECT id FROM business_lines WHERE id=? AND branch_id=? AND status=1',[$line,$branch]);
        if(!$valid)cp_fail('Invalid distribution line.',[],403);
        $where.=' AND c.line_id=?';$params[]=$line;
    }
    $sql="SELECT c.id,c.opening_balance,c.opening_balance_type,
        COALESCE(op.paid,0) opening_paid,COALESCE(inv.due,0) invoice_due
        FROM customers c
        LEFT JOIN (
            SELECT customer_id,SUM(amount) paid
            FROM customer_transaction_allocations
            WHERE branch_id=? AND target_type=1 AND status=1 GROUP BY customer_id
        ) op ON op.customer_id=c.id
        LEFT JOIN (
            SELECT si.customer_id, SUM(GREATEST(0,si.grand_total-COALESCE(a.paid,0))) due
            FROM sales_invoices si
            LEFT JOIN (
                SELECT target_id,SUM(amount) paid
                FROM customer_transaction_allocations
                WHERE branch_id=? AND target_type=2 AND status=1 GROUP BY target_id
            ) a ON a.target_id=si.id
            WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (4,5)
            GROUP BY si.customer_id
        ) inv ON inv.customer_id=c.id
        WHERE $where";
    $out=[];
    foreach(cp_rows($pdo,$sql,$params) as $row){
        $opening=(int)$row['opening_balance_type']===1
            ?cp_money(max(0,(float)$row['opening_balance']-(float)$row['opening_paid'])):0.;
        $invoices=cp_money(max(0,(float)$row['invoice_due']));
        $out[cp_customer_key($branch,(int)$row['id'])]=[
            'opening_outstanding'=>$opening,
            'invoice_outstanding'=>$invoices,
            'total_outstanding'=>cp_money($opening+$invoices)
        ];
    }
    return $out;
}
function cp_payments(PDO $pdo,int $branch,array $rows): array {
    if(count($rows)<1 || count($rows)>4)cp_fail('Add at least one payment mode (maximum four).',['payments'=>'Choose payment modes.']);
    $used=[];$result=[];$total=0.;
    foreach($rows as $i=>$p){
        if(!is_array($p))cp_fail('Invalid payment row.');
        $mode=(int)($p['payment_mode']??$p['mode']??0);
        if(!in_array($mode,[1,2,3,4],true) || isset($used[$mode]))cp_fail('Use each payment mode only once.',['payments'=>'Duplicate or invalid payment mode.']);
        $used[$mode]=true;$account=cp_ref('account',$p['account_ref']??'');
        $a=cp_row($pdo,'SELECT id,account_type FROM accounts WHERE id=? AND branch_id=? AND status=1',[$account,$branch]);
        if(!$a || (int)$a['account_type']!==($mode===1?1:2))cp_fail('Choose a valid Cash or Bank account for the selected mode.', ['payments'=>'Invalid account.']);
        $raw=trim((string)($p['amount']??''));
        if(!preg_match('/^(?:[0-9]+)(?:\.[0-9]{1,2})?$/',$raw))cp_fail('Enter a valid positive payment amount (up to 2 decimals).',['payments'=>'Invalid amount.']);
        $amount=cp_money((float)$raw);if($amount<=0)cp_fail('Payment amount must exceed zero.',['payments'=>'Invalid amount.']);
        $ref=trim((string)($p['reference_no']??$p['reference']??''));
        if(strlen($ref)>100 || ($mode!==1 && $ref===''))cp_fail('UPI, Bank and Cheque require a reference number.',['payments'=>'Reference required.']);
        $cheque=$mode===4?cp_date($p['cheque_date']??'','cheque_date'):null;
        $result[]=['mode'=>$mode,'account'=>$account,'amount'=>$amount,'reference'=>$ref,'cheque'=>$cheque];$total+=$amount;
    }
    return ['payments'=>$result,'total'=>cp_money($total)];
}
/** Discount source_type=5 is a non-cash receivable write-off, associated with a receipt ID.
 * It must never become customer advance or cash/bank turnover. */
function cp_discount(int $type,$value,float $selectedDue,float $cash,int $paymentFor): array {
    if(!in_array($type,[0,1,2],true))cp_fail('Select valid Settlement Discount Type.',['settlement_discount_type'=>'Invalid discount type.']);
    $raw=trim((string)$value);
    if($type===0){
        if($raw!=='' && is_numeric($raw) && (float)$raw>0)cp_fail('Choose Settlement Discount Type before entering a discount value.',['settlement_discount_type'=>'Select a type.']);
        return ['type'=>0,'value'=>0.,'amount'=>0.];
    }
    if(!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/',$raw)) cp_fail('Enter a valid discount value with up to 2 decimal places.',['settlement_discount_value'=>'Invalid amount or percentage.']);
    $value=(float)$raw;
    if($value<=0 || ($type===1 && $value>100))cp_fail($type===1?'Discount percentage must be greater than 0 and at most 100.':'Discount amount must be greater than zero.',['settlement_discount_value'=>'Out of range.']);
    if($paymentFor===4)cp_fail('Settlement Discount cannot be applied to Customer Advance.',['settlement_discount_type'=>'Not applicable for Advance.']);
    if($selectedDue<=0.005)cp_fail('There is no outstanding balance eligible for a settlement discount.');
    $amount=cp_money($type===1?($selectedDue*$value/100):$value);
    // Never invent a negative receivable or turn a discount into spare customer credit.
    if($amount<=0 || $amount > cp_money(max(0,$selectedDue-$cash))+.005)cp_fail('Payment plus Settlement Discount exceeds selected outstanding. Reduce the payment or discount.',['settlement_discount_value'=>'Exceeds remaining outstanding.'],409);
    return ['type'=>$type,'value'=>$value,'amount'=>$amount];
}
function cp_selected_due(PDO $pdo,int $branch,array $c,int $paymentFor,?int $invoice): float {
    if($paymentFor===4)return 0.;
    if($paymentFor===1)return cp_open_due($pdo,$branch,$c);
    if($paymentFor===3)return cp_invoice_due($pdo,$branch,(int)$c['id'],(int)$invoice);
    return cp_balances($pdo,$branch,$c)['total_outstanding'];
}
function cp_next_no(PDO $pdo,int $branch): string {
    // Branch row is locked by the caller to serialize receipt numbering.
    $prefix='RCT-'.date('ym').'-';
    $r=cp_row($pdo,'SELECT transaction_no FROM customer_transactions WHERE branch_id=? AND transaction_no LIKE ? ORDER BY id DESC LIMIT 1',[$branch,$prefix.'%']);
    $last=$r?strrchr($r['transaction_no'],'-'):false;
    $n=$last?((int)substr($last,1))+1:1;
    for($k=0;$k<20;$k++,$n++){
        $no=$prefix.str_pad((string)$n,6,'0',STR_PAD_LEFT);
        if(!cp_row($pdo,'SELECT id FROM customer_transactions WHERE branch_id=? AND transaction_no=?',[$branch,$no]))return $no;
    }
    cp_fail('Unable to generate a unique receipt number.',[],409);
}
function cp_alloc(PDO $pdo,int $branch,int $customer,int $receipt,int $target,?int $targetId,float $amount,int $sourceType=1): void {
    if($amount<=0)return;
    if(!in_array($sourceType,[1,5],true))cp_fail('Invalid receipt allocation source.');
    $pdo->prepare('INSERT INTO customer_transaction_allocations(branch_id,customer_id,source_type,source_id,target_type,target_id,amount,status,created_at) VALUES (?,?,?,?,?,?,?,1,NOW())')
        ->execute([$branch,$customer,$sourceType,$receipt,$target,$targetId,cp_money($amount)]);
}
function cp_allocate(PDO $pdo,int $branch,array $c,int $receipt,float $cash,int $for,?int $invoice,float $discount=0.): array {
    $customer=(int)$c['id'];$cashLeft=cp_money($cash);$discountLeft=cp_money($discount);$used=[];
    $apply=function(int $target,?int $targetId,string $label,float $due) use($pdo,$branch,$customer,$receipt,&$cashLeft,&$discountLeft,&$used): void {
        $paid=cp_money(min($due,$cashLeft));
        $writeOff=cp_money(min(max(0,$due-$paid),$discountLeft));
        if($paid>0){cp_alloc($pdo,$branch,$customer,$receipt,$target,$targetId,$paid,1);$cashLeft=cp_money($cashLeft-$paid);}
        if($writeOff>0){cp_alloc($pdo,$branch,$customer,$receipt,$target,$targetId,$writeOff,5);$discountLeft=cp_money($discountLeft-$writeOff);}
        if($paid>0 || $writeOff>0)$used[]=['target'=>$label,'amount'=>$paid,'discount'=>$writeOff,'settled'=>cp_money($paid+$writeOff)];
    };
    if($for===1 || $for===2){$apply(1,null,'Opening Balance',cp_open_due($pdo,$branch,$c));}
    if($for===3){
        if($invoice===null)cp_fail('Choose a posted invoice.',['invoice_ref'=>'Required.']);
        $doc=cp_row($pdo,'SELECT document_no FROM sales_invoices WHERE id=? AND branch_id=? AND customer_id=? AND status=2',[$invoice,$branch,$customer]);
        $apply(2,$invoice,(string)($doc['document_no']??'Particular Invoice'),cp_invoice_due($pdo,$branch,$customer,$invoice));
    }elseif($for===2){
        $invoices=cp_rows($pdo,'SELECT id,document_no FROM sales_invoices WHERE branch_id=? AND customer_id=? AND status=2 AND document_type IN(4,5) ORDER BY document_date,id',[$branch,$customer]);
        foreach($invoices as $inv){
            if($cashLeft<=0.005 && $discountLeft<=0.005)break;
            $id=(int)$inv['id'];$apply(2,$id,(string)$inv['document_no'],cp_invoice_due($pdo,$branch,$customer,$id));
        }
    }
    if($discountLeft>.005)cp_fail('Settlement Discount could not be fully allocated to a due. Recheck customer outstanding before posting.',[],409);
    if(in_array($for,[1,3],true) && $cashLeft>.005)cp_fail('Amount exceeds selected opening balance or invoice outstanding.',['payments'=>'Reduce payment amount.'],409);
    if($for===4)$cashLeft=$cash;
    return ['allocations'=>$used,'advance'=>cp_money($cashLeft),'settlement_discount'=>cp_money($discount-$discountLeft),'cash_applied'=>cp_money($cash-$cashLeft)];
}
function cp_post(PDO $pdo,int $branch,int $user,int $customer,string $date,int $for,array $items,?int $invoice,int $replaces=0): array {
    $no=cp_next_no($pdo,$branch);$sum=$items['total'];
    $stmt=$pdo->prepare('INSERT INTO customer_transactions(branch_id,customer_id,transaction_no,transaction_date,transaction_type,payment_for,reversal_of_id,amount,status,created_by,created_at) VALUES (?,?,?,?,1,?,?,?,1,?,NOW())');
    $stmt->execute([$branch,$customer,$no,$date,$for,$replaces?:null,$sum,$user]);$id=(int)$pdo->lastInsertId();
    foreach($items['payments'] as $p){
        $pdo->prepare('INSERT INTO customer_transaction_details(transaction_id,payment_mode,account_id,amount,reference_no,cheque_date) VALUES (?,?,?,?,?,?)')
            ->execute([$id,$p['mode'],$p['account'],$p['amount'],$p['reference']?:null,$p['cheque']]);
        $detail=(int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO account_transactions(branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at) VALUES (?,?,1,'customer_transaction_detail',?,?,?,?,NOW())")
            ->execute([$branch,$p['account'],$detail,$date,$p['amount'],$user]);
    }
    return ['id'=>$id,'no'=>$no];
}
/** Validate the full customer receipt cash trail BEFORE reversing any posting.
 * An inconsistent or previously reversed receipt requires manual reconciliation. */
function cp_verify_cash_trail(PDO $pdo,int $branch,array $receipt,array $details): void {
    if (!$details) cp_fail('Receipt has no payment details; manual reconciliation is required.',[],409);
    $detailTotal = 0.;
    foreach ($details as $d) {
        $amount = cp_money((float)$d['amount']);
        if ($amount <= 0.) cp_fail('Receipt contains invalid payment details.',[],409);
        $detailTotal = cp_money($detailTotal + $amount);
        $postings = cp_rows($pdo,
            "SELECT id,account_id,transaction_type,amount FROM account_transactions
             WHERE branch_id=? AND reference_type='customer_transaction_detail' AND reference_id=? FOR UPDATE",
            [$branch,(int)$d['id']]);
        if (count($postings) !== 1 || (int)$postings[0]['account_id'] !== (int)$d['account_id']
            || (int)$postings[0]['transaction_type'] !== 1
            || abs((float)$postings[0]['amount'] - $amount) > .005) {
            cp_fail('Receipt cash/bank posting does not match its payment row. Reconcile before editing or cancelling.',[],409);
        }
        $reversal = cp_row($pdo,
            "SELECT id FROM account_transactions WHERE branch_id=? AND reference_type='customer_payment_reversal' AND reference_id=? LIMIT 1 FOR UPDATE",
            [$branch,(int)$d['id']]);
        if ($reversal) cp_fail('Receipt money was already reversed. Manual reconciliation is required.',[],409);
    }
    if (abs($detailTotal - cp_money((float)$receipt['amount'])) > .005) {
        cp_fail('Receipt payment details do not match the receipt total. Reconcile before editing or cancelling.',[],409);
    }
}
function cp_cancel(PDO $pdo,int $branch,int $user,int $id): array {
    $old=cp_row($pdo,'SELECT * FROM customer_transactions WHERE id=? AND branch_id=? AND transaction_type=1 FOR UPDATE',[$id,$branch]);
    if(!$old)cp_fail('Customer Receipt was not found.',[],404);
    if((int)$old['status']!==1)cp_fail('This receipt is already cancelled.',[],409);
    $alloc=cp_rows($pdo,'SELECT * FROM customer_transaction_allocations WHERE branch_id=? AND customer_id=? AND source_type IN (1,5) AND source_id=? AND status=1 FOR UPDATE',[$branch,(int)$old['customer_id'],$id]);
    $appliedCash=0.;
    foreach($alloc as $a){
        if(!in_array((int)$a['target_type'],[1,2],true))
            cp_fail('Receipt credit has dependent movements; reconcile before editing or cancelling.',[],409);
        if ((int)$a['target_type']===2) {
            $invoice=cp_row($pdo,'SELECT id,status,customer_id FROM sales_invoices WHERE id=? AND branch_id=? FOR UPDATE',[(int)$a['target_id'],$branch]);
            if (!$invoice || (int)$invoice['customer_id'] !== (int)$old['customer_id'] || (int)$invoice['status'] !== 2)
                cp_fail('Receipt is allocated to an invalid or non-posted invoice. Reconcile before editing or cancelling.',[],409);
        }
        if ((int)$a['source_type']===1)$appliedCash=cp_money($appliedCash+(float)$a['amount']);
    }
    if ($appliedCash > cp_money((float)$old['amount']) + .005)
        cp_fail('Receipt has more active cash allocations than was received.',[],409);
    $details=cp_rows($pdo,'SELECT * FROM customer_transaction_details WHERE transaction_id=? FOR UPDATE',[$id]);
    cp_verify_cash_trail($pdo,$branch,$old,$details);
    foreach($details as $d){
        $pdo->prepare("INSERT INTO account_transactions(branch_id,account_id,transaction_type,reference_type,reference_id,transaction_date,amount,created_by,created_at) VALUES (?,?,2,'customer_payment_reversal',?,?,?,?,NOW())")
            ->execute([$branch,(int)$d['account_id'],(int)$d['id'],date('Y-m-d'),(float)$d['amount'],$user]);
    }
    $pdo->prepare('UPDATE customer_transaction_allocations SET status=0 WHERE branch_id=? AND customer_id=? AND source_type IN (1,5) AND source_id=? AND status=1')->execute([$branch,(int)$old['customer_id'],$id]);
    $pdo->prepare('UPDATE customer_transactions SET status=2 WHERE id=? AND branch_id=? AND status=1')->execute([$id,$branch]);
    return $old;
}
function cp_record(PDO $pdo,int $branch,int $id): array {
    $r=cp_row($pdo,'SELECT ct.*,c.customer_name,c.customer_code,c.mobile,c.line_id,bl.line_name,u.name AS created_name FROM customer_transactions ct JOIN customers c ON c.id=ct.customer_id JOIN business_lines bl ON bl.id=c.line_id LEFT JOIN users u ON u.id=ct.created_by WHERE ct.branch_id=? AND ct.id=? AND ct.transaction_type=1',[$branch,$id]);
    if(!$r)cp_fail('Receipt not found.',[],404);
    $details=cp_rows($pdo,'SELECT d.payment_mode,d.amount,d.reference_no,d.cheque_date,a.id AS account_id,a.account_name,a.account_code FROM customer_transaction_details d JOIN accounts a ON a.id=d.account_id WHERE d.transaction_id=? ORDER BY d.id',[$id]);
    foreach($details as &$d){$d['account_ref']=encryptReference('account',(int)$d['account_id']);unset($d['account_id']);}unset($d);
    $alloc=cp_rows($pdo,'SELECT a.source_type,a.target_type,a.target_id,a.amount,a.status AS allocation_status,s.document_no FROM customer_transaction_allocations a LEFT JOIN sales_invoices s ON s.id=a.target_id AND a.target_type=2 WHERE a.branch_id=? AND a.customer_id=? AND a.source_type IN (1,5) AND a.source_id=? ORDER BY a.id',[$branch,(int)$r['customer_id'],$id]);
    $settled=0.;$discount=0.;
    foreach($alloc as &$a){
        $a['is_discount']=(int)$a['source_type']===5;
        if((int)$a['allocation_status']===1){
            if($a['is_discount'])$discount+=(float)$a['amount'];else $settled+=(float)$a['amount'];
        }
        $a['target']=((int)$a['target_type']===1)?'Opening Balance':($a['document_no']?:'Invoice');
        $a['invoice_ref']=((int)$a['target_type']===2 && $a['target_id'])?encryptReference('sales_invoice',(int)$a['target_id']):null;
        unset($a['target_id']);
    }unset($a);
    $r['ref']=encryptReference('customer_transaction',$id);
    $r['customer_ref']=encryptReference('customer',(int)$r['customer_id']);
    $r['unallocated_advance']=(int)$r['status']===1?cp_money(max(0,(float)$r['amount']-$settled)):0.;
    $r['cash_applied']=cp_money($settled);
    $r['settlement_discount_amount']=cp_money($discount);
    $r['settlement_discount_type']=$discount>0?2:0;
    $r['settlement_discount_value']=cp_money($discount);
    // Numeric discount type/value are audit metadata; the actual write-off is in active allocations.
    $a=cp_row($pdo, 'SELECT new_data FROM audit_logs WHERE branch_id=? AND record_id=? AND new_data LIKE ? ORDER BY id DESC LIMIT 1',
        [$branch,$id,'%"settlement_discount_type"%']);
    if($a){
        $saved=json_decode((string)$a['new_data'],true);
        if(is_array($saved) && isset($saved['settlement_discount_type'])){
            $r['settlement_discount_type']=(int)$saved['settlement_discount_type'];
            $r['settlement_discount_value']=(float)($saved['settlement_discount_value']??$discount);
        }
    }
    $r['payments']=$details;$r['allocations']=$alloc;
    unset($r['id'],$r['customer_id'],$r['reversal_of_id']);
    return $r;
}
function cp_summary(PDO $pdo,int $branch,string $where,array $params): array {
    $r=cp_row($pdo,"SELECT COUNT(*) n,COALESCE(SUM(ct.amount),0) total,
       COALESCE(SUM(CASE WHEN ct.transaction_date=CURDATE() THEN ct.amount ELSE 0 END),0) today,
       COALESCE(SUM(CASE WHEN YEAR(ct.transaction_date)=YEAR(CURDATE()) AND MONTH(ct.transaction_date)=MONTH(CURDATE()) THEN ct.amount ELSE 0 END),0) this_month
       FROM customer_transactions ct JOIN customers c ON c.id=ct.customer_id
       WHERE ct.branch_id=? AND ct.transaction_type=1 AND ct.status=1 $where",array_merge([$branch],$params));
    return ['count'=>(int)$r['n'],'amount'=>cp_money((float)$r['total']),'today'=>cp_money((float)$r['today']),'month'=>cp_money((float)$r['this_month'])];
}

/** Atomic bulk evening collection. Reuses normal receipt/account/allocation helpers;
 * each selected customer gets one receipt. No extra ledger/accounting tables. */
function cp_dispatch_bulk(PDO $pdo,array $ctx,array $body): array {
    $branch=$ctx['branch'];$user=$ctx['user'];
    $date=cp_date($body['payment_date']??'','payment_date');
    $entries=$body['rows']??null;
    if(!is_array($entries)||count($entries)<1||count($entries)>100)cp_fail('Select between 1 and 100 customer receipts.');
    // Unique key for each row prevents a timed-out HTTP retry from charging twice.
    $key=trim((string)($body['batch_key']??''));
    if(!preg_match('/^[a-f0-9]{32}$/D',$key))cp_fail('Invalid submission token; reload the payment tab.');
    $pdo->beginTransaction();
    try{
        cp_row($pdo,'SELECT id FROM branches WHERE id=? FOR UPDATE',[$branch]);
        $result=[];$sum=0.;$seen=[];
        foreach($entries as $i=>$entry){
            if(!is_array($entry))cp_fail('Invalid receipt row.');
            $rowKey=$key.'-'.str_pad((string)$i,3,'0',STR_PAD_LEFT);
            if(cp_row($pdo,'SELECT id FROM customer_transactions WHERE branch_id=? AND dispatch_collection_key=? LIMIT 1',[$branch,$rowKey]))
                cp_fail('This collection submission was already saved. Refresh the page to see receipts.',[],409);
            $cid=cp_ref('customer',$entry['customer_ref']??'');
            $customer=cp_customer($pdo,$branch,$cid,true);
            if(isset($seen[$cid]))cp_fail('Select each customer only once per bulk collection.');
            $seen[$cid]=true;
            $for=(int)($entry['payment_for']??0);
            if(!in_array($for,[1,2,3,4],true))cp_fail('Select a Payment Against option for '.$customer['customer_name']);
            $invoice=$for===3?cp_ref('sales_invoice',$entry['invoice_ref']??''):null;
            if($for===3){
                $target=cp_row($pdo,'SELECT id FROM sales_invoices WHERE id=? AND branch_id=? AND customer_id=? AND document_type IN (4,5) AND status=2',[$invoice,$branch,$cid]);
                if(!$target)cp_fail('Selected posted invoice does not belong to this customer.');
            }
            $payments=cp_payments($pdo,$branch,is_array($entry['payments']??null)?$entry['payments']:[$entry]);
            $due=cp_selected_due($pdo,$branch,$customer,$for,$invoice);
            // Match Customer Payment Form: Overall (2) first settles opening/FIFO
            // and any excess becomes an unallocated customer advance.
            // Particular Invoice (3) and Opening Balance (1) cannot be overpaid.
            if(in_array($for,[1,3],true) && $payments['total']>$due+.005)
                cp_fail('Collected amount exceeds selected outstanding for '.$customer['customer_name'].'.',[],409);
            if(in_array($for,[1,3],true) && $due<.005)
                cp_fail('No selected outstanding for '.$customer['customer_name'].'.');
            $posted=cp_post($pdo,$branch,$user,$cid,$date,$for,$payments,$invoice);
            $allocated=cp_allocate($pdo,$branch,$customer,$posted['id'],$payments['total'],$for,$invoice);
            $pdo->prepare('UPDATE customer_transactions SET dispatch_collection_key=? WHERE id=? AND branch_id=?')
                ->execute([$rowKey,$posted['id'],$branch]);
            $sum=cp_money($sum+$payments['total']);
            $result[]=['receipt_no'=>$posted['no'],'amount'=>$payments['total'],'customer_name'=>$customer['customer_name']];
            audit_log($user,ACTION_MAKE_PAYMENT,['company_id'=>$ctx['company'],'branch_id'=>$branch,'record_id'=>$posted['id'],
              'new_data'=>['event'=>'dispatch_evening_collection','receipt_no'=>$posted['no'],
              'amount'=>$payments['total'],'allocated'=>$allocated,'batch_key'=>$rowKey]]);
        }
        $pdo->commit();
        return ['receipts'=>$result,'count'=>count($result),'total'=>$sum];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
$method=request_method();
$action='customer-payment-list.php';
$need=($method==='POST')?ACTION_MAKE_PAYMENT:(($method==='PUT')?ACTION_UPDATE:(($method==='DELETE')?ACTION_DELETE:ACTION_VIEW));
$access=require_permission($action,$need);
$ctx=cp_ctx($access['user']);$branch=$ctx['branch'];$pdo=db();
try {
    if($method==='GET'){
        // Authenticated prefill used by Customer List and Sales List payment icons.
        // References are independently decrypted and checked against the active branch.
        if(isset($_GET['prefill'])){
            $customerId=cp_ref('customer',$_GET['customer_ref']??'');
            $customer=cp_customer($pdo,$branch,$customerId);
            $invoiceNo=null;$due=null;
            if(trim((string)($_GET['invoice_ref']??''))!==''){
                $invoiceId=cp_ref('sales_invoice',$_GET['invoice_ref']);
                $invoice=cp_row($pdo,'SELECT document_no FROM sales_invoices WHERE id=? AND branch_id=? AND customer_id=? AND status=2 AND document_type IN (4,5)',[$invoiceId,$branch,$customerId]);
                if(!$invoice)cp_fail('This invoice is not a posted invoice belonging to the selected Customer.',['invoice_ref'=>'Invalid invoice.'],422);
                $invoiceNo=$invoice['document_no'];
                $due=cp_invoice_due($pdo,$branch,$customerId,$invoiceId);
            }
            json_success('Customer payment shortcut verified.',[
                'customer_code'=>$customer['customer_code'],
                'invoice_no'=>$invoiceNo,
                'invoice_outstanding'=>$due
            ]);
        }
        if(isset($_GET['options'])){
            json_success('Customer payment options loaded.',['options'=>cp_options($pdo,$branch),'allowed_actions'=>$access['actions']]);
        }
        if(isset($_GET['dispatch_balances'])){
            // All Lines is an empty <select> value on the Dispatch page.
            // A missing/blank line means no filter; reject other malformed IDs.
            $rawLine=trim((string)($_GET['line_id']??''));
            $line=($rawLine==='')?0:filter_var($rawLine,FILTER_VALIDATE_INT);
            if($line===false||$line<0)cp_fail('Invalid distribution line.');
            json_success('Customer outstanding balances loaded.',[
                'balances'=>cp_dispatch_balances($pdo,$branch,(int)$line)
            ]);
        }
        if(isset($_GET['outstanding'])){
            $id=cp_ref('customer',$_GET['customer_ref']??'');$c=cp_customer($pdo,$branch,$id);
            $exclude=isset($_GET['exclude_ref']) && trim((string)$_GET['exclude_ref'])!==''?cp_ref('customer_transaction',$_GET['exclude_ref']):0;
            if($exclude){$ex=cp_row($pdo,'SELECT id FROM customer_transactions WHERE id=? AND branch_id=? AND customer_id=? AND transaction_type=1 AND status=1',[$exclude,$branch,$id]);if(!$ex)cp_fail('Invalid receipt for edit preview.');}
            json_success('Customer balances loaded.',cp_balances($pdo,$branch,$c,$exclude));
        }
        if(isset($_GET['ref'])){
            json_success('Customer receipt loaded.',['receipt'=>cp_record($pdo,$branch,cp_ref('customer_transaction',$_GET['ref'])),'allowed_actions'=>$access['actions']]);
        }
        if(isset($_GET['datatable'])){
            $draw=max(0,(int)($_GET['draw']??0));$start=max(0,(int)($_GET['start']??0));
            $requestedLength=(int)($_GET['length']??10);
            $canExport=(bool)array_intersect([5,6,7,8,9],array_map('intval',$access['actions']??[]));
            $length=$requestedLength===-1&&$canExport?100000:max(1,min(100,$requestedLength));
            $where='';$args=[];
            if(isset($_GET['customer_ref']) && $_GET['customer_ref']!==''){$cid=cp_ref('customer',$_GET['customer_ref']);$where.=' AND ct.customer_id=?';$args[]=$cid;}
            if(isset($_GET['line_id']) && (int)$_GET['line_id']>0){$where.=' AND c.line_id=?';$args[]=(int)$_GET['line_id'];}
            if(($_GET['status']??'')!==''){$status=(int)$_GET['status'];if(!in_array($status,[1,2],true))cp_fail('Invalid status.');$where.=' AND ct.status=?';$args[]=$status;}
            if(($_GET['from']??'')!==''){$where.=' AND ct.transaction_date>=?';$args[]=cp_date($_GET['from'],'from_date');}
            if(($_GET['to']??'')!==''){$where.=' AND ct.transaction_date<=?';$args[]=cp_date($_GET['to'],'to_date');}
            $search=trim((string)($_GET['search']['value']??''));
            if($search!==''){$where.=' AND (ct.transaction_no LIKE ? OR c.customer_name LIKE ? OR c.mobile LIKE ?)';for($i=0;$i<3;$i++)$args[]='%'.$search.'%';}
            $all=cp_row($pdo,'SELECT COUNT(*) n FROM customer_transactions WHERE branch_id=? AND transaction_type=1',[$branch]);
            $filtered=cp_row($pdo,"SELECT COUNT(*) n FROM customer_transactions ct JOIN customers c ON c.id=ct.customer_id WHERE ct.branch_id=? AND ct.transaction_type=1 $where",array_merge([$branch],$args));
            $sql="SELECT ct.id,ct.transaction_no,ct.transaction_date,ct.payment_for,ct.amount,ct.status,c.customer_name,c.mobile,bl.line_name,u.name AS employee,
              (SELECT COALESCE(SUM(a.amount),0) FROM customer_transaction_allocations a WHERE a.branch_id=ct.branch_id AND a.source_type=1 AND a.source_id=ct.id AND a.status=1) allocated,
              (SELECT COALESCE(SUM(a.amount),0) FROM customer_transaction_allocations a WHERE a.branch_id=ct.branch_id AND a.source_type=5 AND a.source_id=ct.id AND a.status=1) settlement_discount
              FROM customer_transactions ct JOIN customers c ON c.id=ct.customer_id LEFT JOIN business_lines bl ON bl.id=c.line_id LEFT JOIN users u ON u.id=ct.created_by
              WHERE ct.branch_id=? AND ct.transaction_type=1 $where ORDER BY ct.transaction_date DESC,ct.id DESC LIMIT $length OFFSET $start";
            $rows=cp_rows($pdo,$sql,array_merge([$branch],$args));
            foreach($rows as &$r){$r['ref']=encryptReference('customer_transaction',(int)$r['id']);$r['advance']=(int)$r['status']===1?cp_money(max(0,(float)$r['amount']-(float)$r['allocated'])):0.;unset($r['id']);}unset($r);
            json_success('Customer receipts loaded.',['datatable'=>['draw'=>$draw,'recordsTotal'=>(int)$all['n'],'recordsFiltered'=>(int)$filtered['n'],'data'=>$rows],
                'summary'=>cp_summary($pdo,$branch,$where,$args),'options'=>cp_options($pdo,$branch),'allowed_actions'=>$access['actions']]);
        }
        cp_fail('Missing Customer Payment action.',[],400);
    }
    if(!in_array($method,['POST','PUT','DELETE'],true))json_error('Method not allowed.',405);
    $body=request_data();
    if($method==='POST' && ($body['action']??'')==='dispatch_bulk_collection') {
        require_permission('sales-dispatch.php', ACTION_MAKE_PAYMENT);
        json_success('Bulk evening collection posted.',cp_dispatch_bulk($pdo,$ctx,$body),201);
    }
    if($method==='DELETE'){
        $id=cp_ref('customer_transaction',$body['ref']??'');
        $pdo->beginTransaction();
        // Branch lock serializes accounting modifications with other Customer Payment requests.
        cp_row($pdo,'SELECT id FROM branches WHERE id=? FOR UPDATE',[$branch]);
        $old=cp_cancel($pdo,$branch,$ctx['user'],$id);
        audit_log($ctx['user'],ACTION_DELETE,['company_id'=>$ctx['company'],'branch_id'=>$branch,'record_id'=>$id,'old_data'=>['payment_no'=>$old['transaction_no'],'amount'=>$old['amount']],'new_data'=>['status'=>'cancelled']]);
        $pdo->commit();json_success('Customer Receipt cancelled; allocations and account ledger reversed.');
    }
    $customer=cp_ref('customer',$body['customer_ref']??'');$date=cp_date($body['payment_date']??'','payment_date');
    $for=(int)($body['payment_for']??0);
    if(!in_array($for,[1,2,3,4],true))cp_fail('Select Opening Balance, Overall, Particular Invoice or Advance.',['payment_for'=>'Required.']);
    $invoice=$for===3?cp_ref('sales_invoice',$body['invoice_ref']??''):null;
    $payments=cp_payments($pdo,$branch,is_array($body['payments']??null)?$body['payments']:[]);
    $editId=$method==='PUT'?cp_ref('customer_transaction',$body['ref']??''):0;
    $pdo->beginTransaction();
    cp_row($pdo,'SELECT id FROM branches WHERE id=? FOR UPDATE',[$branch]);
    $c=cp_customer($pdo,$branch,$customer,true);
    if($editId){
        $prior=cp_row($pdo,'SELECT customer_id,transaction_no,amount,status FROM customer_transactions WHERE branch_id=? AND id=? AND transaction_type=1 FOR UPDATE',[$branch,$editId]);
        if(!$prior || (int)$prior['status']!==1)cp_fail('Original receipt is cancelled or missing.',[],409);
        // Money already received from one customer cannot silently be reassigned to another.
        // Such a correction requires an explicit customer-transfer/reconciliation workflow.
        if ((int)$prior['customer_id'] !== $customer)
            cp_fail('Changing the customer on a posted receipt is not allowed. Use a controlled reconciliation to transfer funds.', ['customer_ref'=>'Original customer must remain unchanged.'],409);
        cp_cancel($pdo,$branch,$ctx['user'],$editId);
    }
    $discountType=(int)($body['settlement_discount_type']??0);
    $selectedDue=cp_selected_due($pdo,$branch,$c,$for,$invoice);
    $discount=cp_discount($discountType,$body['settlement_discount_value']??'', $selectedDue,$payments['total'],$for);
    $posted=cp_post($pdo,$branch,$ctx['user'],$customer,$date,$for,$payments,$invoice,$editId);
    $allocation=cp_allocate($pdo,$branch,$c,$posted['id'],$payments['total'],$for,$invoice,$discount['amount']);
    audit_log($ctx['user'],$editId?ACTION_UPDATE:ACTION_MAKE_PAYMENT,['company_id'=>$ctx['company'],'branch_id'=>$branch,'record_id'=>$posted['id'],
        'old_data'=>$editId?['replaced_id'=>$editId]:null,'new_data'=>['payment_no'=>$posted['no'],'amount'=>$payments['total'],'payment_for'=>$for,'settlement_discount_type'=>$discount['type'],'settlement_discount_value'=>$discount['value'],'settlement_discount_amount'=>$discount['amount'],'allocations'=>$allocation]]);
    $pdo->commit();
    json_success($editId?'Customer Receipt corrected and reposted.':'Customer Receipt posted.',['ref'=>encryptReference('customer_transaction',$posted['id']),'receipt_no'=>$posted['no'],'advance'=>$allocation['advance'],'settlement_discount'=>$discount['amount']]);
} catch(CustomerPaymentError $e){
    if($pdo->inTransaction())$pdo->rollBack();json_error($e->getMessage(),$e->http,$e->fields);
} catch(Throwable $e){
    if($pdo->inTransaction())$pdo->rollBack();error_log('Customer Payment API: '.$e->getMessage());json_error('Customer Payment operation failed. Check server logs.',500);
}
    