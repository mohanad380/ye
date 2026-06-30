<?php
$page_title = 'إدارة المرفقات';
$page_key = 'admin.attachments';

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/services_loader.php';
require_once __DIR__ . '/../includes/permissions_middleware.php';

$me = require_login();
if (!in_array($me['role'] ?? '', ['super_admin', 'admin', 'moderator'], true) && !rbac_can($me, $page_key, 'view')) {
    header('Location: ' . SITE_ROOT . '/403.php?page=' . $page_key);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!csrf_check()) { echo json_encode(['error' => 'CSRF Fail']); exit; }
    if (!rbac_can($me, $page_key, 'delete')) { echo json_encode(['error' => 'لا تملك صلاحية الحذف']); exit; }

    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $source = $_POST['source'] ?? '';

    if ($op === 'delete' && $id > 0 && in_array($source, ['consultation', 'prescription'], true)) {
        if ($source === 'consultation') {
            $row = DB::row("SELECT attachment_path FROM medical_consultation_messages WHERE id=?", [$id]);
            if ($row) {
                $path = $row['attachment_path'];
                if ($path) {
                    $file = realpath(__DIR__ . '/../' . ltrim($path, '/'));
                    if ($file && strpos($file, realpath(__DIR__ . '/../')) === 0 && is_file($file)) {
                        @unlink($file);
                    }
                }
                DB::exec("UPDATE medical_consultation_messages SET attachment_path=NULL, attachment_type=NULL WHERE id=?", [$id]);
                log_activity($me['id'], 'delete_consultation_attachment', 'medical_consultation_messages', $id, 'حذف مرفق استشارة');
            }
        } else {
            $row = DB::row("SELECT prescription_path FROM pharmacy_orders WHERE id=?", [$id]);
            if ($row) {
                $path = $row['prescription_path'];
                if ($path) {
                    $file = realpath(__DIR__ . '/../' . ltrim($path, '/'));
                    if ($file && strpos($file, realpath(__DIR__ . '/../')) === 0 && is_file($file)) {
                        @unlink($file);
                    }
                }
                DB::exec("UPDATE pharmacy_orders SET prescription_path=NULL WHERE id=?", [$id]);
                log_activity($me['id'], 'delete_prescription_attachment', 'pharmacy_orders', $id, 'حذف وصفة طبية من الطلب');
            }
        }

        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['error' => 'طلب غير صالح']);
    exit;
}

$q = trim($_GET['q'] ?? '');
$source_filter = $_GET['type'] ?? '';
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(u.fullname LIKE ? OR c.subject LIKE ? OR h.name_ar LIKE ? OR m.attachment_path LIKE ? OR o.prescription_path LIKE ?)';
    $like = "%$q%";
    $params = array_fill(0, 5, $like);
}
$source_sql = '';
if ($source_filter === 'consultation') {
    $source_sql = 'WHERE source = "consultation"';
} elseif ($source_filter === 'prescription') {
    $source_sql = 'WHERE source = "prescription"';
}

$searchCondition = $q !== '' ? 'AND (u.fullname LIKE ? OR c.subject LIKE ? OR h.name_ar LIKE ? OR m.attachment_path LIKE ? OR o.prescription_path LIKE ?)' : '';
$params_consult = $params;
$params_presc = $params;

$attachments = DB::all(
    "SELECT source, id, path, file_type, parent_id, parent_title, user_name, created_at FROM (
        SELECT 'consultation' AS source,
               m.id,
               m.attachment_path AS path,
               COALESCE(m.attachment_type, 'attachment') AS file_type,
               c.id AS parent_id,
               c.subject AS parent_title,
               u.fullname AS user_name,
               m.created_at
        FROM medical_consultation_messages m
        JOIN medical_consultations c ON c.id=m.consultation_id
        JOIN users u ON u.id=m.user_id
        WHERE m.attachment_path IS NOT NULL $searchCondition
        UNION ALL
        SELECT 'prescription' AS source,
               o.id,
               o.prescription_path AS path,
               'prescription' AS file_type,
               o.id AS parent_id,
               h.name_ar AS parent_title,
               u.fullname AS user_name,
               o.created_at
        FROM pharmacy_orders o
        JOIN hospitals h ON h.id=o.pharmacy_id
        JOIN users u ON u.id=o.user_id
        WHERE o.prescription_path IS NOT NULL $searchCondition
    ) AS attachments
    $source_sql
    ORDER BY created_at DESC
    LIMIT 200",
    array_merge($params_consult, $params_presc)
);

$consultation_attachments = (int)DB::scalar("SELECT COUNT(*) FROM medical_consultation_messages WHERE attachment_path IS NOT NULL");
$prescription_attachments = (int)DB::scalar("SELECT COUNT(*) FROM pharmacy_orders WHERE prescription_path IS NOT NULL");
$total_attachments = $consultation_attachments + $prescription_attachments;

