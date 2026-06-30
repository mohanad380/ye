<?php
/**
 * ============================================================
 * Middleware للصلاحيات
 * ============================================================
 *
 * يُضمَّن في أعلى أي صفحة إدارية لتفعيل التحقق التلقائي.
 * يستنتج مفتاح الصفحة من اسم الملف، ثم يستدعي rbac_enforce().
 *
 * طريقة الاستخدام:
 *   require_once __DIR__ . '/../includes/permissions_middleware.php';
 *   rbac_protect_page('admin.users');     // اختياري: تمرير صريح للمفتاح
 *   // أو
 *   rbac_protect_page();                   // يستنتج تلقائياً من اسم الملف
 */

require_once __DIR__ . '/permissions.php';

/**
 * استنتاج مفتاح الصفحة من المسار الفعلي.
 * /admin/users.php → admin.users
 */
function rbac_infer_page_key(): string {
    $script = $_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '';
    $script = ltrim($script, '/');
    $script = preg_replace('/\.php$/i', '', $script);
    $script = str_replace('/', '.', $script);
    return $script ?: 'unknown';
}

/**
 * حماية الصفحة بشكل كامل.
 *
 * @param string|null $page_key   مفتاح الصفحة، أو null للاستنتاج
 * @param string      $action     الإجراء المطلوب (view افتراضياً)
 * @return array                   صفّ المستخدم الحالي
 */
function rbac_protect_page(?string $page_key = null, string $action = 'view'): array {
    if ($page_key === null) {
        $page_key = rbac_infer_page_key();
    }
    return rbac_enforce($page_key, $action, 'main');
}

/**
 * إعداد متغيرات JS العامّة لتُستهلك من rbac-enforcer.js
 * يُستدعى عادةً قبل تضمين header.php.
 *
 * يُنتج <script> يعرّف:
 *   - window.RBAC_PERMS    : قائمة المفاتيح المسموحة (flat)
 *   - window.RBAC_IS_SUPER : هل المستخدم super_admin
 *   - window.RBAC_PAGE     : مفتاح الصفحة الحالية
 *   - window.RBAC_USER_ID  : رقم المستخدم
 */
function rbac_inject_frontend(?string $page_key = null): void {
    if ($page_key === null) {
        $page_key = rbac_infer_page_key();
    }

    $payload = rbac_user_permissions_payload();
    $payload['page'] = $page_key;
    $payload['csrf'] = function_exists('csrf_token') ? csrf_token() : '';

    echo "\n<script>\n";
    echo "window.RBAC_PERMS    = " . json_encode($payload['flat'], JSON_UNESCAPED_UNICODE) . ";\n";
    echo "window.RBAC_IS_SUPER = " . ($payload['is_super'] ? 'true' : 'false') . ";\n";
    echo "window.RBAC_PAGE     = " . json_encode($page_key, JSON_UNESCAPED_UNICODE) . ";\n";
    echo "window.RBAC_USER_ID  = " . json_encode($payload['user_id'] ?? null) . ";\n";
    echo "window.RBAC_ROLE     = " . json_encode($payload['role'] ?? '', JSON_UNESCAPED_UNICODE) . ";\n";
    echo "window.RBAC_CSRF     = " . json_encode($payload['csrf'], JSON_UNESCAPED_UNICODE) . ";\n";
    echo "</script>\n";
}

/**
 * Helper مختصر داخل القوالب لإظهار/إخفاء عنصر.
 *
 *  <?php if (rbac_show('admin.users','create')): ?>
 *      <button>إضافة مستخدم</button>
 *  <?php endif; ?>
 */
function rbac_show(string $page, string $action = 'view', string $section = 'main'): bool {
    return can($page, $action, $section);
}

/**
 * طباعة attribute بيانات للعنصر — يستخدمه rbac-enforcer.js
 *
 *  <button <?= rbac_attr('admin.users','delete') ?>>حذف</button>
 *
 * في حال عدم الصلاحية → يضيف disabled + class="rbac-locked"
 */
function rbac_attr(string $page, string $action, string $section = 'main'): string {
    if (can($page, $action, $section)) {
        return ' data-rbac="' . htmlspecialchars("{$page}::{$section}::{$action}", ENT_QUOTES) . '"';
    }
    return ' data-rbac="' . htmlspecialchars("{$page}::{$section}::{$action}", ENT_QUOTES) . '"'
         . ' data-rbac-locked="1" disabled aria-disabled="true" title="ليس لديك الصلاحية"';
}

/**
 * بدء قسم مشروط: إذا لم تكن الصلاحية موجودة يطبع placeholder بدلاً من الناتج.
 *
 *   <?php if (rbac_section_begin('admin.users','view','stats_cards')): ?>
 *       ... محتوى القسم ...
 *   <?php else: rbac_section_placeholder('بطاقات الإحصائيات'); endif; ?>
 *
 * بسيطة: ترجع true إذا الصلاحية موجودة، وإلا false ويُطبع placeholder تلقائياً.
 */
function rbac_section_begin(string $page, string $action, string $section, ?string $title = null): bool {
    if (can($page, $action, $section)) {
        return true;
    }
    rbac_section_placeholder($title ?? $section);
    return false;
}

/**
 * طباعة placeholder موحّد للأقسام المحجوبة.
 */
function rbac_section_placeholder(string $title = 'هذا القسم'): void {
    $title_e = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<div class="rbac-placeholder" role="alert" aria-live="polite">
    <div class="rbac-placeholder-icon">
        <i class="fas fa-lock"></i>
    </div>
    <div class="rbac-placeholder-body">
        <h4 class="rbac-placeholder-title">قسم محجوب</h4>
        <p class="rbac-placeholder-text">
            ليس لديك الصلاحية لعرض <strong>{$title_e}</strong>.
            يرجى التواصل مع مسؤول النظام إن كنت بحاجة للوصول.
        </p>
    </div>
    <div class="rbac-placeholder-actions">
        <button type="button" class="rbac-placeholder-btn" onclick="window.history.back()">
            <i class="fas fa-arrow-right"></i> رجوع
        </button>
    </div>
</div>
HTML;
}
