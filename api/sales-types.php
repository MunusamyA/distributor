<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/include/bootstrap.php';

function sales_type_tenant_context(array $user): array
{
    if ((int)($user['role_type'] ?? 0) === 2) {
        json_error('This module is available only for tenant users.', 403);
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

function sales_type_display_code(int $id): string
{
    return 'STY' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
}

function sales_type_next_code(int $branchId): string
{
    $stmt = db()->prepare('SELECT COALESCE(MAX(id), 0) + 1 FROM sales_types WHERE branch_id = :branch_id');
    $stmt->execute([':branch_id' => $branchId]);
    return sales_type_display_code((int)$stmt->fetchColumn());
}

function sales_type_record(int $branchId, int $id): array
{
    $stmt = db()->prepare(
        'SELECT id, branch_id, seller_type_name, markup_type, markup_value, profit_gst_percent, sort_order, status, created_by, created_at, updated_at
         FROM sales_types
         WHERE id = :id AND branch_id = :branch_id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id, ':branch_id' => $branchId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        json_error('Sales Type not found.', 404);
    }

    $row['id'] = (int)$row['id'];
    $row['branch_id'] = (int)$row['branch_id'];
    $row['sort_order'] = (int)$row['sort_order'];
    $row['markup_type'] = (int)$row['markup_type'];
    $row['markup_value'] = (float)$row['markup_value'];
    $row['profit_gst_percent'] = (float)$row['profit_gst_percent'];
    $row['status'] = (int)$row['status'];
    $row['created_by'] = (int)$row['created_by'];
    $row['sales_type_code'] = sales_type_display_code($row['id']);

    return $row;
}

function sales_type_clean_name($value): string
{
    $value = preg_replace('/\s+/', ' ', trim((string)$value));
    if ($value === '' || mb_strlen($value) > 120) {
        json_error('Sales Type validation failed.', 422, [
            'seller_type_name' => 'Sales Type Name is required and must be within 120 characters.',
        ]);
    }
    return $value;
}

/** Master defaults are copied to a product when its Sales Type pricing is first configured. */
function sales_type_markup_input(array $data): array
{
    $typeRaw = $data['markup_type'] ?? null;
    if ($typeRaw === null || !in_array((string)$typeRaw, ['1', '2'], true)) {
        json_error('Sales Type validation failed.', 422, [
            'markup_type' => 'Select Percentage or Fixed Amount.',
        ]);
    }

    $valueRaw = trim((string)($data['markup_value'] ?? ''));
    // DECIMAL(15,2): 13 integer digits and up to 2 fractional digits.
    if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $valueRaw)) {
        json_error('Sales Type validation failed.', 422, [
            'markup_value' => 'Markup Value must be a non-negative number with up to 2 decimal places.',
        ]);
    }
    return [(int)$typeRaw, $valueRaw];
}

/** Profit GST is a user-defined pricing component, never statutory GST. */
function sales_type_profit_gst_input(array $data): string
{
    $raw = trim((string)($data['profit_gst_percent'] ?? ''));
    if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $raw) || (float)$raw > 100) {
        json_error('Sales Type validation failed.', 422, [
            'profit_gst_percent' => 'Profit GST must be between 0 and 100 percent (up to 2 decimals).',
        ]);
    }
    return $raw;
}

function sales_type_assert_unique(int $branchId, string $name, int $excludeId = 0): void
{
    $sql = 'SELECT id FROM sales_types
            WHERE branch_id = :branch_id
              AND LOWER(seller_type_name) = LOWER(:name)';
    $params = [':branch_id' => $branchId, ':name' => $name];

    if ($excludeId > 0) {
        $sql .= ' AND id <> :id';
        $params[':id'] = $excludeId;
    }

    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    if ($stmt->fetchColumn()) {
        json_error('Sales Type already exists.', 409, [
            'seller_type_name' => 'This Sales Type Name is already in use.',
        ]);
    }
}


/**
 * Master markup is authoritative when a Sales Type is created or edited.
 * Save the matching price row for EVERY branch product with a valid cost in the
 * current tenant branch.  Other branches/types and posted documents stay untouched.
 * The configurable sales_types.profit_gst_percent is a pricing component, not statutory GST.
 * Product-specific manual prices may be entered afterwards in Product Master;
 * editing this Sales Type again intentionally replaces those matching prices.
 */
