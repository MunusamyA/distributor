<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/include/bootstrap.php';
$access=require_permission('employee-sales-report.php',ACTION_VIEW);
$user=$access['user'];$branch=(int)($user['branch_id']??0);
if($branch<1 || (int)$user['role_type']===2)json_error('Select a tenant branch.',403);
$pdo=db();
/** Direct employee-line access, no functions.php changes or mapping table. */
$assignedLine=0;
$q=$pdo->prepare('SELECT e.line_id FROM employees e JOIN business_lines bl
 ON bl.id=e.line_id AND bl.branch_id=e.branch_id AND bl.status=1
 WHERE e.branch_id=? AND e.user_id=? AND e.status=1 LIMIT 1');
$q->execute([$branch,(int)$user['id']]);$assignedLine=(int)($q->fetchColumn()?:0);
// Report access is already checked against Employee Sales Report -> View.
// A Branch Admin/plan user (role_type=1) may report on ALL employees,
// distribution lines and customers within their own branch.  This must not
// depend on the unrelated POS "Sales: Choose Line" permission.
$roleType=(int)$user['role_type'];
$isBranchAdmin=$roleType===1;
$staffOnly=$roleType===3;
$allLines=$isBranchAdmin;
function report_allowed_line(int $id,int $assigned,bool $all): bool {
    return $id>0 && ($all || $assigned===$id);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Method not allowed.', 405);

if(isset($_GET['options'])){
    $sql='SELECT bl.id,bl.line_name,bl.line_code,bl.status FROM business_lines bl WHERE bl.branch_id=? AND bl.status=1';
    $bind=[$branch];
    if(!$allLines){$sql.=' AND bl.id=?';$bind[]=$assignedLine;}
    $sql.=' ORDER BY bl.sort_order,bl.line_name,bl.id';
    $q=$pdo->prepare($sql);$q->execute($bind);$lines=$q->fetchAll(PDO::FETCH_ASSOC);
    $empSql="SELECT u.id,COALESCE(NULLIF(e.name,''),u.name) AS name,u.username
        FROM users u LEFT JOIN employees e ON e.user_id=u.id AND e.branch_id=u.branch_id
        WHERE u.branch_id=? AND (e.id IS NOT NULL OR EXISTS
            (SELECT 1 FROM sales_invoices si WHERE COALESCE(si.salesperson_user_id,si.created_by)=u.id AND si.branch_id=u.branch_id))";
    $empBind=[$branch];
    if(!$allLines){
        // Do not expose unrelated employee names in filter options.
        $empSql.=' AND (e.line_id=? OR EXISTS (SELECT 1 FROM sales_invoices si
            WHERE COALESCE(si.salesperson_user_id,si.created_by)=u.id AND si.branch_id=u.branch_id AND si.line_id=?))';
        $empBind[]=$assignedLine;$empBind[]=$assignedLine;
    }
    $empSql.=" ORDER BY COALESCE(NULLIF(e.name,''),u.name),u.username,u.id";
    $q=$pdo->prepare($empSql);$q->execute($empBind);$employees=$q->fetchAll(PDO::FETCH_ASSOC);
    if($staffOnly)$employees=array_values(array_filter($employees,fn($e)=>(int)$e['id']===(int)$user['id']));
    foreach($employees as &$e){$e['ref']=encryptReference('user',(int)$e['id']);unset($e['id']);}unset($e);
    // Include inactive customers: the administrator must still be able to
    // filter historical posted invoices after a customer is deactivated.
    $customerSql='SELECT c.id,c.customer_code,c.customer_name,c.line_id
                  FROM customers c WHERE c.branch_id=?';
    $customerArgs=[$branch];
    if(!$allLines){
        $customerSql.=' AND c.line_id=?';
        $customerArgs[]=$assignedLine;
    }
    $customerSql.=' ORDER BY c.customer_name,c.customer_code,c.id';
    $q=$pdo->prepare($customerSql);
    $q->execute($customerArgs);
    $customers=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($customers as &$c){
        $c['ref']=encryptReference('customer',(int)$c['id']);
        unset($c['id']);
    }
    unset($c);
    json_success('Report filters loaded.',[
        'lines'=>$lines,'employees'=>$employees,'customers'=>$customers,
        'staff_only'=>$staffOnly,'admin_scope'=>$isBranchAdmin,
        'allowed_actions'=>$access['actions']
    ]);
}
$from=trim((string)($_GET['from']??date('Y-m-01')));$to=trim((string)($_GET['to']??date('Y-m-d')));
foreach(['From'=>$from,'To'=>$to] as $name=>$value){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);if(!$d||$d->format('Y-m-d')!==$value)json_error('Invalid '.$name.' Date.',422);}
if($from>$to)json_error('From Date must not exceed To Date.',422);
$line=(int)($_GET['line_id']??0);
if($line<0)json_error('Invalid Line filter.',422);
if($line){
    $q=$pdo->prepare('SELECT 1 FROM business_lines WHERE id=? AND branch_id=?');$q->execute([$line,$branch]);
    if(!$q->fetchColumn()||!report_allowed_line($line,$assignedLine,$allLines))json_error('Line is unavailable.',403);
}
$employee=null;$ref=trim((string)($_GET['employee_ref']??''));
if($ref!==''){
    try{$employee=decryptReference($ref,'user');}catch(Throwable $e){json_error('Invalid employee reference.',422);}
    $q=$pdo->prepare('SELECT 1 FROM users WHERE id=? AND branch_id=?');$q->execute([$employee,$branch]);
    if(!$q->fetchColumn())json_error('Employee is not in this branch.',422);
}
if($staffOnly){
    if($employee!==null && $employee!==(int)$user['id'])json_error('Employee may only view their own sales.',403);
    $employee=(int)$user['id'];
}
$customer=null;
$customerRef=trim((string)($_GET['customer_ref']??''));
if($customerRef!==''){
    try{$customer=decryptReference($customerRef,'customer');}
    catch(Throwable $e){json_error('Invalid customer reference.',422);}
    // Never trust the customer ID supplied from the browser. Validate tenant
    // and line access before applying the report filter.
    $q=$pdo->prepare('SELECT c.line_id FROM customers c WHERE c.id=? AND c.branch_id=? LIMIT 1');
    $q->execute([$customer,$branch]);
    $customerLine=$q->fetchColumn();
    if($customerLine===false)json_error('Customer is not in this branch.',403);
    if(!$allLines && (int)$customerLine!==$assignedLine)
        json_error('Customer is outside your assigned line.',403);
}
/** Day-wise billing coverage. Only posted Sales bills count as visits.
 * No manual visit records, action buttons, or additional database table are used.
 * Customers with no posted bill on a past/current date show Pending Visit.
 * Future days show Upcoming rather than a false missed visit.
 */
