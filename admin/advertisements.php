<?php
/**
 * ============================================================
 * لوحة إدارة مساحات الإعلانات وبنرات الدعاية (Advertisements Panel)
 * ============================================================
 */

$page_title = 'إدارة مساحات الإعلانات';
$page_key   = 'admin.advertisements';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/permissions_middleware.php';
require_once __DIR__ . '/../includes/services_loader.php';
$page_extra_head = '<link rel="stylesheet" href="' . SITE_ROOT . '/assets/css/admin-ops-polish.css">';

// فرض الأمان
$me = rbac_protect_page();

$success_msg = null;
$error_msg = null;

// 1) معالجة إضافة إعلان يدوي جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_ad'])) {
    rbac_enforce($page_key, 'create');
    if (!csrf_check()) {
        $error_msg = 'رمز الحماية CSRF غير صالح.';
    } else {
        $title = trim(param('title'));
        $ad_type = trim(param('ad_type'));
        $link_url = trim(param('link_url'));
        $doctor_id = param('doctor_id') ? (int)param('doctor_id') : null;
        $hospital_id = param('hospital_id') ? (int)param('hospital_id') : null;
        $start_date = trim(param('start_date'));
        $end_date = trim(param('end_date'));
        
        // رفع الصورة المرفقة بالبنر الإعلاني
        $image_path = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $image_path = upload_file($_FILES['image'], 'advertisements');
        }

        if (empty($title) || empty($ad_type) || empty($link_url) || empty($image_path)) {
            $error_msg = 'يرجى ملء كافة الحقول ورفع صورة الإعلان بشكل صحيح.';
        } else {
            try {
                require_once __DIR__ . '/../includes/services/AdService.php';
                $done = AdService::createAd($title, $ad_type, $image_path, $link_url, $doctor_id, $hospital_id, $start_date, $end_date);
                if ($done) {
                    $success_msg = "تم إنشاء مساحة الإعلان '{$title}' وهي قيد الانتظار للاعتماد.";
                    log_activity($me['id'], 'create_advertisement', 'advertisement', null, "إضافة إعلان بنر جديد: $title");
                } else {
                    $error_msg = "فشل إنشاء مساحة الإعلان.";
                }
            } catch (Throwable $e) {
                $error_msg = "فشل المعالجة: " . $e->getMessage();
            }
        }
    }
}

// 2) اعتماد أو إيقاف الإعلانات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && param('action') === 'status' && param('ad_id') && param('to')) {
    rbac_enforce($page_key, 'edit');
    if (!csrf_check()) {
        $error_msg = 'رمز الحماية CSRF غير صالح.';
    } else {
        $ad_id = (int)param('ad_id');
        $to = trim(param('to'));
        if (in_array($to, ['active', 'paused', 'expired'])) {
            try {
                DB::exec("UPDATE advertisements SET status = ? WHERE id = ?", [$to, $ad_id]);
                $success_msg = "تم تحديث حالة الإعلان الإدارية بنجاح.";
                log_activity($me['id'], 'update_advertisement_status', 'advertisement', $ad_id, "تغيير حالة الإعلان إلى $to");
            } catch (Throwable $e) {
                $error_msg = "فشل التحديث: " . $e->getMessage();
            }
        }
    }
}

// 3) حذف إعلان
if ($_SERVER['REQUEST_METHOD'] === 'POST' && param('action') === 'delete' && param('ad_id')) {
    rbac_enforce($page_key, 'delete');
    if (!csrf_check()) {
        $error_msg = 'رمز الحماية CSRF غير صالح.';
    } else {
        $ad_id = (int)param('ad_id');
        try {
            DB::exec("DELETE FROM advertisements WHERE id = ?", [$ad_id]);
            $success_msg = "تم حذف مساحة الإعلان بنجاح.";
            log_activity($me['id'], 'delete_advertisement', 'advertisement', $ad_id);
        } catch (Throwable $e) {
            $error_msg = "فشل الحذف: " . $e->getMessage();
        }
    }
}

