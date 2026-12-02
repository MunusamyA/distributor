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


function account_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'account');
    } catch (Throwable $e) {
        json_error('Invalid Account reference.', 422);
    }
    return 0;
}

function account_code(int $branchId): string
{
    $stmt = db()->prepare(
        "SELECT account_code FROM accounts
         WHERE branch_id=:branch_id AND account_code REGEXP '^ACC[0-9]+$'
         ORDER BY CAST(SUBSTRING(account_code,4) AS UNSIGNED) DESC LIMIT 1"
    );
    $stmt->execute([':branch_id'=>$branchId]);
    $last=(string)($stmt->fetchColumn() ?: '');
    $n=1;
    if ($last !== '' && preg_match('/^ACC([0-9]+)$/i',$last,$m)) $n=((int)$m[1])+1;
    return 'ACC'.str_pad((string)$n,4,'0',STR_PAD_LEFT);
}

function account_record(int $branchId,int $id): array
{
    $stmt=db()->prepare(
        'SELECT id,branch_id,account_code,account_name,account_type,bank_account_type,
                bank_name,account_number,ifsc_code,upi_id,opening_balance,
                opening_balance_date,is_default_cash,status,created_at,updated_at
         FROM accounts
         WHERE id=:id AND branch_id=:branch_id LIMIT 1'
    );
    $stmt->execute([':id'=>$id,':branch_id'=>$branchId]);
    $r=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$r) json_error('Account not found.',404);
    $r['ref']=encryptReference('account',(int)$r['id']);
    unset($r['id']);
    return $r;
}

function account_clean(array $data): array
{
    $errors=[];
    $name=preg_replace('/\s+/',' ',trim((string)($data['account_name']??'')));
    $type=(int)($data['account_type']??0);
    $bankType=($data['bank_account_type']??'')===''?null:(int)$data['bank_account_type'];
    $bankName=trim((string)($data['bank_name']??''));
    $accountNo=trim((string)($data['account_number']??''));
    $ifsc=strtoupper(preg_replace('/\s+/','',trim((string)($data['ifsc_code']??''))));
    $upi=trim((string)($data['upi_id']??''));
    $opening=(string)($data['opening_balance']??'0');
    $openingDate=trim((string)($data['opening_balance_date']??''));
    $defaultCash=(int)($data['is_default_cash']??0);
    $status=normalize_status($data['status']??1);

    if($name==='' || mb_strlen($name)>150) $errors['account_name']='Account Name is required and must be within 150 characters.';
    if(!in_array($type,[1,2],true)) $errors['account_type']='Select Cash or Bank.';
    if(!is_numeric($opening) || (float)$opening<0) $errors['opening_balance']='Opening Balance must be zero or greater.';
    if($openingDate!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$openingDate)) $errors['opening_balance_date']='Enter a valid date.';

    if($type===2){
        if(!in_array((int)$bankType,[1,2,3],true)) $errors['bank_account_type']='Bank Account Type is required.';
        if($bankName==='') $errors['bank_name']='Bank Name is required.';
        if($accountNo==='') $errors['account_number']='Account Number is required.';
        if($ifsc!=='' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/',$ifsc)) $errors['ifsc_code']='Enter a valid IFSC Code.';
        $defaultCash=0;
    } else {
        $bankType=null;$bankName='';$accountNo='';$ifsc='';$upi='';
        $defaultCash=$defaultCash===1?1:0;
    }

    if($errors) json_error('Account validation failed.',422,$errors);

    return [
        'account_name'=>$name,'account_type'=>$type,'bank_account_type'=>$bankType,
        'bank_name'=>$bankName!==''?$bankName:null,'account_number'=>$accountNo!==''?$accountNo:null,
        'ifsc_code'=>$ifsc!==''?$ifsc:null,'upi_id'=>$upi!==''?$upi:null,
        'opening_balance'=>round((float)$opening,2),
        'opening_balance_date'=>$openingDate!==''?$openingDate:null,
        'is_default_cash'=>$defaultCash,'status'=>$status,
    ];
}