$visitFrom = new DateTimeImmutable($from);
$visitTo = new DateTimeImmutable($to);
$visitDays = (int)$visitFrom->diff($visitTo)->days + 1;
if ($visitDays > 31) json_error('For day-wise visits, select 31 days or fewer. Use shorter date ranges.', 422);
$assignSql = "SELECT e.user_id AS employee_id, COALESCE(NULLIF(e.name,''),u.name) AS employee_name,
        e.line_id AS assigned_line_id, bl.line_name,
        c.id AS customer_id, c.customer_code, c.customer_name, c.mobile
    FROM employees e
    JOIN users u ON u.id=e.user_id AND u.branch_id=e.branch_id AND u.status=1
    JOIN business_lines bl ON bl.id=e.line_id AND bl.branch_id=e.branch_id AND bl.status=1
    JOIN customers c ON c.branch_id=e.branch_id AND c.line_id=e.line_id AND c.status=1
    WHERE e.branch_id=? AND e.status=1";
$assignArgs = [$branch];
if ($line) { $assignSql .= ' AND e.line_id=?'; $assignArgs[]=$line; }
if ($employee !== null) { $assignSql .= ' AND e.user_id=?'; $assignArgs[]=$employee; }
if ($customer !== null) { $assignSql .= ' AND c.id=?'; $assignArgs[]=$customer; }
if (!$isBranchAdmin) { $assignSql .= ' AND e.user_id=? AND e.line_id=?';
    $assignArgs[]=(int)$user['id']; $assignArgs[]=$assignedLine; }
