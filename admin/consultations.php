<?php
$page_title = 'إدارة الاستشارات الطبية';
$page_key = 'admin.consultations';

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/services_loader.php';
require_once __DIR__ . '/../includes/permissions_middleware.php';
require_once __DIR__ . '/../includes/consultations_schema.php';

$me = require_login();
if (!in_array($me['role'] ?? '', ['super_admin', 'admin', 'moderator', 'doctor', 'hospital'], true) && !rbac_can($me, $page_key, 'view')) {
    header('Location: ' . SITE_ROOT . '/403.php?page=' . $page_key);
    exit;
}

consultations_bootstrap_schema();

function consultation_upload(?array $file): array {
    if (!$file || empty($file['tmp_name'])) return [null, null, null];
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) return [null, null, 'تعذر رفع الملف.'];
    if (($file['size'] ?? 0) > 15 * 1024 * 1024) return [null, null, 'حجم الملف أكبر من 15MB.'];

    $allowed = [
        'image/jpeg' => ['jpg', 'image'],
        'image/png' => ['png', 'image'],
        'image/webp' => ['webp', 'image'],
        'application/pdf' => ['pdf', 'document'],
        'audio/mpeg' => ['mp3', 'audio'],
        'audio/wav' => ['wav', 'audio'],
        'video/mp4' => ['mp4', 'video'],
    ];

    try {
      $f = new finfo(FILEINFO_MIME_TYPE);
      $mime = $f->file($file['tmp_name']);
    } catch (Throwable $e) {
      $mime = mime_content_type($file['tmp_name']) ?: null;
    }
    if (!isset($allowed[$mime])) return [null, null, 'نوع الملف غير مدعوم.'];

    [$ext, $type] = $allowed[$mime];
    $dir = __DIR__ . '/../uploads/consultations/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) return [null, null, 'فشل حفظ الملف.'];
    return ['/uploads/consultations/' . $name, $type, null];
}