function account_unique(int $branchId,string $name,int $exclude=0): void
{
    $sql='SELECT id FROM accounts WHERE branch_id=:branch_id AND LOWER(account_name)=LOWER(:name)';
    $p=[':branch_id'=>$branchId,':name'=>$name];
    if($exclude>0){$sql.=' AND id<>:id';$p[':id']=$exclude;}
    $sql.=' LIMIT 1';
    $s=db()->prepare($sql);$s->execute($p);
    if($s->fetchColumn()) json_error('Account Name already exists.',409,['account_name'=>'This Account Name is already in use.']);
}

$method=request_method();

if($method==='GET' && isset($_GET['options'])){
    $access=require_permission('account-list.php',ACTION_VIEW);
    $ctx=tenant_context($access['user']);
    json_success('Account options loaded.',[
        'next_account_code'=>account_code($ctx['branch_id']),
        'allowed_actions'=>$access['actions']
    ]);
}

if($method==='GET' && isset($_GET['ref'])){
    $access=require_permission('account-list.php',ACTION_VIEW);
    $ctx=tenant_context($access['user']);
    json_success('Account loaded.',[
        'account'=>account_record($ctx['branch_id'],account_ref_id($_GET['ref'])),
        'allowed_actions'=>$access['actions']
    ]);
}

