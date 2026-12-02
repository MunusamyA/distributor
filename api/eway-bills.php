<?php
declare(strict_types=1);
/** Manual E-Way Bill records; official government EWB is entered by an operator. */
require_once dirname(__DIR__) . '/include/bootstrap.php';

function ewb_context(): array {
    $user = require_user();
    $branch = (int)($user['branch_id'] ?? 0);
    if ($branch < 1 || (int)($user['role_type'] ?? 0) === 2) json_error('Select an active tenant branch.',403);
    $menu = menu_by_path('eway-bill-list.php');
    $actions = effective_actions_for_menu($user,$menu);
    return [$user,$branch,$menu,$actions];
}
function ewb_need(array $acts,int $action): void {
    if(!in_array($action,$acts,true)) json_error('You do not have E-Way Bill permission for this action.',403);
}
function ewb_ref($ref,string $type): int {
    try { $v = decryptReference(trim((string)$ref),$type); if($v>0) return $v; }
    catch(Throwable $e) {}
    json_error('Invalid or missing encrypted reference.',422);
}
function ewb_row(PDO $db,string $sql,array $args=[]): ?array {
    $s=$db->prepare($sql);$s->execute($args);$r=$s->fetch(PDO::FETCH_ASSOC);return $r?:null;
}
function ewb_invoice(PDO $db,int $branch,int $id,bool $lock=false): array {
    $sql='SELECT s.id,s.branch_id,s.document_no,s.document_date,s.document_type,s.status,
        s.grand_total,s.customer_name,s.customer_gstin,s.customer_address,
        s.branch_state_code,s.customer_state_code,s.tax_mode,b.branch_name,b.state_code AS current_branch_state,
        c.mobile AS customer_mobile,c.pincode AS customer_pincode, c.state_name AS customer_state_name,
        co.company_name
        FROM sales_invoices s
        JOIN branches b ON b.id=s.branch_id
        JOIN companies co ON co.id=b.company_id
        LEFT JOIN customers c ON c.id=s.customer_id AND c.branch_id=s.branch_id
        WHERE s.id=? AND s.branch_id=?'.($lock?' FOR UPDATE':'');
    $r=ewb_row($db,$sql,[$id,$branch]);
    if(!$r) json_error('Sales invoice is unavailable in this branch.',404);
    if((int)$r['status']!==2 || !in_array((int)$r['document_type'],[4,5],true))
        json_error('E-Way Bills can be recorded only for posted Final Invoices or Line Sales.',422);
    return $r;
}
function ewb_get(PDO $db,int $branch,int $id): array {
    $r=ewb_row($db,'SELECT e.*,s.document_no,s.document_date,s.document_type,s.grand_total,s.customer_name,s.customer_gstin,s.customer_address,
      b.branch_name, u.name AS created_by_name, uu.name AS updated_by_name
      FROM eway_bills e
      JOIN sales_invoices s ON s.id=e.sales_invoice_id AND s.branch_id=e.branch_id
      JOIN branches b ON b.id=e.branch_id
      LEFT JOIN users u ON u.id=e.created_by
      LEFT JOIN users uu ON uu.id=e.updated_by
      WHERE e.id=? AND e.branch_id=? LIMIT 1',[$id,$branch]);
    if(!$r) json_error('E-Way Bill not found in your branch.',404);
    $r['ref']=encryptReference('eway_bill',(int)$r['id']);
    $r['invoice_ref']=encryptReference('sales_invoice',(int)$r['sales_invoice_id']);
    $r['display_status']=(int)$r['status']===2?'Cancelled':(strtotime($r['valid_until'])<time()?'Expired':'Active');
    return $r;
}
function ewb_detail_items(PDO $db,int $invoiceId): array {
    $s=$db->prepare('SELECT product_name,hsn_code,primary_qty,secondary_qty,rate,
      taxable_amount,cgst_amount,sgst_amount,igst_amount, gst_rate,is_free_item
      FROM sales_invoice_items WHERE sales_invoice_id=? ORDER BY id');
    $s->execute([$invoiceId]);return $s->fetchAll(PDO::FETCH_ASSOC);
}
function ewb_data(): array {
    $raw=file_get_contents('php://input');
    $d=is_string($raw) && $raw!=='' ? json_decode($raw,true) : null;
    return is_array($d)?$d:$_POST;
}
function ewb_string(array $d,string $key,int $max,bool $required=false): string {
    $v=trim(preg_replace('/\s+/u',' ',(string)($d[$key]??''))??'');
    if(($required && $v==='') || strlen($v)>$max)
        json_error('Please complete the E-Way Bill fields.',422,[$key=>$required?'This field is required (max '.$max.' characters).':'Maximum '.$max.' characters.']);
    return $v;
}
function ewb_datetime($value,string $label): string {
    $raw=trim((string)$value);
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw);
    if(!$date || $date->format('Y-m-d\TH:i')!==$raw) json_error('Enter a valid '.$label.'.',422);
    return $date->format('Y-m-d H:i:s');
}
function ewb_date($value,string $label): ?string {
    $raw=trim((string)$value);if($raw==='')return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$raw);
    if(!$d || $d->format('Y-m-d')!==$raw) json_error('Enter a valid '.$label.'.',422);
    return $raw;
}
function ewb_fields(array $data): array {
    $number=ewb_string($data,'eway_bill_no',12,true);
    if(!preg_match('/^[0-9]{12}$/D',$number))json_error('Official E-Way Bill number must contain exactly 12 digits.',422,['eway_bill_no'=>'Enter the 12-digit number from the government portal.']);
    $generated=ewb_datetime($data['generated_at']??'','generation date/time');
    $valid=ewb_datetime($data['valid_until']??'','valid-until date/time');
    if($valid<=$generated)json_error('E-Way Bill validity must be later than the generation time.',422,['valid_until'=>'Must be after generation.']);
    $mode=(int)($data['transport_mode']??0);
    if(!in_array($mode,[1,2,3,4],true))json_error('Select a valid Transport Mode.',422,['transport_mode'=>'Required.']);
    $vehicle=strtoupper(ewb_string($data,'vehicle_no',20));
    $transporterId=strtoupper(ewb_string($data,'transporter_id',20));
    if($transporterId!=='' && !preg_match('/^[A-Z0-9]{2,20}$/D',$transporterId))json_error('Invalid Transporter ID.',422,['transporter_id'=>'Use letters and digits only.']);
    if($vehicle!=='' && !preg_match('/^[A-Z0-9\- ]{4,20}$/D',$vehicle)) json_error('Invalid Vehicle Number.',422,['vehicle_no'=>'Enter a valid vehicle number.']);
    if($mode===1 && $vehicle==='' && $transporterId==='')json_error('Enter Vehicle Number or Transporter ID for Road transport.',422,['vehicle_no'=>'Vehicle or transporter required.']);
    $doc=ewb_string($data,'transport_doc_no',60);
    $docDate=ewb_date($data['transport_doc_date']??'','Transport Document Date');
    if($mode!==1 && ($doc==='' || $docDate===null))json_error('Transport document number and date are required for Rail/Air/Ship.',422,['transport_doc_no'=>'Required for this mode.']);
    $distance=filter_var($data['distance_km']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99999]]);
    if($distance===false)json_error('Distance must be a positive number of kilometres.',422,['distance_km'=>'Enter 1–99999 km.']);
    $vehicleType=(int)($data['vehicle_type']??1);
    if(!in_array($vehicleType,[1,2],true))json_error('Invalid Vehicle Type.',422);
    $fields=[
      'eway_bill_no'=>$number,'generated_at'=>$generated,'valid_until'=>$valid,'transport_mode'=>$mode,
      'transporter_name'=>ewb_string($data,'transporter_name',160), 'transporter_id'=>$transporterId,
      'vehicle_no'=>$vehicle,'vehicle_type'=>$vehicleType,'transport_doc_no'=>$doc,
      'transport_doc_date'=>$docDate,'distance_km'=>$distance,
      'dispatch_from'=>ewb_string($data,'dispatch_from',500,true),
      'dispatch_state_code'=>ewb_string($data,'dispatch_state_code',2,true),
      'dispatch_pincode'=>ewb_string($data,'dispatch_pincode',6,true),
      'ship_to'=>ewb_string($data,'ship_to',500,true),
      'ship_state_code'=>ewb_string($data,'ship_state_code',2,true),
      'ship_pincode'=>ewb_string($data,'ship_pincode',6,true),
      'notes'=>ewb_string($data,'notes',1000)
    ];
    foreach(['dispatch_state_code','ship_state_code'] as $key){if(!preg_match('/^[0-9]{2}$/D',$fields[$key]))json_error('Enter the correct two-digit GST State Code.',422,[$key=>'Two digits required.']);}
    foreach(['dispatch_pincode','ship_pincode'] as $key){if(!preg_match('/^[1-9][0-9]{5}$/D',$fields[$key]))json_error('Enter a valid six-digit PIN code.',422,[$key=>'Invalid PIN.']);}
    return $fields;
}

