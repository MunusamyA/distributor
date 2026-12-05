<?php
/**
 * Distributor ERP Sales PDF - ORIGINAL FPDF INVOICE DESIGN PRESERVED.
 * This replaces only sales-print.php in the project root.
 * All original print layout/drawing, custom template & thermal helpers are unmodified.
 * Changed: encrypted ref parsing, branch permissions, actual Distributor data adapter.
 * POST: ref, auth_token, paper_size=A4|A5|T58|T80, paper_orientation=P|L.
 */
declare(strict_types=1);
/* JSON invoice template validation and resolution (local to printing). */
function invoice_template_columns(): array {
    return [
        'no'=>['No',10,'C'], 'code'=>['Code',20,'L'], 'description'=>['Product / Service',80,'L'],
        'qty'=>['Qty',17,'R'], 'unit'=>['Unit',17,'C'], 'rate'=>['Rate',25,'R'],
        'discount'=>['Disc.',23,'R'], 'taxable'=>['Taxable',31,'R'],
        'gst'=>['GST %',20,'R'], 'amount'=>['Amount',40,'R'],
        'primary_qty'=>['Primary Qty',18,'R'],'secondary_qty'=>['Secondary Qty',18,'R'],
        'secondary_unit'=>['Secondary Unit',18,'C'],'batch'=>['Batch',22,'L'],'hsn'=>['HSN',20,'L'],
        'cgst'=>['CGST',23,'R'],'sgst'=>['SGST',23,'R'],'igst'=>['IGST',23,'R'],'tax_amount'=>['GST Amount',25,'R']
    ];
}
/** Thermal receipt templates use compact row-flow options, not the A4 canvas. */
function automobile_thermal_starter(string $paper='T80'): array {
    $paper = $paper === 'T58' ? 'T58' : 'T80';
    return ['version'=>1,'mode'=>'thermal','paper'=>$paper,
      'header_text'=>'','footer_text'=>'Thank you for your business',
      'show_address'=>true,'show_gstin'=>true,'show_customer'=>true,
      'show_vehicle'=>true,'show_items_gst'=>true,'show_tax_breakup'=>true,
      'show_payments'=>true,'print'=>['copies'=>1,'feed_lines'=>4,'auto_cut'=>true]];
}
function automobile_thermal_normalize(array $data,?string $expectedPaper=null):array {
    if(isset($data['paper'])&&!is_string($data['paper']))throw new InvalidArgumentException('Invalid thermal paper.');
    $paper=(string)($data['paper']??$expectedPaper??'T80');
    if(!in_array($paper,['T58','T80'],true))throw new InvalidArgumentException('Choose 58mm or 80mm thermal paper.');
    if($expectedPaper!==null&&$paper!==$expectedPaper)throw new InvalidArgumentException('Thermal template paper profile mismatch.');
    if((int)($data['version']??0)!==1 || ($data['mode']??'')!=='thermal')throw new InvalidArgumentException('Invalid thermal template version.');
    $short=function($value,int $max):string{
        if(!is_string($value))throw new InvalidArgumentException('Thermal text must be a string.');
        $value=trim($value);
        return function_exists('mb_substr')?mb_substr($value,0,$max):substr($value,0,$max);
    };
    $result=['version'=>1,'mode'=>'thermal','paper'=>$paper,
      'header_text'=>$short($data['header_text']??'',120),
      'footer_text'=>$short($data['footer_text']??'Thank you for your business',500)];
    foreach(['show_address','show_gstin','show_customer','show_vehicle','show_items_gst','show_tax_breakup','show_payments'] as $key){$result[$key]=!empty($data[$key]);}
    $print=is_array($data['print']??null)?$data['print']:[];
    $result['print']=['copies'=>max(1,min(5,(int)($print['copies']??1))),
       'feed_lines'=>max(0,min(12,(int)($print['feed_lines']??4))),
       'auto_cut'=>!empty($print['auto_cut'])];
    if(isset($data['engine'])&&$data['engine']!=='dotnet')throw new InvalidArgumentException('Thermal engine must be dotnet.');
    $result['engine']='dotnet';
    if(array_key_exists('elements',$data)){
        if(!is_array($data['elements'])||!array_is_list($data['elements'])||count($data['elements'])>60)throw new InvalidArgumentException('Thermal elements must be a list of at most 60 entries.');
        $result['elements']=[];$tableCount=0;$summaryCount=0;
        foreach($data['elements'] as $e){
            if(!is_array($e)||!in_array($e['type']??null,['text','separator','table','summary','tax_summary','payments','blank'],true))throw new InvalidArgumentException('Unsupported thermal element.');
            $n=['type'=>$e['type']];
            if($e['type']==='text'){
                $n['value']=$short($e['value']??'',500);
                $n['align']=$e['align']??'left';if(!in_array($n['align'],['left','center','right'],true))throw new InvalidArgumentException('Invalid thermal alignment.');
                $n['bold']=!empty($e['bold']);
                if(preg_match_all('/\{([a-z_]+)\}/',$n['value'],$matches))foreach($matches[1] as $key)if(!in_array($key,['company','branch','company_address','company_mobile','company_email','gstin','title','number','date','customer','customer_code','customer_address','customer_mobile','customer_gstin','cashier','terms','footer','remarks','subtotal','discount','taxable','gst','round_off','grand','paid','balance','signatory'],true))throw new InvalidArgumentException('Unknown thermal token: '.$key);
            }
            if($e['type']==='table')$tableCount++;
            if($e['type']==='summary')$summaryCount++;
            $result['elements'][]=$n;
        }
        if($tableCount!==1||$summaryCount!==1)throw new InvalidArgumentException('Thermal layout requires exactly one table and summary.');
    }
    return $result;
}
// JSON-only styling; no HTML/PHP execution, remote assets or arbitrary font files.
function invoice_json_color($value,string $fallback): string {
    if($value===null)return $fallback;
    if(!is_string($value)||!preg_match('/^#[0-9a-fA-F]{6}$/D',$value))throw new InvalidArgumentException('Colors must use #RRGGBB.');
    return strtoupper($value);
}
function invoice_json_style(array $e):array {
    $s=[];
    foreach(['color'=>'#161E2A','border_color'=>'#2D343E','fill_color'=>'#FFFFFF','header_color'=>'#EFF2F6'] as $key=>$default){if(array_key_exists($key,$e))$s[$key]=invoice_json_color($e[$key],$default);}
    if(isset($e['font'])){if(!in_array($e['font'],['Arial','Helvetica','Times','Courier'],true))throw new InvalidArgumentException('Unsupported font.');$s['font']=$e['font'];}
    if(isset($e['line_width'])){if(!is_numeric($e['line_width'])||!is_finite((float)$e['line_width'])||(float)$e['line_width']<0.05||(float)$e['line_width']>2)throw new InvalidArgumentException('Line width must be between 0.05 and 2 mm.');$s['line_width']=(float)$e['line_width'];}
    return $s;
}
function invoice_template_normalize($data): array {
    if (!is_array($data) || (int)($data['version']??0)!==1 || !is_array($data['elements']??null)) {
        throw new InvalidArgumentException('Invalid template JSON version or elements.');
    }
    if (count($data['elements'])>65) throw new InvalidArgumentException('Maximum 65 elements allowed.');
    $allowed=['text','logo','signature','line','box','table','summary'];
    $elements=[];$used=[];$tableCount=0;$summaryCount=0;
    foreach ($data['elements'] as $i=>$e) {
        if (!is_array($e)) throw new InvalidArgumentException('Invalid element at index '.$i);
        if(isset($e['kind'])&&!is_string($e['kind']))throw new InvalidArgumentException('Invalid element kind.');
        if(isset($e['id'])&&!is_string($e['id']))throw new InvalidArgumentException('Invalid element ID.');
        if(isset($e['size'])&&(!is_numeric($e['size'])||!is_finite((float)$e['size'])))throw new InvalidArgumentException('Invalid element font size.');
        $kind=(string)($e['kind']??'');
        if (!in_array($kind,$allowed,true)) throw new InvalidArgumentException('Unsupported element type.');
        $id=substr(preg_replace('/[^a-zA-Z0-9_-]/','',(string)($e['id']??('el'.$i))),0,45);
        if ($id==='' || isset($used[$id])) throw new InvalidArgumentException('Duplicate or invalid element ID.');
        $used[$id]=1;
        foreach(['x','y','w','h'] as $key)if(isset($e[$key])&&!is_numeric($e[$key]))throw new InvalidArgumentException('Invalid element dimension: '.$key);
        $x=(float)($e['x']??0);$y=(float)($e['y']??0);$w=(float)($e['w']??0);$h=(float)($e['h']??0);
        foreach ([$x,$y,$w,$h] as $n) if (!is_finite($n)) throw new InvalidArgumentException('Invalid coordinates.');
        if ($x<0 || $y<0 || $w<0 || $h<0 || $x>297 || $y>210 || $x+$w>297.05 || $y+$h>210.05) {
            throw new InvalidArgumentException('An element exceeds the 297 × 210 mm design canvas.');
        }
        if ($w<1 || ($h<1 && !in_array($kind,['line'],true))) throw new InvalidArgumentException('Element dimensions too small.');
        $n=['id'=>$id,'kind'=>$kind,'x'=>round($x,2),'y'=>round($y,2),'w'=>round($w,2),'h'=>round($h,2)]+invoice_json_style($e);
        if ($kind==='text') {
            if(isset($e['text'])&&!is_string($e['text']))throw new InvalidArgumentException('Text must be a string.');
            $sourceText=(string)($e['text']??'');
            $n['text']=function_exists('mb_substr')?mb_substr($sourceText,0,700):substr($sourceText,0,700);
            $n['size']=max(5.5,min(25,(float)($e['size']??9)));
            $n['align']=in_array(($e['align']??''),['L','C','R'],true)?$e['align']:'L';
            $n['bold']=!empty($e['bold']);
            if(isset($e['italic']))$n['italic']=(bool)$e['italic'];
            if(isset($e['underline']))$n['underline']=(bool)$e['underline'];
        } elseif($kind==='table') {
            ++$tableCount;
            $provided=is_array($e['columns']??null)?$e['columns']:['no','code','description','qty','unit','rate','discount','taxable','gst','amount'];
            $n['columns']=array_values(array_unique(array_filter($provided,static fn($c)=>is_string($c)&&isset(invoice_template_columns()[$c]))));
            if (!in_array('description',$n['columns'],true) || count($n['columns'])<2) throw new InvalidArgumentException('Table requires Description and another column.');
            $n['size']=max(5.5,min(11,(float)($e['size']??8)));
            foreach(['header_height'=>[6,16],'row_min_height'=>[6,20],'line_height'=>[3.5,9],'header_size'=>[5.5,11]] as $key=>$range){
                if(isset($e[$key])){if(!is_numeric($e[$key])||!is_finite((float)$e[$key])||(float)$e[$key]<$range[0]||(float)$e[$key]>$range[1])throw new InvalidArgumentException('Invalid table '.$key.'.');$n[$key]=(float)$e[$key];}
            }
            if($h-($n['header_height']??8.2)<max($n['row_min_height']??8.3,3.2+($n['line_height']??max(3.7,$n['size']*.54))))throw new InvalidArgumentException('Table is too short for a single item row.');
            if ($h<25) throw new InvalidArgumentException('Items table height must be at least 25mm.');
            if(isset($e['column_styles'])){
                if(!is_array($e['column_styles']))throw new InvalidArgumentException('Invalid column styles.');
                $n['column_styles']=[];
                foreach($e['column_styles'] as $key=>$col){
                    if(!in_array($key,$n['columns'],true)||!is_array($col))throw new InvalidArgumentException('Invalid column style key.');
                    $v=[];
                    if(isset($col['label'])){if(!is_string($col['label'])||strlen($col['label'])>80)throw new InvalidArgumentException('Invalid column label.');$v['label']=$col['label'];}
                    if(isset($col['weight'])){if(!is_numeric($col['weight'])||!is_finite((float)$col['weight'])||(float)$col['weight']<1||(float)$col['weight']>500)throw new InvalidArgumentException('Column weight must be 1–500.');$v['weight']=(float)$col['weight'];}
                    if(isset($col['align'])){if(!in_array($col['align'],['L','C','R'],true))throw new InvalidArgumentException('Invalid column alignment.');$v['align']=$col['align'];}
                    $n['column_styles'][$key]=$v;
                }
            }
            $weight=0;foreach($n['columns'] as $key)$weight+=$n['column_styles'][$key]['weight']??invoice_template_columns()[$key][1];
            foreach($n['columns'] as $key){$width=$w*($n['column_styles'][$key]['weight']??invoice_template_columns()[$key][1])/$weight;if($width<($key==='description'?8:3))throw new InvalidArgumentException('An item column is too narrow.');}

        } elseif ($kind==='summary') {++$summaryCount;$n['size']=max(6,min(11,(float)($e['size']??8)));if($h<20)throw new InvalidArgumentException('Summary height must be at least 20mm.');
            if(isset($e['custom']))$n['custom']=(bool)$e['custom'];
        }
        if(!in_array($kind,['table','summary'],true)&&isset($e['final_only']))$n['final_only']=(bool)$e['final_only'];
        $elements[]=$n;
    }
    if($tableCount!==1 || $summaryCount!==1) throw new InvalidArgumentException('Template requires exactly one items table and one totals summary.');
    $table=array_values(array_filter($elements,static fn($v)=>$v['kind']==='table'))[0];
    $summary=array_values(array_filter($elements,static fn($v)=>$v['kind']==='summary'))[0];
    if($table['y']+$table['h']>$summary['y']-2)throw new InvalidArgumentException('Items table must end before the totals summary.');
    if($summary['y']+$summary['h']>203)throw new InvalidArgumentException('Totals summary must end before 203mm.');
    if(!empty($summary['custom'])&&!array_filter($elements,static fn($v)=>!empty($v['final_only'])&&$v['kind']==='text'&&str_contains($v['text'],'{grand}')))throw new InvalidArgumentException('Custom summary requires a final_only text element containing {grand}.');
    return ['version'=>1,'elements'=>$elements]+(isset($data['show_page_numbers'])?['show_page_numbers'=>(bool)$data['show_page_numbers']]:[]);
}
function distributor_template_decode(string $raw, string $paper): array {
    $decoded=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) throw new InvalidArgumentException('Invalid template definition.');
    return in_array($paper,['T58','T80'],true) ? automobile_thermal_normalize($decoded,$paper) : invoice_template_normalize($decoded);
}
function distributor_template_scope_sql(): string {
    return '(t.branch_id IS NULL OR t.branch_id=b.id) AND (t.company_id IS NULL OR t.company_id=b.company_id)';
}
function invoice_template_resolve(PDO $pdo, int $branchId, string $docType, string $size, string $orientation): ?array {
    // All layouts must belong to the invoice's authorized branch/company or be shared.
    $scope=distributor_template_scope_sql();
    try {
        $stmt=$pdo->prepare("SELECT t.definition_json FROM invoice_print_templates t JOIN branches b ON b.id=t.branch_id
            WHERE t.branch_id=? AND t.customer_id=0 AND t.doc_type=? AND t.paper_size=? AND t.orientation=?
              AND t.status=1 AND $scope ORDER BY t.id DESC");
        $stmt->execute([$branchId,$docType,$size,$orientation]);
        foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
            try { return distributor_template_decode((string)$raw,$size); }
            catch (InvalidArgumentException|JsonException $e) { error_log('Invalid assigned invoice template: '.$e->getMessage()); }
        }
    } catch(PDOException $e) {
        if(!in_array((string)$e->getCode(),['42S02','42S22'],true)) throw $e;
    }
    try {
        $stmt=$pdo->prepare("SELECT t.definition_json FROM invoice_print_templates t JOIN branches b ON b.id=?
            WHERE t.doc_type=? AND t.paper_size=? AND t.orientation=? AND t.status=1 AND t.is_default=1 AND t.customer_id IS NULL AND $scope
            ORDER BY (t.branch_id IS NOT NULL) DESC,(t.company_id IS NOT NULL) DESC,t.updated_at DESC,t.id DESC");
        $stmt->execute([$branchId,$docType,$size,$orientation]);
        foreach($stmt->fetchAll(PDO::FETCH_COLUMN) as $raw) {
            try { return distributor_template_decode((string)$raw,$size); }
            catch (InvalidArgumentException|JsonException $e) { error_log('Invalid default invoice template: '.$e->getMessage()); }
        }
    } catch(PDOException $e) {
        if(!in_array((string)$e->getCode(),['42S02','42S22'],true)) throw $e;
    }
    return null;
}

const DISTRIBUTOR_ORIGINAL_DESIGN_BUILD = '2026-10-28-PRESERVE-DESIGN-V2';
header('X-Distributor-Sales-Print-Build: '.DISTRIBUTOR_ORIGINAL_DESIGN_BUILD);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
$printStage='request validation';
$branchId=0;
$id=0;
$paper='A4';

function distributorOriginalPrintError(string $message,int $status=422):void {
    while(ob_get_level()>0) @ob_end_clean();
    header_remove('Content-Type');
    http_response_code($status);
    if(in_array($GLOBALS['paper']??'', ['T58','T80'],true)){header('Content-Type: application/json; charset=utf-8');exit(json_encode(['success'=>false,'message'=>$message]));}
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){
    header('Allow: POST');
    distributorOriginalPrintError('Print from a saved invoice in Sales List or Sales View. POST is required.',405);
}
$body=$_POST;
if(stripos((string)($_SERVER['CONTENT_TYPE']??''),'application/json')!==false){
    $raw=file_get_contents('php://input');
    if(!is_string($raw) || strlen($raw)>120000) distributorOriginalPrintError('Invalid print request size.',413);
    $body=json_decode($raw,true);
    if(!is_array($body)) distributorOriginalPrintError('Invalid JSON print request.');
}
$preview=($body['template_preview']??false)===true;
$previewDefinition=null;
$ref=trim((string)($body['ref']??$body['invoice_ref']??''));
if(!$preview && ($ref==='' || strlen($ref)>700 || !preg_match('~^r1\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$~D',$ref))) {
    distributorOriginalPrintError('Invalid or missing Sales invoice reference. Please print from Sales List.');
}
$paper=strtoupper(trim((string)($body['paper_size']??'A4')));
$orientation=strtoupper(trim((string)($body['paper_orientation']??'L')));
if(!in_array($paper,['A4','A5','T58','T80'],true)) distributorOriginalPrintError('Choose valid paper size: A4, A5, T58, or T80.');
if(!in_array($orientation,['P','L'],true) || (in_array($paper,['T58','T80'],true) && $orientation!=='P')) {
    distributorOriginalPrintError('Paper orientation must be P or L; thermal uses P.');
}
$token=trim((string)($body['auth_token']??''));
if(empty($_SERVER['HTTP_AUTHORIZATION']) && $token!==''){
    if(strlen($token)>4096 || !preg_match('~^[A-Za-z0-9._-]+$~D',$token)) distributorOriginalPrintError('Invalid login token. Please sign in again.',401);
    $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$token;
}
unset($token,$body['auth_token']);

function autoPrintAsset(string $savedPath): ?string
{
    $path = str_replace('\\', '/', trim($savedPath));
    if ($path === '' || str_contains($path, '://') || str_contains($path, '..') || $path[0] === '/') {
        return null;
    }
    if (!preg_match('~^(?:uploads|assets)/[a-zA-Z0-9_./-]+\.(?:png|jpg|jpeg)$~iD', $path)) {
        return null;
    }
    $candidate = realpath(__DIR__ . '/' . $path);
    if ($candidate === false || !is_file($candidate)) {
        return null;
    }
    $base = realpath(__DIR__ . '/uploads');
    $assets = realpath(__DIR__ . '/assets');
    if (!(($base && str_starts_with($candidate, $base . DIRECTORY_SEPARATOR)) ||
          ($assets && str_starts_with($candidate, $assets . DIRECTORY_SEPARATOR)))) {
        return null;
    }
    $image = @getimagesize($candidate);
    return $image && in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) ? $candidate : null;
}