$is_provider = in_array($me['role'], ['doctor', 'hospital'], true);
$provider_doctor_id = null;
$provider_hospital_id = null;
if ($me['role'] === 'doctor') {
    $provider_doctor_id = (int)DB::scalar("SELECT id FROM doctors WHERE user_id=? LIMIT 1", [$me['id']]);
    if ($provider_doctor_id <= 0) $provider_doctor_id = -1;
} elseif ($me['role'] === 'hospital') {
    $provider_hospital_id = (int)DB::scalar("SELECT id FROM hospitals WHERE owner_id=? LIMIT 1", [$me['id']]);
    if ($provider_hospital_id <= 0) $provider_hospital_id = -1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!csrf_check()) { echo json_encode(['error' => 'CSRF Fail']); exit; }

    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    $scope_sql = '';
    $scope_params = [];
    if ($provider_doctor_id) { $scope_sql = ' AND doctor_id=?'; $scope_params[] = $provider_doctor_id; }
    if ($provider_hospital_id) { $scope_sql = ' AND hospital_id=?'; $scope_params[] = $provider_hospital_id; }

    if ($op === 'get' && $id > 0) {
        $consultation = DB::row("SELECT c.*, u.fullname, u.email, s.name_ar specialty_name, d.fullname_ar doctor_name, h.name_ar hospital_name
            FROM medical_consultations c
            JOIN users u ON u.id=c.user_id
            LEFT JOIN specialties s ON s.id=c.specialty_id
            LEFT JOIN doctors d ON d.id=c.doctor_id
            LEFT JOIN hospitals h ON h.id=c.hospital_id
            WHERE c.id=? $scope_sql", array_merge([$id], $scope_params));
        if (!$consultation) { echo json_encode(['error' => 'لا توجد استشارة مطابقة']); exit; }
        DB::exec("UPDATE medical_consultation_messages SET read_at=CURRENT_TIMESTAMP WHERE consultation_id=? AND is_provider_reply=0 AND read_at IS NULL", [$id]);
        $messages = DB::all("SELECT m.*, u.fullname FROM medical_consultation_messages m JOIN users u ON u.id=m.user_id WHERE m.consultation_id=? ORDER BY m.created_at ASC", [$id]);
        echo json_encode(['success' => true, 'consultation' => $consultation, 'messages' => $messages], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($op === 'reply' && $id > 0) {
        $message = trim($_POST['message'] ?? '');
        if ($message === '') { echo json_encode(['error' => 'الرسالة فارغة']); exit; }
        $row = DB::row("SELECT user_id, subject FROM medical_consultations WHERE id=? $scope_sql", array_merge([$id], $scope_params));
        if (!$row) { echo json_encode(['error' => 'لا توجد استشارة مطابقة']); exit; }
        [$attachment_path, $attachment_type, $upload_error] = consultation_upload($_FILES['attachment'] ?? null);
        if ($upload_error) { echo json_encode(['error' => $upload_error]); exit; }
        DB::exec("INSERT INTO medical_consultation_messages (consultation_id, user_id, message, attachment_path, attachment_type, is_provider_reply) VALUES (?, ?, ?, ?, ?, 1)", [$id, $me['id'], $message, $attachment_path, $attachment_type]);
        DB::exec("UPDATE medical_consultations SET status='in_progress', updated_at=CURRENT_TIMESTAMP WHERE id=?", [$id]);
        log_activity($me['id'], 'medical_consultation_provider_reply', 'medical_consultations', $id, 'رد مقدم الخدمة على الاستشارة');
        NotificationService::sendInApp($row['user_id'], 'رد على الاستشارة الطبية', "تم الرد على استشارتك #$id", '/consultations.php?id=' . $id, 'fa-comment-medical', 'consultation');
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($op === 'status' && $id > 0) {
        $status = $_POST['status'] ?? '';
        $valid = ['new','under_review','accepted','rejected','in_progress','completed','closed'];
        if (!in_array($status, $valid, true)) { echo json_encode(['error' => 'حالة غير صالحة']); exit; }
        $row = DB::row("SELECT user_id FROM medical_consultations WHERE id=? $scope_sql", array_merge([$id], $scope_params));
        if (!$row) { echo json_encode(['error' => 'لا توجد استشارة مطابقة']); exit; }
        DB::exec("UPDATE medical_consultations SET status=? WHERE id=?", [$status, $id]);
        log_activity($me['id'], 'medical_consultation_status', 'medical_consultations', $id, "تغيير حالة الاستشارة إلى $status");
        NotificationService::sendInApp($row['user_id'], 'تحديث حالة الاستشارة', "تم تحديث حالة استشارتك #$id", '/consultations.php?id=' . $id, 'fa-clipboard-check', 'consultation');
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['error' => 'طلب غير صالح']); exit;
}

$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = "(c.id=? OR c.subject LIKE ? OR u.fullname LIKE ?)";
    $params[] = (int)$q;
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($status !== '') {
    $where[] = "c.status=?";
    $params[] = $status;
}
if ($provider_doctor_id) { $where[] = 'c.doctor_id=?'; $params[] = $provider_doctor_id; }
if ($provider_hospital_id) { $where[] = 'c.hospital_id=?'; $params[] = $provider_hospital_id; }
$where_sql = implode(' AND ', $where);

$consultations = DB::all("SELECT c.*, u.fullname, s.name_ar specialty_name, d.fullname_ar doctor_name, h.name_ar hospital_name
    FROM medical_consultations c
    JOIN users u ON u.id=c.user_id
    LEFT JOIN specialties s ON s.id=c.specialty_id
    LEFT JOIN doctors d ON d.id=c.doctor_id
    LEFT JOIN hospitals h ON h.id=c.hospital_id
    WHERE $where_sql
    ORDER BY c.updated_at DESC
    LIMIT 80", $params);

$stats = [
    'new' => (int)DB::scalar("SELECT COUNT(*) FROM medical_consultations WHERE status='new'"),
    'active' => (int)DB::scalar("SELECT COUNT(*) FROM medical_consultations WHERE status IN ('under_review','accepted','in_progress')"),
    'done' => (int)DB::scalar("SELECT COUNT(*) FROM medical_consultations WHERE status IN ('completed','closed')"),
];

require_once __DIR__ . '/../includes/_unified_header.php';
$current_user = $me;
include __DIR__ . '/_unified_sidebar.php';
?>
<main class="u-main">
  <div class="u-topbar u-fade-in">
    <div class="u-topbar-left">
      <div class="u-topbar-title">
        <span class="u-page-icon" style="background:linear-gradient(135deg,#0ea5e9,#14b8a6)"><i class="fas fa-comment-medical"></i></span>
        إدارة الاستشارات الطبية
      </div>
      <div class="u-topbar-subtitle">متابعة الطلبات الطبية والردود وحالات القبول والرفض.</div>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
    <div class="u-card p-4"><div class="text-muted text-xs font-bold">جديدة</div><div class="text-3xl font-black text-blue-600"><?= number_format($stats['new']) ?></div></div>
    <div class="u-card p-4"><div class="text-muted text-xs font-bold">قيد المتابعة</div><div class="text-3xl font-black text-amber-600"><?= number_format($stats['active']) ?></div></div>
    <div class="u-card p-4"><div class="text-muted text-xs font-bold">مكتملة</div><div class="text-3xl font-black text-emerald-600"><?= number_format($stats['done']) ?></div></div>
  </div>

    <!-- شريط الفلترة والبحث المتقدم (Premium) -->
    <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
        <form method="GET" class="flex-1 flex flex-col md:flex-row gap-2">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-search"></i>
                </div>
                <input type="text" name="q" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث برقم الاستشارة، الموضوع، اسم المستخدم..." value="<?= e($q) ?>">
            </div>

            <div class="w-full md:w-48 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-signal"></i>
                </div>
                <select name="status" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="">كل الحالات</option>
                    <?php foreach (['new'=>'جديدة','under_review'=>'قيد المراجعة','accepted'=>'مقبولة','rejected'=>'مرفوضة','in_progress'=>'قيد المتابعة','completed'=>'مكتملة','closed'=>'مغلقة'] as $k=>$v): ?>
                        <option value="<?= e($k) ?>" <?= $status===$k?'selected':'' ?>><?= e($v) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                <i class="fas fa-filter"></i>
                <span>تصفية</span>
            </button>
            <?php if ($q || $status !== ''): ?>
                <a href="<?= SITE_ROOT ?>/admin/consultations.php" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                    <i class="fas fa-undo"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

  <div class="u-card overflow-hidden">
    <div class="u-table-wrap">
      <table class="u-table">
        <thead><tr><th>#</th><th>الموضوع</th><th>المستخدم</th><th>الوجهة</th><th>الحالة</th><th>التاريخ</th><th>إجراء</th></tr></thead>
        <tbody>
          <?php foreach ($consultations as $c): ?>
            <tr>
              <td class="font-bold">#<?= (int)$c['id'] ?></td>
              <td><div class="font-bold"><?= e($c['subject']) ?></div><div class="text-muted text-xs"><?= e($c['specialty_name'] ?: 'عام') ?></div></td>
              <td><?= e($c['fullname']) ?></td>
              <td><?= e($c['doctor_name'] ?: $c['hospital_name'] ?: 'غير محدد') ?></td>
              <td><span class="u-badge u-badge-info"><?= e($c['status']) ?></span></td>
              <td class="text-muted text-xs"><?= e(format_date_ar($c['updated_at'])) ?></td>
              <td><button onclick="openConsultation(<?= (int)$c['id'] ?>)" class="u-btn u-btn-sm u-btn-primary"><i class="fas fa-eye"></i> فتح</button></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$consultations): ?><tr><td colspan="7" style="text-align:center;padding:40px;color:var(--admin-muted);">لا توجد استشارات مطابقة</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<div id="consultationModal" class="u-modal-backdrop hidden">
  <div class="u-modal-card max-w-4xl h-[82vh] flex flex-col">
    <div class="u-modal-header flex justify-between items-center">
      <div class="u-modal-title">استشارة #<span id="cm_id"></span> - <span id="cm_subject"></span></div>
      <div class="flex items-center gap-2">
        <select id="cm_status" class="u-select" onchange="changeConsultationStatus()" style="height:32px;padding:2px 8px;">
          <option value="new">جديدة</option><option value="under_review">قيد المراجعة</option><option value="accepted">مقبولة</option><option value="rejected">مرفوضة</option><option value="in_progress">قيد المتابعة</option><option value="completed">مكتملة</option><option value="closed">مغلقة</option>
        </select>
        <button onclick="closeConsultationModal()" class="u-modal-close"><i class="fas fa-times"></i></button>
      </div>
    </div>
    <div id="cm_chat" class="u-modal-body flex-1 overflow-y-auto bg-gray-50 dark:bg-dark-bg p-4 flex flex-col gap-4"></div>
    <form onsubmit="replyConsultation(event)" class="p-4 border-t dark:border-dark-border bg-white dark:bg-dark-card flex gap-2">
      <input type="hidden" id="cm_current_id">
      <input id="cm_reply" class="u-input flex-1" placeholder="اكتب الرد الطبي أو الإداري..." required>
      <label class="u-btn u-btn-secondary mb-0" style="align-self:center;">
        <i class="fas fa-paperclip"></i>
        <input id="cm_attachment" type="file" name="attachment" class="hidden" accept="image/*,.pdf,audio/mpeg,audio/wav,video/mp4">
      </label>
      <button class="u-btn u-btn-primary" type="submit"><i class="fas fa-paper-plane"></i> إرسال</button>
    </form>
  </div>
</div>

<script>
async function consultationApi(data) {
  const fd = new FormData();
  fd.append('_csrf', window.CSRF_TOKEN);
  for (const [k, v] of Object.entries(data)) fd.append(k, v);
  const attachmentInput = document.getElementById('cm_attachment');
  if (attachmentInput && attachmentInput.files.length > 0) {
    fd.append('attachment', attachmentInput.files[0]);
  }
  const res = await fetch('', { method: 'POST', body: fd });
  return res.json();
}
function escHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[ch]));
}
function closeConsultationModal() {
  const modal = document.getElementById('consultationModal');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}