if($method==='GET' && isset($_GET['datatable'])){
    $access=require_permission('account-list.php',ACTION_VIEW);
    $ctx=tenant_context($access['user']);$branchId=$ctx['branch_id'];
    $draw=max(0,(int)($_GET['draw']??0));
    $start=max(0,(int)($_GET['start']??0));
    $lengthRaw=(int)($_GET['length']??10);
    $length=$lengthRaw<0?100000:max(1,min(100000,$lengthRaw));
    $search=trim((string)($_GET['search']['value']??''));
    $type=($_GET['account_type']??'')===''?null:(int)$_GET['account_type'];
    $status=($_GET['status']??'')===''?null:normalize_status($_GET['status']);

    $where=['branch_id=:branch_id'];$p=[':branch_id'=>$branchId];
    if($search!==''){
        $where[]='(account_code LIKE :s OR account_name LIKE :s2 OR COALESCE(bank_name,\'\') LIKE :s3 OR COALESCE(account_number,\'\') LIKE :s4)';
        foreach([':s',':s2',':s3',':s4'] as $k)$p[$k]='%'.$search.'%';
    }
    if(in_array($type,[1,2],true)){$where[]='account_type=:type';$p[':type']=$type;}
    if($status!==null){$where[]='status=:status';$p[':status']=$status;}
    $w=' WHERE '.implode(' AND ',$where);

    $s=db()->prepare('SELECT COUNT(*) FROM accounts WHERE branch_id=:branch_id');
    $s->execute([':branch_id'=>$branchId]);$total=(int)$s->fetchColumn();
    $s=db()->prepare('SELECT COUNT(*) FROM accounts'.$w);$s->execute($p);$filtered=(int)$s->fetchColumn();
    $s=db()->prepare(
        'SELECT COUNT(*) total_accounts,
                SUM(account_type=1) cash_accounts,
                SUM(account_type=2) bank_accounts,
                COALESCE(SUM(opening_balance),0) opening_balance
         FROM accounts'.$w
    );$s->execute($p);$summary=$s->fetch(PDO::FETCH_ASSOC)?:[];

    $sql='SELECT id,account_code,account_name,account_type,bank_account_type,bank_name,
                 account_number,opening_balance,status
          FROM accounts'.$w.' ORDER BY id DESC LIMIT :start,:length';
    $s=db()->prepare($sql);
    foreach($p as $k=>$v)$s->bindValue($k,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
    $s->bindValue(':start',$start,PDO::PARAM_INT);$s->bindValue(':length',$length,PDO::PARAM_INT);$s->execute();
    $rows=[];
    foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r){
        $r['ref']=encryptReference('account',(int)$r['id']);unset($r['id']);
        $r['account_type']=(int)$r['account_type'];
        $r['bank_account_type']=$r['bank_account_type']===null?null:(int)$r['bank_account_type'];
        $r['opening_balance']=(float)$r['opening_balance'];$r['status']=(int)$r['status'];
        $rows[]=$r;
    }

    json_success('Accounts loaded.',[
        'datatable'=>['draw'=>$draw,'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$rows],
        'summary'=>[
            'total_accounts'=>(int)($summary['total_accounts']??0),
            'cash_accounts'=>(int)($summary['cash_accounts']??0),
            'bank_accounts'=>(int)($summary['bank_accounts']??0),
            'opening_balance'=>(float)($summary['opening_balance']??0)
        ],
        'allowed_actions'=>$access['actions']
    ]);
}

if($method==='PATCH'){
    $data=request_data();
    $status=normalize_status($data['status']??1);
    $access=require_permission('account-list.php',$status===1?ACTION_ACTIVATE:ACTION_DEACTIVATE);
    $ctx=tenant_context($access['user']);
    $id=account_ref_id($data['ref']??'');
    $old=account_record($ctx['branch_id'],$id);
    db()->prepare('UPDATE accounts SET status=:status,updated_at=NOW() WHERE id=:id AND branch_id=:branch_id')
        ->execute([':status'=>$status,':id'=>$id,':branch_id'=>$ctx['branch_id']]);
    audit_log((int)$access['user']['id'],$status===1?ACTION_ACTIVATE:ACTION_DEACTIVATE,[
        'company_id'=>$ctx['company_id'],'branch_id'=>$ctx['branch_id'],
        'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old
    ]);
    json_success($status===1?'Account activated.':'Account deactivated.');
}

if($method==='POST' || $method==='PUT'){
    $isUpdate=$method==='PUT';
    $access=require_permission('account-list.php',$isUpdate?ACTION_UPDATE:ACTION_CREATE);
    $ctx=tenant_context($access['user']);$data=request_data();
    $id=$isUpdate?account_ref_id($data['ref']??''):0;
    $old=$isUpdate?account_record($ctx['branch_id'],$id):null;
    $clean=account_clean($data);
    account_unique($ctx['branch_id'],$clean['account_name'],$id);

    $pdo=db();$pdo->beginTransaction();
    try{
        if($clean['account_type']===1 && $clean['is_default_cash']===1){
            $sql='UPDATE accounts SET is_default_cash=0 WHERE branch_id=:branch_id AND account_type=1';
            $p=[':branch_id'=>$ctx['branch_id']];
            if($id>0){$sql.=' AND id<>:id';$p[':id']=$id;}
            $pdo->prepare($sql)->execute($p);
        }

        if($isUpdate){
            $sql='UPDATE accounts SET account_name=:account_name,account_type=:account_type,
                  bank_account_type=:bank_account_type,bank_name=:bank_name,account_number=:account_number,
                  ifsc_code=:ifsc_code,upi_id=:upi_id,opening_balance=:opening_balance,
                  opening_balance_date=:opening_balance_date,is_default_cash=:is_default_cash,
                  status=:status,updated_at=NOW()
                  WHERE id=:id AND branch_id=:branch_id';
            $p=$clean+[':id'=>$id,':branch_id'=>$ctx['branch_id']];
            $bound=[];
            foreach($clean as $k=>$v)$bound[':'.$k]=$v;
            $bound[':id']=$id;$bound[':branch_id']=$ctx['branch_id'];
            $pdo->prepare($sql)->execute($bound);
        }else{
            $code=account_code($ctx['branch_id']);
            $sql='INSERT INTO accounts
                 (branch_id,account_code,account_name,account_type,bank_account_type,bank_name,
                  account_number,ifsc_code,upi_id,opening_balance,opening_balance_date,is_default_cash,
                  status,created_by,created_at,updated_at)
                 VALUES
                 (:branch_id,:account_code,:account_name,:account_type,:bank_account_type,:bank_name,
                  :account_number,:ifsc_code,:upi_id,:opening_balance,:opening_balance_date,:is_default_cash,
                  :status,:created_by,NOW(),NOW())';
            $bound=[':branch_id'=>$ctx['branch_id'],':account_code'=>$code,':created_by'=>(int)$access['user']['id']];
            foreach($clean as $k=>$v)$bound[':'.$k]=$v;
            $pdo->prepare($sql)->execute($bound);$id=(int)$pdo->lastInsertId();
        }

        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }

    $new=account_record($ctx['branch_id'],$id);
    audit_log((int)$access['user']['id'],$isUpdate?ACTION_UPDATE:ACTION_CREATE,[
        'company_id'=>$ctx['company_id'],'branch_id'=>$ctx['branch_id'],
        'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old,'new_data'=>$new
    ]);
    json_success($isUpdate?'Account updated successfully.':'Account created successfully.',['account'=>$new],$isUpdate?200:201);
}

json_error('Unsupported request.',405);