try {
    $printStage='application initialization';
    require_once __DIR__.'/include/bootstrap.php';
    $user=require_user();
    $branchId=(int)($user['branch_id']??0);
    if($preview){
        // Preview is read-only, uses sample financial data, and requires Settings manage permission.
        $access=require_permission('settings.php',ACTION_MANAGE_APP_SETTINGS);
        $user=$access['user'];
        $branchId=(int)((int)$user['role_type']===2?($body['branch_id']??0):($user['branch_id']??0));
        $pdo=db();
        $stmt=$pdo->prepare('SELECT b.branch_name,c.company_name FROM branches b JOIN companies c ON c.id=b.company_id WHERE b.id=? AND b.status=1 AND c.status=1');
        $stmt->execute([$branchId]);$branch=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$branch)distributorOriginalPrintError('Select an active business branch.',403);
        $customer=['customer_name'=>'Sample Customer','customer_code'=>'PREVIEW'];
        $doc=(string)($body['doc_type']??'');
        if(!in_array($doc,['SALE','QUOTE'],true))distributorOriginalPrintError('Invalid document type.');
        $raw=$body['definition_json']??null;
        if(!is_string($raw)||strlen($raw)>100000)distributorOriginalPrintError('Enter valid template JSON (maximum 100 KB).');
        try{$previewDefinition=distributor_template_decode($raw,$paper);}
        catch(InvalidArgumentException|JsonException $e){distributorOriginalPrintError($e->getMessage());}
        $isQuote=$doc==='QUOTE';
        $invoice=['document_no'=>'PREVIEW-NOT-VALID'];
        $setting=static fn(string $key,string $default=''):string=>trim((string)app_setting($key,$default,$branchId));
        $meta=[
          'type'=>$doc,'title'=>$isQuote?'PREVIEW - QUOTATION':'PREVIEW - TAX INVOICE','number'=>'PREVIEW-NOT-VALID','date'=>date('d-m-Y'),
          'company'=>$setting('legal_name')?:$branch['company_name'],'branch'=>$branch['branch_name'],
          'company_address'=>implode(', ',array_filter([$setting('address_line_1'),$setting('address_line_2'),$setting('city'),$setting('state'),$setting('pincode')])),
          'company_mobile'=>$setting('business_mobile'),'company_email'=>$setting('business_email'),'gstin'=>$setting('gst_number'),
          'customer'=>$customer['customer_name'],'customer_code'=>$customer['customer_code'],'customer_address'=>'Sample customer address',
          'customer_mobile'=>'','customer_gstin'=>'','cashier'=>'Sample salesperson','job'=>'','vehicle'=>'','vehicle_model'=>'','odometer'=>'',
          'logo'=>autoPrintAsset($setting('company_logo')),'signature'=>autoPrintAsset($setting('digital_signature')),'signatory'=>$setting('authorized_signatory'),
          'terms'=>$setting('terms_conditions'),'footer'=>$setting('invoice_footer'),'remarks'=>'Preview only - sample values',
          'tax_mode'=>'GST','subtotal'=>1400.0,'discount'=>0.0,'taxable'=>1400.0,'gst'=>70.0,'round_off'=>0.0,'loyalty'=>0.0,'grand'=>1470.0,
          'settlement'=>['allocated'=>$isQuote?0:1000,'returned'=>0,'due'=>$isQuote?0:470]
        ];
        $items=[];
        foreach([['PRD001','Sample Bath Soap',2,500],['PRD002','Sample Tea Powder',1,400]] as [$code,$description,$qty,$rate]){
            $base=$qty*$rate;$tax=round($base*.05,2);
            $items[]=['line_type'=>'PRODUCT','product_code'=>$code,'charge_code'=>'','description'=>$description,'quantity'=>$qty,'primary_qty'=>$qty,'secondary_qty'=>0,'secondary_unit'=>'','batch'=>'SAMPLE','hsn'=>'','cgst'=>$tax/2,'sgst'=>$tax/2,'igst'=>0,'unit_symbol'=>'PCS','rate'=>$rate,'discount_type'=>1,'discount_value'=>0,'taxable'=>$base,'gst_rate'=>5,'tax_amount'=>$tax,'line_total'=>$base+$tax];
        }
    }else{
    if($branchId<1 || (int)($user['role_type']??0)===2) {
        distributorOriginalPrintError('Select an active business branch before printing.',403);
    }
    $pdo=db();
    $printStage='Sales print permission';
    $printAllowed=false;
    foreach(['sales.php','sales-list.php','sales-view.php'] as $menuPath){
        $stmt=$pdo->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');
        $stmt->execute([$menuPath]);
        $menu=$stmt->fetch(PDO::FETCH_ASSOC);
        if($menu && in_array(ACTION_PRINT,effective_actions_for_menu($user,$menu),true)){
            $printAllowed=true;
            break;
        }
    }
    if(!$printAllowed) distributorOriginalPrintError('You do not have Sales Print permission.',403);
    $printStage='decrypt Sales invoice reference';
    try { $id=decryptReference($ref,'sales_invoice'); }
    catch(Throwable $ignored) { distributorOriginalPrintError('Invalid invoice reference. Open the saved invoice again.',422); }
    unset($ref);
    $printStage='load Distributor invoice';
    $stmt=$pdo->prepare(
        'SELECT si.*, b.branch_name, b.company_id, co.company_name,
                co.email AS company_email, co.mobile AS company_mobile,
                c.customer_code, c.mobile AS customer_mobile,
                u.name AS cashier_name
           FROM sales_invoices si
           JOIN branches b ON b.id=si.branch_id AND b.status=1
           JOIN companies co ON co.id=b.company_id AND co.status=1
           LEFT JOIN customers c ON c.id=si.customer_id AND c.branch_id=si.branch_id
           LEFT JOIN users u ON u.id=si.created_by
          WHERE si.id=? AND si.branch_id=? LIMIT 1'
    );
    $stmt->execute([$id,$branchId]);
    $invoice=$stmt->fetch(PDO::FETCH_ASSOC);
    if(!$invoice) distributorOriginalPrintError('Sales invoice not found in your current branch.',404);
    if((int)$invoice['status']===3) distributorOriginalPrintError('Cancelled Sales invoices cannot be printed.',409);
    $printStage='load Distributor invoice items';
    $stmt=$pdo->prepare(
        'SELECT it.*, p.product_code, pu.unit_symbol AS unit_symbol,
                su.unit_symbol AS secondary_unit_symbol, pb.batch_no
           FROM sales_invoice_items it
           LEFT JOIN products p ON p.id=it.product_id AND p.branch_id=?
           LEFT JOIN units pu ON pu.id=it.primary_unit_id AND pu.branch_id=?
           LEFT JOIN units su ON su.id=it.secondary_unit_id AND su.branch_id=?
           LEFT JOIN product_batches pb ON pb.id=it.batch_id AND pb.branch_id=?
          WHERE it.sales_invoice_id=? ORDER BY it.id ASC'
    );
    $stmt->execute([$branchId,$branchId,$branchId,$branchId,$id]);
    $snapshotItems=$stmt->fetchAll(PDO::FETCH_ASSOC);
    if(!$snapshotItems) distributorOriginalPrintError('No saved Sales invoice items found.',409);

    // The old PDF renderer consumes a standard item format. Convert only data,
    // retaining the original renderer's layout and rendering code unchanged.
    $items=[]; $subtotal=0.0; $totalTaxable=0.0; $totalTax=0.0; $discount=0.0;
    foreach($snapshotItems as $item){
        $conversion=max(1.0,(float)$item['secondary_conversion']);
        $primary=(float)$item['primary_qty'];
        $secondary=(float)$item['secondary_qty'];
        $qty=$primary+$secondary/$conversion; // rates are per primary unit
        $rate=(float)$item['rate'];
        $lineTax=(float)$item['cgst_amount']+(float)$item['sgst_amount']+(float)$item['igst_amount'];
        $taxable=(float)$item['taxable_amount'];
        $subtotal+=round($qty*$rate,2);
        // Respect each saved line's inclusive/exclusive GST basis.
        $lineNetBeforeTax=(int)$item['sale_tax_type']===1 ? $taxable+$lineTax : $taxable;
        $discount+=max(0.0,round($qty*$rate-$lineNetBeforeTax,2));
        $totalTaxable+=$taxable;
        $totalTax+=$lineTax;
        $description=(string)$item['product_name'];
        if((int)$item['is_free_item']===1) $description.=' (FREE)';
        $items[]=[
            'line_type'=>'PRODUCT',
            'product_code'=>(string)($item['product_code']??''),
            'charge_code'=>'',
            'description'=>$description,
            'quantity'=>$qty,
            'primary_qty'=>$primary,'secondary_qty'=>$secondary,'secondary_unit'=>(string)($item['secondary_unit_symbol']??''),'batch'=>(string)($item['batch_no']??''),'hsn'=>(string)($item['hsn_code']??''),'cgst'=>(float)$item['cgst_amount'],'sgst'=>(float)$item['sgst_amount'],'igst'=>(float)$item['igst_amount'],
            'unit_symbol'=>(string)($item['unit_symbol']??''),
            'rate'=>$rate,
            'discount_type'=>(int)$item['discount_type'],
            'discount_value'=>(float)$item['discount_value'],
            'taxable'=>$taxable,
            'gst_rate'=>(float)$item['gst_rate'],
            'tax_amount'=>$lineTax,
            'line_total'=>round($taxable+$lineTax,2)
        ];
    }
    $subtotal=round($subtotal,2);
    $totalTaxable=round($totalTaxable,2);
    $totalTax=round($totalTax,2);
    $discount=round($discount,2);

    $printStage='load Sales payment and returns';
    $stmt=$pdo->prepare('SELECT
         COALESCE(SUM(amount),0) AS allocated,
         COALESCE(SUM(CASE WHEN source_type=1 THEN amount ELSE 0 END),0) AS receipt_applied,
         COALESCE(SUM(CASE WHEN source_type=2 THEN amount ELSE 0 END),0) AS wallet_applied
         FROM customer_transaction_allocations
         WHERE branch_id=? AND target_type=2 AND target_id=? AND status=1');
    $stmt->execute([$branchId,$id]);
    $alloc=$stmt->fetch(PDO::FETCH_ASSOC)?:[];
    $stmt=$pdo->prepare('SELECT COALESCE(SUM(ri.return_amount),0)
          FROM sales_return_items ri
          JOIN sales_returns sr ON sr.id=ri.sales_return_id
          WHERE sr.branch_id=? AND sr.sales_invoice_id=? AND sr.status=1');
    $stmt->execute([$branchId,$id]);
    $returned=(float)$stmt->fetchColumn();
    $allocated=(float)($alloc['allocated']??0);
    $isQuote=in_array((int)$invoice['document_type'],[1,2],true);
    // Match api/sales.php: outstanding = grand_total - active invoice allocations.
    // Return values are shown separately, not subtracted a second time.
    $settlement=[
        'allocated'=>$isQuote?0.0:$allocated,
        'receipt_applied'=>$isQuote?0.0:(float)($alloc['receipt_applied']??0),
        'wallet_applied'=>$isQuote?0.0:(float)($alloc['wallet_applied']??0),
        'settlement_discount'=>0.0,
        'returned'=>$isQuote?0.0:$returned,
        'due'=>$isQuote?0.0:max(0.0,round((float)$invoice['grand_total']-$allocated,2))
    ];
    $setting=static fn(string $key,string $default=''):string=>trim((string)app_setting($key,$default,$branchId));
    $legal=$setting('legal_name');
    $trading=$setting('business_name');
    $businessName=$legal!==''?$legal:(($trading!=='' && !in_array(strtolower($trading),['business erp','erp'],true))?$trading:(string)$invoice['company_name']);
    $address=array_values(array_filter([
        $setting('address_line_1'),$setting('address_line_2'),
        trim(implode(', ',array_filter([$setting('city'),$setting('state')]))),
        $setting('pincode')
    ],static fn(string $s):bool=>$s!==''));
    $docType=(int)$invoice['document_type'];
    $titles=[1=>'QUOTATION',2=>'PROFORMA INVOICE',3=>'SALES BILL',4=>((int)$invoice['tax_mode']===1?'TAX INVOICE':'SALES INVOICE'),5=>'LINE SALE'];
    $meta=[
        'type'=>$isQuote?'QUOTE':'SALE',
        'title'=>$titles[$docType]??'SALES DOCUMENT',
        'number'=>(string)$invoice['document_no'],
        'date'=>date('d-m-Y',strtotime((string)$invoice['document_date'])),
        'company'=>$businessName,
        'branch'=>(string)$invoice['branch_name'],
        'company_address'=>implode(', ',$address),
        'company_mobile'=>$setting('business_mobile',(string)($invoice['company_mobile']??'')),
        'company_email'=>$setting('business_email',(string)($invoice['company_email']??'')),
        'gstin'=>$setting('gst_number'),
        'customer'=>(string)$invoice['customer_name'],
        'customer_code'=>(string)($invoice['customer_code']??''),
        'customer_address'=>(string)($invoice['customer_address']??''),
        'customer_mobile'=>(string)($invoice['customer_mobile']??''),
        'customer_gstin'=>(string)($invoice['customer_gstin']??''),
        'cashier'=>(string)($invoice['cashier_name']??''),
        'job'=>'',
        'vehicle'=>'', 'vehicle_model'=>'', 'odometer'=>'',
        'logo'=>autoPrintAsset($setting('company_logo')),
        'signature'=>autoPrintAsset($setting('digital_signature')),
        'signatory'=>$setting('authorized_signatory'),
        'terms'=>$setting('terms_conditions'),
        'footer'=>$setting('invoice_footer'),
        'remarks'=>($invoice['reference_no']??'')!==null && trim((string)$invoice['reference_no'])!=='' ? 'Reference: '.trim((string)$invoice['reference_no']) : '',
        'tax_mode'=>(int)$invoice['tax_mode']===1?'GST':'NON_GST',
        'subtotal'=>$subtotal,
        'discount'=>$discount,
        'taxable'=>$totalTaxable,
        'gst'=>$totalTax,
        'round_off'=>(float)$invoice['round_off'],
        'loyalty'=>0.0,
        'grand'=>(float)$invoice['grand_total'],
        'settlement'=>$settlement
    ];
    }
/** Receipt helpers: one database snapshot feeds PDF and native-agent commands. */
function automobile_receipt_ascii(string $value):string {
    $value=str_replace(['₹','–','—','•',"\r","\t"],['Rs. ','-','-','*','',' '],$value);
    if(function_exists('iconv'))$value=@iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$value)?:$value;
    return trim(preg_replace('/[^\x20-\x7E]/','?',str_replace("\n",' ',$value))??'');
}
function automobile_receipt_wrap(string $value,int $columns):array {
    $value=automobile_receipt_ascii($value);
    if($value==='')return [];
    return explode("\n",wordwrap($value,$columns,"\n",true));
}
function automobile_receipt_money($n):string{return number_format((float)$n,2,'.',',');}
function automobile_receipt_lines(array $meta,array $rows,array $groups,array $config,string $paper):array {
    $cols=$paper==='T58'?32:42;
    $output=[];
    $add=static function(string $text='',bool $bold=false,string $align='left')use(&$output,$cols):void {
        $output[]=['text'=>substr(automobile_receipt_ascii($text),0,$cols),'bold'=>$bold,'align'=>$align];
    };
    $wrapped=static function(string $text,bool $bold=false,string $align='left')use(&$add,$cols):void {
        foreach(automobile_receipt_wrap($text,$cols) as $line)$add($line,$bold,$align);
    };
    $rule=str_repeat('-', $cols);
    if(isset($config['elements'])){
        $values=[];
        foreach(['company','branch','company_address','company_mobile','company_email','gstin','title','number','date','customer','customer_code','customer_address','customer_mobile','customer_gstin','cashier','terms','footer','remarks','signatory'] as $key)$values[$key]=(string)($meta[$key]??'');
        foreach(['subtotal','discount','taxable','gst','round_off','grand'] as $key)$values[$key]=automobile_receipt_money($meta[$key]??0);
        $values['paid']=automobile_receipt_money($meta['settlement']['allocated']??0);$values['balance']=automobile_receipt_money($meta['settlement']['due']??0);
        $due=(float)($meta['settlement']['due']??0);
        foreach($config['elements'] as $element){
            switch($element['type']){
            case 'text':
                $text=preg_replace_callback('/\{([a-z_]+)\}/',static fn($m)=>$values[$m[1]]??'', $element['value']);
                foreach(explode("\n",$text) as $part)$wrapped($part,$element['bold'],$element['align']);break;
            case 'separator':$add($rule);break;
            case 'blank':$add('');break;
            case 'table':
    foreach($rows as $index=>$row){
        $code=$row['product_code']?:($row['charge_code']?:'SERVICE');
        $wrapped(($index+1).'. '.(string)$row['description'],true);
        $qty=rtrim(rtrim(number_format((float)$row['quantity'],3,'.',''),'0'),'.');
        $unit=(string)($row['unit_symbol']??'');
        $rate=automobile_receipt_money($row['rate']);$line=automobile_receipt_money($row['line_total']);
        $left=$qty.($unit?' '.$unit:'').' x '.$rate;
        $space=$cols-strlen($left)-strlen($line);
        if($space<1){$add($left);$add($line,false,'right');}
        else $add($left.str_repeat(' ',$space).$line);
        if($config['show_items_gst'] && (float)$row['gst_rate']>0) {
            $add('  GST '.number_format((float)$row['gst_rate'],2).'% / Tax '.automobile_receipt_money($row['tax_amount']));
        }
    }
                break;
            case 'summary':
    $details=[
      ['Subtotal',$meta['subtotal']],
      ['Discount',$meta['discount']],
      ['Taxable',$meta['taxable']],
      ['GST',$meta['gst']],
    ];
    foreach($details as [$label,$value]){
        if($label!=='Subtotal' && abs((float)$value)<.005)continue;
        $right=automobile_receipt_money($value);$space=max(1,$cols-strlen($label)-strlen($right));
        $add($label.str_repeat(' ',$space).$right);
    }
    if(abs((float)$meta['round_off'])>=.005){
        $right=automobile_receipt_money($meta['round_off']);$add('Round Off'.str_repeat(' ',max(1,$cols-9-strlen($right))).$right);
    }
    if(abs((float)$meta['loyalty'])>=.005){
        $right=automobile_receipt_money($meta['loyalty']);$add('Loyalty'.str_repeat(' ',max(1,$cols-7-strlen($right))).$right);
    }
    $right=automobile_receipt_money($meta['grand']);
    $add('TOTAL'.str_repeat(' ',max(1,$cols-5-strlen($right))).$right,true);
                break;
            case 'payments':
    if($config['show_payments'] && $meta['type']==='SALE'){
        $right=automobile_receipt_money($meta['settlement']['allocated']??0);
        $add('Settled'.str_repeat(' ',max(1,$cols-7-strlen($right))).$right);
        $right=automobile_receipt_money($due);
        $add('BALANCE'.str_repeat(' ',max(1,$cols-7-strlen($right))).$right,true);
    }
                break;
            case 'tax_summary':
    if($config['show_tax_breakup'] && $meta['tax_mode']==='GST' && count($groups)){
        $add($rule);$add('TAX SUMMARY',true);
        foreach($groups as $g){
            $wrapped(number_format((float)$g['rate'],2).'% Base '.automobile_receipt_money($g['taxable']).' Tax '.automobile_receipt_money($g['tax']));
        }
    }
                break;
            }
        }
        return $output;
    }
    if($config['header_text']!=='')$wrapped($config['header_text'],true,'center');
    $wrapped($meta['company'],true,'center');
    $wrapped($meta['branch'],false,'center');
    if($config['show_address'] && $meta['company_address'])$wrapped($meta['company_address'],false,'center');
    if($meta['company_mobile'])$wrapped('Phone: '.$meta['company_mobile'],false,'center');
    if($config['show_gstin'] && $meta['gstin'])$wrapped('GSTIN: '.$meta['gstin'],false,'center');
    $add($rule);
    $add($meta['title'],true,'center');
    $wrapped('No: '.$meta['number'],true);
    $add('Date: '.$meta['date']);
    if($config['show_customer']){
        $wrapped('Customer: '.$meta['customer']);
        if($meta['customer_mobile'])$wrapped('Mobile: '.$meta['customer_mobile']);
        if($config['show_address'] && $meta['customer_address'])$wrapped('Address: '.$meta['customer_address']);
    }
    if($config['show_vehicle']){
        if($meta['job'])$wrapped('Job: '.$meta['job']);
        if($meta['vehicle'])$wrapped('Vehicle: '.$meta['vehicle']);
        if($meta['vehicle_model'])$wrapped('Model: '.$meta['vehicle_model']);
    }
    $add($rule);
    foreach($rows as $index=>$row){
        $code=$row['product_code']?:($row['charge_code']?:'SERVICE');
        $wrapped(($index+1).'. '.(string)$row['description'],true);
        $qty=rtrim(rtrim(number_format((float)$row['quantity'],3,'.',''),'0'),'.');
        $unit=(string)($row['unit_symbol']??'');
        $rate=automobile_receipt_money($row['rate']);$line=automobile_receipt_money($row['line_total']);
        $left=$qty.($unit?' '.$unit:'').' x '.$rate;
        $space=$cols-strlen($left)-strlen($line);
        if($space<1){$add($left);$add($line,false,'right');}
        else $add($left.str_repeat(' ',$space).$line);
        if($config['show_items_gst'] && (float)$row['gst_rate']>0) {
            $add('  GST '.number_format((float)$row['gst_rate'],2).'% / Tax '.automobile_receipt_money($row['tax_amount']));
        }
    }
    $add($rule);
    $due=(float)($meta['settlement']['due']??0);
    $details=[
      ['Subtotal',$meta['subtotal']],
      ['Discount',$meta['discount']],
      ['Taxable',$meta['taxable']],
      ['GST',$meta['gst']],
    ];
    foreach($details as [$label,$value]){
        if($label!=='Subtotal' && abs((float)$value)<.005)continue;
        $right=automobile_receipt_money($value);$space=max(1,$cols-strlen($label)-strlen($right));
        $add($label.str_repeat(' ',$space).$right);
    }
    if(abs((float)$meta['round_off'])>=.005){
        $right=automobile_receipt_money($meta['round_off']);$add('Round Off'.str_repeat(' ',max(1,$cols-9-strlen($right))).$right);
    }
    if(abs((float)$meta['loyalty'])>=.005){
        $right=automobile_receipt_money($meta['loyalty']);$add('Loyalty'.str_repeat(' ',max(1,$cols-7-strlen($right))).$right);
    }
    $right=automobile_receipt_money($meta['grand']);
    $add('TOTAL'.str_repeat(' ',max(1,$cols-5-strlen($right))).$right,true);
    if($config['show_payments'] && $meta['type']==='SALE'){
        $right=automobile_receipt_money($meta['settlement']['allocated']??0);
        $add('Settled'.str_repeat(' ',max(1,$cols-7-strlen($right))).$right);
        $right=automobile_receipt_money($due);
        $add('BALANCE'.str_repeat(' ',max(1,$cols-7-strlen($right))).$right,true);
    }
    if($config['show_tax_breakup'] && $meta['tax_mode']==='GST' && count($groups)){
        $add($rule);$add('TAX SUMMARY',true);
        foreach($groups as $g){
            $wrapped(number_format((float)$g['rate'],2).'% Base '.automobile_receipt_money($g['taxable']).' Tax '.automobile_receipt_money($g['tax']));
        }
    }
    $add($rule);
    if($meta['terms'])$wrapped($meta['terms']);
    $wrapped($config['footer_text']!==''?$config['footer_text']:($meta['footer']?:'Thank you for your business'),false,'center');
    $add('');
    return $output;
}

$taxGroups = [];
foreach ($items as $row) {
    $rate = (float)$row['gst_rate'];
    $key = number_format($rate, 2, '.', '');
    if (!isset($taxGroups[$key])) {
        $taxGroups[$key] = ['rate' => $rate, 'taxable' => 0.0, 'tax' => 0.0];
    }
    $taxGroups[$key]['taxable'] += (float)$row['taxable'];
    $taxGroups[$key]['tax'] += (float)$row['tax_amount'];
}
ksort($taxGroups, SORT_NUMERIC);
    $typeKey=$isQuote?'QUOTE':'SALE';
    if(in_array($paper,['T58','T80'],true)){
        $printStage='thermal command generation';
        $thermal=$previewDefinition??invoice_template_resolve($pdo,$branchId,$typeKey,$paper,'P')??automobile_thermal_starter($paper);
        $thermal=automobile_thermal_normalize($thermal,$paper);
        $lines=automobile_receipt_lines($meta,$items,$taxGroups,$thermal,$paper);
        $commands=[];
        if($preview)$commands[]=['type'=>'text','value'=>'SAMPLE PREVIEW - NOT AN INVOICE','align'=>'center','bold'=>true,'size'=>'normal'];
        foreach($lines as $line)$commands[]=['type'=>'text','value'=>$line['text'],'align'=>$line['align'],'bold'=>$line['bold'],'size'=>'normal'];
        if($thermal['print']['feed_lines'])$commands[]=['type'=>'feed','lines'=>$thermal['print']['feed_lines']];
        if($thermal['print']['auto_cut'])$commands[]=['type'=>'cut'];
        while(ob_get_level()>0)ob_end_clean();
        header_remove('Content-Type');header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success'=>true,'message'=>'Thermal commands ready.','data'=>['commands'=>$commands,'width_mm'=>$paper==='T58'?58:80,'copies'=>$thermal['print']['copies']]],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);exit;
    }
    $printStage='load FPDF';
    if(!class_exists('FPDF')){
        foreach([
            __DIR__.'/vendor/setasign/fpdf/fpdf.php',
            __DIR__.'/vendor/fpdf/fpdf.php',
            __DIR__.'/vendor/fpdf.php',
            __DIR__.'/fpdf/fpdf.php'
        ] as $library){
            if(is_file($library)){require_once $library;if(class_exists('FPDF'))break;}
        }
    }
    if(!class_exists('FPDF')) distributorOriginalPrintError('FPDF library missing in vendor. Restore the project vendor directory.',500);

/** A4-landscape logical canvas, uniformly scaled for requested A4/A5 orientation. */
final class AutomobileSalesPDF extends FPDF
{
    private const X = 7.0;
    private const W = 283.0;
    private const HEADER_Y = 66.0;
    private const HEADER_H = 9.0;
    private const ROW_Y = 75.0;
    private const ROW_END = 155.0;
    // width total = 283 mm; service-charge rows share the same table.
    private const COLS = [10.0, 20.0, 80.0, 17.0, 17.0, 25.0, 23.0, 31.0, 20.0, 40.0];
    private const LABELS = ['No', 'Code', 'Product / Service Description', 'Qty', 'Unit', 'Rate', 'Disc.', 'Taxable', 'GST %', 'Amount'];

    private array $meta;
    private string $sizeChoice;
    private string $orientationChoice;
    private bool $continued = false;
    private bool $taxAnnex = false;

    public function __construct(array $meta, string $size, string $orientation)
    {
        parent::__construct($orientation, 'mm', $size);
        $this->meta = $meta;
        $this->sizeChoice = $size;
        $this->orientationChoice = $orientation;
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetTitle($meta['title'] . ' - ' . $meta['number']);
        $this->SetAuthor($meta['company']);
        $this->SetCreator('Automobile ERP - FPDF');
    }

    // Core fonts cannot print Tamil/Unicode. Use a safe Windows-1252 fallback.
    private function enc(string $text): string
    {
        $text = str_replace(["\r", "\t", "₹", "–", "—", "•"], ['', ' ', 'Rs. ', '-', '-', '-'], $text);
        $out = function_exists('iconv') ? @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) : false;
        return $out !== false ? $out : preg_replace('/[^\x20-\x7e\n]/', '?', $text);
    }
    private function amount(float $value, int $digits = 2): string
    {
        return number_format($value, $digits, '.', ',');
    }
    private function drawText(float $x, float $y, float $w, float $h, string $s,
                          float $font = 8, string $weight = '', string $align = 'L'): void
    {
        $s = $this->enc(preg_replace('/\s+/u', ' ', trim($s)) ?: '');
        $this->SetFont('Arial', $weight, $font);
        $maxWidth = max(1, $w - 1.2);
        while ($font > 5.6 && $this->GetStringWidth($s) > $maxWidth) {
            $font -= .35;
            $this->SetFont('Arial', $weight, $font);
        }
        if ($this->GetStringWidth($s) > $maxWidth) {
            while (strlen($s) > 0 && $this->GetStringWidth($s . '...') > $maxWidth) {
                $s = substr($s, 0, -1);
            }
            $s .= '...';
        }
        $this->SetXY($x, $y);
        $this->Cell($w, $h, $s, 0, 0, $align);
    }
    /** Wrap a line without letting description text cross its border. */
    private function wrap(string $text, float $width, float $font = 8): array
    {
        $this->SetFont('Arial', '', $font);
        $value = str_replace(["\r\n", "\r"], "\n", $text);
        $result = [];
        foreach (explode("\n", $value) as $paragraph) {
            $words = preg_split('/\s+/u', trim($paragraph)) ?: [];
            $line = '';
            foreach ($words as $word) {
                $word = $this->enc($word);
                // Split an exceptionally long unbroken SKU/word.
                while ($word !== '' && $this->GetStringWidth($word) > $width) {
                    $piece = '';
                    while ($word !== '' && $this->GetStringWidth($piece . $word[0]) <= $width) {
                        $piece .= $word[0];
                        $word = substr($word, 1);
                    }
                    if ($line !== '') { $result[] = $line; $line = ''; }
                    if ($piece === '') { $piece = $word[0]; $word = substr($word, 1); }
                    $result[] = $piece;
                }
                if ($word === '') continue;
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->GetStringWidth($candidate) > $width) {
                    $result[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }
            $result[] = $line;
        }
        return $result ?: [''];
    }
    private function scaledPage(): void
    {
        // The reference invoice uses 297x210 logical mm on every paper format.
        $logicalW = 297.0;
        $logicalH = 210.0;
        $pad = $this->sizeChoice === 'A4' && $this->orientationChoice === 'L' ? 0.0 : 3.0;
        $scale = min(($this->w - 2 * $pad) / $logicalW,
                     ($this->h - 2 * $pad) / $logicalH, 1.0);
        $offsetX = ($this->w - $logicalW * $scale) / 2;
        $offsetY = ($this->h - $logicalH * $scale) / 2;
        $ty = $this->h * (1 - $scale) - $offsetY;
        $this->_out(sprintf('q %.6F 0 0 %.6F %.4F %.4F cm',
            $scale, $scale, $offsetX * $this->k, $ty * $this->k));
    }
    public function Header(): void
    {
        $this->scaledPage();
        $this->SetDrawColor(45, 52, 62);
        $this->SetTextColor(22, 30, 42);
        $this->SetLineWidth(.22);
        if ($this->taxAnnex) {
            $this->drawText(7, 7, 283, 8, 'GST RATE DETAILS - ' . $this->meta['number'], 13, 'B', 'C');
            $this->Line(7, 17, 290, 17);
            return;
        }
        $m = $this->meta;
        $this->drawText(7, 4.7, 283, 8.0,
            $m['title'] . ($this->continued ? ' - CONTINUED' : ''), 13.4, 'B', 'C');
        $this->Rect(7, 15, 283, 41);
        $this->Line(119, 15, 119, 56);
        $this->Line(218, 15, 218, 56);
        $companyX = 9.3;
        if ($m['logo']) {
            try {
                $this->Image($m['logo'], 9, 21, 21, 19);
                $companyX = 32;
            } catch (Throwable $ignore) { $companyX = 9.3; }
        }
        $this->drawText($companyX, 16.7, 117 - $companyX, 7, $m['company'], 12, 'B');
        $this->drawText($companyX, 24, 117 - $companyX, 5, $m['branch'], 8.5, 'B');
        $addressLines = $this->wrap($m['company_address'], 106, 7.6);
        foreach (array_slice($addressLines, 0, 2) as $i => $line) {
            $this->drawText(9.3, 32.0 + $i * 4.1, 107, 4.1, $line, 7.6);
        }
        $this->drawText(9.3, 42, 107, 4.5, 'Ph: ' . ($m['company_mobile'] ?: '-'), 7.9);
        $this->drawText(9.3, 47.4, 107, 5.0, 'GSTIN: ' . ($m['gstin'] ?: 'N/A'), 7.9, 'B');

        $this->drawText(121, 16.6, 95, 5.5, 'BILL TO', 8.2, 'B');
        $this->drawText(121, 22, 95, 5.8, $m['customer'], 10.8, 'B');
        $customerLines = $this->wrap($m['customer_address'], 94, 7.6);
        foreach (array_slice($customerLines, 0, 2) as $i => $line) {
            $this->drawText(121, 29 + $i * 4.2, 94, 4.2, $line, 7.6);
        }
        $this->drawText(121, 40.6, 94, 4.4, 'Mobile: ' . ($m['customer_mobile'] ?: '-'), 7.9);
        $this->drawText(121, 46.4, 94, 5, 'GSTIN: ' . ($m['customer_gstin'] ?: '-'), 7.9, 'B');

        foreach ([
            ['Number', $m['number']],
            ['Date', $m['date']],
            ['Type', $m['tax_mode']],
            ['Cashier', $m['cashier'] ?: '-'],
        ] as $i => $pair) {
            $y = 19 + 8.7 * $i;
            $this->drawText(220, $y, 20, 5, $pair[0], 8.1);
            $this->drawText(240.5, $y, 47.5, 5, $pair[1], 8.4, $i === 0 ? 'B' : '');
        }

        $this->Rect(7, 56, 283, 10);
        $jobText = $m['job'] !== '' ? 'Job: ' . $m['job'] : 'Customer: ' . $m['customer_code'];
        $vehicleText = $m['vehicle'] !== '' ? 'Vehicle: ' . $m['vehicle'] : 'Document: ' . $m['type'];
        $this->drawText(9, 58.5, 77, 5.3, $jobText, 8.5, 'B');
        $this->drawText(87, 58.5, 90, 5.3, $vehicleText, 8.4, 'B');
        $this->drawText(180, 58.5, 108, 5.3, $m['vehicle_model'] !== '' ? $m['vehicle_model'] :
            ($m['odometer'] !== '' ? 'Odometer: ' . $m['odometer'] : ''), 8.1);

        $this->SetFillColor(239, 242, 246);
        $x = self::X;
        foreach (self::COLS as $i => $w) {
            $this->Rect($x, self::HEADER_Y, $w, self::HEADER_H, 'DF');
            $this->drawText($x + .7, self::HEADER_Y + 1.6, $w - 1.4, 5.7,
                self::LABELS[$i], $i === 2 ? 8.2 : 7.5, 'B', $i === 2 ? 'L' : 'C');
            $x += $w;
        }
    }
    public function Footer(): void
    {
        // Restore the graphics-state saved by beginScaledPage() before next page.
        $this->SetFont('Arial', '', 7.3);
        $this->drawText(7, 203.3, 283, 4, 'Page ' . $this->PageNo() . ' / {nb}', 7.3, '', 'R');
        $this->_out('Q');
    }
    private function itemHeight(array $item): float
    {
        $lines = $this->wrap((string)$item['description'], self::COLS[2] - 3, 8.1);
        return max(8.9, 4.1 + count($lines) * 4.7);
    }
    private function itemRow(array $item, int $number, float $y): float
    {
        $h = $this->itemHeight($item);
        $values = [
            (string)$number,
            (string)($item['product_code'] ?: $item['charge_code'] ?: 'SERVICE'),
            '',
            rtrim(rtrim(number_format((float)$item['quantity'], 3, '.', ''), '0'), '.'),
            (string)($item['unit_symbol'] ?: ($item['line_type'] === 'CHARGE' ? 'Service' : '-')),
            $this->amount((float)$item['rate'], 2),
            ((int)$item['discount_type'] === 1)
                ? $this->amount((float)$item['discount_value']) . '%'
                : $this->amount((float)$item['discount_value']),
            $this->amount((float)$item['taxable']),
            $this->amount((float)$item['gst_rate']) . '%',
            $this->amount((float)$item['line_total']),
        ];
        $x = self::X;
        foreach (self::COLS as $i => $w) {
            $this->Rect($x, $y, $w, $h);
            if ($i === 2) {
                $this->drawText($x + 1.3, $y + .35, $w - 2.6, 2.8, $item['line_type'] === 'CHARGE' ? 'SERVICE' : 'PRODUCT', 6.2, 'B');
                $lines = $this->wrap((string)$item['description'], $w - 3, 8.1);
                foreach ($lines as $row => $line) {
                    $this->drawText($x + 1.3, $y + 3.6 + $row * 4.7,
                        $w - 2.6, 4.7, $line, 8.1);
                }
            } else {
                $this->drawText($x + 1, $y + 2.1, $w - 2, 4.4, $values[$i], 8.1, '',
                    in_array($i, [3, 5, 6, 7, 8, 9], true) ? 'R' : 'C');
            }
            $x += $w;
        }
        return $h;
    }
    private function blankGrid(float $from): void
    {
        if ($from >= self::ROW_END) return;
        $this->Line(self::X, $from, self::X + self::W, $from);
        $x = self::X;
        $this->Line($x, $from, $x, self::ROW_END);
        foreach (self::COLS as $width) {
            $x += $width;
            $this->Line($x, $from, $x, self::ROW_END);
        }
        $this->Line(self::X, self::ROW_END, self::X + self::W, self::ROW_END);
    }
    public function printInvoice(array $items, array $taxGroups): void
    {
        $this->AddPage();
        $y = self::ROW_Y;
        foreach ($items as $i => $item) {
            $height = $this->itemHeight($item);
            if ($height > self::ROW_END - self::ROW_Y) {
                throw new RuntimeException('A sales item description is too long for the page.');
            }
            if ($y + $height > self::ROW_END + .0001) {
                $this->blankGrid($y);
                $this->drawText(7, 157, 283, 7, 'Item details continued on next page.', 8, 'B', 'R');
                $this->continued = true;
                $this->AddPage();
                $y = self::ROW_Y;
            }
            $y += $this->itemRow($item, $i + 1, $y);
        }
        $this->blankGrid($y);
        $this->finalSummary($taxGroups);
        if (count($taxGroups) > 4) $this->taxGroupAnnex($taxGroups);
    }
    private function finalSummary(array $taxGroups): void
    {
        $m = $this->meta;
        $this->SetFillColor(239, 242, 246);
        $this->Rect(7, 155, 283, 12);
        $this->drawText(9, 156.5, 60, 5, 'INVOICE TOTALS', 9, 'B');
        $this->drawText(76, 156.5, 47, 5, 'Taxable: Rs. ' . $this->amount($m['taxable']), 8, 'B');
        $this->drawText(126, 156.5, 42, 5, 'GST: Rs. ' . $this->amount($m['gst']), 8, 'B');
        $this->drawText(171, 156.5, 39, 5, 'Round: ' . $this->amount($m['round_off']), 8);
        $this->drawText(212, 156.5, 75, 5, 'TOTAL: Rs. ' . $this->amount($m['grand']), 11, 'B', 'R');
        $this->drawText(9, 162.0, 278, 4, 'Subtotal: Rs. ' . $this->amount($m['subtotal']) .
            '      Discount (incl. overall): Rs. ' . $this->amount($m['discount']) .
            '      Loyalty redeemed: Rs. ' . $this->amount($m['loyalty']), 7.8);

        // Three independent panels. All values come from saved transactions.
        $this->Rect(7, 167, 94, 35);
        $this->Rect(101, 167, 94, 35);
        $this->Rect(195, 167, 95, 35);
        $this->drawText(9, 168, 90, 5, 'GST RATE SUMMARY', 8.6, 'B');
        $this->Line(7, 173, 101, 173);
        if ($m['tax_mode'] === 'NON_GST') {
            $this->drawText(9, 177, 90, 5, 'Non-GST invoice', 8.2);
        } elseif (count($taxGroups) > 4) {
            $this->drawText(9, 177, 90, 5, 'Full GST breakup on attached page', 8.0);
        } else {
            $n = 0;
            foreach ($taxGroups as $group) {
                $s = $this->amount((float)$group['rate']) . '%  Base ' .
                    $this->amount((float)$group['taxable']) . ' / GST ' .
                    $this->amount((float)$group['tax']);
                $this->drawText(9, 174.4 + $n * 5.0, 90, 5, $s, 7.8);
                $n++;
            }
        }
        $this->drawText(103, 168, 90, 5, 'PAYMENTS & BALANCE', 8.6, 'B');
        $this->Line(101, 173, 195, 173);
        if ($m['type'] === 'QUOTE') {
            $this->drawText(103, 178, 90, 5, 'Quotation - no payment recorded', 8.0);
        } else {
            $s = $m['settlement'];
            $this->drawText(103, 174, 88, 4.5, 'Receipt applied: Rs. ' . $this->amount((float)$s['receipt_applied']), 7.8);
            $this->drawText(103, 179, 88, 4.5, 'Wallet applied: Rs. ' . $this->amount((float)$s['wallet_applied']), 7.8);
            $this->drawText(103, 184, 88, 4.5, 'Settlement discount: Rs. ' . $this->amount((float)$s['settlement_discount']), 7.8);
            $this->drawText(103, 189, 88, 4.5, 'Return adjustment: Rs. ' . $this->amount((float)$s['returned']), 7.8);
            $this->drawText(103, 194.2, 88, 5, 'BALANCE DUE: Rs. ' . $this->amount((float)$s['due']), 9, 'B');
        }
        $this->drawText(197, 168, 91, 5, 'AUTHORISED SIGNATORY', 8.6, 'B');
        $this->Line(195, 173, 290, 173);
        if ($m['signature']) {
            try { $this->Image($m['signature'], 228, 176, 36, 14); } catch (Throwable $ignore) {}
        }
        $this->drawText(197, 190.3, 91, 5, $m['signatory'] ?: $m['company'], 8.6, 'B', 'C');
        $note = $m['remarks'] !== '' ? 'Note: ' . $m['remarks'] :
            ($m['footer'] !== '' ? $m['footer'] : ($m['terms'] !== '' ? $m['terms'] : 'Thank you for your business.'));
        $this->drawText(197, 196, 91, 4, $note, 7, '', 'C');
    }
    private function taxGroupAnnex(array $groups): void
    {
        $this->taxAnnex = true;
        $rowsPerPage = 29;
        $i = 0;
        foreach ($groups as $g) {
            if ($i % $rowsPerPage === 0) {
                $this->AddPage();
                $this->SetFillColor(239, 242, 246);
                $this->Rect(20, 24, 257, 9, 'DF');
                $x = 20;
                foreach ([60, 90, 107] as $j => $width) {
                    $this->drawText($x + 2, 26, $width - 4, 5,
                        ['GST Rate', 'Taxable Amount (Rs.)', 'GST Amount (Rs.)'][$j], 9, 'B');
                    $x += $width;
                }
            }
            $y = 33 + ($i % $rowsPerPage) * 5.4;
            $this->Rect(20, $y, 60, 5.4);
            $this->Rect(80, $y, 90, 5.4);
            $this->Rect(170, $y, 107, 5.4);
            $this->drawText(22, $y + .2, 56, 4.8, $this->amount((float)$g['rate']) . '%', 8.6);
            $this->drawText(82, $y + .2, 85, 4.8, $this->amount((float)$g['taxable']), 8.6, '', 'R');
            $this->drawText(172, $y + .2, 102, 4.8, $this->amount((float)$g['tax']), 8.6, '', 'R');
            $i++;
        }
        $this->taxAnnex = false;
    }
}



/**
 * FPDF renderer for the Invoice Designer. Called from sales-print.php after the
 * saved invoice/rows/totals are loaded and the logged-in branch is authorized.
 * Design canvas is always 297x210 logical mm; A4/A5/P/L are uniformly scaled.
 */
final class AutomobileTemplateInvoicePDF extends FPDF {
    private array $template;
    // FPDF 1.9 already declares protected $metadata for PDF properties.
    // Use a distinct name for the invoice data to prevent a PHP fatal error.
    private array $invoiceData;
    private string $paperChoice;
    private string $orientationChoice;
    private bool $continued=false;
    private string $elementFont='Arial';
    private string $elementStyle='';
    private array $table;
    private array $summary;

    public function __construct(array $template,array $metadata,string $paper,string $orientation){
        parent::__construct($orientation,'mm',$paper);
        $this->template=$template;$this->invoiceData=$metadata;
        $this->paperChoice=$paper;$this->orientationChoice=$orientation;
        foreach($template['elements'] as $e){
            if($e['kind']==='table')$this->table=$e;
            if($e['kind']==='summary')$this->summary=$e;
        }
        $this->SetAutoPageBreak(false);$this->AliasNbPages();
        $this->SetTitle($metadata['title'].' - '.$metadata['number']);
        $this->SetAuthor($metadata['company']);
    }
    private function safe(string $str): string {
        $str=str_replace(["\r","\t","₹","–","—","•"],['',' ','Rs. ','-','-','-'],$str);
        $out=function_exists('iconv')?@iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$str):false;
        return $out===false?preg_replace('/[^\x20-\x7e\n]/','?',$str):$out;
    }
    private function money($num):string {return number_format((float)$num,2,'.',',');}
    private function tokenText(string $value):string {
        $m=$this->invoiceData;
        $tokens=[
            'title'=>$m['title'],'number'=>$m['number'],'date'=>$m['date'],
            'company'=>$m['company'],'branch'=>$m['branch'],
            'company_address'=>$m['company_address'],'company_mobile'=>$m['company_mobile'],
            'company_email'=>$m['company_email'],'gstin'=>$m['gstin'],
            'customer'=>$m['customer'],'customer_code'=>$m['customer_code'],
            'customer_address'=>$m['customer_address'],'customer_mobile'=>$m['customer_mobile'],
            'customer_gstin'=>$m['customer_gstin'],'cashier'=>$m['cashier'],
            'job'=>$m['job'],'vehicle'=>$m['vehicle'],'vehicle_model'=>$m['vehicle_model'],
            'odometer'=>$m['odometer'],'signatory'=>$m['signatory'],
            'footer'=>$m['footer'],'terms'=>$m['terms'],'remarks'=>$m['remarks'],
            'subtotal'=>$this->money($m['subtotal']),'discount'=>$this->money($m['discount']),
            'taxable'=>$this->money($m['taxable']),'gst'=>$this->money($m['gst']),
            'round_off'=>$this->money($m['round_off']),'loyalty'=>$this->money($m['loyalty']),
            'grand'=>$this->money($m['grand']),
            'paid'=>$this->money($m['settlement']['allocated']??0),
            'balance'=>$this->money($m['settlement']['due']??0),
        ];
        return (string)preg_replace_callback('/\{([a-z_]+)\}/',static fn($match)=>$tokens[$match[1]]??'', $value);
    }
    private function singleText(float $x,float $y,float $w,float $h,string $value,float $size=9,bool $bold=false,string $align='L'):void {
        $value=$this->safe(preg_replace('/\s+/u',' ',trim($value))??'');
        $font=max(5.2,$size);$style=($bold?'B':'').$this->elementStyle;
        $this->SetFont($this->elementFont,$style,$font);
        $max=max(1,$w-1.2);
        while($font>5.5 && $this->GetStringWidth($value)>$max){$font-=.3;$this->SetFont($this->elementFont,$style,$font);}
        while($value!=='' && $this->GetStringWidth($value)>$max){$value=substr($value,0,-1);}
        $this->SetXY($x,$y);$this->Cell($w,$h,$value,0,0,$align);
    }
    private function wrap(string $str,float $maxWidth,float $font):array {
        $this->SetFont($this->elementFont,'',$font);
        $lines=[];
        foreach(explode("\n",str_replace(["\r\n","\r"],"\n",$str)) as $paragraph){
            $words=preg_split('/\s+/u',trim($paragraph))?:[];
            $cur='';
            foreach($words as $word){
                $word=$this->safe($word);
                while($word!==''&&$this->GetStringWidth($word)>$maxWidth){
                    if($cur!==''){$lines[]=$cur;$cur='';}
                    $chunk='';
                    while($word!==''&&$this->GetStringWidth($chunk.$word[0])<=$maxWidth){$chunk.=$word[0];$word=substr($word,1);}
                    if($chunk===''){$chunk=$word[0];$word=substr($word,1);}
                    $lines[]=$chunk;
                }
                if($word==='')continue;
                $candidate=$cur===''?$word:$cur.' '.$word;
                if($cur!==''&&$this->GetStringWidth($candidate)>$maxWidth){$lines[]=$cur;$cur=$word;}
                else $cur=$candidate;
            }
            if($cur!==''||!$words)$lines[]=$cur;
        }
        return $lines?:[''];
    }
    private function coordinateScale():void {
        $pad=$this->paperChoice==='A4'&&$this->orientationChoice==='L'?0:3;
        $factor=min(($this->w-2*$pad)/297,($this->h-2*$pad)/210,1);
        $left=($this->w-297*$factor)/2;
        $top=($this->h-210*$factor)/2;
        $ty=$this->h*(1-$factor)-$top;
        $this->_out(sprintf('q %.6F 0 0 %.6F %.4F %.4F cm',$factor,$factor,$left*$this->k,$ty*$this->k));
    }
    private function applyJsonStyle(array $e):void {
        $rgb=static fn(string $c):array=>[hexdec(substr($c,1,2)),hexdec(substr($c,3,2)),hexdec(substr($c,5,2))];
        $this->SetTextColor(...$rgb($e['color']??'#161E2A'));
        $this->SetDrawColor(...$rgb($e['border_color']??'#2D343E'));
        $this->SetFillColor(...$rgb($e['fill_color']??'#FFFFFF'));
        $this->SetLineWidth($e['line_width']??.2);
        $this->elementFont=$e['font']??'Arial';
        $this->elementStyle=(!empty($e['italic'])?'I':'').(!empty($e['underline'])?'U':'');
    }
    private function drawJsonElement(array $e):void {
        $this->applyJsonStyle($e);$type=$e['kind'];
        $x=(float)$e['x'];$y=(float)$e['y'];$w=(float)$e['w'];$h=(float)$e['h'];
        if($type==='text'){
            if(isset($e['fill_color']))$this->Rect($x,$y,$w,$h,'F');
            $text=$this->tokenText((string)$e['text']);
            if($this->continued && strpos((string)$e['text'],'{title}')!==false)$text.=' - CONTINUED';
            $this->singleText($x,$y,$w,$h,$text,(float)$e['size'],(bool)$e['bold'],(string)$e['align']);
        }elseif($type==='box'){$this->Rect($x,$y,$w,$h,isset($e['fill_color'])?'DF':'D');
        }elseif($type==='line'){$this->Line($x,$y,$x+$w,$y+$h);
        }elseif(in_array($type,['logo','signature'],true)&&!empty($this->invoiceData[$type])){
            try{$this->Image($this->invoiceData[$type],$x,$y,$w,$h);}catch(Throwable $ignore){}
        }
    }
    public function Header():void {
        $this->coordinateScale();
        foreach($this->template['elements'] as $e){
            if(in_array($e['kind'],['table','summary'],true)||!empty($e['final_only']))continue;
            $this->drawJsonElement($e);
        }
        $this->tableHeader();
    }
    public function Footer():void {
        $this->applyJsonStyle([]);
        $preview=str_starts_with($this->invoiceData['number'],'PREVIEW-');
        if($preview||($this->template['show_page_numbers']??true))$this->singleText(7,204,283,4,($preview?'SAMPLE PREVIEW - NOT AN INVOICE | ':'').'Page '.$this->PageNo().' / {nb}',7,false,'R');
        $this->_out('Q');
    }
    private function columnWidths():array {
        $cols=$this->table['columns'];$all=invoice_template_columns();$sum=0;
        foreach($cols as $c)$sum+=$this->table['column_styles'][$c]['weight']??$all[$c][1];
        $widths=[];
        foreach($cols as $c)$widths[$c]=$this->table['w']*(($this->table['column_styles'][$c]['weight']??$all[$c][1])/$sum);
        return $widths;
    }
    private function tableHeader():void {
        $e=$this->table;$x=$e['x'];$y=$e['y'];$headHeight=$e['header_height']??8.2;
        $this->applyJsonStyle($e);$color=$e['header_color']??'#EFF2F6';$this->SetFillColor(hexdec(substr($color,1,2)),hexdec(substr($color,3,2)),hexdec(substr($color,5,2)));
        foreach($this->columnWidths() as $key=>$width){
            $this->Rect($x,$y,$width,$headHeight,'DF');
            $this->singleText($x+.6,$y+.6,$width-1.2,$headHeight-1.2,($e['column_styles'][$key]['label']??invoice_template_columns()[$key][0]),($e['header_size']??min(8,(float)$e['size'])),true,$key==='description'?'L':'C');
            $x+=$width;
        }
    }
    private function getValue(string $key,array $row,int $number):string {
        switch($key){
            case 'no':return (string)$number;
            case 'code':return (string)($row['product_code']?:$row['charge_code']?:'SERVICE');
            case 'description':return (string)$row['description'];
            case 'primary_qty':case 'secondary_qty':return rtrim(rtrim(number_format((float)($row[$key]??0),3,'.',''),'0'),'.');
            case 'batch':case 'hsn':case 'secondary_unit':return (string)($row[$key]??'');
            case 'cgst':case 'sgst':case 'igst':case 'tax_amount':return $this->money($row[$key]??0);
            case 'qty':return rtrim(rtrim(number_format((float)$row['quantity'],3,'.',''),'0'),'.');
            case 'unit':return (string)($row['unit_symbol']?:($row['line_type']==='CHARGE'?'Service':'-'));
            case 'rate':return $this->money($row['rate']);
            case 'discount':return ((int)$row['discount_type']===1)?$this->money($row['discount_value']).'%':$this->money($row['discount_value']);
            case 'taxable':return $this->money($row['taxable']);
            case 'gst':return $this->money($row['gst_rate']).'%';
            case 'amount':return $this->money($row['line_total']);
        } return '';
    }
    private function printRow(array $row,int $rowNum,array $descriptionLines,float $y,bool $firstPart):float {
        $e=$this->table;$this->applyJsonStyle($e);$font=(float)$e['size'];$lineHeight=$e['line_height']??max(3.7,$font*.54);
        $h=max($e['row_min_height']??8.3,3.2+count($descriptionLines)*$lineHeight);
        $x=$e['x'];
        foreach($this->columnWidths() as $key=>$w){
            $this->Rect($x,$y,$w,$h,isset($e['fill_color'])?'DF':'D');
            if($key==='description'){
                foreach($descriptionLines as $i=>$part){$this->singleText($x+1.3,$y+1.5+$i*$lineHeight,$w-2.6,$lineHeight,$part,$font,false,$e['column_styles'][$key]['align']??'L');}
            }elseif($firstPart){
                $info=invoice_template_columns()[$key];
                $this->singleText($x+.5,$y+($h-5)/2,$w-1,5,$this->getValue($key,$row,$rowNum),$font,false,$e['column_styles'][$key]['align']??$info[2]);
            }
            $x+=$w;
        }
        return $h;
    }
    private function tableEmptyBottom(float $y):void {
        $e=$this->table;$this->applyJsonStyle($e);$end=$e['y']+$e['h'];$x=$e['x'];
        if($y>$end+.01)throw new RuntimeException('Items table overflowed configured height.');
        if($y>=$end) return;
        $this->Line($x,$y,$x+$e['w'],$y);
        $this->Line($x,$end,$x+$e['w'],$end);
        $this->Line($x,$y,$x,$end);
        foreach($this->columnWidths() as $w){$x+=$w;$this->Line($x,$y,$x,$end);}
    }
    public function renderRows(array $rows,array $taxGroups):void {
        $this->AddPage();
        $table=$this->table;
        $end=$table['y']+$table['h'];
        $start=$table['y']+($table['header_height']??8.2);
        $lineHeight=$table['line_height']??max(3.7,(float)$table['size']*.54);
        $y=$start;
        $columnWidths=$this->columnWidths();
        $maxCharsLines=max(1,(int)floor(($end-$start-4)/$lineHeight));
        foreach($rows as $i=>$r){
            $lines=$this->wrap((string)$r['description'],max(2,$columnWidths['description']-2.8),(float)$table['size']);
            $first=true;
            while($lines){
                $chunk=array_splice($lines,0,$maxCharsLines);
                $rowHeight=max($table['row_min_height']??8.3,3.2+count($chunk)*$lineHeight);
                if($y+$rowHeight>$end+.001){
                    $this->tableEmptyBottom($y);
                    $this->continued=true;$this->AddPage();$y=$start;
                }
                $y+=$this->printRow($r,$i+1,$chunk,$y,$first);
                $first=false;
            }
        }
        $this->tableEmptyBottom($y);
        if(empty($this->summary['custom']))$this->drawSummary($taxGroups);
        foreach($this->template['elements'] as $e)if(!empty($e['final_only']))$this->drawJsonElement($e);
    }
    private function drawSummary(array $groups):void {
        $e=$this->summary;$this->applyJsonStyle($e);$m=$this->invoiceData;
        $x=$e['x'];$y=$e['y'];$w=$e['w'];$h=$e['h'];
        $segment=$w/3;
        for($k=0;$k<3;$k++)$this->Rect($x+$k*$segment,$y,$segment,$h,isset($e['fill_color'])?'DF':'D');
        $font=min(8.5,(float)$e['size']);$left=$x+2;
        $this->singleText($left,$y+1,$segment-4,5,'GST / TAX SUMMARY',9,true);
        if($m['tax_mode']==='NON_GST'){
            $this->singleText($left,$y+8,$segment-4,5,'Non-GST invoice',8);
        }else{
            $r=0;
            foreach($groups as $g){
                if($r>=4){$this->singleText($left,$y+28,$segment-4,5,'More rates: see line items',7);break;}
                $s=$this->money($g['rate']).'%  Base '.$this->money($g['taxable']).'  GST '.$this->money($g['tax']);
                $this->singleText($left,$y+8+$r*5.8,$segment-4,5,$s,$font);$r++;
            }
        }
        $mid=$x+$segment+2;
        $this->singleText($mid,$y+1,$segment-4,5,'INVOICE TOTALS',9,true);
        $a=[['Subtotal',$m['subtotal']],['Discount',$m['discount']],['GST',$m['gst']],['Round Off',$m['round_off']],['Loyalty',$m['loyalty']],['GRAND TOTAL',$m['grand']]];
        foreach($a as $i=>$row){
            $py=$y+7+$i*min(5.9,($h-8)/count($a));
            $this->singleText($mid,$py,$segment*.49,5,$row[0],$font,$i===5);
            $this->singleText($mid+$segment*.49,$py,$segment*.47-2,5,'Rs. '.$this->money($row[1]),$font,$i===5,'R');
        }
        $right=$x+$segment*2+2;
        $this->singleText($right,$y+1,$segment-4,5,'PAYMENT / SIGNATURE',9,true);
        if($m['type']==='SALE'){
            $this->singleText($right,$y+7,$segment-4,5,'Paid / settled: Rs. '.$this->money($m['settlement']['allocated']??0),$font);
            $this->singleText($right,$y+13,$segment-4,5,'Return adj.: Rs. '.$this->money($m['settlement']['returned']??0),$font);
            $this->singleText($right,$y+19,$segment-4,5,'Balance: Rs. '.$this->money($m['settlement']['due']??0),8.8,true);
        }else{$this->singleText($right,$y+7,$segment-4,5,'Quotation – no settlement',8);}
        if(!empty($m['signature'])){
            try{$this->Image($m['signature'],$right+$segment-38,$y+25,32,12);}catch(Throwable $ignore){}
        }
        $this->singleText($right,$y+$h-7,$segment-4,5,$m['signatory']?:$m['company'],8,true,'R');
    }
}
/** Emit the configured FPDF. Header/bytes cleanup belongs here, not to the designer. */
function automobile_invoice_template_output(array $definition,array $meta,array $items,array $taxGroups,string $paper,string $orientation,string $filename):void {
    $pdf=new AutomobileTemplateInvoicePDF($definition,$meta,$paper,$orientation);
    $pdf->renderRows($items,$taxGroups);
    while(ob_get_level()>0)ob_end_clean();
    header_remove('Content-Type');
    header('Cache-Control: private, no-store');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . str_replace('"', '', $filename) . '"');
    $pdf->Output('I',$filename);
    exit;
}

    $selectedTemplate=$previewDefinition??invoice_template_resolve($pdo,$branchId,$typeKey,$paper,$orientation);
    $filename=preg_replace('/[^A-Za-z0-9_-]+/','_', (string)$invoice['document_no']).'.pdf';
    if($selectedTemplate!==null){
        $printStage='original custom invoice template renderer';
        automobile_invoice_template_output($selectedTemplate,$meta,$items,$taxGroups,$paper,$orientation,$filename);
    }
    $printStage='original classic FPDF renderer';
    $pdf=new AutomobileSalesPDF($meta,$paper,$orientation);
    $pdf->printInvoice($items,$taxGroups);
    while(ob_get_level()>0)ob_end_clean();
    header_remove('Content-Type');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="'.str_replace('"','',$filename).'"');
    header('Cache-Control: private, no-store');
    $pdf->Output('I',$filename);
    exit;
} catch(Throwable $error){
    $reference='PRINT-'.date('YmdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
    error_log(sprintf('[distributor-original-design-print][%s] ref=%s stage=%s invoice_id=%d branch=%d paper=%s error=%s file=%s line=%d',
        DISTRIBUTOR_ORIGINAL_DESIGN_BUILD,$reference,$printStage,$id,$branchId,$paper,
        $error->getMessage(),$error->getFile(),$error->getLine()));
    distributorOriginalPrintError('Invoice print failed at '.$printStage.'. Error reference: '.$reference.'. Check PHP server logs.',500);
}
