<?php
/**
 * ============================================================
 * دوال مساعدة عامة
 * ============================================================
 */

function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function json_response($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    // CORS: السماح فقط للنطاق الحالي أو التطبيق المحلي
    $allowed_origins = [
        'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
        'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'),
        'capacitor://localhost',  // تطبيق Capacitor/Android
        'http://localhost',       // تطوير محلي
    ];
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (in_array($origin, $allowed_origins, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
    }
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return $_POST ?: [];
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}

function param($key, $default = null) {
    return $_GET[$key] ?? $_POST[$key] ?? $default;
}

function paginate(int $page, int $limit): array {
    $page  = max(1, $page);
    $limit = max(1, min(100, $limit));
    return [$page, $limit, ($page - 1) * $limit];
}

function format_date(?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    if (!$t) return $dt;
    return date('Y-m-d H:i', $t);
}

function format_date_ar(?string $dt): string {
    if (!$dt) return '';
    $t = strtotime($dt);
    if (!$t) return $dt;
    $months = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    return date('j', $t) . ' ' . $months[(int)date('n', $t)] . ' ' . date('Y', $t);
}

function type_label(string $type): string {
    $map = [
        'hospital_gov'     => 'مستشفى حكومي',
        'hospital_private' => 'مستشفى خاص',
        'medical_center'   => 'مركز طبي',
        'clinic'           => 'عيادة',
        'lab'              => 'مختبر',
        'radiology'        => 'مركز أشعة',
        'pharmacy'         => 'صيدلية',
        'physio'           => 'علاج طبيعي',
        'dental'           => 'مركز أسنان',
        'emergency'        => 'طوارئ',
    ];
    return $map[$type] ?? $type;
}

function role_label(string $role): string {
    $map = [
        'user'        => 'مستخدم',
        'doctor'      => 'طبيب',
        'hospital'    => 'منشأة طبية',
        'moderator'   => 'مشرف',
        'admin'       => 'مدير',
        'super_admin' => 'مدير عام',
    ];
    return $map[$role] ?? $role;
}

function status_label(string $status): string {
    $map = [
        'active'    => 'نشط',
        'pending'   => 'قيد المراجعة',
        'suspended' => 'موقوف',
        'deleted'   => 'محذوف',
    ];
    return $map[$status] ?? $status;
}

function url($path = '/'): string {
    return BASE_URL . $path;
}

function active_link($pattern): string {
    if (isset($GLOBALS['active_nav_override'])) {
        $override = $GLOBALS['active_nav_override'];
        if (is_array($pattern)) {
            if (in_array($override, $pattern, true)) return 'active-nav';
        } elseif ($override === $pattern) {
            return 'active-nav';
        }
        // If an override is set and doesn't match this pattern, don't fallback to URI matching for this pattern
        // unless we want it to. Usually, if an override is set, it means we ONLY want to highlight the overridden one.
        // But we will just return '' if it's not a match.
        return '';
    }

    $uri = strtok($_SERVER['REQUEST_URI'], '?');
    if (is_array($pattern)) {
        foreach ($pattern as $p) {
            if (strpos($uri, $p) !== false) return 'active-nav';
        }
        return '';
    }
    return strpos($uri, $pattern) !== false ? 'active-nav' : '';
}

function flash_set(string $type, string $msg): void {
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
}