// 4) تحديث (تعديل) إعلان
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_ad'])) {
    rbac_enforce($page_key, 'edit');
    if (!csrf_check()) {
        $error_msg = 'رمز الحماية CSRF غير صالح.';
    } else {
        $edit_id = (int)param('edit_id');
        $title = trim(param('title'));
        $ad_type = trim(param('ad_type'));
        $link_url = trim(param('link_url'));
        $doctor_id = param('doctor_id') ? (int)param('doctor_id') : null;
        $hospital_id = param('hospital_id') ? (int)param('hospital_id') : null;
        $start_date = trim(param('start_date'));
        $end_date = trim(param('end_date'));
        
        $update_fields = "title=?, ad_type=?, link_url=?, doctor_id=?, hospital_id=?, start_date=?, end_date=?";
        $update_params = [$title, $ad_type, $link_url, $doctor_id, $hospital_id, $start_date, $end_date];
        
        // رفع صورة جديدة إن وُجدت
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $image_path = upload_file($_FILES['image'], 'advertisements');
            if ($image_path) {
                $update_fields .= ", image_path=?";
                $update_params[] = $image_path;
            }
        }
        
        $update_params[] = $edit_id;
        try {
            DB::exec("UPDATE advertisements SET {$update_fields} WHERE id = ?", $update_params);
            $success_msg = "تم تحديث بيانات الإعلان بنجاح.";
            log_activity($me['id'], 'update_advertisement', 'advertisement', $edit_id, "تعديل إعلان: $title");
        } catch (Throwable $e) {
            $error_msg = "فشل التحديث: " . $e->getMessage();
        }
    }
}

// فلترة وبحث Server-side
$q = trim($_GET['q'] ?? '');
$filter_status = trim($_GET['f_status'] ?? 'all');
$filter_type = trim($_GET['f_type'] ?? 'all');
$filter_date = trim($_GET['f_date'] ?? 'all');

$where_clauses = ["1=1"];
$params = [];

if ($q !== '') {
    $where_clauses[] = "(a.title LIKE ? OR d.fullname_ar LIKE ? OR h.name_ar LIKE ?)";
    $q_like = "%{$q}%";
    $params = array_merge($params, [$q_like, $q_like, $q_like]);
}
if ($filter_status !== 'all') {
    $where_clauses[] = "a.status = ?";
    $params[] = $filter_status;
}
if ($filter_type !== 'all') {
    $where_clauses[] = "a.ad_type = ?";
    $params[] = $filter_type;
}
if ($filter_date === 'today') {
    $where_clauses[] = "DATE(a.created_at) = CURDATE()";
} elseif ($filter_date === 'week') {
    $where_clauses[] = "a.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
} elseif ($filter_date === 'month') {
    $where_clauses[] = "a.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
}

$where_sql = implode(" AND ", $where_clauses);

// Pagination
$page = max(1, (int)($_GET['p'] ?? 1));
$limit = (int)($_GET['limit'] ?? 15);
if (!in_array($limit, [10, 15, 25, 50, 100])) $limit = 15;
$offset = ($page - 1) * $limit;
$total_ads = (int)DB::scalar("SELECT COUNT(*) FROM advertisements a LEFT JOIN doctors d ON a.doctor_id = d.id LEFT JOIN hospitals h ON a.hospital_id = h.id WHERE {$where_sql}", $params);
$total_pages = max(1, (int)ceil($total_ads / $limit));

// جلب الإعلانات مع الفلترة والتصفح
$ads = DB::all(
    "SELECT a.*, d.fullname_ar as doctor_name, h.name_ar as hospital_name 
     FROM advertisements a 
     LEFT JOIN doctors d ON a.doctor_id = d.id 
     LEFT JOIN hospitals h ON a.hospital_id = h.id 
     WHERE {$where_sql}
     ORDER BY a.id DESC
     LIMIT {$limit} OFFSET {$offset}",
     $params
);

// إحصائيات سريعة للتحليلات الإعلانية
$analytics = [
    'active_ads' => (int)DB::scalar("SELECT COUNT(*) FROM advertisements WHERE status = 'active'"),
    'impressions' => (int)DB::scalar("SELECT SUM(impressions_count) FROM advertisements"),
    'clicks' => (int)DB::scalar("SELECT SUM(clicks_count) FROM advertisements"),
];
$ctr = $analytics['impressions'] > 0 ? round(($analytics['clicks'] / $analytics['impressions']) * 100, 2) : 0;
$estimated_profit = $analytics['clicks'] * 0.05; // 0.05 دولار لكل نقرة

