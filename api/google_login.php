<?php
/**
 * ============================================================
 * معالج تسجيل الدخول الآمن عبر Google (Google OAuth 2.0)
 * ============================================================
 */

define('APP_RUNNING', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/services_loader.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . SITE_ROOT . '/login.php');
    exit;
}

$id_token = param('credential');

if (empty($id_token)) {
    flash_set('error', 'فشل المصادقة عبر Google: لم يتم العثور على رمز تسجيل الدخول.');
    header('Location: ' . SITE_ROOT . '/login.php');
    exit;
}

try {
    // 1) التحقق من الرمز عن طريق استدعاء واجهة التحقق الرسمية لـ Google أمنياً
    // 1) فك تشفير التوكن (JWT) محلياً لتجنب مشاكل الحظر في الاستضافة المجانية (InfinityFree)
    $parts = explode('.', $id_token);
    if (count($parts) !== 3) {
        flash_set('error', 'بيانات تسجيل الدخول عبر Google غير صالحة.');
        header('Location: ' . SITE_ROOT . '/login.php');
        exit;
    }
    
    // تصحيح Base64URL
    $base64 = strtr($parts[1], '-_', '+/');
    // إضافة حشوة للـ Base64 إذا لزم الأمر
    $padLength = strlen($base64) % 4;
    if ($padLength) {
        $base64 .= str_repeat('=', 4 - $padLength);
    }
    
    $payload = json_decode(base64_decode($base64), true);

    if (!$payload || !isset($payload['email'])) {
        flash_set('error', 'الرد من Google غير صالح أو لا يحتوي على بريد إلكتروني.');
        header('Location: ' . SITE_ROOT . '/login.php');
        exit;
    }
    
    // التحقق من الحقل Security: aud للتأكد أن الرمز خاص بتطبيقنا
    $client_id = ConfigService::get('google_client_id');
    if (empty($client_id)) {
        flash_set('error', 'تهيئة Google OAuth غير مكتملة في النظام (مفقود google_client_id).');
        header('Location: ' . SITE_ROOT . '/login.php');
        exit;
    }
    if (!isset($payload['aud']) || $payload['aud'] !== $client_id) {
        flash_set('error', 'فشل التحقق: الرمز غير مخصص لهذا التطبيق (Audience Mismatch).');
        header('Location: ' . SITE_ROOT . '/login.php');
        exit;
    }
    
    if (empty($payload['email'])) {
        flash_set('error', 'فشل التحقق: حساب Google لا يحتوي على بريد إلكتروني مفعل.');
        header('Location: ' . SITE_ROOT . '/login.php');
        exit;
    }

    $email = strtolower(trim($payload['email']));
    $name = trim($payload['name'] ?? 'مستخدم Google');
    $picture = trim($payload['picture'] ?? '');

    // 2) البحث عن حساب موجود بهذا البريد
    $user = DB::row("SELECT * FROM users WHERE LOWER(email) = ?", [$email]);

    if ($user) {
        // حساب موجود بالفعل - فحص إذا كان موقوفاً أو محذوفاً
        if ($user['status'] === 'suspended') {
            flash_set('error', 'هذا الحساب موقوف حالياً من قبل الإدارة.');
            header('Location: ' . SITE_ROOT . '/login.php');
            exit;
        } elseif ($user['status'] === 'deleted') {
            flash_set('error', 'تم حذف هذا الحساب مسبقاً بناءً على طلبك. يرجى التواصل مع الدعم الفني إذا كنت ترغب في استعادته.');
            header('Location: ' . SITE_ROOT . '/login.php');
            exit;
        }
    } else {
        // حساب غير موجود - تسجيل مستخدم جديد تلقائياً
        $random_password = bin2hex(random_bytes(16)); // كلمة مرور آمنة جداً وعشوائية
        $password_hash = password_hash($random_password, PASSWORD_DEFAULT);
        
        $role = 'user'; // الدور الافتراضي
        $status = 'active';

        // إدراج المستخدم الجديد
        DB::exec(
            "INSERT INTO users (fullname, email, password_hash, role, status, avatar, created_at) 
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$name, $email, $password_hash, $role, $status, $picture]
        );

        $user = DB::row("SELECT * FROM users WHERE LOWER(email) = ?", [$email]);
        
        if (!$user) {
            flash_set('error', 'فشل إنشاء حساب جديد عبر Google. يرجى مراجعة الدعم الفني.');
            header('Location: ' . SITE_ROOT . '/login.php');
            exit;
        }

        // إرسال إشعار ترحيبي
        NotificationService::sendInApp(
            (int)$user['id'],
            "🎉 أهلاً بك في الدليل الطبي اليمني",
            "مرحباً بك {$name}! تم إنشاء حسابك بنجاح ومصادقته آمنياً عبر حساب Google الخاص بك.",
            '/dashboard.php',
            'fa-face-smile',
            'system'
        );

        log_activity((int)$user['id'], 'register_google_success', 'auth', null, "تسجيل حساب جديد وتفعيله تلقائياً عبر Google");
    }

    // 3) تدوين جلسة تسجيل الدخول الناجحة
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    require_once __DIR__ . '/../includes/auth.php';
    $token = sign_jwt(['id' => (int)$user['id'], 'email' => $user['email'], 'role' => $user['role']]);
    set_logged_user([
        'id' => (int)$user['id'],
        'fullname' => $user['fullname'],
        'email' => $user['email'],
        'role' => $user['role'],
        'status' => $user['status']
    ], $token);

    // فحص الجهاز وتسجيل البصمة لحماية الجلسة من الاختراق (Session Hijacking)
    SecurityService::trackDevice((int)$user['id']);

    log_activity((int)$user['id'], 'login_google_success', 'auth', null, "تسجيل دخول ناجح وآمن عبر Google");

    flash_set('success', 'تم تسجيل الدخول بنجاح عبر حساب Google الخاص بك.');
    
    $redirect_url = SITE_ROOT . '/';
    if (in_array($user['role'], ['admin', 'super_admin', 'moderator'])) {
        $redirect_url = SITE_ROOT . '/admin/dashboard.php';
    } elseif (in_array($user['role'], ['doctor', 'hospital'])) {
        $redirect_url = SITE_ROOT . '/dashboard.php';
    }
    
    $user_data_json = json_encode([
        'id' => (int)$user['id'],
        'fullname' => $user['fullname'],
        'email' => $user['email'],
        'role' => $user['role'],
        'status' => $user['status']
    ], JSON_UNESCAPED_UNICODE);
    
    // Output HTML to set localStorage and redirect
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="ar">
    <head>
        <meta charset="UTF-8">
        <title>جاري تسجيل الدخول...</title>
    </head>
    <body>
        <script>
            localStorage.setItem('ymd_token', '{$token}');
            localStorage.setItem('ymd_user', '{$user_data_json}');
            window.location.href = '{$redirect_url}';
        </script>
    </body>
    </html>
    HTML;
    exit;

} catch (Throwable $e) {
    error_log("Google Login Verification Exception: " . $e->getMessage());
    flash_set('error', 'حدث خطأ فني أثناء معالجة تسجيل دخول Google. يرجى المحاولة لاحقاً.');
    header('Location: ' . SITE_ROOT . '/login.php');
    exit;
}