function flash_get(): array {
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

/**
 * Renders all flash messages as styled u-alert divs.
 * Call this once in the page body (usually at the top of <main>).
 */
function flash_render(): void {
    foreach (flash_get() as $f) {
        $type = $f['type'];
        $icon_map = [
            'success' => 'check-circle',
            'danger'  => 'exclamation-triangle',
            'error'   => 'exclamation-triangle',
            'warn'    => 'exclamation-circle',
            'warning' => 'exclamation-circle',
            'info'    => 'info-circle',
        ];
        $css_map = [
            'success' => 'u-alert-success',
            'danger'  => 'u-alert-danger',
            'error'   => 'u-alert-danger',
            'warn'    => 'u-alert-warn',
            'warning' => 'u-alert-warn',
            'info'    => 'u-alert-info',
        ];
        $icon = $icon_map[$type] ?? 'info-circle';
        $cls  = $css_map[$type]  ?? 'u-alert-info';
        echo '<div class="u-alert ' . $cls . '"><i class="fas fa-' . $icon . '"></i> ' . e($f['msg']) . '</div>';
    }
}

function get_client_metadata(): array {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    $browser = 'Unknown Browser';
    $os = 'Unknown OS';
    $device = 'Desktop';

    if (preg_match('/mobile/i', $ua)) $device = 'Mobile';
    elseif (preg_match('/tablet/i', $ua)) $device = 'Tablet';

    if (preg_match('/windows nt 10/i', $ua)) $os = 'Windows 10/11';
    elseif (preg_match('/windows nt 6\.3/i', $ua)) $os = 'Windows 8.1';
    elseif (preg_match('/windows nt 6\.2/i', $ua)) $os = 'Windows 8';
    elseif (preg_match('/windows nt 6\.1/i', $ua)) $os = 'Windows 7';
    elseif (preg_match('/mac os x/i', $ua)) $os = 'Mac OS X';
    elseif (preg_match('/linux/i', $ua)) $os = 'Linux';
    elseif (preg_match('/android/i', $ua)) $os = 'Android';
    elseif (preg_match('/iphone/i', $ua)) $os = 'iOS (iPhone)';
    elseif (preg_match('/ipad/i', $ua)) $os = 'iOS (iPad)';

    if (preg_match('/edg/i', $ua)) $browser = 'Edge';
    elseif (preg_match('/chrome/i', $ua) && !preg_match('/edg/i', $ua)) $browser = 'Chrome';
    elseif (preg_match('/safari/i', $ua) && !preg_match('/chrome/i', $ua)) $browser = 'Safari';
    elseif (preg_match('/firefox/i', $ua)) $browser = 'Firefox';
    elseif (preg_match('/opera|opr/i', $ua)) $browser = 'Opera';

    $loc = get_location_name($_SERVER['REMOTE_ADDR'] ?? '');

    return [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'raw_ua' => $ua,
        'browser' => $browser,
        'os' => $os,
        'device' => $device,
        'device_name' => get_device_name($ua),
        'location' => $loc,
        'referer' => $_SERVER['HTTP_REFERER'] ?? 'direct',
        'uri' => $_SERVER['REQUEST_URI'] ?? 'unknown',
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown',
        'time' => date('Y-m-d H:i:s')
    ];
}

function get_device_name($ua) {
    if (preg_match('/iphone/i', $ua)) return 'iPhone';
    if (preg_match('/ipad/i', $ua)) return 'iPad';
    if (preg_match('/android/i', $ua)) {
        if (preg_match('/SM-G/i', $ua)) return 'Samsung Galaxy';
        return 'Android Device';
    }
    if (preg_match('/macintosh/i', $ua)) return 'MacBook/iMac';
    if (preg_match('/windows/i', $ua)) return 'Windows PC';
    return 'Generic Device';
}

function get_location_name($ip) {
    if ($ip === '127.0.0.1' || $ip === '::1') return 'Localhost (صنعاء، اليمن)';
    if (strpos($ip, '192.168.') === 0 || strpos($ip, '10.') === 0) return 'Local Network (داخل الشبكة)';
    // Mocking a few ranges for visual appeal
    return 'اليمن، صنعاء (شبكة محتملة)';
}

function log_activity(
    ?int $user_id, 
    string $action, 
    ?string $entity_type = null, 
    ?int $entity_id = null, 
    ?string $description = null,
    ?array $old_data = null,
    ?array $new_data = null,
    ?int $affected_user_id = null,
    ?array $extra_metadata = null
): void {
    try {
        $metadata = get_client_metadata();
        if (is_array($extra_metadata)) {
            $metadata = array_merge($metadata, $extra_metadata);
        }
        DB::exec(
            "INSERT INTO activity_logs (user_id, action, entity_type, entity_id, affected_user_id, description, old_data, new_data, ip_address, user_agent, metadata) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $user_id,
                $action,
                $entity_type,
                $entity_id,
                $affected_user_id,
                $description,
                $old_data ? json_encode($old_data, JSON_UNESCAPED_UNICODE) : null,
                $new_data ? json_encode($new_data, JSON_UNESCAPED_UNICODE) : null,
                $metadata['ip'],
                substr($metadata['browser'], 0, 500),
                json_encode($metadata, JSON_UNESCAPED_UNICODE)
            ]
        );
    } catch (Throwable $e) { 
        // يمكن تسجيل الخطأ في ملف logs محلي إذا لزم الأمر
        error_log("Logging Error: " . $e->getMessage());
    }
}

