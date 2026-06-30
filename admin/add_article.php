<?php
/**
 * ============================================================
 * Admin Add/Edit Article Page — إضافة وتعديل المقالات
 * ============================================================
 */

$page_title = 'إدارة المحتوى والمقالات';
$page_key   = 'admin.articles';

require_once __DIR__ . '/../includes/_unified_header.php';

// 🛡️ حماية الصفحة
$me = rbac_protect_page($page_key, 'edit');

$id = $_GET['id'] ?? null;
$article = $id ? DB::first("SELECT * FROM articles WHERE id = ?", [(int)$id]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check()) {
    $title    = trim($_POST['title']);
    $category = trim($_POST['category']);
    $excerpt  = trim($_POST['excerpt']);
    $content  = $_POST['content'];
    $status   = $_POST['status'];
    $slug     = $_POST['slug'] ?: rbac_slugify($title);
    $image    = $_POST['cover_image'];

    try {
        if ($id) {
            DB::exec("UPDATE articles SET title=?, slug=?, category=?, excerpt=?, content=?, status=?, cover_image=?, updated_at=NOW() WHERE id=?", 
                [$title, $slug, $category, $excerpt, $content, $status, $image, $id]);
            log_activity($me['id'], 'article_update', 'articles', $id, "تعديل مقال: $title");
            flash_set('success', 'تم تحديث المقال بنجاح');
        } else {
            DB::exec("INSERT INTO articles (title, slug, category, excerpt, content, status, cover_image, author_id) VALUES (?,?,?,?,?,?,?,?)",
                [$title, $slug, $category, $excerpt, $content, $status, $image, $me['id']]);
            flash_set('success', 'تم إضافة المقال بنجاح');
        }
        header('Location: articles.php');
        exit;
    } catch (Exception $e) { $err = $e->getMessage(); }
}

function rbac_slugify($text) {
    return strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $text), '-'));
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">
    <div class="u-topbar u-fade-in">
        <div>
            <div class="u-topbar-title">
                <i class="fas fa-edit" style="color:var(--accent-orange);margin-left:8px;"></i>
                <?= $id ? 'تعديل المقال' : 'إضافة مقال جديد' ?>
            </div>
            <div class="text-muted" style="font-size:0.8rem;">تأكد من مراجعة المحتوى قبل النشر</div>
        </div>
        <div class="u-topbar-actions">
            <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع"><i class="fas fa-moon" id="theme-icon"></i></button>
            <a href="articles.php" class="u-btn u-btn-secondary u-btn-sm"><i class="fas fa-arrow-right"></i> رجوع للمقالات</a>
        </div>
    </div>

    <form method="POST" class="u-fade-in">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2 space-y-6">
                <div class="u-card">
                    <div class="u-card-header"><div class="u-card-title">محتوى المقال</div></div>
                    <div class="u-card-body space-y-4">
                        <div>
                            <label class="u-label">عنوان المقال *</label>
                            <input name="title" value="<?= e($article['title'] ?? '') ?>" required class="u-input" placeholder="أدخل عنواناً جذاباً...">
                        </div>
                        <div>
                            <label class="u-label">المحتوى الكامل (يدعم HTML) *</label>
                            <textarea name="content" rows="15" required class="u-input" style="font-family:monospace;font-size:0.9rem;"><?= e($article['content'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="space-y-6">
                <div class="u-card">
                    <div class="u-card-header"><div class="u-card-title">إعدادات النشر</div></div>
                    <div class="u-card-body space-y-4">
                        <div>
                            <label class="u-label">الحالة</label>
                            <select name="status" class="u-input">
                                <option value="published" <?= ($article['status']??'')==='published'?'selected':'' ?>>منشور (علني)</option>
                                <option value="draft" <?= ($article['status']??'')==='draft'?'selected':'' ?>>مسودة (خاص)</option>
                            </select>
                        </div>
                        <div>
                            <label class="u-label">التصنيف</label>
                            <input name="category" value="<?= e($article['category'] ?? 'نصائح طبية') ?>" class="u-input">
                        </div>
                        <div>
                            <label class="u-label">رابط صورة الغلاف</label>
                            <input name="cover_image" value="<?= e($article['cover_image'] ?? '') ?>" class="u-input" placeholder="https://...">
                        </div>
                    </div>
                </div>

                <div class="u-card">
                    <div class="u-card-header"><div class="u-card-title">الرابط المخصص (SEO)</div></div>
                    <div class="u-card-body">
                        <input name="slug" value="<?= e($article['slug'] ?? '') ?>" class="u-input" placeholder="article-url-slug">
                        <p class="text-muted" style="font-size:0.65rem;margin-top:8px;">اتركه فارغاً ليتم توليده تلقائياً من العنوان.</p>
                    </div>
                </div>

                <button type="submit" class="u-btn u-btn-primary w-full shadow-lg" style="height:50px;font-size:1rem;">
                    <i class="fas fa-save"></i> <?= $id ? 'تحديث المقال' : 'نشر المقال الآن' ?>
                </button>
            </div>
        </div>
    </form>
</main>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