require_once __DIR__ . '/../includes/_unified_header.php';
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main ops-scope">
    
    <!-- Unified Topbar -->
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#f43f5e,#ec4899)">
                    <i class="fas fa-rectangle-ad"></i>
                </span>
                إدارة مساحات الإعلانات
            </div>
            <div class="u-topbar-subtitle">تحكم في مساحات الدعاية المميزة المخصصة للأطباء والمستشفيات، وتابع المشاهدات ونسب النقر والأرباح</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
                <i class="fas fa-moon" id="theme-icon"></i>
            </button>
            <button onclick="openExportModal('adsTable', 'سجل_الإعلانات', 'advertisements')" class="u-btn u-btn-secondary u-btn-sm" data-rbac="admin.advertisements::main::export">
                <i class="fas fa-file-export"></i> تصدير
            </button>
            <button onclick="toggleModal('modalAddAd')" class="u-btn u-btn-primary u-btn-sm" data-rbac="admin.advertisements::main::create">
                <i class="fas fa-plus"></i> إعلان بنر جديد
            </button>
        </div>
    </div>

        <?php if ($success_msg): ?>
            <div class="bg-emerald-50 dark:bg-emerald-950/20 text-emerald-700 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-900 rounded-2xl p-4 mb-6 flex items-center gap-3 text-xs font-bold shadow-sm">
                <i class="fas fa-circle-check text-lg"></i>
                <span><?= e($success_msg) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error_msg): ?>
            <div class="bg-rose-50 dark:bg-rose-950/20 text-rose-700 dark:text-rose-400 border border-rose-100 dark:border-rose-900 rounded-2xl p-4 mb-6 flex items-center gap-3 text-xs font-bold shadow-sm">
                <i class="fas fa-triangle-exclamation text-lg"></i>
                <span><?= e($error_msg) ?></span>
            </div>
        <?php endif; ?>

        <!-- Quick Analytics Grid -->
        <div class="ops-stats-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8 u-fade-in">
            <div class="u-card border border-slate-200/60 dark:border-slate-300 shadow-sm hover:shadow-lg transition-all duration-300 p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-rose-500/10 text-rose-600 dark:text-rose-400 flex items-center justify-center text-xl shrink-0">
                    <i class="fas fa-bullhorn"></i>
                </div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إعلانات نشطة</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= $analytics['active_ads'] ?></div>
                </div>
            </div>
            
            <div class="u-card border border-slate-200/60 dark:border-slate-300 shadow-sm hover:shadow-lg transition-all duration-300 p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-xl shrink-0">
                    <i class="fas fa-eye"></i>
                </div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">المشاهدات (Impressions)</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($analytics['impressions']) ?></div>
                </div>
            </div>
            
            <div class="u-card border border-slate-200/60 dark:border-slate-300 shadow-sm hover:shadow-lg transition-all duration-300 p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xl shrink-0">
                    <i class="fas fa-mouse-pointer"></i>
                </div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">النقرات (Clicks)</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($analytics['clicks']) ?></div>
                </div>
            </div>
            
            <div class="u-card border border-slate-200/60 dark:border-slate-300 shadow-sm hover:shadow-lg transition-all duration-300 p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center text-xl shrink-0">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">CTR والأرباح</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white">
                        <?= $ctr ?>% <span class="text-[11px] text-emerald-600 dark:text-emerald-400 font-black relative -top-1">($<?= number_format($estimated_profit, 1) ?>)</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- شريط الفلترة والبحث المتقدم (Premium) -->
        <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
            <form method="GET" id="filterFormAds" class="flex-1 flex flex-col md:flex-row gap-2">
                <div class="relative flex-1">
                    <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                        <i class="fas fa-search"></i>
                    </div>
                    <input type="text" name="q" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-rose-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث بعنوان الإعلان أو اسم المعلن..." value="<?= e($q) ?>">
                </div>
                
                <div class="w-full md:w-36 relative">
                    <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                        <i class="fas fa-signal"></i>
                    </div>
                    <select name="f_status" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-rose-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                        <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>كل الحالات</option>
                        <option value="active" <?= $filter_status === 'active' ? 'selected' : '' ?>>نشط</option>
                        <option value="pending" <?= $filter_status === 'pending' ? 'selected' : '' ?>>قيد الانتظار</option>
                        <option value="paused" <?= $filter_status === 'paused' ? 'selected' : '' ?>>متوقف مؤقتاً</option>
                        <option value="expired" <?= $filter_status === 'expired' ? 'selected' : '' ?>>منتهي</option>
                    </select>
                </div>

                <div class="w-full md:w-36 relative">
                    <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                        <i class="fas fa-layer-group"></i>
                    </div>
                    <select name="f_type" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-rose-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                        <option value="all" <?= $filter_type === 'all' ? 'selected' : '' ?>>كل المواضع</option>
                        <option value="banner" <?= $filter_type === 'banner' ? 'selected' : '' ?>>بنر أفقي</option>
                        <option value="sidebar" <?= $filter_type === 'sidebar' ? 'selected' : '' ?>>بنر جانبي</option>
                        <option value="popup" <?= $filter_type === 'popup' ? 'selected' : '' ?>>إعلان منبثق</option>
                    </select>
                </div>

                <div class="w-full md:w-36 relative">
                    <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <select name="f_date" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-rose-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                        <option value="all" <?= $filter_date === 'all' ? 'selected' : '' ?>>أي وقت</option>
                        <option value="today" <?= $filter_date === 'today' ? 'selected' : '' ?>>اليوم</option>
                        <option value="week" <?= $filter_date === 'week' ? 'selected' : '' ?>>آخر 7 أيام</option>
                        <option value="month" <?= $filter_date === 'month' ? 'selected' : '' ?>>آخر 30 يوم</option>
                    </select>
                </div>

                <div class="w-full md:w-32 relative">
                    <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                        <i class="fas fa-list-ol"></i>
                    </div>
                    <select name="limit" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-rose-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                        <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 سجلات</option>
                        <option value="15" <?= $limit == 15 ? 'selected' : '' ?>>15 سجل</option>
                        <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 سجل</option>
                        <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 سجل</option>
                        <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 سجل</option>
                    </select>
                </div>

                <button type="submit" class="bg-gradient-to-r from-rose-500 to-pink-500 hover:from-rose-600 hover:to-pink-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                    <i class="fas fa-filter"></i>
                    <span>تصفية</span>
                </button>
                <?php if ($q || $filter_status !== 'all' || $filter_type !== 'all' || $filter_date !== 'all' || $limit != 15): ?>
                    <a href="<?= SITE_ROOT ?>/admin/advertisements.php" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                        <i class="fas fa-undo"></i>
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Ads Log -->
        <div class="u-card border border-slate-200/60 dark:border-slate-300 shadow-sm hover:shadow-lg transition-all duration-300 u-mb-6 u-fade-in overflow-hidden">
            <div class="ops-section-head">
                <div>
                    <div class="ops-section-title"><i class="fas fa-bullhorn text-rose-500"></i> سجل كافة إعلانات ومساحات المنصة</div>
                    <div class="ops-section-note">متابعة الأداء والحالة مع تصدير جاهز ومطابق لنظام المشاركة.</div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="ops-chip"><i class="fas fa-chart-line"></i> CTR <?= $ctr ?>%</span>
                    <span class="text-[9px] font-bold text-rose-600 bg-rose-50 px-2.5 py-1 rounded-md border border-rose-100 dark:bg-rose-950/20 dark:border-rose-900/50"><i class="fas fa-bullhorn mr-1"></i> إجمالي: <?= number_format($total_ads) ?> إعلان</span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="ops-table" id="adsTable">
                    <thead>
                        <tr class="bg-slate-50/80 dark:bg-slate-50/80 border-b border-slate-200 dark:border-slate-300 text-slate-600 dark:text-slate-400 font-bold">
                            <th class="p-4 whitespace-nowrap">البنر والمعلن</th>
                            <th class="p-4 whitespace-nowrap">الموضع</th>
                            <th class="p-4 whitespace-nowrap">المشاهدات</th>
                            <th class="p-4 whitespace-nowrap">النقرات</th>
                            <th class="p-4 whitespace-nowrap">CTR</th>
                            <th class="p-4 whitespace-nowrap">الحالة</th>
                            <th class="p-4 text-center">التحكم الإداري</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/50">
                        <?php foreach ($ads as $ad): 
                            $ad_ctr = $ad['impressions_count'] > 0 ? round(($ad['clicks_count'] / $ad['impressions_count']) * 100, 2) : 0;
                            
                            $status_bg = 'bg-slate-100 text-slate-600 dark:bg-slate-100 dark:text-slate-600';
                            if ($ad['status'] === 'active') $status_bg = 'u-badge-success';
                            elseif ($ad['status'] === 'paused') $status_bg = 'u-badge-warning';
                            elseif ($ad['status'] === 'expired') $status_bg = 'u-badge-danger';
                        ?>
                            <tr data-filter-row data-status="<?= e($ad['status']) ?>" data-type="<?= e($ad['ad_type']) ?>">
                                <td class="p-4 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <div class="w-16 h-10 rounded-lg overflow-hidden border border-slate-200/80 dark:border-slate-300 bg-slate-100 dark:bg-slate-50 flex-shrink-0 group relative shadow-sm cursor-crosshair">
                                            <img src="<?= SITE_ROOT . e($ad['image_path']) ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300">
                                            <div class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition-all flex items-center justify-center">
                                                <i class="fas fa-search-plus text-white opacity-0 group-hover:opacity-100 transition-opacity"></i>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="font-black text-slate-900 dark:text-slate-800 block text-sm"><?= e($ad['title']) ?></span>
                                            <span class="text-[10px] text-slate-500 font-bold block mt-0.5">
                                                المعلن: <?= $ad['doctor_name'] ? ('طبيب: ' . e($ad['doctor_name'])) : ($ad['hospital_name'] ? ('منشأة: ' . e($ad['hospital_name'])) : 'دعاية خارجية') ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="p-4 whitespace-nowrap"><span class="bg-indigo-50 dark:bg-indigo-50 text-indigo-700 dark:text-indigo-700 border border-indigo-100 px-2 py-1 rounded font-black uppercase text-[9px] tracking-wider"><?= e($ad['ad_type']) ?></span></td>
                                <td class="p-4 whitespace-nowrap font-black text-slate-800"><?= number_format($ad['impressions_count']) ?></td>
                                <td class="p-4 whitespace-nowrap font-black text-slate-800"><?= number_format($ad['clicks_count']) ?></td>
                                <td class="p-4 whitespace-nowrap font-black text-emerald-600 bg-emerald-50/50 rounded-lg"><?= $ad_ctr ?>%</td>
                                <td class="p-4 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-md font-black text-[9px] <?= $status_bg ?> u-badge shadow-sm"><?= status_label($ad['status']) ?></span>
                                </td>
                                <td class="p-4 text-center whitespace-nowrap">
                                    <div class="flex gap-1 justify-center items-center flex-nowrap">
                                        <?php if ($ad['status'] === 'pending' || $ad['status'] === 'paused'): ?>
                                            <form action="" method="POST" class="inline m-0 p-0" style="display:inline-block;">
                                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="status">
                                                <input type="hidden" name="ad_id" value="<?= $ad['id'] ?>">
                                                <input type="hidden" name="to" value="active">
                                                <button type="submit" class="text-emerald-600 hover:text-emerald-700 font-bold px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-100 hover:bg-emerald-100 transition-colors text-[10px] cursor-pointer" data-rbac="admin.advertisements::main::edit"><i class="fas fa-play"></i> تشغيل</button>
                                            </form>
                                        <?php elseif ($ad['status'] === 'active'): ?>
                                            <form action="" method="POST" class="inline m-0 p-0" style="display:inline-block;">
                                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="status">
                                                <input type="hidden" name="ad_id" value="<?= $ad['id'] ?>">
                                                <input type="hidden" name="to" value="paused">
                                                <button type="submit" class="text-amber-600 hover:text-amber-700 font-bold px-2 py-1 rounded-lg bg-amber-50 border border-amber-100 hover:bg-amber-100 transition-colors text-[10px] cursor-pointer" data-rbac="admin.advertisements::main::edit"><i class="fas fa-pause"></i> إيقاف</button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <button onclick='openEditAdModal(<?= json_encode($ad, JSON_HEX_APOS|JSON_HEX_QUOT) ?>)' class="text-blue-600 hover:text-blue-700 font-bold px-2 py-1 rounded-lg bg-blue-50 border border-blue-100 hover:bg-blue-100 transition-colors text-[10px]" data-rbac="admin.advertisements::main::edit"><i class="fas fa-pen"></i> تعديل</button>
                                        
                                        <form action="" method="POST" class="inline m-0 p-0" style="display:inline-block;" onsubmit="return confirm('هل أنت متأكد من رغبتك في حذف مساحة الإعلان نهائياً؟')">
                                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="ad_id" value="<?= $ad['id'] ?>">
                                            <button type="submit" class="text-rose-600 hover:text-rose-700 font-bold px-2 py-1 rounded-lg bg-rose-50 border border-rose-100 hover:bg-rose-100 transition-colors text-[10px] cursor-pointer" data-rbac="admin.advertisements::main::delete"><i class="fas fa-trash"></i> حذف</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($ads)): ?>
                            <tr>
                                <td colspan="9" class="p-8 text-center text-slate-500 font-bold">لا توجد إعلانات مسجلة</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="flex items-center justify-between px-6 py-4 border-t border-slate-100 dark:border-slate-800/50 bg-slate-50/50 dark:bg-slate-50/50">
                <div class="text-[10px] font-bold text-slate-500">
                    عرض <?= $offset + 1 ?> - <?= min($offset + $limit, $total_ads) ?> من <?= number_format($total_ads) ?> إعلان
                </div>
                <div class="flex items-center gap-1">
                    <?php if ($page > 1): ?>
                        <a href="?p=<?= $page - 1 ?>&q=<?= urlencode($q) ?>&f_status=<?= urlencode($filter_status) ?>&f_type=<?= urlencode($filter_type) ?>&f_date=<?= urlencode($filter_date) ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 text-[10px] font-bold transition-colors"><i class="fas fa-chevron-right"></i></a>
                    <?php endif; ?>
                    <?php
                    $start_p = max(1, $page - 2);
                    $end_p = min($total_pages, $page + 2);
                    for ($i = $start_p; $i <= $end_p; $i++): ?>
                        <a href="?p=<?= $i ?>&q=<?= urlencode($q) ?>&f_status=<?= urlencode($filter_status) ?>&f_type=<?= urlencode($filter_type) ?>&f_date=<?= urlencode($filter_date) ?>" class="px-3 py-1.5 rounded-lg text-[10px] font-bold transition-colors <?= $i === $page ? 'bg-gradient-to-r from-rose-500 to-pink-500 text-white shadow-md' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $total_pages): ?>
                        <a href="?p=<?= $page + 1 ?>&q=<?= urlencode($q) ?>&f_status=<?= urlencode($filter_status) ?>&f_type=<?= urlencode($filter_type) ?>&f_date=<?= urlencode($filter_date) ?>" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 text-[10px] font-bold transition-colors"><i class="fas fa-chevron-left"></i></a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

    </main>

