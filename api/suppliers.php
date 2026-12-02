<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

function supplier_tenant_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('Supplier Master is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id, b.company_id, b.branch_name, b.state_code, c.company_name
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :branch_id AND b.status = 1 AND c.status = 1
         LIMIT 1'
    );
    $stmt->execute([':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Your assigned branch is invalid or inactive.', 403);
    }

    return [
        'branch_id' => (int)$row['branch_id'],
        'company_id' => (int)$row['company_id'],
        'branch_name' => (string)$row['branch_name'],
        'state_code' => (string)($row['state_code'] ?? ''),
        'company_name' => (string)$row['company_name'],
    ];
}

function supplier_ref_id($value): int
{
    try {
        return decryptReference(trim((string)$value), 'supplier');
    } catch (Throwable $e) {
        json_error('Invalid Supplier reference.', 422);
    }
    return 0;
}

function supplier_next_code(int $branchId): string
{
    $stmt = db()->prepare(
        "SELECT supplier_code
         FROM suppliers
         WHERE branch_id = :branch_id
           AND supplier_code REGEXP '^SUP[0-9]+$'
         ORDER BY CAST(SUBSTRING(supplier_code, 4) AS UNSIGNED) DESC
         LIMIT 1"
    );
    $stmt->execute([':branch_id' => $branchId]);
    $last = (string)($stmt->fetchColumn() ?: '');
    $next = 1;

    if ($last !== '' && preg_match('/^SUP([0-9]+)$/i', $last, $matches)) {
        $next = ((int)$matches[1]) + 1;
    }

    return 'SUP' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
}

