<?php
/** Sriram Distributor reporting — read-only, MariaDB 10.4, unchanged schema. */
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function rp_config(): array {
 return [
 'gst-report'=>['title'=>'GST Report','icon'=>'receipt-text','fields'=>['event_date'=>'Date','kind'=>'Document Type','reference'=>'Reference','party'=>'Party','tax_label'=>'Tax Mode','taxable'=>'Taxable Value','cgst'=>'CGST','sgst'=>'SGST','igst'=>'IGST','gross'=>'Value Incl. Tax'],'money'=>['taxable','cgst','sgst','igst','gross'],'note'=>'Signed outward/inward tax movements. Input credit eligibility and statutory return classification require separate verification.'],
 'stock-movement-report'=>['title'=>'Stock Movement Report','icon'=>'boxes','fields'=>['event_date'=>'Movement Date','reference'=>'Reference','product'=>'Product','batch'=>'Batch','movement'=>'Movement','quantity_in'=>'Stock In','quantity_out'=>'Stock Out','balance'=>'Batch Running Balance','actor'=>'User'],'money'=>[],'note'=>'Quantities are normalized base units. Balances follow recorded movement dates and IDs; prior deleted history cannot be reconstructed.'],
 'purchase-report'=>['title'=>'Purchase Report','icon'=>'shopping-basket','fields'=>['event_date'=>'Date','reference'=>'Purchase No.','party'=>'Supplier','invoice_no'=>'Supplier Invoice','taxable'=>'Taxable Amount','tax'=>'GST','gross'=>'Purchase Total','returned'=>'Returns','settled'=>'Settled','balance'=>'Balance'],'money'=>['taxable','tax','gross','returned','settled','balance'],'note'=>'Purchase balances reflect payments, valid settlement discounts and approved credit allocations.'],
 'account-report'=>['title'=>'Account Report','icon'=>'landmark','fields'=>['event_date'=>'Date','account'=>'Account','reference'=>'Source Reference','kind'=>'Transaction','money_in'=>'Money In','money_out'=>'Money Out','balance'=>'Running Balance'],'money'=>['money_in','money_out','balance'],'note'=>'Opening balances come from Account Master; reversals remain visible as separate movements.'],
 'payment-method-report'=>['title'=>'Payment Method Report','icon'=>'wallet-cards','fields'=>['event_date'=>'Date','reference'=>'Reference','party'=>'Party','kind'=>'Flow','method'=>'Payment Method','account'=>'Account','money_in'=>'Money In','money_out'=>'Money Out'],'money'=>['money_in','money_out'],'note'=>'Customer/supplier payment splits and return refunds are money movements. Credit allocations are not another payment.'],
 'product-wise-report'=>['title'=>'Product-wise Report','icon'=>'package','fields'=>['event_date'=>'Date','reference'=>'Document','product'=>'Product','hsn'=>'HSN','kind'=>'Flow','quantity'=>'Base Qty (+/−)','taxable'=>'Net Sales Excl. GST','purchase_value'=>'Purchase Value','purchase_return_value'=>'Purchase Return Value','cost'=>'Verified COGS','profit'=>'Gross Profit'],'money'=>['taxable','purchase_value','purchase_return_value','cost','profit'],'note'=>'Historical COGS is recognized only where the existing sale-time audit snapshots verify all costs. Profit totals are withheld if any relevant sale cost cannot be verified.'],
 'day-wise-report'=>['title'=>'Day-wise Report','icon'=>'calendar-days','fields'=>['event_date'=>'Date','sales'=>'Sales Excl. GST','sales_returns'=>'Sales Returns','purchases'=>'Purchases Incl. GST','purchase_returns'=>'Purchase Returns','collections'=>'Customer Collections','supplier_paid'=>'Supplier Paid','customer_refunds'=>'Customer Refunds','gross_profit'=>'Verified Gross Profit'],'money'=>['sales','sales_returns','purchases','purchase_returns','collections','supplier_paid','customer_refunds','gross_profit'],'note'=>'Each measure uses its own posting/payment date. Gross profit is withheld for dates with unverified sale-time inventory costs; purchases and payments are not P&L expenses.'],
 'activity-log'=>['title'=>'Activity Log','icon'=>'history','fields'=>['event_date'=>'Date','event_time'=>'Time','actor'=>'User','module'=>'Module','action'=>'Action','reference'=>'Record ID','before'=>'Before (redacted)','after'=>'After (redacted)','ip'=>'IP'],'money'=>[],'note'=>'Immutable existing audit history, with sensitive fields redacted and branch-restricted visibility.'],
 'hsn-report'=>['title'=>'HSN-wise Report','icon'=>'file-text','fields'=>['event_date'=>'Date','reference'=>'Document','direction'=>'Direction','hsn'=>'HSN / SAC','gst_rate'=>'GST %','quantity'=>'Base Qty','taxable'=>'Taxable Value (+/−)','cgst'=>'CGST','sgst'=>'SGST','igst'=>'IGST'],'money'=>['taxable','cgst','sgst','igst'],'note'=>'Rates and HSN codes use existing invoice snapshots where recorded. Purchases refer to the current HSN master by ID; this is not a filed GSTR-1 Table 12.'],
 ];
}
function rp_db(PDO $db,string $sql,array $values=[]):array {
 $stmt=$db->prepare($sql);$stmt->execute($values);return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function rp_date(string $s,string $label):?string {
 $s=trim($s);if($s==='')return null;
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
 if(!$d || $d->format('Y-m-d')!==$s) json_error('Invalid '.$label,422);
 return $s;
}
function rp_num($n):float{return round((float)$n,2);}
function rp_sql(string $name):string {
 // Each subquery is branch-scoped; report filters are applied to the outer result.
 switch($name){
 case 'gst-report':return <<<'SQL'
 SELECT si.document_date event_date,'Sales' kind,si.document_no reference,si.customer_name party,
   IF(si.tax_mode=1,'GST','Non-GST') tax_label,si.tax_mode tax_flag,
   COALESCE(SUM(it.taxable_amount),0) taxable,COALESCE(SUM(it.cgst_amount),0) cgst,
   COALESCE(SUM(it.sgst_amount),0) sgst,COALESCE(SUM(it.igst_amount),0) igst,
   si.grand_total gross,CONCAT(si.document_no,' ',si.customer_name) search_key
 FROM sales_invoices si JOIN sales_invoice_items it ON it.sales_invoice_id=si.id
 WHERE si.branch_id=:b1 AND si.status=2 AND si.document_type IN (4,5)
 GROUP BY si.id
 UNION ALL
 SELECT sr.return_date,'Sales Return',sr.return_no,si.customer_name,
   IF(si.tax_mode=1,'GST','Non-GST'),si.tax_mode,
   -SUM(ri.taxable_amount),-SUM(ri.cgst_amount),-SUM(ri.sgst_amount),-SUM(ri.igst_amount),-SUM(ri.return_amount),
   CONCAT(sr.return_no,' ',si.customer_name)
 FROM sales_returns sr JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
 JOIN sales_return_items ri ON ri.sales_return_id=sr.id
 WHERE sr.branch_id=:b2 AND sr.status=1 AND si.status=2 AND si.document_type IN (4,5) GROUP BY sr.id
 UNION ALL
 SELECT p.purchase_date,'Purchase',p.purchase_no,s.supplier_name,
   IF(SUM(pi.cgst_amount+pi.sgst_amount+pi.igst_amount)>0,'GST','Unclassified 0%'),
   IF(SUM(pi.cgst_amount+pi.sgst_amount+pi.igst_amount)>0,1,2),
   SUM(pi.taxable_amount),SUM(pi.cgst_amount),SUM(pi.sgst_amount),SUM(pi.igst_amount),p.grand_total,
   CONCAT(p.purchase_no,' ',s.supplier_name)
 FROM purchases p JOIN suppliers s ON s.id=p.supplier_id
 JOIN purchase_items pi ON pi.purchase_id=p.id
 WHERE p.branch_id=:b3 AND p.status=1 GROUP BY p.id
 UNION ALL
 SELECT pr.return_date,'Purchase Return',pr.return_no,s.supplier_name,
   IF(SUM(pri.cgst_amount+pri.sgst_amount+pri.igst_amount)>0,'GST','Unclassified 0%'),
   IF(SUM(pri.cgst_amount+pri.sgst_amount+pri.igst_amount)>0,1,2),
   -SUM(pri.taxable_amount),-SUM(pri.cgst_amount),-SUM(pri.sgst_amount),-SUM(pri.igst_amount),-pr.grand_total,
   CONCAT(pr.return_no,' ',s.supplier_name)
 FROM purchase_returns pr JOIN purchases p ON p.id=pr.purchase_id AND p.branch_id=pr.branch_id
 JOIN suppliers s ON s.id=p.supplier_id JOIN purchase_return_items pri ON pri.purchase_return_id=pr.id
 WHERE pr.branch_id=:b4 AND pr.status=1 GROUP BY pr.id
 UNION ALL
 SELECT e.expense_date,'Expense',e.expense_no,COALESCE(e.payee_name,''),
   IF(e.tax_mode=1,'GST','Non-GST'),e.tax_mode,e.taxable_amount,e.cgst_amount,e.sgst_amount,e.igst_amount,e.total_amount,
   CONCAT(e.expense_no,' ',COALESCE(e.payee_name,''))
 FROM expenses e WHERE e.branch_id=:b5 AND e.status=1 AND e.posting_status=1
 SQL;
 case 'stock-movement-report':return <<<'SQL'
 SELECT j.transaction_date event_date,j.reference_type movement,
   CONCAT(j.reference_type,' #',j.reference_id) reference,
   p.product_name product,p.id product_id,COALESCE(pb.batch_no,'Unbatched') batch,
   j.qty_in quantity_in,j.qty_out quantity_out,
   j.movement_total balance,
   COALESCE(u.name,'System') actor,CONCAT(p.product_name,' ',j.reference_type,' ',COALESCE(pb.batch_no,'')) search_key
 FROM (
  SELECT st.*,SUM(st.qty_in-st.qty_out) OVER(PARTITION BY st.branch_id,st.product_id,COALESCE(st.batch_id,0) ORDER BY st.transaction_date,st.id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) movement_total
  FROM stock_transactions st WHERE st.branch_id=:b1
 ) j JOIN products p ON p.id=j.product_id AND p.branch_id=j.branch_id
 LEFT JOIN product_batches pb ON pb.id=j.batch_id AND pb.branch_id=j.branch_id
 LEFT JOIN users u ON u.id=j.created_by
 SQL;
 case 'purchase-report':return <<<'SQL'
 SELECT p.purchase_date event_date,p.purchase_no reference,s.supplier_name party,
   p.supplier_invoice_no invoice_no,COALESCE(t.taxable,0) taxable,p.gst_total tax,p.grand_total gross,
   COALESCE(rt.amount,0) returned,
   COALESCE(pa.settled,0)+COALESCE(ca.settled,0) settled,
   p.grand_total-COALESCE(rt.amount,0)-COALESCE(pa.settled,0)-COALESCE(ca.settled,0) balance,
   CONCAT(p.purchase_no,' ',s.supplier_name,' ',COALESCE(p.supplier_invoice_no,'')) search_key
 FROM purchases p JOIN suppliers s ON s.id=p.supplier_id
 LEFT JOIN(SELECT purchase_id,SUM(taxable_amount) taxable FROM purchase_items GROUP BY purchase_id)t ON t.purchase_id=p.id
 LEFT JOIN(SELECT purchase_id,SUM(grand_total) amount FROM purchase_returns WHERE status=1 GROUP BY purchase_id)rt ON rt.purchase_id=p.id
 LEFT JOIN(SELECT spa.purchase_id,SUM(spa.amount+spa.settlement_discount_amount) settled FROM supplier_payment_allocations spa
 JOIN supplier_payments sp ON sp.id=spa.supplier_payment_id AND sp.status=1
 WHERE spa.allocation_type=2 GROUP BY spa.purchase_id)pa ON pa.purchase_id=p.id
 LEFT JOIN(SELECT purchase_id,SUM(amount) settled FROM supplier_credit_allocations WHERE allocation_type=2 GROUP BY purchase_id)ca ON ca.purchase_id=p.id
 WHERE p.branch_id=:b1 AND p.status=1
 SQL;
 case 'account-report':return <<<'SQL'
 SELECT x.transaction_date event_date,x.account_name account,x.reference_type kind,
   CONCAT(x.reference_type,' #',x.reference_id) reference,
   IF(x.transaction_type=1,x.amount,0) money_in,IF(x.transaction_type=2,x.amount,0) money_out,
   x.opening_balance+x.movement_total balance,x.account_id,
   CONCAT(x.account_name,' ',x.reference_type,' ',x.reference_id) search_key
 FROM(SELECT t.*,a.account_name,CASE WHEN a.opening_balance_date IS NULL OR a.opening_balance_date<=t.transaction_date THEN a.opening_balance ELSE 0 END opening_balance,
  SUM(IF(t.transaction_type=1,t.amount,-t.amount)) OVER(PARTITION BY t.account_id ORDER BY t.transaction_date,t.id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) movement_total
  FROM account_transactions t JOIN accounts a ON a.id=t.account_id AND a.branch_id=t.branch_id
  WHERE t.branch_id=:b1) x
 SQL;
 case 'payment-method-report':return <<<'SQL'
 SELECT ct.transaction_date event_date,ct.transaction_no reference,c.customer_name party,
   IF(ct.transaction_type=1,'Customer Receipt','Customer Refund') kind,
   CASE cd.payment_mode WHEN 1 THEN 'Cash' WHEN 2 THEN 'UPI' WHEN 3 THEN 'Bank' WHEN 4 THEN 'Cheque' ELSE 'Other' END method,
   a.account_name account,IF(ct.transaction_type=1,cd.amount,0) money_in,
   IF(ct.transaction_type=2,cd.amount,0) money_out,
   CONCAT(ct.transaction_no,' ',c.customer_name,' ',a.account_name) search_key
 FROM customer_transaction_details cd JOIN customer_transactions ct ON ct.id=cd.transaction_id AND ct.status=1 AND ct.transaction_type IN (1,2)
 JOIN customers c ON c.id=ct.customer_id AND c.branch_id=ct.branch_id
 JOIN accounts a ON a.id=cd.account_id AND a.branch_id=ct.branch_id
 WHERE ct.branch_id=:b1
 UNION ALL
 SELECT sp.payment_date,sp.payment_no,s.supplier_name,'Supplier Payment',
   CASE d.payment_mode WHEN 1 THEN 'Cash' WHEN 2 THEN 'UPI' WHEN 3 THEN 'Bank' WHEN 4 THEN 'Cheque' ELSE 'Other' END,
   a.account_name,0,d.amount,CONCAT(sp.payment_no,' ',s.supplier_name,' ',a.account_name)
 FROM supplier_payment_splits d JOIN supplier_payments sp ON sp.id=d.supplier_payment_id AND sp.status=1
 JOIN suppliers s ON s.id=sp.supplier_id AND s.branch_id=sp.branch_id
 JOIN accounts a ON a.id=d.account_id AND a.branch_id=sp.branch_id
 WHERE sp.branch_id=:b2
 UNION ALL
 SELECT pr.return_date,pr.return_no,s.supplier_name,'Purchase Return Refund',
   CASE rr.refund_mode WHEN 1 THEN 'Cash' WHEN 2 THEN 'UPI' WHEN 3 THEN 'Bank' WHEN 4 THEN 'Cheque' ELSE 'Other' END,
   a.account_name,rr.amount,0,CONCAT(pr.return_no,' ',s.supplier_name,' ',a.account_name)
 FROM purchase_return_refunds rr JOIN purchase_returns pr ON pr.id=rr.purchase_return_id AND pr.status=1
 JOIN purchases p ON p.id=pr.purchase_id AND p.branch_id=pr.branch_id
 JOIN suppliers s ON s.id=p.supplier_id JOIN accounts a ON a.id=rr.account_id AND a.branch_id=pr.branch_id
 WHERE pr.branch_id=:b3
 SQL;
 case 'product-wise-report':return <<<'SQL'
 SELECT si.document_date event_date,si.document_no reference,sii.product_name product,sii.product_id,
   COALESCE(sii.hsn_code,'') hsn,'Sales' kind,
   (sii.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+sii.secondary_qty) quantity,
   sii.taxable_amount taxable,0 purchase_value,0 purchase_return_value,NULL cost,NULL profit,
   CONCAT(sii.product_name,' ',si.document_no,' ',COALESCE(sii.hsn_code,'')) search_key,sii.id item_id,1 is_restocked
 FROM sales_invoice_items sii JOIN sales_invoices si ON si.id=sii.sales_invoice_id
 WHERE si.branch_id=:b1 AND si.status=2 AND si.document_type IN (4,5)
 UNION ALL
 SELECT sr.return_date,sr.return_no,sii.product_name,sii.product_id,COALESCE(sii.hsn_code,''),'Sales Return',
   -(ri.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+ri.secondary_qty),
   -ri.taxable_amount,0,0,NULL,NULL,CONCAT(sii.product_name,' ',sr.return_no),sii.id,ri.restock
 FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id AND sr.status=1
 JOIN sales_invoice_items sii ON sii.id=ri.sales_invoice_item_id
 JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
 WHERE sr.branch_id=:b2 AND si.status=2 AND si.document_type IN (4,5)
 UNION ALL
 SELECT p.purchase_date,p.purchase_no,pr.product_name,pr.id,COALESCE(h.hsn_code,''),'Purchase',
   ((pi.primary_qty+pi.free_primary_qty)*COALESCE(NULLIF(pi.secondary_conversion,0),1)+pi.secondary_qty+pi.free_secondary_qty),
   0,pi.taxable_amount,0,NULL,NULL,CONCAT(pr.product_name,' ',p.purchase_no),NULL,1
 FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id AND p.status=1
 JOIN products pr ON pr.id=pi.product_id AND pr.branch_id=p.branch_id
 LEFT JOIN hsn_master h ON h.id=pi.hsn_id AND h.branch_id=p.branch_id WHERE p.branch_id=:b3
 UNION ALL
 SELECT rt.return_date,rt.return_no,pr.product_name,pr.id,COALESCE(h.hsn_code,''),'Purchase Return',
   -(ri.primary_qty*COALESCE(NULLIF(pi.secondary_conversion,0),1)+ri.secondary_qty+ri.free_primary_qty*COALESCE(NULLIF(pi.secondary_conversion,0),1)+ri.free_secondary_qty),
   0,0, -ri.taxable_amount,NULL,NULL,CONCAT(pr.product_name,' ',rt.return_no),NULL,1
 FROM purchase_return_items ri JOIN purchase_returns rt ON rt.id=ri.purchase_return_id AND rt.status=1
 JOIN purchases p ON p.id=rt.purchase_id AND p.branch_id=rt.branch_id
 JOIN purchase_items pi ON pi.id=ri.purchase_item_id
 JOIN products pr ON pr.id=pi.product_id AND pr.branch_id=rt.branch_id
 LEFT JOIN hsn_master h ON h.id=pi.hsn_id AND h.branch_id=p.branch_id WHERE rt.branch_id=:b4
 SQL;
 case 'day-wise-report':return <<<'SQL'
 SELECT event_date,SUM(sales) sales,SUM(sales_returns) sales_returns,SUM(purchases) purchases,
 SUM(purchase_returns) purchase_returns,SUM(collections) collections,SUM(supplier_paid) supplier_paid,
 SUM(customer_refunds) customer_refunds,NULL gross_profit,DATE_FORMAT(event_date,'%d %b %Y') search_key
 FROM(
 SELECT si.document_date event_date,COALESCE(SUM(sii.taxable_amount),0) sales,0 sales_returns,0 purchases,0 purchase_returns,0 collections,0 supplier_paid,0 customer_refunds
 FROM sales_invoices si JOIN sales_invoice_items sii ON sii.sales_invoice_id=si.id
 WHERE si.branch_id=:b1 AND si.status=2 AND si.document_type IN(4,5) GROUP BY si.document_date
 UNION ALL
 SELECT sr.return_date,0,SUM(ri.taxable_amount),0,0,0,0,0 FROM sales_returns sr
 JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
 JOIN sales_return_items ri ON ri.sales_return_id=sr.id
 WHERE sr.branch_id=:b2 AND sr.status=1 AND si.status=2 GROUP BY sr.return_date
 UNION ALL
 SELECT p.purchase_date,0,0,SUM(p.grand_total),0,0,0,0 FROM purchases p
 WHERE p.branch_id=:b3 AND p.status=1 GROUP BY p.purchase_date
 UNION ALL
 SELECT pr.return_date,0,0,0,SUM(pr.grand_total),0,0,0 FROM purchase_returns pr
 WHERE pr.branch_id=:b4 AND pr.status=1 GROUP BY pr.return_date
 UNION ALL
 SELECT ct.transaction_date,0,0,0,0,SUM(IF(ct.transaction_type=1,ct.amount,0)),0,SUM(IF(ct.transaction_type=2,ct.amount,0))
 FROM customer_transactions ct WHERE ct.branch_id=:b5 AND ct.status=1 AND ct.transaction_type IN(1,2) GROUP BY ct.transaction_date
 UNION ALL
 SELECT sp.payment_date,0,0,0,0,0,SUM(sps.amount),0 FROM supplier_payments sp
 JOIN supplier_payment_splits sps ON sps.supplier_payment_id=sp.id
 WHERE sp.branch_id=:b6 AND sp.status=1 GROUP BY sp.payment_date
 ) daily GROUP BY event_date
 SQL;
 case 'activity-log':return <<<'SQL'
 SELECT DATE(al.created_at) event_date,TIME(al.created_at) event_time,COALESCE(u.name,'Unknown User') actor,
 COALESCE(m.menu_name,'System / Sales API') module,COALESCE(pa.action_name,CONCAT('Action #',al.action_id)) action,
 COALESCE(CAST(al.record_id AS CHAR),'—') reference,al.old_data before_data,al.new_data after_data,
 COALESCE(al.ip_address,'') ip,
 CONCAT(COALESCE(u.name,''),' ',COALESCE(m.menu_name,''),' ',COALESCE(pa.action_name,''),' ',COALESCE(al.record_id,'')) search_key
 FROM audit_logs al JOIN users u ON u.id=al.user_id
 LEFT JOIN menus m ON m.id=al.menu_id
 LEFT JOIN permission_actions pa ON pa.id=al.action_id
 WHERE (al.branch_id=:b1 OR (al.branch_id IS NULL AND al.company_id=(SELECT company_id FROM branches WHERE id=:b2) AND u.branch_id=:b3))
 SQL;
 case 'hsn-report':return <<<'SQL'
 SELECT si.document_date event_date,si.document_no reference,'Outward Sales' direction,
 COALESCE(sii.hsn_code,'Unspecified') hsn,sii.gst_rate gst_rate,
 (sii.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+sii.secondary_qty) quantity,
 sii.taxable_amount taxable,sii.cgst_amount cgst,sii.sgst_amount sgst,sii.igst_amount igst,
 IF(si.tax_mode=1,1,0) tax_flag,CONCAT(si.document_no,' ',COALESCE(sii.hsn_code,'')) search_key
 FROM sales_invoice_items sii JOIN sales_invoices si ON si.id=sii.sales_invoice_id
 WHERE si.branch_id=:b1 AND si.status=2 AND si.document_type IN(4,5)
 UNION ALL
 SELECT sr.return_date,sr.return_no,'Outward Return',COALESCE(sii.hsn_code,'Unspecified'),sii.gst_rate,
 -(ri.primary_qty*COALESCE(NULLIF(sii.secondary_conversion,0),1)+ri.secondary_qty),
 -ri.taxable_amount,-ri.cgst_amount,-ri.sgst_amount,-ri.igst_amount,
 IF(si.tax_mode=1,1,0),CONCAT(sr.return_no,' ',COALESCE(sii.hsn_code,''))
 FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id AND sr.status=1
 JOIN sales_invoice_items sii ON sii.id=ri.sales_invoice_item_id
 JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
 WHERE sr.branch_id=:b2 AND si.status=2
 UNION ALL
 SELECT p.purchase_date,p.purchase_no,'Inward Purchase',COALESCE(h.hsn_code,'Unspecified'),pi.gst_rate,
 ((pi.primary_qty+pi.free_primary_qty)*COALESCE(NULLIF(pi.secondary_conversion,0),1)+pi.secondary_qty+pi.free_secondary_qty),
 pi.taxable_amount,pi.cgst_amount,pi.sgst_amount,pi.igst_amount,
 IF(pi.cgst_amount+pi.sgst_amount+pi.igst_amount>0,1,2),CONCAT(p.purchase_no,' ',COALESCE(h.hsn_code,''))
 FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id AND p.status=1
 LEFT JOIN hsn_master h ON h.id=pi.hsn_id AND h.branch_id=p.branch_id
 WHERE p.branch_id=:b3
 UNION ALL
 SELECT pr.return_date,pr.return_no,'Inward Return',COALESCE(h.hsn_code,'Unspecified'),pri.gst_rate,
 -((pri.primary_qty+pri.free_primary_qty)*COALESCE(NULLIF(pi.secondary_conversion,0),1)+pri.secondary_qty+pri.free_secondary_qty),
 -pri.taxable_amount,-pri.cgst_amount,-pri.sgst_amount,-pri.igst_amount,
 IF(pri.cgst_amount+pri.sgst_amount+pri.igst_amount>0,1,2),CONCAT(pr.return_no,' ',COALESCE(h.hsn_code,''))
 FROM purchase_return_items pri JOIN purchase_returns pr ON pr.id=pri.purchase_return_id AND pr.status=1
 JOIN purchases p ON p.id=pr.purchase_id AND p.branch_id=pr.branch_id
 JOIN purchase_items pi ON pi.id=pri.purchase_item_id LEFT JOIN hsn_master h ON h.id=pi.hsn_id AND h.branch_id=p.branch_id
 WHERE pr.branch_id=:b4
 SQL;
 }
 return '';
}

/** Locked cost from existing audit events, matched to original, unreversed issue row. */
function rp_product_costs(PDO $db,int $branch):array {
 $locked=[];
 foreach(rp_db($db,"SELECT new_data FROM audit_logs WHERE branch_id=? AND new_data LIKE '%sales_stock_cost_snapshot%' ORDER BY id",[$branch]) as $r){
  $e=json_decode((string)$r['new_data'],true);
  if(!is_array($e)||($e['event']??'')!=='sales_stock_cost_snapshot')continue;
  $mid=(int)($e['stock_transaction_id']??0);
  if($mid>0)$locked[$mid]=isset($e['cost_per_base_unit'])?(float)$e['cost_per_base_unit']:null;
 }
 $issues=rp_db($db,"SELECT st.id,st.reference_id item_id,st.qty_out,st.batch_id FROM stock_transactions st
 JOIN sales_invoice_items it ON it.id=st.reference_id
 JOIN sales_invoices si ON si.id=it.sales_invoice_id AND si.branch_id=st.branch_id
 WHERE st.branch_id=? AND st.reference_type='sales_invoice_item' AND st.transaction_type=2
 AND si.status=2 AND si.document_type IN(4,5)
 AND NOT EXISTS(SELECT 1 FROM stock_transactions rev WHERE rev.branch_id=st.branch_id AND rev.reference_type='sales_issue_reversal' AND rev.transaction_type=5 AND rev.reference_id=st.id)",[$branch]);
 $map=[];
 foreach($issues as $i){
  $id=(int)$i['item_id'];$qty=(float)$i['qty_out'];
  if(!isset($map[$id]))$map[$id]=['qty'=>0.,'cost'=>0.,'known'=>true];
  $map[$id]['qty']+=$qty;
  if(!array_key_exists((int)$i['id'],$locked)||$locked[(int)$i['id']]===null)$map[$id]['known']=false;
  else $map[$id]['cost']+=$qty*$locked[(int)$i['id']];
 }
 foreach($map as &$i)$i['unit_cost']=($i['qty']>0 && $i['known'])?$i['cost']/$i['qty']:null;
 unset($i);
 return $map;
}
function rp_redact($data,int $limit=220):string {
 if($data===null || $data==='')return '—';
 $decoded=json_decode((string)$data,true);
 $mask=static function($value) use (&$mask){
   if(!is_array($value))return $value;
   $out=[];
   foreach($value as $k=>$v){
     if(preg_match('/pass|secret|token|auth|private|access.key|encrypt|api.key|account_number|ifsc|mobile|email|address|gstin|pan_number|signature|ref$/i',(string)$k))$out[$k]='[redacted]';
     else $out[$k]=$mask($v);
   }
   return $out;
 };
 if(is_array($decoded))$data=json_encode($mask($decoded),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 else $data=preg_replace('/(password|token|secret|key)\s*[=:]\s*[^\s,]+/i','$1=[redacted]',(string)$data);
 return (function_exists('mb_substr')?mb_substr((string)$data,0,$limit):substr((string)$data,0,$limit)).((function_exists('mb_strlen')?mb_strlen((string)$data):strlen((string)$data))>$limit?'…':'');
}
function rp_rows_after_query(string $report,array $rows,PDO $db,int $branch):array {
 if($report==='activity-log'){
   foreach($rows as &$r){$r['before']=rp_redact($r['before_data']??null);$r['after']=rp_redact($r['after_data']??null);unset($r['before_data'],$r['after_data']);}unset($r);
 }
 if($report==='day-wise-report' && $rows){
   $days=array_column($rows,'event_date');$first=min($days);$last=max($days);
   $cost=rp_product_costs($db,$branch);$byDay=[];
   $sold=rp_db($db,'SELECT si.document_date event_date,it.id item_id,
      (it.primary_qty*COALESCE(NULLIF(it.secondary_conversion,0),1)+it.secondary_qty) base_qty
      FROM sales_invoice_items it JOIN sales_invoices si ON si.id=it.sales_invoice_id
      WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (4,5) AND si.document_date BETWEEN ? AND ?',[$branch,$first,$last]);
   foreach($sold as $row){
     $day=$row['event_date'];if(!isset($byDay[$day]))$byDay[$day]=['cost'=>0.,'missing'=>0];
     $item=$cost[(int)$row['item_id']]??null;
     if(!$item || $item['unit_cost']===null)$byDay[$day]['missing']++;
     else $byDay[$day]['cost']+=(float)$row['base_qty']*$item['unit_cost'];
   }
   $returned=rp_db($db,'SELECT sr.return_date event_date,ri.sales_invoice_item_id item_id,ri.restock,
      (ri.primary_qty*COALESCE(NULLIF(it.secondary_conversion,0),1)+ri.secondary_qty) base_qty
      FROM sales_return_items ri JOIN sales_returns sr ON sr.id=ri.sales_return_id AND sr.status=1
      JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
      JOIN sales_invoice_items it ON it.id=ri.sales_invoice_item_id
      WHERE sr.branch_id=? AND si.status=2 AND si.document_type IN (4,5) AND sr.return_date BETWEEN ? AND ?',[$branch,$first,$last]);
   foreach($returned as $row){
     $day=$row['event_date'];if(!isset($byDay[$day]))$byDay[$day]=['cost'=>0.,'missing'=>0];
     if(!(int)$row['restock'])continue;
     $item=$cost[(int)$row['item_id']]??null;
     if(!$item || $item['unit_cost']===null)$byDay[$day]['missing']++;
     else $byDay[$day]['cost']-=(float)$row['base_qty']*$item['unit_cost'];
   }
   foreach($rows as &$row){
      $cal=$byDay[$row['event_date']]??['cost'=>0.,'missing'=>0];
      $row['gross_profit']=$cal['missing']>0?null:rp_num((float)$row['sales']-(float)$row['sales_returns']-$cal['cost']);
   }unset($row);
 }
 if($report==='product-wise-report'){
  $cost=rp_product_costs($db,$branch);
  foreach($rows as &$r){
   $key=(int)($r['item_id']??0);$info=$key>0?($cost[$key]??null):null;
   $r['cost']=null;$r['profit']=null;
   if($key>0 && $r['kind']==='Sales Return' && !(int)($r['is_restocked']??1)){
      $r['cost']=0.;$r['profit']=rp_num((float)$r['taxable']);
   } elseif($key>0 && $info && $info['unit_cost']!==null){
     $r['cost']=rp_num((float)$r['quantity']*$info['unit_cost']);
     if($r['kind']==='Sales Return' && !(int)($r['is_restocked']??1))$r['cost']=0.;
     $r['profit']=rp_num((float)$r['taxable']-$r['cost']);
   }
   unset($r['item_id'],$r['is_restocked']);
  }unset($r);
 }
 return $rows;
}
/** All-time journal vs current batch balances. Unbatched stock has no independent stored balance. */
function rp_stock_reconciliation(PDO $db,int $branch,int $product):array {
 $sql=<<<'SQL'
 WITH journal AS (
   SELECT product_id,batch_id,SUM(qty_in-qty_out) qty,
     SUM(CASE WHEN qty_in<0 OR qty_out<0 OR (qty_in>0 AND qty_out>0) THEN 1 ELSE 0 END) invalid
   FROM stock_transactions WHERE branch_id=? GROUP BY product_id,batch_id
 ), opening AS (
   SELECT product_id,SUM(qty_in-qty_out) qty FROM stock_transactions
   WHERE branch_id=? AND reference_type IN ('product_opening_stock','product_opening_adjustment') GROUP BY product_id
 ), checks AS (
   SELECT b.product_id product_id,p.product_name product,COALESCE(u.unit_symbol,'') unit,b.batch_no batch,
     COALESCE(j.qty,0) journal_qty,b.stock_qty stored_qty,b.stock_qty-COALESCE(j.qty,0) difference,
     CASE WHEN b.stock_qty<0 OR COALESCE(j.qty,0)<0 OR COALESCE(j.invalid,0)>0 THEN 'Invalid stock movement'
          WHEN ABS(b.stock_qty-COALESCE(j.qty,0))>0.0005 THEN 'Mismatch' ELSE 'Matched' END status
   FROM product_batches b LEFT JOIN products p ON p.id=b.product_id AND p.branch_id=b.branch_id
   LEFT JOIN units u ON u.id=COALESCE(p.secondary_unit_id,p.primary_unit_id) AND u.branch_id=b.branch_id
   LEFT JOIN journal j ON j.product_id=b.product_id AND j.batch_id=b.id WHERE b.branch_id=?
   UNION ALL
   SELECT j.product_id,COALESCE(p.product_name,CONCAT('Missing product #',j.product_id)),COALESCE(u.unit_symbol,''),
     CONCAT('Missing batch #',j.batch_id),j.qty,NULL,NULL,'Missing batch record'
   FROM journal j LEFT JOIN products p ON p.id=j.product_id AND p.branch_id=?
   LEFT JOIN units u ON u.id=COALESCE(p.secondary_unit_id,p.primary_unit_id) AND u.branch_id=p.branch_id
   LEFT JOIN product_batches b ON b.id=j.batch_id AND b.product_id=j.product_id AND b.branch_id=?
   WHERE j.batch_id IS NOT NULL AND b.id IS NULL
   UNION ALL
   SELECT j.product_id,COALESCE(p.product_name,CONCAT('Missing product #',j.product_id)),COALESCE(u.unit_symbol,''),
     'Unbatched',j.qty,NULL,NULL,
     CASE WHEN p.id IS NULL OR j.qty<0 OR j.invalid>0 OR (p.track_batch=1 AND j.qty>0) THEN 'Invalid unbatched stock'
          ELSE 'Journal only' END
   FROM journal j LEFT JOIN products p ON p.id=j.product_id AND p.branch_id=?
   LEFT JOIN units u ON u.id=COALESCE(p.secondary_unit_id,p.primary_unit_id) AND u.branch_id=p.branch_id
   WHERE j.batch_id IS NULL
   UNION ALL
   SELECT p.id,p.product_name,COALESCE(u.unit_symbol,''),'Opening stock',COALESCE(o.qty,0),p.opening_stock_small_qty,
     p.opening_stock_small_qty-COALESCE(o.qty,0),'Opening stock not reconciled'
   FROM products p LEFT JOIN opening o ON o.product_id=p.id
   LEFT JOIN units u ON u.id=COALESCE(p.secondary_unit_id,p.primary_unit_id) AND u.branch_id=p.branch_id
   WHERE p.branch_id=? AND ABS(p.opening_stock_small_qty-COALESCE(o.qty,0))>0.0005
 ) SELECT * FROM checks WHERE (?=0 OR product_id=?)
 ORDER BY CASE WHEN status='Matched' THEN 2 WHEN status='Journal only' THEN 1 ELSE 0 END,product,batch
 SQL;
 $rows=rp_db($db,$sql,[$branch,$branch,$branch,$branch,$branch,$branch,$branch,$product,$product]);
 $summary=['matched'=>0,'issues'=>0,'journal_only'=>0];
 $showBatch=strtolower((string)app_setting('show_batch_column','on',$branch))!=='off';
 foreach($rows as &$r){
  if($r['product']===null){$r['product']='Missing or mismatched product';$r['status']='Invalid product reference';}
  $key=$r['status']==='Matched'?'matched':($r['status']==='Journal only'?'journal_only':'issues');$summary[$key]++;
  if(!$showBatch && $r['batch']!=='Opening stock' && $r['batch']!=='Unbatched')$r['batch']='Batch hidden';
  unset($r['product_id']);
 }unset($r);
 return ['rows'=>$rows,'summary'=>$summary];
}
function rp_response(string $name):void {
 if(request_method()!=='GET')json_error('Method not allowed.',405);
 $config=rp_config();if(!isset($config[$name]))json_error('Unknown report.',404);
 $route=$name.'.php';
 $format=strtolower(trim((string)($_GET['format']??'')));
 $action=match($format){'csv'=>ACTION_EXPORT_CSV,'excel'=>ACTION_EXPORT_EXCEL,'print'=>ACTION_PRINT,'pdf'=>ACTION_EXPORT_PDF,default=>ACTION_VIEW};
 if($format!=='' && !in_array($format,['csv','excel','print','pdf'],true))json_error('Invalid export format.',422);
 $access=require_permission($route,$action);
 $user=$access['user'];$branch=(int)($user['branch_id']??0);
 if((int)($user['role_type']??0)===2||$branch<1)json_error('Active tenant branch required.',403);
 $db=db();
 if(!rp_db($db,'SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1',[$branch]))json_error('Branch unavailable.',403);
 // A lot running balance without its lot identifier is misleading. Hide both
 // display fields together; movement quantities and source query are unchanged.
 if($name==='stock-movement-report' && strtolower((string)app_setting('show_batch_column','on',$branch))==='off'){
   unset($config[$name]['fields']['batch'],$config[$name]['fields']['balance']);
   $config[$name]['note']='Quantities are normalized base units. Batch and lot-level running balance are hidden by branch display settings.';
 }
 if($name==='stock-movement-report' && isset($_GET['reconciliation'])){
   if($format!=='')json_error('Invalid reconciliation request.',422);
   $product=filter_var($_GET['product_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
   if($product===false)json_error('Invalid product filter.',422);
   json_success('Stock reconciliation loaded.',rp_stock_reconciliation($db,$branch,$product));
 }
 if(isset($_GET['options'])){
   $products=rp_db($db,'SELECT id,product_name FROM products WHERE branch_id=? ORDER BY product_name',[$branch]);
   $accounts=rp_db($db,'SELECT id,account_name FROM accounts WHERE branch_id=? ORDER BY account_name',[$branch]);
   json_success('Report options.',['fields'=>$config[$name]['fields'],'note'=>$config[$name]['note'],'allowed_actions'=>$access['actions'],'products'=>$products,'accounts'=>$accounts]);
 }
 $dateFrom=rp_date((string)($_GET['date_from']??''),'date_from');
 $dateTo=rp_date((string)($_GET['date_to']??''),'date_to');
 if($dateFrom && $dateTo && $dateFrom>$dateTo)json_error('From Date must not exceed To Date.',422);
 $taxMode=trim((string)($_GET['tax_mode']??'all'));
 if(!in_array($taxMode,['all','gst','nongst'],true))json_error('Invalid tax mode.',422);
 $product=(int)($_GET['product_id']??0);$account=(int)($_GET['account_id']??0);
 if($product<0||$account<0)json_error('Invalid filter.',422);
 $search=trim((string)($_GET['q']??''));if((function_exists('mb_strlen')?mb_strlen($search):strlen($search))>100)json_error('Search is too long.',422);
 $bindings=[];
 $base=rp_sql($name);
 $base=preg_replace_callback('/:b\d+/',static function($m) use (&$bindings,$branch){$bindings[$m[0]]=$branch;return $m[0];},$base);
 $query='SELECT * FROM ('.$base.') r WHERE 1=1';
 if($dateFrom){$query.=' AND r.event_date >= :date_from';$bindings[':date_from']=$dateFrom;}
 if($dateTo){$query.=' AND r.event_date <= :date_to';$bindings[':date_to']=$dateTo;}
 if($search!==''){$query.=' AND r.search_key LIKE :search';$bindings[':search']='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';$query.=" ESCAPE '!'";}
 if($product && in_array($name,['stock-movement-report','product-wise-report'],true)){$query.=' AND r.product_id=:product_id';$bindings[':product_id']=$product;}
 if($account && $name==='account-report'){$query.=' AND r.account_id=:account_id';$bindings[':account_id']=$account;}
 if(in_array($name,['gst-report','hsn-report'],true)){
    if($taxMode==='gst')$query.=' AND r.tax_flag=1';
    if($taxMode==='nongst')$query.=' AND r.tax_flag=0'; // Purchases with unknown tax classification excluded.
 }
 // Each summary is calculated from precisely the same filtered row set.
 $count=(int)(rp_db($db,'SELECT COUNT(*) n FROM ('.$query.') count_rows',$bindings)[0]['n']??0);
 $page=min(100000,max(1,(int)($_GET['page']??1)));$size=min(100,max(10,(int)($_GET['page_size']??25)));
 $order=' ORDER BY r.event_date DESC';
 if($name==='activity-log')$order.=', r.event_time DESC';
 if($name!=='day-wise-report')$order.=', r.reference DESC';
 $export=$format!=='';
 if($export && $count>50000)json_error('Export exceeds 50,000 rows. Narrow the date range.',422);
 if(!$export)$query.=$order.' LIMIT '.(($page-1)*$size).','.$size;
 else $query.=$order;
 $rows=rp_db($db,$query,$bindings);
 $rows=rp_rows_after_query($name,$rows,$db,$branch);
 $fields=$config[$name]['fields'];
 if($name==='stock-movement-report' && !isset($fields['batch'])){
   foreach($rows as &$row){unset($row['batch'],$row['balance'],$row['search_key']);}unset($row);
 }
 if($export){
   $filename=str_replace('-','_',$name).'_'.date('Ymd_His');
   if(in_array($format,['csv','excel'],true)){
      header('Content-Type: text/csv; charset=utf-8');
      header('Content-Disposition: attachment; filename="'.$filename.'.csv"');
      header('Cache-Control: no-store');
      $fp=fopen('php://output','wb');fwrite($fp,"\xEF\xBB\xBF");fputcsv($fp,array_values($fields));
      foreach($rows as $r){
       $line=[];foreach(array_keys($fields) as $field){$value=(string)($r[$field]??'');if(!is_numeric($value) && preg_match('/^[=+@\-\t\r]/',$value))$value="'".$value;$line[]=$value;}
       fputcsv($fp,$line);
      }fclose($fp);exit;
   }
   header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
   echo '<!doctype html><html><head><meta charset="utf-8"><title>'.htmlspecialchars($config[$name]['title'],ENT_QUOTES).'</title><style>body{font:12px Arial,sans-serif;padding:18px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:6px;text-align:left}thead{display:table-header-group}h1{font-size:19px}@media print{button{display:none}}@page{size:landscape}</style></head><body><button onclick="window.print()">Print / Save as PDF</button><h1>'.htmlspecialchars($config[$name]['title'],ENT_QUOTES).'</h1><p>From '.htmlspecialchars($dateFrom??'All',ENT_QUOTES).' to '.htmlspecialchars($dateTo??'All',ENT_QUOTES).' · '.$count.' records</p><table><thead><tr>';
   foreach($fields as $label)echo '<th>'.htmlspecialchars($label,ENT_QUOTES).'</th>';
   echo '</tr></thead><tbody>';
   foreach($rows as $r){echo '<tr>';foreach(array_keys($fields) as $key)echo '<td>'.htmlspecialchars((string)($r[$key]??'—'),ENT_QUOTES).'</td>';echo '</tr>';}
   echo '</tbody></table><script>if(location.search.includes("format=pdf"))window.print();</script></body></html>';exit;
 }
 // Compute summary over the complete filtered dataset, NOT just this page.
 $summary=[];
 $numeric=[];
 foreach(array_keys($fields) as $field)if(in_array($field,$config[$name]['money'],true)||in_array($field,['quantity','quantity_in','quantity_out'],true))$numeric[$field]=true;
 if($numeric){
  $col=[];foreach(array_keys($numeric) as $k)$col[]='COALESCE(SUM(r.`'.$k.'`),0) AS `'.$k.'`';
  $fullQuery='SELECT '.implode(',',$col).' FROM ('.$base.') r WHERE 1=1';
  // Reuse exactly same filter clause and bindings; no page limit.
  $pos=strpos($query,' WHERE 1=1');
  $filter=substr($query,$pos,strlen($query)-$pos);
  $filter=preg_replace('/ ORDER BY r\.event_date DESC.*$/s','',$filter);
  $filter=preg_replace('/ LIMIT \d+,\d+$/','',$filter);
  $fullQuery='SELECT '.implode(',',$col).' FROM ('.$base.') r '.$filter;
  $summary=rp_db($db,$fullQuery,$bindings)[0]??[];
  foreach($summary as &$v)$v=rp_num($v);unset($v);
 }
 if($name==='activity-log'){
  // Counts use the same branch/date/search filter as the main report,
  // not the visible table page. The existing audit action IDs are reused.
  $filter=substr($query,strpos($query,' WHERE 1=1'));
  $filter=preg_replace('/ ORDER BY r\.event_date DESC.*$/s','',$filter);
  $filter=preg_replace('/ LIMIT \d+,\d+$/','',$filter);
  $countSql='SELECT COALESCE(SUM(CASE WHEN r.action=\'Create\' THEN 1 ELSE 0 END),0) created,
     COALESCE(SUM(CASE WHEN r.action=\'Update\' THEN 1 ELSE 0 END),0) updated,
     COALESCE(SUM(CASE WHEN r.action=\'Delete\' THEN 1 ELSE 0 END),0) deleted
     FROM ('.$base.') r '.$filter;
  $auditStats=rp_db($db,$countSql,$bindings)[0]??[];
  $summary['created']=(int)($auditStats['created']??0);
  $summary['updated']=(int)($auditStats['updated']??0);
  $summary['deleted']=(int)($auditStats['deleted']??0);
 }
 if($name==='gst-report'){
  $gstTotals=rp_db($db,"SELECT
    COALESCE(SUM(CASE WHEN r.kind IN ('Sales','Sales Return') THEN r.cgst+r.sgst+r.igst ELSE 0 END),0) output_gst,
    COALESCE(SUM(CASE WHEN r.kind IN ('Purchase','Purchase Return','Expense') THEN r.cgst+r.sgst+r.igst ELSE 0 END),0) recorded_input_gst
    FROM (".$base.") r ".preg_replace('/ LIMIT \d+,\d+$/','',preg_replace('/ ORDER BY r\.event_date DESC.*$/s','',substr($query,strpos($query,' WHERE 1=1')))),$bindings)[0]??[];
  $summary['output_gst']=rp_num($gstTotals['output_gst']??0);
  $summary['recorded_input_gst']=rp_num($gstTotals['recorded_input_gst']??0);
  $summary['indicative_tax_difference']=rp_num($summary['output_gst']-$summary['recorded_input_gst']);
 }
 if($name==='stock-movement-report' && !$product){
   unset($summary['quantity_in'],$summary['quantity_out']);
   $summary['mixed_product_quantities_not_totaled']=true;
 }
 if($name==='account-report'){
   // A closing balance is the end-period account balance, never the sum of
   // all transaction running balances (which would multiply the amount).
   $asof=$dateTo??'9999-12-31';
   $bq='SELECT COALESCE(SUM((CASE WHEN a.opening_balance_date IS NULL OR a.opening_balance_date<=? THEN a.opening_balance ELSE 0 END)+COALESCE(z.net,0)),0) total_balance FROM accounts a
     LEFT JOIN(SELECT account_id,SUM(IF(transaction_type=1,amount,-amount)) net FROM account_transactions
      WHERE branch_id=? AND transaction_date<=? GROUP BY account_id) z ON z.account_id=a.id
     WHERE a.branch_id=?';
   $ba=[$asof,$branch,$asof,$branch];
   if($account){$bq.=' AND a.id=?';$ba[]=$account;}
   $summary['balance']=rp_num(rp_db($db,$bq,$ba)[0]['total_balance']??0);
 }
 if($name==='day-wise-report'){
   if($count>5000){$summary['gross_profit']=null;}
   else{
     $allQuery=preg_replace('/ LIMIT \d+,\d+$/','',$query);
     $allRows=rp_rows_after_query($name,rp_db($db,$allQuery,$bindings),$db,$branch);
     $profit=0.;$missing=false;
     foreach($allRows as $r){if($r['gross_profit']===null){$missing=true;break;}$profit+=(float)$r['gross_profit'];}
     $summary['gross_profit']=$missing?null:rp_num($profit);
   }
 }
 if($name==='product-wise-report'){
  // Aggregate over all filtered documents, not the paginated subset. Never
  // present zero cost as verified when history does not contain a snapshot.
  if($count>25000){$summary['cost']=null;$summary['profit']=null;}
  else {
   $allQuery=preg_replace('/ LIMIT \d+,\d+$/','',$query);
   $allRows=rp_rows_after_query($name,rp_db($db,$allQuery,$bindings),$db,$branch);
   $missing=0;$costSum=0.;$profitSum=0.;
   foreach($allRows as $record){
    if(!in_array($record['kind'],['Sales','Sales Return'],true))continue;
    if($record['cost']===null){$missing++;continue;}
    $costSum+=(float)$record['cost'];$profitSum+=(float)$record['profit'];
   }
   $summary['cost']=$missing>0?null:rp_num($costSum);
   $summary['profit']=$missing>0?null:rp_num($profitSum);
   $summary['unverified_cost_records']=$missing;
  }
 }
 $breakdown=[];
 if(in_array($name,['hsn-report','product-wise-report'],true)){
    $group=$name==='hsn-report'
      ? "SELECT r.hsn,r.gst_rate,r.direction,COUNT(*) documents,SUM(r.quantity) quantity,SUM(r.taxable) taxable,SUM(r.cgst) cgst,SUM(r.sgst) sgst,SUM(r.igst) igst"
      : "SELECT r.product,r.product_id,COUNT(*) transactions,SUM(CASE WHEN r.kind='Sales' THEN r.quantity WHEN r.kind='Sales Return' THEN r.quantity ELSE 0 END) net_sales_qty, SUM(r.taxable) sales_value,SUM(r.purchase_value+r.purchase_return_value) net_purchase_value";
    $group.=' FROM ('.$base.') r ';
    $filtered=preg_replace('/ LIMIT \d+,\d+$/','',preg_replace('/ ORDER BY r\.event_date DESC.*$/s','',substr($query,strpos($query,' WHERE 1=1'))));
    $group.=$filtered.($name==='hsn-report'?' GROUP BY r.hsn,r.gst_rate,r.direction':' GROUP BY r.product_id,r.product');
    $group.=$name==='hsn-report'?' ORDER BY r.hsn,r.gst_rate,r.direction LIMIT 300':' ORDER BY net_sales_qty DESC LIMIT 300';
    $breakdown=rp_db($db,$group,$bindings);
 }
 json_success('Report loaded.',[
  'rows'=>$rows,'total'=>$count,'page'=>$page,'page_size'=>$size,'summary'=>$summary,
  'fields'=>$fields,'note'=>$config[$name]['note'],'allowed_actions'=>$access['actions'],
  'breakdown'=>$breakdown
 ]);
}

// Route only recognized report slugs; rp_response performs authorization on the
// corresponding visible report page route before executing any query or export.
rp_response(trim((string)($_GET['report'] ?? '')));
