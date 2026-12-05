<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';
/** Live accrual trading P&L, before income taxes.
 * All sources are posted documents. Invoice/expense GST is excluded.
 * COGS uses locked sale-time costs from existing audit_logs, per normalized
 * smallest unit; it is never repriced from subsequent purchase edits.
 * Stock issues are filtered by their parent posted invoice, so cancelled
 * documents and old stock reversal journals do not inflate P&L.
 * Unpriced issues withhold profit, not estimate it.
 */
function pl_all(PDO $pdo,string $sql,array $args=[]):array {
    $st=$pdo->prepare($sql);$st->execute($args);return $st->fetchAll(PDO::FETCH_ASSOC);
}
function pl_one(PDO $pdo,string $sql,array $args=[]):array {
    return pl_all($pdo,$sql,$args)[0]??[];
}
function pl_date($v,string $field):?string {
    $v=trim((string)$v);if ($v==='')return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
    if (!$d||$d->format('Y-m-d')!==$v) json_error("Invalid $field.",422,[$field=>'Enter valid date.']);
    return $v;
}
function pl_money(float $n):float {return round($n,2);}
function pl_period(?string $from,?string $to,string $col,array &$args):string {
    $sql='';if($from!==null){$sql.=" AND $col >= ?";$args[]=$from;}
    if($to!==null){$sql.=" AND $col <= ?";$args[]=$to;}return $sql;
}
/** Posting-time cost keyed to stock_transactions.id. Stored transactionally by Sales.
 * Never substitute the current edited Purchase cost for a historical sale.
 */