function supplier_record(int $branchId, int $supplierId): array
{
    $stmt = db()->prepare(
        'SELECT
            id, branch_id, supplier_code, supplier_name, mobile, alternate_mobile,
            email, gstin, pan, supplier_type,
            address_line1, address_line2, city, state_name, state_code, pincode, country,
            opening_balance, opening_balance_type, credit_limit, credit_days, payment_terms,
            account_holder_name, bank_name, account_number, ifsc_code, bank_branch, upi_id,
            contact_person, contact_mobile, notes,
            status, created_at, updated_at
         FROM suppliers
         WHERE id = :id AND branch_id = :branch_id
         LIMIT 1'
    );
    $stmt->execute([
        ':id' => $supplierId,
        ':branch_id' => $branchId,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Supplier not found.', 404);
    }

    $row['opening_balance'] = (float)$row['opening_balance'];
    $row['opening_balance_type'] = (int)$row['opening_balance_type'];
    $row['credit_limit'] = (float)$row['credit_limit'];
    $row['credit_days'] = (int)$row['credit_days'];
    $row['status'] = (int)$row['status'];
    $row['ref'] = encryptReference('supplier', (int)$row['id']);
    unset($row['id']);

    return $row;
}

function supplier_clean(array $data): array
{
    $errors = [];

    $supplierName = preg_replace('/\s+/', ' ', trim((string)($data['supplier_name'] ?? '')));
    $mobile = preg_replace('/\D+/', '', (string)($data['mobile'] ?? ''));
    $alternateMobile = preg_replace('/\D+/', '', (string)($data['alternate_mobile'] ?? ''));
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $gstin = strtoupper(preg_replace('/\s+/', '', trim((string)($data['gstin'] ?? ''))));
    $pan = strtoupper(preg_replace('/\s+/', '', trim((string)($data['pan'] ?? ''))));
    $supplierType = preg_replace('/\s+/', ' ', trim((string)($data['supplier_type'] ?? '')));

    $addressLine1 = preg_replace('/\s+/', ' ', trim((string)($data['address_line1'] ?? '')));
    $addressLine2 = preg_replace('/\s+/', ' ', trim((string)($data['address_line2'] ?? '')));
    $city = preg_replace('/\s+/', ' ', trim((string)($data['city'] ?? '')));
    $stateName = preg_replace('/\s+/', ' ', trim((string)($data['state_name'] ?? '')));
    $stateCode = preg_replace('/\D+/', '', trim((string)($data['state_code'] ?? '')));
    $pincode = preg_replace('/\D+/', '', trim((string)($data['pincode'] ?? '')));
    $country = preg_replace('/\s+/', ' ', trim((string)($data['country'] ?? 'India')));

    $openingBalanceRaw = trim((string)($data['opening_balance'] ?? '0'));
    $openingBalanceType = (int)($data['opening_balance_type'] ?? 1);
    $creditLimitRaw = trim((string)($data['credit_limit'] ?? '0'));
    $creditDays = (int)($data['credit_days'] ?? 0);
    $paymentTerms = preg_replace('/\s+/', ' ', trim((string)($data['payment_terms'] ?? '')));

    $accountHolderName = preg_replace('/\s+/', ' ', trim((string)($data['account_holder_name'] ?? '')));
    $bankName = preg_replace('/\s+/', ' ', trim((string)($data['bank_name'] ?? '')));
    $accountNumber = preg_replace('/\s+/', '', trim((string)($data['account_number'] ?? '')));
    $ifscCode = strtoupper(preg_replace('/\s+/', '', trim((string)($data['ifsc_code'] ?? ''))));
    $bankBranch = preg_replace('/\s+/', ' ', trim((string)($data['bank_branch'] ?? '')));
    $upiId = trim((string)($data['upi_id'] ?? ''));

    $contactPerson = preg_replace('/\s+/', ' ', trim((string)($data['contact_person'] ?? '')));
    $contactMobile = preg_replace('/\D+/', '', (string)($data['contact_mobile'] ?? ''));
    $notes = trim((string)($data['notes'] ?? ''));
    $status = normalize_status($data['status'] ?? 1);

    if ($supplierName === '' || mb_strlen($supplierName) > 150) {
        $errors['supplier_name'] = 'Supplier Name is required and must be within 150 characters.';
    }
    if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
        $errors['mobile'] = 'Enter a valid 10 digit mobile number.';
    }
    if ($alternateMobile !== '' && !preg_match('/^[6-9][0-9]{9}$/', $alternateMobile)) {
        $errors['alternate_mobile'] = 'Enter a valid 10 digit alternate mobile number.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($gstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
        $errors['gstin'] = 'Enter a valid 15 character GSTIN.';
    }
    if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
        $errors['pan'] = 'Enter a valid PAN.';
    }
    if ($stateCode !== '' && !preg_match('/^[0-9]{2}$/', $stateCode)) {
        $errors['state_code'] = 'State Code must contain exactly 2 digits.';
    }
    if ($pincode !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
        $errors['pincode'] = 'Enter a valid 6 digit pincode.';
    }
    if ($gstin !== '' && $stateCode !== '' && substr($gstin, 0, 2) !== $stateCode) {
        $errors['gstin'] = 'GSTIN state code must match State Code.';
    }
    if (!is_numeric($openingBalanceRaw) || (float)$openingBalanceRaw < 0) {
        $errors['opening_balance'] = 'Opening Balance must be zero or greater.';
    }
    if (!in_array($openingBalanceType, [1, 2], true)) {
        $errors['opening_balance_type'] = 'Select Payable or Advance Paid.';
    }
    if (!is_numeric($creditLimitRaw) || (float)$creditLimitRaw < 0) {
        $errors['credit_limit'] = 'Credit Limit must be zero or greater.';
    }
    if ($creditDays < 0 || $creditDays > 3650) {
        $errors['credit_days'] = 'Credit Days must be between 0 and 3650.';
    }
    if ($ifscCode !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifscCode)) {
        $errors['ifsc_code'] = 'Enter a valid IFSC code.';
    }
    if ($contactMobile !== '' && !preg_match('/^[6-9][0-9]{9}$/', $contactMobile)) {
        $errors['contact_mobile'] = 'Enter a valid 10 digit contact mobile number.';
    }

    $limits = [
        'supplier_type' => [$supplierType, 50],
        'address_line1' => [$addressLine1, 255],
        'address_line2' => [$addressLine2, 255],
        'city' => [$city, 100],
        'state_name' => [$stateName, 100],
        'country' => [$country, 100],
        'payment_terms' => [$paymentTerms, 255],
        'account_holder_name' => [$accountHolderName, 150],
        'bank_name' => [$bankName, 150],
        'account_number' => [$accountNumber, 100],
        'bank_branch' => [$bankBranch, 150],
        'upi_id' => [$upiId, 150],
        'contact_person' => [$contactPerson, 150],
        'notes' => [$notes, 1000],
    ];
    foreach ($limits as $field => [$value, $max]) {
        if ($value !== '' && mb_strlen($value) > $max) {
            $errors[$field] = ucwords(str_replace('_', ' ', $field)) . " must be within {$max} characters.";
        }
    }

    if ($errors) {
        json_error('Supplier validation failed.', 422, $errors);
    }

    $nullable = static function (string $value): ?string {
        return $value === '' ? null : $value;
    };

    return [
        'supplier_name' => $supplierName,
        'mobile' => $mobile,
        'alternate_mobile' => $nullable($alternateMobile),
        'email' => $nullable($email),
        'gstin' => $nullable($gstin),
        'pan' => $nullable($pan),
        'supplier_type' => $nullable($supplierType),
        'address_line1' => $nullable($addressLine1),
        'address_line2' => $nullable($addressLine2),
        'city' => $nullable($city),
        'state_name' => $nullable($stateName),
        'state_code' => $nullable($stateCode),
        'pincode' => $nullable($pincode),
        'country' => $country === '' ? 'India' : $country,
        'opening_balance' => round((float)$openingBalanceRaw, 2),
        'opening_balance_type' => $openingBalanceType,
        'credit_limit' => round((float)$creditLimitRaw, 2),
        'credit_days' => $creditDays,
        'payment_terms' => $nullable($paymentTerms),
        'account_holder_name' => $nullable($accountHolderName),
        'bank_name' => $nullable($bankName),
        'account_number' => $nullable($accountNumber),
        'ifsc_code' => $nullable($ifscCode),
        'bank_branch' => $nullable($bankBranch),
        'upi_id' => $nullable($upiId),
        'contact_person' => $nullable($contactPerson),
        'contact_mobile' => $nullable($contactMobile),
        'notes' => $nullable($notes),
        'status' => $status,
    ];
}