$assignSql .= ' ORDER BY bl.line_name,e.name,c.customer_name,c.id';
$q=$pdo->prepare($assignSql);$q->execute($assignArgs);$assignments=$q->fetchAll(PDO::FETCH_ASSOC);
if (count($assignments)*$visitDays > 30000)
    json_error('This visit report is too large. Select one line, employee, or a shorter date range.', 422);
// One aggregate per day/customer/salesperson, no duplicate row for multiple invoices.
$salesVisitSql="SELECT si.document_date,si.customer_id,
             COALESCE(si.salesperson_user_id,si.created_by) AS employee_id,COUNT(*) AS bill_count
    FROM sales_invoices si
    WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (4,5)
      AND si.document_date BETWEEN ? AND ?
    GROUP BY si.document_date,si.customer_id,COALESCE(si.salesperson_user_id,si.created_by)";
$q=$pdo->prepare($salesVisitSql);$q->execute([$branch,$from,$to]);
$salesVisits=[];
foreach($q->fetchAll(PDO::FETCH_ASSOC) as $v) {
    $salesVisits[$v['document_date'].':'.$v['employee_id'].':'.$v['customer_id']]=(int)$v['bill_count'];
}
$visitRows=[];
$visitSummary=['planned'=>0,'visited'=>0,'pending'=>0,'sale_visits'=>0];
$today=date('Y-m-d');
for($date=$visitFrom;$date <= $visitTo;$date=$date->modify('+1 day')) {
    $day=$date->format('Y-m-d');
    foreach($assignments as $a) {
        $key=$day.':'.$a['employee_id'].':'.$a['customer_id'];
        $bills=$salesVisits[$key]??0;
        $status=$bills>0?'Visited (Sale)':($day>$today?'Upcoming':'Pending Visit');
        $visitSummary['planned']++;
        if($bills>0){$visitSummary['visited']++;$visitSummary['sale_visits']++;}
        elseif($day<=$today)$visitSummary['pending']++;
        $visitRows[]=[
            'visit_date'=>$day,'customer_name'=>$a['customer_name'],
            'customer_code'=>$a['customer_code'],'mobile'=>$a['mobile'],
            'line_name'=>$a['line_name'],'employee_name'=>$a['employee_name'],
            'employee_ref'=>encryptReference('user',(int)$a['employee_id']),
            'customer_ref'=>encryptReference('customer',(int)$a['customer_id']),
            'bill_count'=>$bills,'status'=>$status,
        ];
    }
}

