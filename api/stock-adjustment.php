<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';
header('Cache-Control: no-store, private');
function sa_fail(string $m,int $code=422):void{throw new DomainException($m,$code);}
function sa_rows(PDO $db,string $sql,array $args=[]):array{$s=$db->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);}
function sa_row(PDO $db,string $sql,array $args=[]):?array{return sa_rows($db,$sql,$args)[0]??null;}
function sa_exec(PDO $db,string $sql,array $args=[]):PDOStatement{$s=$db->prepare($sql);$s->execute($args);return $s;}
function sa_num($v,string $field,int $places=3):float{if(!is_scalar($v)||!preg_match('/^\d{1,10}(?:\.\d{1,4})?$/D',trim((string)$v)))sa_fail('Invalid '.$field);$n=(float)$v;if(!is_finite($n)||round($n,$places)!=$n)sa_fail('Invalid '.$field);return $n;}
function sa_ref($v,string $type):int{try{return decryptReference((string)$v,$type);}catch(Throwable $e){sa_fail('Invalid '.$type.' reference.');}}
function sa_product(PDO $db,int $b,int $p,bool $lock=false):array{
 $r=sa_row($db,'SELECT p.*,u.unit_symbol primary_symbol,v.unit_symbol secondary_symbol,h.gst_rate,h.cess_rate FROM products p JOIN units u ON u.id=p.primary_unit_id AND u.branch_id=p.branch_id LEFT JOIN units v ON v.id=p.secondary_unit_id AND v.branch_id=p.branch_id LEFT JOIN hsn_master h ON h.id=p.hsn_id AND h.branch_id=p.branch_id WHERE p.branch_id=? AND p.id=? AND p.status=1'.($lock?' FOR UPDATE':''),[$b,$p]);
 if(!$r)sa_fail('Product not available in this branch.',404);return $r;
}
function sa_conversion(array $p):float{$c=empty($p['secondary_unit_id'])?1.:(float)$p['secondary_conversion'];if($c<=0)sa_fail('Invalid product conversion.');return $c;}
/** Current physical stock includes expired stock; sales continue to filter expiry. */
function sa_pool(PDO $db,int $b,array $p,bool $lock=false):array{
 $pid=(int)$p['id'];$suffix=$lock?' FOR UPDATE':'';
 $lots=sa_rows($db,'SELECT id,batch_no,stock_qty,expiry_date,purchase_rate FROM product_batches WHERE branch_id=? AND product_id=? ORDER BY CASE WHEN batch_no=CONCAT(\'OPEN-\',product_id) THEN 0 ELSE 1 END,CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END,expiry_date,id'.$suffix,[$b,$pid]);
 $journal=sa_rows($db,'SELECT batch_id,qty_in,qty_out,transaction_date FROM stock_transactions WHERE branch_id=? AND product_id=? ORDER BY id'.$suffix,[$b,$pid]);
 $net=[];foreach($journal as $j){if($lock&&$j['transaction_date']>date('Y-m-d'))sa_fail('Future-dated stock movement exists. Reconcile dates before adjusting.',409);$k=(int)$j['batch_id'];$net[$k]=round(($net[$k]??0.)+(float)$j['qty_in']-(float)$j['qty_out'],3);}
 $out=[];$legacy=$net[0]??0.;unset($net[0]);
 if($legacy<0 || ((int)$p['track_batch']===1 && $legacy>0))sa_fail('Legacy balance needs reconciliation for '.$p['product_name'],409);
 if($legacy>0)$out[]=['id'=>null,'batch_no'=>'Legacy stock','stock_qty'=>$legacy,'expiry_date'=>null];
 foreach($lots as $r){$id=(int)$r['id'];$q=round((float)$r['stock_qty'],3);if($q<0||abs($q-($net[$id]??0.))>.0005)sa_fail('Batch ledger differs from stock balance: '.$r['batch_no'],409);unset($net[$id]);if($q>0){$r['id']=$id;$r['stock_qty']=$q;$out[]=$r;}}
 if($net)sa_fail('Missing or mismatched batch record in movement history. Reconcile stock first.',409);
 return $out;
}
function sa_total(array $pool):float{return round(array_sum(array_column($pool,'stock_qty')),3);}
function sa_scope(array $pool,string $choice):array{if($choice==='auto')return $pool;if($choice==='legacy')return array_values(array_filter($pool,static fn($r)=>$r['id']===null));$bid=sa_ref($choice,'product_batch');return array_values(array_filter($pool,static fn($r)=>$r['id']===$bid));}
function sa_type_rows(PDO $db,int $b):array{return sa_rows($db,'SELECT id,seller_type_name FROM sales_types WHERE branch_id=? AND status=1 ORDER BY sort_order,id',[$b]);}
function sa_snapshot(array $p,array $pool):string{return hash('sha256',json_encode([(int)$p['id'],(int)$p['primary_unit_id'],(int)($p['secondary_unit_id']??0),sa_conversion($p),array_map(static fn($r)=>[$r['id'],$r['batch_no'],(float)$r['stock_qty'],$r['expiry_date']],$pool)],JSON_THROW_ON_ERROR));}
function sa_input_qty(array $p,array $r):float{
 $aRaw=$r['primary']??'';$sRaw=$r['secondary']??'';
 if(!is_scalar($aRaw)||!is_scalar($sRaw))sa_fail('Invalid adjustment quantity.');
 $aText=trim((string)$aRaw);$sText=trim((string)$sRaw);
 if($aText===''&&($sText===''||empty($p['secondary_unit_id'])))sa_fail('Enter a quantity; explicitly enter zero to correct physical stock to zero.');
 $a=sa_num($aText===''?'0':$aText,'primary quantity');$s=sa_num($sText===''?'0':$sText,'secondary quantity');
 if(empty($p['secondary_unit_id'])&&$s>0)sa_fail('Product has no secondary unit.');$qty=round($a*sa_conversion($p)+$s,3);if(!is_finite($qty)||$qty>99999999999999)sa_fail('Quantity exceeds supported range.');return $qty;
}
function sa_delta(string $mode,float $qty,float $before):float{if(!in_array($mode,['increase','decrease','count'],true))sa_fail('Invalid adjustment mode.');$d=round($mode==='count'?$qty-$before:($mode==='increase'?$qty:-$qty),3);if($d==0)sa_fail('No stock change to post.');if($before+$d<-.0005)sa_fail('Adjustment exceeds available stock.',409);return $d;}
function sa_allocate(array $pool,float $need):array{$out=[];foreach($pool as $r){$q=round(min($need,(float)$r['stock_qty']),3);if($q>0){$out[]=['lot'=>$r,'delta'=>-$q];$need=round($need-$q,3);}if($need<=0)break;}if($need>.0005)sa_fail('Insufficient physical stock.',409);return $out;}
function sa_engines(PDO $db):void{$tables=['stock_adjustments','stock_adjustment_items','stock_transactions','product_batches','products','product_batch_sales_prices','stock_opening_movements','audit_logs','branches'];$qs=implode(',',array_fill(0,count($tables),'?'));$rows=sa_rows($db,"SELECT TABLE_NAME,ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($qs)",$tables);if(count($rows)!==count($tables))sa_fail('Install the Stock Adjustment and batch pricing migrations first.',409);foreach($rows as $r)if(strcasecmp((string)$r['ENGINE'],'InnoDB')!==0)sa_fail('InnoDB required: '.$r['TABLE_NAME'],409);}
function sa_lock_branch(PDO $db,int $b):void{if(!sa_row($db,'SELECT id FROM branches WHERE id=? AND status=1 FOR UPDATE',[$b]))sa_fail('Inactive branch.',403);}
function sa_audit(PDO $db,array $u,int $menu,int $id,int $action,array $data):void{sa_exec($db,'INSERT INTO audit_logs(company_id,branch_id,user_id,menu_id,action_id,record_id,new_data,ip_address,created_at) VALUES (?,?,?,?,?,?,?,?,NOW())',[$u['company_id'],$u['branch_id'],$u['id'],$menu,$action,$id,json_encode($data,JSON_THROW_ON_ERROR),request_ip()]);}
function sa_opening(PDO $db,int $b,int $pid):float{$r=sa_row($db,'SELECT COALESCE(SUM(qty_change),0) qty FROM stock_opening_movements WHERE branch_id=? AND product_id=?',[$b,$pid]);return max(0.,round((float)$r['qty'],3));}
function sa_move(PDO $db,int $b,int $pid,?int $bid,int $uid,int $item,float $delta,float $opening,string $kind,float $rate=0.):int{
 if($bid!==null){$s=sa_exec($db,'UPDATE product_batches SET stock_qty=stock_qty+?,updated_by=? WHERE id=? AND branch_id=? AND product_id=? AND stock_qty+?>=0',[$delta,$uid,$bid,$b,$pid,$delta]);if($s->rowCount()!==1)sa_fail('Stock changed during adjustment.',409);}
 sa_exec($db,'INSERT INTO stock_transactions(branch_id,product_id,batch_id,transaction_type,reference_type,reference_id,transaction_date,qty_in,qty_out,rate,created_by) VALUES (?,?,?,5,?,?,CURDATE(),?,?,?,?)',[$b,$pid,$bid,$kind,$item,max(0,$delta),max(0,-$delta),$rate,$uid]);$mid=(int)$db->lastInsertId();
 if(abs($opening)>.0005)sa_exec($db,'INSERT INTO stock_opening_movements(branch_id,product_id,stock_transaction_id,qty_change) VALUES (?,?,?,?)',[$b,$pid,$mid,$opening]);return $mid;
}
function sa_new_lot(PDO $db,int $b,int $uid,int $aid,array $p,array $r,float $qty):array{
 $pid=(int)$p['id'];$conv=sa_conversion($p);$cost=sa_num($r['cost']??'','confirmed cost per primary',4);$mrp=sa_num($r['mrp']??'','MRP per primary',2);if($cost<=0||$mrp<=0)sa_fail('Enter confirmed positive acquisition cost and MRP for increased stock.');
 $expiry=trim((string)($r['expiry']??''));if($expiry!==''){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$expiry);if(!$d||$d->format('Y-m-d')!==$expiry)sa_fail('Invalid expiry.');}elseif((int)$p['track_expiry']===1)sa_fail('Expiry date required for this product.');
 if($p['hsn_id']!==null&&$p['gst_rate']===null)sa_fail('Invalid product HSN.');if((float)($p['cess_rate']??0)>0)sa_fail('CESS products require separate pricing review.');
 $rates=[];$input=$r['prices']??[];if(!is_array($input))sa_fail('Enter Sales Type prices.');$types=sa_type_rows($db,$b);if(!$types)sa_fail('Create an active Sales Type first.');
 foreach($types as $t){$id=(int)$t['id'];$rate=sa_num($input[(string)$id]??'','selling rate: '.$t['seller_type_name'],2);$incl=(int)$p['sale_tax_type']===1?$rate:$rate*(1+(float)($p['gst_rate']??0)/100);if($rate<=0||round($incl,2)>$mrp)sa_fail('Selling rate must be positive and within MRP for '.$t['seller_type_name']);$rates[$id]=$rate;}
 $no='ADJ-'.$aid.'-'.$pid;$unit=(int)$p['primary_unit_id'];$secondary=empty($p['secondary_unit_id'])?null:(int)$p['secondary_unit_id'];
 sa_exec($db,'INSERT INTO product_batches(branch_id,product_id,batch_no,expiry_date,mrp,mrp_unit_id,purchase_rate,stock_qty,created_by,updated_by) VALUES (?,?,?,?,?,?,?,0,?,?)',[$b,$pid,$no,$expiry?:null,$mrp,$unit,$cost,$uid,$uid]);$bid=(int)$db->lastInsertId();
 foreach($rates as $type=>$rate)sa_exec($db,'INSERT INTO product_batch_sales_prices(branch_id,product_id,batch_id,seller_type_id,pricing_unit_id,primary_unit_id,secondary_unit_id,secondary_conversion,sale_price,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',[$b,$pid,$bid,$type,$unit,$unit,$secondary,$conv,$rate,$uid]);
 return ['id'=>$bid,'batch_no'=>$no,'stock_qty'=>0.,'cost'=>$cost/$conv,'rate'=>$cost,'prices'=>$rates];
}
function sa_save(PDO $db,array $u,int $menu,array $body):array{
 $b=(int)$u['branch_id'];$uid=(int)$u['id'];$token=(string)($body['request_token']??'');if(!preg_match('/^[a-f0-9]{32}$/D',$token))sa_fail('Invalid submission token.');
 $reason=trim((string)($body['reason']??''));$remarks=trim((string)($body['remarks']??''));$items=$body['items']??[];
 if(!in_array($reason,['Physical stock mismatch','Damaged stock','Expired stock','Missing stock','Excess stock','Other'],true)||mb_strlen($remarks)>500||($reason==='Other'&&$remarks===''))sa_fail('Select a reason and enter required remarks.');if(!is_array($items)||count($items)<1||count($items)>50)sa_fail('Enter 1–50 products.');
 sa_engines($db);$db->beginTransaction();try{sa_lock_branch($db,$b);
 $old=sa_row($db,'SELECT id FROM stock_adjustments WHERE branch_id=? AND request_token=? FOR UPDATE',[$b,$token]);if($old){$db->commit();return ['number'=>'SA'.str_pad((string)$old['id'],6,'0',STR_PAD_LEFT),'duplicate'=>true];}
 sa_exec($db,'INSERT INTO stock_adjustments(branch_id,adjustment_date,reason,remarks,request_token,created_by) VALUES (?,CURDATE(),?,?,?,?)',[$b,$reason,$remarks,$token,$uid]);$aid=(int)$db->lastInsertId();$seen=[];
 foreach($items as $r){if(!is_array($r))sa_fail('Invalid adjustment row.');$pid=sa_ref($r['product_ref']??'','product');if(isset($seen[$pid]))sa_fail('Use one row per product in an adjustment.');$seen[$pid]=true;
 $p=sa_product($db,$b,$pid,true);$pool=sa_pool($db,$b,$p,true);if(!hash_equals(sa_snapshot($p,$pool),(string)($r['snapshot']??'')))sa_fail('Stock changed for '.$p['product_name'].'. Reselect the product to reload stock before posting.',409);
 $choice=(string)($r['batch_ref']??'auto');$mode=(string)($r['mode']??'');if($mode==='increase')$choice='auto';$visible=strtolower((string)app_setting('show_batch_column','on',$b))!=='off';if(!$visible&&$choice!=='auto'&&$reason!=='Expired stock'&&$reason!=='Damaged stock')sa_fail('Manual batch selection is disabled.');
 if($reason==='Expired stock'&&($choice==='auto'||$choice==='legacy'||$mode!=='decrease'))sa_fail('Select the exact expired lot and decrease quantity.');
 $scope=sa_scope($pool,$choice);if($choice!=='auto'&&!$scope)sa_fail('Selected lot no longer available.',409);if($reason==='Expired stock'&&($scope[0]['expiry_date']===null||$scope[0]['expiry_date']>=date('Y-m-d')))sa_fail('Selected lot is not expired.');
 $delta=sa_delta($mode,sa_input_qty($p,$r),sa_total($scope));if(in_array($reason,['Expired stock','Damaged stock','Missing stock'],true)&&$delta>0)sa_fail('Selected reason requires a decrease.');if($delta>0&&$choice!=='auto')sa_fail('Increase stock using a new separately priced adjustment lot; choose Auto.');
 $moves=$delta>0?[['lot'=>sa_new_lot($db,$b,$uid,$aid,$p,$r,$delta),'delta'=>$delta]]:sa_allocate($scope,-$delta);
 foreach($moves as $m){$lot=$m['lot'];$change=$m['delta'];$bid=$lot['id'];$before=(float)$lot['stock_qty'];$opening=($bid===null||$lot['batch_no']==='OPEN-'.$pid)&&$change<0?-min(-$change,sa_opening($db,$b,$pid)):0.;$cost=$lot['cost']??null;
 sa_exec($db,'INSERT INTO stock_adjustment_items(adjustment_id,branch_id,product_id,batch_id,mode,product_name,batch_no,primary_unit_id,secondary_unit_id,conversion,stock_before,qty_change,stock_after,opening_change,cost_per_stock_unit,price_snapshot) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$aid,$b,$pid,$bid,$mode,$p['product_name'],$lot['batch_no'],$p['primary_unit_id'],$p['secondary_unit_id'],sa_conversion($p),$before,$change,round($before+$change,3),$opening,$cost,isset($lot['prices'])?json_encode($lot['prices'],JSON_THROW_ON_ERROR):null]);$iid=(int)$db->lastInsertId();
 $mid=sa_move($db,$b,$pid,$bid,$uid,$iid,$change,$opening,'stock_adjustment_item',(float)($lot['rate']??$lot['purchase_rate']??0));sa_exec($db,'UPDATE stock_adjustment_items SET movement_id=? WHERE id=?',[$mid,$iid]);}
 $after=sa_pool($db,$b,$p,true);if(abs(sa_total($after)-round(sa_total($pool)+$delta,3))>.0005)sa_fail('Adjustment verification failed. No stock changes saved.',409);
 }
 sa_audit($db,$u,$menu,$aid,ACTION_POST,['event'=>'stock_adjustment_post','reason'=>$reason,'products'=>array_keys($seen)]);$db->commit();return ['number'=>'SA'.str_pad((string)$aid,6,'0',STR_PAD_LEFT)];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function sa_cancel(PDO $db,array $u,int $menu,int $aid):void{
 $b=(int)$u['branch_id'];$uid=(int)$u['id'];sa_engines($db);$db->beginTransaction();try{sa_lock_branch($db,$b);$h=sa_row($db,'SELECT * FROM stock_adjustments WHERE id=? AND branch_id=? FOR UPDATE',[$aid,$b]);if(!$h||!(int)$h['status'])sa_fail('Adjustment is missing or already cancelled.',409);
 $items=sa_rows($db,'SELECT * FROM stock_adjustment_items WHERE adjustment_id=? AND branch_id=? ORDER BY id DESC FOR UPDATE',[$aid,$b]);if(!$items)sa_fail('Missing adjustment movements.',409);
 foreach($items as $r){$pid=(int)$r['product_id'];$p=sa_product($db,$b,$pid,true);sa_pool($db,$b,$p,true);$bid=$r['batch_id']===null?null:(int)$r['batch_id'];$later=sa_row($db,"SELECT id FROM stock_transactions WHERE branch_id=? AND product_id=? AND batch_id <=> ? AND id>? AND NOT (reference_type='stock_adjustment_item' AND reference_id IN (SELECT id FROM stock_adjustment_items WHERE adjustment_id=?)) LIMIT 1",[$b,$pid,$bid,$r['movement_id'],$aid]);if($later)sa_fail('Later stock movement exists for '.$r['product_name'].'. Use a new physical adjustment instead.',409);
 $original=sa_row($db,"SELECT id,qty_in,qty_out FROM stock_transactions WHERE id=? AND branch_id=? AND product_id=? AND batch_id <=> ? AND transaction_type=5 AND reference_type='stock_adjustment_item' AND reference_id=? FOR UPDATE",[$r['movement_id'],$b,$pid,$bid,$r['id']]);
 if(!$original||$r['reversal_id']!==null||abs((float)$original['qty_in']-(float)$original['qty_out']-(float)$r['qty_change'])>.0005)sa_fail('Original adjustment movement is invalid. Reconcile before cancelling.',409);
 $mid=sa_move($db,$b,$pid,$bid,$uid,(int)$r['id'],-(float)$r['qty_change'],-(float)$r['opening_change'],'stock_adjustment_reversal');sa_exec($db,'UPDATE stock_adjustment_items SET reversal_id=? WHERE id=?',[$mid,$r['id']]);sa_pool($db,$b,$p,true);}
 sa_exec($db,'UPDATE stock_adjustments SET status=0,cancelled_by=?,cancelled_at=NOW() WHERE id=? AND branch_id=?',[$uid,$aid,$b]);sa_audit($db,$u,$menu,$aid,ACTION_CANCEL,['event'=>'stock_adjustment_cancel']);$db->commit();
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function sa_http():void{
 $access=require_permission('stock-adjustment.php',ACTION_VIEW);$u=$access['user'];$b=(int)$u['branch_id'];if($b<1||(int)$u['role_type']===2)sa_fail('Active tenant branch required.',403);$db=db();$method=request_method();$body=$method==='GET'?$_GET:request_data();$action=(string)($body['action']??'list');$menu=(int)$access['menu']['id'];
 if($method==='GET'){
 if($action==='options'){$p=sa_rows($db,'SELECT id,product_code,product_name FROM products WHERE branch_id=? AND status=1 ORDER BY product_name',[$b]);foreach($p as &$r){$r['ref']=encryptReference('product',(int)$r['id']);unset($r['id']);}unset($r);json_success('Options',['products'=>$p,'actions'=>$access['actions'],'sales_types'=>sa_type_rows($db,$b),'show_batch'=>strtolower((string)app_setting('show_batch_column','on',$b))!=='off','date'=>date('Y-m-d')]);}
 if($action==='stock'){$p=sa_product($db,$b,sa_ref($body['product_ref']??'','product'));$pool=sa_pool($db,$b,$p);$snap=sa_snapshot($p,$pool);$total=sa_total($pool);foreach($pool as &$r){$r['ref']=$r['id']===null?'legacy':encryptReference('product_batch',(int)$r['id']);unset($r['id'],$r['purchase_rate']);}unset($r);json_success('Stock',['total'=>$total,'lots'=>$pool,'snapshot'=>$snap,'primary'=>$p['primary_symbol'],'secondary'=>$p['secondary_symbol'],'conversion'=>sa_conversion($p),'track_expiry'=>(bool)$p['track_expiry'],'tax_type'=>(int)$p['sale_tax_type'],'gst'=>(float)($p['gst_rate']??0)]);}
 if($action==='detail'){$id=sa_ref($body['ref']??'','stock_adjustment');$h=sa_row($db,'SELECT h.*,u.name actor FROM stock_adjustments h JOIN users u ON u.id=h.created_by WHERE h.branch_id=? AND h.id=?',[$b,$id]);if(!$h)sa_fail('Adjustment not found.',404);$rows=sa_rows($db,'SELECT i.product_name,i.batch_no,i.mode,i.stock_before,i.qty_change,i.stock_after,COALESCE(s.unit_symbol,p.unit_symbol) stock_unit FROM stock_adjustment_items i JOIN units p ON p.id=i.primary_unit_id LEFT JOIN units s ON s.id=i.secondary_unit_id WHERE i.branch_id=? AND i.adjustment_id=? ORDER BY i.id',[$b,$id]);json_success('Detail',['number'=>'SA'.str_pad((string)$id,6,'0',STR_PAD_LEFT),'date'=>$h['adjustment_date'],'reason'=>$h['reason'],'remarks'=>$h['remarks'],'actor'=>$h['actor'],'status'=>$h['status'],'items'=>$rows]);}
 if($action==='list'){$from=(string)($body['from']??'');$to=(string)($body['to']??'');foreach([$from,$to] as $d)if($d!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d)||!checkdate((int)substr($d,5,2),(int)substr($d,8,2),(int)substr($d,0,4))))sa_fail('Invalid date filter.');$rows=sa_rows($db,"SELECT h.id,h.adjustment_date,h.reason,h.status,u.name actor,(SELECT COUNT(DISTINCT i.product_id) FROM stock_adjustment_items i WHERE i.adjustment_id=h.id) products FROM stock_adjustments h JOIN users u ON u.id=h.created_by WHERE h.branch_id=? AND (?='' OR h.adjustment_date>=?) AND (?='' OR h.adjustment_date<=?) ORDER BY h.id DESC LIMIT 500",[$b,$from,$from,$to,$to]);foreach($rows as &$r){$r['number']='SA'.str_pad((string)$r['id'],6,'0',STR_PAD_LEFT);$r['ref']=encryptReference('stock_adjustment',(int)$r['id']);unset($r['id']);}unset($r);json_success('History',['rows'=>$rows]);}
 }elseif($method==='POST'){
 if($action==='post'){require_permission('stock-adjustment.php',ACTION_CREATE);require_permission('stock-adjustment.php',ACTION_POST);json_success('Stock adjustment posted',sa_save($db,$u,$menu,$body));}
 if($action==='cancel'){require_permission('stock-adjustment.php',ACTION_CANCEL);sa_cancel($db,$u,$menu,sa_ref($body['ref']??'','stock_adjustment'));json_success('Stock adjustment reversed');}
 }sa_fail('Unsupported action.',405);
}
try{sa_http();}catch(DomainException $e){json_error($e->getMessage(),$e->getCode()>=400&&$e->getCode()<600?$e->getCode():422);}catch(Throwable $e){error_log('Stock adjustment: '.$e->getMessage());json_error('Unable to complete stock adjustment. Check server log / migration.',500);}
