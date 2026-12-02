<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';


function tenant_context(array $user, array $data = []): array
{
    // Platform administrators must explicitly choose the target branch.
    // Tenant users can only ever operate in their own session branch.
    $platform = (int)($user['role_type'] ?? 0) === 2;
    $requestedBranch = $data['branch_id'] ?? ($_GET['branch_id'] ?? null);
    if ($platform) {
        if (!is_scalar($requestedBranch) || !ctype_digit((string)$requestedBranch) || (int)$requestedBranch < 1) {
            json_error('Select a branch before creating a Distribution Line.', 422);
        }
        $branchId = (int)$requestedBranch;
    } else {
        $branchId = (int)($user['branch_id'] ?? 0);
        if ($requestedBranch !== null && (int)$requestedBranch !== $branchId) {
            json_error('You cannot create a Line in another branch.', 403);
        }
    }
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


/**
 * Line Master access: branch administrators see their branch's lines;
 * platform users see only the branch validated by tenant_context(); staff
 * see only their assigned line from Employee Master. No assignment => deny.
 * Inactive lines remain visible to authorized users for status management.
 */
function el_scope_sql(array $user, int $branchId, string $column): string
{
    if ($column !== 'business_lines.id') {
        throw new LogicException('Invalid line scope column.');
    }
    $role = (int)($user['role_type'] ?? 0);
    $userId = (int)($user['id'] ?? 0);
    if ($branchId < 1 || $userId < 1) return '1=0';
    if ($role === 2) return '1=1'; // Explicit branch validated by tenant_context().
    if ((int)($user['branch_id'] ?? 0) !== $branchId) return '1=0';
    if ($role === 1) return '1=1';
    if ($role !== 3) return '1=0';

    return 'EXISTS (SELECT 1 FROM employees el'
        . ' WHERE el.user_id=' . $userId
        . ' AND el.branch_id=' . $branchId
        . ' AND el.status=1 AND el.line_id=' . $column . ')';
}

function el_can_access(PDO $pdo, array $user, int $branchId, int $lineId): bool
{
    if ($lineId < 1) return false;
    $stmt = $pdo->prepare('SELECT 1 FROM business_lines'
        . ' WHERE branch_id=:branch AND id=:line AND '
        . el_scope_sql($user, $branchId, 'business_lines.id') . ' LIMIT 1');
    $stmt->execute([':branch'=>$branchId, ':line'=>$lineId]);
    return (bool)$stmt->fetchColumn();
}


function next_code(int $scopeId): string
{
    $stmt=db()->prepare(
        "SELECT line_code FROM business_lines
         WHERE branch_id=:scope AND line_code REGEXP '^LIN[0-9]+$'
         ORDER BY CAST(SUBSTRING(line_code,4) AS UNSIGNED) DESC LIMIT 1"
    );
    $stmt->execute([':scope'=>$scopeId]);
    $last=(string)($stmt->fetchColumn()?:'');$n=1;
    if($last!=='' && preg_match('/^LIN([0-9]+)$/i',$last,$m))$n=((int)$m[1])+1;
    return 'LIN'.str_pad((string)$n,4,'0',STR_PAD_LEFT);
}

function row_record(int $scopeId,int $id,bool $checkLineScope=true): array
{
    $stmt=db()->prepare(
        'SELECT id,branch_id,line_code,line_name,sort_order,status,created_by,updated_by,created_at,updated_at
         FROM business_lines WHERE id=:id AND branch_id=:scope LIMIT 1'
    );
    $stmt->execute([':id'=>$id,':scope'=>$scopeId]);
    $r=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$r)json_error('Line not found.',404);
    if($checkLineScope && !el_can_access(db(),require_user(),$scopeId,(int)$r['id']))json_error('Line is not assigned to your login.',403);
    $r['id']=(int)$r['id'];$r['sort_order']=(int)$r['sort_order'];$r['status']=(int)$r['status'];
    return $r;
}