require_once __DIR__ . '/../includes/_unified_header.php';
$current_user = $me;
include __DIR__ . '/_unified_sidebar.php';
?>
<main class="u-main">
  <div class="container mx-auto px-4 py-8 max-w-6xl">
    <div class="u-topbar u-fade-in">
      <div class="u-topbar-left">
        <div class="u-topbar-title">
          <span class="u-page-icon" style="background:linear-gradient(135deg,#0ea5e9,#22c55e)">
            <i class="fas fa-paperclip"></i>
          </span>
          إدارة المرفقات
        </div>
        <div class="u-topbar-subtitle">راجع وحذف ملفات الاستشارات والوصفات من لوحة واحدة.</div>
      </div>
      <div class="u-topbar-actions">
        <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
          <i class="fas fa-moon" id="theme-icon"></i>
        </button>
        <button type="button" onclick="window.location.reload()" class="u-btn u-btn-secondary u-btn-sm">
          <i class="fas fa-sync-alt"></i> تحديث
        </button>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mt-6 mb-8 u-fade-in">
      <div class="u-card overflow-hidden">
        <div class="u-card-body p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-sky-500/10 text-sky-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-folder-open"></i></div>
          <div>
            <div class="text-[10px] uppercase font-bold text-slate-500 tracking-wider">إجمالي المرفقات</div>
            <div class="text-2xl font-black text-slate-900 dark:text-white"><?= number_format($total_attachments) ?></div>
          </div>
        </div>
      </div>
      <div class="u-card overflow-hidden">
        <div class="u-card-body p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-file-medical"></i></div>
          <div>
            <div class="text-[10px] uppercase font-bold text-slate-500 tracking-wider">مرفقات الاستشارات</div>
            <div class="text-2xl font-black text-slate-900 dark:text-white"><?= number_format($consultation_attachments) ?></div>
          </div>
        </div>
      </div>
      <div class="u-card overflow-hidden">
        <div class="u-card-body p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-purple-500/10 text-purple-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-prescription-bottle-medical"></i></div>
          <div>
            <div class="text-[10px] uppercase font-bold text-slate-500 tracking-wider">الوصفات الطبية</div>
            <div class="text-2xl font-black text-slate-900 dark:text-white"><?= number_format($prescription_attachments) ?></div>
          </div>
        </div>
      </div>
      <div class="u-card overflow-hidden">
        <div class="u-card-body p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-search"></i></div>
          <div>
            <div class="text-[10px] uppercase font-bold text-slate-500 tracking-wider">المعروضة الآن</div>
            <div class="text-2xl font-black text-slate-900 dark:text-white"><?= number_format(count($attachments)) ?></div>
          </div>
        </div>
      </div>
    </div>

    <div class="u-card u-mb-4">
      <div class="u-card-body">
        <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-4 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
          <form id="attachmentsFilterForm" class="flex-1 flex flex-col md:flex-row gap-2">
            <div class="relative flex-1">
              <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                <i class="fas fa-search"></i>
              </div>
              <input type="search" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" data-ops-search placeholder="بحث باسم المستخدم، الاستشارة، الصيدلية أو مسار الملف" value="<?= e($q) ?>">
            </div>

            <div class="w-full md:w-48 relative">
              <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                <i class="fas fa-filter"></i>
              </div>
              <select class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" data-ops-source>
                <option value="">كل الأنواع</option>
                <option value="consultation" <?= $source_filter==='consultation'?'selected':'' ?>>مرفقات الاستشارات</option>
                <option value="prescription" <?= $source_filter==='prescription'?'selected':'' ?>>الوصفات الطبية</option>
              </select>
            </div>

            <div class="w-full md:w-48 relative">
              <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                <i class="fas fa-sort"></i>
              </div>
              <select class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" data-ops-sort>
                <option value="recent">الأحدث أولاً</option>
                <option value="oldest">الأقدم أولاً</option>
              </select>
            </div>

            <button type="button" onclick="applyAttachmentFilters()" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
              <i class="fas fa-filter"></i>
              <span>تصفية</span>
            </button>
            <button type="button" onclick="resetAttachmentFilters()" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-6 py-3 rounded-xl font-bold transition-all flex justify-center items-center gap-2">
              <i class="fas fa-rotate-right"></i>
              <span>إعادة ضبط</span>
            </button>
          </form>
        </div>
        <div id="attachmentsSummary" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600">
          <div>عرض <span id="attachmentsCountValue" class="font-black"><?= number_format(count($attachments)) ?></span> من <span class="font-black"><?= number_format($total_attachments) ?></span> مرفقات</div>
          <div>يمكنك فلترة النتائج بشكل فوري دون إعادة تحميل الصفحة.</div>
        </div>
      </div>
    </div>

  <div class="u-card overflow-hidden">
    <div class="u-table-wrap">
      <table class="u-table" id="attachmentsTable">
        <thead>
          <tr><th>نوع الملف</th><th>المستخدم</th><th>المصدر</th><th>التاريخ</th><th>إجراء</th></tr>
        </thead>
        <tbody>
          <?php foreach ($attachments as $a): ?>
            <tr data-filter-row data-source="<?= e($a['source']) ?>">
              <td>
                <div class="font-bold"><?= e($a['file_type']) ?></div>
                <div class="text-muted text-xs"><?= $a['source'] === 'consultation' ? 'مرفق استشارة' : 'وصفة صيدلية' ?></div>
              </td>
              <td><?= e($a['user_name']) ?></td>
              <td>
                <?php if ($a['source'] === 'consultation'): ?>
                  <a class="u-link" href="<?= SITE_ROOT ?>/admin/consultations.php?q=<?= (int)$a['parent_id'] ?>">استشارة #<?= (int)$a['parent_id'] ?></a>
                <?php else: ?>
                  <a class="u-link" href="<?= SITE_ROOT ?>/admin/pharmacy_orders.php?q=<?= (int)$a['parent_id'] ?>">طلب دواء #<?= (int)$a['parent_id'] ?></a>
                <?php endif; ?>
                <div class="text-muted text-xs"><?= e($a['parent_title']) ?></div>
              </td>
              <td class="text-muted text-xs"><?= e(format_date_ar($a['created_at'])) ?></td>
              <td>
                <div class="flex gap-2">
                  <a class="u-btn u-btn-secondary u-btn-sm" href="<?= SITE_ROOT . '/api/serve_file.php?file=' . urlencode(ltrim($a['path'], '/')) ?>" target="_blank"><i class="fas fa-eye"></i> عرض</a>
                  <a class="u-btn u-btn-white u-btn-sm" href="<?= SITE_ROOT . '/api/serve_file.php?file=' . urlencode(ltrim($a['path'], '/')) ?>" download><i class="fas fa-download"></i> تحميل</a>
                  <button type="button" onclick="deleteAttachment(<?= (int)$a['id'] ?>, '<?= e($a['source']) ?>')" class="u-btn u-btn-danger u-btn-sm"><i class="fas fa-trash"></i> حذف</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$attachments): ?><tr><td colspan="5" style="text-align:center;padding:40px;color:var(--admin-muted);">لا توجد مرفقات.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
