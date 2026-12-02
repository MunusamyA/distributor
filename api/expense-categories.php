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

function category_code(int $companyId): string{
    $s=db()->prepare("SELECT category_code FROM expense_categories WHERE company_id=:c AND category_code REGEXP '^EXC[0-9]+$' ORDER BY CAST(SUBSTRING(category_code,4) AS UNSIGNED) DESC LIMIT 1");
    $s->execute([':c'=>$companyId]);$last=(string)($s->fetchColumn()?:'');$n=1;if($last!==''&&preg_match('/^EXC([0-9]+)$/i',$last,$m))$n=((int)$m[1])+1;return 'EXC'.str_pad((string)$n,4,'0',STR_PAD_LEFT);
}
function category_record(int $companyId,int $id):array{
    $s=db()->prepare('SELECT id,company_id,category_code,category_name,description,status,created_at,updated_at FROM expense_categories WHERE id=:id AND company_id=:c LIMIT 1');
    $s->execute([':id'=>$id,':c'=>$companyId]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)json_error('Expense Category not found.',404);$r['id']=(int)$r['id'];$r['status']=(int)$r['status'];return$r;
}
function clean_category(array $d):array{
    $name=preg_replace('/\s+/',' ',trim((string)($d['category_name']??'')));$desc=trim((string)($d['description']??''));$e=[];
    if($name===''||mb_strlen($name)>120)$e['category_name']='Category Name is required and must be within 120 characters.';
    if(mb_strlen($desc)>255)$e['description']='Description must be within 255 characters.';
    if($e)json_error('Expense Category validation failed.',422,$e);return[$name,$desc!==''?$desc:null];
}
function unique_category(int $companyId,string $name,int $exclude=0):void{
    $sql='SELECT id FROM expense_categories WHERE company_id=:c AND LOWER(category_name)=LOWER(:n)';$p=[':c'=>$companyId,':n'=>$name];
    if($exclude>0){$sql.=' AND id<>:id';$p[':id']=$exclude;}$sql.=' LIMIT 1';$s=db()->prepare($sql);$s->execute($p);if($s->fetchColumn())json_error('Expense Category already exists.',409,['category_name'=>'This Category Name is already in use.']);
}
$method=request_method();$access=require_permission('expense-category.php',ACTION_VIEW);$ctx=tenant_context($access['user']);$c=$ctx['company_id'];

if($method==='GET'&&isset($_GET['options']))json_success('Expense Category options loaded.',['next_code'=>category_code($c),'allowed_actions'=>$access['actions']]);
if($method==='GET'&&isset($_GET['id']))json_success('Expense Category loaded.',['record'=>category_record($c,positive_id($_GET['id'])),'allowed_actions'=>$access['actions']]);

if($method==='GET'&&isset($_GET['datatable'])){
    $draw=max(0,(int)($_GET['draw']??0));$start=max(0,(int)($_GET['start']??0));$lr=(int)($_GET['length']??10);$length=$lr<0?100000:max(1,min(100000,$lr));
    $search=trim((string)($_GET['search']['value']??''));$status=($_GET['status']??'')===''?null:normalize_status($_GET['status']);
    $where=['company_id=:c'];$p=[':c'=>$c];if($search!==''){$where[]='(category_code LIKE :s OR category_name LIKE :s2 OR COALESCE(description,\'\') LIKE :s3)';$p[':s']=$p[':s2']=$p[':s3']='%'.$search.'%';}
    if($status!==null){$where[]='status=:status';$p[':status']=$status;}$w=' WHERE '.implode(' AND ',$where);
    $s=db()->prepare('SELECT COUNT(*) FROM expense_categories WHERE company_id=:c');$s->execute([':c'=>$c]);$total=(int)$s->fetchColumn();
    $s=db()->prepare('SELECT COUNT(*) FROM expense_categories'.$w);$s->execute($p);$filtered=(int)$s->fetchColumn();
    $s=db()->prepare('SELECT COUNT(*) total_count,SUM(status=1) active_count,SUM(status=0) inactive_count FROM expense_categories'.$w);$s->execute($p);$sum=$s->fetch(PDO::FETCH_ASSOC)?:[];
    $s=db()->prepare('SELECT id,category_code,category_name,description,status FROM expense_categories'.$w.' ORDER BY category_name LIMIT :start,:length');
    foreach($p as $k=>$v)$s->bindValue($k,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);$s->bindValue(':start',$start,PDO::PARAM_INT);$s->bindValue(':length',$length,PDO::PARAM_INT);$s->execute();
    $rows=$s->fetchAll(PDO::FETCH_ASSOC);foreach($rows as &$r){$r['id']=(int)$r['id'];$r['status']=(int)$r['status'];}unset($r);
    json_success('Expense Categories loaded.',['datatable'=>['draw'=>$draw,'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$rows],
        'summary'=>['total_count'=>(int)($sum['total_count']??0),'active_count'=>(int)($sum['active_count']??0),'inactive_count'=>(int)($sum['inactive_count']??0)],
        'allowed_actions'=>$access['actions']]);
}
if($method==='POST'||$method==='PUT'){
    $up=$method==='PUT';$access=require_permission('expense-category.php',$up?ACTION_UPDATE:ACTION_CREATE);$ctx=tenant_context($access['user']);$c=$ctx['company_id'];$d=request_data();$id=$up?positive_id($d['id']??0):0;$old=$up?category_record($c,$id):null;[$name,$desc]=clean_category($d);$status=normalize_status($d['status']??1);unique_category($c,$name,$id);
    if($up){db()->prepare('UPDATE expense_categories SET category_name=:n,description=:d,status=:status,updated_by=:u,updated_at=NOW() WHERE id=:id AND company_id=:c')->execute([':n'=>$name,':d'=>$desc,':status'=>$status,':u'=>(int)$access['user']['id'],':id'=>$id,':c'=>$c]);}
    else{$code=category_code($c);db()->prepare('INSERT INTO expense_categories(company_id,module_code,category_code,category_name,description,status,created_by,updated_by,created_at,updated_at) VALUES(:c,NULL,:code,:n,:d,:status,:u,:u,NOW(),NOW())')->execute([':c'=>$c,':code'=>$code,':n'=>$name,':d'=>$desc,':status'=>$status,':u'=>(int)$access['user']['id']]);$id=(int)db()->lastInsertId();}
    $new=category_record($c,$id);audit_log((int)$access['user']['id'],$up?ACTION_UPDATE:ACTION_CREATE,['company_id'=>$c,'branch_id'=>$ctx['branch_id'],'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old,'new_data'=>$new]);
    json_success($up?'Expense Category updated.':'Expense Category created.',['record'=>$new],$up?200:201);
}
if($method==='PATCH'){
    $d=request_data();$status=normalize_status($d['status']??1);$access=require_permission('expense-category.php',$status===1?ACTION_ACTIVATE:ACTION_DEACTIVATE);$ctx=tenant_context($access['user']);$c=$ctx['company_id'];$id=positive_id($d['id']??0);$old=category_record($c,$id);
    db()->prepare('UPDATE expense_categories SET status=:status,updated_by=:u,updated_at=NOW() WHERE id=:id AND company_id=:c')->execute([':status'=>$status,':u'=>(int)$access['user']['id'],':id'=>$id,':c'=>$c]);
    audit_log((int)$access['user']['id'],$status===1?ACTION_ACTIVATE:ACTION_DEACTIVATE,['company_id'=>$c,'branch_id'=>$ctx['branch_id'],'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old]);
    json_success($status===1?'Expense Category activated.':'Expense Category deactivated.');
}
json_error('Unsupported request.',405);
