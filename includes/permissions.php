<?php
/**
 * ============================================================
 * RBAC Permissions Helper — قلب نظام الصلاحيات الدقيق
 * ============================================================
 *
 * النموذج الهرمي:
 *    User  ──► Role  ──► Page ──► Section ──► Action
 *
 * منطق التحقق:
 *  1) إذا كان المستخدم super_admin → السماح بكل شيء (bypass).
 *  2) ابحث في rbac_user_actions عن قاعدة فردية تخصّ المستخدم:
 *       - is_allowed=1 → مسموح
 *       - is_allowed=0 → ممنوع (overrides الدور)
 *  3) إذا لم توجد قاعدة فردية، ابحث في rbac_role_actions حسب role.
 *  4) القاعدة الافتراضية: ممنوع (Deny by default).
 *
 * الكاش:
 *  يُحمَّل صف الصلاحيات الكامل للمستخدم في الذاكرة عند أول استدعاء
 *  ويُعاد استخدامه ضمن الـ request الواحد لتجنّب الاستعلامات المتكررة.
 *
 * @package YemenMedical\RBAC
 * @author  بن حمود الأمنية / تطوير مخصّص
 * @since   2026-05-05
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

// ====================================================================
// مفاتيح ثابتة
// ====================================================================
const RBAC_SUPER_ROLE = 'super_admin';
const RBAC_DEFAULT_ACTION = 'view';

// ====================================================================
// كاش داخلي (per-request)
// ====================================================================
$GLOBALS['__RBAC_CACHE'] = [
    'user_perms'   => [],   // [user_id => [action_key => bool]]
    'role_perms'   => [],   // [role_name => [action_key => bool]]
    'pages'        => null, // كل الصفحات
    'actions_idx'  => null, // فهرس action_id => meta
];

// ====================================================================
// دوال أساسية
// ====================================================================

/**
 * تركيب مفتاح فريد للعملية: page.section.action
 * إن لم يكن هناك section نضع 'main'.
 */
function rbac_key(string $page, string $section, string $action): string {
    $section = $section !== '' ? $section : 'main';
    return strtolower("{$page}::{$section}::{$action}");
}

/**
 * تحميل كل صلاحيات الدور الواحد دفعة واحدة (مع الكاش).
 *
 * @return array<string,bool> map من مفتاح العملية إلى bool
 */
