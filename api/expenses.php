<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

function tenant_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('This module is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id,b.company_id,b.branch_name,b.state_code,c.company_name
         FROM branches b
         INNER JOIN companies c ON c.id=b.company_id
         WHERE b.id=:branch_id AND b.status=1 AND c.status=1
         LIMIT 1'
    );
    $stmt->execute([':branch_id'=>$branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Your assigned branch is invalid or inactive.', 403);
    }

    return [
        'branch_id'=>(int)$row['branch_id'],
        'company_id'=>(int)$row['company_id'],
        'branch_name'=>(string)$row['branch_name'],
        'state_code'=>(string)($row['state_code'] ?? ''),
        'company_name'=>(string)$row['company_name'],
    ];
}

function expense_ref_id($value):int{
    try{return decryptReference(trim((string)$value),'expense');}catch(Throwable $e){json_error('Invalid Expense reference.',422);}return 0;
}
function expense_no(int $branchId):string{
    $s=db()->prepare("SELECT expense_no FROM expenses WHERE branch_id=:b AND expense_no REGEXP '^EXP[0-9]+$' ORDER BY CAST(SUBSTRING(expense_no,4) AS UNSIGNED) DESC LIMIT 1");
    $s->execute([':b'=>$branchId]);$last=(string)($s->fetchColumn()?:'');$n=1;if($last!==''&&preg_match('/^EXP([0-9]+)$/i',$last,$m))$n=((int)$m[1])+1;return 'EXP'.str_pad((string)$n,4,'0',STR_PAD_LEFT);
}
function expense_categories(int $companyId,bool $all=false):array{
    $sql='SELECT id,category_code,category_name,status FROM expense_categories WHERE company_id=:c';if(!$all)$sql.=' AND status=1';$sql.=' ORDER BY category_name';
    $s=db()->prepare($sql);$s->execute([':c'=>$companyId]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);foreach($rows as &$r){$r['id']=(int)$r['id'];$r['status']=(int)$r['status'];}unset($r);return$rows;
}
function expense_record(int $branchId,int $id):array{
    $s=db()->prepare(
        'SELECT e.id,e.expense_no,e.expense_category_id,c.category_code,c.category_name,
                e.expense_date,e.payee_name,e.invoice_no,e.invoice_date,e.payee_gstin,e.payee_state_code,
                e.description,e.tax_mode,e.gst_rate,e.taxable_amount,e.cgst_amount,e.sgst_amount,
                e.igst_amount,e.total_amount,e.posting_status,e.status,e.created_at,e.updated_at
         FROM expenses e
         INNER JOIN expense_categories c ON c.id=e.expense_category_id
         WHERE e.id=:id AND e.branch_id=:b LIMIT 1'
    );$s->execute([':id'=>$id,':b'=>$branchId]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)json_error('Expense not found.',404);
    $r['ref']=encryptReference('expense',(int)$r['id']);unset($r['id']);
    foreach(['expense_category_id','tax_mode','posting_status','status'] as $k)$r[$k]=(int)$r[$k];
    foreach(['gst_rate','taxable_amount','cgst_amount','sgst_amount','igst_amount','total_amount'] as $k)$r[$k]=(float)$r[$k];
    return$r;
}
function valid_date($v,bool $required=false):?string{
    $v=trim((string)$v);if($v==='')return$required?null:null;if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v))return null;return$v;
}
function clean_expense(array $d,array $ctx):array{
    $e=[];$category=(int)($d['expense_category_id']??0);$date=valid_date($d['expense_date']??'',true);$payee=preg_replace('/\s+/',' ',trim((string)($d['payee_name']??'')));
    $invoiceNo=trim((string)($d['invoice_no']??''));$invoiceDate=valid_date($d['invoice_date']??'',false);$gstin=strtoupper(trim((string)($d['payee_gstin']??'')));$state=preg_replace('/\D/','',trim((string)($d['payee_state_code']??'')));
    $desc=trim((string)($d['description']??''));$taxMode=(int)($d['tax_mode']??0);$gstRate=is_numeric($d['gst_rate']??0)?round((float)$d['gst_rate'],2):-1;$taxable=is_numeric($d['taxable_amount']??'')?round((float)$d['taxable_amount'],2):-1;
    $posting=(int)($d['posting_status']??0);$status=normalize_status($d['status']??1);
    if($category<1)$e['expense_category_id']='Expense Category is required.';
    if(!$date)$e['expense_date']='Valid Expense Date is required.';
    if($payee===''||mb_strlen($payee)>150)$e['payee_name']='Payee Name is required and must be within 150 characters.';
    if($taxable<0)$e['taxable_amount']='Expense Amount must be zero or greater.';
    if(!in_array($taxMode,[0,1],true))$e['tax_mode']='Select GST or Non-GST.';
    if($gstRate<0||$gstRate>100)$e['gst_rate']='GST Rate must be between 0 and 100.';
    if(!in_array($posting,[0,1],true))$e['posting_status']='Invalid posting status.';
    $s=db()->prepare('SELECT id,status FROM expense_categories WHERE id=:id AND company_id=:c LIMIT 1');$s->execute([':id'=>$category,':c'=>$ctx['company_id']]);$cat=$s->fetch(PDO::FETCH_ASSOC);if(!$cat||(int)$cat['status']!==1)$e['expense_category_id']='Select an active Expense Category.';
    if($e)json_error('Expense validation failed.',422,$e);

    $cgst=$sgst=$igst=0.0;
    if($taxMode===1&&$gstRate>0){
        if($state!=='' && $ctx['state_code']!=='' && $state===$ctx['state_code']){$cgst=round($taxable*($gstRate/2)/100,2);$sgst=round($taxable*($gstRate/2)/100,2);}
        else{$igst=round($taxable*$gstRate/100,2);}
    }
    return [
        'expense_category_id'=>$category,'expense_date'=>$date,'payee_name'=>$payee,
        'invoice_no'=>$invoiceNo!==''?$invoiceNo:null,'invoice_date'=>$invoiceDate,
        'payee_gstin'=>$gstin!==''?$gstin:null,'payee_state_code'=>$state!==''?$state:null,
        'description'=>$desc!==''?$desc:null,'tax_mode'=>$taxMode,'gst_rate'=>$taxMode===1?$gstRate:0,
        'taxable_amount'=>$taxable,'cgst_amount'=>$cgst,'sgst_amount'=>$sgst,'igst_amount'=>$igst,
        'total_amount'=>round($taxable+$cgst+$sgst+$igst,2),'posting_status'=>$posting,'status'=>$status
    ];
}
$method=request_method();