<!-- Modal: Add Ad -->
<div id="modalAddAd" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-start justify-center p-4 pt-[5vh] overflow-y-auto hidden">
    <div class="bg-white dark:bg-slate-50 rounded-2xl w-full max-w-lg p-6 shadow-2xl border border-slate-200/80 dark:border-slate-700/80 my-8">
        <div class="flex justify-between items-center pb-4 border-b border-slate-100 dark:border-slate-700/50">
            <h3 class="font-black text-sm text-slate-800 dark:text-slate-100 flex items-center gap-2"><span class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-500 flex items-center justify-center"><i class="fas fa-plus"></i></span> إنشاء بنر إعلاني جديد</h3>
            <button onclick="toggleModal('modalAddAd')" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-750 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="space-y-4 pt-4">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <div class="space-y-1">
                <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">عنوان الحملة الدعاية</label>
                <input type="text" name="title" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">موضع مساحة الإعلان</label>
                    <select name="ad_type" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all">
                        <option value="banner">بنر أفقي (Banner)</option>
                        <option value="sidebar">بنر جانبي (Sidebar)</option>
                        <option value="popup">إعلان منبثق (Popup)</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">صورة البنر (المرفق)</label>
                    <input type="file" name="image" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2 px-3 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none" required>
                </div>
            </div>
            <div class="space-y-1">
                <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">رابط التوجيه (عند النقر)</label>
                <input type="url" name="link_url" placeholder="https://example.com" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">معرف الطبيب المعلن (اختياري)</label>
                    <input type="number" name="doctor_id" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">معرف المنشأة المعلنة (اختياري)</label>
                    <input type="number" name="hospital_id" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">تاريخ البدء</label>
                    <input type="date" name="start_date" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all" required>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">تاريخ الانتهاء</label>
                    <input type="date" name="end_date" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-rose-500/30 focus:border-rose-300 transition-all" required>
                </div>
            </div>
            <button type="submit" name="add_ad" class="w-full py-3 bg-gradient-to-r from-rose-500 to-pink-500 hover:from-rose-600 hover:to-pink-600 text-white rounded-xl text-xs font-black shadow-lg shadow-rose-500/20 transition-all">إنشاء وحفظ الحملة الإعلانية بالمنصة</button>
        </form>
    </div>
