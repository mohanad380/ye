<?php
/**
 * ============================================================
 * Admin Appointments Page — إدارة المواعيد المحجوزة
 * ============================================================
 */

$page_title = 'إدارة المواعيد';
$page_key   = 'admin.appointments';
$page_extra_head = '<link rel="stylesheet" href="' . (defined('SITE_ROOT') ? SITE_ROOT : '/11') . '/assets/css/admin-ops-polish.css">';

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة
$me = rbac_protect_page($page_key, 'view');

// ----- AJAX تحديث الحالة -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {
    rbac_enforce($page_key, 'edit');
    $id = (int)$_POST['id'];
    $status = $_POST['status'] ?? '';
    if (in_array($status, ['pending','confirmed','completed','cancelled','no_show'])) {
        $old_appt = DB::row("SELECT * FROM appointments WHERE id=?", [$id]);
        DB::exec("UPDATE appointments SET status=? WHERE id=?", [$status, $id]);
        log_activity($me['id'], 'appointment_status', 'appointments', $id, "تغيير حالة الموعد إلى $status");
        
        if ($old_appt && $old_appt['status'] !== $status && !empty($old_appt['user_id'])) {
            require_once __DIR__ . '/../includes/services_loader.php';
            $status_labels = [
                'pending' => 'قيد الانتظار',
                'confirmed' => 'مؤكد',
                'completed' => 'مكتمل',
                'cancelled' => 'ملغي',
                'no_show' => 'لم يحضر'
            ];
            $status_name = $status_labels[$status] ?? $status;
            NotificationService::sendInApp(
                (int)$old_appt['user_id'],
                'تحديث حالة الحجز',
                "تم تغيير حالة حجزك إلى: {$status_name}",
                '/user_appointments.php',
                'fa-calendar-check',
                'appointment_update'
            );
        }
        
        if (isset($_POST['ajax']) && $_POST['ajax'] === '1') {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => true, 'message' => 'تم تحديث حالة الموعد بنجاح', 'new_status' => $status]);
            exit;
        }
        
        flash_set('success', 'تم تحديث حالة الموعد بنجاح');
    }
}

$q = trim($_GET['q'] ?? '');
$filter_status = trim($_GET['status'] ?? 'all');
$filter_type = trim($_GET['type'] ?? 'all');
$limit = max(5, min(200, (int)($_GET['limit'] ?? 10)));
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $limit;

$where_clauses = ["1=1"];
$params = [];

if ($q !== '') {
    $where_clauses[] = "(a.patient_name LIKE ? OR a.patient_phone LIKE ? OR d.fullname_ar LIKE ? OR u.fullname LIKE ?)";
    $q_like = "%{$q}%";
    $params = array_merge($params, [$q_like, $q_like, $q_like, $q_like]);
}
if ($filter_status !== 'all') {
    $where_clauses[] = "a.status = ?";
    $params[] = $filter_status;
}
if ($filter_type !== 'all') {
    $where_clauses[] = "a.type = ?";
    $params[] = $filter_type;
}

$where_sql = implode(" AND ", $where_clauses);

