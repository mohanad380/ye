<?php
/**
 * ============================================================================
 * ملف الإعدادات الرئيسي - Yemen Medical Guide
 * ============================================================================
 */

// منع الوصول المباشر
defined('APP_RUNNING') or define('APP_RUNNING', true);

// ----- إعدادات قاعدة البيانات -----
define('DB_HOST', getenv('DB_HOST') ?: 'sql311.infinityfree.com'); 
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'if0_42263245_ymed'); 
define('DB_USER', getenv('DB_USER') ?: 'if0_42263245'); 
define('DB_PASS', getenv('DB_PASS') ?: 'tbBSIGztRiB'); 

define('DB_CHARSET', 'utf8mb4');

// ----- إعدادات التطبيق -----
define('APP_NAME', 'الدليل الطبي الشامل في اليمن');
define('APP_NAME_EN', 'Yemen Medical Guide');
define('APP_VERSION', '1.0.0');
define('APP_ENV', getenv('APP_ENV') ?: 'development'); // تم الإرجاع مؤقتاً لـ development لمعرفة سبب خطأ قاعدة البيانات
define('APP_DEBUG', APP_ENV === 'development');
define('APP_TIMEZONE', 'Asia/Aden');
define('APP_LOCALE', 'ar');
define('APP_CHARSET', 'UTF-8');

// ----- المسارات -----
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . '/app');
define('VIEWS_PATH', ROOT_PATH . '/views');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('UPLOADS_PATH', PUBLIC_PATH . '/assets/uploads');
define('LOGS_PATH', STORAGE_PATH . '/logs');

// ----- الروابط -----
// المسار الجذري الديناميكي للمشروع — يكتشف تلقائياً حسب بيئة التشغيل
// على InfinityFree أو أي سيرفر يكون المشروع في الجذر: SITE_ROOT = ''
// على XAMPP المحلي داخل مجلد فرعي: SITE_ROOT = '/11'
$_site_root = getenv('SITE_ROOT');
if ($_site_root === false) {
    // اكتشاف تلقائي: تم تبسيطه ليعمل مباشرة على InfinityFree وغيرها بدون مشاكل
    $_site_root = ''; 
}
define('SITE_ROOT', rtrim($_site_root, '/'));

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('BASE_URL', $protocol . '://' . $host . SITE_ROOT);
define('ASSETS_URL', BASE_URL . '/assets');
define('UPLOADS_URL', BASE_URL . '/assets/uploads');

// ----- إعدادات الأمان -----
// مفتاح سري آمن — تم تثبيته برمجياً لأن الاستضافة لا تدعم متغيرات البيئة بسهولة
define('SECRET_KEY', 'YMG-Secure-Key-9k2mP7vL3nQ8wR5tJ6uF1cB4hD0eA-2026-FINAL');
define('JWT_SECRET', SECRET_KEY); // مطلوب في auth.php
define('SESSION_NAME', 'YMG_SESS');
define('SESSION_LIFETIME', 7200); // ساعتان
define('CSRF_TOKEN_NAME', '_csrf');
define('PASSWORD_MIN_LENGTH', 8);
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 دقيقة

// ----- إعدادات رفع الملفات -----
define('UPLOAD_MAX_SIZE', 5 * 1024 * 1024); // 5MB
define('UPLOAD_ALLOWED_IMAGES', ['jpg','jpeg','png','gif','webp']);
define('UPLOAD_ALLOWED_DOCS', ['pdf','doc','docx']);

// ----- إعدادات الترقيم -----
define('ITEMS_PER_PAGE', 12);

// ----- العملة الافتراضية -----
define('DEFAULT_CURRENCY', 'YER');

// ----- إعدادات المنطقة الزمنية -----
date_default_timezone_set(APP_TIMEZONE);

// ----- إعدادات الأخطاء -----
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', LOGS_PATH . '/php-errors.log');
}

// ----- إعدادات الجلسة -----
// فقط نُعيّن ini_set إذا لم تكن الجلسة نشطة بعد (لتجنب التحذيرات)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.name', SESSION_NAME);
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Strict');
    if ($protocol === 'https') {
        ini_set('session.cookie_secure', '1');
    }
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    session_name(SESSION_NAME);
    session_start();
}

// ----- خريطة المحافظات السريعة -----
$GLOBALS['HOSPITAL_TYPES'] = [
    'hospital_gov'     => 'مستشفى حكومي',
    'hospital_private' => 'مستشفى خاص',
    'medical_center'   => 'مركز طبي',
    'clinic'           => 'عيادة',
    'lab'              => 'مختبر تحاليل',
    'radiology'        => 'مركز أشعة',
    'pharmacy'         => 'صيدلية',
    'physio'           => 'علاج طبيعي',
    'dental'           => 'مركز أسنان',
    'emergency'        => 'مركز طوارئ',
    'other'            => 'أخرى',
];

$GLOBALS['ROLES'] = [
    'super_admin' => 'مدير عام رئيسي',
    'admin'       => 'مدير',
    'moderator'   => 'مشرف',
    'hospital'    => 'منشأة طبية',
    'doctor'      => 'طبيب',
    'user'        => 'مستخدم',
];