function resetAttachmentFilters() {
  const toolbar = document.querySelector('[data-ops-filter="attachmentsTable"]');
  if (!toolbar) return;
  toolbar.querySelector('[data-ops-search]').value = '';
  toolbar.querySelector('[data-ops-source]').value = '';
  toolbar.querySelector('[data-ops-sort]').value = 'recent';
  applyAttachmentFilters();
}

function applyAttachmentFilters() {
  const toolbar = document.querySelector('[data-ops-filter="attachmentsTable"]');
  const table = document.getElementById('attachmentsTable');
  if (!toolbar || !table) return;
  const search = toolbar.querySelector('[data-ops-search]');
  const source = toolbar.querySelector('[data-ops-source]');
  const sort = toolbar.querySelector('[data-ops-sort]');
  const rows = Array.from(table.querySelectorAll('[data-filter-row]'));
  const q = (search.value || '').trim().toLowerCase();
  const s = source.value;

  rows.forEach(row => {
    const okText = !q || row.textContent.toLowerCase().includes(q);
    const okSource = !s || row.dataset.source === s;
    row.classList.toggle('hidden', !(okText && okSource));
  });

  if (sort && sort.value === 'oldest') {
    rows.reverse().forEach(row => table.querySelector('tbody').appendChild(row));
  } else {
    rows.forEach(row => table.querySelector('tbody').appendChild(row));
  }
  updateAttachmentCount();
}

function updateAttachmentCount() {
  const table = document.getElementById('attachmentsTable');
  if (!table) return;
  const visible = table.querySelectorAll('[data-filter-row]:not(.hidden)').length;
  const total = table.querySelectorAll('[data-filter-row]').length;
  const label = document.getElementById('attachmentsCountValue');
  if (label) label.textContent = visible.toLocaleString();
  const summary = document.getElementById('attachmentsSummary');
  if (summary) summary.textContent = `عرض ${visible.toLocaleString()} من ${total.toLocaleString()} مرفقات`;
}

document.addEventListener('DOMContentLoaded', function () {
  const toolbar = document.querySelector('[data-ops-filter="attachmentsTable"]');
  if (!toolbar) return;
  toolbar.querySelector('[data-ops-search]').addEventListener('input', applyAttachmentFilters);
  toolbar.querySelector('[data-ops-source]').addEventListener('change', applyAttachmentFilters);
  toolbar.querySelector('[data-ops-sort]').addEventListener('change', applyAttachmentFilters);
  applyAttachmentFilters();
});

async function api(data) {
  const fd = new FormData();
  fd.append('_csrf', window.CSRF_TOKEN);
  Object.entries(data).forEach(([k, v]) => fd.append(k, v ?? ''));
  const res = await fetch('', { method: 'POST', body: fd });
  return res.json();
}

async function deleteAttachment(id, source) {
  if (!confirm('هل تريد حذف هذا الملف نهائياً؟')) return;
  const res = await api({ op: 'delete', id, source });
  if (res.success) {
    window.location.reload();
  } else {
    window.notify(res.error || 'فشل الحذف', false);
  }
}
</script>
<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
