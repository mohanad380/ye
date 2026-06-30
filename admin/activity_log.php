<?php
/**
 * ============================================================
 * Admin Activity Log Page — سجل الرقابة والعمليات المتقدم
 * ============================================================
 */

$page_title = 'سجل الرقابة';
$page_key   = 'admin.activity_log';

require_once __DIR__ . '/../includes/_unified_header.php';

$me = rbac_protect_page($page_key, 'view');

// ----- AJAX Operations -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['op'])) {
    header('Content-Type: application/json');
    if (!csrf_check()) { echo json_encode(['ok'=>false,'error'=>'CSRF']); exit; }
    $op = $_POST['op'];
    try {
        if ($op === 'delete_log') {
            rbac_enforce($page_key, 'delete');
            $id = (int)$_POST['id'];
            DB::exec("DELETE FROM activity_logs WHERE id=?", [$id]);
            echo json_encode(['ok'=>true]);
        } elseif ($op === 'clear_all') {
            rbac_enforce($page_key, 'delete');
            DB::exec("DELETE FROM activity_logs");
            log_activity($me['id'], 'system_clear_logs', 'system', null, 'مسح السجلات بالكامل');
            echo json_encode(['ok'=>true]);
        } elseif ($op === 'undo_action') {
            rbac_enforce($page_key, 'edit');
            $id  = (int)$_POST['id'];
            $log = DB::row("SELECT * FROM activity_logs WHERE id=?", [$id]);
            if (!$log || !$log['old_data'] || !$log['entity_type'] || !$log['entity_id']) {
                throw new Exception("لا يمكن التراجع عن هذه العملية (بيانات التغيير غير متوفرة)");
            }
            $old_data     = json_decode($log['old_data'], true);
            $table        = preg_replace('/[^a-zA-Z0-9_]/', '', $log['entity_type']);
            $entity_id    = (int)$log['entity_id'];
            $columns      = DB::all("SHOW COLUMNS FROM `$table`");
            $valid_columns = array_column($columns, 'Field');
            $fields = []; $values = [];
            foreach ($old_data as $key => $val) {
                if ($key === 'id' || !in_array($key, $valid_columns)) continue;
                $fields[] = "`$key` = ?"; $values[] = $val;
            }
            if (empty($fields)) throw new Exception("لا توجد حقول صالحة للتراجع عنها");
            $values[] = $entity_id;
            DB::exec("UPDATE `$table` SET " . implode(', ', $fields) . " WHERE id = ?", $values);
            log_activity($me['id'], 'undo_rollback', $table, $entity_id, "استعادة البيانات السابقة للعملية #$id", null, $old_data);
            echo json_encode(['ok' => true]);
        }
    } catch (Exception $e) { echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
    exit;
}

// ----- Filter Data -----
$q             = $_GET['q'] ?? '';
$user_filter   = (int)($_GET['user_id'] ?? 0);
$action_filter = $_GET['action'] ?? '';
$date_from     = $_GET['date_from'] ?? '';
$date_to       = $_GET['date_to'] ?? '';

