<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/include/bootstrap.php';

$method = request_method();
$access = require_permission('product-form.php', $method === 'POST' ? ACTION_CREATE : ACTION_VIEW);
$user = $access['user'];
$branchId = (int)($user['branch_id'] ?? 0);
if ($branchId < 1 || (int)($user['role_type'] ?? 0) === 2) json_error('A tenant branch is required.', 403);

if ($method === 'GET') {
    $stmt = db()->prepare('SELECT id, brand_name, status FROM brands WHERE branch_id = :b AND status = 1 ORDER BY brand_name');
    $stmt->execute([':b'=>$branchId]);
    json_success('Brands loaded.', ['brands'=>$stmt->fetchAll()]);
}

if ($method !== 'POST') json_error('Method not allowed.',405);
$data = request_data();
require_fields($data,['brand_name'=>'Brand Name is required.']);
$name = preg_replace('/\s+/',' ',trim((string)$data['brand_name']));
if ($name === '' || mb_strlen($name) > 120) json_error('Brand validation failed.',422,['brand_name'=>'Brand Name must be within 120 characters.']);
$stmt = db()->prepare('SELECT id FROM brands WHERE branch_id = :b AND LOWER(brand_name) = LOWER(:n) LIMIT 1');
$stmt->execute([':b'=>$branchId,':n'=>$name]);
if ($stmt->fetch()) json_error('Brand already exists.',422,['brand_name'=>'This Brand already exists.']);
$ins = db()->prepare('INSERT INTO brands (branch_id,brand_name,status,created_by,created_at,updated_at) VALUES (:b,:n,1,:u,NOW(),NOW())');
$ins->execute([':b'=>$branchId,':n'=>$name,':u'=>(int)$user['id']]);
$id = (int)db()->lastInsertId();
json_success('Brand created successfully.',['brand'=>['id'=>$id,'brand_name'=>$name,'status'=>1]]);
