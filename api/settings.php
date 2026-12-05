<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

/* JSON invoice template validation (kept local to this endpoint). */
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

/* ========================================================================== */
/* COMMON SETTINGS SCOPE                                                       */
/* ========================================================================== */
function settings_scope(array $user, array $data = [])
{
    if ((int) $user['role_type'] !== 2) {
        return positive_id($user['branch_id'], 'branch_id');
    }
    $value = array_key_exists('branch_id', $data)
        ? $data['branch_id']
        : (isset($_GET['branch_id']) ? $_GET['branch_id'] : null);
    if ($value === null || $value === '' || (int) $value === 0) {
        return null;
    }
    $branchId = positive_id($value, 'branch_id');
    $stmt = db()->prepare(
        'SELECT b.id
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :id AND b.status = 1 AND c.status = 1
         LIMIT 1'
    );
    $stmt->execute([':id' => $branchId]);
    if (!$stmt->fetch()) {
        json_error('Active branch was not found.', 404);
    }
    return $branchId;
}
function settings_scope_metadata(array $user, $branchId, bool $includeBranches = false): array
{
    $branchName = null;
    $companyName = null;
    $companyId = null;
    if ($branchId !== null) {
        $stmt = db()->prepare(
            'SELECT b.id, b.branch_name, b.company_id, c.company_name
             FROM branches b
             INNER JOIN companies c ON c.id = b.company_id
             WHERE b.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => (int) $branchId]);
        $row = $stmt->fetch();
        if ($row) {
            $branchName = (string) $row['branch_name'];
            $companyName = (string) $row['company_name'];
            $companyId = (int) $row['company_id'];
        }
    }
    $branches = [];
    if ($includeBranches && (int) $user['role_type'] === 2) {
        $branches = db()->query(
            'SELECT b.id, b.branch_name, b.branch_code, b.company_id, c.company_name
             FROM branches b
             INNER JOIN companies c ON c.id = b.company_id
             WHERE b.status = 1 AND c.status = 1
             ORDER BY c.company_name ASC, b.branch_name ASC'
        )->fetchAll();
    }
    return [
        'branch_id' => $branchId,
        'company_id' => $companyId,
        'scope' => $branchId === null ? 'Platform Default' : 'Branch',
        'branch_name' => $branchName,
        'company_name' => $companyName,
        'branches' => $branches,
    ];
}
function settings_has_action(array $access, int $actionId): bool
{
    return in_array($actionId, array_map('intval', $access['actions'] ?? []), true);
}
function settings_exact_app_values($branchId, array $keys): array
{
    if ($keys === []) {
        return [];
    }
    $placeholders = [];
    $params = [];
    foreach (array_values($keys) as $index => $key) {
        $ph = ':key_' . $index;
        $placeholders[] = $ph;
        $params[$ph] = (string) $key;
    }
    if ($branchId === null) {
        $sql = 'SELECT setting_key, setting_value
                FROM app_settings
                WHERE branch_id IS NULL
                  AND setting_key IN (' . implode(',', $placeholders) . ')';
    } else {
        $sql = 'SELECT setting_key, setting_value
                FROM app_settings
                WHERE branch_id = :branch_id
                  AND setting_key IN (' . implode(',', $placeholders) . ')';
        $params[':branch_id'] = (int) $branchId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(string) $row['setting_key']] = (string) $row['setting_value'];
    }
    return $map;
}
function settings_delete_app_keys($branchId, array $keys): void
{
    if ($keys === []) {
        return;
    }
    $placeholders = [];
    $params = [];
    foreach (array_values($keys) as $index => $key) {
        $ph = ':key_' . $index;
        $placeholders[] = $ph;
        $params[$ph] = (string) $key;
    }
    if ($branchId === null) {
        $sql = 'DELETE FROM app_settings
                WHERE branch_id IS NULL
                  AND setting_key IN (' . implode(',', $placeholders) . ')';
    } else {
        $sql = 'DELETE FROM app_settings
                WHERE branch_id = :branch_id
                  AND setting_key IN (' . implode(',', $placeholders) . ')';
        $params[':branch_id'] = (int) $branchId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
}
/* ========================================================================== */
/* GENERAL SETTINGS                                                            */
/* ========================================================================== */
function settings_gst_state_codes(): array
{
    return [
        'Jammu and Kashmir' => '01',
        'Himachal Pradesh' => '02',
        'Punjab' => '03',
        'Chandigarh' => '04',
        'Uttarakhand' => '05',
        'Haryana' => '06',
        'Delhi' => '07',
        'Rajasthan' => '08',
        'Uttar Pradesh' => '09',
        'Bihar' => '10',
        'Sikkim' => '11',
        'Arunachal Pradesh' => '12',
        'Nagaland' => '13',
        'Manipur' => '14',
        'Mizoram' => '15',
        'Tripura' => '16',
        'Meghalaya' => '17',
        'Assam' => '18',
        'West Bengal' => '19',
        'Jharkhand' => '20',
        'Odisha' => '21',
        'Chhattisgarh' => '22',
        'Madhya Pradesh' => '23',
        'Gujarat' => '24',
        'Dadra and Nagar Haveli and Daman and Diu' => '26',
        'Maharashtra' => '27',
        'Karnataka' => '29',
        'Goa' => '30',
        'Lakshadweep' => '31',
        'Kerala' => '32',
        'Tamil Nadu' => '33',
        'Puducherry' => '34',
        'Andaman and Nicobar Islands' => '35',
        'Telangana' => '36',
        'Andhra Pradesh' => '37',
        'Ladakh' => '38',
    ];
}

function settings_general_definitions(): array
{
    return [
        'business_name' => 'Business / company display name.',
        'business_short_name' => 'Short business name.',
        'legal_name' => 'Registered legal name.',
        'company_logo' => 'Common company / branch logo.',
        'digital_signature' => 'Digital signature image used on invoices, PDFs and documents.',
        'gst_number' => 'GST registration number.',
        'pan_number' => 'PAN number.',
        'business_email' => 'Primary business email.',
        'business_mobile' => 'Primary business mobile.',
        'website' => 'Business website.',
        'address_line_1' => 'Primary address line.',
        'address_line_2' => 'Secondary address line.',
        'city' => 'Business city.',
        'state' => 'Business state.',
        'pincode' => 'Business pincode.',
        'country' => 'Business country.',
        'currency_code' => 'Default currency ISO code.',
        'currency_symbol' => 'Default currency symbol.',
        'timezone' => 'Default application timezone.',
        'date_format' => 'Default display date format.',
        'financial_year_start' => 'Financial year start in MM-DD format.',
        'invoice_footer' => 'Default invoice footer.',
        'terms_conditions' => 'Default document terms and conditions.',
        'authorized_signatory' => 'Default authorized signatory name.',
    ];
}
function settings_general_defaults(array $meta): array
{
    $fallbackName = trim((string) ($meta['company_name'] ?? ''));
    if ($fallbackName === '') {
        $fallbackName = trim((string) env_value('APP_NAME', 'Amirtham Integrated Management'));
    }
    return [
        'business_name' => $fallbackName,
        'business_short_name' => trim((string) env_value('APP_SHORT_NAME', 'Amirtham')),
        'legal_name' => '',
        'company_logo' => '',
        'digital_signature' => '',
        'gst_number' => '',
        'pan_number' => '',
        'business_email' => '',
        'business_mobile' => '',
        'website' => '',
        'address_line_1' => '',
        'address_line_2' => '',
        'city' => '',
        'state' => '',
        'pincode' => '',
        'country' => 'India',
        'currency_code' => 'INR',
        'currency_symbol' => '₹',
        'timezone' => 'Asia/Kolkata',
        'date_format' => 'd-m-Y',
        'financial_year_start' => '04-01',
        'invoice_footer' => '',
        'terms_conditions' => '',
        'authorized_signatory' => '',
    ];
}
function settings_asset_url(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('~^(?:https?:)?//~i', $path) || strpos($path, 'data:') === 0 || strpos($path, 'blob:') === 0) {
        return $path;
    }
    $baseUrl = rtrim((string) env_value('UPLOAD_BASE_URL', ''), '/');
    if ($baseUrl !== '' && strpos($path, 'uploads/') === 0) {
        return $baseUrl . '/' . ltrim(substr($path, strlen('uploads/')), '/');
    }
    return ltrim(str_replace('\\\\', '/', $path), '/');
}
function settings_general_load(array $user, array $access, $branchId): array
{
    $meta = settings_scope_metadata($user, $branchId, false);
    $definitions = settings_general_definitions();
    $keys = array_keys($definitions);
    $defaults = settings_general_defaults($meta);
    $exact = settings_exact_app_values($branchId, $keys);
    $platformExact = $branchId === null ? $exact : settings_exact_app_values(null, $keys);
    $values = [];
    $sources = [];
    foreach ($keys as $key) {
        $values[$key] = (string) app_setting($key, $defaults[$key] ?? '', $branchId);
        if (array_key_exists($key, $exact)) {
            $sources[$key] = $branchId === null ? 'platform' : 'branch';
        } elseif ($branchId !== null && array_key_exists($key, $platformExact)) {
            $sources[$key] = 'platform';
        } else {
            $sources[$key] = 'default';
        }
    }
    // Sales GST validation reads branches.state_code, not app_settings.
    // Always load the actual branch master value for branch-specific settings.
    $branchStateCode = '';
    if ($branchId !== null) {
        $stateStmt = db()->prepare('SELECT state_code FROM branches WHERE id = :id LIMIT 1');
        $stateStmt->execute([':id' => (int)$branchId]);
        $branchStateCode = trim((string)($stateStmt->fetchColumn() ?: ''));
        $stateName = array_search($branchStateCode, settings_gst_state_codes(), true);
        if ($stateName !== false && $branchStateCode !== '') {
            // The branch tax master is authoritative when inherited display text differs.
            $values['state'] = (string)$stateName;
        }
    }

    return array_merge($meta, [
        'section' => 'general',
        'branch_state_code' => $branchStateCode,
        'can_manage' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS),
        'has_scope_override' => $exact !== [],
        'is_inherited' => $branchId !== null && $exact === [],
        'values' => $values,
        'sources' => $sources,
        'logo_url' => settings_asset_url((string) ($values['company_logo'] ?? '')),
        'signature_url' => settings_asset_url((string) ($values['digital_signature'] ?? '')),
    ]);
}
function settings_validate_general(array $data): array
{
    $businessName = preg_replace('/\s+/', ' ', trim((string) ($data['business_name'] ?? '')));
    if ($businessName === '' || strlen($businessName) > 190) {
        json_error('Enter a valid Business Name.', 422, ['business_name' => 'Business Name is required.']);
    }
    $shortName = preg_replace('/\s+/', ' ', trim((string) ($data['business_short_name'] ?? '')));
    if (strlen($shortName) > 100) {
        json_error('Business Short Name is too long.', 422);
    }
    $legalName = preg_replace('/\s+/', ' ', trim((string) ($data['legal_name'] ?? '')));
    if (strlen($legalName) > 190) {
        json_error('Legal Name is too long.', 422);
    }
    $gst = strtoupper(trim((string) ($data['gst_number'] ?? '')));
    if ($gst !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gst)) {
        json_error('Enter a valid GST Number.', 422, ['gst_number' => 'Invalid GST Number.']);
    }
    $pan = strtoupper(trim((string) ($data['pan_number'] ?? '')));
    if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
        json_error('Enter a valid PAN Number.', 422, ['pan_number' => 'Invalid PAN Number.']);
    }
    $email = trim((string) ($data['business_email'] ?? ''));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error('Enter a valid Business Email.', 422, ['business_email' => 'Invalid email address.']);
    }
    $mobile = preg_replace('/\D+/', '', (string) ($data['business_mobile'] ?? ''));
    if ($mobile !== '' && !preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
        json_error('Enter a valid 10-digit Business Mobile.', 422, ['business_mobile' => 'Invalid mobile number.']);
    }
    $pincode = preg_replace('/\D+/', '', (string) ($data['pincode'] ?? ''));
    if ($pincode !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
        json_error('Enter a valid Pincode.', 422, ['pincode' => 'Invalid pincode.']);
    }
    $currencyCode = strtoupper(trim((string) ($data['currency_code'] ?? 'INR')));
    if (!preg_match('/^[A-Z]{3}$/', $currencyCode)) {
        json_error('Currency Code must contain exactly 3 letters.', 422);
    }
    $currencySymbol = trim((string) ($data['currency_symbol'] ?? '₹'));
    if ($currencySymbol === '' || strlen($currencySymbol) > 12) {
        json_error('Enter a valid Currency Symbol.', 422);
    }
    $timezone = trim((string) ($data['timezone'] ?? 'Asia/Kolkata'));
    if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
        json_error('Select a valid Timezone.', 422);
    }
    $dateFormat = trim((string) ($data['date_format'] ?? 'd-m-Y'));
    $allowedDateFormats = ['d-m-Y', 'd/m/Y', 'Y-m-d', 'm/d/Y'];
    if (!in_array($dateFormat, $allowedDateFormats, true)) {
        json_error('Select a valid Date Format.', 422);
    }
    $financialYearStart = trim((string) ($data['financial_year_start'] ?? '04-01'));
    if (!preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/', $financialYearStart)) {
        json_error('Financial Year Start must use MM-DD format.', 422);
    }
    list($fyMonth, $fyDay) = array_map('intval', explode('-', $financialYearStart));
    if (!checkdate($fyMonth, $fyDay, 2000)) {
        json_error('Financial Year Start is not a valid month/day.', 422);
    }
    $website = trim((string) ($data['website'] ?? ''));
    if (strlen($website) > 190) {
        json_error('Website value is too long.', 422);
    }
    $simpleLimits = [
        'address_line_1' => 255,
        'address_line_2' => 255,
        'city' => 100,
        'state' => 100,
        'country' => 100,
        'authorized_signatory' => 150,
    ];
    $clean = [];
    foreach ($simpleLimits as $field => $limit) {
        $clean[$field] = trim((string) ($data[$field] ?? ''));
        if (strlen($clean[$field]) > $limit) {
            json_error(ucwords(str_replace('_', ' ', $field)) . ' is too long.', 422);
        }
    }
    $invoiceFooter = trim((string) ($data['invoice_footer'] ?? ''));
    $terms = trim((string) ($data['terms_conditions'] ?? ''));
    if (strlen($invoiceFooter) > 2000 || strlen($terms) > 5000) {
        json_error('Invoice Footer or Terms & Conditions is too long.', 422);
    }
    return [
        'business_name' => $businessName,
        'business_short_name' => $shortName,
        'legal_name' => $legalName,
        'gst_number' => $gst,
        'pan_number' => $pan,
        'business_email' => $email,
        'business_mobile' => $mobile,
        'website' => $website,
        'address_line_1' => $clean['address_line_1'],
        'address_line_2' => $clean['address_line_2'],
        'city' => $clean['city'],
        'state' => $clean['state'],
        'pincode' => $pincode,
        'country' => $clean['country'],
        'currency_code' => $currencyCode,
        'currency_symbol' => $currencySymbol,
        'timezone' => $timezone,
        'date_format' => $dateFormat,
        'financial_year_start' => $financialYearStart,
        'invoice_footer' => $invoiceFooter,
        'terms_conditions' => $terms,
        'authorized_signatory' => $clean['authorized_signatory'],
    ];
}
function settings_save_general(array $user, array $access, $branchId, array $data): array
{
    $meta = settings_scope_metadata($user, $branchId, false);
    $definitions = settings_general_definitions();
    $defaults = settings_general_defaults($meta);
    $values = settings_validate_general($data);

    if ($branchId !== null) {
        $stateName = trim((string)$values['state']);
        $validCodes = settings_gst_state_codes();
        if ($stateName === '' || !isset($validCodes[$stateName])) {
            json_error('Select a valid branch GST State in General Settings.', 422,
                ['state' => 'Select a valid Indian State / Union Territory.']);
        }
        $postedCode = trim((string)($data['branch_state_code'] ?? ''));
        if ($postedCode !== $validCodes[$stateName]) {
            json_error('Branch GST State Code does not match the selected State.', 422,
                ['branch_state_code' => 'Re-select the branch State.']);
        }
        $branchGstStateCode = $validCodes[$stateName];
    }

    /* Use only the existing common/global upload helper from bootstrap.php. */
    $logoFiles = save_form_uploads('company_logo', 'settings', 0, 1);
    $signatureFiles = save_form_uploads('digital_signature', 'settings', 0, 1);
    $logoPath = $logoFiles !== []
        ? trim((string) ($logoFiles[0]['path'] ?? ''))
        : null;
    $signaturePath = $signatureFiles !== []
        ? trim((string) ($signatureFiles[0]['path'] ?? ''))
        : null;
    $removeLogo = !empty($data['remove_logo']);
    $removeSignature = !empty($data['remove_signature']);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        // Branch tax state is part of Branch Master and must be written there.
        // Platform Defaults do not have a physical branch state code.
        if ($branchId !== null) {
            $stmt = $pdo->prepare(
                'UPDATE branches SET state_code = :state_code WHERE id = :branch_id AND status = 1'
            );
            $stmt->execute([
                ':state_code' => $branchGstStateCode,
                ':branch_id' => (int)$branchId,
            ]);
        }

        foreach ($values as $key => $value) {
            $description = isset($definitions[$key])
                ? $definitions[$key]
                : 'General application setting.';
            if ($branchId !== null) {
                $parentValue = (string) app_setting(
                    $key,
                    $defaults[$key] ?? '',
                    null
                );
                if ((string) $value === $parentValue) {
                    settings_delete_app_keys($branchId, [$key]);
                    continue;
                }
            }
            save_app_setting(
                $key,
                (string) $value,
                $description,
                (int) $user['id'],
                $branchId
            );
        }
        if ($removeLogo) {
            save_app_setting(
                'company_logo',
                '',
                $definitions['company_logo'],
                (int) $user['id'],
                $branchId
            );
        } elseif ($logoPath !== null) {
            save_app_setting(
                'company_logo',
                $logoPath,
                $definitions['company_logo'],
                (int) $user['id'],
                $branchId
            );
        }
        if ($removeSignature) {
            save_app_setting(
                'digital_signature',
                '',
                $definitions['digital_signature'],
                (int) $user['id'],
                $branchId
            );
        } elseif ($signaturePath !== null) {
            save_app_setting(
                'digital_signature',
                $signaturePath,
                $definitions['digital_signature'],
                (int) $user['id'],
                $branchId
            );
        }
        audit_log((int) $user['id'], ACTION_MANAGE_APP_SETTINGS, [
            'company_id' => $meta['company_id'] ?? $user['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'],
            'new_data' => array_merge($values, [
                'branch_state_code' => $branchId === null ? null : $branchGstStateCode,
                'company_logo_changed' => $logoPath !== null,
                'company_logo_removed' => $removeLogo,
                'digital_signature_changed' => $signaturePath !== null,
                'digital_signature_removed' => $removeSignature,
            ]),
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
    return ['branch_id' => $branchId];
}
function settings_reset_general(array $user, array $access, $branchId): array
{
    $meta = settings_scope_metadata($user, $branchId, false);
    settings_delete_app_keys($branchId, array_keys(settings_general_definitions()));
    audit_log((int) $user['id'], ACTION_MANAGE_APP_SETTINGS, [
        'company_id' => $meta['company_id'] ?? $user['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int) $access['menu']['id'],
        'new_data' => ['general_settings_reset' => true],
    ]);
    return ['branch_id' => $branchId];
}
/* ========================================================================== */
/* SECURITY SETTINGS                                                           */
/* ========================================================================== */
function settings_security_load(array $user, array $access, $branchId): array
{
    $meta = settings_scope_metadata($user, $branchId, false);
    $keys = ['absolute_login_expiry_minutes', 'idle_expiry_minutes'];
    $exact = settings_exact_app_values($branchId, $keys);
    return array_merge($meta, [
        'section' => 'security',
        'can_manage' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS),
        'has_scope_override' => $exact !== [],
        'is_inherited' => $branchId !== null && $exact === [],
        'absolute_login_expiry_minutes' => auth_absolute_login_expiry_minutes($branchId),
        'idle_expiry_minutes' => auth_idle_expiry_minutes($branchId),
        'token_expiry_minutes' => auth_absolute_login_expiry_minutes($branchId),
        'idle_timeout_minutes' => auth_idle_expiry_minutes($branchId),
    ]);
}
function settings_save_security(array $user, array $access, $branchId, array $data): array
{
    $absoluteRaw = isset($data['absolute_login_expiry_minutes'])
        ? $data['absolute_login_expiry_minutes']
        : ($data['token_expiry_minutes'] ?? null);
    $idleRaw = isset($data['idle_expiry_minutes'])
        ? $data['idle_expiry_minutes']
        : ($data['idle_timeout_minutes'] ?? null);
    if ($absoluteRaw === null || $absoluteRaw === '' || $idleRaw === null || $idleRaw === '') {
        json_error('Please complete the required fields.', 422, [
            'absolute_login_expiry_minutes' => 'This field is required.',
            'idle_expiry_minutes' => 'This field is required.',
        ]);
    }
    $absoluteMinutes = filter_var(
        $absoluteRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 5, 'max_range' => 43200]]
    );
    if ($absoluteMinutes === false) {
        json_error('Absolute login expiry must be between 5 minutes and 30 days.', 422);
    }
    $idleMinutes = filter_var(
        $idleRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 5, 'max_range' => 10080]]
    );
    if ($idleMinutes === false) {
        json_error('Idle expiry must be between 5 minutes and 7 days.', 422);
    }
    if ((int) $idleMinutes > (int) $absoluteMinutes) {
        json_error('Idle expiry cannot be greater than the absolute login expiry.', 422);
    }
    save_app_setting(
        'absolute_login_expiry_minutes',
        (string) $absoluteMinutes,
        'Maximum login lifetime in minutes. Activity never extends this limit.',
        (int) $user['id'],
        $branchId
    );
    save_app_setting(
        'idle_expiry_minutes',
        (string) $idleMinutes,
        'Rolling inactivity expiry in minutes.',
        (int) $user['id'],
        $branchId
    );
    $meta = settings_scope_metadata($user, $branchId, false);
    audit_log((int) $user['id'], ACTION_MANAGE_APP_SETTINGS, [
        'company_id' => $meta['company_id'] ?? $user['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int) $access['menu']['id'],
        'new_data' => [
            'absolute_login_expiry_minutes' => (int) $absoluteMinutes,
            'idle_expiry_minutes' => (int) $idleMinutes,
        ],
    ]);
    return [
        'branch_id' => $branchId,
        'absolute_login_expiry_minutes' => (int) $absoluteMinutes,
        'idle_expiry_minutes' => (int) $idleMinutes,
    ];
}
function settings_reset_security(array $user, array $access, $branchId): array
{
    settings_delete_app_keys($branchId, [
        'absolute_login_expiry_minutes',
        'idle_expiry_minutes',
        'token_expiry_minutes',
        'idle_timeout_minutes',
    ]);
    $meta = settings_scope_metadata($user, $branchId, false);
    audit_log((int) $user['id'], ACTION_MANAGE_APP_SETTINGS, [
        'company_id' => $meta['company_id'] ?? $user['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int) $access['menu']['id'],
        'new_data' => ['security_settings_reset' => true],
    ]);
    return ['branch_id' => $branchId];
}
/* ========================================================================== */
/* THEME SETTINGS                                                              */
/* ========================================================================== */
function settings_theme_load(array $user, array $access, $branchId): array
{
    $loaded = theme_load($branchId);
    $meta = settings_scope_metadata($user, $branchId, false);
    return array_merge($meta, [
        'section' => 'theme',
        'can_update' => settings_has_action($access, ACTION_MANAGE_THEME),
        'theme_color' => $loaded['theme_color'],
        'source' => $loaded['source'],
        /* Compatibility fields used by the global theme runtime. */
        'preset' => 'single',
        'preset_source' => $loaded['source'],
        'presets' => [],
        'values' => $loaded['values'],
        'sources' => $loaded['sources'],
        'css_variables' => $loaded['css_variables'],
        'fields' => theme_fields_payload($loaded),
    ]);
}
function settings_save_theme(array $user, array $access, $branchId, array $data): array
{
    $isReset = !empty($data['reset']) || (($data['action'] ?? '') === 'reset');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        if ($isReset) {
            theme_reset_scope((int) $user['id'], $branchId);
            $savedColor = null;
        } else {
            $savedColor = theme_save_color(
                (string) ($data['theme_color'] ?? ''),
                (int) $user['id'],
                $branchId
            );
        }
        $meta = settings_scope_metadata($user, $branchId, false);
        audit_log((int) $user['id'], ACTION_MANAGE_THEME, [
            'company_id' => $meta['company_id'] ?? $user['company_id'],
            'branch_id' => $branchId,
            'menu_id' => (int) $access['menu']['id'],
            'new_data' => $isReset
                ? ['theme_reset' => true]
                : ['theme_color' => $savedColor],
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof InvalidArgumentException) {
            json_error($exception->getMessage(), 422);
        }
        error_log('Theme save failed: ' . $exception->getMessage());
        json_error('Unable to save theme settings.', 500);
    }
    return settings_theme_load($user, $access, $branchId);
}
/* ========================================================================== */
/* MAIL SETTINGS                                                               */
/* ========================================================================== */
function settings_mail_public(?array $row): ?array
{
    if (!$row) {
        return null;
    }
    return [
        'id' => (int) $row['id'],
        'branch_id' => $row['branch_id'] === null ? null : (int) $row['branch_id'],
        'smtp_host' => (string) $row['smtp_host'],
        'smtp_port' => (int) $row['smtp_port'],
        'smtp_encryption' => (string) $row['smtp_encryption'],
        'smtp_auth' => (int) $row['smtp_auth'],
        'smtp_username' => (string) ($row['smtp_username'] ?? ''),
        'smtp_password_configured' => !empty($row['smtp_password']),
        'from_email' => (string) $row['from_email'],
        'from_name' => (string) $row['from_name'],
        'reply_to_email' => (string) ($row['reply_to_email'] ?? ''),
        'reply_to_name' => (string) ($row['reply_to_name'] ?? ''),
        'timeout_seconds' => (int) ($row['timeout_seconds'] ?? 20),
        'status' => (int) $row['status'],
        'updated_at' => $row['updated_at'],
        'source_scope' => (string) ($row['_source_scope'] ?? ($row['branch_id'] === null ? 'platform' : 'branch')),
    ];
}
function settings_validate_mail(array $data, ?array $existingSource = null): array
{
    require_fields($data, ['smtp_host', 'smtp_port', 'smtp_encryption', 'from_email', 'from_name']);
    $host = trim((string) $data['smtp_host']);
    $port = (int) $data['smtp_port'];
    $encryption = strtolower(trim((string) $data['smtp_encryption']));
    $smtpAuth = isset($data['smtp_auth']) ? normalize_status($data['smtp_auth']) : 1;
    $username = trim((string) ($data['smtp_username'] ?? ''));
    $password = (string) ($data['smtp_password'] ?? '');
    $fromEmail = trim((string) $data['from_email']);
    $fromName = trim((string) $data['from_name']);
    $replyEmail = trim((string) ($data['reply_to_email'] ?? ''));
    $replyName = trim((string) ($data['reply_to_name'] ?? ''));
    $timeout = isset($data['timeout_seconds']) ? (int) $data['timeout_seconds'] : 20;
    if ($host === '' || strlen($host) > 190) {
        json_error('Enter a valid SMTP host.', 422);
    }
    if ($port < 1 || $port > 65535) {
        json_error('SMTP port must be between 1 and 65535.', 422);
    }
    if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
        json_error('SMTP encryption must be TLS, SSL or None.', 422);
    }
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        json_error('Enter a valid From Email address.', 422);
    }
    if ($replyEmail !== '' && !filter_var($replyEmail, FILTER_VALIDATE_EMAIL)) {
        json_error('Enter a valid Reply-To Email address.', 422);
    }
    if ($timeout < 5 || $timeout > 120) {
        json_error('SMTP timeout must be between 5 and 120 seconds.', 422);
    }
    if ($smtpAuth === 1 && $username === '') {
        json_error('SMTP username is required when authentication is enabled.', 422);
    }
    $encryptedPassword = '';
    $plainPassword = '';
    if ($password !== '') {
        $encryptedPassword = encryptSecret($password);
        $plainPassword = $password;
    } elseif ($existingSource && !empty($existingSource['smtp_password'])) {
        $encryptedPassword = (string) $existingSource['smtp_password'];
        $plainPassword = decryptSecret($encryptedPassword);
    } elseif ($smtpAuth === 1) {
        json_error('SMTP password is required when authentication is enabled.', 422);
    }
    return [
        'smtp_host' => $host,
        'smtp_port' => $port,
        'smtp_encryption' => $encryption,
        'smtp_auth' => $smtpAuth,
        'smtp_username' => $username,
        'smtp_password' => $encryptedPassword,
        'smtp_password_plain' => $plainPassword,
        'from_email' => $fromEmail,
        'from_name' => $fromName,
        'reply_to_email' => $replyEmail,
        'reply_to_name' => $replyName,
        'timeout_seconds' => $timeout,
        'status' => isset($data['status']) ? normalize_status($data['status']) : 1,
    ];
}
function settings_mail_load(array $user, array $access, $branchId): array
{
    $exact = mail_settings_record($branchId, false);
    $effective = $exact ?: mail_settings_record($branchId, true);
    $meta = settings_scope_metadata($user, $branchId, false);
    return array_merge($meta, [
        'section' => 'mail',
        'settings' => settings_mail_public($effective),
        'has_scope_override' => $exact !== null,
        'is_inherited' => $branchId !== null && $exact === null && $effective !== null,
        'can_manage' => settings_has_action($access, ACTION_MANAGE_SMTP),
        'phpmailer_installed' => class_exists(\PHPMailer\PHPMailer\PHPMailer::class),
    ]);
}
function settings_save_mail(array $user, array $access, $branchId, array $data): array
{
    $exact = mail_settings_record($branchId, false);
    $fallback = $exact ?: mail_settings_record($branchId, true);
    $normalized = settings_validate_mail($data, $fallback);
    if (($data['action'] ?? '') === 'test') {
        require_fields($data, ['test_email']);
        $testEmail = trim((string) $data['test_email']);
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            json_error('Enter a valid test email address.', 422);
        }
        send_mail_with_settings(
            $normalized,
            $testEmail,
            trim((string) env_value('APP_NAME', 'Amirtham Integrated Management')) . ' - SMTP Test Email',
            '\<h2>SMTP configuration successful\</h2>\<p>This test email confirms that the outgoing mail configuration is working.\</p>'
        );
        return ['test_sent' => true];
    }
    $params = [
        ':branch_id' => $branchId,
        ':smtp_host' => $normalized['smtp_host'],
        ':smtp_port' => $normalized['smtp_port'],
        ':smtp_encryption' => $normalized['smtp_encryption'],
        ':smtp_auth' => $normalized['smtp_auth'],
        ':smtp_username' => $normalized['smtp_username'] !== '' ? $normalized['smtp_username'] : null,
        ':smtp_password' => $normalized['smtp_password'] !== '' ? $normalized['smtp_password'] : null,
        ':from_email' => $normalized['from_email'],
        ':from_name' => $normalized['from_name'],
        ':reply_to_email' => $normalized['reply_to_email'] !== '' ? $normalized['reply_to_email'] : null,
        ':reply_to_name' => $normalized['reply_to_name'] !== '' ? $normalized['reply_to_name'] : null,
        ':timeout_seconds' => $normalized['timeout_seconds'],
        ':status' => $normalized['status'],
    ];
    if ($exact) {
        $params[':id'] = (int) $exact['id'];
        $stmt = db()->prepare(
            'UPDATE email_settings SET
                smtp_host = :smtp_host,
                smtp_port = :smtp_port,
                smtp_encryption = :smtp_encryption,
                smtp_auth = :smtp_auth,
                smtp_username = :smtp_username,
                smtp_password = :smtp_password,
                from_email = :from_email,
                from_name = :from_name,
                reply_to_email = :reply_to_email,
                reply_to_name = :reply_to_name,
                timeout_seconds = :timeout_seconds,
                status = :status,
                updated_at = NOW()
             WHERE id = :id'
        );
        unset($params[':branch_id']);
        $stmt->execute($params);
        $settingsId = (int) $exact['id'];
    } else {
        $params[':created_by'] = (int) $user['id'];
        $stmt = db()->prepare(
            'INSERT INTO email_settings
             (branch_id, smtp_host, smtp_port, smtp_encryption, smtp_auth,
              smtp_username, smtp_password, from_email, from_name,
              reply_to_email, reply_to_name, timeout_seconds, status,
              created_by, created_at, updated_at)
             VALUES
             (:branch_id, :smtp_host, :smtp_port, :smtp_encryption, :smtp_auth,
              :smtp_username, :smtp_password, :from_email, :from_name,
              :reply_to_email, :reply_to_name, :timeout_seconds, :status,
              :created_by, NOW(), NOW())'
        );
        $stmt->execute($params);
        $settingsId = (int) db()->lastInsertId();
    }
    $meta = settings_scope_metadata($user, $branchId, false);
    audit_log((int) $user['id'], ACTION_MANAGE_SMTP, [
        'company_id' => $meta['company_id'] ?? $user['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int) $access['menu']['id'],
        'record_id' => $settingsId,
        'new_data' => [
            'smtp_host' => $normalized['smtp_host'],
            'smtp_port' => $normalized['smtp_port'],
            'smtp_encryption' => $normalized['smtp_encryption'],
            'smtp_auth' => $normalized['smtp_auth'],
            'smtp_username' => $normalized['smtp_username'],
            'from_email' => $normalized['from_email'],
            'from_name' => $normalized['from_name'],
            'reply_to_email' => $normalized['reply_to_email'],
            'timeout_seconds' => $normalized['timeout_seconds'],
            'status' => $normalized['status'],
            'smtp_password_changed' => (string) ($data['smtp_password'] ?? '') !== '',
        ],
    ]);
    return [
        'settings_id' => $settingsId,
        'smtp_password_configured' => $normalized['smtp_auth'] === 0 || $normalized['smtp_password'] !== '',
    ];
}
function settings_reset_mail(array $user, array $access, $branchId): array
{
    if ($branchId === null) {
        $stmt = db()->prepare('DELETE FROM email_settings WHERE branch_id IS NULL');
        $stmt->execute();
    } else {
        $stmt = db()->prepare('DELETE FROM email_settings WHERE branch_id = :branch_id');
        $stmt->execute([':branch_id' => (int) $branchId]);
    }
    $meta = settings_scope_metadata($user, $branchId, false);
    audit_log((int) $user['id'], ACTION_MANAGE_SMTP, [
        'company_id' => $meta['company_id'] ?? $user['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int) $access['menu']['id'],
        'new_data' => ['mail_settings_reset' => true],
    ]);
    return ['branch_id' => $branchId];
}
/* ========================================================================== */
/* SALES DOCUMENT NUMBERING - stored in existing app_settings                 */
/* ========================================================================== */
function settings_sales_numbering_defaults(int $type): array
{
    // Preserve existing SAL4-2610-00001 format until an admin configures a new series.
    return [
        'prefix' => 'SAL' . $type,
        'format' => 'ym',
        'separator' => '-',
        'digits' => 5,
        'start' => 1,
    ];
}
function settings_sales_numbering_values($branchId, int $type): array
{
    $defaults = settings_sales_numbering_defaults($type);
    foreach ($defaults as $field => $default) {
        $key = 'sales_doc_' . $type . '_' . $field;
        $defaults[$field] = (string) app_setting($key, (string) $default, $branchId);
    }
    $defaults['digits'] = (int) $defaults['digits'];
    $defaults['start'] = (int) $defaults['start'];
    return $defaults;
}
function settings_sales_numbering_load(array $user, array $access, $branchId): array
{
    $meta = settings_scope_metadata($user, $branchId);
    $series = [];
    for ($type = 1; $type <= 5; $type++) {
        $series[(string) $type] = settings_sales_numbering_values($branchId, $type);
    }
    return $meta + [
        'series' => $series,
        'can_manage' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS)
            || settings_has_action($access, ACTION_MANAGE_NUMBERING),
    ];
}
function settings_sales_numbering_save(array $user, array $access, $branchId, array $data): array
{
    $type = filter_var($data['document_type'] ?? null, FILTER_VALIDATE_INT);
    if ($type === false || $type < 1 || $type > 5) {
        json_error('Select a valid Sales document type.', 422);
    }
    $type = (int) $type;
    $prefix = strtoupper(trim((string) ($data['prefix'] ?? '')));
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,17}$/D', $prefix)) {
        json_error('Prefix must be 1-18 letters, numbers, dash or underscore.', 422);
    }
    $format = (string) ($data['format'] ?? 'ym');
    if (!in_array($format, ['ym', 'fy', 'year', 'none'], true)) {
        json_error('Invalid numbering period.', 422);
    }
    $separator = (string) ($data['separator'] ?? '-');
    if (!in_array($separator, ['-', '/'], true)) {
        json_error('Separator must be a dash or forward slash.', 422);
    }
    $digits = filter_var($data['digits'] ?? null, FILTER_VALIDATE_INT);
    if ($digits === false || $digits < 3 || $digits > 8) {
        json_error('Serial digits must be between 3 and 8.', 422);
    }
    $start = filter_var($data['start'] ?? null, FILTER_VALIDATE_INT);
    if ($start === false || $start < 1 || $start > 99999999) {
        json_error('Starting number must be between 1 and 99999999.', 422);
    }
    $values = [
        'prefix' => $prefix,
        'format' => $format,
        'separator' => $separator,
        'digits' => (string) $digits,
        'start' => (string) $start,
    ];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Serializes edits with Sales saves for this branch. Platform defaults are
        // changed independently; Sales reads the effective value under branch lock.
        if ($branchId !== null) {
            $lock = $pdo->prepare('SELECT id FROM branches WHERE id = ? FOR UPDATE');
            $lock->execute([(int) $branchId]);
            if (!$lock->fetchColumn()) {
                throw new RuntimeException('Branch not found.');
            }
        }
        foreach ($values as $field => $value) {
            save_app_setting(
                'sales_doc_' . $type . '_' . $field,
                $value,
                'Sales document ' . $type . ' numbering: ' . $field,
                (int) $user['id'],
                $branchId
            );
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
    // Return submitted values rather than a cached app_setting() result.
    return ['document_type' => $type, 'settings' => [
        'prefix' => $prefix, 'format' => $format, 'separator' => $separator,
        'digits' => (int) $digits, 'start' => (int) $start,
    ]];
}
/* SALES QUANTITY MODE — stored in existing app_settings table. */
function settings_quantity_load(array $access, $branchId): array
{
    $value = app_setting('sales_quantity_mode', 'on', $branchId);
    $gstColumn = app_setting('sales_gst_column_mode', 'on', $branchId);
    $batchColumn = app_setting('show_batch_column', 'on', $branchId);
    $purchaseHsnColumn = app_setting('purchase_hsn_tax_column_mode', 'on', $branchId);
    return [
        'mode' => strtolower((string) $value) === 'off' ? 'off' : 'on',
        'gst_column_mode' => strtolower((string) $gstColumn) === 'off' ? 'off' : 'on',
        'show_batch_column' => strtolower((string)$batchColumn) === 'off' ? 'off' : 'on',
        'show_expiry_column' => strtolower((string)app_setting('show_expiry_column', 'on', $branchId)) === 'off' ? 'off' : 'on',
        'purchase_hsn_tax_column_mode' => strtolower((string) $purchaseHsnColumn) === 'off' ? 'off' : 'on',
        'branch_id' => $branchId,
        'can_manage' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS),
    ];
}
function settings_quantity_save(array $user, $branchId, array $data): array
{
    $mode = strtolower(trim((string)($data['mode'] ?? '')));
    if (!in_array($mode, ['on', 'off'], true)) {
        json_error('Select ON or OFF for Sales Quantity Mode.', 422);
    }
    // Older Sales Quantity clients may omit this new field. In that case,
    // leave the GST column preference and branch/platform inheritance untouched.
    $saveGstColumn = array_key_exists('gst_column_mode', $data);
    $gstColumnMode = $saveGstColumn ? strtolower(trim((string)$data['gst_column_mode'])) : null;
    if ($saveGstColumn && !in_array($gstColumnMode, ['on', 'off'], true)) {
        json_error('Select ON or OFF for Sales GST Column.', 422);
    }
    // Visibility only; legacy clients may omit the preference.
    $saveBatchColumn = array_key_exists('show_batch_column', $data);
    $batchMode = $saveBatchColumn ? strtolower(trim((string)$data['show_batch_column'])) : null;
    if ($saveBatchColumn && !in_array($batchMode, ['on','off'], true)) {
        json_error('Select ON or OFF for Batch Column.', 422);
    }
    $saveExpiryColumn = array_key_exists('show_expiry_column', $data);
    $expiryMode = $saveExpiryColumn ? strtolower(trim((string)$data['show_expiry_column'])) : null;
    if ($saveExpiryColumn && !in_array($expiryMode, ['on','off'], true)) {
        json_error('Select ON or OFF for Expiry Column.', 422);
    }
    // Optional for compatibility with existing Settings clients.
    $savePurchaseHsn = array_key_exists('purchase_hsn_tax_column_mode', $data);
    $purchaseHsnMode = $savePurchaseHsn ? strtolower(trim((string)$data['purchase_hsn_tax_column_mode'])) : null;
    if ($savePurchaseHsn && !in_array($purchaseHsnMode, ['on', 'off'], true)) {
        json_error('Select ON or OFF for Purchase HSN / Tax Type Column.', 422);
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($branchId !== null) {
            $stmt = $pdo->prepare('SELECT id FROM branches WHERE id=? AND status=1 FOR UPDATE');
            $stmt->execute([(int)$branchId]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('Branch not found.');
        }
        save_app_setting('sales_quantity_mode', $mode,
            'Sales quantity: ON=(P*conversion)+S; OFF=P*S if both, otherwise standard single input.',
            (int)$user['id'], $branchId);
        if ($saveGstColumn) {
            save_app_setting('sales_gst_column_mode', $gstColumnMode,
                'Sales billing GST column: ON=visible; OFF=hidden. GST calculation is unchanged.',
                (int)$user['id'], $branchId);
        }
        if ($saveBatchColumn) {
            save_app_setting('show_batch_column', $batchMode,
                'Batch display only: ON=visible; OFF=hidden. Stock and pricing remain active.',
                (int)$user['id'], $branchId);
        }
        if ($saveExpiryColumn) {
            save_app_setting('show_expiry_column', $expiryMode,
                'Purchase expiry column: ON=visible; OFF=hidden. Required expiry dates remain active.',
                (int)$user['id'], $branchId);
        }
        if ($savePurchaseHsn) {
            save_app_setting('purchase_hsn_tax_column_mode', $purchaseHsnMode,
                'Purchase HSN and Tax Type column: ON=visible; OFF=hidden. Tax calculations stay active.',
                (int)$user['id'], $branchId);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return ['mode' => $mode,
        'show_expiry_column' => $saveExpiryColumn ? $expiryMode :
            (strtolower((string)app_setting('show_expiry_column', 'on', $branchId)) === 'off' ? 'off' : 'on'),
        'show_batch_column' => $saveBatchColumn ? $batchMode :
            (strtolower((string)app_setting('show_batch_column', 'on', $branchId)) === 'off' ? 'off' : 'on'),
        'gst_column_mode' => $saveGstColumn ? $gstColumnMode :
            (strtolower((string)app_setting('sales_gst_column_mode', 'on', $branchId)) === 'off' ? 'off' : 'on'),
        'purchase_hsn_tax_column_mode' => $savePurchaseHsn ? $purchaseHsnMode :
            (strtolower((string)app_setting('purchase_hsn_tax_column_mode', 'on', $branchId)) === 'off' ? 'off' : 'on'),
        'branch_id' => $branchId];
}
function settings_invoice_templates_load(array $access, ?int $branchId): array
{
    $result=['branch_id'=>$branchId,'can_manage'=>settings_has_action($access,ACTION_MANAGE_APP_SETTINGS),
        'installed'=>true,'templates'=>[]];
    if ($branchId===null) return $result;
    try {
        $pdo=db();
        $scope=distributor_template_scope_sql();
        $stmt=$pdo->prepare("SELECT t.id,t.template_name,t.doc_type,t.paper_size,t.orientation,t.is_default,t.definition_json,t.branch_id,t.company_id,(t.customer_id=0 AND t.branch_id=b.id) AS branch_saved
            FROM invoice_print_templates t JOIN branches b ON b.id=? WHERE t.status=1 AND $scope
              AND (t.customer_id IS NULL OR (t.customer_id=0 AND t.branch_id=b.id))
              ORDER BY (t.customer_id=0 AND t.branch_id=b.id) DESC,(t.branch_id IS NOT NULL) DESC,(t.company_id IS NOT NULL) DESC,t.updated_at DESC,t.id DESC");
        $stmt->execute([$branchId]);
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            try { distributor_template_decode((string)$row['definition_json'],(string)$row['paper_size']); }
            catch(InvalidArgumentException|JsonException $e) { continue; }
            $result['templates'][]=$row;

        }
    } catch(PDOException $e) {
        if(!in_array((string)$e->getCode(),['42S02','42S22'],true)) throw $e;
        $result['installed']=false; $result['templates']=[];
    }
    return $result;
}
function settings_invoice_templates_save(array $user,array $access,?int $branchId,array $data): array
{
    if ($branchId===null) json_error('Select a business branch first.',422);
    $doc=(string)($data['doc_type']??''); $paper=(string)($data['paper_size']??''); $orientation=(string)($data['orientation']??'');
    if(!in_array($doc,['SALE','QUOTE'],true)||!in_array($paper,['A4','A5','T58','T80'],true)||!in_array($orientation,['P','L'],true)|| (in_array($paper,['T58','T80'],true)&&$orientation!=='P')) json_error('Invalid document or paper profile.',422);
    // Retain the existing single-table schema. Zero is the branch layout key; positive IDs are legacy only.
    if(array_key_exists('customer_id',$data) && !in_array($data['customer_id'],[0,'0',null],true)) json_error('Customer-specific templates are no longer supported.',422);
    $pdo=db();
    $inherit=($data['inherit']??false)===true;
    $name=trim((string)($data['template_name']??''));
    if(!$inherit && ($name==='' || strlen($name)>150)) json_error('Enter a template name (maximum 150 bytes).',422);
    try {
        if(!$inherit) {
            $raw=$data['definition_json']??null;
            if(!is_string($raw)||strlen($raw)>100000) json_error('Enter valid template JSON (maximum 100 KB).',422);
            try { $raw=json_encode(distributor_template_decode($raw,$paper),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE); }
            catch(InvalidArgumentException|JsonException $e) { json_error($e->getMessage(),422); }
            // Copy the complete design into the single scoped row; no assignment table.
            $stmt=$pdo->prepare('INSERT INTO invoice_print_templates (company_id,branch_id,customer_id,template_name,doc_type,paper_size,orientation,definition_json,is_default,status) SELECT b.company_id,b.id,0,?,?,?,?,?,1,1 FROM branches b WHERE b.id=? ON DUPLICATE KEY UPDATE company_id=VALUES(company_id),template_name=VALUES(template_name),definition_json=VALUES(definition_json),is_default=1,status=1,updated_at=CURRENT_TIMESTAMP');
            $stmt->execute([$name,$doc,$paper,$orientation,$raw,$branchId]);
        } else {
            $stmt=$pdo->prepare('DELETE FROM invoice_print_templates WHERE branch_id=? AND customer_id=0 AND doc_type=? AND paper_size=? AND orientation=?');
            $stmt->execute([$branchId,$doc,$paper,$orientation]);
        }
        audit_log((int)$user['id'],ACTION_MANAGE_APP_SETTINGS,['branch_id'=>$branchId,'new_data'=>['section'=>'invoice_templates','template_name'=>$name,'inherit'=>$inherit,'doc_type'=>$doc,'paper_size'=>$paper,'orientation'=>$orientation]]);
    } catch(PDOException $e) {
        if(in_array((string)$e->getCode(),['42S02','42S22'],true)) json_error('Import invoice-print-templates.sql before assigning templates.',409);
        throw $e;
    }
    return settings_invoice_templates_load($access,$branchId);
}
/* ========================================================================== */
/* ROUTER                                                                      */
/* ========================================================================== */
$method = request_method();
if ($method === 'GET') {
    // Read-only display preference for authenticated tenant users, including staff
    // without Settings permission. Never accepts a branch override.
    if (strtolower(trim((string)($_GET['section'] ?? ''))) === 'display') {
        $user = require_user();
        $branch = (int)($user['branch_id'] ?? 0);
        if ((int)$user['role_type'] === 2 || $branch < 1) json_error('Active tenant branch required.', 403);
        header('Cache-Control: no-store');
        json_success('Display settings loaded.', ['show_batch_column' =>
            strtolower((string)app_setting('show_batch_column', 'on', $branch)) === 'off' ? 'off' : 'on']);
    }
    $access = require_permission('settings.php', ACTION_VIEW);
    $user = $access['user'];
    $section = strtolower(trim((string) ($_GET['section'] ?? 'general')));
    if ($section === 'bootstrap') {
        $meta = settings_scope_metadata(
            $user,
            (int) $user['role_type'] === 2 ? null : settings_scope($user),
            true
        );
        json_success('Settings ready.', [
            'user' => [
                'id' => (int) $user['id'],
                'role_type' => (int) $user['role_type'],
                'branch_id' => $user['branch_id'] === null ? null : (int) $user['branch_id'],
                'branch_name' => $user['branch_name'] ?? null,
                'company_name' => $user['company_name'] ?? null,
            ],
            'branches' => $meta['branches'],
            'permissions' => [
                'general' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS),
                'security' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS),
                'theme' => settings_has_action($access, ACTION_MANAGE_THEME),
                'mail' => settings_has_action($access, ACTION_MANAGE_SMTP),
                'numbering' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS) || settings_has_action($access, ACTION_MANAGE_NUMBERING),
                'quantity' => settings_has_action($access, ACTION_MANAGE_APP_SETTINGS),
            ],
        ]);
    }
    $branchId = settings_scope($user);
    switch ($section) {
        case 'invoice_templates':
            json_success('Invoice templates loaded.', settings_invoice_templates_load($access, $branchId));
            break;
        case 'general':
            json_success('General settings loaded.', settings_general_load($user, $access, $branchId));
            break;
        case 'security':
            json_success('Security settings loaded.', settings_security_load($user, $access, $branchId));
            break;
        case 'theme':
            json_success('Theme settings loaded.', settings_theme_load($user, $access, $branchId));
            break;
        case 'mail':
            json_success('Mail settings loaded.', settings_mail_load($user, $access, $branchId));
            break;
        case 'quantity':
            json_success('Sales and Purchase display settings loaded.', settings_quantity_load($access, $branchId));
            break;
        case 'numbering':
            json_success('Sales numbering loaded.', settings_sales_numbering_load($user, $access, $branchId));
            break;
        default:
            json_error('Invalid settings section.', 422);
    }
}
if ($method === 'POST' || $method === 'PUT') {
    $data = request_data();
    $section = strtolower(trim((string) ($data['section'] ?? '')));
    if ($section === '') {
        json_error('Settings section is required.', 422);
    }
    switch ($section) {
        case 'invoice_templates':
            $access = require_permission('settings.php', ACTION_MANAGE_APP_SETTINGS);
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            json_success('Invoice template saved.', settings_invoice_templates_save($user, $access, $branchId, $data));
            break;
        case 'quantity':
            $access = require_permission('settings.php', ACTION_MANAGE_APP_SETTINGS);
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            json_success('Sales and Purchase display settings saved.', settings_quantity_save($user, $branchId, $data));
            break;
        case 'numbering':
            $access = require_permission('settings.php', ACTION_VIEW);
            if (!settings_has_action($access, ACTION_MANAGE_APP_SETTINGS)
                && !settings_has_action($access, ACTION_MANAGE_NUMBERING)) {
                json_error('You cannot manage Sales numbering.', 403);
            }
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            json_success('Sales numbering saved.', settings_sales_numbering_save($user, $access, $branchId, $data));
            break;
        case 'general':
            $access = require_permission('settings.php', ACTION_MANAGE_APP_SETTINGS);
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            if (($data['action'] ?? '') === 'reset') {
                json_success('General settings reset successfully.', settings_reset_general($user, $access, $branchId));
            }
            json_success('General settings updated successfully.', settings_save_general($user, $access, $branchId, $data));
            break;
        case 'security':
            $access = require_permission('settings.php', ACTION_MANAGE_APP_SETTINGS);
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            if (($data['action'] ?? '') === 'reset') {
                json_success('Security settings reset successfully.', settings_reset_security($user, $access, $branchId));
            }
            json_success('Security settings updated successfully.', settings_save_security($user, $access, $branchId, $data));
            break;
        case 'theme':
            $access = require_permission('settings.php', ACTION_MANAGE_THEME);
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            $savedTheme = settings_save_theme($user, $access, $branchId, $data);
            json_success(
                (!empty($data['reset']) || (($data['action'] ?? '') === 'reset'))
                    ? 'Theme reset successfully.'
                    : 'Theme color saved successfully.',
                $savedTheme
            );
            break;
        case 'mail':
            $access = require_permission('settings.php', ACTION_MANAGE_SMTP);
            $user = $access['user'];
            $branchId = settings_scope($user, $data);
            if (($data['action'] ?? '') === 'reset') {
                json_success('Mail settings reset successfully.', settings_reset_mail($user, $access, $branchId));
            }
            $result = settings_save_mail($user, $access, $branchId, $data);
            json_success(
                !empty($result['test_sent']) ? 'Test email sent successfully.' : 'Mail settings saved successfully.',
                $result
            );
            break;
        default:
            json_error('Invalid settings section.', 422);
    }
}
json_error('Method not allowed.', 405);
