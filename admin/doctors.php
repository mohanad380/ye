<?php
/**
 * ============================================================
 * Admin Doctors Page — إدارة الأطباء والكادر الطبي
 * ============================================================
 */

$page_title = 'إدارة الأطباء';
$page_key   = 'admin.doctors';

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة بنظام RBAC
$me = rbac_protect_page($page_key, 'view');

// ----- التعامل مع العمليات (POST) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($id) {
        $old_doctor = DB::row("SELECT * FROM doctors WHERE id=?", [$id]);
        $desc = "";

        // فحص صلاحيات العملية
        $rbac_action_map = ['approve' => 'approve', 'suspend' => 'approve', 'feature' => 'edit', 'delete'  => 'delete'];
        $needed = $rbac_action_map[$action] ?? 'edit';
        rbac_enforce($page_key, $needed);

        if ($action === 'approve') { 
            DB::exec("UPDATE doctors SET status='active' WHERE id=?", [$id]); 
            if ($old_doctor['user_id']) DB::exec("UPDATE users SET status='active' WHERE id=?", [$old_doctor['user_id']]);
            // Sync linked user/entity records and notify the user about status change
            require_once __DIR__ . '/../includes/account_links.php';
            require_once __DIR__ . '/../includes/services_loader.php';
            if (!empty($old_doctor['user_id'])) {
                account_sync_entity((int)$old_doctor['user_id']);
                account_notify_status_change((int)$old_doctor['user_id'], 'active');
            }
            $desc = "تم اعتماد وتفعيل الطبيب"; 
        }
        elseif ($action === 'suspend') { 
            DB::exec("UPDATE doctors SET status='suspended' WHERE id=?", [$id]); 
            if ($old_doctor['user_id']) DB::exec("UPDATE users SET status='suspended' WHERE id=?", [$old_doctor['user_id']]);
            $desc = "تم إيقاف الطبيب"; 
        }
        elseif ($action === 'feature') { 
            DB::exec("UPDATE doctors SET is_featured=1-is_featured WHERE id=?", [$id]); 
            $desc = ($old_doctor['is_featured'] ? "إلغاء تمييز الطبيب" : "تمييز الطبيب"); 
        }
        elseif ($action === 'delete')  { 
            DB::exec("UPDATE doctors SET status='deleted' WHERE id=?", [$id]); 
            $desc = "تم حذف بيانات الطبيب"; 
        }
        
        log_activity($me['id'], 'doctor_'.$action, 'doctors', $id, $desc);
        
        if (isset($_POST['is_ajax']) && $_POST['is_ajax'] == '1') {
            $new_doctor = DB::row("SELECT status FROM doctors WHERE id=?", [$id]);
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'desc' => $desc, 'new_status' => $new_doctor['status']]);
            exit;
        }

        flash_set('success', 'تم تنفيذ العملية بنجاح: ' . $desc);
    } elseif ($action === 'bulk_action') {
        $bulk_action = $_POST['bulk_action'] ?? '';
        $ids = json_decode($_POST['ids'] ?? '[]');
        if (!is_array($ids) || empty($ids)) { 
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['error' => 'لم يتم تحديد أي طبيب']); exit; 
        }
        
        $safe_ids = array_map('intval', $ids);
        $in_clause = implode(',', $safe_ids);
        
        if ($bulk_action === 'activate') {
            rbac_enforce($page_key, 'approve');
            DB::exec("UPDATE doctors SET status='active' WHERE id IN ($in_clause)");
            log_activity($me['id'], 'bulk_activate', 'doctors', 0, "تفعيل أطباء: " . count($safe_ids));
        } elseif ($bulk_action === 'suspend') {
            rbac_enforce($page_key, 'approve');
            DB::exec("UPDATE doctors SET status='suspended' WHERE id IN ($in_clause)");
            log_activity($me['id'], 'bulk_suspend', 'doctors', 0, "إيقاف أطباء: " . count($safe_ids));
        } elseif ($bulk_action === 'delete') {
            rbac_enforce($page_key, 'delete');
            DB::exec("UPDATE doctors SET status='deleted' WHERE id IN ($in_clause)");
            log_activity($me['id'], 'bulk_delete', 'doctors', 0, "حذف أطباء: " . count($safe_ids));
        } else {
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['error' => 'إجراء غير صالح']); exit;
        }
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'count' => count($safe_ids)]); exit;
    }
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// ----- البحث والتصفية -----
$status_filter = $_GET['status'] ?? '';
$spec_filter = $_GET['spec'] ?? '';
$q = $_GET['q'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit_req = $_GET['limit'] ?? '10';
$per_page = $limit_req === 'all' ? 1000 : (int)$limit_req;

$where = ['1=1'];
$bind = [];
if ($status_filter) { 
    $where[] = 'd.status=?'; $bind[] = $status_filter; 
} else {
    $where[] = "d.status != 'deleted'";
}
if ($spec_filter)   { $where[] = 'd.specialty_id=?'; $bind[] = (int)$spec_filter; }
if ($q)             { $where[] = '(d.fullname_ar LIKE ? OR d.fullname_en LIKE ?)'; $bind[] = "%$q%"; $bind[] = "%$q%"; }

$where_sql = implode(' AND ', $where);
$total_d = (int)DB::scalar("SELECT COUNT(*) FROM doctors d WHERE $where_sql", $bind);
$offset = ($page - 1) * $per_page;
$total_pages = ceil($total_d / $per_page);

$doctors = DB::all("
    SELECT d.*, s.name_ar as specialty_name, h.name_ar as hospital_name
    FROM doctors d
    LEFT JOIN specialties s ON d.specialty_id=s.id
    LEFT JOIN hospitals h ON d.hospital_id=h.id
    WHERE $where_sql 
    ORDER BY d.created_at DESC 
    LIMIT $per_page OFFSET $offset
", $bind);

$specialties = DB::all("SELECT id, name_ar FROM specialties ORDER BY name_ar");

// ----- إحصائيات الأطباء الديناميكية -----
$stat_total = (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE status != 'deleted'");
$stat_active = (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE status = 'active'");
$stat_pending = (int)DB::scalar("SELECT COUNT(*) FROM doctors WHERE status = 'pending'");
$stat_top_spec = DB::scalar("SELECT s.name_ar FROM doctors d JOIN specialties s ON d.specialty_id=s.id GROUP BY d.specialty_id ORDER BY COUNT(*) DESC LIMIT 1") ?: 'غير محدد';

?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <?php flash_render(); ?>
    <!-- Topbar -->
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#14b8a6,#0891b2)">
                    <i class="fas fa-user-md"></i>
                </span>
                إدارة الأطباء والكادر الطبي
            </div>
            <div class="u-topbar-subtitle"><?= number_format($total_d) ?> طبيب مسجل في المنصة</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
                <i class="fas fa-moon" id="theme-icon"></i>
            </button>
            <button onclick="openExportModal('doctorsTable', 'سجل_الأطباء_<?= date('Y-m-d') ?>', 'doctors')" 
                    class="u-btn u-btn-secondary u-btn-sm" data-rbac="admin.doctors::main::export">
                <i class="fas fa-file-export"></i> تصدير
            </button>
            <a href="<?= SITE_ROOT ?>/admin/add.php?type=doctor" class="u-btn u-btn-primary" style="background: linear-gradient(135deg, #14b8a6, #0891b2); color: white; border-radius: 12px; font-weight: 800; border: none; box-shadow: 0 4px 12px rgba(20, 184, 166, 0.2);" data-rbac="admin.doctors::main::create">
                <i class="fas fa-plus"></i> إضافة طبيب
            </a>
        </div>
    </div>

    <!-- Stats Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 u-fade-in">
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-teal-500/5 to-teal-500/10 border border-teal-500/15">
            <div class="w-10 h-10 rounded-xl bg-teal-500/20 text-teal-600 dark:text-teal-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-user-md"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">إجمالي الأطباء</span>
                <strong class="text-sm font-black text-slate-800 dark:text-white"><?= number_format($stat_total) ?> طبيب</strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-emerald-500/5 to-emerald-500/10 border border-emerald-500/15">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-circle-check"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">الأطباء النشطين</span>
                <strong class="text-sm font-black text-emerald-600 dark:text-emerald-400"><?= number_format($stat_active) ?> نشط</strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-amber-500/5 to-amber-500/10 border border-amber-500/15">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-hourglass-half"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">قيد المراجعـة</span>
                <strong class="text-sm font-black text-amber-600 dark:text-amber-400"><?= number_format($stat_pending) ?> معلق</strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-indigo-500/5 to-indigo-500/10 border border-indigo-500/15">
            <div class="w-10 h-10 rounded-xl bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-stethoscope"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">أبرز تخصص مطلوب</span>
                <strong class="text-xs font-black text-indigo-600 dark:text-indigo-400"><?= e($stat_top_spec) ?></strong>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
        <form method="GET" class="flex-1 flex flex-col md:flex-row gap-2">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-search"></i>
                </div>
                <input type="text" name="q" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث باسم الطبيب..." value="<?= e($q) ?>">
            </div>

            <div class="w-full md:w-40 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-stethoscope"></i>
                </div>
                <select name="spec" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="">كل التخصصات</option>
                    <?php foreach ($specialties as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= (string)$spec_filter===(string)$s['id']?'selected':'' ?>><?= e($s['name_ar']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="w-full md:w-40 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-signal"></i>
                </div>
                <select name="status" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="">كل الحالات</option>
                    <option value="active" <?= $status_filter==='active'?'selected':'' ?>>نشط</option>
                    <option value="pending" <?= $status_filter==='pending'?'selected':'' ?>>قيد المراجعة</option>
                    <option value="suspended" <?= $status_filter==='suspended'?'selected':'' ?>>موقوف</option>
                </select>
            </div>

            <div class="w-full md:w-32 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-list-ol"></i>
                </div>
                <select name="limit" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="10" <?= $limit_req=='10'?'selected':'' ?>>10 سجلات</option>
                    <option value="20" <?= $limit_req=='20'?'selected':'' ?>>20 سجل</option>
                    <option value="50" <?= $limit_req=='50'?'selected':'' ?>>50 سجل</option>
                    <option value="all" <?= $limit_req=='all'?'selected':'' ?>>الكل</option>
                </select>
            </div>

            <button type="submit" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                <i class="fas fa-filter"></i>
                <span>تصفية</span>
            </button>
            <?php if ($q || $spec_filter !== '' || $status_filter !== '' || $limit_req !== '10'): ?>
                <a href="<?= SITE_ROOT ?>/admin/doctors.php" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                    <i class="fas fa-undo"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div class="u-card u-fade-in overflow-hidden">
        <div class="u-card-header flex justify-between items-center">
            <div class="u-card-title"><i class="fas fa-user-md" style="color:#14b8a6;"></i> قائمة الأطباء</div>
            <!-- Bulk Actions Dropdown -->
            <div class="hidden" id="bulkActionsWrapper">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold" id="bulkCountLabel">تم تحديد 0</span>
                    <select id="bulkActionSelect" class="u-input" style="padding: 4px 8px; font-size: 0.8rem; min-height: 32px; height: 32px;">
                        <option value="">-- إجراء جماعي --</option>
                        <option value="activate">تفعيل المحدد</option>
                        <option value="suspend">إيقاف المحدد</option>
                        <option value="delete">حذف المحدد</option>
                    </select>
                    <button onclick="executeBulkAction()" class="u-btn u-btn-primary u-btn-sm">تطبيق</button>
                </div>
            </div>
        </div>
        <table class="u-table" id="doctorsTable">
            <thead>
                <tr>
                    <th style="width: 40px; text-align: center;"><input type="checkbox" id="selectAllCheckbox" onchange="toggleAllCheckboxes(this)"></th>
                    <th>الطبيب</th>
                    <th>التخصص / المنشأة</th>
                    <th>التقييم</th>
                    <th>الحالة</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($doctors as $d): ?>
                    <tr>
                        <td style="text-align: center;">
                            <input type="checkbox" class="row-checkbox" value="<?= (int)$d['id'] ?>" onchange="updateBulkActionUI()">
                        </td>
                        <td>
                            <div style="display:flex;align-items:center;gap:12px;">
                                <div style="width:40px;height:40px;border-radius:50%;background:var(--admin-bg-alt);display:flex;align-items:center;justify-content:center;overflow:hidden;">
                                    <?php if ($d['image']): ?>
                                        <img src="<?= upload_url($d['image']) ?>" style="width:100%;height:100%;object-fit:cover;">
                                    <?php else: ?>
                                        <i class="fas fa-user-md text-muted"></i>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="font-bold"><?= e($d['fullname_ar']) ?></div>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($d['degree']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="font-bold"><?= e($d['specialty_name']) ?></div>
                            <div class="text-muted" style="font-size:0.7rem;"><?= e($d['hospital_name'] ?: 'عيادة خاصة') ?></div>
                        </td>
                        <td>
                            <div class="flex items-center gap-1 text-yellow-500 font-bold">
                                <i class="fas fa-star" style="font-size:10px;"></i> <?= number_format((float)$d['rating'],1) ?>
                            </div>
                        </td>
                        <td>
                            <span class="u-badge u-badge-<?= $d['status']==='active'?'success':($d['status']==='suspended'?'danger':'warning') ?>">
                                <?= e($d['status']) ?>
                            </span>
                        </td>
                        <td>
                            <div class="flex gap-2" id="action-btns-<?= $d['id'] ?>">
                                <a href="edit_doctor.php?id=<?= $d['id'] ?>" class="u-btn-icon" title="تعديل"><i class="fas fa-edit text-blue-500"></i></a>
                                
                                <?php if ($d['status'] !== 'active'): ?>
                                    <button onclick="updateDoctorStatus(<?= $d['id'] ?>, 'approve', '<?= e(csrf_token()) ?>')" class="u-btn-icon" title="اعتماد"><i class="fas fa-check text-green-500"></i></button>
                                <?php else: ?>
                                    <button onclick="updateDoctorStatus(<?= $d['id'] ?>, 'suspend', '<?= e(csrf_token()) ?>')" class="u-btn-icon" title="إيقاف"><i class="fas fa-ban text-yellow-500"></i></button>
                                <?php endif; ?>
                                <button onclick="updateDoctorStatus(<?= $d['id'] ?>, 'delete', '<?= e(csrf_token()) ?>')" class="u-btn-icon" title="حذف"><i class="fas fa-trash text-red-500"></i></button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <div class="u-pagination u-fade-in" style="margin-top:24px;">
            <?php for ($i=1; $i<=$total_pages; $i++): ?>
                <a href="?page=<?= $i ?>&q=<?= e($q) ?>&status=<?= e($status_filter) ?>&spec=<?= e($spec_filter) ?>" 
                   class="u-page-link <?= $i===$page?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</main>

<script>
function toggleAllCheckboxes(source) {
    const checkboxes = document.querySelectorAll('.row-checkbox');
    checkboxes.forEach(cb => cb.checked = source.checked);
    updateBulkActionUI();
}

function updateBulkActionUI() {
    const checkedCount = document.querySelectorAll('.row-checkbox:checked').length;
    const wrapper = document.getElementById('bulkActionsWrapper');
    const label = document.getElementById('bulkCountLabel');
    if (checkedCount > 0) {
        label.textContent = `تم تحديد ${checkedCount}`;
        wrapper.classList.remove('hidden');
    } else {
        wrapper.classList.add('hidden');
    }
}

async function executeBulkAction() {
    const select = document.getElementById('bulkActionSelect');
    const action = select.value;
    if (!action) return;

    const checkboxes = document.querySelectorAll('.row-checkbox:checked');
    if (checkboxes.length === 0) return;

    const ids = Array.from(checkboxes).map(cb => cb.value);

    let msg = '', icon = 'fa-check', level = 'normal';
    if (action === 'delete') {
        msg = `هل أنت متأكد من حذف ${ids.length} طبيب؟ لا يمكن التراجع عن هذا الإجراء!`;
        icon = 'fa-trash-alt';
        level = 'danger';
    } else if (action === 'suspend') {
        msg = `هل أنت متأكد من إيقاف ${ids.length} طبيب؟`;
        icon = 'fa-ban';
        level = 'critical';
    } else if (action === 'activate') {
        msg = `هل أنت متأكد من تفعيل ${ids.length} طبيب؟`;
        icon = 'fa-check-circle';
        level = 'normal';
    }

    const confirmed = await showPremiumConfirm(msg, icon, level);
    if (!confirmed) {
        select.value = '';
        return;
    }

    const fd = new FormData();
    fd.append('_csrf', window.CSRF_TOKEN);
    fd.append('action', 'bulk_action');
    fd.append('bulk_action', action);
    fd.append('ids', JSON.stringify(ids));

    try {
        const res = await fetch(window.location.href, { method: 'POST', body: fd, credentials: 'same-origin' });
        const data = await res.json();
        if (data.success) {
            if (window.notify) window.notify(`تم تنفيذ الإجراء بنجاح!`, true);
            const csrf = window.CSRF_TOKEN;
            ids.forEach(id => {
                const cb = document.querySelector(`.row-checkbox[value="${id}"]`);
                if (!cb) return;
                const row = cb.closest('tr');
                if (action === 'delete') {
                    row.style.transition = 'all 0.4s ease';
                    row.style.opacity = '0';
                    row.style.transform = 'translateX(-30px)';
                    setTimeout(() => row.remove(), 400);
                } else {
                    const newStatus = action === 'activate' ? 'active' : 'suspended';
                    const badge = row.querySelector('td:nth-child(5) .u-badge');
                    const btns = document.getElementById(`action-btns-${id}`);
                    if (badge) {
                        badge.className = 'u-badge u-badge-' + (newStatus === 'active' ? 'success' : 'danger');
                        badge.textContent = newStatus;
                    }
                    if (btns) {
                        if (newStatus === 'active') {
                            btns.innerHTML = `
                                <a href="edit_doctor.php?id=${id}" class="u-btn-icon" title="تعديل"><i class="fas fa-edit text-blue-500"></i></a>
                                <button onclick="updateDoctorStatus(${id}, 'suspend', '${csrf}')" class="u-btn-icon" title="إيقاف"><i class="fas fa-ban text-yellow-500"></i></button>
                                <button onclick="updateDoctorStatus(${id}, 'delete', '${csrf}')" class="u-btn-icon" title="حذف"><i class="fas fa-trash text-red-500"></i></button>
                            `;
                        } else {
                            btns.innerHTML = `
                                <a href="edit_doctor.php?id=${id}" class="u-btn-icon" title="تعديل"><i class="fas fa-edit text-blue-500"></i></a>
                                <button onclick="updateDoctorStatus(${id}, 'approve', '${csrf}')" class="u-btn-icon" title="اعتماد"><i class="fas fa-check text-green-500"></i></button>
                                <button onclick="updateDoctorStatus(${id}, 'delete', '${csrf}')" class="u-btn-icon" title="حذف"><i class="fas fa-trash text-red-500"></i></button>
                            `;
                        }
                    }
                    cb.checked = false;
                }
            });
            document.getElementById('selectAllCheckbox').checked = false;
            document.getElementById('bulkActionsWrapper').classList.add('hidden');
            select.value = '';
        } else {
            if (window.notify) window.notify(data.error || 'حدث خطأ', false);
            select.value = '';
        }
    } catch (e) {
        console.error(e);
        if (window.notify) window.notify('خطأ في الاتصال بالخادم', false);
        select.value = '';
    }
}

async function updateDoctorStatus(id, action, csrf) {
    let msg = '';
    let icon = 'fa-check';
    let level = 'normal';
    
    if (action === 'delete') {
        msg = 'هل أنت متأكد من الحذف بشكل نهائي؟ لا يمكن التراجع عن هذا الإجراء.';
        icon = 'fa-trash-alt';
        level = 'danger';
    } else if (action === 'suspend') {
        msg = 'هل أنت متأكد من إيقاف هذا الطبيب؟';
        icon = 'fa-ban';
        level = 'critical';
    } else if (action === 'approve') {
        msg = 'هل أنت متأكد من اعتماد وتفعيل هذا الطبيب؟';
        icon = 'fa-check-circle';
        level = 'normal';
    }

    if (msg) {
        const confirmed = await showPremiumConfirm(msg, icon, level);
        if (!confirmed) return;
    }

    let formData = new FormData();
    formData.append('_csrf', csrf);
    formData.append('id', id);
    formData.append('action', action);
    formData.append('is_ajax', '1');

    fetch(window.location.href, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin'
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            let row = document.getElementById(`action-btns-${id}`).closest('tr');
            if (action === 'delete') {
                row.remove();
            } else {
                let badge = row.querySelector('td:nth-child(5) .u-badge');
                let btns = document.getElementById(`action-btns-${id}`);
                if (data.new_status === 'active') {
                    badge.className = 'u-badge u-badge-success';
                    badge.textContent = 'active';
                    btns.innerHTML = `
                        <a href="edit_doctor.php?id=${id}" class="u-btn-icon" title="تعديل"><i class="fas fa-edit text-blue-500"></i></a>
                        <button onclick="updateDoctorStatus(${id}, 'suspend', '${csrf}')" class="u-btn-icon" title="إيقاف"><i class="fas fa-ban text-yellow-500"></i></button>
                        <button onclick="updateDoctorStatus(${id}, 'delete', '${csrf}')" class="u-btn-icon" title="حذف"><i class="fas fa-trash text-red-500"></i></button>
                    `;
                } else if (data.new_status === 'suspended') {
                    badge.className = 'u-badge u-badge-danger';
                    badge.textContent = 'suspended';
                    btns.innerHTML = `
                        <a href="edit_doctor.php?id=${id}" class="u-btn-icon" title="تعديل"><i class="fas fa-edit text-blue-500"></i></a>
                        <button onclick="updateDoctorStatus(${id}, 'approve', '${csrf}')" class="u-btn-icon" title="اعتماد"><i class="fas fa-check text-green-500"></i></button>
                        <button onclick="updateDoctorStatus(${id}, 'delete', '${csrf}')" class="u-btn-icon" title="حذف"><i class="fas fa-trash text-red-500"></i></button>
                    `;
                }
            }
            if (window.notify) {
                window.notify(data.desc || 'تم التنفيذ بنجاح!', true);
            } else if (window.uNotify) {
                uNotify({ type: 'success', text: data.desc || 'تم التنفيذ بنجاح!' });
            }
        } else {
            if (window.notify) {
                window.notify(data.error || 'حدث خطأ غير معروف', false);
            } else if (window.uNotify) {
                uNotify({ type: 'error', text: data.error || 'حدث خطأ غير معروف' });
            } else {
                alert(data.error || 'حدث خطأ غير معروف');
            }
        }
    })
    .catch(err => {
        console.error(err);
        if (window.notify) {
            window.notify('خطأ في الاتصال بالخادم', false);
        } else if (window.uNotify) {
            uNotify({ type: 'error', text: 'خطأ في الاتصال بالخادم' });
        } else {
            alert('خطأ في الاتصال بالخادم');
        }
    });
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
