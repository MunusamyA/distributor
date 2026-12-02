<?php
declare(strict_types=1);
/**
 * Distributor ERP Brand-wise Sales Report.
 * Read-only totals from posted Final Invoices, Line Sales, and Sales Returns.
 * No product cost or profit figures are requested or returned.
 */
require_once dirname(__DIR__) . '/include/bootstrap.php';

function bwr_rows(PDO $db, string $sql, array $params=[]): array {
    $stmt=$db->prepare($sql);$stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
function bwr_date(string $value,string $name): string {
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$d || $d->format('Y-m-d')!==$value)json_error('Invalid '.$name,422);
    return $value;
}
function bwr_money(float $v): float {return round($v,2);}
function bwr_collect(PDO $db,int $branch,string $from,string $to,int $brand,string $search=''): array {
    $brandSQL=$brand>0?' AND p.brand_id=?':'';
    $common=" LEFT JOIN products p ON p.id=it.product_id AND p.branch_id=invoice.branch_id
             LEFT JOIN brands b ON b.id=p.brand_id AND b.branch_id=p.branch_id";
    $saleSQL="SELECT 'Sale' kind,invoice.id invoice_id,invoice.document_no reference,
        it.id item_id,invoice.document_date event_date,p.brand_id,COALESCE(b.brand_name,'Unbranded') brand,
        (it.primary_qty*COALESCE(NULLIF(it.secondary_conversion,0),1)+it.secondary_qty) base_qty,
        it.taxable_amount taxable,(it.cgst_amount+it.sgst_amount+it.igst_amount) gst,1 restock
       FROM sales_invoice_items it
       JOIN sales_invoices invoice ON invoice.id=it.sales_invoice_id
       $common
       WHERE invoice.branch_id=? AND invoice.status=2 AND invoice.document_type IN (4,5)
        AND invoice.document_date BETWEEN ? AND ? $brandSQL";
    $saleParams=[$branch,$from,$to];if($brand>0)$saleParams[]=$brand;
    $returnSQL="SELECT 'Return' kind,invoice.id invoice_id,sr.return_no reference,
        it.id item_id,sr.return_date event_date,p.brand_id,COALESCE(b.brand_name,'Unbranded') brand,
        -(ri.primary_qty*COALESCE(NULLIF(it.secondary_conversion,0),1)+ri.secondary_qty) base_qty,
        -ri.taxable_amount,-(ri.cgst_amount+ri.sgst_amount+ri.igst_amount) gst,ri.restock restock
       FROM sales_return_items ri
       JOIN sales_returns sr ON sr.id=ri.sales_return_id AND sr.status=1
       JOIN sales_invoice_items it ON it.id=ri.sales_invoice_item_id
       JOIN sales_invoices invoice ON invoice.id=sr.sales_invoice_id AND invoice.branch_id=sr.branch_id
       $common
       WHERE sr.branch_id=? AND invoice.status=2 AND invoice.document_type IN (4,5)
        AND sr.return_date BETWEEN ? AND ? $brandSQL";
    $returnParams=[$branch,$from,$to];if($brand>0)$returnParams[]=$brand;
    $rows=bwr_rows($db,'SELECT * FROM ('.$saleSQL.' UNION ALL '.$returnSQL.') events ORDER BY brand,event_date,reference',array_merge($saleParams,$returnParams));
    if(count($rows)>50000)json_error('More than 50,000 report items. Narrow the dates or select a brand.',422);
    $groups=[];$allSales=0.;$allGst=0.;$allInvoices=[];$allReturns=0;
    $allSaleLines=0;$matched=0;
    foreach($rows as $r){
        if($search!=='' && stripos((string)$r['brand'],$search)===false)continue;
        $matched++;
        $id=(int)($r['brand_id']??0);$key=(string)$id;
        if(!isset($groups[$key]))$groups[$key]=[
            'brand_id'=>$id,'brand'=>(string)$r['brand'],'invoices'=>[],
            'sales_lines'=>0,'return_lines'=>0,'net_sales'=>0.,'gst'=>0.
        ];
        $group=&$groups[$key];
        $group['net_sales']+=(float)$r['taxable'];
        $group['gst']+=(float)$r['gst'];
        $allSales+=(float)$r['taxable'];$allGst+=(float)$r['gst'];
        if($r['kind']==='Sale'){
            $group['sales_lines']++;$allSaleLines++;
            $group['invoices'][(int)$r['invoice_id']]=true;
            $allInvoices[(int)$r['invoice_id']]=true;
        } else {$group['return_lines']++;$allReturns++;}
        unset($group);
    }
    $out=[];
    foreach($groups as $g){
        $sale=bwr_money($g['net_sales']);$gst=bwr_money($g['gst']);
        $out[]=['brand_id'=>$g['brand_id'],'brand'=>$g['brand'],
            'invoices'=>count($g['invoices']),
            'sales_lines'=>$g['sales_lines'],'return_lines'=>$g['return_lines'],
            'net_sales'=>$sale,'gst'=>$gst,
            'sales_with_gst'=>bwr_money($sale+$gst)];
    }
    usort($out,static fn($a,$b)=>($b['net_sales']<=>$a['net_sales']) ?: strcmp($a['brand'],$b['brand']));
    $net=bwr_money($allSales);$tax=bwr_money($allGst);
    return ['rows'=>$out,'summary'=>[
        'brands'=>count($out),'invoices'=>count($allInvoices),
        'sales_lines'=>$allSaleLines,'return_lines'=>$allReturns,
        'net_sales'=>$net,'gst'=>$tax,'sales_with_gst'=>bwr_money($net+$tax)
    ],'events'=>$matched];
}
function bwr_export_csv(array $data,string $from,string $to): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="brand_wise_sales_'.$from.'_to_'.$to.'.csv"');
    header('Cache-Control: private, no-store');
    $stream=fopen('php://output','wb');fwrite($stream,"\xEF\xBB\xBF");
    fputcsv($stream,['Brand','Invoices','Sales Lines','Return Lines','Net Sales Excl GST','GST','Net Sales Incl GST']);
    foreach($data['rows'] as $r){
        $name=(string)$r['brand'];
        if(preg_match('/^[=+@\-\t\r]/',$name))$name="'".$name;
        fputcsv($stream,[$name,$r['invoices'],$r['sales_lines'],$r['return_lines'],
            $r['net_sales'],$r['gst'],$r['sales_with_gst']]);
    }
    fclose($stream);exit;
}

