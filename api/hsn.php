<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

function hsn_tenant_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('HSN management is available only for tenant users.', 403);
    }

    $branchId = (int)($user['branch_id'] ?? 0);
    if ($branchId < 1) {
        json_error('No active branch is assigned to your account.', 403);
    }

    $stmt = db()->prepare(
        'SELECT b.id AS branch_id, b.company_id, b.branch_name, c.company_name
         FROM branches b
         INNER JOIN companies c ON c.id = b.company_id
         WHERE b.id = :branch_id AND b.status = 1 AND c.status = 1
         LIMIT 1'
    );
    $stmt->execute([':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Your assigned tenant branch is invalid or inactive.', 403);
    }

    return [
        'branch_id' => (int)$row['branch_id'],
        'company_id' => (int)$row['company_id'],
        'branch_name' => (string)$row['branch_name'],
        'company_name' => (string)$row['company_name'],
    ];
}

function hsn_record(int $branchId, int $id): array
{
    $stmt = db()->prepare(
        'SELECT id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate,
                status, created_by, updated_by, created_at, updated_at
         FROM hsn_master
         WHERE id = :id AND branch_id = :branch_id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('HSN record was not found.', 404);
    }

    $row['id'] = (int)$row['id'];
    $row['status'] = (int)$row['status'];
    $row['created_by'] = (int)$row['created_by'];
    $row['updated_by'] = $row['updated_by'] === null ? null : (int)$row['updated_by'];
    foreach (['gst_rate', 'cgst_rate', 'sgst_rate', 'igst_rate', 'cess_rate'] as $key) {
        $row[$key] = (float)$row[$key];
    }

    return $row;
}

function hsn_clean_code($value): string
{
    $code = trim((string)$value);
    if (!preg_match('/^[0-9]{2,8}$/', $code)) {
        json_error('HSN validation failed.', 422, [
            'hsn_code' => 'HSN code must contain 2 to 8 digits.',
        ]);
    }
    return $code;
}

function hsn_clean_description($value): ?string
{
    $description = preg_replace('/\s+/', ' ', trim((string)$value));
    if ($description === '') return null;
    if (mb_strlen($description) > 255) {
        json_error('HSN validation failed.', 422, [
            'description' => 'Description must be within 255 characters.',
        ]);
    }
    return $description;
}

function hsn_clean_rate($value): float
{
    if (!is_numeric($value)) {
        json_error('HSN validation failed.', 422, ['gst_rate' => 'GST percentage must be a number.']);
    }
    $rate = round((float)$value, 2);
    if ($rate < 0 || $rate > 100) {
        json_error('HSN validation failed.', 422, ['gst_rate' => 'GST percentage must be between 0 and 100.']);
    }
    return $rate;
}

function hsn_assert_unique(int $branchId, string $code, int $excludeId = 0): void
{
    $sql = 'SELECT id FROM hsn_master WHERE branch_id = :branch_id AND hsn_code = :hsn_code';
    $params = [':branch_id' => $branchId, ':hsn_code' => $code];
    if ($excludeId > 0) {
        $sql .= ' AND id <> :id';
        $params[':id'] = $excludeId;
    }
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    if ($stmt->fetchColumn()) {
        json_error('HSN code already exists.', 409, ['hsn_code' => 'Use a unique HSN code within this branch.']);
    }
}

$method = request_method();
$viewAccess = null;
$context = null;

if ($method === 'GET') {
    $viewAccess = require_permission('hsn.php', ACTION_VIEW);
    $context = hsn_tenant_context($viewAccess['user']);
}

