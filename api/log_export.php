<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (empty($_SESSION['user_id']) && empty($_SESSION['admin_id']))) {
    json_response(['error' => 'Unauthorized'], 401);
}

// التحقق من صلاحية الإدارة لمنع التلويث
if (!in_array($_SESSION['role'] ?? '', ['admin', 'super_admin'])) {
    json_response(['error' => 'Forbidden'], 403);
}

$data = read_json_body();
if (empty($data)) {
    json_response(['error' => 'Invalid data'], 400);
}

// التحقق من توكن CSRF الأمني
$csrf_token = $data['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    json_response(['error' => 'Invalid CSRF token'], 403);
}

$action = $data['action'] ?? 'export'; // 'export' or 'share'
$format = $data['format'] ?? 'unknown';
$status = $data['status'] ?? 'success'; // 'success' or 'failed'
$details = $data['details'] ?? '';
$filename = $data['filename'] ?? '';
$recordCount = $data['record_count'] ?? 0;

$description = ($status === 'success' ? 'نجاح' : 'فشل') . ' عملية ' . ($action === 'share' ? 'مشاركة' : 'تصدير') . " بصيغة ($format)";

$export_meta = [
    'export_details' => [
        'filename' => $filename,
        'format' => $format,
        'status' => $status,
        'record_count' => $recordCount,
        'error_message' => $details
    ]
];

log_activity(
    $_SESSION['user_id'] ?? null, 
    'system_export', 
    'reports', 
    null, 
    $description, 
    null, 
    null, 
    null,
    $export_meta
);

json_response(['success' => true]);
