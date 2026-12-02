<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

// All operations are scoped to the authenticated tenant, never a client branch ID.
$method = request_method();
if (!in_array($method,['GET','POST','PUT','DELETE'],true)) json_error('Method not allowed.',405);
$access = require_permission('purchase-list.php', $method==='POST' ? ACTION_CREATE : ($method==='PUT' ? ACTION_UPDATE : ($method==='DELETE' ? ACTION_DELETE : ACTION_VIEW)));
$user = $access['user'];
$branchId = (int)($user['branch_id'] ?? 0);
$userId = (int)$user['id'];
if ($branchId < 1 || (int)($user['role_type'] ?? 0)===2) json_error('Tenant branch required.',403);
$data = $method==='GET' ? $_GET : request_data();
try { $supplierId = decryptReference(trim((string)($data['supplier_ref'] ?? '')),'supplier'); }
catch (Throwable $e) { json_error('Select a valid supplier.',422); }
$pdo = db();
$amount = 0; $remarks = ''; $token = ''; $creditId = 0;
if (in_array($method,['POST','PUT'],true)) {
    $raw = trim((string)($data['amount'] ?? ''));
    if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',$raw) || (float)$raw <= 0) json_error('Enter a positive amount with up to two decimal places.',422);
    $amount = round((float)$raw,2);
    $remarks = trim((string)($data['remarks'] ?? ''));
    if ($remarks==='' || mb_strlen($remarks)>500) json_error('Remarks are required (maximum 500 characters).',422);
    if ($method==='POST') {
        $token = strtolower(trim((string)($data['request_token'] ?? '')));
        if (!preg_match('/^[a-f0-9]{32}$/D',$token)) json_error('Invalid request token. Reopen the credit dialog.',422);
    }
}
if (in_array($method,['PUT','DELETE'],true)) {
    try { $creditId = decryptReference(trim((string)($data['credit_ref'] ?? '')),'supplier_additional_credit'); }
    catch (Throwable $e) { json_error('Invalid credit reference.',422); }
}
function sc_balance(PDO $pdo,int $branch,int $supplier): float {
    $stmt=$pdo->prepare('SELECT available_credit FROM vw_supplier_available_credit WHERE branch_id=? AND supplier_id=?');
    $stmt->execute([$branch,$supplier]);
    return round((float)$stmt->fetchColumn(),2);
}
function sc_entries(PDO $pdo,int $branch,int $supplier): array {
    $stmt=$pdo->prepare('SELECT c.id,c.credit_date,c.amount,c.remarks,c.status,COALESCE(a.used_amount,0) AS used_amount,COALESCE(a.allocation_count,0) AS allocation_count
        FROM supplier_additional_credits c LEFT JOIN (
            SELECT additional_credit_id,SUM(amount) AS used_amount,COUNT(*) AS allocation_count FROM supplier_credit_allocations
            WHERE branch_id=? AND supplier_id=? AND credit_source_type=3 GROUP BY additional_credit_id
        ) a ON a.additional_credit_id=c.id
        WHERE c.branch_id=? AND c.supplier_id=? ORDER BY c.id DESC LIMIT 100');
    $stmt->execute([$branch,$supplier,$branch,$supplier]);
    $rows=[];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row['ref']=encryptReference('supplier_additional_credit',(int)$row['id']);
        $row['credit_no']='SCR'.str_pad((string)$row['id'],8,'0',STR_PAD_LEFT);
        unset($row['id']);
        $row['amount']=(float)$row['amount']; $row['used_amount']=(float)$row['used_amount']; $row['status']=(int)$row['status']; $row['allocation_count']=(int)$row['allocation_count'];
        $rows[]=$row;
    }
    return $rows;
}
try {
    if ($method!=='GET') $pdo->beginTransaction();
    // Same supplier mutex as purchase credit allocation.
    $stmt=$pdo->prepare('SELECT s.id,s.supplier_name,b.company_id FROM suppliers s JOIN branches b ON b.id=s.branch_id JOIN companies c ON c.id=b.company_id WHERE s.id=? AND s.branch_id=? AND s.status=1 AND b.status=1 AND c.status=1'.($method==='GET'?'':' FOR UPDATE'));
    $stmt->execute([$supplierId,$branchId]); $supplier=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$supplier) { if ($pdo->inTransaction()) $pdo->rollBack(); json_error('Supplier not found in your active branch.',404); }
    $message='Supplier credits loaded.';
    if ($method==='POST') {
        $q=$pdo->prepare('SELECT id,amount,remarks,status FROM supplier_additional_credits WHERE branch_id=? AND supplier_id=? AND request_token=? FOR UPDATE');
        $q->execute([$branchId,$supplierId,$token]); $existing=$q->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            if ((float)$existing['amount']!==$amount || $existing['remarks']!==$remarks || (int)$existing['status']!==1) {
                $pdo->rollBack(); json_error('This request was already recorded with different details or cancelled. Reopen the credit dialog.',409);
            }
            $message='Credit already saved. Balance refreshed.';
        } else {
            $q=$pdo->prepare('INSERT INTO supplier_additional_credits(branch_id,supplier_id,credit_date,amount,remarks,request_token,created_by) VALUES (?,?,?,?,?,?,?)');
            $q->execute([$branchId,$supplierId,date('Y-m-d'),number_format($amount,2,'.',''),$remarks,$token,$userId]);
            $creditId=(int)$pdo->lastInsertId();
            audit_log($userId,ACTION_CREATE,['company_id'=>(int)$supplier['company_id'],'branch_id'=>$branchId,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$creditId,'new_data'=>['event'=>'supplier_additional_credit','supplier_id'=>$supplierId,'amount'=>$amount,'remarks'=>$remarks]]);
            $message='Supplier credit saved.';
        }
    } elseif (in_array($method,['PUT','DELETE'],true)) {
        $q=$pdo->prepare('SELECT id,amount,remarks,status FROM supplier_additional_credits WHERE id=? AND branch_id=? AND supplier_id=? FOR UPDATE');
        $q->execute([$creditId,$branchId,$supplierId]); $credit=$q->fetch(PDO::FETCH_ASSOC);
        if (!$credit) { $pdo->rollBack(); json_error('Credit not found.',404); }
        if ($method==='PUT' && (int)$credit['status']!==1) { $pdo->rollBack(); json_error('Deleted credit cannot be edited.',409); }
        if ((int)$credit['status']===1) {
            $q=$pdo->prepare('SELECT id FROM supplier_credit_allocations WHERE branch_id=? AND supplier_id=? AND credit_source_type=3 AND additional_credit_id=? LIMIT 1 FOR UPDATE');
            $q->execute([$branchId,$supplierId,$creditId]);
            if ($q->fetchColumn()) { $pdo->rollBack(); json_error('Credit has already been utilized. Editing or deleting is not allowed while allocations exist.',409); }
            if ($method==='PUT') {
                $q=$pdo->prepare('UPDATE supplier_additional_credits SET amount=?,remarks=? WHERE id=? AND branch_id=? AND supplier_id=? AND status=1');
                $q->execute([number_format($amount,2,'.',''),$remarks,$creditId,$branchId,$supplierId]);
                audit_log($userId,ACTION_UPDATE,['company_id'=>(int)$supplier['company_id'],'branch_id'=>$branchId,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$creditId,'old_data'=>['amount'=>$credit['amount'],'remarks'=>$credit['remarks']],'new_data'=>['event'=>'supplier_additional_credit_edit','amount'=>$amount,'remarks'=>$remarks]]);
            } else {
            $q=$pdo->prepare('UPDATE supplier_additional_credits SET status=0,cancelled_by=?,cancelled_at=NOW() WHERE id=? AND branch_id=? AND supplier_id=?');
            $q->execute([$userId,$creditId,$branchId,$supplierId]);
            audit_log($userId,ACTION_DELETE,['company_id'=>(int)$supplier['company_id'],'branch_id'=>$branchId,'menu_id'=>(int)$access['menu']['id'],'record_id'=>$creditId,'old_data'=>['amount'=>$credit['amount'],'remarks'=>$credit['remarks'],'status'=>1],'new_data'=>['event'=>'supplier_additional_credit_cancel','status'=>0]]);
            }
        }
        $message=$method==='PUT'?'Credit updated.':'Credit deleted.';
    }
    if ($pdo->inTransaction()) $pdo->commit();
    json_success($message,['available_credit'=>sc_balance($pdo,$branchId,$supplierId),'credits'=>sc_entries($pdo,$branchId,$supplierId),'allowed_actions'=>$access['actions']]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Supplier credit: '.$e->getMessage());
    json_error('Unable to process supplier credit. Verify the supplier credit SQL migration and try again.',500);
}