function rbac_load_role_permissions(string $role): array {
    if (isset($GLOBALS['__RBAC_CACHE']['role_perms'][$role])) {
        return $GLOBALS['__RBAC_CACHE']['role_perms'][$role];
    }

    $rows = DB::all("
        SELECT p.key_name AS page_key,
               COALESCE(s.key_name, 'main') AS section_key,
               a.key_name AS action_key,
               ra.is_allowed
        FROM rbac_role_actions ra
        JOIN rbac_actions a ON a.id = ra.action_id
        JOIN rbac_pages   p ON p.id = a.page_id
        LEFT JOIN rbac_page_sections s ON s.id = a.section_id
        WHERE ra.role_name = ?
    ", [$role]);

    $map = [];
    foreach ($rows as $r) {
        $key = rbac_key($r['page_key'], $r['section_key'], $r['action_key']);
        $map[$key] = (bool)$r['is_allowed'];
    }

    $GLOBALS['__RBAC_CACHE']['role_perms'][$role] = $map;
    return $map;
}

/**
 * تحميل overrides الفردية لمستخدم (مع الكاش).
 *
 * @return array<string,bool>
 */
function rbac_load_user_overrides(int $user_id): array {
    if (isset($GLOBALS['__RBAC_CACHE']['user_perms'][$user_id])) {
        return $GLOBALS['__RBAC_CACHE']['user_perms'][$user_id];
    }

    $rows = DB::all("
        SELECT p.key_name AS page_key,
               COALESCE(s.key_name, 'main') AS section_key,
               a.key_name AS action_key,
               ua.is_allowed
        FROM rbac_user_actions ua
        JOIN rbac_actions a ON a.id = ua.action_id
        JOIN rbac_pages   p ON p.id = a.page_id
        LEFT JOIN rbac_page_sections s ON s.id = a.section_id
        WHERE ua.user_id = ?
    ", [$user_id]);

    $map = [];
    foreach ($rows as $r) {
        $key = rbac_key($r['page_key'], $r['section_key'], $r['action_key']);
        $map[$key] = (bool)$r['is_allowed'];
    }

    $GLOBALS['__RBAC_CACHE']['user_perms'][$user_id] = $map;
    return $map;
}

/**
 * الدالة الرئيسية للتحقق من الصلاحية.
 *
 * @param array|null  $user    صفّ المستخدم؛ إن كان null يستخدم current_user()
 * @param string      $page    مفتاح الصفحة (مثل: admin.users)
 * @param string      $action  مفتاح العملية (view/create/edit/delete/...)
 * @param string      $section مفتاح القسم (افتراضياً main)
 * @return bool
 */
function rbac_can(?array $user, string $page, string $action = 'view', string $section = 'main'): bool {
    if ($user === null) {
        $user = current_user();
    }
    if (!$user || ($user['status'] ?? 'active') !== 'active') {
        return false;
    }

    // 1) super_admin → كل شيء
    if (($user['role'] ?? '') === RBAC_SUPER_ROLE) {
        return true;
    }

    $key = rbac_key($page, $section, $action);

    // 2) overrides الفردية أولاً
    $user_map = rbac_load_user_overrides((int)$user['id']);
    if (array_key_exists($key, $user_map)) {
        return $user_map[$key];
    }

    // 3) صلاحيات الدور
    $role_map = rbac_load_role_permissions($user['role'] ?? '');
    if (array_key_exists($key, $role_map)) {
        return $role_map[$key];
    }

    // 4) القاعدة الافتراضية القديمة (auth.php) للحفاظ على التوافق
    //    إن كان لدى المستخدم has_permission على manage_content فاسمح بـ view على
    //    صفحات إدارة المحتوى. هذا ضمان للتوافق العكسي.
    if (function_exists('has_permission')) {
        $legacy_map = [
            'admin.hospitals'    => 'manage_content',
            'admin.doctors'      => 'manage_content',
            'admin.articles'     => 'manage_content',
            'admin.users'        => 'manage_users',
            'admin.reports'      => 'view_reports',
            'admin.activity_log' => 'view_reports',
        ];
        if (isset($legacy_map[$page]) && $action === 'view') {
            if (has_permission($user, $legacy_map[$page])) return true;
        }
    }

    // 5) Deny by default
    return false;
}

/**
 * نسخة مختصرة للمستخدم الحالي.
 */
function can(string $page, string $action = 'view', string $section = 'main'): bool {
    return rbac_can(null, $page, $action, $section);
}

/**
 * دالة فرض الصلاحية: تنهي الطلب بصفحة 403 إذا لم تتوفر.
 */
function rbac_enforce(string $page, string $action = 'view', string $section = 'main'): array {
    $user = require_login();
    if (rbac_can($user, $page, $action, $section)) {
        return $user;
    }

    // API request → JSON
    if (function_exists('is_api_request') && is_api_request()) {
        json_response([
            'error'   => 'لا تملك الصلاحية اللازمة',
            'code'    => 'RBAC_DENIED',
            'page'    => $page,
            'action'  => $action,
            'section' => $section,
        ], 403);
    }

    // صفحة عادية → 403.php
    $root = defined('SITE_ROOT') ? SITE_ROOT : '/11';
    $denied_url = $root . '/403.php?page=' . urlencode($page)
                . '&action=' . urlencode($action)
                . '&section=' . urlencode($section);
    header("Location: $denied_url");
    exit;
}

/**
 * نسخة آمنة لا تنهي الطلب — تُرجع true/false فقط.
 * مفيدة داخل القوالب للقرار "إخفاء أو إظهار".
 */
function rbac_check(string $page, string $action = 'view', string $section = 'main'): bool {
    return can($page, $action, $section);
}

/**
 * إرجاع كل الصلاحيات الفعّالة لمستخدم بصيغة JSON قابلة للإرسال إلى الواجهة.
 * يستخدمها rbac-enforcer.js لإخفاء/تعطيل العناصر.
 *
 * @return array  ['flat' => [...keys], 'is_super' => bool, 'role' => str]
 */
function rbac_user_permissions_payload(?array $user = null): array {
    if ($user === null) $user = current_user();
    if (!$user) {
        return ['flat' => [], 'is_super' => false, 'role' => 'guest'];
    }

    if (($user['role'] ?? '') === RBAC_SUPER_ROLE) {
        return ['flat' => ['*'], 'is_super' => true, 'role' => RBAC_SUPER_ROLE];
    }

    $role_map = rbac_load_role_permissions($user['role']);
    $user_map = rbac_load_user_overrides((int)$user['id']);

    // user overrides تتغلب على role
    $merged = array_merge($role_map, $user_map);

    $flat = [];
    foreach ($merged as $key => $allowed) {
        if ($allowed) $flat[] = $key;
    }

    return [
        'flat'     => array_values(array_unique($flat)),
        'is_super' => false,
        'role'     => $user['role'],
        'user_id'  => (int)$user['id'],
    ];
}

// ====================================================================
// إدارة الصلاحيات (CRUD) — يستخدمها manage_permissions.php
// ====================================================================

/**
 * منح صلاحية لمستخدم على عملية محددة.
 */
function rbac_grant_user(int $user_id, int $action_id, ?int $by = null, ?string $note = null): void {
    DB::exec("
        INSERT INTO rbac_user_actions (user_id, action_id, is_allowed, granted_by, note)
        VALUES (?, ?, 1, ?, ?)
        ON DUPLICATE KEY UPDATE is_allowed=1, granted_by=VALUES(granted_by), note=VALUES(note)
    ", [$user_id, $action_id, $by, $note]);
    rbac_audit($by, $user_id, null, $action_id, 'grant', null, 1);
    rbac_clear_user_cache($user_id);
}

/**
 * سحب صلاحية صريح لمستخدم.
 */
function rbac_revoke_user(int $user_id, int $action_id, ?int $by = null, ?string $note = null): void {
    DB::exec("
        INSERT INTO rbac_user_actions (user_id, action_id, is_allowed, granted_by, note)
        VALUES (?, ?, 0, ?, ?)
        ON DUPLICATE KEY UPDATE is_allowed=0, granted_by=VALUES(granted_by), note=VALUES(note)
    ", [$user_id, $action_id, $by, $note]);
    rbac_audit($by, $user_id, null, $action_id, 'revoke', null, 0);
    rbac_clear_user_cache($user_id);
}

/**
 * إزالة override فردي → إعادة المستخدم إلى صلاحيات دوره الأصلية.
 */
function rbac_reset_user(int $user_id, int $action_id, ?int $by = null): void {
    DB::exec("DELETE FROM rbac_user_actions WHERE user_id=? AND action_id=?", [$user_id, $action_id]);
    rbac_audit($by, $user_id, null, $action_id, 'reset', null, null);
    rbac_clear_user_cache($user_id);
}

/**
 * تعديل صلاحية دور كامل (تطبَّق على كل المستخدمين الذين ليس لديهم override).
 */
function rbac_set_role_action(string $role, int $action_id, bool $allowed, ?int $by = null): void {
    DB::exec("
        INSERT INTO rbac_role_actions (role_name, action_id, is_allowed)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE is_allowed=VALUES(is_allowed)
    ", [$role, $action_id, $allowed ? 1 : 0]);
    rbac_audit($by, null, $role, $action_id, 'role_update', null, $allowed ? 1 : 0);
    // مسح كاش الدور
    unset($GLOBALS['__RBAC_CACHE']['role_perms'][$role]);
}

/**
 * كتابة سجل تدقيق + تكرار العملية في سجل النشاطات الموحّد (activity_logs)
 * لكي تظهر تغييرات الصلاحيات في الشاشة الموحّدة لسجل النشاطات.
 */
function rbac_audit(?int $actor_id, ?int $target_user, ?string $target_role, ?int $action_id, string $type, ?int $old, ?int $new): void {
    try {
        DB::exec("
            INSERT INTO rbac_audit_log (actor_id, target_user_id, target_role, action_id, change_type, old_value, new_value, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ", [$actor_id, $target_user, $target_role, $action_id, $type, $old, $new, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
        error_log('RBAC audit failed: ' . $e->getMessage());
    }

    // ===== Hook: تسجيل أيضاً في سجل النشاطات الموحّد =====
    if (function_exists('log_activity')) {
        try {
            // جلب وصف للعملية
            $action_meta = null;
            if ($action_id) {
                $action_meta = DB::row("
                    SELECT a.key_name, a.title, p.key_name AS page_key, p.title AS page_title
                    FROM rbac_actions a
                    LEFT JOIN rbac_pages p ON p.id = a.page_id
                    WHERE a.id = ?
                ", [$action_id]);
            }
            $type_labels = [
                'grant'       => 'منح صلاحية',
                'revoke'      => 'سحب صلاحية',
                'reset'       => 'إعادة ضبط صلاحية',
                'role_update' => 'تحديث صلاحية دور',
            ];
            $type_ar = $type_labels[$type] ?? $type;

            $target_label = '';
            if ($target_user) {
                $u = DB::row("SELECT fullname FROM users WHERE id=?", [$target_user]);
                $target_label = $u ? "المستخدم: {$u['fullname']} (#{$target_user})" : "user#{$target_user}";
            } elseif ($target_role) {
                $target_label = "الدور: {$target_role}";
            }

            $action_label = $action_meta
                ? ($action_meta['page_title'] . ' / ' . $action_meta['title'] . ' (' . $action_meta['page_key'] . '.' . $action_meta['key_name'] . ')')
                : ('action#' . $action_id);

            $desc = "{$type_ar} | {$target_label} | {$action_label} | "
                  . ($new === null ? 'إعادة ضبط' : ($new ? 'مسموح' : 'ممنوع'));

            log_activity(
                $actor_id,
                'permission_' . $type,
                'permissions',
                $action_id ? (int)$action_id : null,
                $desc,
                $old === null ? null : ['is_allowed' => $old],
                $new === null ? null : ['is_allowed' => $new],
                $target_user
            );
        } catch (Throwable $e) {
            error_log('Activity log hook failed: ' . $e->getMessage());
        }
    }
}

/**
 * مسح كاش مستخدم بعد تعديل صلاحياته.
 */
function rbac_clear_user_cache(int $user_id): void {
    unset($GLOBALS['__RBAC_CACHE']['user_perms'][$user_id]);
}

// ====================================================================
// قراءات للـ UI (شجرة الصلاحيات)
// ====================================================================

/**
 * إرجاع كل الصفحات + أقسامها + عملياتها — لاستخدامها في شجرة Tree View.
 */
function rbac_get_full_tree(): array {
    $pages = DB::all("SELECT * FROM rbac_pages WHERE is_active=1 ORDER BY sort_order, title");
    $sections = DB::all("SELECT * FROM rbac_page_sections ORDER BY sort_order");
    $actions  = DB::all("SELECT * FROM rbac_actions ORDER BY id");

    // تنظيم البيانات
    $tree = [];
    foreach ($pages as $p) {
        $tree[$p['id']] = $p + ['sections' => [], 'actions' => []];
    }
    foreach ($sections as $s) {
        if (isset($tree[$s['page_id']])) {
            $tree[$s['page_id']]['sections'][$s['id']] = $s + ['actions' => []];
        }
    }
    foreach ($actions as $a) {
        if (!isset($tree[$a['page_id']])) continue;
        if ($a['section_id'] && isset($tree[$a['page_id']]['sections'][$a['section_id']])) {
            $tree[$a['page_id']]['sections'][$a['section_id']]['actions'][] = $a;
        } else {
            $tree[$a['page_id']]['actions'][] = $a;
        }
    }

    return array_values($tree);
}

/**
 * استرجاع قائمة عمليات (action_id => true/false) لعرضها كقيم checkbox.
 */
function rbac_get_role_action_map(string $role): array {
    $rows = DB::all("SELECT action_id, is_allowed FROM rbac_role_actions WHERE role_name=?", [$role]);
    $map = [];
    foreach ($rows as $r) $map[(int)$r['action_id']] = (bool)$r['is_allowed'];
    return $map;
}

function rbac_get_user_action_map(int $user_id): array {
    $rows = DB::all("SELECT action_id, is_allowed FROM rbac_user_actions WHERE user_id=?", [$user_id]);
    $map = [];
    foreach ($rows as $r) $map[(int)$r['action_id']] = (bool)$r['is_allowed'];
    return $map;
}

/**
 * إرجاع قائمة الأدوار المتاحة (مع إمكانية إضافة "guest").
 */
function rbac_available_roles(): array {
    return [
        'super_admin' => ['label' => 'مدير عام', 'icon' => 'fa-crown',     'color' => '#ec4899'],
        'admin'       => ['label' => 'مدير',     'icon' => 'fa-user-shield','color' => '#8b5cf6'],
        'moderator'   => ['label' => 'مشرف',     'icon' => 'fa-user-tie',   'color' => '#3b82f6'],
        'hospital'    => ['label' => 'منشأة طبية','icon' => 'fa-hospital',   'color' => '#10b981'],
        'doctor'      => ['label' => 'طبيب',     'icon' => 'fa-user-md',    'color' => '#0ea5e9'],
        'user'        => ['label' => 'مستخدم',   'icon' => 'fa-user',       'color' => '#64748b'],
    ];
}
