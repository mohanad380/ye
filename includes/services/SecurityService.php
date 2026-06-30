<?php
/**
 * ============================================================
 * SecurityService — نظام الأمان والحماية المتكامل
 * ============================================================
 */

defined('APP_RUNNING') or define('APP_RUNNING', true);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/ConfigService.php';

class SecurityService {

    /**
     * تتبع الأجهزة وحماية الجلسة من الاختطاف (Session Hijacking)
     */
    public static function trackDevice(int $user_id): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $session_id = session_id();
        $meta = get_client_metadata();

        try {
            // تحقق هل الجلسة مسجلة مسبقاً لجهاز آخر؟
            $existing = DB::row(
                "SELECT * FROM user_devices WHERE user_id = ? AND session_id = ?",
                [$user_id, $session_id]
            );

            if ($existing) {
                // إذا تغير الـ User Agent أو الـ IP بشكل مريب، ننهي الجلسة فوراً حماية للمستخدم
                if ($existing['user_agent'] !== $meta['raw_ua'] && !self::isIpSubnetMatch($existing['ip_address'], $meta['ip'])) {
                    // تسجيل تنبيه أمني خطير
                    log_activity(
                        $user_id,
                        'session_hijacking_attempt',
                        'security',
                        $user_id,
                        "محاولة اختطاف جلسة مريبة! الآي بي القديم: {$existing['ip_address']}، الجديد: {$meta['ip']}"
                    );
                    
                    // طرد الجلسة وتدميرها
                    self::terminateSession();
                    header('Location: ' . SITE_ROOT . '/login.php?error=sec_alert');
                    exit;
                }

                // تحديث آخر نشاط
                DB::exec(
                    "UPDATE user_devices SET last_active_at = CURRENT_TIMESTAMP, ip_address = ? WHERE id = ?",
                    [$meta['ip'], $existing['id']]
                );
            } else {
                // تسجيل جهاز جديد للمستخدم
                DB::exec(
                    "INSERT INTO user_devices (user_id, session_id, ip_address, user_agent, browser, os, device_type, location) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $user_id,
                        $session_id,
                        $meta['ip'],
                        substr($meta['raw_ua'], 0, 500),
                        $meta['browser'],
                        $meta['os'],
                        $meta['device'],
                        $meta['location']
                    ]
                );
                
                log_activity(
                    $user_id,
                    'new_device_login',
                    'security',
                    $user_id,
                    "تسجيل دخول من جهاز جديد: {$meta['os']} / {$meta['browser']} من {$meta['location']}"
                );
            }
        } catch (Throwable $e) {
            error_log("Device Tracking Error: " . $e->getMessage());
        }
    }

    /**
     * إنهاء الجلسة تماماً وتطهير الكوكيز
     */
    public static function terminateSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $user_id = $_SESSION['user_id'] ?? null;
        $session_id = session_id();
        
        if ($user_id) {
            try {
                DB::exec("DELETE FROM user_devices WHERE user_id = ? AND session_id = ?", [$user_id, $session_id]);
            } catch (Throwable $e) {}
        }
        
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
    }

    /**
     * فحص تطابق النطاق الفرعي للآي بي لتلافي طرد الجلسات بسبب تغير الـ IP الطفيف من شبكات الهاتف
     */
    private static function isIpSubnetMatch(string $ip1, string $ip2): bool {
        if ($ip1 === $ip2) return true;
        // قارن أول جزأين في IPv4
        $parts1 = explode('.', $ip1);
        $parts2 = explode('.', $ip2);
        if (count($parts1) === 4 && count($parts2) === 4) {
            return $parts1[0] === $parts2[0] && $parts1[1] === $parts2[1];
        }
        return false;
    }

    /**
     * محدد معدل الطلبات لحماية النوافذ والـ APIs (Rate Limiting)
     */
    public static function rateLimit(string $key, int $max_requests = 60, int $period_seconds = 60): void {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $identifier = hash('sha256', $key . '|' . $ip);
        
        try {
            // حذف السجلات القديمة المنتهية الصلاحية دورياً
            DB::exec(
                "DELETE FROM rate_limits WHERE identifier = ? AND created_at < DATE_SUB(NOW(), INTERVAL ? SECOND)",
                [$identifier, $period_seconds]
            );

            // عدد الطلبات خلال الفترة الزمنية المحددة
            $count = (int)DB::scalar(
                "SELECT COUNT(*) FROM rate_limits WHERE identifier = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)",
                [$identifier, $period_seconds]
            );

            if ($count >= $max_requests) {
                http_response_code(429);
                log_activity(
                    null,
                    'rate_limit_exceeded',
                    'security',
                    null,
                    "تجاوز معدل الطلبات المسموح للعملية: $key من IP: $ip"
                );
                if (is_api_request()) {
                    json_response(['تم تجاوز معدل الطلبات المسموح، يرجى الانتظار قليلاً.'], 429);
                } else {
                    die("<h1>429 - تم تجاوز معدل الطلبات المسموح بها! يرجى المحاولة لاحقاً.</h1>");
                }
            }

            // تسجيل الطلب الحالي
            DB::exec(
                "INSERT INTO rate_limits (ip_address, identifier, action) VALUES (?, ?, ?)",
                [$ip, $identifier, $key]
            );
        } catch (Throwable $e) {
            // Fallback: استخدام الجلسة كبديل عند فشل قاعدة البيانات
            error_log("RateLimit DB Error: " . $e->getMessage());
            if (session_status() === PHP_SESSION_NONE) session_start();
            $bucket_key = "rl:" . $identifier;
            $now = time();
            if (!isset($_SESSION[$bucket_key]) || $now > ($_SESSION[$bucket_key]['reset_time'] ?? 0)) {
                $_SESSION[$bucket_key] = ['count' => 1, 'reset_time' => $now + $period_seconds];
                return;
            }
            if (($_SESSION[$bucket_key]['count'] ?? 0) >= $max_requests) {
                http_response_code(429);
                if (is_api_request()) {
                    json_response(['error' => 'تم تجاوز معدل الطلبات المسموح.'], 429);
                } else {
                    die("<h1>429 - تم تجاوز معدل الطلبات!</h1>");
                }
            }
            $_SESSION[$bucket_key]['count']++;
        }
    }

    /**
     * حماية هجمات التخمين Brute Force
     * يمنع محاولة الدخول بعد 5 محاولات خاطئة لكل حساب أو IP
     */
    public static function checkLoginLockout(string $ip, string $email): ?string {
        $identifier = hash('sha256', 'login_failed_' . $email . '|' . $ip);
        try {
            $count = (int)DB::scalar(
                "SELECT COUNT(*) FROM rate_limits WHERE identifier = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)",
                [$identifier, LOGIN_LOCKOUT_TIME]
            );
            if ($count >= LOGIN_MAX_ATTEMPTS) {
                return "الرجاء المحاولة بعد " . ceil(LOGIN_LOCKOUT_TIME / 60) . " دقيقة.";
            }
        } catch (Throwable $e) {}
        return null;
    }

    /**
     * تسجيل محاولة دخول فاشلة
     */
    public static function recordFailedLogin(string $ip, string $email): void {
        $identifier = hash('sha256', 'login_failed_' . $email . '|' . $ip);
        try {
            DB::exec("INSERT INTO rate_limits (ip_address, identifier, action) VALUES (?, ?, ?)", [$ip, $identifier, 'login_failed']);
        } catch (Throwable $e) {}
    }

    /**
     * مسح محاولات الدخول الفاشلة بعد النجاح
     */
    public static function clearFailedLogins(string $ip, string $email): void {
        $identifier = hash('sha256', 'login_failed_' . $email . '|' . $ip);
        try {
            DB::exec("DELETE FROM rate_limits WHERE identifier = ?", [$identifier]);
        } catch (Throwable $e) {}
    }

    /**
     * إزالة الـ WAF النمطي والاكتفاء بفحص بسيط لأننا نعتمد على Prepared Statements
     */
    public static function sanitizeRequest(): void {
        // استثناء طلبات المحادثة مع المساعد الذكي من فحص SQL Injection لمنع حظر الاستفسارات الطبيعية
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $is_ai_request = (strpos($uri, 'ai_chat.php') !== false || strpos($uri, '/ai/') !== false);

        // فحص XSS و SQL Injection في الـ GET والـ POST والـ COOKIE
        $malicious_patterns = [
            '/<script\b[^>]*>(.*?)<\/script>/is',
            '/src\s*=\s*[\'"]?javascript:/i',
            '/onerror\s*=/i',
            '/onload\s*=/i'
        ];

        if (!$is_ai_request) {
            // الاعتماد على Prepared Statements للحماية من SQL Injection
            // بدلاً من حظر كلمات SQL الشائعة التي تتسبب في False Positives
        }

        $check_array = array_merge($_GET, $_POST, $_COOKIE);
        foreach ($check_array as $k => $v) {
            if (is_string($v)) {
                foreach ($malicious_patterns as $pattern) {
                    if (preg_match($pattern, $v)) {
                        // تدمير الطلب المهاجم فوراً وتسجيل الحدث
                        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                        log_activity(
                            null,
                            'firewall_blocked_attack',
                            'security',
                            null,
                            "جدار الحماية حظر طلب مريب يحتوي على ثغرة محتملة في الحقل ($k): $v من IP: $ip"
                        );
                        http_response_code(400);
                        die("<h1>400 - Request blocked by Application Firewall (WAF)</h1>");
                    }
                }
            }
        }
    }

    /**
     * تشفير البيانات الحساسة جداً في قاعدة البيانات (مثل أرقام الحسابات أو المرضى)
     */
    public static function encryptSensitive(string $data): string {
        return AICrypto::encrypt($data);
    }

    /**
     * فك تشفير البيانات الحساسة
     */
    public static function decryptSensitive(string $cipher): string {
        return AICrypto::decrypt($cipher) ?: '';
    }
}

// تشغيل جدار الحماية تلقائياً لحماية جميع الطلبات المضمّن فيها ملف الأمان
SecurityService::sanitizeRequest();
