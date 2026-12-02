<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

$method = request_method();
$access = require_permission('product-form.php', $method === 'POST' ? ACTION_CREATE : ACTION_VIEW);
$user = $access['user'];
$branchId = (int)($user['branch_id'] ?? 0);
if ($branchId < 1 || (int)($user['role_type'] ?? 0) === 2) json_error('A tenant branch is required.', 403);

if ($method === 'GET') {
    $stmt = db()->prepare('SELECT id, variant_name, status FROM variants WHERE branch_id = :b AND status = 1 ORDER BY variant_name');
    $stmt->execute([':b'=>$branchId]);
    json_success('Variants loaded.', ['variants'=>$stmt->fetchAll()]);
}

if ($method !== 'POST') json_error('Method not allowed.',405);
$data = request_data();
require_fields($data,['variant_name'=>'Variant Name is required.']);
$name = preg_replace('/\s+/',' ',trim((string)$data['variant_name']));
if ($name === '' || mb_strlen($name) > 120) json_error('Variant validation failed.',422,['variant_name'=>'Variant Name must be within 120 characters.']);
$stmt = db()->prepare('SELECT id FROM variants WHERE branch_id = :b AND LOWER(variant_name) = LOWER(:n) LIMIT 1');
$stmt->execute([':b'=>$branchId,':n'=>$name]);
if ($stmt->fetch()) json_error('Variant already exists.',422,['variant_name'=>'This Variant already exists.']);
$ins = db()->prepare('INSERT INTO variants (branch_id,variant_name,status,created_by,created_at,updated_at) VALUES (:b,:n,1,:u,NOW(),NOW())');
$ins->execute([':b'=>$branchId,':n'=>$name,':u'=>(int)$user['id']]);
$id = (int)db()->lastInsertId();
json_success('Variant created successfully.',['variant'=>['id'=>$id,'variant_name'=>$name,'status'=>1]]);