if($method==='GET'&&isset($_GET['options'])){
    $access=require_permission('expense-list.php',ACTION_VIEW);$ctx=tenant_context($access['user']);
    json_success('Expense options loaded.',['next_expense_no'=>expense_no($ctx['branch_id']),'today'=>date('Y-m-d'),'branch'=>$ctx,'categories'=>expense_categories($ctx['company_id']),'allowed_actions'=>$access['actions']]);
}
if($method==='GET'&&isset($_GET['ref'])){
    $access=require_permission('expense-list.php',ACTION_VIEW);$ctx=tenant_context($access['user']);
    json_success('Expense loaded.',['expense'=>expense_record($ctx['branch_id'],expense_ref_id($_GET['ref'])),'branch'=>$ctx,'categories'=>expense_categories($ctx['company_id'],true),'allowed_actions'=>$access['actions']]);
}
if($method==='GET'&&isset($_GET['datatable'])){
    $access=require_permission('expense-list.php',ACTION_VIEW);$ctx=tenant_context($access['user']);$b=$ctx['branch_id'];
    $draw=max(0,(int)($_GET['draw']??0));$start=max(0,(int)($_GET['start']??0));$lr=(int)($_GET['length']??10);$length=$lr<0?100000:max(1,min(100000,$lr));
    $search=trim((string)($_GET['search']['value']??''));$category=($_GET['category_id']??'')===''?null:(int)$_GET['category_id'];$posting=($_GET['posting_status']??'')===''?null:(int)$_GET['posting_status'];
    $where=['e.branch_id=:b'];$p=[':b'=>$b];if($search!==''){$where[]='(e.expense_no LIKE :s OR e.payee_name LIKE :s2 OR COALESCE(e.invoice_no,\'\') LIKE :s3 OR c.category_name LIKE :s4)';$p[':s']=$p[':s2']=$p[':s3']=$p[':s4']='%'.$search.'%';}
    if($category!==null&&$category>0){$where[]='e.expense_category_id=:cat';$p[':cat']=$category;}if(in_array($posting,[0,1],true)){$where[]='e.posting_status=:post';$p[':post']=$posting;}$w=' WHERE '.implode(' AND ',$where);
    $q=db()->prepare('SELECT COUNT(*) FROM expenses WHERE branch_id=:b');$q->execute([':b'=>$b]);$total=(int)$q->fetchColumn();
    $q=db()->prepare('SELECT COUNT(*) FROM expenses e INNER JOIN expense_categories c ON c.id=e.expense_category_id'.$w);$q->execute($p);$filtered=(int)$q->fetchColumn();
    $q=db()->prepare('SELECT COUNT(*) total_count,SUM(e.posting_status=1) posted_count,SUM(e.posting_status=0) draft_count,COALESCE(SUM(e.total_amount),0) total_amount FROM expenses e INNER JOIN expense_categories c ON c.id=e.expense_category_id'.$w);$q->execute($p);$sum=$q->fetch(PDO::FETCH_ASSOC)?:[];
    $q=db()->prepare('SELECT e.id,e.expense_no,e.expense_date,c.category_name,e.payee_name,e.tax_mode,e.total_amount,e.posting_status,e.status FROM expenses e INNER JOIN expense_categories c ON c.id=e.expense_category_id'.$w.' ORDER BY e.expense_date DESC,e.id DESC LIMIT :start,:length');
    foreach($p as $k=>$v)$q->bindValue($k,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);$q->bindValue(':start',$start,PDO::PARAM_INT);$q->bindValue(':length',$length,PDO::PARAM_INT);$q->execute();
    $rows=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){$r['ref']=encryptReference('expense',(int)$r['id']);unset($r['id']);$r['tax_mode']=(int)$r['tax_mode'];$r['total_amount']=(float)$r['total_amount'];$r['posting_status']=(int)$r['posting_status'];$r['status']=(int)$r['status'];$rows[]=$r;}
    json_success('Expenses loaded.',['datatable'=>['draw'=>$draw,'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$rows],
        'summary'=>['total_count'=>(int)($sum['total_count']??0),'posted_count'=>(int)($sum['posted_count']??0),'draft_count'=>(int)($sum['draft_count']??0),'total_amount'=>(float)($sum['total_amount']??0)],
        'categories'=>expense_categories($ctx['company_id']),'allowed_actions'=>$access['actions']]);
}
if($method==='POST'||$method==='PUT'){
    $up=$method==='PUT';$access=require_permission('expense-list.php',$up?ACTION_UPDATE:ACTION_CREATE);$ctx=tenant_context($access['user']);$d=request_data();$id=$up?expense_ref_id($d['ref']??''):0;$old=$up?expense_record($ctx['branch_id'],$id):null;
    if($up && (int)$old['posting_status']===1)json_error('Posted Expense is read-only.',409);
    $x=clean_expense($d,$ctx);$u=(int)$access['user']['id'];
    if($up){
        $sql='UPDATE expenses SET expense_category_id=:expense_category_id,expense_date=:expense_date,payee_name=:payee_name,invoice_no=:invoice_no,invoice_date=:invoice_date,payee_gstin=:payee_gstin,payee_state_code=:payee_state_code,description=:description,tax_mode=:tax_mode,gst_rate=:gst_rate,taxable_amount=:taxable_amount,cgst_amount=:cgst_amount,sgst_amount=:sgst_amount,igst_amount=:igst_amount,total_amount=:total_amount,posting_status=:posting_status,status=:status,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND branch_id=:branch_id';
        $p=[];foreach($x as $k=>$v)$p[':'.$k]=$v;$p[':updated_by']=$u;$p[':id']=$id;$p[':branch_id']=$ctx['branch_id'];db()->prepare($sql)->execute($p);
    }else{
        $x['expense_no']=expense_no($ctx['branch_id']);
        $sql='INSERT INTO expenses(branch_id,module_code,expense_category_id,expense_no,expense_date,payee_name,invoice_no,invoice_date,payee_gstin,payee_state_code,description,tax_mode,gst_rate,taxable_amount,cgst_amount,sgst_amount,igst_amount,total_amount,posting_status,status,created_by,updated_by,created_at,updated_at) VALUES(:branch_id,NULL,:expense_category_id,:expense_no,:expense_date,:payee_name,:invoice_no,:invoice_date,:payee_gstin,:payee_state_code,:description,:tax_mode,:gst_rate,:taxable_amount,:cgst_amount,:sgst_amount,:igst_amount,:total_amount,:posting_status,:status,:created_by,:updated_by,NOW(),NOW())';
        $p=[':branch_id'=>$ctx['branch_id'],':created_by'=>$u,':updated_by'=>$u];foreach($x as $k=>$v)$p[':'.$k]=$v;db()->prepare($sql)->execute($p);$id=(int)db()->lastInsertId();
    }
    $new=expense_record($ctx['branch_id'],$id);audit_log($u,$up?ACTION_UPDATE:ACTION_CREATE,['company_id'=>$ctx['company_id'],'branch_id'=>$ctx['branch_id'],'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old,'new_data'=>$new]);
    json_success($up?'Expense updated successfully.':'Expense created successfully.',['expense'=>$new],$up?200:201);
}
json_error('Unsupported request.',405);