$where  = "1=1"; $params = [];
if ($q)             { $where .= " AND (al.description LIKE ? OR al.action LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($user_filter)   { $where .= " AND al.user_id = ?"; $params[] = $user_filter; }
if ($action_filter) { $where .= " AND al.action = ?"; $params[] = $action_filter; }
if ($date_from)     { $where .= " AND DATE(al.created_at) >= ?"; $params[] = $date_from; }
if ($date_to)       { $where .= " AND DATE(al.created_at) <= ?"; $params[] = $date_to; }

$count      = (int)DB::scalar("SELECT COUNT(*) FROM activity_logs al WHERE $where", $params);
$page       = (int)($_GET['page'] ?? 1);
$limit_param = $_GET['limit'] ?? '20';
$per_page   = $limit_param === 'all' ? 0 : (int)$limit_param;
if (!in_array($per_page, [0, 10, 20, 50, 100], true)) {
    $per_page = 20;
    $limit_param = '20';
}
if ($per_page === 0) {
    $page   = 1;
    $offset = 0;
    $logs = DB::all(
        "SELECT al.*, u.fullname as user_name, u.avatar as user_avatar, u.role as user_role
         FROM activity_logs al
         LEFT JOIN users u ON al.user_id = u.id
         WHERE $where
         ORDER BY al.created_at DESC",
        $params
    );
} else {
    $offset = ($page - 1) * $per_page;
    $logs = DB::all(
        "SELECT al.*, u.fullname as user_name, u.avatar as user_avatar, u.role as user_role
         FROM activity_logs al
         LEFT JOIN users u ON al.user_id = u.id
         WHERE $where
         ORDER BY al.created_at DESC
         LIMIT $per_page OFFSET $offset",
        $params
    );
}

// Quick stats
$stats = [
    'total'   => (int)DB::scalar("SELECT COUNT(*) FROM activity_logs"),
    'today'   => (int)DB::scalar("SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at) = CURDATE()"),
    'danger'  => (int)DB::scalar("SELECT COUNT(*) FROM activity_logs WHERE action LIKE '%delete%'"),
    'users'   => (int)DB::scalar("SELECT COUNT(DISTINCT user_id) FROM activity_logs"),
];

$users_list   = DB::all("SELECT id, fullname FROM users ORDER BY fullname ASC");
$actions_list = DB::all("SELECT DISTINCT action FROM activity_logs ORDER BY action ASC");

$total_pages = 1;
$start = 1;
$end = 1;
if ($per_page > 0 && $count > $per_page) {
    $total_pages = (int)ceil($count / $per_page);
    $start = max(1, $page - 2);
    $end   = min($total_pages, $page + 2);
}

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    ob_start();
    foreach ($logs as $log):
        $sev = 'info';
        if (strpos($log['action'], 'delete') !== false) $sev = 'danger';
        elseif (strpos($log['action'], 'update') !== false || strpos($log['action'], 'edit') !== false) $sev = 'warning';
        elseif (strpos($log['action'], 'create') !== false || strpos($log['action'], 'add') !== false) $sev = 'success';
    ?>
        <tr id="log-row-<?= $log['id'] ?>">
            <td>
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 flex items-center justify-center overflow-hidden border border-slate-200 dark:border-slate-700">
                        <?php if($log['user_avatar']): ?>
                            <img src="<?= upload_url($log['user_avatar']) ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <i class="fas fa-user text-[10px] opacity-30"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="font-bold text-xs"><?= e($log['user_name'] ?? 'SYSTEM') ?></div>
                        <div class="text-[10px]" style="color:var(--admin-muted);"><?= e($log['ip_address']) ?></div>
                    </div>
                </div>
            </td>
            <td><span class="u-badge u-badge-<?= $sev ?> text-[9px] font-bold uppercase"><?= e($log['action']) ?></span></td>
            <td><div class="text-xs truncate max-w-[300px]" title="<?= e($log['description']) ?>"><?= e($log['description']) ?></div></td>
            <td>
                <div class="text-xs font-bold"><?= date('Y/m/d', strtotime($log['created_at'])) ?></div>
                <div class="text-[9px]" style="color:var(--admin-muted);"><?= date('H:i:s', strtotime($log['created_at'])) ?></div>
            </td>
            <td style="text-align:center;">
                <div class="flex justify-center gap-2">
                    <a href="activity_log_details.php?id=<?= $log['id'] ?>" class="u-btn-icon" title="عرض التفاصيل"><i class="fas fa-external-link-alt text-blue-500"></i></a>
                    <?php if ($log['old_data']): ?>
                        <button onclick="undoLog(<?= $log['id'] ?>)" class="u-btn-icon text-orange-500" title="تراجع"><i class="fas fa-rotate-left"></i></button>
                    <?php endif; ?>
                    <?php if ($me['role'] === 'super_admin'): ?>
                        <button onclick="deleteLog(<?= $log['id'] ?>)" class="u-btn-icon text-red-500" title="حذف"><i class="fas fa-trash-alt"></i></button>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
    <?php endforeach;
    if (empty($logs)): ?>
        <tr><td colspan="5" style="text-align:center;padding:40px;color:var(--admin-muted);">لا توجد سجلات تطابق البحث</td></tr>
    <?php endif;
    $tbody = ob_get_clean();
    
    ob_start();
    if ($per_page > 0 && $count > $per_page):
    ?>
        <div class="text-sm text-slate-600 dark:text-slate-400 mb-3">عرض <?= $offset + 1 ?> - <?= min($offset + $per_page, $count) ?> من <?= number_format($count) ?> سجل</div>
        <div class="u-pagination u-fade-in" style="margin-top:24px;">
            <?php for ($i=$start; $i<=$end; $i++): ?>
                <a href="#" onclick="event.preventDefault(); fetchLogs(<?= $i ?>)" class="u-page-link <?= $i===$page?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
    <?php elseif ($count > 0 && $limit_param === 'all'): ?>
        <div class="text-sm text-slate-600 dark:text-slate-400">عرض جميع السجلات: <?= number_format($count) ?> سجل</div>
    <?php endif;
    $pagination = ob_get_clean();

    header('Content-Type: application/json');
    echo json_encode(['tbody' => $tbody, 'pagination' => $pagination, 'count' => number_format($count)]);
    exit;
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <?php flash_render(); ?>

    <!-- Topbar -->
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#8b5cf6,#ec4899)">
                    <i class="fas fa-history"></i>
                </span>
                سجل النشاطات الرقابي
            </div>
            <div class="u-topbar-subtitle">تتبع جميع التغييرات والعمليات في النظام بدقة كاملة</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()"><i class="fas fa-moon" id="theme-icon"></i></button>
            <button onclick="openExportModal('logsTable', 'سجل_النشاطات', 'activity')" class="u-btn u-btn-secondary u-btn-sm"><i class="fas fa-file-export"></i> تصدير</button>
            <?php if ($me['role'] === 'super_admin'): ?>
                <button onclick="clearAllLogs()" class="u-btn u-btn-sm" style="background:rgba(239,68,68,0.1);color:#ef4444;border:1px solid rgba(239,68,68,0.3);"><i class="fas fa-trash-alt"></i> مسح السجل</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 u-fade-in">
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-violet-500/5 to-violet-500/10 border border-violet-500/15">
            <div class="w-10 h-10 rounded-xl bg-violet-500/20 text-violet-600 dark:text-violet-400 flex items-center justify-center text-lg"><i class="fas fa-list-alt"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">إجمالي السجلات</span>
                <strong class="text-xl font-black text-violet-600 dark:text-violet-400"><?= number_format($stats['total']) ?></strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-blue-500/5 to-blue-500/10 border border-blue-500/15">
            <div class="w-10 h-10 rounded-xl bg-blue-500/20 text-blue-600 dark:text-blue-400 flex items-center justify-center text-lg"><i class="fas fa-calendar-day"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">أحداث اليوم</span>
                <strong class="text-xl font-black text-blue-600 dark:text-blue-400"><?= number_format($stats['today']) ?></strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-rose-500/5 to-rose-500/10 border border-rose-500/15">
            <div class="w-10 h-10 rounded-xl bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center text-lg"><i class="fas fa-fire"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">عمليات حذف</span>
                <strong class="text-xl font-black text-rose-600 dark:text-rose-400"><?= number_format($stats['danger']) ?></strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-emerald-500/5 to-emerald-500/10 border border-emerald-500/15">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg"><i class="fas fa-users"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">مستخدمون نشطون</span>
                <strong class="text-xl font-black text-emerald-600 dark:text-emerald-400"><?= number_format($stats['users']) ?></strong>
            </div>
        </div>
    </div>

    <!-- شريط الفلترة والبحث المتقدم (Premium) -->
    <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm u-fade-in">
        <form onsubmit="event.preventDefault(); fetchLogs(1);" class="flex flex-row flex-wrap gap-2 items-center">
            <div class="relative flex-1 min-w-[200px]">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-search"></i>
                </div>
                <input type="text" id="filter_q" name="q" value="<?= e($q) ?>" oninput="fetchLogs(1)" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث نصي في الوصف...">
            </div>

            <div class="w-full sm:w-auto min-w-[90px] relative flex items-center gap-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 overflow-hidden focus-within:ring-2 focus-within:ring-sky-500 cursor-pointer transition-colors hover:bg-slate-100 dark:hover:bg-slate-700" onclick="document.getElementById('filter_date_from').showPicker()">
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400">من</span>
                <i class="fas fa-calendar-alt text-slate-400 text-[10px]"></i>
                <span class="text-xs font-bold text-slate-700 dark:text-slate-200 whitespace-nowrap ml-1" id="date_from_label"><?= $date_from ? e($date_from) : '' ?></span>
                <input type="date" id="filter_date_from" name="date_from" value="<?= e($date_from) ?>" class="opacity-0 absolute top-0 right-0 w-[1px] h-[1px] pointer-events-none" onchange="document.getElementById('date_from_label').innerText = this.value; fetchLogs(1);">
            </div>
            
            <div class="w-full sm:w-auto min-w-[90px] relative flex items-center gap-1.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 overflow-hidden focus-within:ring-2 focus-within:ring-sky-500 cursor-pointer transition-colors hover:bg-slate-100 dark:hover:bg-slate-700" onclick="document.getElementById('filter_date_to').showPicker()">
                <span class="text-xs font-bold text-slate-500 dark:text-slate-400">إلى</span>
                <i class="fas fa-calendar-alt text-slate-400 text-[10px]"></i>
                <span class="text-xs font-bold text-slate-700 dark:text-slate-200 whitespace-nowrap ml-1" id="date_to_label"><?= $date_to ? e($date_to) : '' ?></span>
                <input type="date" id="filter_date_to" name="date_to" value="<?= e($date_to) ?>" class="opacity-0 absolute top-0 right-0 w-[1px] h-[1px] pointer-events-none" onchange="document.getElementById('date_to_label').innerText = this.value; fetchLogs(1);">
            </div>

            <div class="w-full sm:w-auto relative flex-1 min-w-[140px] max-w-[200px]">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-user"></i>
                </div>
                <select id="filter_user_id" name="user_id" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="fetchLogs(1)">
                    <option value="">كل المستخدمين</option>
                    <?php foreach($users_list as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $user_filter==$u['id']?'selected':'' ?>><?= e($u['fullname']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="w-full sm:w-auto relative flex-1 min-w-[140px] max-w-[200px]">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-bolt"></i>
                </div>
                <select id="filter_action" name="action" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="fetchLogs(1)">
                    <option value="">كل العمليات</option>
                    <?php foreach($actions_list as $a): ?>
                        <option value="<?= $a['action'] ?>" <?= $action_filter==$a['action']?'selected':'' ?>><?= e($a['action']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="w-full sm:w-auto relative min-w-[110px]">
                    <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                        <i class="fas fa-list-ol"></i>
                    </div>
                    <select id="filter_limit" name="limit" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="fetchLogs(1)">
                        <option value="10" <?= $limit_param === '10' ? 'selected' : '' ?>>10 سجلات</option>
                        <option value="20" <?= $limit_param === '20' ? 'selected' : '' ?>>20 سجل</option>
                        <option value="50" <?= $limit_param === '50' ? 'selected' : '' ?>>50 سجل</option>
                        <option value="100" <?= $limit_param === '100' ? 'selected' : '' ?>>100 سجل</option>
                        <option value="all" <?= $limit_param === 'all' ? 'selected' : '' ?>>كل السجلات</option>
                </select>
            </div>

            <button type="button" onclick="fetchLogs(1)" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                <i class="fas fa-filter"></i>
                <span>تصفية</span>
            </button>
            <?php if ($q || $user_filter || $action_filter || $date_from || $date_to || $limit_param !== '20'): ?>
                <a href="#" onclick="event.preventDefault(); window.location.href='<?= SITE_ROOT ?>/admin/activity_log.php'" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                    <i class="fas fa-undo"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Logs Table -->
    <div class="u-card u-fade-in overflow-hidden">
        <div class="u-card-header flex justify-between items-center">
            <div class="u-card-title"><i class="fas fa-history" style="color:#8b5cf6;"></i> قائمة السجلات</div>
            <span class="u-badge u-badge-violet"><span id="totalLogsCount"><?= number_format($count) ?></span> سجل</span>
        </div>
        <div class="u-card-body p-0">
            <div class="u-table-wrap">
                <table class="u-table" id="logsTable">
                    <thead>
                        <tr>
                            <th>المنفذ</th>
                            <th>العملية</th>
                            <th>الوصف</th>
                            <th>التاريخ</th>
                            <th style="text-align:center;">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log):
                            $sev = 'info';
                            if (strpos($log['action'], 'delete') !== false) $sev = 'danger';
                            elseif (strpos($log['action'], 'update') !== false || strpos($log['action'], 'edit') !== false) $sev = 'warning';
                            elseif (strpos($log['action'], 'create') !== false || strpos($log['action'], 'add') !== false) $sev = 'success';
                        ?>
                            <tr id="log-row-<?= $log['id'] ?>">
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 flex items-center justify-center overflow-hidden border border-slate-200 dark:border-slate-700">
                                            <?php if($log['user_avatar']): ?>
                                                <img src="<?= upload_url($log['user_avatar']) ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <i class="fas fa-user text-[10px] opacity-30"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div class="font-bold text-xs"><?= e($log['user_name'] ?? 'SYSTEM') ?></div>
                                            <div class="text-[10px]" style="color:var(--admin-muted);"><?= e($log['ip_address']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="u-badge u-badge-<?= $sev ?> text-[9px] font-bold uppercase"><?= e($log['action']) ?></span></td>
                                <td><div class="text-xs truncate max-w-[300px]" title="<?= e($log['description']) ?>"><?= e($log['description']) ?></div></td>
                                <td>
                                    <div class="text-xs font-bold"><?= date('Y/m/d', strtotime($log['created_at'])) ?></div>
                                    <div class="text-[9px]" style="color:var(--admin-muted);"><?= date('H:i:s', strtotime($log['created_at'])) ?></div>
                                </td>
                                <td style="text-align:center;">
                                    <div class="flex justify-center gap-2">
                                        <a href="activity_log_details.php?id=<?= $log['id'] ?>" class="u-btn-icon" title="عرض التفاصيل"><i class="fas fa-external-link-alt text-blue-500"></i></a>
                                        <?php if ($log['old_data']): ?>
                                            <button onclick="undoLog(<?= $log['id'] ?>)" class="u-btn-icon text-orange-500" title="تراجع"><i class="fas fa-rotate-left"></i></button>
                                        <?php endif; ?>
                                        <?php if ($me['role'] === 'super_admin'): ?>
                                            <button onclick="deleteLog(<?= $log['id'] ?>)" class="u-btn-icon text-red-500" title="حذف"><i class="fas fa-trash-alt"></i></button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($logs)): ?>
                            <tr><td colspan="5" style="text-align:center;padding:40px;color:var(--admin-muted);">لا توجد سجلات تطابق البحث</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="u-card-footer" id="paginationContainer">
            <?php if ($per_page > 0 && $count > $per_page): ?>
                <div class="text-sm text-slate-600 dark:text-slate-400 mb-3">عرض <?= $offset + 1 ?> - <?= min($offset + $per_page, $count) ?> من <?= number_format($count) ?> سجل</div>
                <div class="u-pagination u-fade-in" style="margin-top:24px;">
                    <?php for ($i=$start; $i<=$end; $i++): ?>
                        <a href="#" onclick="event.preventDefault(); fetchLogs(<?= $i ?>)" class="u-page-link <?= $i===$page?'active':'' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
            <?php elseif ($count > 0 && $limit_param === 'all'): ?>
                <div class="text-sm text-slate-600 dark:text-slate-400">عرض جميع السجلات: <?= number_format($count) ?> سجل</div>
            <?php endif; ?>
        </div>
    </div>

</main>

<script>
let currentPage = 1;
async function fetchLogs(page = 1) {
    currentPage = page;
    const q = document.getElementById('filter_q').value;
    const userId = document.getElementById('filter_user_id').value;
    const action = document.getElementById('filter_action').value;
    const limit = document.getElementById('filter_limit').value;
    const dateFrom = document.getElementById('filter_date_from').value;
    const dateTo = document.getElementById('filter_date_to').value;
    
    // Update URL without reload
    const url = new URL(window.location);
    if (q) url.searchParams.set('q', q); else url.searchParams.delete('q');
    if (userId) url.searchParams.set('user_id', userId); else url.searchParams.delete('user_id');
    if (action) url.searchParams.set('action', action); else url.searchParams.delete('action');
    if (limit !== '20') url.searchParams.set('limit', limit); else url.searchParams.delete('limit');
    if (dateFrom) url.searchParams.set('date_from', dateFrom); else url.searchParams.delete('date_from');
    if (dateTo) url.searchParams.set('date_to', dateTo); else url.searchParams.delete('date_to');
    if (page > 1) url.searchParams.set('page', page); else url.searchParams.delete('page');
    window.history.pushState({}, '', url);

    try {
        const res = await fetch(url.toString() + (url.toString().includes('?') ? '&' : '?') + 'ajax=1');
        const data = await res.json();
        
        document.querySelector('#logsTable tbody').innerHTML = data.tbody;
        document.getElementById('paginationContainer').innerHTML = data.pagination;
        document.getElementById('totalLogsCount').textContent = data.count;
    } catch (e) {
        console.error('AJAX Error:', e);
    }
}

async function api(op, data = {}) {
    const fd = new FormData();
    fd.append('op', op);
    fd.append('_csrf', '<?= csrf_token() ?>');
    for (const k in data) fd.append(k, data[k]);
    const r = await fetch('', { method: 'POST', body: fd });
    return await r.json();
}

async function undoLog(id) {
    if (!await showPremiumConfirm('هل أنت متأكد من التراجع؟ سيتم استعادة القيم السابقة.', 'fa-exclamation-triangle', 'critical')) return;
    const row = document.getElementById('log-row-' + id);
    if (row) row.style.opacity = '0.5';
    const r = await api('undo_action', { id });
    if (r.ok) { window.notify('تمت استعادة البيانات بنجاح', true); fetchLogs(currentPage); }
    else { window.notify('خطأ: ' + r.error, false); if (row) row.style.opacity = '1'; }
}
async function deleteLog(id) {
    if (!await showPremiumConfirm('حذف هذا السجل؟', 'fa-trash-alt', 'danger')) return;
    const row = document.getElementById('log-row-' + id);
    if (row) row.style.opacity = '0.5';
    const r = await api('delete_log', { id });
    if (r.ok) { fetchLogs(currentPage); }
    else { window.notify('حدث خطأ أثناء الحذف', false); if (row) row.style.opacity = '1'; }
}
async function clearAllLogs() {
    if (!await showPremiumConfirm('تنبيه: سيتم مسح السجل بالكامل دون إمكانية التراجع!', 'fa-exclamation-triangle', 'danger')) return;
    const r = await api('clear_all');
    if (r.ok) { window.notify('تم مسح السجل', true); fetchLogs(1); }
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