// إجمالي السجلات المطابقة للتصفية
$total_records = (int)DB::scalar("
    SELECT COUNT(*)
    FROM appointments a
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN doctors d ON a.doctor_id = d.id
    WHERE {$where_sql}
", $params);

$pages = max(1, (int)ceil($total_records / $limit));

$appts = DB::all("
    SELECT a.*, u.fullname as user_name, u.avatar as user_avatar, d.fullname_ar as doctor_name, d.image as doctor_image
    FROM appointments a
    LEFT JOIN users u ON a.user_id = u.id
    LEFT JOIN doctors d ON a.doctor_id = d.id
    WHERE {$where_sql}
    ORDER BY a.created_at DESC LIMIT {$limit} OFFSET {$offset}
", $params);

// إحصائيات سريعة
$stats = [
    'total' => (int)DB::scalar("SELECT COUNT(*) FROM appointments"),
    'pending' => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE status='pending'"),
    'confirmed' => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE status='confirmed'"),
    'completed' => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE status='completed'"),
    'cancelled' => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE status='cancelled'"),
    'today' => (int)DB::scalar("SELECT COUNT(*) FROM appointments WHERE appointment_date=CURDATE()")
];

$status_labels = [
    'pending' => 'قيد الانتظار',
    'confirmed' => 'مؤكد',
    'completed' => 'مكتمل',
    'cancelled' => 'ملغي',
    'no_show' => 'لم يحضر'
];
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main ops-scope">
    <?php flash_render(); ?>

    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#3b82f6,#06b6d4)">
                    <i class="fas fa-calendar-check"></i>
                </span>
                إدارة المواعيد
            </div>
            <div class="u-topbar-subtitle">متابعة طلبات الحجز المباشرة وتأكيدها وتحديث حالاتها</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع"><i class="fas fa-moon" id="theme-icon"></i></button>
            <button onclick="openExportModal('apptsTable', 'سجل_المواعيد', 'appointments')" class="u-btn u-btn-secondary u-btn-sm" data-rbac="admin.appointments::main::export">
                <i class="fas fa-file-export"></i> تصدير
            </button>
        </div>
    </div>

    <!-- Quick Stats Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-8 u-fade-in">
        <div class="u-card overflow-hidden bg-white dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700/50">
            <div class="u-card-body p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-blue-500/10 text-blue-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-calendar-check"></i></div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي المواعيد</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['total']) ?></div>
                </div>
            </div>
        </div>
        
        <div class="u-card overflow-hidden bg-white dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700/50">
            <div class="u-card-body p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-clock"></i></div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">قيد الانتظار</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['pending']) ?></div>
                </div>
            </div>
        </div>
        
        <div class="u-card overflow-hidden bg-white dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700/50">
            <div class="u-card-body p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-check-double"></i></div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">مكتملة بنجاح</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['completed']) ?></div>
                </div>
            </div>
        </div>
        
        <div class="u-card overflow-hidden bg-white dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700/50">
            <div class="u-card-body p-5 flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-teal-500/10 text-teal-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-calendar-day"></i></div>
                <div>
                    <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">مواعيد اليوم</div>
                    <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['today']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- شريط الفلترة والبحث - تصميم متوافق مع صفحة محادثات المساعد الذكي وبحدود مبهجة ليست سوداء -->
    <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
        <form method="GET" id="filterForm" class="flex-1 flex flex-col md:flex-row gap-2">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-search"></i>
                </div>
                <input type="text" name="q" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث باسم المريض أو الطبيب أو رقم الهاتف..." value="<?= e($q) ?>">
            </div>
            
            <div class="w-full md:w-40 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-circle-info"></i>
                </div>
                <select name="status" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>كل الحالات</option>
                    <option value="pending" <?= $filter_status === 'pending' ? 'selected' : '' ?>>قيد الانتظار</option>
                    <option value="confirmed" <?= $filter_status === 'confirmed' ? 'selected' : '' ?>>مؤكد</option>
                    <option value="completed" <?= $filter_status === 'completed' ? 'selected' : '' ?>>مكتمل</option>
                    <option value="cancelled" <?= $filter_status === 'cancelled' ? 'selected' : '' ?>>ملغي</option>
                    <option value="no_show" <?= $filter_status === 'no_show' ? 'selected' : '' ?>>لم يحضر</option>
                </select>
            </div>

            <div class="w-full md:w-40 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-stethoscope"></i>
                </div>
                <select name="type" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="all" <?= $filter_type === 'all' ? 'selected' : '' ?>>كل الأنواع</option>
                    <option value="new" <?= $filter_type === 'new' ? 'selected' : '' ?>>كشف جديد</option>
                    <option value="followup" <?= $filter_type === 'followup' ? 'selected' : '' ?>>مراجعة</option>
                    <option value="consultation" <?= $filter_type === 'consultation' ? 'selected' : '' ?>>استشارة</option>
                    <option value="procedure" <?= $filter_type === 'procedure' ? 'selected' : '' ?>>إجراء طبي</option>
                </select>
            </div>

            <div class="w-full md:w-32 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-list-ol"></i>
                </div>
                <select name="limit" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="5" <?= $limit == 5 ? 'selected' : '' ?>>5 سجلات</option>
                    <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 سجلات</option>
                    <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 سجل</option>
                    <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 سجل</option>
                    <option value="100" <?= $limit == 100 ? 'selected' : '' ?>>100 سجل</option>
                    <option value="200" <?= $limit == 200 ? 'selected' : '' ?>>200 سجل</option>
                </select>
            </div>

            <button type="submit" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                <i class="fas fa-filter"></i>
                <span>تصفية</span>
            </button>
            <?php if ($q || $filter_status !== 'all' || $filter_type !== 'all' || $limit != 10): ?>
                <a href="<?= SITE_ROOT ?>/admin/appointments.php" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                    <i class="fas fa-undo"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Data Table -->
    <div class="u-card border border-slate-200/60 dark:border-slate-700/50 shadow-sm hover:shadow-lg transition-all duration-300 u-fade-in overflow-hidden bg-white dark:bg-slate-800">
        <div class="u-card-header bg-slate-50 dark:bg-slate-800/80 border-b border-slate-100 dark:border-slate-700/50 flex justify-between items-center">
            <div class="u-card-title flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-blue-100 dark:bg-blue-900/40 text-blue-500 flex items-center justify-center"><i class="fas fa-list-check"></i></div>
                سجل المواعيد والحجوزات
            </div>
            <span class="text-[9px] font-bold text-sky-600 dark:text-sky-400 bg-sky-50 dark:bg-sky-900/30 px-2.5 py-1 rounded-md border border-sky-100 dark:border-sky-850"><i class="fas fa-database mr-1"></i> المطابق للتصفية: <?= number_format($total_records) ?> موعد</span>
        </div>
        <div class="overflow-x-auto">
            <table class="ops-table" id="apptsTable">
                <thead>
                    <tr class="bg-slate-50/80 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-750 text-slate-600 dark:text-slate-400 font-bold">
                        <th class="p-4">المريض</th>
                        <th class="p-4">الطبيب المعالج</th>
                        <th class="p-4">تاريخ ووقت الموعد</th>
                        <th class="p-4">حالة الحجز</th>
                        <th class="p-4">إجراء وتحديث الحالة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-750">
                    <?php foreach ($appts as $a): ?>
                        <tr data-filter-row data-status="<?= e($a['status']) ?>" data-type="<?= e($a['type'] ?? '') ?>" data-id="<?= $a['id'] ?>">
                            <td class="p-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full overflow-hidden flex items-center justify-center bg-blue-50 dark:bg-blue-950/40 border border-blue-100 dark:border-blue-900/50 text-blue-600 dark:text-blue-400 font-bold shrink-0 shadow-sm">
                                        <?php if (!empty($a['user_avatar'])): ?>
                                            <img src="<?= upload_url($a['user_avatar']) ?>" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <i class="fas fa-user-injured text-xs"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="font-black text-slate-800 dark:text-slate-200 text-sm flex items-center gap-1.5"><?= e($a['patient_name']) ?></div>
                                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold mt-0.5" dir="ltr"><i class="fas fa-phone text-[8px] text-slate-400 ml-1"></i><?= e($a['patient_phone']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="p-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full overflow-hidden flex items-center justify-center bg-teal-50 dark:bg-teal-950/40 border border-teal-100 dark:border-teal-900/50 text-teal-600 dark:text-teal-400 font-bold shrink-0 shadow-sm">
                                        <?php if (!empty($a['doctor_image'])): ?>
                                            <img src="<?= upload_url($a['doctor_image']) ?>" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <i class="fas fa-user-md text-xs"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="font-black text-slate-800 dark:text-slate-200 text-sm">
                                        <?= e($a['doctor_name'] ?: '-') ?>
                                    </div>
                                </div>
                            </td>
                            <td class="p-4">
                                <div class="font-black text-slate-800 dark:text-slate-200 text-xs flex items-center gap-1.5">
                                    <i class="far fa-calendar-alt text-blue-500 text-[10px]"></i> <?= e($a['appointment_date']) ?>
                                </div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold mt-0.5 flex items-center gap-1.5 font-mono">
                                    <i class="far fa-clock text-cyan-500 text-[10px]"></i> <?= e($a['appointment_time']) ?>
                                </div>
                            </td>
                            <td class="p-4">
                                <?php
                                $status_cls = 'u-badge-info';
                                if ($a['status']==='confirmed') $status_cls = 'u-badge-success';
                                elseif ($a['status']==='pending') $status_cls = 'u-badge-warning';
                                elseif ($a['status']==='completed') $status_cls = 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-450 border-emerald-100 dark:border-emerald-900';
                                elseif ($a['status']==='cancelled') $status_cls = 'u-badge-danger';
                                elseif ($a['status']==='no_show') $status_cls = 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400 border-slate-200 dark:border-slate-700';
                                ?>
                                <span class="u-badge <?= $status_cls ?> text-[9px] font-black px-2.5 py-1 rounded-md shadow-sm" id="badge-<?= $a['id'] ?>">
                                    <?= $status_labels[$a['status']] ?? e($a['status']) ?>
                                </span>
                            </td>
                            <td class="p-4">
                                <select onchange="updateAppointmentStatus(<?= $a['id'] ?>, this.value, this)" class="bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-200 font-bold cursor-pointer hover:border-blue-400 focus:border-blue-500 transition-all outline-none focus:ring-2 focus:ring-blue-500/30" style="padding:6px 12px; font-size:0.75rem; border-radius:8px;" data-rbac="admin.appointments::main::edit">
                                    <?php foreach($status_labels as $k=>$v): ?>
                                        <option value="<?= $k ?>" <?= $a['status']===$k?'selected':'' ?>><?= $v ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(empty($appts)): ?>
                        <tr>
                            <td colspan="5" class="p-8 text-center text-slate-500 font-bold">
                                <div class="flex flex-col items-center gap-3">
                                    <div class="w-16 h-16 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-2xl text-slate-400"><i class="fas fa-calendar-xmark"></i></div>
                                    <span>لا توجد مواعيد مسجلة تطابق البحث</span>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- أزرار التنقل السفلي Pagination المماثلة لصفحة المساعد الذكي -->
        <?php if ($pages > 1): ?>
            <div class="bg-slate-50/50 dark:bg-slate-900/20 py-4 px-6 border-t border-slate-100 dark:border-slate-750 flex items-center justify-between">
                <div class="text-xs text-slate-500 dark:text-slate-400 font-bold">
                    عرض الصفحة <span class="text-slate-800 dark:text-white"><?= $page ?></span> من <span class="text-slate-800 dark:text-white"><?= $pages ?></span> (إجمالي <?= number_format($total_records) ?> سجل)
                </div>
                <div class="flex items-center gap-1.5">
                    <?php if ($page > 1): ?>
                        <a href="?p=<?= $page - 1 ?>&q=<?= e($q) ?>&status=<?= e($filter_status) ?>&type=<?= e($filter_type) ?>&limit=<?= $limit ?>" class="w-8 h-8 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-750 font-bold text-xs shadow-sm transition-all"><i class="fas fa-chevron-right"></i></a>
                    <?php endif; ?>
                    
                    <?php 
                    $start_p = max(1, $page - 2);
                    $end_p = min($pages, $page + 2);
                    for ($i = $start_p; $i <= $end_p; $i++): 
                    ?>
                        <a href="?p=<?= $i ?>&q=<?= e($q) ?>&status=<?= e($filter_status) ?>&type=<?= e($filter_type) ?>&limit=<?= $limit ?>" class="w-8 h-8 rounded-lg flex items-center justify-center font-black text-xs shadow-sm transition-all <?= $i === $page ? 'bg-blue-500 text-white shadow-blue-500/20' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-750' ?>"><?= $i ?></a>
                    <?php endfor; ?>

                    <?php if ($page < $pages): ?>
                        <a href="?p=<?= $page + 1 ?>&q=<?= e($q) ?>&status=<?= e($filter_status) ?>&type=<?= e($filter_type) ?>&limit=<?= $limit ?>" class="w-8 h-8 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-750 font-bold text-xs shadow-sm transition-all"><i class="fas fa-chevron-left"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- Confirmation Modal -->
<div id="confirmModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-md p-6 shadow-2xl border border-slate-100 dark:border-slate-700">
        <div class="text-center">
            <div class="w-16 h-16 rounded-full mx-auto flex items-center justify-center text-2xl mb-4 bg-blue-500/10 text-blue-600">
                <i class="fas fa-calendar-check"></i>
            </div>
            <h3 id="confirmTitle" class="font-black text-sm text-gray-800 dark:text-white mb-2">تأكيد تغيير الحالة</h3>
            <p id="confirmMessage" class="text-xs text-slate-500 dark:text-slate-400 mb-6 leading-relaxed">هل أنت متأكد من تغيير حالة هذا الموعد؟</p>
        </div>
        <div class="flex gap-3">
            <button id="confirmBtnYes" class="flex-1 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-black shadow-lg shadow-blue-500/10 transition">نعم، تحديث</button>
            <button onclick="cancelStatusChange()" class="flex-1 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-black transition">إلغاء</button>
        </div>
    </div>
</div>

<script>
const csrfToken = '<?= e(csrf_token()) ?>';
let pendingSelect = null;
let pendingOriginalValue = null;

function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = 'fixed bottom-5 left-5 z-[999] p-4 rounded-2xl text-xs font-bold shadow-2xl border transition-all duration-300 transform translate-y-10 opacity-0 flex items-center gap-3';
    
    if (type === 'success') {
        toast.className += ' bg-emerald-50 border-emerald-100 text-emerald-700';
        toast.innerHTML = '<i class="fas fa-circle-check text-lg"></i><span>' + message + '</span>';
    } else {
        toast.className += ' bg-rose-50 border-rose-100 text-rose-700';
        toast.innerHTML = '<i class="fas fa-triangle-exclamation text-lg"></i><span>' + message + '</span>';
    }
    
    document.body.appendChild(toast);
    setTimeout(function() { toast.classList.remove('translate-y-10', 'opacity-0'); }, 10);
    setTimeout(function() {
        toast.classList.add('translate-y-10', 'opacity-0');
        setTimeout(function() { toast.remove(); }, 300);
    }, 3000);
}

