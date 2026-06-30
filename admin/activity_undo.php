<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$admin = require_admin();

$body = read_json_body();
$id = $body['id'] ?? null;
$csrf_token = $body['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
}

if (!$id) {
    json_response(['success' => false, 'message' => 'ID missing'], 400);
}

$log = DB::row("SELECT * FROM activity_logs WHERE id = ?", [$id]);

if (!$log || !$log['old_data']) {
    json_response(['success' => false, 'message' => 'لا يمكن التراجع عن هذا النشاط لعدم وجود سجل بيانات سابق'], 404);
}

$entity_type = $log['entity_type'];
$entity_id = $log['entity_id'];
$old_data = json_decode($log['old_data'], true);

if (!$entity_type || !$entity_id || !$old_data) {
    json_response(['success' => false, 'message' => 'بيانات النشاط غير مكتملة'], 400);
}

// قائمة الجداول المدعومة للتراجع
$allowed_tables = ['users', 'hospitals', 'doctors', 'articles', 'appointments', 'reviews', 'specialties', 'governorates', 'cities'];

if (!in_array($entity_type, $allowed_tables)) {
    json_response(['success' => false, 'message' => 'نوع الكيان غير مدعوم للتراجع حالياً'], 400);
}

try {
    // الحصول على البيانات الحالية قبل التراجع (للتوثيق)
    $current_data = DB::row("SELECT * FROM `$entity_type` WHERE id = ?", [$entity_id]);

    // بناء استعلام التحديث ديناميكياً
    $sets = [];
    $params = [];
    foreach ($old_data as $key => $value) {
        // تخطي الحقول التلقائية أو الحساسة التي لا ينبغي تغييرها
        if (in_array($key, ['id', 'created_at', 'updated_at'])) continue;
        
        $sets[] = "`$key` = ?";
        $params[] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
    }

    if (empty($sets)) {
        json_response(['success' => false, 'message' => 'لا توجد حقول قابلة للتحديث'], 400);
    }

    $params[] = $entity_id;
    $sql = "UPDATE `$entity_type` SET " . implode(', ', $sets) . " WHERE id = ?";
    
    DB::exec($sql, $params);

    // تسجيل عملية التراجع نفسها في السجل
    log_activity(
        $admin['id'], 
        'undo_action', 
        $entity_type, 
        $entity_id, 
        "قام بالتراجع عن العملية رقم #{$id} واستعادة البيانات السابقة للكيان",
        $current_data,
        $old_data
    );

    json_response(['success' => true]);

} catch (Throwable $e) {
    error_log("Undo Error: " . $e->getMessage());
    json_response(['success' => false, 'message' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()], 500);
}
