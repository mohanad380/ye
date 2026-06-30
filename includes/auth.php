<?php
/**
 * ============================================================
 * نظام المصادقة (تسجيل، دخول، JWT، الجلسة)
 * ============================================================
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/* ========== كلمات المرور ========== */

function hash_password(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT);
}

function verify_password(string $password, string $hash): bool {
    if ($hash === '$2a$10$ABC123placeholder') return false; // قديم/افتراضي
    return password_verify($password, $hash);
}

/* ========== JWT ========== */

function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
function base64url_decode(string $data): string {
    $rem = strlen($data) % 4;
    if ($rem) $data .= str_repeat('=', 4 - $rem);
    return base64_decode(strtr($data, '-_', '+/'));
}

function sign_jwt(array $payload, string $secret = JWT_SECRET): string {
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $payload['iat'] = time();
    $payload['exp'] = time() + 60 * 60 * 24; // 24 ساعة بدلاً من شهر
    $h = base64url_encode(json_encode($header, JSON_UNESCAPED_UNICODE));
    $p = base64url_encode(json_encode($payload, JSON_UNESCAPED_UNICODE));
    $sig = hash_hmac('sha256', "$h.$p", $secret, true);
    return "$h.$p." . base64url_encode($sig);
}

function verify_jwt(?string $token, string $secret = JWT_SECRET): ?array {
    if (!$token) return null;
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$h, $p, $s] = $parts;
    $expected = base64url_encode(hash_hmac('sha256', "$h.$p", $secret, true));
    if (!hash_equals($expected, $s)) return null;
    $payload = json_decode(base64url_decode($p), true);
    if (!is_array($payload)) return null;
    if (isset($payload['exp']) && $payload['exp'] < time()) return null;
    return $payload;
}

/* ========== الجلسة ========== */

function set_logged_user(array $user, string $token): void {
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['fullname'];
    $_SESSION['token']     = $token;
    $_SESSION['user']      = $user; // SEC-03 fix
}

function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

function logout_user(): void {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]);
    }
    session_destroy();
}

function current_user(): ?array {
    if (empty($_SESSION['user_id'])) {
        // محاولة عبر التوكن في الـ Header (للـ API)
        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (stripos($hdr, 'Bearer ') === 0) {
            $token = trim(substr($hdr, 7));
            $payload = verify_jwt($token);
            if ($payload) {
                $u = DB::first("SELECT id, fullname, email, role, status, avatar FROM users WHERE id=? AND status != 'deleted' AND status != 'suspended'", [$payload['id']]);
                return $u ?: null;
            }
        }
        return null;
    }
    $u = DB::first("SELECT id, fullname, email, phone, role, status, avatar FROM users WHERE id=? AND status != 'deleted' AND status != 'suspended'", [$_SESSION['user_id']]);
    if (!$u) { logout_user(); return null; } // SEC-06 fix
    return $u;
}

function require_login(): array {
    $u = current_user();
    if (!$u) {
        if (is_api_request()) {
            json_response(['error' => 'يجب تسجيل الدخول'], 401);
        }
        header('Location: ' . SITE_ROOT . '/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
    return $u;
}

function require_admin(): array {
    $u = require_login();
    if (!in_array($u['role'], ['admin', 'super_admin', 'moderator'], true)) {
        if (is_api_request()) {
            json_response(['error' => 'صلاحية مطلوبة'], 403);
        }
        http_response_code(403);
        echo "<h1>صلاحية مطلوبة</h1>";
        exit;
    }
    return $u;
}

/* ========== الصلاحيات المتقدمة ========== */

const ROLE_PERMISSIONS = [
    'super_admin' => ['*'], // كل شيء
    'admin'       => ['manage_content', 'view_reports', 'manage_users'],
    'moderator'   => ['manage_content', 'view_reports'],
    'doctor'      => ['manage_own_profile', 'manage_own_appointments', 'post_articles'],
    'hospital'    => ['manage_own_profile', 'manage_hospital_doctors', 'manage_own_appointments'],
    'user'        => ['book_appointments', 'post_reviews'],
];

function get_user_permissions(array $user): array {
    $perms = ROLE_PERMISSIONS[$user['role']] ?? [];
    if (!empty($user['permissions'])) {
        $custom = is_string($user['permissions']) ? json_decode($user['permissions'], true) : $user['permissions'];
        if (is_array($custom)) {
            // المعالجة: إذا كانت القيمة تبدأ بـ - فهي سحب صلاحية، وإذا كانت اسم فهي إضافة
            foreach ($custom as $p => $enabled) {
                if ($enabled) {
                    if (!in_array($p, $perms)) $perms[] = $p;
                } else {
                    $perms = array_filter($perms, fn($val) => $val !== $p);
                }
            }
        }
    }
    return $perms;
}

function has_permission(array $user, string $permission): bool {
    if ($user['status'] !== 'active') return false;
    $perms = get_user_permissions($user);
    if (in_array('*', $perms)) return true;
    return in_array($permission, $perms);
}

function require_permission(string $permission): array {
    $u = require_login();
    if (!has_permission($u, $permission)) {
        if (is_api_request()) json_response(['error' => 'لا تملك هذه الصلاحية'], 403);
        http_response_code(403);
        die("<h1>عذراً، لا تملك الصلاحية اللازمة للوصول لهذه الصفحة.</h1>");
    }
    return $u;
}

function is_api_request(): bool {
    return (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') === 0)
        || (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json');
}
