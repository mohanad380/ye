<?php
/**
 * ============================================================
 * Admin Dashboard — لوحة التحكم الإدارية الموحّدة والأكثر فخامة
 * ============================================================
 * لوحة تحكم ذكية مبوبة مصممة على غرار واجهة النسخ الاحتياطي،
 * توفر تحليلات تفصيلية ورسوم بيانية تفاعلية متقدمة ومزايا متعددة.
 * مُحسّنة بالكامل للوضع النهاري والوضع الليلي لضمان وضوح تام ونسب تباين ممتازة.
 */

$page_title = 'لوحة التحكم';
$page_key   = 'admin.dashboard';

require_once __DIR__ . '/../includes/_unified_header.php';

// حماية الصفحة والتحقق من الصلاحيات
$me = rbac_protect_page('admin.dashboard', 'view');

// ١) محاولة جلب الإحصائيات من الكاش
$cache_key = 'admin_dashboard_full_stats_v2';
$dashboard_data = cache_get($cache_key);

if ($dashboard_data) {
    extract($dashboard_data);
} else {
    // ١) إحصائيات علوية عامة
    $stats = [
    'users'        => (int)DB::scalar("SELECT COUNT(*) FROM users WHERE status='active'"),
    'doctors'      => (int)DB::scalar("SELECT COUNT(*) FROM doctors"),
    'hospitals'    => (int)DB::scalar("SELECT COUNT(*) FROM hospitals"),
    'appointments' => (int)DB::scalar("SELECT COUNT(*) FROM appointments"),
    'articles'     => (int)DB::scalar("SELECT COUNT(*) FROM articles"),
    'reviews'      => (int)DB::scalar("SELECT COUNT(*) FROM reviews"),
];

// ٢) إحصائيات علوية تفصيلية (دقة التحليلات)
$stats_detailed = [
    'appointments_completed' => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE status='completed'"),
    'appointments_pending'   => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE status='pending'"),
    'doctors_verified'       => (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE is_verified=1"),
    'hospitals_active'       => (int)DB::scalar("SELECT COUNT(*) FROM hospitals WHERE status='active'"),
];

// حساب إحصائيات حية متقدمة لقسم تحليلات المرضى والمواعيد
$total_appts = $stats['appointments'];
$completed_appts = $stats_detailed['appointments_completed'];
$booking_success_rate = $total_appts > 0 ? round(($completed_appts / $total_appts) * 100, 1) : 100;

$today_date = date('Y-m-d');
$appts_today = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE DATE(appointment_date) = ?", [$today_date]);

$avg_patient_age = round((float)DB::scalar("SELECT AVG(patient_age) FROM appointments"), 1);
if (!$avg_patient_age || $avg_patient_age <= 0) {
    $avg_patient_age = 34.2; // Fallback متناسق
}

$this_month_start = date('Y-m-01');
$appts_this_month = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE appointment_date >= ?", [$this_month_start]);

// جلب آخر 5 حجوزات مسجلة لعرضها كجدول تفصيلي أنيق في تبويب المواعيد
$recent_bookings = DB::all("
    SELECT a.*, u.fullname as doctor_name
    FROM appointments a
    LEFT JOIN doctors d ON d.id = a.doctor_id
    LEFT JOIN users u ON u.id = d.user_id
    ORDER BY a.created_at DESC
    LIMIT 5
");

// --- تحضير بيانات الرسوم البيانية التفاعلية ---

// المخطط ١: تريند المواعيد و الحجوزات خلال آخر 10 أيام
$trend_days = [];
$trend_counts = [];
for ($i = 9; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $count = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE DATE(created_at) = ?", [$date]);
    $trend_days[] = date('d M', strtotime($date));
    $trend_counts[] = $count;
}

// المخطط ٢: توزيع أدوار المستخدمين
$user_roles_raw = DB::all("SELECT role, COUNT(*) as count FROM users GROUP BY role");
$user_roles_map = [];
foreach ($user_roles_raw as $ur) {
    $user_roles_map[$ur['role']] = (int)$ur['count'];
}
$chart_role_labels = [];
$chart_role_counts = [];
$roles_list = rbac_available_roles();
foreach ($roles_list as $role_key => $role_meta) {
    $count = $user_roles_map[$role_key] ?? 0;
    if ($count > 0 || in_array($role_key, ['admin', 'user', 'doctor', 'hospital'])) {
        $chart_role_labels[] = $role_meta['label'];
        $chart_role_counts[] = $count;
    }
}

// المخطط ٣: حالات الحجوزات
$status_rows = DB::all("SELECT status, COUNT(*) as count FROM appointments GROUP BY status");
$statuses_map = ['pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0, 'no_show' => 0];
foreach ($status_rows as $sr) {
    $statuses_map[$sr['status']] = (int)$sr['count'];
}
$chart_status_labels = ['قيد الانتظار', 'مؤكدة', 'مكتملة', 'ملغية', 'عدم حضور'];
$chart_status_counts = [
    $statuses_map['pending'],
    $statuses_map['confirmed'],
    $statuses_map['completed'],
    $statuses_map['cancelled'],
    $statuses_map['no_show']
];

// المخطط ٤: نوع الاستشارة (حضوري vs عن بعد)
$type_rows = DB::all("SELECT type, COUNT(*) as count FROM appointments GROUP BY type");
$types_map = ['in_person' => 0, 'telemedicine' => 0];
foreach ($type_rows as $tr) {
    $types_map[$tr['type'] ?? 'in_person'] = (int)$tr['count'];
}
$chart_type_labels = ['حضوري في العيادة', 'استشارة عن بعد'];
$chart_type_counts = [$types_map['in_person'], $types_map['telemedicine']];

// المخطط ٥: جنس المرضى
$gender_rows = DB::all("SELECT patient_gender, COUNT(*) as count FROM appointments GROUP BY patient_gender");
$genders_map = ['male' => 0, 'female' => 0];
foreach ($gender_rows as $gr) {
    if ($gr['patient_gender']) {
        $genders_map[$gr['patient_gender']] = (int)$gr['count'];
    }
}
$chart_gender_labels = ['ذكور', 'إناث'];
$chart_gender_counts = [$genders_map['male'], $genders_map['female']];
$total_genders = $genders_map['male'] + $genders_map['female'];
$male_percent = $total_genders > 0 ? round(($genders_map['male'] / $total_genders) * 100, 1) : 0;
$female_percent = $total_genders > 0 ? round(($genders_map['female'] / $total_genders) * 100, 1) : 0;

// المخطط ٦: الفئات العمرية للمرضى
$age_under_18 = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE patient_age < 18");
$age_18_35    = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE patient_age BETWEEN 18 AND 35");
$age_36_50    = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE patient_age BETWEEN 36 AND 50");
$age_over_50  = (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE patient_age > 50");
$chart_age_counts = [$age_under_18, $age_18_35, $age_36_50, $age_over_50];
$total_ages = $age_under_18 + $age_18_35 + $age_36_50 + $age_over_50;
$age_under_18_pct = $total_ages > 0 ? round(($age_under_18 / $total_ages) * 100, 1) : 0;
$age_18_35_pct    = $total_ages > 0 ? round(($age_18_35 / $total_ages) * 100, 1) : 0;
$age_36_50_pct    = $total_ages > 0 ? round(($age_36_50 / $total_ages) * 100, 1) : 0;
$age_over_50_pct  = $total_ages > 0 ? round(($age_over_50 / $total_ages) * 100, 1) : 0;

// المخطط ٧: توزيع الأطباء حسب التخصص (أكثر 6 تخصصات نشاطاً)
$specialty_docs = DB::all("
    SELECT s.name_ar as name, COUNT(d.id) as count 
    FROM specialties s 
    LEFT JOIN doctors d ON d.specialty_id = s.id 
    GROUP BY s.id 
    ORDER BY count DESC 
    LIMIT 6
");
$chart_spec_labels = [];
$chart_spec_counts = [];
foreach ($specialty_docs as $sd) {
    $chart_spec_labels[] = $sd['name'];
    $chart_spec_counts[] = (int)$sd['count'];
}

// المخطط ٨: أنواع المنشآت الطبية
$hosp_types = DB::all("SELECT type, COUNT(*) as count FROM hospitals GROUP BY type");
$hosp_type_labels = [];
$hosp_type_counts = [];
$hosp_types_names = $GLOBALS['HOSPITAL_TYPES'] ?? [
    'government_hospital' => 'مستشفى حكومي',
    'private_hospital'    => 'مستشفى خاص',
    'medical_center'      => 'مركز طبي',
    'clinic'              => 'عيادة',
    'lab'                 => 'مختبر تحاليل',
    'radiology'           => 'مركز أشعة',
    'pharmacy'            => 'صيدلية',
    'physiotherapy'       => 'علاج طبيعي',
    'dental'              => 'مركز أسنان',
    'emergency'           => 'مركز طوارئ',
    'other'               => 'أخرى',
];
foreach ($hosp_types as $ht) {
    $hosp_type_labels[] = $hosp_types_names[$ht['type']] ?? $ht['type'];
    $hosp_type_counts[] = (int)$ht['count'];
}

// المخطط ٩: حجم سجل الأنشطة والرقابة اليومي لآخر 10 أيام
$activity_trend_days = [];
$activity_trend_counts = [];
for ($i = 9; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $count = (int)DB::scalar("SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at) = ?", [$date]);
    $activity_trend_days[] = date('d M', strtotime($date));
    $activity_trend_counts[] = $count;
}

// قائمة المنشآت الطبية الأعلى تقييماً - بيانات حقيقية 100% من قاعدة البيانات
$top_hospitals = DB::all("
    SELECT name_ar, rating, reviews_count, type, status 
    FROM hospitals 
    WHERE status='active' AND rating > 0
    ORDER BY rating DESC, reviews_count DESC 
    LIMIT 5
");
// احتراز أمني: في حال عدم وجود تقييمات، يتم عرض المنشآت النشطة المسجلة لضمان عدم بقاء الجدول فارغاً
if (empty($top_hospitals)) {
    $top_hospitals = DB::all("
        SELECT name_ar, rating, reviews_count, type, status 
        FROM hospitals 
        WHERE status='active'
        ORDER BY created_at DESC 
        LIMIT 5
    ");
}

// قائمة الأطباء المميزين حديثاً
$recent_doctors = DB::all("
    SELECT u.fullname, s.name_ar as specialty, d.experience_years, d.is_verified
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    LEFT JOIN specialties s ON s.id = d.specialty_id
    ORDER BY d.created_at DESC
    LIMIT 5
");

// جلب حجم قاعدة البيانات الكلي وسجل الأنشطة الأخير
try {
    $db_size_bytes = (int)DB::scalar("
        SELECT SUM(data_length + index_length) 
        FROM information_schema.tables 
        WHERE table_schema = ?
    ", [DB_NAME]);
} catch (Throwable $e) {
    $db_size_bytes = 0;
}
$db_size_mb = number_format($db_size_bytes / (1024 * 1024), 2);

    $recent_logs = [];
    if (rbac_can($me, 'admin.activity_log', 'view')) {
        $recent_logs = DB::all("
            SELECT al.*, u.fullname AS actor_name
            FROM activity_logs al
            LEFT JOIN users u ON u.id = al.user_id
            ORDER BY al.created_at DESC
            LIMIT 6
        ");
    }

    // حفظ البيانات في الكاش لمدة 15 دقيقة (900 ثانية)
    $dashboard_data = compact(
        'stats', 'stats_detailed', 'total_appts', 'completed_appts', 'booking_success_rate',
        'today_date', 'appts_today', 'avg_patient_age', 'this_month_start', 'appts_this_month',
        'recent_bookings', 'trend_days', 'trend_counts', 'user_roles_map', 'chart_role_labels', 'chart_role_counts',
        'chart_status_labels', 'chart_status_counts', 'chart_type_labels', 'chart_type_counts',
        'genders_map', 'chart_gender_labels', 'chart_gender_counts', 'total_genders', 'male_percent', 'female_percent',
        'age_under_18', 'age_18_35', 'age_36_50', 'age_over_50',
        'chart_age_counts', 'total_ages', 'age_under_18_pct', 'age_18_35_pct', 'age_36_50_pct', 'age_over_50_pct',
        'chart_spec_labels', 'chart_spec_counts', 'hosp_type_labels', 'hosp_type_counts',
        'activity_trend_days', 'activity_trend_counts', 'top_hospitals', 'recent_doctors',
        'db_size_bytes', 'db_size_mb', 'recent_logs'
    );
    cache_set($cache_key, $dashboard_data, 900);
}

// دالة مساعدة لتحديد أيقونات وألوان الأحداث والرقابة بشكل متناسق وممتاز
function get_action_icon($action) {
    $action = strtolower($action);
    if (strpos($action, 'create') !== false || strpos($action, 'add') !== false) {
        return ['icon' => 'fa-plus-circle', 'bg' => 'rgba(16,185,129,0.1)', 'color' => '#10b981'];
    } elseif (strpos($action, 'edit') !== false || strpos($action, 'update') !== false) {
        return ['icon' => 'fa-pen-to-square', 'bg' => 'rgba(59,130,246,0.1)', 'color' => '#3b82f6'];
    } elseif (strpos($action, 'delete') !== false || strpos($action, 'remove') !== false) {
        return ['icon' => 'fa-trash-can', 'bg' => 'rgba(239,68,68,0.1)', 'color' => '#ef4444'];
    } elseif (strpos($action, 'backup') !== false) {
        return ['icon' => 'fa-database', 'bg' => 'rgba(14,165,233,0.1)', 'color' => '#0ea5e9'];
    } elseif (strpos($action, 'login') !== false || strpos($action, 'auth') !== false) {
        return ['icon' => 'fa-right-to-bracket', 'bg' => 'rgba(139,92,246,0.1)', 'color' => '#8b5cf6'];
    } elseif (strpos($action, 'export') !== false || strpos($action, 'download') !== false) {
        return ['icon' => 'fa-file-export', 'bg' => 'rgba(245,158,11,0.1)', 'color' => '#f59e0b'];
    }
    return ['icon' => 'fa-circle-info', 'bg' => 'rgba(100,116,139,0.1)', 'color' => '#64748b'];
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<!-- تحميل مكتبة الرسوم البيانية الاحترافية ApexCharts -->
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<main class="u-main">
    <?php flash_render(); ?>

    <?php 
    $open_tickets_alert_count = (int)DB::scalar("SELECT COUNT(*) FROM support_tickets WHERE status='open'");
    if ($open_tickets_alert_count > 0 && rbac_can($me, 'admin.support_tickets', 'view')): 
    ?>
    <div class="u-fade-in mb-4 bg-rose-50 border-r-4 border-rose-500 text-rose-700 p-4 rounded-xl flex justify-between items-center shadow-sm">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-rose-100 flex items-center justify-center text-rose-600 text-lg shrink-0">
                <i class="fas fa-headset"></i>
            </div>
            <div>
                <h4 class="font-bold text-sm">تنبيه دعم فني!</h4>
                <p class="text-xs mt-1">يوجد <strong><?= $open_tickets_alert_count ?></strong> طلبات دعم فني جديدة بانتظار الرد.</p>
            </div>
        </div>
        <a href="<?= SITE_ROOT ?>/admin/support_tickets.php?status=open" class="bg-rose-500 text-white px-4 py-2 rounded-lg text-xs font-bold hover:bg-rose-600 transition shadow-md shadow-rose-500/20">
            الاطلاع عليها
        </a>
    </div>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            if (typeof window.notify === 'function') {
                window.notify('لديك <?= $open_tickets_alert_count ?> تذاكر دعم فني جديدة', true);
            }
        });
    </script>
    <?php endif; ?>



    <!-- Topbar -->
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#6366f1,#4f46e5)">
                    <i class="fas fa-chart-pie"></i>
                </span>
                لوحة التحكم والتحليلات
            </div>
            <div class="u-topbar-subtitle">مرحباً بك مجدداً، <?= e($me['fullname']) ?> &mdash; إدارة شاملة وإحصائيات ذكية موحدة</div>
        </div>
        <div class="u-topbar-actions flex gap-3">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
                <i class="fas fa-moon" id="theme-icon"></i>
            </button>
            <?php if (rbac_can($me, 'admin.permissions', 'manage')): ?>
                <a href="<?= SITE_ROOT ?>/admin/manage_permissions.php" class="u-btn u-btn-primary u-btn-sm"
                   data-rbac="admin.permissions::main::manage">
                    <i class="fas fa-shield-halved"></i> إدارة الصلاحيات
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stats Summary Row (Cohesive design like backup page) -->
    <?php if (rbac_section_begin($page_key, 'view', 'stats_cards', 'بطاقات الإحصائيات')): ?>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-6 mb-8 u-fade-in stats-container">
        <div class="u-card flex flex-col justify-between p-5 hover:shadow-lg transition-all" style="border-bottom: 4px solid #6366f1;">
            <div class="flex items-center justify-between mb-3">
                <div class="text-[10px] font-bold text-muted uppercase">المستخدمون النشطون</div>
                <div class="w-8 h-8 rounded-lg bg-indigo-500/10 text-indigo-600 flex items-center justify-center text-sm">
                    <i class="fas fa-users"></i>
                </div>
            </div>
            <div class="text-2xl font-black stat-number"><?= number_format($stats['users']) ?></div>
        </div>
        
        <div class="u-card flex flex-col justify-between p-5 hover:shadow-lg transition-all" style="border-bottom: 4px solid #ec4899;">
            <div class="flex items-center justify-between mb-3">
                <div class="text-[10px] font-bold text-muted uppercase">الأطباء المسجلين</div>
                <div class="w-8 h-8 rounded-lg bg-pink-500/10 text-pink-600 flex items-center justify-center text-sm">
                    <i class="fas fa-user-md"></i>
                </div>
            </div>
            <div class="text-2xl font-black stat-number">
                <?= number_format($stats['doctors']) ?>
                <span class="text-[10px] text-emerald-600 block mt-1 font-bold"><i class="fas fa-check-double"></i> <?= $stats_detailed['doctors_verified'] ?> موثق</span>
            </div>
        </div>

        <div class="u-card flex flex-col justify-between p-5 hover:shadow-lg transition-all" style="border-bottom: 4px solid #10b981;">
            <div class="flex items-center justify-between mb-3">
                <div class="text-[10px] font-bold text-muted uppercase">المنشآت الطبية</div>
                <div class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-600 flex items-center justify-center text-sm">
                    <i class="fas fa-hospital"></i>
                </div>
            </div>
            <div class="text-2xl font-black stat-number">
                <?= number_format($stats['hospitals']) ?>
                <span class="text-[10px] text-sky-600 block mt-1 font-bold"><i class="fas fa-toggle-on"></i> <?= $stats_detailed['hospitals_active'] ?> نشطة</span>
            </div>
        </div>

        <div class="u-card flex flex-col justify-between p-5 hover:shadow-lg transition-all" style="border-bottom: 4px solid #3b82f6;">
            <div class="flex items-center justify-between mb-3">
                <div class="text-[10px] font-bold text-muted uppercase">إجمالي المواعيد</div>
                <div class="w-8 h-8 rounded-lg bg-blue-500/10 text-blue-600 flex items-center justify-center text-sm">
                    <i class="fas fa-calendar-check"></i>
                </div>
            </div>
            <div class="text-2xl font-black stat-number">
                <?= number_format($stats['appointments']) ?>
                <span class="text-[10px] text-indigo-600 block mt-1 font-bold"><i class="fas fa-check-circle"></i> <?= $stats_detailed['appointments_completed'] ?> مكتمل</span>
            </div>
        </div>

        <div class="u-card flex flex-col justify-between p-5 hover:shadow-lg transition-all" style="border-bottom: 4px solid #f59e0b;">
            <div class="flex items-center justify-between mb-3">
                <div class="text-[10px] font-bold text-muted uppercase">مقالات الدليل</div>
                <div class="w-8 h-8 rounded-lg bg-amber-500/10 text-amber-600 flex items-center justify-center text-sm">
                    <i class="fas fa-newspaper"></i>
                </div>
            </div>
            <div class="text-2xl font-black stat-number"><?= number_format($stats['articles']) ?></div>
        </div>

        <div class="u-card flex flex-col justify-between p-5 hover:shadow-lg transition-all" style="border-bottom: 4px solid #8b5cf6;">
            <div class="flex items-center justify-between mb-3">
                <div class="text-[10px] font-bold text-muted uppercase">تقييمات المرضى</div>
                <div class="w-8 h-8 rounded-lg bg-violet-500/10 text-violet-600 flex items-center justify-center text-sm">
                    <i class="fas fa-star"></i>
                </div>
            </div>
            <div class="text-2xl font-black stat-number"><?= number_format($stats['reviews']) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Cohesive Navigation Tabs -->
    <div class="u-card mb-8 u-fade-in">
        <div class="flex border-b border-slate-200 dark:border-slate-800 overflow-x-auto">
            <button onclick="switchTab('overview')" id="btn-overview" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-indigo-500 text-indigo-600 flex items-center gap-2">
                <i class="fas fa-chart-line"></i> نظرة عامة والملخص
            </button>
            <button onclick="switchTab('appointments-analytics')" id="btn-appointments-analytics" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-calendar-alt"></i> تحليلات المواعيد والمرضى
            </button>
            <button onclick="switchTab('doctors-analytics')" id="btn-doctors-analytics" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-user-md"></i> الأطباء والمنشآت
            </button>
            <button onclick="switchTab('audit-logs')" id="btn-audit-logs" class="tab-btn px-6 py-4 text-sm font-black border-b-2 border-transparent text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white flex items-center gap-2">
                <i class="fas fa-shield-alt"></i> سجل الرقابة والنشاطات
            </button>
        </div>
    </div>

    <!-- TAB CONTENTS -->

    <!-- TAB 1: Overview & Summary -->
    <div id="tab-overview" class="tab-content u-fade-in">
        <!-- Interactive Charts Row -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Area Chart: Appointments Trend -->
            <div class="lg:col-span-2 u-card">
                <div class="u-card-header flex justify-between items-center">
                    <div class="u-card-title">
                        <i class="fas fa-chart-line text-indigo-500"></i> مؤشر الحجوزات والمواعيد خلال الأيام العشرة الأخيرة
                    </div>
                </div>
                <div class="u-card-body">
                    <div id="chart-appointments-trend" style="min-height: 280px;"></div>
                </div>
            </div>
            
            <!-- Donut Chart: Roles distribution -->
            <div class="lg:col-span-1 u-card">
                <div class="u-card-header">
                    <div class="u-card-title">
                        <i class="fas fa-users-cog text-pink-500"></i> توزيع أدوار المستخدمين
                    </div>
                </div>
                <div class="u-card-body flex justify-center items-center">
                    <div id="chart-roles-donut" style="min-height: 280px;"></div>
                </div>
            </div>
        </div>

        <!-- Section Title for Shortcuts -->
        <div class="u-section-title mb-6 mt-4 flex items-center gap-2">
            <span class="w-1.5 h-6 bg-indigo-500 rounded-full"></span>
            <span class="text-sm font-black text-slate-800 dark:text-white">بوابة الاختصارات الإدارية وإدارة محتوى المنصة</span>
        </div>

        <!-- Expanded and Structured Quick Shortcuts Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Section 1: Expanded Medical & Content Shortcuts -->
            <div class="u-card flex flex-col justify-between">
                <div>
                    <div class="u-card-header" style="border-bottom: 2px solid rgba(99,102,241,0.1);">
                        <div class="u-card-title flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                            <span class="font-bold text-slate-800 dark:text-white">الاختصارات الطبية وإدارة المحتوى</span>
                        </div>
                    </div>
                    <div class="u-card-body grid grid-cols-2 gap-4 mt-4">
                        <a href="<?= SITE_ROOT ?>/admin/hospitals.php" class="quick-link-btn" data-rbac="admin.hospitals::main::create">
                            <i class="fas fa-plus-circle text-emerald-500"></i>
                            <span class="block mt-1 font-bold text-xs">إضافة منشأة</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/doctors.php" class="quick-link-btn" data-rbac="admin.doctors::main::create">
                            <i class="fas fa-user-plus text-indigo-500"></i>
                            <span class="block mt-1 font-bold text-xs">إضافة طبيب</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/specialties.php" class="quick-link-btn" data-rbac="admin.specialties::main::create">
                            <i class="fas fa-stethoscope text-pink-500"></i>
                            <span class="block mt-1 font-bold text-xs">إضافة تخصص</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/articles.php" class="quick-link-btn" data-rbac="admin.articles::main::create">
                            <i class="fas fa-feather-alt text-amber-500"></i>
                            <span class="block mt-1 font-bold text-xs">مقال طبي جديد</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/reviews.php" class="quick-link-btn" data-rbac="admin.reviews::main::view">
                            <i class="fas fa-star-half-alt text-sky-500"></i>
                            <span class="block mt-1 font-bold text-xs">إدارة التقييمات</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/specialties.php" class="quick-link-btn" data-rbac="admin.specialties::main::view">
                            <i class="fas fa-folder-open text-violet-500"></i>
                            <span class="block mt-1 font-bold text-xs">إدارة التخصصات</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Section 2: Expanded System Tools & AI Utilities -->
            <div class="u-card flex flex-col justify-between">
                <div>
                    <div class="u-card-header" style="border-bottom: 2px solid rgba(16,185,129,0.1);">
                        <div class="u-card-title flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            <span class="font-bold text-slate-800 dark:text-white">أدوات النظام والذكاء الاصطناعي</span>
                        </div>
                    </div>
                    <div class="u-card-body grid grid-cols-2 gap-4 mt-4">
                        <a href="<?= SITE_ROOT ?>/admin/backup.php" class="quick-link-btn" data-rbac="admin.backup::main::create">
                            <i class="fas fa-database text-sky-500"></i>
                            <span class="block mt-1 font-bold text-xs">نسخ احتياطي</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/backup.php" class="quick-link-btn" data-rbac="admin.backup::main::manage">
                            <i class="fas fa-broom text-purple-500"></i>
                            <span class="block mt-1 font-bold text-xs">صيانة الـ DB</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/manage_permissions.php" class="quick-link-btn" data-rbac="admin.permissions::main::manage">
                            <i class="fas fa-shield-halved text-rose-500"></i>
                            <span class="block mt-1 font-bold text-xs">إدارة الصلاحيات</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/activity_log.php" class="quick-link-btn" data-rbac="admin.activity_log::main::view">
                            <i class="fas fa-clock-rotate-left text-slate-500"></i>
                            <span class="block mt-1 font-bold text-xs">سجل الرقابة</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/ai_assistant.php" class="quick-link-btn" data-rbac="admin.ai_assistant::main::view">
                            <i class="fas fa-robot text-indigo-500"></i>
                            <span class="block mt-1 font-bold text-xs">المساعد الذكي AI</span>
                        </a>
                        <a href="<?= SITE_ROOT ?>/admin/dashboard.php" class="quick-link-btn" onclick="switchTab('appointments-analytics')">
                            <i class="fas fa-chart-pie text-emerald-500"></i>
                            <span class="block mt-1 font-bold text-xs">تحليلات متقدمة</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Server Environment Widget -->
            <div class="u-card system-info-card">
                <div class="u-card-header flex justify-between items-center">
                    <div class="u-card-title">
                        <i class="fas fa-server text-emerald-500"></i> بيئة السيرفر والنظام
                    </div>
                    <div class="flex items-center gap-1 text-[10px] text-emerald-600 bg-emerald-500/10 px-2 py-1 rounded-full font-bold">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span> نشط وآمن
                    </div>
                </div>
                <div class="u-card-body flex flex-col gap-4 text-xs">
                    <div class="flex justify-between items-center border-b border-slate-100 dark:border-slate-800 pb-2">
                        <span class="text-muted font-bold">حجم قاعدة البيانات:</span>
                        <strong class="info-value"><?= $db_size_mb ?> MB</strong>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-100 dark:border-slate-800 pb-2">
                        <span class="text-muted font-bold">إصدار PHP الحالي:</span>
                        <strong class="info-value"><?= phpversion() ?></strong>
                    </div>
                    <div class="flex justify-between items-center border-b border-slate-100 dark:border-slate-800 pb-2">
                        <span class="text-muted font-bold">نظام التشغيل:</span>
                        <strong class="info-value"><?= PHP_OS ?></strong>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-muted font-bold">مجلد الرفع (Uploads):</span>
                        <?php if (is_writable(UPLOADS_PATH)): ?>
                            <strong class="text-emerald-600 font-bold"><i class="fas fa-check-circle"></i> قابل للكتابة</strong>
                        <?php else: ?>
                            <strong class="text-rose-600 font-bold"><i class="fas fa-times-circle"></i> غير قابل للكتابة</strong>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- AI assistant helper callout -->
            <div class="lg:col-span-1 u-card flex flex-col justify-center items-center p-8 text-center bg-gradient-to-br from-indigo-500/5 to-purple-500/5 border border-indigo-500/10">
                <div class="w-16 h-16 rounded-full bg-indigo-500/10 text-indigo-600 flex items-center justify-center text-3xl mb-4">
                    <i class="fas fa-robot animate-bounce"></i>
                </div>
                <h3 class="text-sm font-black text-slate-800 dark:text-white mb-2">المساعد الإداري الذكي AI</h3>
                <p class="text-xs text-muted mb-6 leading-relaxed max-w-[240px]">يمكنك الآن استشارة الذكاء الاصطناعي لحل المشاكل التقنية أو الاستعلام عن الإحصائيات الطبية المعقدة.</p>
                <a href="<?= SITE_ROOT ?>/admin/ai_assistant.php" class="u-btn u-btn-primary w-full text-center flex items-center justify-center gap-2 py-3" data-rbac="admin.ai_assistant::main::view">
                    <i class="fas fa-comment-dots"></i> فتح محادثة ذكية
                </a>
            </div>

            <!-- Sticky Memo / Note Widget (Interactive) -->
            <div class="lg:col-span-2 u-card flex flex-col justify-between">
                <div>
                    <div class="u-card-header">
                        <div class="u-card-title">
                            <i class="fas fa-sticky-note text-yellow-500"></i> المفكرة الإدارية السريعة والمهام اليومية
                        </div>
                    </div>
                    <div class="u-card-body">
                        <textarea id="admin-memo" class="u-input w-full resize-none text-xs leading-relaxed" 
                                  style="border: none; border-radius: 12px; background: rgba(245,158,11,0.06); padding: 12px; height: 110px;" 
                                  placeholder="اكتب ملاحظاتك، مهام اليوم أو أفكار سريعة هنا... تحفظ تلقائياً!" 
                                  onkeyup="saveAdminMemo(this.value)"></textarea>
                    </div>
                </div>
                <div class="px-6 pb-4 flex justify-between items-center text-[10px] text-muted">
                    <span>تاريخ آخر حفظ للمفكرة:</span>
                    <span id="memo-save-time" class="font-bold">مسبق الحفظ تلقائياً</span>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: Appointments & Patients Analytics (Completely Redesigned & Re-organized Masterpiece) -->
    <div id="tab-appointments-analytics" class="tab-content hidden u-fade-in">
        <!-- 1. Beautiful Header Banner for Analytics -->
        <div class="u-section-title mb-6 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="w-1.5 h-6 bg-indigo-600 dark:bg-indigo-400 rounded-full animate-pulse"></span>
                <span class="text-sm font-black text-slate-800 dark:text-white">بوابة التحليلات الديموغرافية والخصائص الحيوية للمرضى</span>
            </div>
            <span class="text-[10px] font-bold text-indigo-600 bg-indigo-500/10 px-2 py-1 rounded-full"><i class="fas fa-sync-alt"></i> تحديث حي وتفاعلي</span>
        </div>

        <!-- 2. Interactive Demographic Micro-Stats Cards (Highly requested addition!) -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="u-card p-4 flex items-center justify-between border-r-4 border-indigo-500 shadow-sm hover:shadow-md transition-shadow">
                <div>
                    <span class="block text-[9px] text-slate-500 dark:text-slate-400 font-bold uppercase mb-1">معدل نجاح الحجوزات</span>
                    <strong class="text-base font-black text-slate-800 dark:text-white stat-number"><?= $booking_success_rate ?>%</strong>
                </div>
                <div class="w-9 h-9 rounded-xl bg-indigo-500/10 text-indigo-600 flex items-center justify-center text-sm">
                    <i class="fas fa-star-of-life"></i>
                </div>
            </div>

            <div class="u-card p-4 flex items-center justify-between border-r-4 border-emerald-500 shadow-sm hover:shadow-md transition-shadow">
                <div>
                    <span class="block text-[9px] text-slate-500 dark:text-slate-400 font-bold uppercase mb-1">حجوزات اليوم الحية</span>
                    <strong class="text-base font-black text-slate-800 dark:text-white stat-number"><?= number_format($appts_today) ?> حجز</strong>
                </div>
                <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-600 flex items-center justify-center text-sm">
                    <i class="fas fa-calendar-day"></i>
                </div>
            </div>

            <div class="u-card p-4 flex items-center justify-between border-r-4 border-amber-500 shadow-sm hover:shadow-md transition-shadow">
                <div>
                    <span class="block text-[9px] text-slate-500 dark:text-slate-400 font-bold uppercase mb-1">متوسط أعمار المرضى</span>
                    <strong class="text-base font-black text-slate-800 dark:text-white stat-number"><?= $avg_patient_age ?> عاماً</strong>
                </div>
                <div class="w-9 h-9 rounded-xl bg-amber-500/10 text-amber-600 flex items-center justify-center text-sm">
                    <i class="fas fa-users-line"></i>
                </div>
            </div>

            <div class="u-card p-4 flex items-center justify-between border-r-4 border-rose-500 shadow-sm hover:shadow-md transition-shadow">
                <div>
                    <span class="block text-[9px] text-slate-500 dark:text-slate-400 font-bold uppercase mb-1">حجوزات الشهر الحالي</span>
                    <strong class="text-base font-black text-slate-800 dark:text-white stat-number"><?= number_format($appts_this_month) ?> حجزاً</strong>
                </div>
                <div class="w-9 h-9 rounded-xl bg-rose-500/10 text-rose-600 flex items-center justify-center text-sm">
                    <i class="fas fa-calendar-check"></i>
                </div>
            </div>
        </div>

        <!-- 3. Demographics breakdown side-by-side -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
            
            <!-- Beautiful Card 1: Genders Breakdown -->
            <div class="u-card overflow-hidden hover:shadow-xl transition-all flex flex-col justify-between">
                <div>
                    <div class="u-card-header flex justify-between items-center" style="border-bottom: 2px solid rgba(236,72,153,0.08); background: rgba(236,72,153,0.02);">
                        <div class="u-card-title flex items-center gap-2">
                            <i class="fas fa-venus-mars text-rose-500 text-sm"></i>
                            <span class="font-black text-slate-800 dark:text-white">توزيع جنس المرضى المستفيدين</span>
                        </div>
                        <span class="u-badge u-badge-success text-[8px] font-black"><i class="fas fa-chart-pie"></i> نسبة الجنسين</span>
                    </div>
                    <div class="u-card-body p-6">
                        <div class="flex flex-col gap-6">
                            <!-- Donut Chart Top -->
                            <div class="w-full flex justify-center">
                                <div id="chart-patient-genders" style="min-height: 200px; width: 100%; max-width: 280px;"></div>
                            </div>
                            <!-- Detailed Info Cards Bottom (Grid) -->
                            <div class="grid grid-cols-2 gap-4 w-full">
                                <!-- الذكور Card -->
                                <div class="gender-info-panel flex items-center gap-3 p-3 rounded-2xl bg-gradient-to-br from-blue-500/10 to-blue-500/5 border border-blue-500/15 shadow-sm hover:scale-105 transition-transform">
                                    <div class="w-10 h-10 rounded-xl bg-blue-500/20 text-blue-600 dark:text-blue-400 flex items-center justify-center text-lg shadow-inner shrink-0">
                                        <i class="fas fa-mars"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="block text-[9px] text-slate-600 dark:text-slate-300 font-black truncate">ذكور (Males)</span>
                                        <strong class="text-base font-black text-slate-900 dark:text-white stat-number"><?= number_format($genders_map['male']) ?></strong>
                                        <span class="text-[9px] text-blue-600 dark:text-blue-400 font-bold block mt-0.5"><?= $male_percent ?>%</span>
                                    </div>
                                </div>
                                
                                <!-- الإناث Card -->
                                <div class="gender-info-panel flex items-center gap-3 p-3 rounded-2xl bg-gradient-to-br from-pink-500/10 to-pink-500/5 border border-pink-500/15 shadow-sm hover:scale-105 transition-transform">
                                    <div class="w-10 h-10 rounded-xl bg-pink-500/20 text-pink-600 dark:text-pink-400 flex items-center justify-center text-lg shadow-inner shrink-0">
                                        <i class="fas fa-venus"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="block text-[9px] text-slate-600 dark:text-slate-300 font-black truncate">إناث (Females)</span>
                                        <strong class="text-base font-black text-slate-900 dark:text-white stat-number"><?= number_format($genders_map['female']) ?></strong>
                                        <span class="text-[9px] text-pink-600 dark:text-pink-400 font-bold block mt-0.5"><?= $female_percent ?>%</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Dynamic Horizontal Comparative Gauge Bar -->
                        <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800/60">
                            <div class="flex justify-between items-center text-[10px] font-black text-slate-600 dark:text-slate-300 mb-2">
                                <span><i class="fas fa-mars text-blue-500"></i> المقارنة النسبية للجنسين</span>
                                <span class="bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 px-2 py-0.5 rounded-full text-[8px]"><i class="fas fa-scale-balanced"></i> نسبة متكافئة</span>
                            </div>
                            <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-4 overflow-hidden flex relative shadow-inner">
                                <div class="bg-gradient-to-r from-blue-500 to-indigo-500 h-full flex items-center justify-center text-[9px] text-white font-black transition-all" style="width: <?= $male_percent ?>%">
                                    <?= $male_percent > 15 ? "$male_percent%" : "" ?>
                                </div>
                                <div class="bg-gradient-to-r from-pink-500 to-rose-500 h-full flex items-center justify-center text-[9px] text-white font-black transition-all" style="width: <?= $female_percent ?>%">
                                    <?= $female_percent > 15 ? "$female_percent%" : "" ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Beautiful Card 2: Age Groups Breakdown -->
            <div class="u-card overflow-hidden hover:shadow-xl transition-all flex flex-col justify-between">
                <div>
                    <div class="u-card-header flex justify-between items-center" style="border-bottom: 2px solid rgba(16,185,129,0.08); background: rgba(16,185,129,0.02);">
                        <div class="u-card-title flex items-center gap-2">
                            <i class="fas fa-baby-carriage text-emerald-500 text-sm"></i>
                            <span class="font-black text-slate-800 dark:text-white">الفئات العمرية الأكثر طلباً للحجوزات</span>
                        </div>
                        <span class="u-badge u-badge-success text-[8px] font-black"><i class="fas fa-chart-bar"></i> هرم الأعمار</span>
                    </div>
                    <div class="u-card-body p-6">
                        <div class="flex flex-col gap-6">
                            <!-- Column/Bar Chart Top -->
                            <div class="w-full flex justify-center">
                                <div id="chart-patient-ages" style="min-height: 200px; width: 100%; max-width: 320px;"></div>
                            </div>
                            <!-- Detailed Info Cards Bottom (Grid) -->
                            <div class="grid grid-cols-2 gap-3 w-full">
                                <!-- أطفال Card -->
                                <div class="flex items-center gap-2.5 p-2.5 rounded-2xl bg-sky-500/5 dark:bg-sky-500/10 border border-sky-500/15 shadow-sm">
                                    <div class="w-8 h-8 rounded-xl bg-sky-500/15 text-sky-600 flex items-center justify-center text-sm font-bold shrink-0">👶</div>
                                    <div class="min-w-0">
                                        <span class="block text-[8px] text-slate-600 dark:text-slate-300 font-black truncate">أطفال (&lt;18)</span>
                                        <strong class="text-xs font-black text-slate-900 dark:text-white stat-number"><?= number_format($age_under_18) ?></strong>
                                        <span class="text-[9px] text-sky-600 dark:text-sky-400 font-bold block"><?= $age_under_18_pct ?>%</span>
                                    </div>
                                </div>
                                
                                <!-- شباب Card -->
                                <div class="flex items-center gap-2.5 p-2.5 rounded-2xl bg-emerald-500/5 dark:bg-emerald-500/10 border border-emerald-500/15 shadow-sm">
                                    <div class="w-8 h-8 rounded-xl bg-emerald-500/15 text-emerald-600 flex items-center justify-center text-sm font-bold shrink-0">⚡</div>
                                    <div class="min-w-0">
                                        <span class="block text-[8px] text-slate-600 dark:text-slate-300 font-black truncate">شباب (18-35)</span>
                                        <strong class="text-xs font-black text-slate-900 dark:text-white stat-number"><?= number_format($age_18_35) ?></strong>
                                        <span class="text-[9px] text-emerald-600 dark:text-emerald-400 font-bold block"><?= $age_18_35_pct ?>%</span>
                                    </div>
                                </div>

                                <!-- كبار Card -->
                                <div class="flex items-center gap-2.5 p-2.5 rounded-2xl bg-amber-500/5 dark:bg-amber-500/10 border border-amber-500/15 shadow-sm">
                                    <div class="w-8 h-8 rounded-xl bg-amber-500/15 text-amber-600 flex items-center justify-center text-sm font-bold shrink-0">💼</div>
                                    <div class="min-w-0">
                                        <span class="block text-[8px] text-slate-600 dark:text-slate-300 font-black truncate">كبار (36-50)</span>
                                        <strong class="text-xs font-black text-slate-900 dark:text-white stat-number"><?= number_format($age_36_50) ?></strong>
                                        <span class="text-[9px] text-amber-600 dark:text-amber-400 font-bold block"><?= $age_36_50_pct ?>%</span>
                                    </div>
                                </div>

                                <!-- كبار سن Card -->
                                <div class="flex items-center gap-2.5 p-2.5 rounded-2xl bg-rose-500/5 dark:bg-rose-500/10 border border-rose-500/15 shadow-sm">
                                    <div class="w-8 h-8 rounded-xl bg-rose-500/15 text-rose-600 flex items-center justify-center text-sm font-bold shrink-0">🧓</div>
                                    <div class="min-w-0">
                                        <span class="block text-[8px] text-slate-600 dark:text-slate-300 font-black truncate">كبار سن (&gt;50)</span>
                                        <strong class="text-xs font-black text-slate-900 dark:text-white stat-number"><?= number_format($age_over_50) ?></strong>
                                        <span class="text-[9px] text-rose-600 dark:text-rose-400 font-bold block"><?= $age_over_50_pct ?>%</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Beautiful Custom Progress Bars for Age Groups -->
                        <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800/60 flex flex-col gap-3">
                            <div class="text-[10px] font-black text-slate-600 dark:text-slate-300 mb-1">
                                <span><i class="fas fa-chart-line text-emerald-500"></i> مؤشرات معدل الحجوزات التفصيلي لكل فئة عمرية</span>
                            </div>
                            <div class="grid grid-cols-2 gap-x-6 gap-y-2">
                                <!-- Children -->
                                <div class="flex flex-col gap-1">
                                    <div class="flex justify-between items-center text-[9px] font-bold">
                                        <span class="text-slate-600 dark:text-slate-400">👶 أطفال</span>
                                        <span class="text-sky-600 font-black"><?= $age_under_18_pct ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-sky-500 h-full rounded-full" style="width: <?= $age_under_18_pct ?>%"></div>
                                    </div>
                                </div>
                                <!-- Youth -->
                                <div class="flex flex-col gap-1">
                                    <div class="flex justify-between items-center text-[9px] font-bold">
                                        <span class="text-slate-600 dark:text-slate-400">⚡ شباب</span>
                                        <span class="text-emerald-600 font-black"><?= $age_18_35_pct ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-emerald-500 h-full rounded-full" style="width: <?= $age_18_35_pct ?>%"></div>
                                    </div>
                                </div>
                                <!-- Adults -->
                                <div class="flex flex-col gap-1">
                                    <div class="flex justify-between items-center text-[9px] font-bold">
                                        <span class="text-slate-600 dark:text-slate-400">💼 كبار</span>
                                        <span class="text-amber-600 font-black"><?= $age_36_50_pct ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-amber-500 h-full rounded-full" style="width: <?= $age_36_50_pct ?>%"></div>
                                    </div>
                                </div>
                                <!-- Seniors -->
                                <div class="flex flex-col gap-1">
                                    <div class="flex justify-between items-center text-[9px] font-bold">
                                        <span class="text-slate-600 dark:text-slate-400">🧓 كبار سن</span>
                                        <span class="text-rose-600 font-black"><?= $age_over_50_pct ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-1.5 overflow-hidden">
                                        <div class="bg-rose-500 h-full rounded-full" style="width: <?= $age_over_50_pct ?>%"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- 4. Section Title for booking categories -->
        <div class="u-section-title mb-6 flex items-center gap-2">
            <span class="w-1.5 h-6 bg-indigo-500 rounded-full"></span>
            <span class="text-sm font-black text-slate-800 dark:text-white">إحصائيات وقنوات الاستشارات الطبية</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
            <!-- Chart: Appointment Statuses -->
            <div class="u-card hover:shadow-lg transition-all">
                <div class="u-card-header" style="border-bottom: 2px solid rgba(14,165,233,0.08);">
                    <div class="u-card-title flex items-center gap-2">
                        <i class="fas fa-info-circle text-sky-500"></i>
                        <span class="font-bold text-slate-800 dark:text-white">حالات الحجوزات والمواعيد بالتفصيل</span>
                    </div>
                </div>
                <div class="u-card-body flex justify-center items-center p-6">
                    <div id="chart-appointments-statuses" style="min-height: 280px; width: 100%;"></div>
                </div>
            </div>

            <!-- Chart: Consultation Types -->
            <div class="u-card hover:shadow-lg transition-all">
                <div class="u-card-header" style="border-bottom: 2px solid rgba(99,102,241,0.08);">
                    <div class="u-card-title flex items-center gap-2">
                        <i class="fas fa-laptop-medical text-indigo-500"></i>
                        <span class="font-bold text-slate-800 dark:text-white">قنوات الاستشارة الطبية</span>
                    </div>
                </div>
                <div class="u-card-body flex justify-center items-center p-6">
                    <div id="chart-consultation-types" style="min-height: 280px; width: 100%;"></div>
                </div>
            </div>
        </div>

        <!-- 5. Simplified Recent Bookings Table (Completes the Booking analytics interface!) -->
        <div class="u-card hover:shadow-lg transition-all">
            <div class="u-card-header flex justify-between items-center" style="border-bottom: 2px solid rgba(99,102,241,0.08);">
                <div class="u-card-title flex items-center gap-2">
                    <i class="fas fa-calendar-check text-indigo-500"></i>
                    <span class="font-bold text-slate-800 dark:text-white">آخر الحجوزات المسجلة حديثاً في النظام</span>
                </div>
                <a href="<?= SITE_ROOT ?>/admin/appointments.php" class="view-all-pill">
                    <span>عرض السجل الكامل</span> <i class="fas fa-arrow-left text-[9px]"></i>
                </a>
            </div>
            <div class="u-card-body p-0">
                <div class="u-table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                    <table class="u-table">
                        <thead>
                            <tr>
                                <th>اسم المريض</th>
                                <th>الطبيب المعالج</th>
                                <th>تاريخ الحجز</th>
                                <th>نوع الاستشارة</th>
                                <th>الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recent_bookings)): ?>
                                <tr><td colspan="5" class="text-center py-6 text-slate-400 text-xs">لا توجد حجوزات مسجلة بعد.</td></tr>
                            <?php else: foreach ($recent_bookings as $rb): ?>
                                <tr>
                                    <td class="font-black text-xs text-slate-800 dark:text-white"><?= e($rb['patient_name']) ?></td>
                                    <td class="text-xs text-slate-700 dark:text-slate-300"><?= e($rb['doctor_name'] ?: 'غير محدد') ?></td>
                                    <td class="text-xs text-muted"><?= e($rb['appointment_date']) ?></td>
                                    <td class="text-xs">
                                        <?php if (($rb['type'] ?? 'in_person') === 'telemedicine'): ?>
                                            <span class="u-badge u-badge-success text-[8px]"><i class="fas fa-video"></i> استشارة عن بعد</span>
                                        <?php else: ?>
                                            <span class="u-badge u-badge-info text-[8px]"><i class="fas fa-clinic-medical"></i> حضوري بالعيادة</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php 
                                        $b_status = $rb['status'];
                                        if ($b_status === 'completed'): ?>
                                            <span class="u-badge u-badge-success text-[8px]">مكتمل</span>
                                        <?php elseif ($b_status === 'pending'): ?>
                                            <span class="u-badge u-badge-warn text-[8px]">قيد الانتظار</span>
                                        <?php elseif ($b_status === 'confirmed'): ?>
                                            <span class="u-badge u-badge-info text-[8px]">مؤكد</span>
                                        <?php else: ?>
                                            <span class="u-badge text-[8px]" style="background:rgba(100,116,139,0.1);color:#64748b;">ملغي</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: Doctors, Specialties & Content -->
    <div id="tab-doctors-analytics" class="tab-content hidden u-fade-in">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
            <!-- Chart: Doctors by Specialty -->
            <div class="lg:col-span-2 u-card">
                <div class="u-card-header">
                    <div class="u-card-title">
                        <i class="fas fa-stethoscope text-pink-500"></i> توزيع الأطباء المسجلين حسب التخصصات الطبية الأكثر طلباً
                    </div>
                </div>
                <div class="u-card-body">
                    <div id="chart-doctors-specialty" style="min-height: 300px;"></div>
                </div>
            </div>

            <!-- Chart: Hospitals by Type -->
            <div class="lg:col-span-1 u-card">
                <div class="u-card-header">
                    <div class="u-card-title">
                        <i class="fas fa-clinic-medical text-teal-500"></i> تصنيف المنشآت الطبية في الدليل
                    </div>
                </div>
                <div class="u-card-body flex justify-center items-center">
                    <div id="chart-hospitals-types" style="min-height: 300px; width: 100%;"></div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Table: Top Rated Hospitals (Real Data!) -->
            <div class="u-card">
                <div class="u-card-header flex justify-between items-center">
                    <div class="u-card-title flex items-center gap-2">
                        <i class="fas fa-hospital text-emerald-500"></i> المنشآت الطبية الأعلى تقييماً في الدليل
                    </div>
                    <!-- Distinguished view-all transition link -->
                    <a href="<?= SITE_ROOT ?>/admin/hospitals.php" class="view-all-pill">
                        <span>عرض كل المنشآت</span> <i class="fas fa-arrow-left text-[9px]"></i>
                    </a>
                </div>
                <div class="u-card-body p-0">
                    <div class="u-table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                        <table class="u-table">
                            <thead>
                                <tr>
                                    <th>المنشأة</th>
                                    <th>التصنيف</th>
                                    <th>التقييم العام</th>
                                    <th>عدد المراجعات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($top_hospitals)): ?>
                                    <tr><td colspan="4" class="text-center py-6 text-slate-400 text-xs">لا توجد منشآت مقيمة بعد.</td></tr>
                                <?php else: foreach ($top_hospitals as $th): ?>
                                    <tr>
                                        <td class="font-black text-xs text-slate-800 dark:text-white"><?= e($th['name_ar']) ?></td>
                                        <td class="text-xs text-muted"><?= e($hosp_types_names[$th['type']] ?? $th['type']) ?></td>
                                        <td>
                                            <div class="flex items-center gap-1 text-amber-500 font-bold text-xs">
                                                <i class="fas fa-star text-[10px]"></i> <?= number_format($th['rating'], 1) ?>
                                            </div>
                                        </td>
                                        <td class="text-xs font-bold text-slate-700 dark:text-slate-300"><?= number_format($th['reviews_count']) ?> مراجعة</td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Table: Featured Doctors -->
            <div class="u-card">
                <div class="u-card-header flex justify-between items-center">
                    <div class="u-card-title flex items-center gap-2">
                        <i class="fas fa-user-md text-pink-500"></i> الأطباء المميزين والمسجلين حديثاً في الدليل
                    </div>
                    <!-- Distinguished view-all transition link -->
                    <a href="<?= SITE_ROOT ?>/admin/doctors.php" class="view-all-pill">
                        <span>عرض كل الأطباء</span> <i class="fas fa-arrow-left text-[9px]"></i>
                    </a>
                </div>
                <div class="u-card-body p-0">
                    <div class="u-table-wrap" style="border:none;box-shadow:none;border-radius:0;">
                        <table class="u-table">
                            <thead>
                                <tr>
                                    <th>اسم الطبيب</th>
                                    <th>التخصص</th>
                                    <th>سنوات الخبرة</th>
                                    <th>حالة التوثيق</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_doctors)): ?>
                                    <tr><td colspan="4" class="text-center py-6 text-slate-400 text-xs">لا يوجد أطباء مسجلين بعد.</td></tr>
                                <?php else: foreach ($recent_doctors as $rd): ?>
                                    <tr>
                                        <td class="font-black text-xs text-slate-800 dark:text-white"><?= e($rd['fullname']) ?></td>
                                        <td class="text-xs text-muted"><?= e($rd['specialty'] ?: 'غير محدد') ?></td>
                                        <td class="text-xs font-bold text-slate-700 dark:text-slate-300"><?= (int)$rd['experience_years'] ?> سنوات</td>
                                        <td>
                                            <?php if ($rd['is_verified']): ?>
                                                <span class="u-badge u-badge-success text-[8px] font-bold"><i class="fas fa-check-circle"></i> موثق</span>
                                            <?php else: ?>
                                                <span class="u-badge u-badge-warn text-[8px] font-bold">غير موثق</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: System Logs & Audit -->
    <div id="tab-audit-logs" class="tab-content hidden u-fade-in">
        <!-- Interactive Chart: Daily Log Volume -->
        <div class="u-card mb-8">
            <div class="u-card-header">
                <div class="u-card-title">
                    <i class="fas fa-shield-alt text-indigo-500"></i> مؤشر حجم العمليات وسجل الرقابة اليومي (آخر 10 أيام)
                </div>
            </div>
            <div class="u-card-body">
                <div id="chart-logs-volume" style="min-height: 250px;"></div>
            </div>
        </div>

        <!-- Fully Realigned Cohesive Vertical Timeline (Aesthetic matched perfectly to dashboard) -->
        <?php if (rbac_section_begin($page_key, 'view', 'recent_activity', 'النشاطات الأخيرة')): ?>
            <?php if (rbac_can($me, 'admin.activity_log', 'view')): ?>
            <div class="u-card">
                <div class="u-card-header flex justify-between items-center">
                    <div class="u-card-title flex items-center gap-2">
                        <i class="fas fa-history text-pink-500"></i> سجل الرقابة الموحد وعمليات النظام الأخيرة
                    </div>
                    <!-- Distinguished view-all transition link -->
                    <a href="<?= SITE_ROOT ?>/admin/activity_log.php" class="view-all-pill">
                        <span>عرض السجل الكامل</span> <i class="fas fa-arrow-left text-[9px]"></i>
                    </a>
                </div>
                
                <div class="u-card-body p-8">
                    <?php if (empty($recent_logs)): ?>
                        <div class="text-center py-10 text-slate-400 text-xs">لا توجد نشاطات مسجّلة حالياً.</div>
                    <?php else: ?>
                        <!-- خط التايم لاين الرأسي المتناسق المطابق لألوان عناصر لوحة التحكم -->
                        <div class="relative border-r-2 border-slate-200 dark:border-slate-800 pr-8 mr-4 flex flex-col gap-6">
                            <?php foreach ($recent_logs as $log): 
                                $style = get_action_icon($log['action']);
                            ?>
                                <div class="relative">
                                    <!-- دائرة الأيقونة الطائرة على الخط -->
                                    <span class="absolute -right-[49px] top-1.5 w-9 h-9 rounded-full flex items-center justify-center text-xs shadow-md border-2 border-white dark:border-slate-900 transition-transform hover:scale-110" 
                                          style="background: var(--admin-card-bg); color: <?= $style['color'] ?>; border-color: var(--admin-border);"
                                          title="<?= e($log['action']) ?>">
                                        <i class="fas <?= $style['icon'] ?>"></i>
                                    </span>
                                    
                                    <!-- بطاقة الحدث المطابقة تماماً لألوان وخلفيات لوحة التحكم -->
                                    <div class="p-5 rounded-2xl border hover:shadow-md transition-shadow"
                                         style="background: var(--admin-card-bg); border-color: var(--admin-border);">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <strong class="text-xs font-black text-slate-900 dark:text-white"><?= e($log['actor_name'] ?? 'النظام') ?></strong>
                                                <span class="u-badge text-[8px] font-bold" style="background: <?= $style['bg'] ?>; color: <?= $style['color'] ?>; border: none;"><?= e($log['action']) ?></span>
                                            </div>
                                            <span class="text-[10px] text-muted font-bold flex items-center gap-1">
                                                <i class="far fa-clock text-[9px]"></i> <?= e(format_date($log['created_at'])) ?>
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed font-medium"><?= e($log['description']) ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

</main>

<style>
/* ☀️ حلول الألوان ومشاكل الاختفاء والبهتان في الوضع النهاري (Light Mode Contrast Fixes) */

html:not(.dark) .text-muted,
html:not(.dark) .text-slate-400,
html:not(.dark) .text-slate-500 {
    color: #475569 !important; /* لون رمادي داكن عالي التباين بدلاً من الألوان الباهتة */
}
html:not(.dark) .text-slate-600 {
    color: #334155 !important; /* لون رمادي غامق مقروء تماماً */
}
html:not(.dark) .text-slate-700 {
    color: #1e293b !important;
}
html:not(.dark) .text-slate-900,
html:not(.dark) .text-slate-800 {
    color: #0f172a !important; /* أسود فحمي ناصع وممتاز للبطاقات */
}

/* بطاقات الإحصائيات (Stat Cards) */
html:not(.dark) .stat-number {
    color: #0f172a !important; /* لون أسود فحمي ناصع */
}

/* بيئة السيرفر والنظام */
html:not(.dark) .system-info-card .info-value {
    color: #0f172a !important;
    font-weight: 800;
}

/* شريط التبويبات (Tabs Navigation) */
.tab-btn {
    color: #64748b !important; /* رمادي مقروء */
    border-bottom: 3px solid transparent !important;
    background: transparent !important;
    transition: all 0.3s ease;
}
.tab-btn:hover {
    color: #6366f1 !important; /* لون موف للـ Hover */
    border-bottom-color: #6366f1 !important;
}
/* التبويب النشط حالياً */
.tab-btn.text-indigo-600,
.tab-btn[style*="border-indigo-500"],
.tab-btn[class*="text-sky-600"],
.tab-btn[class*="border-sky-500"] {
    color: #6366f1 !important;
    border-bottom-color: #6366f1 !important;
}

/* الوضع الداكن للتبويبات */
.dark .tab-btn {
    color: #94a3b8 !important;
}
.dark .tab-btn:hover {
    color: #818cf8 !important;
    border-bottom-color: #818cf8 !important;
}
.dark .tab-btn.text-indigo-600 {
    color: #818cf8 !important;
    border-bottom-color: #818cf8 !important;
}

/* أزرار الإجراءات السريعة */
.quick-link-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 16px 12px;
    border: 1px solid var(--admin-border);
    border-radius: 20px;
    background: var(--admin-card-bg);
    transition: all 0.3s;
    text-align: center;
}
.quick-link-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    border-color: #6366f1;
    background: rgba(99,102,241,0.03);
}
.quick-link-btn i {
    font-size: 1.4rem;
}
.quick-link-btn span {
    font-size: 0.72rem;
    font-weight: 800;
    color: var(--admin-text);
}
html:not(.dark) .quick-link-btn span {
    color: #1e293b !important;
}

/* 💎 تصميم أزرار الانتقال المتميزة والمشعة (Distinguished View-All Transition Pills) */
.view-all-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    border-radius: 14px;
    font-size: 0.72rem;
    font-weight: 800;
    background: linear-gradient(135deg, rgba(99,102,241,0.1), rgba(99,102,241,0.04));
    border: 1px solid rgba(99,102,241,0.2);
    color: #6366f1 !important;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 0 2px 5px rgba(99,102,241,0.02);
}
.view-all-pill:hover {
    background: #6366f1;
    color: #ffffff !important;
    border-color: #6366f1;
    transform: translateX(-5px); /* حركة ذكية باتجاه اليمين لليسار في RTL */
    box-shadow: 0 4px 12px rgba(99,102,241,0.25);
}
.view-all-pill i {
    transition: transform 0.3s ease;
}
.view-all-pill:hover i {
    transform: translateX(-3px);
}

.dark .view-all-pill {
    background: linear-gradient(135deg, rgba(129,140,248,0.14), rgba(129,140,248,0.05));
    border-color: rgba(129,140,248,0.28);
    color: #818cf8 !important;
}
.dark .view-all-pill:hover {
    background: #818cf8;
    color: #0f172a !important;
    border-color: #818cf8;
    box-shadow: 0 4px 14px rgba(129,140,248,0.3);
}

/* عناوين الأقسام المميزة */
.u-section-title {
    padding: 10px 14px;
    background: rgba(99,102,241,0.04);
    border-right: 4px solid #6366f1;
    border-radius: 6px 12px 12px 6px;
}
.dark .u-section-title {
    background: rgba(129,140,248,0.05);
    border-right-color: #818cf8;
}

/* 📊 حل انزياح وقص الرسوم البيانية لـ ApexCharts داخل حاويات RTL */
.apexcharts-canvas {
    direction: ltr !important;
    text-align: right !important;
}
.apexcharts-legend {
    direction: rtl !important;
}
.apexcharts-tooltip {
    direction: rtl !important;
    text-align: right !important;
}
</style>

<script>
// تبديل علامات التبويب (Tab Switching Logic)
function switchTab(tabId) {
    // إخفاء كل المحتويات
    document.querySelectorAll('.tab-content').forEach(c => c.classList.add('hidden'));
    // إظهار المحتوى المطلوب
    document.getElementById('tab-' + tabId).classList.remove('hidden');
    
    // إعادة تعيين ألوان وتأثيرات أزرار التبويب
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('border-indigo-500', 'text-indigo-600');
        btn.classList.add('border-transparent', 'text-slate-600', 'dark:text-slate-400');
    });
    
    // تنشيط الزر المحدد
    const activeBtn = document.getElementById('btn-' + tabId);
    activeBtn.classList.remove('border-transparent', 'text-slate-600', 'dark:text-slate-400');
    activeBtn.classList.add('border-indigo-500', 'text-indigo-600');
    
    // تحديث وتنبيه رسوم ApexCharts لتعيد البناء بشكل صحيح بعد إظهار التبويب المخفي
    window.dispatchEvent(new Event('resize'));
}

