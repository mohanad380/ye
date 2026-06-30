<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/services_loader.php';
// ✨ تحميل الإضافات (AI widget + Developer footer + Theme polish) — غير غازي
require_once __DIR__ . '/extensions_loader.php';

$current_user = current_user();
$page_title = $page_title ?? 'الدليل الطبي الشامل في اليمن';
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($page_title) ?> - الدليل الطبي اليمني</title>
  <meta name="description" content="<?= e($page_description ?? 'أكبر دليل طبي شامل لجميع المنشآت الطبية والأطباء في الجمهورية اليمنية') ?>">
  
  <!-- Open Graph / SEO -->
  <meta property="og:title" content="<?= e($page_title) ?> - الدليل الطبي اليمني">
  <meta property="og:description" content="<?= e($page_description ?? 'أكبر دليل طبي شامل في اليمن') ?>">
  <meta property="og:image" content="<?= isset($og_image) ? SITE_ROOT . e($og_image) : SITE_ROOT . '/assets/favicon.svg' ?>">
  <meta property="og:type" content="website">
  
  <!-- PWA Manifest -->
  <link rel="manifest" href="<?= SITE_ROOT ?>/manifest.json">
  <meta name="theme-color" content="#0ea5e9">
  
  <link rel="icon" type="image/svg+xml" href="<?= SITE_ROOT ?>/assets/favicon.svg">

  <!-- Tailwind & Fonts -->
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&family=Tajawal:wght@400;500;700;900&display=swap" rel="stylesheet">

  <script>
    window.SITE_ROOT = "<?= SITE_ROOT ?>";
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            'sans': ['Cairo', 'Tajawal', 'sans-serif'],
          },
          colors: {
            medical: {
              50:  '#f0f9ff',
              100: '#e0f2fe',
              200: '#bae6fd',
              300: '#7dd3fc',
              400: '#38bdf8',
              500: '#0ea5e9',
              600: '#0284c7',
              700: '#0369a1',
              800: '#075985',
              900: '#0c4a6e',
            },
            health: {
              50:  '#f0fdf4',
              100: '#dcfce7',
              200: '#bbf7d0',
              300: '#86efac',
              400: '#4ade80',
              500: '#22c55e',
              600: '#16a34a',
              700: '#15803d',
              800: '#166534',
            }
          }
        }
      }
    }
  </script>
  <link href="<?= SITE_ROOT ?>/assets/css/style.css?v=2.0" rel="stylesheet">
  <link href="<?= SITE_ROOT ?>/assets/css/styles.css?v=2.0" rel="stylesheet">
  <link href="<?= SITE_ROOT ?>/assets/css/public-polish.css?v=2.2" rel="stylesheet">
  <script src="https://html2canvas.hertzen.com/dist/html2canvas.min.js"></script>

  <script>
    const THEME_KEY = 'ymd_theme';
    if (localStorage.getItem(THEME_KEY) === 'dark' ||
       (!localStorage.getItem(THEME_KEY) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
       document.documentElement.classList.add('dark');
    }

    function toggleTheme() {
        const isDark = document.documentElement.classList.toggle('dark');
        localStorage.setItem(THEME_KEY, isDark ? 'dark' : 'light');
        if (window.toast) {
            toast(isDark ? '🌙 الوضع الليلي' : '☀️ الوضع النهاري', 'info', 1200);
        }
    }
    window.CURRENT_USER = <?= json_encode($current_user ? [
      'id' => (int)$current_user['id'],
      'fullname' => $current_user['fullname'],
      'role' => $current_user['role'],
      'avatar' => $current_user['avatar'] ?? null,
    ] : null, JSON_UNESCAPED_UNICODE) ?>;
    window.CSRF_TOKEN = '<?= e(csrf_token()) ?>';
    window.SITE_ROOT  = '<?= SITE_ROOT ?>';

    // تزامن الجلسة مع LocalStorage للـ JavaScript
    <?php if ($current_user && isset($_SESSION['token'])): ?>
      localStorage.setItem('ymd_token', '<?= $_SESSION['token'] ?>');
      localStorage.setItem('ymd_user', JSON.stringify(window.CURRENT_USER));
    <?php elseif (!$current_user): ?>
      localStorage.removeItem('ymd_token');
      localStorage.removeItem('ymd_user');
    <?php endif; ?>

    // نظام إدارة الإشعارات الفوري
    function toggleNotificationsMenu(event) {
        event.stopPropagation();
        const menu = document.getElementById('notificationMenu');
        if (!menu) return;
        if (menu.classList.contains('hidden')) {
            menu.classList.remove('hidden');
            setTimeout(() => {
                menu.classList.remove('opacity-0', 'scale-95');
                menu.classList.add('opacity-100', 'scale-100');
            }, 10);
        } else {
            menu.classList.remove('opacity-100', 'scale-100');
            menu.classList.add('opacity-0', 'scale-95');
            setTimeout(() => {
                menu.classList.add('hidden');
            }, 200);
        }
    }

    document.addEventListener('click', function(event) {
        const menu = document.getElementById('notificationMenu');
        const dropdown = document.getElementById('headerNotificationDropdown');
        if (menu && dropdown && !dropdown.contains(event.target)) {
            menu.classList.remove('opacity-100', 'scale-100');
            menu.classList.add('opacity-0', 'scale-95');
            setTimeout(() => {
                menu.classList.add('hidden');
            }, 200);
        }
    });

    async function markNotificationRead(id, event) {
        event.preventDefault();
        const link = event.currentTarget.getAttribute('href');
        try {
            await fetch(window.SITE_ROOT + '/api/notifications.php?action=read&id=' + id, {
                method: 'POST',
                headers: { 'X-CSRF-Token': window.CSRF_TOKEN }
            });
        } catch (e) {
            console.error('Failed to mark notification read', e);
        }
        if (link && link !== 'javascript:void(0)') {
            window.location.href = link;
        } else {
            location.reload();
        }
    }

    async function markAllNotificationsRead(event) {
        if(event) event.stopPropagation();
        try {
            const res = await fetch(window.SITE_ROOT + '/api/notifications.php?action=read_all', {
                method: 'POST',
                headers: { 'X-CSRF-Token': window.CSRF_TOKEN }
            });
            const data = await res.json();
            if (data.status) {
                location.reload();
            }
        } catch (e) {
            console.error('Failed to mark all read', e);
        }
    }
  </script>
  <style>
    /* نظام التنسيق الليلي المتقدم - الشامل */
    .dark body { background-color: #0f172a !important; color: #f1f5f9 !important; }
    
    /* الحاويات والبطاقات */
    .dark .bg-white, 
    .dark .bg-slate-50, 
    .dark .bg-gray-50,
    .dark .bg-slate-100/50,
    .dark .bg-gray-50/50,
    .dark .bg-white/80,
    .dark .bg-slate-50\/30,
    .dark .bg-gray-50\/30 { background-color: #1e293b !important; border-color: #334155 !important; }

    /* العناوين والنصوص */
    .dark h1, .dark h2, .dark h3, .dark h4, .dark .font-bold, .dark .font-black { color: #f8fafc !important; }
    .dark label { color: #e2e8f0 !important; }
    
    /* النصوص بجميع تدرجاتها */
    .dark .text-gray-900, .dark .text-slate-950, .dark .text-slate-900, .dark .text-gray-800, .dark .text-black, .dark .text-slate-800 { color: #f8fafc !important; }
    .dark .text-gray-700, .dark .text-slate-700 { color: #e2e8f0 !important; }
    .dark .text-gray-600, .dark .text-slate-600 { color: #cbd5e1 !important; }
    .dark .text-gray-500, .dark .text-slate-500 { color: #94a3b8 !important; }
    .dark .text-gray-400, .dark .text-slate-400 { color: #64748b !important; }

    /* الجداول */
    .dark thead, .dark .bg-gray-50/80, .dark .bg-slate-50/80 { background-color: #0f172a !important; }
    .dark tr { border-color: #334155 !important; }
    .dark tr:hover { background-color: rgba(30, 41, 59, 0.5) !important; }
    .dark td, .dark th { color: #f1f5f9 !important; border-color: #334155 !important; }

    /* المدخلات والقوائم */
    .dark input, .dark select, .dark textarea, .dark .bg-gray-50 { 
        background-color: #0f172a !important; 
        color: #f8fafc !important; 
        border-color: #334155 !important; 
    }
    .dark input::placeholder { color: #475569 !important; }
    .dark input:focus, .dark select:focus { border-color: #0ea5e9 !important; ring-color: #0ea5e9 !important; }

    /* الظلال والحدود */
    .dark .border-gray-100, .dark .border-slate-100, .dark .border-gray-200, .dark .border-slate-200, .dark .border { border-color: #334155 !important; }
    .dark .shadow-sm, .dark .shadow-lg, .dark .shadow-xl, .dark .shadow-2xl, .dark .shadow { box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.4), 0 4px 6px -2px rgba(0, 0, 0, 0.2) !important; }

    /* العناصر التفاعلية الصغيرة */
    .dark .bg-medical-50 { background-color: rgba(14, 165, 233, 0.1) !important; color: #38bdf8 !important; }
    .dark .bg-emerald-50, .dark .bg-emerald-50\/30 { background-color: rgba(16, 185, 129, 0.1) !important; color: #34d399 !important; }
    .dark .bg-rose-50, .dark .bg-rose-50\/30 { background-color: rgba(244, 63, 94, 0.1) !important; color: #fb7185 !important; }
    .dark .bg-amber-50 { background-color: rgba(245, 158, 11, 0.1) !important; color: #fbbf24 !important; }
    .dark .bg-blue-50 { background-color: rgba(59, 130, 246, 0.1) !important; color: #60a5fa !important; }
    .dark .bg-slate-900 { background-color: #334155 !important; color: #f8fafc !important; }
    .dark .bg-slate-100 { background-color: #334155 !important; color: #cbd5e1 !important; }

    /* إصلاحات خاصة لصفحات الإدارة */
    .dark .bg-gradient-to-l, .dark .bg-gradient-to-tr { opacity: 0.9; }
    .dark .divide-gray-100 > * + *, .dark .divide-slate-100 > * + * { border-color: #334155 !important; }
    .dark .diff-row { border-color: #334155 !important; }
  </style>
</head>
<body class="font-sans bg-gray-50 text-gray-800 min-h-screen flex flex-col">

<!-- Top Bar -->
<div class="hidden bg-medical-800 text-white text-sm">
  <div class="container mx-auto px-4 py-2 flex flex-wrap items-center justify-between gap-2">
    <div class="flex items-center gap-4">
      <a href="tel:199" class="flex items-center gap-1 hover:text-yellow-300">
        <i class="fas fa-ambulance"></i> الإسعاف: 199
      </a>
      <a href="mailto:info@yemen-medical.com" class="hidden md:flex items-center gap-1 hover:text-yellow-300">
        <i class="fas fa-envelope"></i> info@yemen-medical.com
      </a>
    </div>
    <div class="hidden">
      <button onclick="toggleTheme()" class="hover:text-yellow-300" title="تبديل الوضع الليلي">
        <i class="fas fa-moon dark:hidden"></i>
        <i class="fas fa-sun hidden dark:inline"></i>
      </button>
      <?php if ($current_user): 
        $unread_count = NotificationService::getUnreadCount($current_user['id'], $current_user['role']);
      ?>
        <!-- Notification Dropdown -->
        <div class="relative" id="headerNotificationDropdown">
          <button onclick="toggleNotificationsMenu(event)" class="relative p-1.5 hover:text-yellow-300 transition flex items-center justify-center rounded-lg hover:bg-white/10" title="الإشعارات" aria-expanded="false">
            <i class="fas fa-bell text-[16px]"></i>
            <?php if ($unread_count > 0): ?>
              <span class="absolute -top-1 -right-1 bg-red-500 text-white text-[9px] font-black w-4.5 h-4.5 rounded-full flex items-center justify-center animate-pulse shadow-md shadow-red-500/40">
                <?= $unread_count ?>
              </span>
            <?php endif; ?>
          </button>
          
          <!-- Dropdown Menu (Material Design Style) -->
          <div id="notificationMenu" class="absolute left-0 mt-2 w-80 sm:w-96 bg-white dark:bg-slate-800 rounded-2xl shadow-[0_4px_20px_rgba(0,0,0,0.1)] dark:shadow-[0_4px_20px_rgba(0,0,0,0.4)] border border-slate-100 dark:border-slate-700/60 hidden overflow-hidden z-50 transition-all duration-200 opacity-0 scale-95 origin-top-left flex flex-col">
            <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-700/60 flex justify-between items-center bg-white dark:bg-slate-800 sticky top-0 z-10">
              <span class="font-bold text-base text-gray-800 dark:text-gray-100">الإشعارات</span>
              <?php if ($unread_count > 0): ?>
                <button onclick="markAllNotificationsRead(event)" class="text-[13px] text-medical-600 hover:text-medical-700 font-semibold bg-medical-50 hover:bg-medical-100 dark:bg-medical-900/30 dark:hover:bg-medical-900/50 px-3 py-1 rounded-full transition-colors">
                  تحديد الكل كمقروء
                </button>
              <?php endif; ?>
            </div>
            
            <div class="max-h-[350px] overflow-y-auto" id="notificationItemsList">
              <?php 
              $notifications = NotificationService::getInAppList($current_user['id'], $current_user['role'], 8);
              if (empty($notifications)): 
              ?>
                <div class="p-10 flex flex-col items-center justify-center text-center">
                  <div class="w-20 h-20 bg-slate-50 dark:bg-slate-800/80 rounded-full flex items-center justify-center mb-4">
                    <i class="fas fa-bell-slash text-3xl text-slate-300 dark:text-slate-600"></i>
                  </div>
                  <span class="text-base font-bold text-gray-800 dark:text-gray-300">لا توجد إشعارات</span>
                  <span class="text-xs text-gray-500 dark:text-gray-400 mt-1">أنت على اطلاع بكل ما هو جديد!</span>
                </div>
              <?php else: ?>
                <div class="flex flex-col">
                <?php foreach ($notifications as $notif): 
                  $is_unread = $notif['is_read'] == 0;
                ?>
                  <a href="<?= $notif['link'] ? SITE_ROOT . e($notif['link']) : 'javascript:void(0)' ?>" 
                    class="group relative block p-4 transition-colors hover:bg-slate-50 dark:hover:bg-slate-700/30 <?= $is_unread ? 'bg-medical-50/40 dark:bg-medical-900/10' : 'bg-white dark:bg-slate-800' ?> border-b border-slate-50 dark:border-slate-700/30 last:border-0"
                     onclick="markNotificationRead(<?= $notif['id'] ?>, event)">
                    
                    <div class="flex gap-4 items-start">
                      <!-- Icon -->
                      <?php
                        $n_icon = $notif['icon'];
                        $n_icon_bg = $is_unread ? 'bg-medical-600 text-white shadow-md shadow-medical-200 dark:shadow-none' : 'bg-slate-100 text-slate-500 dark:bg-slate-700 dark:text-slate-300';
                        if (empty($n_icon)) {
                            if ($notif['type'] === 'appointment') { $n_icon = 'fa-calendar-check'; $n_icon_bg = $is_unread ? 'bg-emerald-500 text-white shadow-md shadow-emerald-200 dark:shadow-none' : 'bg-emerald-100 text-emerald-600 dark:bg-emerald-900/40 dark:text-emerald-400'; }
                            elseif ($notif['type'] === 'payment') { $n_icon = 'fa-file-invoice-dollar'; $n_icon_bg = $is_unread ? 'bg-amber-500 text-white shadow-md shadow-amber-200 dark:shadow-none' : 'bg-amber-100 text-amber-600 dark:bg-amber-900/40 dark:text-amber-400'; }
                            elseif ($notif['type'] === 'system') { $n_icon = 'fa-shield-halved'; $n_icon_bg = $is_unread ? 'bg-rose-500 text-white shadow-md shadow-rose-200 dark:shadow-none' : 'bg-rose-100 text-rose-600 dark:bg-rose-900/40 dark:text-rose-400'; }
                            elseif ($notif['type'] === 'medical_alert') { $n_icon = 'fa-heart-pulse'; $n_icon_bg = $is_unread ? 'bg-sky-500 text-white shadow-md shadow-sky-200 dark:shadow-none' : 'bg-sky-100 text-sky-600 dark:bg-sky-900/40 dark:text-sky-400'; }
                            else { $n_icon = 'fa-bell'; }
                        }
                      ?>
                      <div class="relative shrink-0 mt-0.5">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-lg <?= $n_icon_bg ?>">
                          <i class="fas <?= e($n_icon) ?>"></i>
                        </div>
                      </div>
                      
                      <!-- Content -->
                      <div class="flex-1 min-w-0 pt-0.5">
                        <div class="flex justify-between items-start gap-2 mb-1">
                          <h4 class="text-[13px] <?= $is_unread ? 'font-bold text-gray-900 dark:text-white' : 'font-semibold text-gray-700 dark:text-gray-200' ?> leading-snug">
                            <?= e($notif['title']) ?>
                          </h4>
                          <?php if($is_unread): ?>
                            <span class="shrink-0 w-2 h-2 rounded-full bg-medical-600 mt-1.5 shadow-[0_0_0_3px_rgba(2,132,199,0.1)]"></span>
                          <?php endif; ?>
                        </div>
                        <p class="text-xs <?= $is_unread ? 'text-gray-800 dark:text-gray-300 font-medium' : 'text-gray-500 dark:text-gray-400' ?> leading-relaxed mb-1.5">
                          <?= e($notif['content']) ?>
                        </p>
                        <span class="text-[11px] <?= $is_unread ? 'text-medical-600 dark:text-medical-400 font-semibold' : 'text-gray-400 dark:text-gray-500' ?> flex items-center gap-1.5">
                          <?= time_elapsed_string($notif['created_at']) ?>
                        </span>
                      </div>
                    </div>
                  </a>
                <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
            
            <div class="border-t border-slate-100 dark:border-slate-700/60 bg-slate-50/50 dark:bg-slate-800/90">
              <a href="<?= SITE_ROOT ?>/notifications.php" class="block w-full text-center py-3 text-[13px] text-medical-600 dark:text-medical-400 hover:text-medical-700 dark:hover:text-medical-300 font-bold transition-colors">
                عرض كافة الإشعارات
              </a>
            </div>
          </div>
        </div>

        <a href="<?= SITE_ROOT ?>/dashboard.php" class="hover:text-yellow-300 transition">
          <i class="fas fa-user-circle"></i> <?= e($current_user['fullname']) ?>
        </a>
        <?php if (in_array($current_user['role'], ['admin','super_admin'])): ?>
          <a href="<?= SITE_ROOT ?>/admin/index.php" class="bg-yellow-500 text-gray-900 px-2 py-0.5 rounded text-xs font-bold hover:bg-yellow-400 transition">
            <i class="fas fa-shield-halved"></i> الإدارة
          </a>
        <?php endif; ?>
        <a href="<?= SITE_ROOT ?>/logout.php" class="hover:text-yellow-300 transition"><i class="fas fa-right-from-bracket"></i> خروج</a>
      <?php else: ?>
        <a href="<?= SITE_ROOT ?>/login.php" class="hover:text-yellow-300 transition"><i class="fas fa-right-to-bracket"></i> دخول</a>
        <a href="<?= SITE_ROOT ?>/register.php" class="bg-yellow-500 text-gray-900 px-4 py-1.5 rounded-xl font-bold hover:bg-yellow-400 transition shadow-lg shadow-yellow-100/50">تسجيل</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Main Header -->
<header class="bg-white shadow-md sticky top-0 z-40">
  <div class="container mx-auto px-4">
    <div class="flex items-center justify-between py-4">
      <div class="flex items-center gap-4">
        <button class="ymd-menu-button inline-flex items-center justify-center gap-2 text-gray-700" onclick="toggleMobileMenu()" aria-controls="mobile-menu" aria-expanded="false" id="mobile-menu-button" aria-label="فتح القائمة">
          <i class="fas fa-bars"></i>
          <span class="hidden lg:inline text-sm font-bold">المزيد</span>
        </button>

        <a href="<?= SITE_ROOT ?>/" class="ymd-brand flex items-center gap-3">
          <div class="w-12 h-12 bg-gradient-to-br from-medical-500 to-medical-700 rounded-xl flex items-center justify-center text-white text-2xl shadow-lg">
            <i class="fas fa-heart-pulse"></i>
          </div>
          <div>
            <div class="font-extrabold text-lg leading-tight text-gray-800">الدليل الطبي اليمني</div>
            <div class="text-xs text-gray-500">Yemen Medical Directory</div>
          </div>
        </a>
      </div>

      <nav class="hidden lg:flex flex-wrap items-center gap-1 justify-end ymd-main-nav w-full" id="desktop-main-nav" aria-label="روابط الصفحات الرئيسية">
        <?php
        $req_path = rtrim(strtok($_SERVER['REQUEST_URI'], '?'), '/');
        $site_root_path = rtrim(SITE_ROOT, '/');
        $is_home = ($req_path === $site_root_path || $req_path === $site_root_path . '/index.php');
        $is_map = ($req_path === $site_root_path . '/map.php');
        ?>
        <a href="<?= SITE_ROOT ?>/" class="ymd-nav-chip ymd-nav-chip--home px-3 py-2 text-gray-700 hover:text-medical-600 font-semibold rounded-lg <?= $is_home ? 'text-medical-600 bg-medical-50' : '' ?>"><i class="fas fa-house-medical"></i> الرئيسية</a>
        <a href="<?= SITE_ROOT ?>/map.php" class="ymd-nav-chip ymd-nav-chip--map px-3 py-2 text-indigo-600 hover:text-indigo-700 hover:bg-indigo-100 font-bold rounded-lg <?= ($is_map || active_link('map')==='active-nav') ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-200' : '' ?>"><i class="fas fa-map-location-dot"></i> الخريطة</a>
        <a href="<?= SITE_ROOT ?>/hospitals.php" class="ymd-nav-chip ymd-nav-chip--medical px-3 py-2 text-gray-700 hover:text-medical-600 font-semibold rounded-lg <?= active_link('hospitals')==='active-nav' ? 'text-medical-600 bg-medical-50' : '' ?>"><i class="fas fa-hospital"></i> المستشفيات</a>
        <a href="<?= SITE_ROOT ?>/doctors.php" class="ymd-nav-chip ymd-nav-chip--doctor px-3 py-2 text-gray-700 hover:text-medical-600 font-semibold rounded-lg <?= active_link('doctors')==='active-nav' ? 'text-medical-600 bg-medical-50' : '' ?>"><i class="fas fa-user-doctor"></i> الأطباء</a>
        <a href="<?= SITE_ROOT ?>/specialties.php" class="ymd-nav-chip ymd-nav-chip--specialty px-3 py-2 text-gray-700 hover:text-medical-600 font-semibold rounded-lg <?= active_link('specialties')==='active-nav' ? 'text-medical-600 bg-medical-50' : '' ?>"><i class="fas fa-stethoscope"></i> التخصصات</a>
        <a href="<?= SITE_ROOT ?>/pharmacies.php" class="ymd-nav-chip ymd-nav-chip--pharmacy px-3 py-2 text-gray-700 hover:text-medical-600 font-semibold rounded-lg <?= active_link('pharmacies')==='active-nav' ? 'text-medical-600 bg-medical-50' : '' ?>"><i class="fas fa-prescription-bottle-medical"></i> الصيدليات</a>
        <a href="<?= SITE_ROOT ?>/pharmacy_orders.php" class="ymd-nav-chip ymd-nav-chip--order px-3 py-2 text-emerald-700 hover:text-emerald-800 font-bold rounded-lg <?= active_link('pharmacy_orders')==='active-nav' ? 'bg-emerald-50' : '' ?>">
          <i class="fas fa-pills"></i> طلب دواء
        </a>
        <a href="<?= SITE_ROOT ?>/articles.php" class="ymd-nav-chip ymd-nav-chip--articles px-3 py-2 text-gray-700 hover:text-medical-600 font-semibold rounded-lg <?= active_link('articles')==='active-nav' ? 'text-medical-600 bg-medical-50' : '' ?>">
          <i class="fas fa-newspaper"></i> المقالات
        </a>
        <a href="<?= SITE_ROOT ?>/consultations.php" class="ymd-nav-chip ymd-nav-chip--consult px-3 py-2 text-medical-600 hover:text-medical-700 font-bold rounded-lg <?= active_link('consultations')==='active-nav' ? 'bg-medical-50' : '' ?>">
          <i class="fas fa-comment-medical"></i> الاستشارات
        </a>
      </nav>
    </div>
  </div>
</header>

<!-- Side Menu -->
<div id="mobile-menu-overlay" class="ymd-menu-overlay hidden" onclick="toggleMobileMenu(false)" aria-hidden="true"></div>
<aside id="mobile-menu" class="ymd-side-menu hidden" aria-label="القائمة الجانبية" aria-hidden="true">
  <div class="ymd-side-menu__header">
        <a href="<?= SITE_ROOT ?>/" class="flex items-center gap-3">
          <div class="w-10 h-10 bg-gradient-to-br from-medical-500 to-medical-700 rounded-xl flex items-center justify-center text-white text-xl shadow-lg">
            <i class="fas fa-heart-pulse"></i>
          </div>
          <div>
            <div class="font-extrabold text-base leading-tight text-gray-800 dark:text-white">الدليل الطبي اليمني</div>
            <div class="text-xs text-gray-500 dark:text-slate-400">Yemen Medical Directory</div>
          </div>
        </a>
        <button type="button" class="ymd-menu-close" onclick="toggleMobileMenu(false)" aria-label="إغلاق القائمة">
          <i class="fas fa-xmark"></i>
        </button>
      </div>
      <nav class="ymd-side-menu__nav">
        <div class="ymd-side-section ymd-side-section--account">
          <div class="ymd-side-section__title">الحساب والإعدادات</div>
          <button type="button" onclick="toggleTheme()" class="ymd-side-link ymd-side-action">
            <i class="fas fa-moon dark:hidden"></i>
            <i class="fas fa-sun hidden dark:inline"></i>
            <span>تبديل السمة</span>
          </button>
          <?php if ($current_user): ?>
            <a href="<?= SITE_ROOT ?>/notifications.php" class="ymd-side-link">
              <i class="fas fa-bell"></i>
              <span>الإشعارات</span>
              <?php if (($unread_count ?? 0) > 0): ?>
                <b class="ymd-side-badge"><?= (int)$unread_count ?></b>
              <?php endif; ?>
            </a>
            <a href="<?= SITE_ROOT ?>/profile.php" class="ymd-side-link">
              <i class="fas fa-user-circle"></i>
              <span>الملف الشخصي - <?= e($current_user['fullname']) ?></span>
            </a>
            <a href="<?= SITE_ROOT ?>/dashboard.php" class="ymd-side-link">
              <i class="fas fa-gauge-high"></i>
              <span>لوحة المستخدم</span>
            </a>
            <?php if (in_array($current_user['role'], ['admin','super_admin'])): ?>
              <a href="<?= SITE_ROOT ?>/admin/index.php" class="ymd-side-link ymd-side-link--warning">
                <i class="fas fa-shield-halved"></i>
                <span>لوحة التحكم</span>
              </a>
            <?php endif; ?>
            <a href="<?= SITE_ROOT ?>/logout.php" class="ymd-side-link ymd-side-link--danger">
              <i class="fas fa-right-from-bracket"></i>
              <span>خروج</span>
            </a>
          <?php else: ?>
            <a href="<?= SITE_ROOT ?>/login.php" class="ymd-side-link">
              <i class="fas fa-right-to-bracket"></i>
              <span>دخول</span>
            </a>
            <a href="<?= SITE_ROOT ?>/register.php" class="ymd-side-link ymd-side-link--warning">
              <i class="fas fa-user-plus"></i>
              <span>تسجيل</span>
            </a>
          <?php endif; ?>
        </div>
        <div class="ymd-side-section">
          <div class="ymd-side-section__title">الأقسام الرئيسية</div>
          <a href="<?= SITE_ROOT ?>/" class="ymd-side-link <?= $is_home ? 'is-active' : '' ?>"><i class="fas fa-house-medical"></i><span>الرئيسية</span></a>
          <a href="<?= SITE_ROOT ?>/hospitals.php" class="ymd-side-link <?= active_link('hospitals')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-hospital"></i><span>المستشفيات</span></a>
          <a href="<?= SITE_ROOT ?>/doctors.php" class="ymd-side-link <?= active_link('doctors')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-user-doctor"></i><span>الأطباء</span></a>
          <a href="<?= SITE_ROOT ?>/specialties.php" class="ymd-side-link <?= active_link('specialties')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-stethoscope"></i><span>التخصصات</span></a>
          <a href="<?= SITE_ROOT ?>/pharmacies.php" class="ymd-side-link <?= active_link('pharmacies')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-prescription-bottle-medical"></i><span>الصيدليات</span></a>
          <a href="<?= SITE_ROOT ?>/pharmacy_orders.php" class="ymd-side-link ymd-side-link--success <?= active_link('pharmacy_orders')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-pills"></i><span>طلب دواء</span></a>
          <a href="<?= SITE_ROOT ?>/articles.php" class="ymd-side-link <?= active_link('articles')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-newspaper"></i><span>المقالات</span></a>
          <a href="<?= SITE_ROOT ?>/consultations.php" class="ymd-side-link <?= active_link('consultations')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-comments-medical"></i><span>الاستشارات الطبية</span></a>
        </div>
        <div class="ymd-side-section">
          <div class="ymd-side-section__title">خدمات سريعة</div>
          <a href="tel:199" class="ymd-side-link ymd-side-link--danger"><i class="fas fa-ambulance"></i><span>الإسعاف: 199</span></a>
          <a href="mailto:info@yemen-medical.com" class="ymd-side-link"><i class="fas fa-envelope"></i><span dir="ltr">info@yemen-medical.com</span></a>
          <a href="<?= SITE_ROOT ?>/map.php" class="ymd-side-link <?= active_link('map')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-map-location-dot"></i><span>الخريطة التفاعلية</span></a>
          <a href="<?= SITE_ROOT ?>/support.php" class="ymd-side-link <?= active_link('support')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-headset"></i><span>الدعم الفني</span></a>
          <a href="<?= SITE_ROOT ?>/emergency.php" class="ymd-side-link ymd-side-link--danger <?= active_link('emergency')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-truck-medical"></i><span>الطوارئ</span></a>
          <a href="<?= SITE_ROOT ?>/contact.php" class="ymd-side-link <?= active_link('contact')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-envelope-open-text"></i><span>اتصل بنا</span></a>
        </div>
        <div class="ymd-side-section">
          <div class="ymd-side-section__title">معلومات الموقع</div>
          <a href="<?= SITE_ROOT ?>/about.php" class="ymd-side-link <?= active_link('about')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-circle-info"></i><span>من نحن</span></a>
          <a href="<?= SITE_ROOT ?>/terms.php" class="ymd-side-link <?= active_link('terms')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-file-contract"></i><span>الشروط</span></a>
          <a href="<?= SITE_ROOT ?>/privacy.php" class="ymd-side-link <?= active_link('privacy')==='active-nav' ? 'is-active' : '' ?>"><i class="fas fa-shield-halved"></i><span>الخصوصية</span></a>
        </div>
      </nav>
    </aside>
<?php if (strpos($_SERVER['REQUEST_URI'], '/admin/') !== false): 
  // تسجيل الدخول إلى صفحة في الإدارة
  if ($current_user) {
    log_activity($current_user['id'], 'view_page', 'navigation', null, "زيارة صفحة: " . ($page_title ?? $_SERVER['REQUEST_URI']));
  }
?>
<div class="flex flex-col lg:flex-row min-h-screen">
  <?php require_once __DIR__ . '/admin_sidebar.php'; ?>
  <div class="flex-1 bg-gray-50">
<?php endif; ?>

<?php
$flashes = flash_get();

if ($flashes):
?>
<div class="container mx-auto px-4 mt-6">
  <?php foreach ($flashes as $f): ?>
    <div class="rounded-2xl p-4 mb-3 shadow-sm border <?= $f['type']==='error' ? 'bg-white dark:bg-slate-50 border-red-300 text-red-700 dark:border-red-400 dark:text-red-800' : 'bg-white dark:bg-slate-50 border-emerald-300 text-emerald-700 dark:border-emerald-400 dark:text-emerald-800' ?> flex items-center gap-3">
      <i class="fas <?= $f['type']==='error' ? 'fa-exclamation-circle text-red-500' : 'fa-check-circle text-emerald-500' ?> text-xl"></i>
      <span class="font-bold text-sm"><?= e($f['msg']) ?></span>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