function supplier_validate_unique(int $branchId, ?string $gstin, int $excludeId = 0): void
{
    if ($gstin === null) {
        return;
    }

    $sql = 'SELECT id FROM suppliers WHERE branch_id = :branch_id AND gstin = :gstin';
    $params = [':branch_id' => $branchId, ':gstin' => $gstin];
    if ($excludeId > 0) {
        $sql .= ' AND id <> :id';
        $params[':id'] = $excludeId;
    }
    $sql .= ' LIMIT 1';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    if ($stmt->fetchColumn()) {
        json_error('Supplier validation failed.', 409, [
            'gstin' => 'This GSTIN is already assigned to another supplier.',
        ]);
    }
}

$method = request_method();

if ($method === 'GET' && isset($_GET['options'])) {
    $access = require_permission('supplier-list.php', ACTION_VIEW);
    $context = supplier_tenant_context($access['user']);

    json_success('Supplier options loaded.', [
        'next_supplier_code' => supplier_next_code($context['branch_id']),
        'branch' => $context,
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['ref'])) {
    $access = require_permission('supplier-list.php', ACTION_VIEW);
    $context = supplier_tenant_context($access['user']);
    $supplierId = supplier_ref_id($_GET['ref']);

    json_success('Supplier loaded.', [
        'supplier' => supplier_record($context['branch_id'], $supplierId),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['datatable'])) {
    $access = require_permission('supplier-list.php', ACTION_VIEW);
    $context = supplier_tenant_context($access['user']);
    $branchId = $context['branch_id'];

    $draw = max(0, (int)($_GET['draw'] ?? 0));
    $start = max(0, (int)($_GET['start'] ?? 0));
    $lengthRaw = (int)($_GET['length'] ?? 10);
    $length = $lengthRaw < 0 ? 100000 : max(1, min(100000, $lengthRaw));
    $search = trim((string)($_GET['search']['value'] ?? ''));
    $supplierType = trim((string)($_GET['supplier_type'] ?? ''));
    $status = ($_GET['status'] ?? '') === '' ? null : normalize_status($_GET['status']);

    $where = ['branch_id = :branch_id'];
    $params = [':branch_id' => $branchId];

    if ($search !== '') {
        $where[] = '(supplier_code LIKE :s1 OR supplier_name LIKE :s2 OR mobile LIKE :s3 OR COALESCE(gstin, \'\') LIKE :s4 OR COALESCE(city, \'\') LIKE :s5 OR COALESCE(state_name, \'\') LIKE :s6)';
        foreach ([':s1', ':s2', ':s3', ':s4', ':s5', ':s6'] as $key) {
            $params[$key] = '%' . $search . '%';
        }
    }
    if ($supplierType !== '') {
        $where[] = 'supplier_type = :supplier_type';
        $params[':supplier_type'] = $supplierType;
    }
    if ($status !== null) {
        $where[] = 'status = :status';
        $params[':status'] = $status;
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $stmt = db()->prepare('SELECT COUNT(*) FROM suppliers WHERE branch_id = :branch_id');
    $stmt->execute([':branch_id' => $branchId]);
    $total = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM suppliers' . $whereSql);
    $stmt->execute($params);
    $filtered = (int)$stmt->fetchColumn();

    $stmt = db()->prepare(
        'SELECT
            COUNT(*) AS total_suppliers,
            COALESCE(SUM(status = 1), 0) AS active_suppliers,
            COALESCE(SUM(CASE WHEN opening_balance_type = 1 THEN opening_balance ELSE 0 END), 0) AS opening_payable,
            COALESCE(SUM(CASE WHEN opening_balance_type = 2 THEN opening_balance ELSE 0 END), 0) AS opening_advance
         FROM suppliers' . $whereSql
    );
    $stmt->execute($params);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = db()->prepare(
        'SELECT
            id, supplier_code, supplier_name, mobile, gstin, supplier_type,
            city, state_name, opening_balance, opening_balance_type,
            credit_limit, credit_days, status
         FROM suppliers' . $whereSql . '
         ORDER BY id DESC
         LIMIT :start, :length'
    );
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row['ref'] = encryptReference('supplier', (int)$row['id']);
        unset($row['id']);
        $row['opening_balance'] = (float)$row['opening_balance'];
        $row['opening_balance_type'] = (int)$row['opening_balance_type'];
        $row['credit_limit'] = (float)$row['credit_limit'];
        $row['credit_days'] = (int)$row['credit_days'];
        $row['status'] = (int)$row['status'];
        $rows[] = $row;
    }

    $typeStmt = db()->prepare(
        'SELECT DISTINCT supplier_type
         FROM suppliers
         WHERE branch_id = :branch_id AND supplier_type IS NOT NULL AND supplier_type <> \'\'
         ORDER BY supplier_type'
    );
    $typeStmt->execute([':branch_id' => $branchId]);

    json_success('Suppliers loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $rows,
        ],
        'summary' => [
            'total_suppliers' => (int)($summary['total_suppliers'] ?? 0),
            'active_suppliers' => (int)($summary['active_suppliers'] ?? 0),
            'opening_payable' => (float)($summary['opening_payable'] ?? 0),
            'opening_advance' => (float)($summary['opening_advance'] ?? 0),
        ],
        'supplier_types' => array_values(array_filter(array_map('strval', $typeStmt->fetchAll(PDO::FETCH_COLUMN)))),
        'allowed_actions' => $access['actions'],
    ]);
}