// Gross sales use invoice dates; returns use return dates, including returns
// against sales outside the selected date period. Returns belong to the original seller.
$sql="SELECT t.event_date,t.kind,t.reference,t.customer_name,t.employee_name,t.line_name,
             t.sale_amount,t.return_amount,t.sale_amount-t.return_amount net_amount,
             t.employee_id,t.sales_line_id AS line_id,t.customer_id
      FROM (
       SELECT si.document_date event_date,'Sale' kind,si.document_no reference,si.customer_name,
              u.name employee_name,bl.line_name,si.grand_total sale_amount,0.00 return_amount,
              COALESCE(si.salesperson_user_id,si.created_by) employee_id,COALESCE(si.line_id,c.line_id) AS sales_line_id,
              si.customer_id AS customer_id
       FROM sales_invoices si
       JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id
       LEFT JOIN business_lines bl ON bl.id=COALESCE(si.line_id,c.line_id) AND bl.branch_id=si.branch_id
       LEFT JOIN users u ON u.id=COALESCE(si.salesperson_user_id,si.created_by) AND u.branch_id=si.branch_id
       WHERE si.branch_id=? AND si.status=2 AND si.document_type IN (4,5)
       UNION ALL
       SELECT sr.return_date,'Return',sr.return_no,si.customer_name,
              u.name,bl.line_name,0.00,SUM(ri.return_amount),COALESCE(si.salesperson_user_id,si.created_by),
              COALESCE(si.line_id,c.line_id) AS sales_line_id,si.customer_id AS customer_id
       FROM sales_returns sr
       JOIN sales_invoices si ON si.id=sr.sales_invoice_id AND si.branch_id=sr.branch_id
       JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id
       JOIN sales_return_items ri ON ri.sales_return_id=sr.id
       LEFT JOIN business_lines bl ON bl.id=COALESCE(si.line_id,c.line_id) AND bl.branch_id=si.branch_id
       LEFT JOIN users u ON u.id=COALESCE(si.salesperson_user_id,si.created_by) AND u.branch_id=si.branch_id
       WHERE sr.branch_id=? AND sr.status=1 AND si.status=2 AND si.document_type IN (4,5)
       GROUP BY sr.id,sr.return_date,sr.return_no,si.customer_id,si.customer_name,
                u.name,bl.line_name,COALESCE(si.salesperson_user_id,si.created_by),si.line_id,c.line_id
      ) t WHERE t.event_date BETWEEN ? AND ?";
$args=[$branch,$branch,$from,$to];
if($line){$sql.=' AND t.sales_line_id=?';$args[]=$line;}
if($employee!==null){$sql.=' AND t.employee_id=?';$args[]=$employee;}
if($customer!==null){$sql.=' AND t.customer_id=?';$args[]=$customer;}
if(!$allLines){
    // Every report row must belong to an authorized line, including the return's original line.
    $sql.=' AND t.sales_line_id=?';$args[]=$assignedLine;
}
$sql.=' ORDER BY t.event_date DESC,t.reference DESC,t.sales_line_id ASC';
$q=$pdo->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
$summary=['invoices'=>0,'returns'=>0,'gross'=>0.0,'refunds'=>0.0,'net'=>0.0];
$grouped=[];
foreach($rows as &$r){
    $sale=(float)$r['sale_amount'];$return=(float)$r['return_amount'];
    $r['sale_amount']=round($sale,2);$r['return_amount']=round($return,2);$r['net_amount']=round($sale-$return,2);
    $summary[$r['kind']==='Sale'?'invoices':'returns']++;
    $summary['gross']+=$sale;$summary['refunds']+=$return;
    $gkey=$r['employee_id'].':'.$r['line_id'];
    if(!isset($grouped[$gkey]))$grouped[$gkey]=['employee_name'=>$r['employee_name'],'line_name'=>$r['line_name'],'invoices'=>0,'returns'=>0,'gross'=>0.,'refunds'=>0.,'net'=>0.];
    $grouped[$gkey][$r['kind']==='Sale'?'invoices':'returns']++;
    $grouped[$gkey]['gross']+=$sale;$grouped[$gkey]['refunds']+=$return;$grouped[$gkey]['net']+=$sale-$return;
    unset($r['employee_id'],$r['line_id']);
}unset($r);
$summary['net']=$summary['gross']-$summary['refunds'];
foreach(['gross','refunds','net'] as $k)$summary[$k]=round($summary[$k],2);
foreach($grouped as &$g)foreach(['gross','refunds','net'] as $k)$g[$k]=round($g[$k],2);unset($g);
json_success('Employee Sales Report loaded.',['summary'=>$summary,'grouped'=>array_values($grouped),'rows'=>$rows,'visit_rows'=>$visitRows,'visit_summary'=>$visitSummary,'from'=>$from,'to'=>$to]);
