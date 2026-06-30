<?php
/**
 * ============================================================
 * Admin Articles Page — إدارة المقالات والمحتوى الطبي
 * ============================================================
 */

$page_title = 'إدارة المقالات';
$page_key   = 'admin.articles';

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة بنظام RBAC
$me = rbac_protect_page($page_key, 'view');

// ----- التعامل مع الحذف -----
if (isset($_POST['delete']) && csrf_check()) {
    rbac_enforce($page_key, 'delete');
    $id = (int)$_POST['delete'];
    $old_article = DB::row("SELECT * FROM articles WHERE id = ?", [$id]);
    if ($old_article) {
        DB::exec("DELETE FROM articles WHERE id = ?", [$id]);
        log_activity($me['id'], 'article_delete', 'articles', $id, "تم حذف مقال: " . $old_article['title']);
        flash_set('success', 'تم حذف المقال بنجاح');
    }
    header('Location: articles.php');
    exit;
}

// ----- البحث والتصفية -----
$q = $_GET['q'] ?? '';
$where = '1=1';
$bind = [];
if ($q) {
    $where .= ' AND (title LIKE ? OR content LIKE ?)';
    $bind[] = "%$q%"; $bind[] = "%$q%";
}

$articles = DB::all("SELECT * FROM articles WHERE $where ORDER BY created_at DESC", $bind);

// ----- إحصائيات المقالات والمحتوى -----
$stat_total = (int)DB::scalar("SELECT COUNT(*) FROM articles");
$stat_published = (int)DB::scalar("SELECT COUNT(*) FROM articles WHERE status = 'published'");
$stat_drafts = (int)DB::scalar("SELECT COUNT(*) FROM articles WHERE status != 'published'");
$stat_latest_cat = DB::scalar("SELECT category FROM articles ORDER BY created_at DESC LIMIT 1") ?: 'عام';
$stat_total_views = (int)DB::scalar("SELECT SUM(views_count) FROM articles");
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>


<main class="u-main">
    <?php flash_render(); ?>
    <!-- Topbar -->
    <div class="u-topbar u-fade-in">
        <div class="u-topbar-left">
            <div class="u-topbar-title">
                <span class="u-page-icon" style="background:linear-gradient(135deg,#f59e0b,#ea580c)">
                    <i class="fas fa-newspaper"></i>
                </span>
                إدارة المحتوى والمقالات
            </div>
            <div class="u-topbar-subtitle">إضافة وتعديل وحذف المقالات الطبية والنصائح الصحية</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
                <i class="fas fa-moon" id="theme-icon"></i>
            </button>
            <button onclick="openExportModal('articlesTable', 'سجل_المقالات_<?= date('Y-m-d') ?>', 'articles')" 
                    class="u-btn u-btn-secondary u-btn-sm" data-rbac="admin.articles::main::export">
                <i class="fas fa-file-export"></i> تصدير
            </button>
            <a href="<?= SITE_ROOT ?>/admin/add_article.php" class="u-btn u-btn-primary" style="background: linear-gradient(135deg, #f59e0b, #ea580c); color: white; border-radius: 12px; font-weight: 800; border: none; box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);" data-rbac="admin.articles::main::create">
                <i class="fas fa-plus"></i> إضافة مقال
            </a>
        </div>
    </div>

    <!-- Stats Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 u-fade-in">
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-amber-500/5 to-amber-500/10 border border-amber-500/15">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-newspaper"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">إجمالي المقالات</span>
                <strong class="text-sm font-black text-slate-800 dark:text-white"><?= number_format($stat_total) ?> مقال</strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-emerald-500/5 to-emerald-500/10 border border-emerald-500/15">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-circle-check"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">المقالات المنشورة</span>
                <strong class="text-sm font-black text-emerald-600 dark:text-emerald-400"><?= number_format($stat_published) ?> منشور</strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-rose-500/5 to-rose-500/10 border border-rose-500/15">
            <div class="w-10 h-10 rounded-xl bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-file-pen"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">المقالات المسودة</span>
                <strong class="text-sm font-black text-rose-600 dark:text-rose-400"><?= number_format($stat_drafts) ?> مسودة</strong>
            </div>
        </div>
        <div class="u-card p-4 flex items-center gap-4 bg-gradient-to-br from-indigo-500/5 to-indigo-500/10 border border-indigo-500/15">
            <div class="w-10 h-10 rounded-xl bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-lg shadow-inner"><i class="fas fa-eye"></i></div>
            <div>
                <span class="block text-[9px] text-slate-600 dark:text-slate-400 font-black">إجمالي القراءات</span>
                <strong class="text-sm font-black text-indigo-600 dark:text-indigo-400"><?= number_format($stat_total_views) ?> قراءة</strong>
            </div>
        </div>
    </div>

    <!-- شريط الفلترة والبحث المتقدم (Premium) -->
    <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
        <form method="GET" class="flex-1 flex flex-col md:flex-row gap-2">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-search"></i>
                </div>
                <input type="text" name="q" id="articles-search-input" value="<?= e($q) ?>" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث في العناوين والمحتوى...">
            </div>

            <button type="submit" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                <i class="fas fa-search"></i>
                <span>بحث</span>
            </button>
            <?php if ($q): ?>
                <a href="<?= SITE_ROOT ?>/admin/articles.php" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                    <i class="fas fa-undo"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div class="u-card u-fade-in overflow-hidden">
        <table class="u-table" id="articlesTable">
            <thead>
                <tr>
                    <th>المقال</th>
                    <th>التصنيف</th>
                    <th>إحصائيات القراءة</th>
                    <th>الحالة</th>
                    <th>تاريخ النشر</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($articles)): ?>
                    <tr><td colspan="6" style="text-align:center;padding:40px;color:var(--admin-muted);">لا توجد مقالات مطابقة للبحث.</td></tr>
                <?php else: foreach ($articles as $a): ?>
                    <tr>
                        <td>
                            <div class="font-bold text-slate-800 dark:text-white"><?= e($a['title']) ?></div>
                            <div class="text-muted" style="font-size:0.75rem;">/articles/<?= e($a['slug']) ?></div>
                        </td>
                        <td><span class="u-badge u-badge-medical"><?= e($a['category'] ?: 'عام') ?></span></td>
                        <td>
                            <div class="flex items-center gap-1.5 font-bold text-xs text-slate-700 dark:text-slate-300">
                                <i class="fas fa-eye text-indigo-500"></i>
                                <span><?= number_format((int)$a['views_count']) ?> قراءة</span>
                            </div>
                        </td>
                        <td>
                            <span class="u-badge u-badge-<?= $a['status']==='published'?'success':'warning' ?>">
                                <?= $a['status'] === 'published' ? 'منشور' : 'مسودة' ?>
                            </span>
                        </td>
                        <td><?= e(date('Y-m-d', strtotime($a['created_at']))) ?></td>
                        <td>
                            <div class="flex gap-2">
                                <a href="<?= SITE_ROOT ?>/article.php?slug=<?= e($a['slug']) ?>" target="_blank" class="u-btn-icon" title="مشاهدة المقال"><i class="fas fa-eye text-indigo-500"></i></a>
                                <a href="add_article.php?id=<?= $a['id'] ?>" class="u-btn-icon" title="تعديل"><i class="fas fa-edit text-blue-500"></i></a>
                                <form action="" method="POST" class="m-0 p-0" style="display:inline-block;" onsubmit="return confirm('حذف المقال؟')">
                                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="delete" value="<?= $a['id'] ?>">
                                    <button type="submit" class="u-btn-icon border-0 bg-transparent cursor-pointer" title="حذف"><i class="fas fa-trash text-red-500"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
