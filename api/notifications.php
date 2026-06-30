<?php
/**
 * ============================================================
 * API: إدارة الإشعارات الداخلية (قراءة / قراءة الكل)
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/services_loader.php';

// فرض تسجيل الدخول والأمان
$current_user = require_login();

// التحقق من CSRF لحماية العمليات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        json_response(['error' => 'رمز الحماية CSRF غير صالح.'], 403);
    }
}

$action = param('action');

if ($action === 'read') {
    $id = (int)param('id');
    if ($id <= 0) {
        json_response(['error' => 'معرف الإشعار غير صحيح.'], 400);
    }

    $success = NotificationService::markAsRead($id, (int)$current_user['id']);
    json_response(['status' => $success]);
}

if ($action === 'read_all') {
    $success = NotificationService::markAllAsRead((int)$current_user['id'], $current_user['role']);
    json_response(['status' => $success]);
}

json_response(['error' => 'الإجراء المطلوب غير مدعوم.'], 400);