async function openConsultation(id) {
  const res = await consultationApi({ op: 'get', id });
  if (res.error) return window.notify(res.error, false);
  document.getElementById('cm_id').textContent = res.consultation.id;
  document.getElementById('cm_subject').textContent = res.consultation.subject;
  document.getElementById('cm_status').value = res.consultation.status;
  document.getElementById('cm_current_id').value = res.consultation.id;
  document.getElementById('cm_attachment').value = '';
  const chat = document.getElementById('cm_chat');
  chat.innerHTML = res.messages.map(m => {
    const provider = parseInt(m.is_provider_reply) === 1;
    const attachmentHtml = m.attachment_path ? `
      <div class="mt-3 text-xs text-white/80">
        <a href="${window.SITE_ROOT}/api/serve_file.php?file=${encodeURIComponent(m.attachment_path.replace(/^\//, ''))}" target="_blank" class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-2 text-white hover:bg-white/20 transition">
          <i class="fas fa-paperclip"></i> ${escHtml(m.attachment_type ? m.attachment_type : 'مرفق')}
        </a>
      </div>` : '';
    return `<div class="p-4 rounded-2xl ${provider ? 'self-end bg-blue-600 text-white' : 'self-start bg-white dark:bg-dark-card border dark:border-dark-border text-slate-900'} max-w-[82%] shadow-sm">
      <div class="text-[10px] font-bold opacity-70 mb-2">${escHtml(m.fullname)} · ${escHtml(m.created_at)}</div>
      <div class="text-sm whitespace-pre-wrap leading-relaxed">${escHtml(m.message)}</div>${attachmentHtml}
    </div>`;
  }).join('');
  const modal = document.getElementById('consultationModal');
  modal.classList.remove('hidden');
  modal.classList.add('flex');
  setTimeout(() => chat.scrollTop = chat.scrollHeight, 80);
}
async function replyConsultation(e) {
  e.preventDefault();
  const id = document.getElementById('cm_current_id').value;
  const message = document.getElementById('cm_reply').value;
  const res = await consultationApi({ op: 'reply', id, message });
  if (res.success) { document.getElementById('cm_reply').value = ''; openConsultation(id); }
  else window.notify(res.error || 'فشل الإرسال', false);
}
async function changeConsultationStatus() {
  const id = document.getElementById('cm_current_id').value;
  const status = document.getElementById('cm_status').value;
  const res = await consultationApi({ op: 'status', id, status });
  if (res.success) window.notify('تم تحديث الحالة');
  else window.notify(res.error || 'فشل التحديث', false);
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