function sales_type_reprice_products(PDO $pdo, int $branchId, int $typeId, int $markupType, string $markupValue, string $profitPct, int $userId): int
{
    $query = 'INSERT INTO product_sales_prices
        (branch_id, product_id, seller_type_id, markup_type, markup_value,
         sale_price, status, created_by, created_at, updated_at)
        SELECT p.branch_id, p.id, :seller_type, :saved_type, :saved_value,
               ROUND(p.purchase_price +
                 (CASE WHEN :calculation_type = 2 THEN :fixed_markup
                       ELSE p.purchase_price * :percent_markup / 100 END) * (1 + :profit_percent / 100), 2),
               1, :created_by, NOW(), NOW()
        FROM products p
        WHERE p.branch_id = :branch_id AND p.purchase_price > 0
        ON DUPLICATE KEY UPDATE
            markup_type = VALUES(markup_type),
            markup_value = VALUES(markup_value),
            sale_price = VALUES(sale_price),
            status = 1,
            updated_at = NOW()';
    $pdo->prepare($query)->execute([
        ':seller_type' => $typeId,
        ':saved_type' => $markupType,
        ':saved_value' => $markupValue,
        ':calculation_type' => $markupType,
        ':fixed_markup' => $markupValue,
        ':percent_markup' => $markupValue,
        ':profit_percent' => $profitPct,
        ':created_by' => $userId,
        ':branch_id' => $branchId,
    ]);

    // The old single-price columns are an optional legacy fallback. Only a
    // Retail Sales Type drives that fallback; never replace it for Wholesale.
    $typeStmt = $pdo->prepare('SELECT seller_type_name FROM sales_types WHERE id=? AND branch_id=?');
    $typeStmt->execute([$typeId, $branchId]);
    if (strcasecmp((string)$typeStmt->fetchColumn(), 'Retail') === 0) {
        $pdo->prepare('UPDATE products p
             JOIN product_sales_prices spp ON spp.product_id=p.id
                 AND spp.branch_id=p.branch_id AND spp.seller_type_id=?
             SET p.sale_price=spp.sale_price, p.base_selling_price=spp.sale_price,
                 p.updated_at=NOW()
             WHERE p.branch_id=? AND p.purchase_price>0')
            ->execute([$typeId, $branchId]);
    }
    $count = $pdo->prepare('SELECT COUNT(*) FROM product_sales_prices
        WHERE branch_id=? AND seller_type_id=? AND status=1');
    $count->execute([$branchId, $typeId]);
    return (int)$count->fetchColumn();
}

$method = request_method();
$viewAccess = require_permission('sales-type.php', ACTION_VIEW);
$context = sales_type_tenant_context($viewAccess['user']);
$branchId = (int)$context['branch_id'];

if ($method === 'GET' && isset($_GET['options'])) {
    json_success('Sales Type options loaded.', [
        'next_code' => sales_type_next_code($branchId),
        'allowed_actions' => $viewAccess['actions'],
    ]);
}

if ($method === 'GET' && isset($_GET['id'])) {
    json_success('Sales Type loaded.', [
        'record' => sales_type_record($branchId, positive_id($_GET['id'])),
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

    $where = ['branch_id = :branch_id'];
    $params = [':branch_id' => $branchId];

    if ($search !== '') {
        $where[] = "(CONCAT('STY', LPAD(id, 4, '0')) LIKE :search_code OR seller_type_name LIKE :search_name)";
        $params[':search_code'] = '%' . $search . '%';
        $params[':search_name'] = '%' . $search . '%';
    }
    if ($status !== null) {
        $where[] = 'status = :status';
        $params[':status'] = $status;
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $stmt = db()->prepare('SELECT COUNT(*) FROM sales_types WHERE branch_id = :branch_id');
    $stmt->execute([':branch_id' => $branchId]);
    $total = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM sales_types' . $whereSql);
    $stmt->execute($params);
    $filtered = (int)$stmt->fetchColumn();

    $stmt = db()->prepare(
        'SELECT COUNT(*) AS total_count,
                COALESCE(SUM(status = 1), 0) AS active_count,
                COALESCE(SUM(status = 0), 0) AS inactive_count
         FROM sales_types' . $whereSql
    );
    $stmt->execute($params);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $columns = ['id', 'seller_type_name', 'markup_type', 'markup_value', 'profit_gst_percent', 'sort_order', 'status'];
    $orderColumn = (int)($_GET['order'][0]['column'] ?? 0);
    $orderDir = strtolower((string)($_GET['order'][0]['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $orderBy = $columns[$orderColumn] ?? 'sort_order';

    $sql = "SELECT id,
                   CONCAT('STY', LPAD(id, 4, '0')) AS sales_type_code,
                   seller_type_name, markup_type, markup_value, profit_gst_percent, sort_order, status
            FROM sales_types" . $whereSql . "
            ORDER BY {$orderBy} {$orderDir}, id ASC
            LIMIT :start, :length";

    $stmt = db()->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['id'] = (int)$row['id'];
        $row['sort_order'] = (int)$row['sort_order'];
        $row['markup_type'] = (int)$row['markup_type'];
        $row['markup_value'] = (float)$row['markup_value'];
    $row['profit_gst_percent'] = (float)$row['profit_gst_percent'];
        $row['status'] = (int)$row['status'];
    }
    unset($row);

    json_success('Sales Type records loaded.', [
        'datatable' => [
            'draw' => $draw,
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $rows,
        ],
        'summary' => [
            'total_count' => (int)($summary['total_count'] ?? 0),
            'active_count' => (int)($summary['active_count'] ?? 0),
            'inactive_count' => (int)($summary['inactive_count'] ?? 0),
        ],
        'allowed_actions' => $viewAccess['actions'],
    ]);
}

if ($method === 'POST' || $method === 'PUT') {
    $isUpdate = $method === 'PUT';
    $access = require_permission('sales-type.php', $isUpdate ? ACTION_UPDATE : ACTION_CREATE);
    $context = sales_type_tenant_context($access['user']);
    $branchId = (int)$context['branch_id'];
    $data = request_data();
    $id = $isUpdate ? positive_id($data['id'] ?? 0) : 0;
    $old = $isUpdate ? sales_type_record($branchId, $id) : null;

    $name = sales_type_clean_name($data['seller_type_name'] ?? '');
    [$markupType, $markupValue] = sales_type_markup_input($data);
    $profitPct = sales_type_profit_gst_input($data);
    $sortOrder = max(0, (int)($data['sort_order'] ?? 0));
    $status = normalize_status($data['status'] ?? 1);
    sales_type_assert_unique($branchId, $name, $id);

    $pdo = db();
    $pdo->beginTransaction();
    try {
    if ($isUpdate) {
        $pdo->prepare(
            'UPDATE sales_types
             SET seller_type_name = :name,
                 markup_type = :markup_type,
                 markup_value = :markup_value,
                 profit_gst_percent = :profit_gst_percent,
                 sort_order = :sort_order,
                 status = :status,
                 updated_at = NOW()
             WHERE id = :id AND branch_id = :branch_id'
        )->execute([
            ':name' => $name,
            ':markup_type' => $markupType,
            ':markup_value' => $markupValue,
            ':profit_gst_percent' => $profitPct,
            ':sort_order' => $sortOrder,
            ':status' => $status,
            ':id' => $id,
            ':branch_id' => $branchId,
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO sales_types
             (branch_id, seller_type_name, markup_type, markup_value, profit_gst_percent, sort_order, status, created_by, created_at, updated_at)
             VALUES
             (:branch_id, :name, :markup_type, :markup_value, :profit_gst_percent, :sort_order, :status, :created_by, NOW(), NOW())'
        )->execute([
            ':branch_id' => $branchId,
            ':name' => $name,
            ':markup_type' => $markupType,
            ':markup_value' => $markupValue,
            ':profit_gst_percent' => $profitPct,
            ':sort_order' => $sortOrder,
            ':status' => $status,
            ':created_by' => (int)$access['user']['id'],
        ]);
        $id = (int)db()->lastInsertId();
    }

    $productsUpdated = sales_type_reprice_products($pdo, $branchId, $id, $markupType, $markupValue, $profitPct, (int)$access['user']['id']);
    $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    $new = sales_type_record($branchId, $id);
    audit_log((int)$access['user']['id'], $isUpdate ? ACTION_UPDATE : ACTION_CREATE, [
        'company_id' => $context['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $id,
        'old_data' => $old,
        'new_data' => $new,
    ]);

    json_success(
        $isUpdate ? 'Sales Type and product prices updated successfully.' : 'Sales Type created and product prices updated successfully.',
        ['record' => $new, 'products_updated' => $productsUpdated],
        $isUpdate ? 200 : 201
    );
}

if ($method === 'PATCH') {
    $data = request_data();
    $status = normalize_status($data['status'] ?? 1);
    $access = require_permission('sales-type.php', $status === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE);
    $context = sales_type_tenant_context($access['user']);
    $branchId = (int)$context['branch_id'];
    $id = positive_id($data['id'] ?? 0);
    $old = sales_type_record($branchId, $id);

    db()->prepare(
        'UPDATE sales_types
         SET status = :status, updated_at = NOW()
         WHERE id = :id AND branch_id = :branch_id'
    )->execute([
        ':status' => $status,
        ':id' => $id,
        ':branch_id' => $branchId,
    ]);

    audit_log((int)$access['user']['id'], $status === 1 ? ACTION_ACTIVATE : ACTION_DEACTIVATE, [
        'company_id' => $context['company_id'],
        'branch_id' => $branchId,
        'menu_id' => (int)$access['menu']['id'],
        'record_id' => $id,
        'old_data' => $old,
    ]);

    json_success($status === 1 ? 'Sales Type activated.' : 'Sales Type deactivated.');
}

json_error('Unsupported request.', 405);