function csrf_token(): string {
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['_csrf'];
}

function csrf_check(): bool {
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $t);
}

/**
 * رفع ملف وحفظه في مسار محدد
 * @param array $file مصفوفة $_FILES['key']
 * @param string $folder المجلد المستهدف (doctors, hospitals, etc)
 * @return string|null المسار النهائي للملف أو null عند الفشل
 */
function upload_file(array $file, string $folder = 'uploads'): ?string {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) return null;
    
    $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($ext, $allowed_exts)) return null;

    try {
        $f = new finfo(FILEINFO_MIME_TYPE);
        $mime = $f->file($file['tmp_name']);
    } catch (Throwable $e) {
        $mime = mime_content_type($file['tmp_name']) ?: null;
    }
    
    $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowed_mimes)) return null;

    $upload_dir = __DIR__ . '/../uploads/' . $folder . '/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $upload_dir . $filename;

    if (move_uploaded_file($file['tmp_name'], $target)) {
        return '/uploads/' . $folder . '/' . $filename;
    }
    
    return null;
}

/**
 * دالة للحصول على الرابط الكامل للملف المرفوع مع مراعاة المجلد الفرعي للمشروع
 * @param string|null $path مسار الملف المخزن في قاعدة البيانات (مثال: /uploads/users/...)
 * @return string الرابط الكامل القابل للاستخدام في المتصفح
 */
function upload_url(?string $path): string {
    if (empty($path)) return '';
    // إذا كان رابطاً كاملاً بالفعل
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
        return $path;
    }
    // إزالة السلاش من البداية لتجنب التكرار
    $path = ltrim($path, '/');
    
    return BASE_URL . '/' . $path;
}

/**
 * دالة عرض شارة التوثيق الملونة
 * @param int $is_verified حالة التوثيق
 * @param string $level درجة التوثيق (silver, gold, platinum)
 * @param bool $show_label خيار إظهار اسم الدرجة بجانب الأيقونة
 * @return string كود HTML للشارة
 */
function render_verification_badge(int $is_verified, string $level = 'none', bool $show_label = false): string {
    if (!$is_verified || $level === 'none' || !$level) return '';
    
    $v_lvl = strtolower($level ?: 'silver');
    $v_colors = ['platinum' => '#0099ff', 'gold' => '#ffcc00', 'silver' => '#00ff88'];
    $c_hex = $v_colors[$v_lvl] ?? '#00ff88';

    // علامة صح سميكة جداً داخل دائرة صلبة
    return '
    <span class="v-badge-premium" style="display:inline-flex; align-items:center; vertical-align:middle; position:relative; color:' . $c_hex . ' !important; font-size: 20px !important;">
      <i class="fas fa-check-circle" style="font-weight: 900 !important;"></i>
    </span>';
}

