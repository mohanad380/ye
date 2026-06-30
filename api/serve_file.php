<?php
/**
 * ============================================================
 * serve_file.php — بوابة عرض الملفات الطبية المرفوعة بأمان
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

// فرض تسجيل الدخول للأمان
$me = require_login();

// استقبال مسار الملف المطلوب
$file_param = $_GET['file'] ?? '';

// تنظيف المسار لمنع ثغرات تخطي المجلدات (Directory Traversal)
$file_param = str_replace('\\', '/', $file_param);
$file_param = ltrim($file_param, '/');

if (strpos($file_param, '..') !== false) {
    http_response_code(400);
    die('<h1>400 - مسار ملف غير صالح.</h1>');
}

// تحديد هل الملف المطلوب هو وصفة طبية أو مرفق استشارة
$is_prescription = (strpos($file_param, 'uploads/prescriptions/') === 0);
$is_consultation = (strpos($file_param, 'uploads/consultations/') === 0);

if (!$is_prescription && !$is_consultation) {
    http_response_code(403);
    die('<h1>403 - غير مصرح بالوصول إلى هذا المجلد.</h1>');
}

$absolute_path = realpath(ROOT_PATH . '/' . $file_param);
$allowed_dir = realpath(ROOT_PATH . '/uploads');

// تحقق صارم ضد Path Traversal
if ($absolute_path === false || strpos($absolute_path, $allowed_dir) !== 0 || !file_exists($absolute_path) || is_dir($absolute_path)) {
    http_response_code(404);
    die('<h1>404 - الملف غير موجود أو غير صالح.</h1>');
}

$authorized = false;

// المشرف العام والمدير يمتلكون صلاحية كاملة تلقائياً
if (in_array($me['role'], ['admin', 'super_admin'])) {
    $authorized = true;
}

// التحقق من صلاحيات الوصفة الطبية
if (!$authorized && $is_prescription) {
    $db_path_1 = '/' . $file_param;
    $db_path_2 = $file_param;

    // جلب الطلب المرتبط بالوصفة للتحقق من هوية المريض أو الصيدلي المستلم
    $order = DB::row(
        "SELECT o.*, h.owner_id 
         FROM pharmacy_orders o 
         LEFT JOIN hospitals h ON h.id = o.pharmacy_id 
         WHERE (o.prescription_path = ? OR o.prescription_path = ? OR o.prescription_path LIKE ?)",
        [$db_path_1, $db_path_2, '%' . basename($file_param)]
    );

    if ($order) {
        // إذا كان المستخدم هو صاحب الطلب (المريض)
        if ((int)$order['user_id'] === (int)$me['id']) {
            $authorized = true;
        }
        // إذا كان المستخدم هو مالك الصيدلية المستلمة للطلب
        elseif ($order['owner_id'] && (int)$order['owner_id'] === (int)$me['id']) {
            $authorized = true;
        }
    }
}

// التحقق من صلاحيات مرفقات الاستشارات الطبية
if (!$authorized && $is_consultation) {
    $db_path_1 = '/' . $file_param;
    $db_path_2 = $file_param;

    // جلب رسالة الاستشارة الطبية للتحقق من الأطراف (المريض، الطبيب، المستشفى)
    $message = DB::row(
        "SELECT m.*, c.user_id as patient_id, c.doctor_id, c.hospital_id, d.user_id as doc_user_id, h.owner_id 
         FROM medical_consultation_messages m 
         JOIN medical_consultations c ON c.id = m.consultation_id
         LEFT JOIN doctors d ON d.id = c.doctor_id
         LEFT JOIN hospitals h ON h.id = c.hospital_id
         WHERE (m.attachment_path = ? OR m.attachment_path = ? OR m.attachment_path LIKE ?)",
        [$db_path_1, $db_path_2, '%' . basename($file_param)]
    );

    if ($message) {
        // إذا كان المستخدم هو المريض صاحب الاستشارة
        if ((int)$message['patient_id'] === (int)$me['id']) {
            $authorized = true;
        }
        // إذا كان المستخدم هو الطبيب المعالج
        elseif ($message['doc_user_id'] && (int)$message['doc_user_id'] === (int)$me['id']) {
            $authorized = true;
        }
        // إذا كان المستخدم هو مالك المنشأة/المستشفى المحول له الاستشارة
        elseif ($message['owner_id'] && (int)$message['owner_id'] === (int)$me['id']) {
            $authorized = true;
        }
    }
}

if (!$authorized) {
    http_response_code(403);
    die('<h1>403 - غير مصرح لك بعرض هذا الملف الطبي الحساس.</h1>');
}

// تحديد نوع محتوى الملف ديناميكياً
try {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime_type = $finfo->file($absolute_path);
} catch (Throwable $e) {
    $mime_type = mime_content_type($absolute_path) ?: 'application/octet-stream';
}

// إرسال هيدرات الملف بأمان للمتصفح
header('Content-Type: ' . $mime_type);
header('Content-Length: ' . filesize($absolute_path));
header('Content-Disposition: inline; filename="' . basename($absolute_path) . '"');
header('Cache-Control: private, no-transform, max-age=86400');

readfile($absolute_path);
exit;
