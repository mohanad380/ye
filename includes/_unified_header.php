<?php
/**
 * Unified Header — هيدر موحّد لكل صفحات الإدارة
 * يضيف unified-theme.css + rbac-enforcer.js + متغيرات JS العامة.
 *
 * الاستخدام في أي صفحة admin:
 *   $page_key = 'admin.users';                                  // اختياري
 *   require_once __DIR__ . '/../includes/_unified_header.php';
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions_middleware.php';
// ✨ Extensions loader (theme polish + AI widget يبقى مخفياً في admin افتراضياً)
require_once __DIR__ . '/extensions_loader.php';

if (!isset($current_user) || !$current_user) {
    $current_user = current_user();
}

$page_title = $page_title ?? 'لوحة التحكم';
$page_key   = $page_key   ?? rbac_infer_page_key();

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    return; // إيقاف إخراج الهيدر في طلبات الـ AJAX
}
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?> — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= SITE_ROOT ?>/assets/favicon.svg">

    <?= $page_extra_head ?? '' ?>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800&family=Tajawal:wght@300;400;500;700;800&display=swap" rel="stylesheet">

    <!-- Icons -->
    <link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Tailwind (للحفاظ على توافق الصفحات الأصلية) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: { 'sans': ['Cairo','Tajawal','sans-serif'] },
                colors: {
                    medical: { 50:'#f0f9ff',100:'#e0f2fe',200:'#bae6fd',300:'#7dd3fc',400:'#38bdf8',500:'#0ea5e9',600:'#0284c7',700:'#0369a1',800:'#075985',900:'#0c4a6e' },
                    health:  { 50:'#f0fdf4',100:'#dcfce7',200:'#bbf7d0',300:'#86efac',400:'#4ade80',500:'#22c55e',600:'#16a34a',700:'#15803d',800:'#166534' }
                }
            }
        }
    };
    </script>

    <!-- Core CSS (الحالي + الموحّد) -->
    <link rel="stylesheet" href="<?= SITE_ROOT ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= SITE_ROOT ?>/assets/css/styles.css">
    <link rel="stylesheet" href="<?= SITE_ROOT ?>/assets/css/unified-theme.css">
    <link rel="stylesheet" href="<?= SITE_ROOT ?>/assets/css/admin-premium.css">

    <!-- RBAC payload (متغيرات JS قبل التحميل) -->
    <?php rbac_inject_frontend($page_key); ?>

    <!-- RBAC enforcer -->
    <script src="<?= SITE_ROOT ?>/assets/js/rbac-enforcer.js"></script>

    <script>
        const THEME_KEY = 'ymd_theme';
        function _applyTheme(t) {
            document.documentElement.setAttribute('data-theme', t);
            if (t === 'dark') {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
            if (document.body) document.body.setAttribute('data-theme', t);
            const ic = document.getElementById('theme-icon');
            if (ic) ic.className = t === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
        }
        function toggleTheme() {
            const cur = document.documentElement.getAttribute('data-theme') || 'light';
            const nxt = cur === 'dark' ? 'light' : 'dark';
            localStorage.setItem(THEME_KEY, nxt);
            _applyTheme(nxt);
        }
        (function () {
            const s = localStorage.getItem(THEME_KEY);
            const sys = window.matchMedia('(prefers-color-scheme: dark)').matches;
            _applyTheme(s || (sys ? 'dark' : 'light'));
        })();

        // CSRF / current user للاستخدام في AJAX
        window.CURRENT_USER = <?= json_encode($current_user ? [
            'id' => (int)$current_user['id'],
            'fullname' => $current_user['fullname'],
            'role' => $current_user['role'],
            'avatar' => $current_user['avatar'] ?? null,
        ] : null, JSON_UNESCAPED_UNICODE) ?>;
        window.CSRF_TOKEN = '<?= e(csrf_token()) ?>';
        window.SITE_ROOT  = '<?= SITE_ROOT ?>';
    </script>
</head>
<body class="unified">