/**
 * حساب الوقت المنقضي بطريقة مقروءة باللغة العربية
 */
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);

    $weeks = (int)floor($diff->d / 7);
    $days = $diff->d - ($weeks * 7);

    $diffParts = [
        'y' => $diff->y,
        'm' => $diff->m,
        'w' => $weeks,
        'd' => $days,
        'h' => $diff->h,
        'i' => $diff->i,
        's' => $diff->s,
    ];

    $string = array(
        'y' => 'سنة',
        'm' => 'شهر',
        'w' => 'أسبوع',
        'd' => 'يوم',
        'h' => 'ساعة',
        'i' => 'دقيقة',
        's' => 'ثانية',
    );
    
    // قواعد الجمع والتثنية اللطيفة في اللغة العربية
    $arabic_rules = [
        'y' => ['سنة', 'سنتين', 'سنوات'],
        'm' => ['شهر', 'شهرين', 'أشهر'],
        'w' => ['أسبوع', 'أسبوعين', 'أسابيع'],
        'd' => ['يوم', 'يومين', 'أيام'],
        'h' => ['ساعة', 'ساعتين', 'ساعات'],
        'i' => ['دقيقة', 'دقيقتين', 'دقائق'],
        's' => ['ثانية', 'ثانيتين', 'ثواني']
    ];

    foreach ($string as $k => &$v) {
        $count = $diffParts[$k] ?? 0;
        if ($count) {
            $rules = $arabic_rules[$k];
            if ($count == 1) {
                $v = $rules[0];
            } elseif ($count == 2) {
                $v = $rules[1];
            } elseif ($count >= 3 && $count <= 10) {
                $v = $count . ' ' . $rules[2];
            } else {
                $v = $count . ' ' . $rules[0];
            }
        } else {
            unset($string[$k]);
        }
    }

    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? 'منذ ' . implode(' و ', $string) : 'الآن';
}

/**
 * دالة للتحكم في عدد الطلبات لمنع هجمات Brute Force و Spam
 */
function check_rate_limit(string $action, string $ip, int $limit, int $time_window_seconds = 60): bool {
    // إنشاء جدول rate_limits إذا لم يكن موجوداً
    static $table_created = false;
    if (!$table_created) {
        try {
            DB::exec("CREATE TABLE IF NOT EXISTS rate_limits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                action VARCHAR(50) NOT NULL,
                ip_address VARCHAR(45) NOT NULL,
                hits INT DEFAULT 1,
                last_hit TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY unique_action_ip (action, ip_address)
            )");
            // تنظيف السجلات القديمة
            DB::exec("DELETE FROM rate_limits WHERE last_hit < NOW() - INTERVAL 1 HOUR");
            $table_created = true;
        } catch (Throwable $e) {}
    }

    try {
        $row = DB::first("SELECT hits, last_hit FROM rate_limits WHERE action=? AND ip_address=?", [$action, $ip]);
        if ($row) {
            $last_hit = strtotime($row['last_hit']);
            if (time() - $last_hit > $time_window_seconds) {
                DB::exec("UPDATE rate_limits SET hits=1 WHERE action=? AND ip_address=?", [$action, $ip]);
                return true;
            }
            if ($row['hits'] >= $limit) {
                return false; // Rate limit exceeded
            }
            DB::exec("UPDATE rate_limits SET hits=hits+1 WHERE action=? AND ip_address=?", [$action, $ip]);
            return true;
        } else {
            DB::exec("INSERT INTO rate_limits (action, ip_address, hits) VALUES (?, ?, 1)", [$action, $ip]);
            return true;
        }
    } catch (Throwable $e) {
        return true; // fail-open on DB error
    }
}

/**
 * دالة بسيطة للتخزين المؤقت (File-based Cache)
 */
function cache_set(string $key, $data, int $ttl_seconds = 3600): void {
    $cache_dir = __DIR__ . '/../storage/cache/';
    if (!is_dir($cache_dir)) @mkdir($cache_dir, 0755, true);
    $file = $cache_dir . md5($key) . '.json';
    $payload = [
        'expires' => time() + $ttl_seconds,
        'data' => $data
    ];
    @file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE));
}

function cache_get(string $key) {
    $file = __DIR__ . '/../storage/cache/' . md5($key) . '.json';
    if (!file_exists($file)) return null;
    $content = @file_get_contents($file);
    if (!$content) return null;
    $payload = @json_decode($content, true);
    if (!$payload || !isset($payload['expires'])) return null;
    if (time() > $payload['expires']) {
        @unlink($file);
        return null;
    }
    return $payload['data'];
}