function clean_name($value): string
{
    $v=preg_replace('/\s+/',' ',trim((string)$value));
    if($v==='' || mb_strlen($v)>120)json_error('Line validation failed.',422,['line_name'=>'Line Name is required and must be within 120 characters.']);
    return $v;
}

function unique_name(int $scopeId,string $name,int $exclude=0): void
{
    $sql='SELECT id FROM business_lines WHERE branch_id=:scope AND LOWER(line_name)=LOWER(:name)';
    $p=[':scope'=>$scopeId,':name'=>$name];
    if($exclude>0){$sql.=' AND id<>:id';$p[':id']=$exclude;}
    $sql.=' LIMIT 1';$s=db()->prepare($sql);$s->execute($p);
    if($s->fetchColumn())json_error('Line already exists.',409,['line_name'=>'This Line Name is already in use.']);
}

$method=request_method();
$initialAction=$method==='POST' ? ACTION_CREATE : ($method==='PUT' ? ACTION_UPDATE : ACTION_VIEW);
$access=require_permission('lines.php',$initialAction);
$input=in_array($method,['POST','PUT','PATCH'],true) ? request_data() : [];
$ctx=tenant_context($access['user'],$input);
$scopeId=(int)$ctx['branch_id'];

if($method==='GET' && isset($_GET['options'])){
    json_success('Line options loaded.',['next_code'=>next_code($scopeId),'allowed_actions'=>$access['actions']]);
}

if($method==='GET' && isset($_GET['id'])){
    json_success('Line loaded.',['record'=>row_record($scopeId,positive_id($_GET['id'])),'allowed_actions'=>$access['actions']]);
}

if($method==='GET' && isset($_GET['datatable'])){
    $draw=max(0,(int)($_GET['draw']??0));$start=max(0,(int)($_GET['start']??0));
    $lengthRaw=(int)($_GET['length']??10);$length=$lengthRaw<0?100000:max(1,min(100000,$lengthRaw));
    $search=trim((string)($_GET['search']['value']??''));
    $status=($_GET['status']??'')===''?null:normalize_status($_GET['status']);
    $where=['branch_id=:scope'];$p=[':scope'=>$scopeId];
    if($search!==''){$where[]='(line_code LIKE :s OR line_name LIKE :s2)';$p[':s']='%'.$search.'%';$p[':s2']='%'.$search.'%';}
    if($status!==null){$where[]='status=:status';$p[':status']=$status;}
    $lineScope=el_scope_sql($access['user'],$scopeId,'business_lines.id');
    $where[]=$lineScope;
    $w=' WHERE '.implode(' AND ',$where);
    $s=db()->prepare('SELECT COUNT(*) FROM business_lines WHERE branch_id=:scope AND '.$lineScope);$s->execute([':scope'=>$scopeId]);$total=(int)$s->fetchColumn();
    $s=db()->prepare('SELECT COUNT(*) FROM business_lines'.$w);$s->execute($p);$filtered=(int)$s->fetchColumn();
    $s=db()->prepare('SELECT COUNT(*) total_count,SUM(status=1) active_count,SUM(status=0) inactive_count FROM business_lines'.$w);$s->execute($p);$summary=$s->fetch(PDO::FETCH_ASSOC)?:[];
    $sql='SELECT id,line_code,line_name,sort_order,status FROM business_lines'.$w.' ORDER BY sort_order,line_name LIMIT :start,:length';
    $s=db()->prepare($sql);
    foreach($p as $k=>$v)$s->bindValue($k,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);
    $s->bindValue(':start',$start,PDO::PARAM_INT);$s->bindValue(':length',$length,PDO::PARAM_INT);$s->execute();
    $rows=$s->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as &$r){$r['id']=(int)$r['id'];$r['sort_order']=(int)$r['sort_order'];$r['status']=(int)$r['status'];}unset($r);
    json_success('Line records loaded.',[
        'datatable'=>['draw'=>$draw,'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$rows],
        'summary'=>['total_count'=>(int)($summary['total_count']??0),'active_count'=>(int)($summary['active_count']??0),'inactive_count'=>(int)($summary['inactive_count']??0)],
        'allowed_actions'=>$access['actions']
    ]);
}