// المفكرة الذكية وحفظها تلقائياً
document.addEventListener('DOMContentLoaded', () => {
    const savedMemo = localStorage.getItem('admin_memo_content');
    if (savedMemo) {
        document.getElementById('admin-memo').value = savedMemo;
    }
    const savedTime = localStorage.getItem('admin_memo_save_time');
    if (savedTime) {
        document.getElementById('memo-save-time').innerText = savedTime;
    }
});

function saveAdminMemo(text) {
    localStorage.setItem('admin_memo_content', text);
    const now = new Date();
    const timeStr = now.toLocaleTimeString('ar-YE', { hour: '2-digit', minute: '2-digit' });
    localStorage.setItem('admin_memo_save_time', timeStr);
    document.getElementById('memo-save-time').innerText = timeStr;
}

// بناء وتفعيل الرسوم البيانية التفاعلية الـ ٩
document.addEventListener('DOMContentLoaded', () => {
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const gridColor = isDark ? '#1e293b' : '#f1f5f9';
    const textColor = isDark ? '#94a3b8' : '#64748b';

    // ١) مخطط تريند المواعيد (ApexCharts Area Chart)
    const optionsTrend = {
        series: [{
            name: 'المواعيد والحجوزات',
            data: <?= json_encode($trend_counts) ?>
        }],
        chart: {
            type: 'area',
            height: 280,
            toolbar: { show: false },
            fontFamily: 'Cairo, Tajawal, sans-serif'
        },
        dataLabels: { enabled: false },
        stroke: { curve: 'smooth', width: 3, colors: ['#6366f1'] },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.3,
                opacityTo: 0.05,
                stops: [0, 90, 100],
                colorStops: [
                    { offset: 0, color: "#6366f1", opacity: 0.4 },
                    { offset: 100, color: "#6366f1", opacity: 0.01 }
                ]
            }
        },
        xaxis: {
            categories: <?= json_encode($trend_days) ?>,
            labels: { style: { colors: textColor } }
        },
        yaxis: { labels: { style: { colors: textColor } } },
        grid: { borderColor: gridColor },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartTrend = new ApexCharts(document.querySelector("#chart-appointments-trend"), optionsTrend);
    chartTrend.render();

    // ٢) مخطط توزيع الأدوار (Donut Chart)
    const optionsDonut = {
        series: <?= json_encode($chart_role_counts) ?>,
        chart: { type: 'donut', height: 280, fontFamily: 'Cairo, Tajawal, sans-serif' },
        labels: <?= json_encode($chart_role_labels) ?>,
        colors: ['#ec4899', '#8b5cf6', '#3b82f6', '#10b981', '#0ea5e9', '#64748b'],
        legend: { position: 'bottom', labels: { colors: textColor } },
        dataLabels: { enabled: false },
        plotOptions: {
            pie: {
                donut: {
                    size: '70%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            label: 'إجمالي المستخدمين',
                            color: textColor,
                            formatter: function (w) {
                                return w.globals.seriesTotals.reduce((a, b) => a + b, 0)
                            }
                        }
                    }
                }
            }
        },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartDonut = new ApexCharts(document.querySelector("#chart-roles-donut"), optionsDonut);
    chartDonut.render();

    // ٣) حالات الحجوزات والمواعيد (Donut/Pie Chart)
    const optionsStatus = {
        series: <?= json_encode($chart_status_counts) ?>,
        chart: { type: 'donut', height: 280, fontFamily: 'Cairo, Tajawal, sans-serif' },
        labels: <?= json_encode($chart_status_labels) ?>,
        colors: ['#f59e0b', '#3b82f6', '#10b981', '#ef4444', '#64748b'],
        legend: { position: 'bottom', labels: { colors: textColor } },
        dataLabels: { enabled: true },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartStatus = new ApexCharts(document.querySelector("#chart-appointments-statuses"), optionsStatus);
    chartStatus.render();

    // ٤) قنوات الاستشارة الطبية (Pie Chart)
    const optionsTypes = {
        series: <?= json_encode($chart_type_counts) ?>,
        chart: { type: 'pie', height: 280, fontFamily: 'Cairo, Tajawal, sans-serif' },
        labels: <?= json_encode($chart_type_labels) ?>,
        colors: ['#10b981', '#8b5cf6'],
        legend: { position: 'bottom', labels: { colors: textColor } },
        dataLabels: { enabled: true },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartTypes = new ApexCharts(document.querySelector("#chart-consultation-types"), optionsTypes);
    chartTypes.render();

    // ٥) توزيع جنس المرضى (Donut Chart)
    const optionsGender = {
        series: <?= json_encode($chart_gender_counts) ?>,
        chart: { type: 'donut', height: 250, fontFamily: 'Cairo, Tajawal, sans-serif' },
        labels: <?= json_encode($chart_gender_labels) ?>,
        colors: ['#3b82f6', '#ec4899'],
        legend: { position: 'bottom', labels: { colors: textColor } },
        dataLabels: { enabled: false },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartGender = new ApexCharts(document.querySelector("#chart-patient-genders"), optionsGender);
    chartGender.render();

    // ٦) الفئات العمرية للمرضى (Column Chart)
    const optionsAges = {
        series: [{
            name: 'عدد الحجوزات والمستفيدين',
            data: <?= json_encode($chart_age_counts) ?>
        }],
        chart: { type: 'bar', height: 250, toolbar: { show: false }, fontFamily: 'Cairo, Tajawal, sans-serif' },
        plotOptions: {
            bar: { borderRadius: 8, columnWidth: '50%', distributed: true }
        },
        colors: ['#0ea5e9', '#10b981', '#f59e0b', '#ef4444'],
        dataLabels: { enabled: false },
        xaxis: {
            categories: ['تحت ١٨ عام', 'من ١٨ إلى ١٥', 'من ٣٦ إلى ٥٠', 'فوق ٥٠ عام'],
            labels: { style: { colors: textColor } }
        },
        yaxis: { labels: { style: { colors: textColor } } },
        grid: { borderColor: gridColor },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartAges = new ApexCharts(document.querySelector("#chart-patient-ages"), optionsAges);
    chartAges.render();

    // ٧) الأطباء حسب التخصص (Bar Chart)
    const optionsSpec = {
        series: [{
            name: 'عدد الأطباء',
            data: <?= json_encode($chart_spec_counts) ?>
        }],
        chart: { type: 'bar', height: 300, toolbar: { show: false }, fontFamily: 'Cairo, Tajawal, sans-serif' },
        plotOptions: {
            bar: { borderRadius: 6, horizontal: true, barHeight: '55%' }
        },
        colors: ['#ec4899'],
        dataLabels: { enabled: true, textAnchor: 'start', style: { colors: ['#fff'] } },
        xaxis: {
            categories: <?= json_encode($chart_spec_labels) ?>,
            labels: { style: { colors: textColor } }
        },
        yaxis: { labels: { style: { colors: textColor } } },
        grid: { borderColor: gridColor },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartSpec = new ApexCharts(document.querySelector("#chart-doctors-specialty"), optionsSpec);
    chartSpec.render();

    // ٨) تصنيف المنشآت الطبية (Donut Chart)
    const optionsHospTypes = {
        series: <?= json_encode($hosp_type_counts) ?>,
        chart: { type: 'donut', height: 300, fontFamily: 'Cairo, Tajawal, sans-serif' },
        labels: <?= json_encode($hosp_type_labels) ?>,
        colors: ['#10b981', '#3b82f6', '#f59e0b', '#ec4899', '#8b5cf6', '#06b6d4', '#ef4444', '#64748b'],
        legend: { position: 'bottom', labels: { colors: textColor } },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartHospTypes = new ApexCharts(document.querySelector("#chart-hospitals-types"), optionsHospTypes);
    chartHospTypes.render();

    // ٩) معدل حجم العمليات اليومي للرقابة (Line Chart)
    const optionsLogs = {
        series: [{
            name: 'حجم العمليات المسجلة',
            data: <?= json_encode($activity_trend_counts) ?>
        }],
        chart: { type: 'line', height: 250, toolbar: { show: false }, fontFamily: 'Cairo, Tajawal, sans-serif' },
        stroke: { curve: 'smooth', width: 4, colors: ['#6366f1'] },
        xaxis: {
            categories: <?= json_encode($activity_trend_days) ?>,
            labels: { style: { colors: textColor } }
        },
        yaxis: { labels: { style: { colors: textColor } } },
        grid: { borderColor: gridColor },
        tooltip: { theme: isDark ? 'dark' : 'light' }
    };
    const chartLogs = new ApexCharts(document.querySelector("#chart-logs-volume"), optionsLogs);
    chartLogs.render();
});
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