if ($method === 'PATCH') {
    $data = request_data();
    $status = normalize_status($data['status'] ?? 1);
    $action = $status === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE;
    $access = require_permission('supplier-list.php', $action);
    $context = supplier_tenant_context($access['user']);
    $supplierId = supplier_ref_id($data['ref'] ?? '');
    $old = supplier_record($context['branch_id'], $supplierId);

    db()->prepare(
        'UPDATE suppliers
         SET status = :status, updated_by = :updated_by, updated_at = NOW()
         WHERE id = :id AND branch_id = :branch_id'
    )->execute([
        ':status' => $status,
        ':updated_by' => (int)$access['user']['id'],
        ':id' => $supplierId,
        ':branch_id' => $context['branch_id'],
    ]);

    audit_log((int)$access['user']['id'], $action, [
        'company_id' => $context['company_id'],
        'branch_id' => $context['branch_id'],
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $supplierId,
        'old_data' => $old,
        'new_data' => supplier_record($context['branch_id'], $supplierId),
    ]);

    json_success($status === 1 ? 'Supplier activated.' : 'Supplier deactivated.');
}

if ($method === 'POST' || $method === 'PUT') {
    $isUpdate = $method === 'PUT';
    $access = require_permission('supplier-list.php', $isUpdate ? ACTION_UPDATE : ACTION_CREATE);
    $context = supplier_tenant_context($access['user']);
    $data = request_data();
    $supplierId = $isUpdate ? supplier_ref_id($data['ref'] ?? '') : 0;
    $old = $isUpdate ? supplier_record($context['branch_id'], $supplierId) : null;
    $clean = supplier_clean($data);

    supplier_validate_unique($context['branch_id'], $clean['gstin'], $supplierId);

    if ($isUpdate && $old && (int)$old['status'] !== (int)$clean['status']) {
        require_permission('supplier-list.php', (int)$clean['status'] === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE);
    }
    if (!$isUpdate && (int)$clean['status'] === 0) {
        require_permission('supplier-list.php', ACTION_DEACTIVATE);
    }

    if ($isUpdate) {
        // supplier_payment_allocations currently has no standalone unapplied-advance
        // allocation type. Prevent silently turning already-paid money into a
        // fabricated opening balance or making previously used credit negative.
        $openingPdo=db();
        $openingPdo->beginTransaction();
        try {
            $lock=$openingPdo->prepare('SELECT opening_balance,opening_balance_type FROM suppliers WHERE id=? AND branch_id=? FOR UPDATE');
            $lock->execute([$supplierId,$context['branch_id']]);
            $saved=$lock->fetch(PDO::FETCH_ASSOC);
            if(!$saved)throw new DomainException('Supplier was removed during editing.');
            $oldType=(int)$saved['opening_balance_type'];
            $newType=(int)$clean['opening_balance_type'];
            $oldAmount=round((float)$saved['opening_balance'],2);
            $newAmount=round((float)$clean['opening_balance'],2);
            if($oldType!==$newType || abs($oldAmount-$newAmount)>0.009){
                if($oldType===1){
                    $q=$openingPdo->prepare('SELECT COALESCE(SUM(spa.amount+spa.settlement_discount_amount),0) FROM supplier_payment_allocations spa JOIN supplier_payments sp ON sp.id=spa.supplier_payment_id AND sp.status=1 WHERE sp.branch_id=? AND sp.supplier_id=? AND spa.allocation_type=1');
                    $q->execute([$context['branch_id'],$supplierId]);
                    $money=(float)$q->fetchColumn();
                    $q=$openingPdo->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_credit_allocations WHERE branch_id=? AND supplier_id=? AND allocation_type=1');
                    $q->execute([$context['branch_id'],$supplierId]);
                    $used=round($money+(float)$q->fetchColumn(),2);
                }else{
                    $q=$openingPdo->prepare('SELECT COALESCE(SUM(amount),0) FROM supplier_credit_allocations WHERE branch_id=? AND supplier_id=? AND credit_source_type=1');
                    $q->execute([$context['branch_id'],$supplierId]);
                    $used=round((float)$q->fetchColumn(),2);
                }
                if($oldType!==$newType && $used>0.009)
                    throw new DomainException('Supplier opening type has existing allocations. Reconcile linked payments or credits before changing it.');
                if($oldType===$newType && $newAmount+0.009<$used)
                    throw new DomainException('Opening amount is lower than already applied payments/credits. Reconcile supplier allocations first; no real supplier payment will be deleted.');
            }
        $assignments = [];
        $params = [
            ':id' => $supplierId,
            ':branch_id' => $context['branch_id'],
            ':updated_by' => (int)$access['user']['id'],
        ];
        foreach ($clean as $key => $value) {
            $assignments[] = "`{$key}` = :{$key}";
            $params[':' . $key] = $value;
        }
        $sql = 'UPDATE suppliers SET ' . implode(', ', $assignments) . ', updated_by = :updated_by, updated_at = NOW() WHERE id = :id AND branch_id = :branch_id';
        $openingPdo->prepare($sql)->execute($params);
        $openingPdo->commit();
        }catch(Throwable $openingError){
            if($openingPdo->inTransaction())$openingPdo->rollBack();
            if($openingError instanceof DomainException)json_error($openingError->getMessage(),409);
            throw $openingError;
        }
    } else {
        $supplierCode = supplier_next_code($context['branch_id']);
        $columns = array_keys($clean);
        $columnSql = implode(', ', array_map(static fn($key) => "`{$key}`", $columns));
        $valueSql = implode(', ', array_map(static fn($key) => ':' . $key, $columns));
        $params = [
            ':branch_id' => $context['branch_id'],
            ':supplier_code' => $supplierCode,
            ':created_by' => (int)$access['user']['id'],
            ':updated_by' => (int)$access['user']['id'],
        ];
        foreach ($clean as $key => $value) {
            $params[':' . $key] = $value;
        }
        $sql = 'INSERT INTO suppliers (branch_id, supplier_code, ' . $columnSql . ', created_by, updated_by, created_at, updated_at)
                VALUES (:branch_id, :supplier_code, ' . $valueSql . ', :created_by, :updated_by, NOW(), NOW())';
        db()->prepare($sql)->execute($params);
        $supplierId = (int)db()->lastInsertId();
    }

    $new = supplier_record($context['branch_id'], $supplierId);

    audit_log((int)$access['user']['id'], $isUpdate ? ACTION_UPDATE : ACTION_CREATE, [
        'company_id' => $context['company_id'],
        'branch_id' => $context['branch_id'],
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $supplierId,
        'old_data' => $old,
        'new_data' => $new,
    ]);

    json_success(
        $isUpdate ? 'Supplier updated successfully.' : 'Supplier created successfully.',
        ['supplier' => $new],
        $isUpdate ? 200 : 201
    );
}

json_error('Unsupported request.', 405);