function pl_issue_cost_snapshots(PDO $db,int $branch):array {
    $cost=[];
    $rows=pl_all($db,"SELECT new_data FROM audit_logs
        WHERE branch_id=? AND new_data LIKE '%sales_stock_cost_snapshot%' ORDER BY id",[$branch]);
    foreach($rows as $row){
        $event=json_decode((string)$row['new_data'],true);
        if(!is_array($event) || ($event['event']??'')!=='sales_stock_cost_snapshot')continue;
        $movement=(int)($event['stock_transaction_id']??0);
        if($movement<=0)continue;
        $value=$event['cost_per_base_unit']??null;
        $cost[$movement]=is_numeric($value) && (float)$value>=0 ? (float)$value : null;
    }
    return $cost;
}
function pl_cost_rows(PDO $db,int $branch,?string $from,?string $to,bool $returned):array {
    $args=[$branch];
    if(!$returned){
        $where=pl_period($from,$to,'si.document_date',$args);
        return pl_all($db,"SELECT st.id movement_id,sii.id sale_item_id,st.batch_id,st.product_id,st.reference_id,si.id doc_id,sii.product_name,
           si.document_no reference,si.document_date posting_date,
           st.qty_out qty
           FROM stock_transactions st
           JOIN sales_invoice_items sii ON sii.id=st.reference_id
           JOIN sales_invoices si ON si.id=sii.sales_invoice_id AND si.branch_id=st.branch_id
           WHERE st.branch_id=? AND st.transaction_type=2
            AND st.reference_type='sales_invoice_item'
            AND si.status=2 AND si.document_type IN (3,4,5)
            AND NOT EXISTS (SELECT 1 FROM stock_transactions fix
              WHERE fix.branch_id=st.branch_id AND fix.reference_type='sales_issue_reversal'
                AND fix.transaction_type=5 AND fix.reference_id=st.id) $where
           ORDER BY si.document_date,si.id,st.reference_id,st.batch_id,st.id",$args);
    }
    $where=pl_period($from,$to,'sr.return_date',$args);
    // Use return-item quantity, not journal balances: edit reversals and expired
    // returns can have different movement records. Restock only reverses COGS.
    return pl_all($db,"SELECT NULL movement_id,sii.id sale_item_id,sri.batch_id,sii.product_id,sri.id reference_id,sr.id doc_id,sii.product_name,
       sr.return_no reference,sr.return_date posting_date,
       (sri.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+sri.secondary_qty) qty
       FROM sales_return_items sri
       JOIN sales_returns sr ON sr.id=sri.sales_return_id
       JOIN sales_invoice_items sii ON sii.id=sri.sales_invoice_item_id
       JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
       WHERE sr.branch_id=? AND sr.status=1 AND si.status=2
         AND sri.restock=1 $where
       ORDER BY sr.return_date,sri.id",$args);
}
if(request_method()!=='GET')json_error('Method not allowed.',405);
$access=require_permission('profit-loss.php',ACTION_VIEW);
$u=$access['user'];$branch=(int)($u['branch_id']??0);
if((int)($u['role_type']??0)===2||$branch<1)json_error('Active tenant branch required.',403);
$db=db();
if(!pl_one($db,'SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1',[$branch]))json_error('Branch unavailable.',403);
$from=pl_date($_GET['date_from']??'','date_from');$to=pl_date($_GET['date_to']??'','date_to');
if($from&&$to&&$from>$to)json_error('From date cannot exceed to date.',422);
$period=['date_from'=>$from,'date_to'=>$to];
// Revenue includes non-GST invoices as taxable_amount (net sales) too.
$args=[$branch];$w=pl_period($from,$to,'si.document_date',$args);
$sales=pl_one($db,"SELECT COUNT(DISTINCT si.id) invoices,
  COALESCE(SUM(sii.taxable_amount),0) sales_before_gst,
  COALESCE(SUM(sii.cgst_amount+sii.sgst_amount+sii.igst_amount),0) output_gst
  FROM sales_invoice_items sii JOIN sales_invoices si ON si.id=sii.sales_invoice_id
  WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (3,4,5) $w",$args);
// Invoice-level rounding only once per invoice.
$args=[$branch];$w=pl_period($from,$to,'si.document_date',$args);
$rounding=pl_one($db,"SELECT COALESCE(SUM(si.round_off),0) round_off,
  COALESCE(SUM(si.grand_total),0) gross_including_gst,COUNT(*) count_docs
  FROM sales_invoices si WHERE si.branch_id=? AND si.status=2 AND si.document_type IN(3,4,5) $w",$args);
$args=[$branch];$w=pl_period($from,$to,'sr.return_date',$args);
$returns=pl_one($db,"SELECT COUNT(DISTINCT sr.id) return_count,
  COALESCE(SUM(sri.taxable_amount),0) returns_before_gst,
  COALESCE(SUM(sri.cgst_amount+sri.sgst_amount+sri.igst_amount),0) reversed_gst,
  COALESCE(SUM(sri.return_amount),0) returns_including_gst
  FROM sales_returns sr
  JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
  JOIN sales_return_items sri ON sri.sales_return_id=sr.id
  WHERE sr.branch_id=? AND sr.status=1 AND si.status=2 $w",$args);

// Historical COGS: use the immutable cost recorded alongside the original
// stock transaction. A corrected/reversed sale issue is excluded in SQL.
$snapshots=pl_issue_cost_snapshots($db,$branch);
$issues=pl_cost_rows($db,$branch,$from,$to,false);
$restocks=pl_cost_rows($db,$branch,$from,$to,true);
// Returns may be posted in a different reporting period from the original sale.
// Resolve costs using ALL active sale issues, not only issues in this period.
$allActiveIssues=pl_cost_rows($db,$branch,null,null,false);
$issueLots=[];$issueItems=[];
foreach($allActiveIssues as $issue){
    $qty=(float)$issue['qty'];if($qty<=0)continue;
    $saleItem=(int)$issue['sale_item_id'];
    $batch=$issue['batch_id']===null?'NONE':(string)(int)$issue['batch_id'];
    $lotKey=$saleItem.'|'.$batch;
    $rate=$snapshots[(int)$issue['movement_id']]??null;
    foreach([$lotKey] as $key){
        if(!isset($issueLots[$key]))$issueLots[$key]=['cost'=>0.,'qty'=>0.,'complete'=>true];
        $issueLots[$key]['qty']+=$qty;
        if($rate===null)$issueLots[$key]['complete']=false;
        else $issueLots[$key]['cost']+=$qty*$rate;
    }
    if(!isset($issueItems[$saleItem]))$issueItems[$saleItem]=[];
    $issueItems[$saleItem][$lotKey]=true;
}
$issueCost=0.;$restockCost=0.;$missing=[];$costDetail=[];
foreach([['rows'=>$issues,'sign'=>1],['rows'=>$restocks,'sign'=>-1]] as $segment) {
    foreach($segment['rows'] as $r){
        $qty=(float)$r['qty'];if($qty<=0)continue;
        $bid=$r['batch_id']===null?0:(int)$r['batch_id'];
        if($segment['sign']===1){
            $rate=$snapshots[(int)$r['movement_id']]??null;
        }else{
            $saleItem=(int)$r['sale_item_id'];
            $lotKey=$saleItem.'|'.($bid===0?'NONE':(string)$bid);
            // Legacy returns with no batch may be costed only if the original
            // item was issued entirely from a single uniquely identifiable lot.
            if($bid===0 && !isset($issueLots[$lotKey]) && count($issueItems[$saleItem]??[])===1)
                $lotKey=(string)array_key_first($issueItems[$saleItem]);
            $lot=$issueLots[$lotKey]??null;
            $rate=$lot && $lot['complete'] && $lot['qty']>0 ? $lot['cost']/$lot['qty'] : null;
        }
        if($rate===null){
            $missing[]=['document'=>$r['reference'],'product'=>$r['product_name'],'batch_id'=>$bid?:null,
                'quantity'=>round($qty,3),'direction'=>$segment['sign']===1?'Sale':'Restocked return'];
            continue;
        }
        $cost=$qty*$rate;
        if($segment['sign']===1)$issueCost+=$cost;else $restockCost+=$cost;
        $costDetail[]=['date'=>$r['posting_date'],'document'=>$r['reference'],'product'=>$r['product_name'],
          'kind'=>$segment['sign']===1?'Sale cost':'Saleable return','quantity'=>round($qty,3),
          'unit_cost'=>round($rate,6),'cost'=>pl_money($cost),'signed_cost'=>pl_money($segment['sign']*$cost),
          'view_url'=>($segment['sign']===1?'sales-view.php':'sales-return-view.php').'?ref='.rawurlencode(encryptReference($segment['sign']===1?'sales_invoice':'sales_return',(int)$r['doc_id']))];
    }
}
// An invoice item with no stock issue cannot be costed merely because
// its movement is absent. Detect this instead of reporting free profit.
$args=[$branch];$w=pl_period($from,$to,'si.document_date',$args);
$unissued=pl_all($db,"SELECT si.document_no document,sii.product_name product,
   (sii.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+sii.secondary_qty) qty
   FROM sales_invoice_items sii JOIN sales_invoices si ON si.id=sii.sales_invoice_id
   WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (3,4,5)
    AND (sii.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+sii.secondary_qty)>0
    AND ABS((sii.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+sii.secondary_qty)
      - COALESCE((SELECT SUM(st.qty_out) FROM stock_transactions st WHERE st.branch_id=si.branch_id
      AND st.reference_type='sales_invoice_item' AND st.transaction_type=2
      AND st.reference_id=sii.id AND st.product_id=sii.product_id
      AND NOT EXISTS (SELECT 1 FROM stock_transactions fix
        WHERE fix.branch_id=st.branch_id AND fix.reference_type='sales_issue_reversal'
          AND fix.transaction_type=5 AND fix.reference_id=st.id)),0))>0.0005 $w",$args);
foreach($unissued as $x)$missing[]=['document'=>$x['document'],'product'=>$x['product'],
 'batch_id'=>null,'quantity'=>round((float)$x['qty'],3),'direction'=>'Sale quantity / stock issue mismatch'];

// Post-sale settlement discount: receivable written off, never cash or GST.
$args=[$branch];$w=pl_period($from,$to,'ct.transaction_date',$args);
$settle=pl_one($db,"SELECT COALESCE(SUM(a.amount),0) discount
 FROM customer_transaction_allocations a JOIN customer_transactions ct
   ON ct.id=a.source_id AND ct.branch_id=a.branch_id AND ct.customer_id=a.customer_id
 WHERE a.branch_id=? AND a.source_type=5 AND a.status=1
   AND ct.transaction_type=1 AND ct.status=1 $w",$args);
$settlementDiscount=pl_money((float)($settle['discount']??0));
$issueCost=pl_money($issueCost);$restockCost=pl_money($restockCost);
// Operating expenses only. A supplier payment or purchase adds/settles an asset
// or liability, it is not an operating expense. No GST is deducted from profit.
$args=[$branch];$w=pl_period($from,$to,'e.expense_date',$args);
$expenseRows=pl_all($db,"SELECT ec.category_name,COUNT(*) entries,
 COALESCE(SUM(e.taxable_amount),0) net_amount,
 COALESCE(SUM(e.cgst_amount+e.sgst_amount+e.igst_amount),0) input_gst,
 COALESCE(SUM(e.total_amount),0) including_gst
 FROM expenses e JOIN expense_categories ec ON ec.id=e.expense_category_id
 WHERE e.branch_id=? AND e.posting_status=1 AND e.status=1 $w
 GROUP BY ec.id,ec.category_name ORDER BY net_amount DESC,ec.category_name",$args);
$expenseTotal=0.;$expenseTax=0.;foreach($expenseRows as &$r){$r['entries']=(int)$r['entries'];
 $r['net_amount']=pl_money((float)$r['net_amount']);$r['input_gst']=pl_money((float)$r['input_gst']);
 $r['including_gst']=pl_money((float)$r['including_gst']);$expenseTotal+=$r['net_amount'];$expenseTax+=$r['input_gst'];}unset($r);
$expenseTotal=pl_money($expenseTotal);
$args=[$branch];$w=pl_period($from,$to,'p.purchase_date',$args);
$purchases=pl_one($db,"SELECT COUNT(*) document_count,COALESCE(SUM(p.grand_total),0) value FROM purchases p WHERE p.branch_id=? AND p.status=1 $w",$args);
$args=[$branch];$w=pl_period($from,$to,'pr.return_date',$args);
$purchaseReturns=pl_one($db,"SELECT COUNT(*) document_count,COALESCE(SUM(pr.grand_total),0) value FROM purchase_returns pr WHERE pr.branch_id=? AND pr.status=1 $w",$args);


// Clickable document-level drilldown, no invoice-level duplicate values.
$args=[$branch];$w=pl_period($from,$to,'si.document_date',$args);
$documentRows=pl_all($db,"SELECT si.id,si.document_date date,si.document_no document,
  si.customer_name name,si.grand_total gross,
  COALESCE(SUM(sii.taxable_amount),0)+si.round_off net,
  COALESCE(SUM(sii.cgst_amount+sii.sgst_amount+sii.igst_amount),0) gst
  FROM sales_invoices si LEFT JOIN sales_invoice_items sii ON sii.sales_invoice_id=si.id
  WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (3,4,5) $w
  GROUP BY si.id,si.document_date,si.document_no,si.customer_name,si.grand_total,si.round_off",$args);
foreach($documentRows as &$r) { $r['kind']='Sale'; $r['value']=pl_money((float)$r['net']);
 $r['view_url']='sales-view.php?ref='.rawurlencode(encryptReference('sales_invoice',(int)$r['id']));
 unset($r['id'],$r['gross'],$r['net'],$r['gst']); }unset($r);
$args=[$branch];$w=pl_period($from,$to,'sr.return_date',$args);
$returnDocs=pl_all($db,"SELECT sr.id,sr.return_date date,sr.return_no document,
  si.customer_name name,COALESCE(SUM(sri.taxable_amount),0) net
  FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id
  JOIN sales_return_items sri ON sri.sales_return_id=sr.id
  WHERE sr.branch_id=? AND si.status=2 AND sr.status=1 $w
  GROUP BY sr.id,sr.return_date,sr.return_no,si.customer_name",$args);
foreach($returnDocs as $r){$documentRows[]=['date'=>$r['date'],'document'=>$r['document'],'name'=>$r['name'],
  'kind'=>'Return','value'=>pl_money(-(float)$r['net']),
  'view_url'=>'sales-return-view.php?ref='.rawurlencode(encryptReference('sales_return',(int)$r['id']))];}
usort($documentRows,static fn($a,$b)=>[$b['date'],$b['document']]<=>[$a['date'],$a['document']]);

$revenue=pl_money((float)($sales['sales_before_gst']??0)+(float)($rounding['round_off']??0));
$returnValue=pl_money((float)($returns['returns_before_gst']??0));
$netRevenue=pl_money($revenue-$returnValue-$settlementDiscount);
$netCost=pl_money($issueCost-$restockCost);
$grossProfit=pl_money($netRevenue-$netCost);
$netProfit=pl_money($grossProfit-$expenseTotal);
$verified=count($missing)===0;
$warnings=[];
if(!$verified)$warnings[]='Historical unit cost is missing for '.count($missing).' stock movement(s). COGS, profit and margins are withheld until verified. Known costs remain in the breakdown.';
$args=[$branch];$w=pl_period($from,$to,'sr.return_date',$args);
$taxProblem=pl_one($db,"SELECT COUNT(*) invalid_tax FROM sales_return_items ri
 JOIN sales_returns sr ON sr.id=ri.sales_return_id
 JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
 JOIN sales_invoice_items it ON it.id=ri.sales_invoice_item_id
 WHERE sr.branch_id=? AND sr.status=1 AND si.status=2 AND si.tax_mode=1
 AND it.gst_rate>0 AND (it.cgst_amount+it.sgst_amount+it.igst_amount)>0
 AND ri.taxable_amount>0.5 AND (ri.cgst_amount+ri.sgst_amount+ri.igst_amount)<0.005 $w",$args);
if((int)($taxProblem['invalid_tax']??0)>0)
 $warnings[]='Some posted Sales Return lines are missing GST reversal amounts although the original invoice carried GST. Verify Sales Return posting and reporting.';
if(abs((float)($rounding['gross_including_gst']??0)-($revenue+(float)($sales['output_gst']??0)))>max(1,(int)$rounding['count_docs']*0.05))
    $warnings[]='Sales invoice item sums do not fully reconcile with posted invoice totals. Review historical discounts/rounding before finalising P&L.';
$metrics=['gross_sales'=>pl_money($revenue),'sales_return'=>pl_money($returnValue),'settlement_discount'=>$settlementDiscount,'net_sales'=>$netRevenue,
  'sales_output_gst'=>pl_money((float)($sales['output_gst']??0)),
  'returns_gst'=>pl_money((float)($returns['reversed_gst']??0)),
  'sold_goods_cost'=>$verified?$issueCost:null,'saleable_return_cost'=>$verified?$restockCost:null,'net_cogs'=>$verified?$netCost:null,
  'gross_profit'=>$verified?$grossProfit:null,'operating_expenses'=>$expenseTotal,'expenses_input_gst'=>pl_money($expenseTax),
  'net_profit_before_tax'=>$verified?$netProfit:null,'gross_margin_percent'=>$verified&&$netRevenue>0?round(100*$grossProfit/$netRevenue,2):null,
  'net_margin_percent'=>$verified&&$netRevenue>0?round(100*$netProfit/$netRevenue,2):null,
  'invoices'=>(int)($rounding['count_docs']??0),'sales_return_count'=>(int)($returns['return_count']??0),
  'purchase_value'=>pl_money((float)($purchases['value']??0)),
  'purchase_return_value'=>pl_money((float)($purchaseReturns['value']??0)),
  'purchase_count'=>(int)($purchases['document_count']??0),
  'is_cost_complete'=>$verified,'status'=>$verified?'Cost coverage complete':'Unverified: missing cost'];
json_success('Live Profit & Loss calculated.', ['period'=>$period,'summary'=>$metrics,'expense_categories'=>$expenseRows,
  'documents'=>$documentRows,'cost_breakdown'=>$costDetail,'missing_cost'=>$missing,'warnings'=>$warnings,'allowed_actions'=>$access['actions'],
  'accounting_notes'=>[
     'Accrual trading P&L before income tax; purchase bills are inventory, not a second expense.',
     'Customer settlement discounts are non-cash reductions in net revenue when the receipt is posted; GST on existing invoices is unchanged until applicable credit-note compliance is handled.',
     'Historical sales/returns and posted operating expenses exclude GST. Input GST treatment assumes recoverability and must be reviewed by an accountant.',
     'Only original saleable returns reverse COGS; expired/damaged items not restocked retain their cost in COGS.',
     'Profit excludes unrecorded inventory write-offs, payroll, depreciation, financing costs and any general-ledger journals not present in these source tables.',
     'Missing posting-time unit costs are not estimated from changed purchase prices.'
  ]]);