/** HTML print document: same landscape table export convention as api/reports.php. */
function bwr_export_print(array $data,string $from,string $to,string $format): never {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    $esc=static fn($x):string=>htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $money=static fn($x):string=>number_format((float)$x,2,'.',',');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Brand-wise Sales Report</title>';
    echo '<style>body{font:12px Arial,sans-serif;padding:18px;color:#222}h1{font-size:19px;margin:0 0 7px}p{margin:0 0 15px}';
    echo 'table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:7px;text-align:left}th{background:#eee}';
    echo '.num{text-align:right}thead{display:table-header-group}@page{size:A4 landscape;margin:12mm}@media print{button{display:none}}</style>';
    echo '</head><body><button type="button" onclick="window.print()">Print / Save as PDF</button><h1>Brand-wise Sales Report</h1>';
    echo '<p>From '.$esc($from).' to '.$esc($to).' · '.count($data['rows']).' brands</p>';
    echo '<table><thead><tr><th>Brand</th><th>Invoices</th><th>Sales Lines</th><th>Return Lines</th>';
    echo '<th>Sales Excl. GST</th><th>GST</th><th>Sales Incl. GST</th></tr></thead><tbody>';
    foreach($data['rows'] as $r){
        echo '<tr><td>'.$esc($r['brand']).'</td><td class="num">'.$esc($r['invoices']).'</td>';
        echo '<td class="num">'.$esc($r['sales_lines']).'</td><td class="num">'.$esc($r['return_lines']).'</td>';
        echo '<td class="num">'.$money($r['net_sales']).'</td><td class="num">'.$money($r['gst']).'</td>';
        echo '<td class="num">'.$money($r['sales_with_gst']).'</td></tr>';
    }
    $s=$data['summary'];
    echo '</tbody><tfoot><tr><th>Total</th><th class="num">'.$esc($s['invoices']).'</th>';
    echo '<th class="num">'.$esc($s['sales_lines']).'</th><th class="num">'.$esc($s['return_lines']).'</th>';
    echo '<th class="num">'.$money($s['net_sales']).'</th><th class="num">'.$money($s['gst']).'</th>';
    echo '<th class="num">'.$money($s['sales_with_gst']).'</th></tr></tfoot></table>';
    echo '<p style="margin-top:12px">Invoice total is distinct across brands. Returns are subtracted by their return date.</p>';
    echo '</body></html>';
    exit;
}
try {
    if(request_method()!=='GET')json_error('Method not allowed.',405);
    $format=strtolower(trim((string)($_GET['format']??'')));
    $actions=['csv'=>ACTION_EXPORT_CSV,'excel'=>ACTION_EXPORT_EXCEL,'pdf'=>ACTION_EXPORT_PDF,'print'=>ACTION_PRINT];
    if($format!=='' && !isset($actions[$format]))json_error('Invalid report format.',422);
    $required=$format===''?ACTION_VIEW:$actions[$format];
    $access=require_permission('brand-wise-report.php',$required);
    $user=$access['user'];
    $branch=(int)($user['branch_id']??0);
    if((int)($user['role_type']??0)===2||$branch<1)json_error('Select an active tenant branch.',403);
    $db=db();
    $branchStmt=$db->prepare('SELECT b.id FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1');
    $branchStmt->execute([$branch]);
    if(!$branchStmt->fetchColumn())json_error('Branch unavailable.',403);
    $note='Posted Final Invoices and Line Sales less posted Sales Returns. Brand classification follows current Product Master. No cost or profit amounts are shown.';
    $fields=[
        'brand'=>'Brand',
        'invoices'=>'Invoices',
        'sales_lines'=>'Sales Lines',
        'return_lines'=>'Return Lines',
        'net_sales'=>'Sales Excl. GST',
        'gst'=>'GST',
        'sales_with_gst'=>'Sales Incl. GST'
    ];
    if(isset($_GET['options'])){
        $brands=bwr_rows($db,'SELECT id,brand_name FROM brands WHERE branch_id=? ORDER BY brand_name',[$branch]);
        json_success('Brand-wise report options',[
            'fields'=>$fields,'note'=>$note,'brands'=>$brands,
            'allowed_actions'=>array_values(array_intersect([1,5,6,7,8,9],array_map('intval',$access['actions'])))
        ]);
    }
    $to=bwr_date(trim((string)($_GET['date_to']??date('Y-m-d'))),'To Date');
    $from=bwr_date(trim((string)($_GET['date_from']??date('Y-m-01'))),'From Date');
    if($from>$to)json_error('From Date must be before To Date.',422);
    if((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>1096)json_error('Select a period of three years or less.',422);
    $brand=filter_var($_GET['brand_id']??0,FILTER_VALIDATE_INT);
    if($brand===false||$brand<0)json_error('Invalid brand.',422);
    if($brand>0 && !bwr_rows($db,'SELECT id FROM brands WHERE id=? AND branch_id=?',[$brand,$branch]))json_error('Brand not found in your branch.',404);
    $search=trim((string)($_GET['q']??''));
    if(strlen($search)>120)json_error('Search is too long.',422);
    $result=bwr_collect($db,$branch,$from,$to,(int)$brand,$search);
    if($format==='csv'||$format==='excel')bwr_export_csv($result,$from,$to);
    if($format==='pdf'||$format==='print')bwr_export_print($result,$from,$to,$format);
    $allRows=$result['rows'];
    $page=min(100000,max(1,(int)($_GET['page']??1)));
    $size=min(100,max(10,(int)($_GET['page_size']??10)));
    $result['rows']=array_slice($allRows,($page-1)*$size,$size);
    $result['total']=count($allRows);
    $result['page']=$page;
    $result['page_size']=$size;
    $result['allowed_actions']=array_values(array_intersect([1,5,6,7,8,9],array_map('intval',$access['actions'])));
    $result['note']=$note;
    json_success('Brand-wise report loaded',$result);
} catch(Throwable $e) {
    error_log('Brand-wise report error: '.$e->getMessage());
    json_error('Unable to load Brand-wise Report. Check permissions or report data.',500);
}
