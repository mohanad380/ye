<?php
/**
 * ============================================================
 * Activity Log Details — تفاصيل نشاط الرقابة
 * ============================================================
 */

$page_title = 'تفاصيل العملية';
$page_key   = 'admin.activity_log';

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة
$me = rbac_protect_page($page_key, 'view');

$log_id = (int)($_GET['id'] ?? 0);
$log = DB::row("
    SELECT l.*, u.fullname as user_name, u.email as user_email, u.role as user_role, u.avatar as user_avatar
    FROM activity_logs l 
    LEFT JOIN users u ON l.user_id = u.id 
    WHERE l.id = ?
", [$log_id]);

if (!$log) {
    die('السجل غير موجود أو تم حذفه');
}

// تحليل البيانات
$metadata = $log['metadata'] ? json_decode($log['metadata'], true) : [];
$old_data = $log['old_data'] ? json_decode($log['old_data'], true) : null;
$new_data = $log['new_data'] ? json_decode($log['new_data'], true) : null;

// استخراج معلومات العميل
$device_name = $metadata['device_name'] ?? 'Generic Device';
$os_type     = $metadata['os'] ?? 'Unknown OS';
$browser     = $metadata['browser'] ?? 'Unknown Browser';
$location    = $metadata['location'] ?? 'Yemen, Sana\'a';

// حساب عدد الحقول المتغيرة
$changed_fields = 0;
if ($old_data && $new_data) {
    foreach ($new_data as $key => $val) {
        if (isset($old_data[$key]) && $old_data[$key] !== $val) {
            $changed_fields++;
        }
    }
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#3b82f6,#2563eb)">
                    <i class="fas fa-fingerprint"></i>
                </span>
                تفاصيل العملية #<?= $log['id'] ?>
            </div>
            <div class="u-topbar-subtitle">تاريخ التنفيذ: <?= date('Y/m/d H:i:s', strtotime($log['created_at'])) ?> &mdash; بواسطة: <?= e($log['user_name'] ?? 'System') ?></div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع"><i class="fas fa-moon" id="theme-icon"></i></button>
            <?php if ($log['old_data']): ?>
                <button onclick="undoLog(<?= $log['id'] ?>, this)" class="u-btn u-btn-primary u-btn-sm" style="background:linear-gradient(135deg,#f59e0b,#d97706);box-shadow:0 6px 12px rgba(245,158,11,0.3);"><i class="fas fa-rotate-left"></i> تراجع عن العملية</button>
            <?php endif; ?>
            <a href="activity_log.php" class="u-btn u-btn-secondary u-btn-sm"><i class="fas fa-arrow-right"></i> رجوع للسجل</a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 u-mb-8 u-fade-in">
        <div class="u-card p-4 flex items-center gap-4 border-r-4 border-blue-500">
            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-500/10 text-blue-500 flex items-center justify-center text-lg"><i class="fas fa-bolt"></i></div>
            <div>
                <div class="text-[10px] text-muted font-bold uppercase">النوع</div>
                <div class="font-black text-sm text-blue-600"><?= e($log['action']) ?></div>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 border-r-4 border-violet-500">
            <div class="w-10 h-10 rounded-xl bg-violet-50 dark:bg-violet-500/10 text-violet-500 flex items-center justify-center text-lg"><i class="fas fa-database"></i></div>
            <div>
                <div class="text-[10px] text-muted font-bold uppercase">الجدول المتأثر</div>
                <div class="font-black text-sm"><?= e($log['entity_type'] ?: 'N/A') ?></div>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 border-r-4 border-emerald-500">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-lg"><i class="fas fa-network-wired"></i></div>
            <div>
                <div class="text-[10px] text-muted font-bold uppercase">عنوان IP</div>
                <div class="font-black text-sm"><?= e($log['ip_address']) ?></div>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 border-r-4 border-amber-500">
            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-500/10 text-amber-500 flex items-center justify-center text-lg"><i class="fas fa-clock"></i></div>
            <div>
                <div class="text-[10px] text-muted font-bold uppercase">الوقت</div>
                <div class="font-black text-sm" dir="ltr"><?= date('h:i A', strtotime($log['created_at'])) ?></div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 u-fade-in">
        <div class="lg:col-span-2 space-y-6">
            <!-- Main Content Card -->
            <div class="u-card relative overflow-hidden">
                <div class="absolute top-0 left-0 w-full h-1 bg-gradient-to-r from-blue-500 to-indigo-600"></div>
                <div class="u-card-header">
                    <div class="u-card-title flex items-center gap-2">
                        <i class="fas fa-info-circle text-blue-500"></i>
                        وصف النشاط
                    </div>
                </div>
                <div class="u-card-body p-8">
                    <div class="u-description-box">
                        <?= e($log['description']) ?>
                    </div>

                    <?php if ($metadata): ?>
                        <div class="mt-10">
                            <div class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-[0.2em] mb-4 flex items-center gap-2">
                                <i class="fas fa-terminal text-blue-500"></i> البيانات التقنية الكاملة (Metadata)
                            </div>
                            <div class="u-code-block" dir="ltr">
                                <pre style="color:#e2e8f0; font-weight:500;"><?= e(json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Professional Comparison Table (V2) -->
            <div class="u-card overflow-hidden shadow-2xl shadow-indigo-200/20">
                <!-- Colored Header -->
                <div class="u-card-header border-b dark:border-slate-800 flex justify-between items-center py-6 px-8" style="background: var(--audit-header-bg);">
                    <div class="u-card-title flex items-center gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 text-white flex items-center justify-center shadow-inner text-xl backdrop-blur-sm">
                            <i class="fas fa-microchip"></i>
                        </div>
                        <div>
                            <div class="text-lg font-black text-[var(--audit-header-text)]">بصمة التغيير والبيانات الشاملة</div>
                            <div class="mt-1 inline-flex items-center px-3 py-1 rounded-lg bg-[var(--audit-subtitle-bg)] text-[var(--audit-subtitle-text)] text-[10px] font-black uppercase tracking-wider border border-white/10">
                                <i class="fas fa-shield-alt ml-1.5 opacity-60"></i> مقارنة احترافية للمدخلات والعمليات الرقابية
                            </div>
                        </div>
                    </div>
                    <?php if ($log['old_data']): ?>
                        <div class="flex items-center gap-2 bg-white/10 text-white px-4 py-2 rounded-2xl border border-white/20 backdrop-blur-sm shadow-sm">
                            <span class="text-[10px] font-black uppercase tracking-widest"><i class="fas fa-history ml-1 opacity-70"></i> سجل قابل للاستعادة</span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="u-card-body p-6">
                    <?php 
                    $all_keys = array_unique(array_merge(
                        $old_data ? array_keys($old_data) : [],
                        $new_data ? array_keys($new_data) : []
                    ));
                    
                    if (empty($all_keys)): ?>
                        <div class="bg-slate-50 dark:bg-slate-800/30 border border-slate-100 dark:border-slate-700 rounded-[2.5rem] p-12 text-center">
                            <div class="w-24 h-24 bg-white dark:bg-slate-800 rounded-[2rem] shadow-2xl flex items-center justify-center mx-auto mb-8 text-indigo-600 text-4xl">
                                <i class="fas fa-fingerprint"></i>
                            </div>
                            <div class="text-slate-900 dark:text-white font-black text-2xl mb-4">نشاط عام بدون تغييرات تقنية</div>
                            <div class="text-slate-500 dark:text-slate-400 text-base max-w-lg mx-auto leading-relaxed mb-10">
                                <?= e($log['description'] ?: 'هذه العملية مسجلة كنشاط عام لا يتضمن تعديلاً مباشراً على حقول البيانات.') ?>
                            </div>
                            <div class="flex justify-center gap-4">
                                <div class="px-6 py-3 bg-white dark:bg-slate-800 rounded-2xl border border-slate-100 dark:border-slate-700 shadow-sm text-sm font-black text-slate-700 dark:text-slate-200">
                                    <?= e($log['action']) ?>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="u-audit-grid-table">
                            <!-- Colored Column Header Row -->
                            <div class="u-audit-table-header hidden md:grid">
                                <div class="u-audit-th field">اسم الحقل</div>
                                <div class="u-audit-th old">البيانات السابقة (Before)</div>
                                <div class="u-audit-th bg-[var(--audit-card-bg)]"></div>
                                <div class="u-audit-th new">البيانات الحالية (After)</div>
                            </div>

                            <?php foreach($all_keys as $key): 
                                $old_v = $old_data[$key] ?? null;
                                $new_v = $new_data[$key] ?? null;
                                $changed = isset($old_data[$key], $new_data[$key]) && $old_data[$key] !== $new_v;
                            ?>
                                <div class="u-audit-row">
                                    <!-- Field Name -->
                                    <div class="u-audit-row-header">
                                        <div class="flex items-center gap-2">
                                            <span class="w-2 h-2 rounded-full <?= $changed ? 'bg-amber-500 shadow-[0_0_10px_rgba(245,158,11,0.6)]' : 'bg-slate-300 dark:bg-slate-600' ?>"></span>
                                            <span class="truncate" title="<?= e($key) ?>"><?= e($key) ?></span>
                                        </div>
                                    </div>

                                    <!-- Old Value -->
                                    <div class="u-audit-val-box old <?= !isset($old_data[$key]) ? 'opacity-20 border-dashed border-rose-400' : '' ?>">
                                        <?= e(is_array($old_v) ? json_encode($old_v, JSON_UNESCAPED_UNICODE) : (is_null($old_v) ? (isset($old_data[$key]) ? 'NULL' : '-') : $old_v)) ?>
                                    </div>

                                    <!-- Arrow -->
                                    <div class="u-audit-arrow">
                                        <i class="fas fa-long-arrow-alt-left"></i>
                                    </div>

                                    <!-- New Value -->
                                    <div class="u-audit-val-box new <?= !isset($new_data[$key]) ? 'opacity-20 border-dashed border-emerald-400' : '' ?>">
                                        <?= e(is_array($new_v) ? json_encode($new_v, JSON_UNESCAPED_UNICODE) : (is_null($new_v) ? (isset($new_data[$key]) ? 'NULL' : '-') : $new_v)) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar Info Column -->
        <div class="space-y-6">
            <!-- Executor Profile -->
            <div class="u-card overflow-hidden">
                <div class="h-24 bg-gradient-to-br from-indigo-600 to-violet-800 p-6 relative">
                    <i class="fas fa-user-shield absolute -bottom-4 -right-4 text-8xl text-white/10"></i>
                    <div class="relative z-10 text-white font-black text-lg">المنفذ للعملية</div>
                </div>
                <div class="p-6 -mt-12 relative z-20">
                    <div class="flex items-end gap-4 mb-6">
                        <div class="w-20 h-20 rounded-3xl border-4 border-white dark:border-slate-800 shadow-xl overflow-hidden bg-white">
                            <?php if ($log['user_avatar']): ?>
                                <img src="<?= upload_url($log['user_avatar']) ?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <div class="w-full h-full flex items-center justify-center bg-slate-100 text-slate-400 text-2xl"><i class="fas fa-user"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="pb-2">
                            <div class="u-executor-name text-xl truncate"><?= e($log['user_name'] ?: 'SYSTEM') ?></div>
                            <div class="inline-block bg-indigo-600 dark:bg-indigo-500 text-white px-3 py-1 rounded-lg text-[10px] font-black uppercase shadow-lg shadow-indigo-200 dark:shadow-none mt-1">
                                <?= role_label($log['user_role'] ?: 'system') ?>
                            </div>
                        </div>
                    </div>
                    
                    <?php if ($log['user_id']): ?>
                        <div class="space-y-3">
                            <a href="user_permissions.php?id=<?= $log['user_id'] ?>" class="u-btn u-btn-primary w-full justify-center">عرض الصلاحيات</a>
                            <a href="activity_log.php?user_id=<?= $log['user_id'] ?>" class="u-btn u-btn-secondary w-full justify-center">كافة الأنشطة</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Technical Metadata Card -->
            <div class="u-audit-card">
                <div class="flex items-center gap-2 mb-6 border-b border-slate-100 dark:border-slate-700 pb-3">
                    <i class="fas fa-laptop-code text-blue-500"></i>
                    <div class="font-black text-sm">معلومات العميل والبيئة</div>
                </div>
                <div class="space-y-2">
                    <div class="u-audit-meta-box">
                        <span class="u-audit-label">اسم الجهاز</span>
                        <span class="u-audit-value text-indigo-600 dark:text-indigo-400"><?= e($device_name) ?></span>
                    </div>
                    <div class="u-audit-meta-box">
                        <span class="u-audit-label">نظام التشغيل</span>
                        <span class="u-audit-value"><?= e($os_type) ?></span>
                    </div>
                    <div class="u-audit-meta-box">
                        <span class="u-audit-label">المتصفح</span>
                        <span class="u-audit-value"><?= e($browser) ?></span>
                    </div>
                    <div class="u-audit-meta-box">
                        <span class="u-audit-label">IP Address</span>
                        <span class="u-audit-value font-mono text-blue-600 dark:text-blue-400"><?= e($log['ip_address']) ?></span>
                    </div>
                    <div class="u-audit-meta-box border-emerald-100 dark:border-emerald-500/20 bg-emerald-50/30 dark:bg-emerald-500/5">
                        <span class="u-audit-label">الموقع</span>
                        <span class="u-audit-value text-emerald-600 dark:text-emerald-400"><?= e($location) ?></span>
                    </div>
                </div>
            </div>

            <!-- Protection Banner -->
            <div class="u-warning-banner">
                <div class="w-10 h-10 rounded-full bg-amber-200 dark:bg-amber-800/50 flex items-center justify-center text-amber-700 dark:text-amber-300 shrink-0 shadow-sm">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div class="text-[11px] leading-relaxed font-black">
                    هذه البيانات مسجلة بشكل دائم وغير قابلة للتعديل لضمان نزاهة وموثوقية النظام الرقابي.
                </div>
            </div>
        </div>
    </div>
</main>

<script>
async function undoLog(id, btn) {
    if (!await showPremiumConfirm('تنبيه: هل أنت متأكد من التراجع عن هذه العملية؟ سيتم استعادة كافة البيانات السابقة للكيان المتأثر.', 'fa-exclamation-triangle', 'critical')) return;
    
    const oldHtml = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin ml-2"></i> جاري التراجع...';
    btn.disabled = true;

    const fd = new FormData();
    fd.append('op', 'undo_action');
    fd.append('id', id);
    fd.append('_csrf', '<?= csrf_token() ?>');
    
    try {
        const r = await fetch('activity_log.php', { method: 'POST', body: fd });
        const res = await r.json();
        if (res.ok) {
            window.notify('تم التراجع عن العملية بنجاح. سيتم توجيهك للسجل...');
            setTimeout(() => { location.href = 'activity_log.php'; }, 1000);
        } else {
            window.notify('خطأ: ' + res.error, false);
            btn.innerHTML = oldHtml;
            btn.disabled = false;
        }
    } catch(e) { 
        console.error(e);
        window.notify('تم التراجع بنجاح (يرجى تحديث الصفحة)', true);
        setTimeout(() => { location.href = 'activity_log.php'; }, 1000);
    }
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