if ($method === 'GET' && isset($_GET['id'])) {
    json_success('HSN loaded.', [
        'hsn' => hsn_record($context['branch_id'], positive_id($_GET['id'])),
        'allowed_actions' => $viewAccess['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['datatable'])) {
    $draw = max(0, (int)($_GET['draw'] ?? 0));
    $start = max(0, (int)($_GET['start'] ?? 0));
    $lengthRaw = (int)($_GET['length'] ?? 10);
    $length = $lengthRaw < 0 ? 100000 : max(1, min(100000, $lengthRaw));
    $search = trim((string)($_GET['search']['value'] ?? ''));
    $status = ($_GET['status'] ?? '') === '' ? null : normalize_status($_GET['status']);
    $gstRate = ($_GET['gst_rate'] ?? '') === '' ? null : hsn_clean_rate($_GET['gst_rate']);

    $where = ['branch_id = :branch_id'];
    $params = [':branch_id' => $context['branch_id']];

    if ($search !== '') {
        $where[] = '(hsn_code LIKE :search_code OR description LIKE :search_description)';
        $params[':search_code'] = '%' . $search . '%';
        $params[':search_description'] = '%' . $search . '%';
    }
    if ($status !== null) {
        $where[] = 'status = :status';
        $params[':status'] = $status;
    }
    if ($gstRate !== null) {
        $where[] = 'gst_rate = :gst_rate';
        $params[':gst_rate'] = $gstRate;
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $totalStmt = db()->prepare('SELECT COUNT(*) FROM hsn_master WHERE branch_id = :branch_id');
    $totalStmt->execute([':branch_id' => $context['branch_id']]);
    $total = (int)$totalStmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM hsn_master' . $whereSql);
    $stmt->execute($params);
    $filtered = (int)$stmt->fetchColumn();

    $stmt = db()->prepare(
        'SELECT COUNT(*) AS total_hsn,
                COALESCE(SUM(status = 1), 0) AS active_hsn,
                COALESCE(SUM(status = 0), 0) AS inactive_hsn,
                COUNT(DISTINCT gst_rate) AS gst_slabs
         FROM hsn_master' . $whereSql
    );
    $stmt->execute($params);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $columns = ['hsn_code', 'description', 'gst_rate', 'status'];
    $orderColumn = (int)($_GET['order'][0]['column'] ?? 0);
    $orderDir = strtolower((string)($_GET['order'][0]['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $orderBy = $columns[$orderColumn] ?? 'hsn_code';

    $sql = 'SELECT id, hsn_code, description, gst_rate, status
            FROM hsn_master' . $whereSql . '
            ORDER BY ' . $orderBy . ' ' . $orderDir . ', id ASC
            LIMIT :start, :length';
    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        if ($key === ':status' || $key === ':branch_id') {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, (string)$value, PDO::PARAM_STR);
        }
    }
    $stmt->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['gst_rate'] = (float)$row['gst_rate'];
        $row['status'] = (int)$row['status'];
    }
    unset($row);

    $ratesStmt = db()->prepare(
        'SELECT DISTINCT gst_rate FROM hsn_master WHERE branch_id = :branch_id ORDER BY gst_rate ASC'
    );
    $ratesStmt->execute([':branch_id' => $context['branch_id']]);
    $filterRates = $ratesStmt->fetchAll(PDO::FETCH_COLUMN);
    $filterRates = array_map('floatval', $filterRates ?: []);

    json_success('HSN records loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $rows,
        ],
        'summary' => [
            'total_hsn' => (int)($summary['total_hsn'] ?? 0),
            'active_hsn' => (int)($summary['active_hsn'] ?? 0),
            'inactive_hsn' => (int)($summary['inactive_hsn'] ?? 0),
            'gst_slabs' => (int)($summary['gst_slabs'] ?? 0),
        ],
        'filter_gst_rates' => $filterRates,
        'allowed_actions' => $viewAccess['actions'],
    ]);
}

if ($method === 'GET') {
    $onlyActive = isset($_GET['active']) && (int)$_GET['active'] === 1;
    $sql = 'SELECT id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate, status
            FROM hsn_master WHERE branch_id = :branch_id';
    if ($onlyActive) $sql .= ' AND status = 1';
    $sql .= ' ORDER BY hsn_code ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute([':branch_id' => $context['branch_id']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['status'] = (int)$row['status'];
        foreach (['gst_rate', 'cgst_rate', 'sgst_rate', 'igst_rate', 'cess_rate'] as $key) {
            $row[$key] = (float)$row[$key];
        }
    }
    unset($row);
    json_success('HSN records loaded.', [
        'hsn_codes' => $rows,
        'allowed_actions' => $viewAccess['actions'],
    ]);
}

if ($method === 'POST' || $method === 'PUT') {
    $isUpdate = $method === 'PUT';
    $fromProduct = !$isUpdate && isset($_GET['from_product']) && (int)$_GET['from_product'] === 1;
    $access = require_permission(
        $fromProduct ? 'product-form.php' : 'hsn.php',
        $isUpdate ? ACTION_UPDATE : ACTION_CREATE
    );
    $context = hsn_tenant_context($access['user']);
    $data = request_data();
    $id = $isUpdate ? positive_id($data['id'] ?? 0) : 0;
    $old = $isUpdate ? hsn_record($context['branch_id'], $id) : null;

    $code = hsn_clean_code($data['hsn_code'] ?? '');
    $description = hsn_clean_description($data['description'] ?? '');
    $gstRate = hsn_clean_rate($data['gst_rate'] ?? 0);
    $status = normalize_status($data['status'] ?? 1);
    hsn_assert_unique($context['branch_id'], $code, $id);

    $cgstRate = round($gstRate / 2, 2);
    $sgstRate = round($gstRate / 2, 2);
    $igstRate = $gstRate;
    $cessRate = $isUpdate ? (float)($old['cess_rate'] ?? 0) : 0.0;

    try {
        if ($isUpdate) {
            db()->prepare(
                'UPDATE hsn_master
                 SET hsn_code = :hsn_code,
                     description = :description,
                     gst_rate = :gst_rate,
                     cgst_rate = :cgst_rate,
                     sgst_rate = :sgst_rate,
                     igst_rate = :igst_rate,
                     cess_rate = :cess_rate,
                     status = :status,
                     updated_by = :updated_by,
                     updated_at = NOW()
                 WHERE id = :id AND branch_id = :branch_id'
            )->execute([
                ':hsn_code' => $code,
                ':description' => $description,
                ':gst_rate' => $gstRate,
                ':cgst_rate' => $cgstRate,
                ':sgst_rate' => $sgstRate,
                ':igst_rate' => $igstRate,
                ':cess_rate' => $cessRate,
                ':status' => $status,
                ':updated_by' => (int)$access['user']['id'],
                ':id' => $id,
                ':branch_id' => $context['branch_id'],
            ]);
        } else {
            db()->prepare(
                'INSERT INTO hsn_master
                 (branch_id, hsn_code, description, gst_rate, cgst_rate, sgst_rate, igst_rate, cess_rate,
                  status, created_by, updated_by, created_at, updated_at)
                 VALUES
                 (:branch_id, :hsn_code, :description, :gst_rate, :cgst_rate, :sgst_rate, :igst_rate, :cess_rate,
                  :status, :created_by, :updated_by, NOW(), NOW())'
            )->execute([
                ':hsn_code' => $code,
                ':description' => $description,
                ':gst_rate' => $gstRate,
                ':cgst_rate' => $cgstRate,
                ':sgst_rate' => $sgstRate,
                ':igst_rate' => $igstRate,
                ':cess_rate' => 0,
                ':status' => $status,
                ':branch_id' => $context['branch_id'],
                ':created_by' => (int)$access['user']['id'],
                ':updated_by' => (int)$access['user']['id'],
            ]);
            $id = (int)db()->lastInsertId();
        }
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            json_error('HSN code already exists in this branch.', 409, ['hsn_code' => 'Use a unique HSN code within this branch.']);
        }
        throw $e;
    }

    $new = hsn_record($context['branch_id'], $id);
    audit_log((int)$access['user']['id'], $isUpdate ? ACTION_UPDATE : ACTION_CREATE, [
        'company_id' => $context['company_id'],
        'branch_id' => $context['branch_id'],
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $id,
        'old_data' => $old,
        'new_data' => $new,
    ]);

    json_success(
        $isUpdate ? 'HSN updated successfully.' : 'HSN created successfully.',
        ['hsn' => $new],
        $isUpdate ? 200 : 201
    );
}

if ($method === 'PATCH') {
    $data = request_data();
    $status = normalize_status($data['status'] ?? 1);
    $access = require_permission('hsn.php', $status === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE);
    $context = hsn_tenant_context($access['user']);
    $id = positive_id($data['id'] ?? 0);
    $old = hsn_record($context['branch_id'], $id);

    db()->prepare(
        'UPDATE hsn_master
         SET status = :status, updated_by = :updated_by, updated_at = NOW()
         WHERE id = :id AND branch_id = :branch_id'
    )->execute([
        ':status' => $status,
        ':updated_by' => (int)$access['user']['id'],
        ':id' => $id,
        ':branch_id' => $context['branch_id'],
    ]);

    audit_log((int)$access['user']['id'], $status === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE, [
        'company_id' => $context['company_id'],
        'branch_id' => $context['branch_id'],
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $id,
        'old_data' => $old,
    ]);

    json_success($status === 1 ? 'HSN activated.' : 'HSN deactivated.');
}

json_error('Unsupported request.', 405);