try {
    [$user,$branch,$menu,$actions]=ewb_context();
    $pdo=db();$method=request_method();
    $action=trim((string)($_GET['action']??''));
    if($method==='GET') {
        ewb_need($actions,1);
        if($action==='capabilities')json_success('Permissions loaded.',['permissions'=>[
          'view'=>true,'create'=>in_array(2,$actions,true),'edit'=>in_array(3,$actions,true),
          'print'=>in_array(9,$actions,true),'cancel'=>in_array(14,$actions,true)],
          'allowed_actions'=>$actions]);
        if($action==='invoice') {
            $id=ewb_ref($_GET['ref']??'','sales_invoice');$invoice=ewb_invoice($pdo,$branch,$id);
            $existing=ewb_row($pdo,'SELECT id FROM eway_bills WHERE branch_id=? AND sales_invoice_id=?',[$branch,$id]);
            
            $invoice['dispatch_from_default']=trim(implode(', ',array_filter([
                app_setting('address_line_1','',$branch),app_setting('address_line_2','',$branch),
                app_setting('city','',$branch),app_setting('state','',$branch)])));
            $invoice['dispatch_pin_default']=(string)app_setting('pincode','',$branch);
            json_success('Sales invoice loaded.',['invoice'=>$invoice,'invoice_ref'=>encryptReference('sales_invoice',$id),
              'existing_ref'=>$existing?encryptReference('eway_bill',(int)$existing['id']):null,
              'items'=>ewb_detail_items($pdo,$id)]);
        }
        if($action==='show') {
            $rec=ewb_get($pdo,$branch,ewb_ref($_GET['ref']??'','eway_bill'));
            json_success('E-Way Bill loaded.',['record'=>$rec,'items'=>ewb_detail_items($pdo,(int)$rec['sales_invoice_id']),
              'permissions'=>['edit'=>in_array(3,$actions,true),'print'=>in_array(9,$actions,true),'cancel'=>in_array(14,$actions,true)]]);
        }
        if($action==='invoice_options'){
            $query=trim((string)($_GET['q']??''));$query=substr($query,0,100);
            $filter=$query!==''?' AND (s.document_no LIKE ? OR s.customer_name LIKE ?)':'';
            $stmt=$pdo->prepare('SELECT s.id,s.document_no,s.document_date,s.customer_name,s.grand_total
              FROM sales_invoices s WHERE s.branch_id=? AND s.status=2 AND s.document_type IN (4,5)
              AND NOT EXISTS(SELECT 1 FROM eway_bills e WHERE e.sales_invoice_id=s.id)'.$filter.'
              ORDER BY s.document_date DESC,s.id DESC LIMIT 150');
            $stmt->execute($query!==''?[$branch,'%'.$query.'%','%'.$query.'%']:[$branch]);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach($rows as &$r){$r['ref']=encryptReference('sales_invoice',(int)$r['id']);unset($r['id']);}unset($r);
            json_success('Invoices loaded.',['invoices'=>$rows]);
        }
        if($action==='list'){
            $draw=max(0,(int)($_GET['draw']??1));$start=max(0,(int)($_GET['start']??0));
            $requestedLength=(int)($_GET['length']??10);
            if($requestedLength>1000 && !array_intersect([5,6,7,8,9],$actions))json_error('Export permission is required.',403);
            $length=min(10000,max(1,$requestedLength));
            $q=trim((string)($_GET['search']['value']??$_GET['q']??''));$q=substr($q,0,100);
            $status=trim((string)($_GET['status']??''));$where=['e.branch_id=?'];$args=[$branch];
            if($q!==''){$where[]='(e.eway_bill_no LIKE ? OR s.document_no LIKE ? OR s.customer_name LIKE ? OR e.vehicle_no LIKE ?)';for($i=0;$i<4;$i++)$args[]='%'.$q.'%';}
            if($status==='1'||$status==='2'){$where[]='e.status=?';$args[]=(int)$status;}
            $whereSql=implode(' AND ',$where);
            $stmt=$pdo->prepare('SELECT COUNT(*) FROM eway_bills WHERE branch_id=?');$stmt->execute([$branch]);$total=(int)$stmt->fetchColumn();
            $stmt=$pdo->prepare('SELECT COUNT(*) FROM eway_bills e JOIN sales_invoices s ON s.id=e.sales_invoice_id AND s.branch_id=e.branch_id WHERE '.$whereSql);$stmt->execute($args);$filtered=(int)$stmt->fetchColumn();
            $query='SELECT e.id,e.eway_bill_no,e.generated_at,e.valid_until,e.status,e.transport_mode,e.vehicle_no,e.distance_km,
                s.document_no,s.document_date,s.customer_name,s.grand_total
                FROM eway_bills e JOIN sales_invoices s ON s.id=e.sales_invoice_id AND s.branch_id=e.branch_id
                WHERE '.$whereSql.' ORDER BY e.id DESC LIMIT '.$length.' OFFSET '.$start;
            $stmt=$pdo->prepare($query);$stmt->execute($args);$records=$stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach($records as &$r){$r['ref']=encryptReference('eway_bill',(int)$r['id']);$r['invoice_ref']=null;
                $r['display_status']=(int)$r['status']===2?'Cancelled':(strtotime($r['valid_until'])<time()?'Expired':'Active');unset($r['id']);}unset($r);
            json_success('E-Way Bills loaded.',['datatable'=>['draw'=>$draw,'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$records],
              'allowed_actions'=>$actions,'permissions'=>['create'=>in_array(2,$actions,true),'edit'=>in_array(3,$actions,true),
                'print'=>in_array(9,$actions,true),'cancel'=>in_array(14,$actions,true)]]);
        }
        json_error('Unknown E-Way Bill action.',404);
    }
    if($method!=='POST')json_error('Method not allowed.',405);
    $data=ewb_data();$action=trim((string)($data['action']??''));
    if($action==='save'){
        $existingRef=trim((string)($data['ref']??''));$editing=$existingRef!=='';
        ewb_need($actions,$editing?3:2);
        $values=ewb_fields($data);
        $pdo->beginTransaction();
        try {
            if($editing){
                $id=ewb_ref($existingRef,'eway_bill');
                $row=ewb_row($pdo,'SELECT * FROM eway_bills WHERE id=? AND branch_id=? FOR UPDATE',[$id,$branch]);
                if(!$row)json_error('E-Way Bill not found.',404);
                if((int)$row['status']!==1)json_error('Cancelled E-Way Bills cannot be edited.',422);
                $invoiceId=(int)$row['sales_invoice_id'];
                ewb_invoice($pdo,$branch,$invoiceId,true);
                // Never change linked invoice during edit.
            }else{
                $invoiceId=ewb_ref($data['invoice_ref']??'','sales_invoice');
                ewb_invoice($pdo,$branch,$invoiceId,true);
                if(ewb_row($pdo,'SELECT id FROM eway_bills WHERE sales_invoice_id=?',[$invoiceId]))json_error('This invoice already has an E-Way Bill record.',409);
            }
            if($editing){
                $assign=[];$params=[];
                foreach($values as $k=>$v){$assign[]='`'.$k.'`=?';$params[]=$v===''?null:$v;}
                $assign[]='updated_by=?';$params[]=(int)$user['id'];$params[]=$id;$params[]=$branch;
                $stmt=$pdo->prepare('UPDATE eway_bills SET '.implode(',',$assign).' WHERE id=? AND branch_id=? AND status=1');$stmt->execute($params);
            }else{
                $columns=array_keys($values);
                $sql='INSERT INTO eway_bills (`branch_id`,`sales_invoice_id`,'.implode(',',array_map(static fn($k)=>'`'.$k.'`',$columns)).',`created_by`) VALUES (?,?,'.implode(',',array_fill(0,count($values),'?')).',?)';
                $stmt=$pdo->prepare($sql);$stmt->execute(array_merge([$branch,$invoiceId],array_map(static fn($v)=>$v===''?null:$v,array_values($values)),[(int)$user['id']]));
                $id=(int)$pdo->lastInsertId();
            }
            audit_log((int)$user['id'],$editing?3:2,['company_id'=>$user['company_id']??null,'branch_id'=>$branch,'menu_id'=>$menu['id'],'record_id'=>$id,
              'new_data'=>['eway_bill_no'=>$values['eway_bill_no'],'sales_invoice_id'=>$invoiceId,'manual'=>true]]);
            $pdo->commit();
            json_success($editing?'E-Way Bill updated.':'E-Way Bill saved.',['ref'=>encryptReference('eway_bill',$id)]);
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($e instanceof PDOException && $e->getCode()==='23000')json_error('E-Way Bill number or Sales Invoice is already registered.',409);throw $e;}
    }
    if($action==='cancel'){
        ewb_need($actions,14);$id=ewb_ref($data['ref']??'','eway_bill');$reason=ewb_string($data,'cancel_reason',500,true);
        $pdo->beginTransaction();
        try{
            $r=ewb_row($pdo,'SELECT id,status FROM eway_bills WHERE id=? AND branch_id=? FOR UPDATE',[$id,$branch]);
            if(!$r)json_error('E-Way Bill not found.',404);
            if((int)$r['status']!==1)json_error('E-Way Bill is already cancelled.',422);
            $stmt=$pdo->prepare('UPDATE eway_bills SET status=2,cancel_reason=?,cancelled_at=NOW(),updated_by=? WHERE id=? AND branch_id=?');
            $stmt->execute([$reason,(int)$user['id'],$id,$branch]);
            audit_log((int)$user['id'],14,['company_id'=>$user['company_id']??null,'branch_id'=>$branch,'menu_id'=>$menu['id'],'record_id'=>$id,'new_data'=>['action'=>'manual_cancel','reason'=>$reason]]);
            $pdo->commit();json_success('ERP E-Way Bill record marked cancelled. Also cancel it separately on the government portal when applicable.');
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    json_error('Unknown operation.',404);
}catch(Throwable $e){error_log('E-Way Bill API: '.$e->getMessage());json_error('Unable to process E-Way Bill. Check server logs.',500);}