if($method==='POST' || $method==='PUT'){
    $isUpdate=$method==='PUT';
    $access=require_permission('lines.php',$isUpdate?ACTION_UPDATE:ACTION_CREATE);
    $ctx=tenant_context($access['user'],$input);$scopeId=(int)$ctx['branch_id'];
    // Permission-based: no hard-coded employee-role deny. Existing line scope
    // still protects reads, updates and branch access.
    $data=$input;$id=$isUpdate?positive_id($data['id']??0):0;
    $old=$isUpdate?row_record($scopeId,$id):null;
    $name=clean_name($data['line_name']??'');
    $sort=max(0,(int)($data['sort_order']??0));$status=normalize_status($data['status']??1);
    unique_name($scopeId,$name,$id);
    if($isUpdate){
        db()->prepare(
            'UPDATE business_lines SET line_name=:name,sort_order=:sort_order,status=:status,updated_by=:updated_by,updated_at=NOW()
             WHERE id=:id AND branch_id=:scope'
        )->execute([':name'=>$name,':sort_order'=>$sort,':status'=>$status,':updated_by'=>(int)$access['user']['id'],':id'=>$id,':scope'=>$scopeId]);
    }else{
        $code=next_code($scopeId);
        db()->prepare(
            'INSERT INTO business_lines
             (branch_id,line_code,line_name,sort_order,status,created_by,updated_by,created_at,updated_at)
             VALUES(:scope,:code,:name,:sort_order,:status,:created_by,:updated_by,NOW(),NOW())'
        )->execute([':scope'=>$scopeId,':code'=>$code,':name'=>$name,':sort_order'=>$sort,':status'=>$status,':created_by'=>(int)$access['user']['id'],':updated_by'=>(int)$access['user']['id']]);
        $id=(int)db()->lastInsertId();
    }
    // A freshly created Line has not yet been assigned to any employee;
    // return that exact authorized creation without a preexisting line-scope check.
    $new=row_record($scopeId,$id,$isUpdate);
    audit_log((int)$access['user']['id'],$isUpdate?ACTION_UPDATE:ACTION_CREATE,[
        'company_id'=>$ctx['company_id'],'branch_id'=>$ctx['branch_id'],'menu_id'=>(int)$access['menu']['id'],
        'record_id'=>$id,'old_data'=>$old,'new_data'=>$new
    ]);
    json_success($isUpdate?'Line updated successfully.':'Line created successfully.',['record'=>$new],$isUpdate?200:201);
}

if($method==='PATCH'){
    $data=$input;$status=normalize_status($data['status']??1);
    $access=require_permission('lines.php',$status===1?ACTION_ACTIVATE:ACTION_DEACTIVATE);
    $ctx=tenant_context($access['user'],$data);$scopeId=(int)$ctx['branch_id'];$id=positive_id($data['id']??0);
    $old=row_record($scopeId,$id);
    db()->prepare('UPDATE business_lines SET status=:status,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND branch_id=:scope')
        ->execute([':status'=>$status,':updated_by'=>(int)$access['user']['id'],':id'=>$id,':scope'=>$scopeId]);
    audit_log((int)$access['user']['id'],$status===1?ACTION_ACTIVATE:ACTION_DEACTIVATE,[
        'company_id'=>$ctx['company_id'],'branch_id'=>$ctx['branch_id'],'menu_id'=>(int)$access['menu']['id'],'record_id'=>$id,'old_data'=>$old
    ]);
    json_success($status===1?'Line activated.':'Line deactivated.');
}

json_error('Unsupported request.',405);
