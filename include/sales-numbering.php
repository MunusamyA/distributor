<?php
declare(strict_types=1);
/**
 * Sales document numbering. Requires the migrations/2026-10-28-sales-numbering.sql migration.
 * Formatting is separate from the sales tax and stock business logic.
 */
function sn_doc_names(): array {
    return [1=>'Quotation', 2=>'Proforma Invoice', 3=>'Sales Bill', 4=>'Final Invoice', 5=>'Line Sale'];
}
function sn_defaults(): array {
    $prefixes = [1=>'QTN', 2=>'PRO', 3=>'BILL', 4=>'INV', 5=>'LS'];
    $rows = [];
    foreach ($prefixes as $type=>$prefix) {
        $rows[$type] = ['document_type'=>$type,'prefix'=>$prefix, 'format'=>'fy',
            'separator'=>'/', 'digits'=>5, 'start_number'=>1];
    }
    return $rows;
}
function sn_validate_rule(array $input, int $type): array {
    if (!isset(sn_doc_names()[$type])) throw new DomainException('Invalid numbering document type.');
    $prefix = strtoupper(trim((string)($input['prefix']??'')));
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,17}$/D', $prefix)) {
        throw new DomainException('Number prefix must be 1-18 characters (A-Z, 0-9, underscore or hyphen).');
    }
    $format = (string)($input['format']??'fy');
    if (!in_array($format,['fy','ym','year','none'],true)) throw new DomainException('Invalid numbering period.');
    $separator = (string)($input['separator']??'/');
    if (!in_array($separator,['/','-'],true)) throw new DomainException('Separator must be / or -.');
    $digits=(int)($input['digits']??5);
    if ($digits<3 || $digits>8 || (string)($input['digits']??5)!==(string)$digits) throw new DomainException('Serial digits must be 3 to 8.');
    $start=(int)($input['start_number']??1);
    if ($start<1 || $start>99999999 || (string)($input['start_number']??1)!==(string)$start) throw new DomainException('Starting number must be between 1 and 99999999.');
    if (strlen((string)$start)>$digits) throw new DomainException('Starting number does not fit the serial digits.');
    return ['document_type'=>$type,'prefix'=>$prefix,'format'=>$format,'separator'=>$separator,
        'digits'=>$digits,'start_number'=>$start];
}
function sn_read_rules(PDO $pdo, ?int $branchId): array {
    // Branch rules override Platform Default (branch_id=0). Branch 0 is a scope marker,
    // not an actual branch. Return the source of every effective rule for Settings UI.
    $branch = $branchId ?? 0;
    $defaults = sn_defaults();
    $stmt=$pdo->prepare('SELECT branch_id,document_type,prefix,format,separator,digits,start_number
        FROM sales_numbering_settings WHERE branch_id IN (0,?) ORDER BY branch_id ASC');
    $stmt->execute([$branch]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $type=(int)$r['document_type'];
        if (!isset($defaults[$type])) continue;
        $defaults[$type]=sn_validate_rule($r,$type);
        $defaults[$type]['source']=(int)$r['branch_id']===0?'platform':'branch';
    }
    foreach ($defaults as &$rule) if (!isset($rule['source'])) $rule['source']='default';
    unset($rule);
    return $defaults;
}
function sn_year_parts(string $documentDate): array {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$documentDate);
    if (!$date || $date->format('Y-m-d')!==$documentDate) throw new DomainException('Invalid document date for numbering.');
    $year=(int)$date->format('Y');
    $month=(int)$date->format('n');
    $fyStart=$month>=4?$year:$year-1;
    return [
        'fy'=>substr((string)$fyStart,-2).'-'.substr((string)($fyStart+1),-2),
        'ym'=>$date->format('ym'),
        'year'=>$date->format('Y'),
        'none'=>'',
    ];
}
function sn_stem(array $rule,string $documentDate): string {
    $parts=sn_year_parts($documentDate);
    $period=$parts[$rule['format']];
    return $rule['prefix'].$rule['separator'].($period!==''?$period.$rule['separator']:'');
}
function sn_preview(array $rule,string $documentDate): string {
    return sn_stem($rule,$documentDate).str_pad((string)$rule['start_number'],(int)$rule['digits'],'0',STR_PAD_LEFT);
}
/**
 * Must be called inside a transaction AFTER locking the branches row FOR UPDATE.
 * Counters are held until invoice insert/update commits, so rolled-back sales do
 * not advance numbering. A counter is not cleared when a rule is edited/reset.
 */
function sn_next_number(PDO $pdo,int $branch,int $type,string $documentDate): string {
    $rules=sn_read_rules($pdo,$branch);
    $rule=$rules[$type]??null;
    if (!$rule) throw new DomainException('Document numbering is not configured.');
    $stem=sn_stem($rule,$documentDate);
    $period=sn_year_parts($documentDate)[$rule['format']];
    $periodKey=$period===''?'ALL':$period;
    // Existing documents with the same stem matter when a series is reconfigured
    // or re-enabled, including historic documents. No CAST of arbitrary suffixes.
    $maxStmt=$pdo->prepare('SELECT COALESCE(MAX(CAST(SUBSTRING(document_no, ?) AS UNSIGNED)),0)
      FROM sales_invoices WHERE branch_id=? AND document_type=? AND LEFT(document_no,?)=?
      AND SUBSTRING(document_no,?) REGEXP \'^[0-9]+$\'');
    $offset=strlen($stem)+1;
    $maxStmt->execute([$offset,$branch,$type,strlen($stem),$stem,$offset]);
    $maxExisting=(int)$maxStmt->fetchColumn();
    // Unique compound series key is the *rendered* stem plus date period: changing
    // a prefix then switching back cannot silently rewind the historical counter.
    $pdo->prepare('INSERT INTO sales_numbering_counters
       (branch_id,document_type,period_key,stem,next_number)
       VALUES (?,?,?,?,1) ON DUPLICATE KEY UPDATE next_number=next_number')
       ->execute([$branch,$type,$periodKey,$stem]);
    $q=$pdo->prepare('SELECT next_number FROM sales_numbering_counters
       WHERE branch_id=? AND document_type=? AND period_key=? AND stem=? FOR UPDATE');
    $q->execute([$branch,$type,$periodKey,$stem]);
    $counter=(int)$q->fetchColumn();
    $number=max($counter,(int)$rule['start_number'],$maxExisting+1);
    if (strlen((string)$number)>(int)$rule['digits']) {
        throw new DomainException('Sales document series is full. Increase serial digits in Settings.',409);
    }
    $docNo=$stem.str_pad((string)$number,(int)$rule['digits'],'0',STR_PAD_LEFT);
    if (strlen($docNo)>60) throw new DomainException('Sales document number exceeds database length.',409);
    $pdo->prepare('UPDATE sales_numbering_counters SET next_number=?
        WHERE branch_id=? AND document_type=? AND period_key=? AND stem=?')
        ->execute([$number+1,$branch,$type,$periodKey,$stem]);
    return $docNo;
}