</div>

<!-- Modal: Edit Ad -->
<div id="modalEditAd" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-start justify-center p-4 pt-[5vh] overflow-y-auto hidden">
    <div class="bg-white dark:bg-slate-50 rounded-2xl w-full max-w-lg p-6 shadow-2xl border border-slate-200/80 dark:border-slate-700/80 my-8">
        <div class="flex justify-between items-center pb-4 border-b border-slate-100 dark:border-slate-700/50">
            <h3 class="font-black text-sm text-slate-800 dark:text-slate-100 flex items-center gap-2"><span class="w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-950/40 text-blue-500 flex items-center justify-center"><i class="fas fa-pen"></i></span> تعديل بيانات الإعلان</h3>
            <button onclick="toggleModal('modalEditAd')" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-750 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors"><i class="fas fa-xmark"></i></button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" class="space-y-4 pt-4">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="edit_id" id="edit_ad_id">
            <div class="space-y-1">
                <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">عنوان الحملة الدعاية</label>
                <input type="text" name="title" id="edit_ad_title" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">موضع مساحة الإعلان</label>
                    <select name="ad_type" id="edit_ad_type" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all">
                        <option value="banner">بنر أفقي (Banner)</option>
                        <option value="sidebar">بنر جانبي (Sidebar)</option>
                        <option value="popup">إعلان منبثق (Popup)</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">صورة بديلة (اختياري)</label>
                    <input type="file" name="image" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2 px-3 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none">
                </div>
            </div>
            <div class="space-y-1">
                <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">رابط التوجيه (عند النقر)</label>
                <input type="url" name="link_url" id="edit_ad_link" placeholder="https://example.com" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">معرف الطبيب المعلن (اختياري)</label>
                    <input type="number" name="doctor_id" id="edit_ad_doctor" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all">
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">معرف المنشأة المعلنة (اختياري)</label>
                    <input type="number" name="hospital_id" id="edit_ad_hospital" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">تاريخ البدء</label>
                    <input type="date" name="start_date" id="edit_ad_start" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all" required>
                </div>
                <div class="space-y-1">
                    <label class="text-[10px] font-bold text-slate-500 dark:text-slate-400">تاريخ الانتهاء</label>
                    <input type="date" name="end_date" id="edit_ad_end" class="w-full bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl py-2.5 px-4 text-xs font-bold text-slate-700 dark:text-slate-200 outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-300 transition-all" required>
                </div>
            </div>
            <button type="submit" name="edit_ad" class="w-full py-3 bg-gradient-to-r from-blue-500 to-indigo-500 hover:from-blue-600 hover:to-indigo-600 text-white rounded-xl text-xs font-black shadow-lg shadow-blue-500/20 transition-all">حفظ التعديلات على الإعلان</button>
        </form>
    </div>
</div>

<script>
function toggleModal(id) {
    const modal = document.getElementById(id);
    modal.classList.toggle('hidden');
}

function openEditAdModal(ad) {
    if (!ad) return;
    document.getElementById('edit_ad_id').value = ad.id || '';
    document.getElementById('edit_ad_title').value = ad.title || '';
    document.getElementById('edit_ad_type').value = ad.ad_type || 'banner';
    document.getElementById('edit_ad_link').value = ad.link_url || '';
    document.getElementById('edit_ad_doctor').value = ad.doctor_id || '';
    document.getElementById('edit_ad_hospital').value = ad.hospital_id || '';
    document.getElementById('edit_ad_start').value = ad.start_date || '';
    document.getElementById('edit_ad_end').value = ad.end_date || '';
    toggleModal('modalEditAd');
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