function updateAppointmentStatus(id, newStatus, selectEl) {
    pendingSelect = selectEl;
    pendingOriginalValue = selectEl.dataset.currentValue || selectEl.querySelector('option[selected]')?.value;
    
    const labels = {pending:'قيد الانتظار',confirmed:'مؤكد',completed:'مكتمل',cancelled:'ملغي',no_show:'لم يحضر'};
    document.getElementById('confirmMessage').textContent = 'هل أنت متأكد من تغيير حالة الموعد إلى "' + (labels[newStatus] || newStatus) + '"؟';
    
    document.getElementById('confirmBtnYes').onclick = function() {
        closeConfirmModal();
        performStatusUpdate(id, newStatus, selectEl);
    };
    
    document.getElementById('confirmModal').classList.remove('hidden');
}

function cancelStatusChange() {
    if (pendingSelect && pendingOriginalValue) {
        pendingSelect.value = pendingOriginalValue;
    }
    closeConfirmModal();
}

function closeConfirmModal() {
    document.getElementById('confirmModal').classList.add('hidden');
}

function performStatusUpdate(id, newStatus, selectEl) {
    const formData = new FormData();
    formData.append('id', id);
    formData.append('status', newStatus);
    formData.append('_csrf', csrfToken);
    formData.append('ajax', '1');
    
    fetch(window.location.pathname, {
        method: 'POST',
        body: formData
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            showToast(data.message, 'success');
            selectEl.dataset.currentValue = newStatus;
            
            // Update badge
            const row = selectEl.closest('tr');
            const badge = row.querySelector('[id^="badge-"]');
            if (badge) {
                const labels = {pending:'قيد الانتظار',confirmed:'مؤكد',completed:'مكتمل',cancelled:'ملغي',no_show:'لم يحضر'};
                badge.textContent = labels[newStatus] || newStatus;
                badge.className = 'u-badge text-[9px] font-black px-2 py-0.5 rounded-md ';
                if (newStatus === 'confirmed') badge.classList.add('u-badge-success');
                else if (newStatus === 'pending') badge.classList.add('u-badge-warning');
                else if (newStatus === 'completed') { badge.classList.add('bg-emerald-100', 'text-emerald-700', 'border-emerald-200'); }
                else if (newStatus === 'cancelled') badge.classList.add('u-badge-danger');
                else if (newStatus === 'no_show') { badge.classList.add('bg-slate-200', 'text-slate-700', 'border-slate-300'); }
            }
            
            row.dataset.status = newStatus;
        } else {
            showToast(data.message || 'فشل تحديث الحالة', 'danger');
        }
    })
    .catch(function(err) {
        showToast('حدث خطأ أثناء الاتصال بالخادم', 'danger');
    });
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
