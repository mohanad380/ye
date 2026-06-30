<?php
/**
 * ============================================================
 *  Admin → محادثات المساعد الذكي (Memory Browser)
 *  - عرض كل المحادثات (للمشرفين)
 *  - تفاصيل محادثة + رسائلها
 *  - حذف، أرشفة، تنظيف
 * ============================================================
 */

$page_title = 'محادثات المساعد';
$page_key   = 'admin.ai_conversations';

require_once __DIR__ . '/../includes/_unified_header.php';

$me = rbac_protect_page('admin.ai_conversations', 'view');
$can_delete = rbac_can($me, 'admin.ai_conversations', 'delete') || rbac_can($me, 'admin.ai_conversations', 'manage');

$message = null;

// AJAX actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_delete) {
    if (!csrf_check()) {
        $message = 'CSRF token غير صالح';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                DB::exec("UPDATE ai_conversations SET is_deleted=1 WHERE id=?", [$id]);
                log_activity($me['id'], 'ai_conv_delete', 'ai_conversations', $id, "حذف محادثة #{$id}");
                $message = '✅ تم الحذف';
            }
        } elseif ($action === 'purge_old') {
            // حذف المحادثات الأقدم من 90 يوماً
            $r = DB::exec("UPDATE ai_conversations SET is_deleted=1
                          WHERE updated_at < DATE_SUB(NOW(), INTERVAL 90 DAY) AND is_deleted=0");
            log_activity($me['id'], 'ai_conv_purge', 'ai_conversations', null, "تنظيف {$r['rowCount']} محادثة قديمة");
            $message = "✅ تم تنظيف {$r['rowCount']} محادثة قديمة";
        }
    }
}

// pagination
$page  = max(1, (int)($_GET['p'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

$search = trim($_GET['q'] ?? '');
$filter_provider = $_GET['f_provider'] ?? 'all';
$filter_date = $_GET['f_date'] ?? 'all';

$where = "c.is_deleted=0";
$params = [];
if ($search !== '') {
    $where .= " AND (c.title LIKE ? OR u.fullname LIKE ? OR u.email LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($filter_provider !== 'all') {
    $where .= " AND c.last_provider = ?";
    $params[] = $filter_provider;
}
if ($filter_date === 'today') {
    $where .= " AND DATE(c.updated_at) = CURDATE()";
} elseif ($filter_date === 'week') {
    $where .= " AND c.updated_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
} elseif ($filter_date === 'month') {
    $where .= " AND c.updated_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
}

$total = (int) DB::scalar("SELECT COUNT(*) FROM ai_conversations c LEFT JOIN users u ON u.id=c.user_id WHERE $where", $params);

// إحصائيات عامة
$global_stats = [
    'total'    => (int) DB::scalar("SELECT COUNT(*) FROM ai_conversations WHERE is_deleted=0"),
    'today'    => (int) DB::scalar("SELECT COUNT(*) FROM ai_conversations WHERE DATE(created_at) = CURDATE() AND is_deleted=0"),
    'messages' => (int) DB::scalar("SELECT COALESCE(SUM(messages_count),0) FROM ai_conversations WHERE is_deleted=0"),
    'tokens'   => (int) DB::scalar("SELECT COALESCE(SUM(total_tokens),0) FROM ai_conversations WHERE is_deleted=0"),
];

$rows = DB::all("
    SELECT c.id, c.title, c.messages_count, c.total_tokens,
           c.last_provider, c.last_model, c.created_at, c.updated_at,
           c.user_id, u.avatar AS user_avatar,
           COALESCE(NULLIF(u.fullname,''), u.email, IF(c.user_id IS NULL OR c.user_id = 0, 'زائر غير مسجل', 'مستخدم مسجل')) AS user_name
    FROM ai_conversations c
    LEFT JOIN users u ON u.id = c.user_id
    WHERE $where
    ORDER BY c.updated_at DESC
    LIMIT $limit OFFSET $offset
", $params);

$pages = max(1, (int) ceil($total / $limit));

// مشاهدة محادثة محددة
$view_id = (int) ($_GET['view'] ?? 0);
$view_conv = null; $view_messages = [];
if ($view_id > 0) {
    $view_conv = DB::row("
        SELECT c.*, u.avatar AS user_avatar,
               COALESCE(NULLIF(u.fullname,''), u.email, IF(c.user_id IS NULL OR c.user_id = 0, 'زائر غير مسجل', 'مستخدم مسجل')) AS user_name
        FROM ai_conversations c LEFT JOIN users u ON u.id=c.user_id
        WHERE c.id=? AND c.is_deleted=0
    ", [$view_id]);
    if ($view_conv) {
        $view_messages = DB::all("SELECT * FROM ai_messages WHERE conversation_id=? ORDER BY id ASC", [$view_id]);
    }
}
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">

  <div class="u-topbar u-fade-in">
    <div class="u-topbar-left">
      <div class="u-topbar-title">
        <span class="u-page-icon" style="background:linear-gradient(135deg,#10b981,#0ea5e9)">
          <i class="fas fa-comments"></i>
        </span>
        محادثات المساعد الذكي
      </div>
      <div class="u-topbar-subtitle">إجمالي: <?= number_format($total) ?> محادثة</div>
    </div>
    <div class="u-topbar-actions">
      <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
          <i class="fas fa-moon" id="theme-icon"></i>
      </button>
      <a href="<?= SITE_ROOT ?>/admin/ai_assistant.php" class="u-btn u-btn-secondary u-btn-sm">
        <i class="fas fa-cog"></i> إعدادات المساعد
      </a>
      <?php if ($can_delete): ?>
      <form method="POST" style="display:inline;" onsubmit="return confirm('حذف كل المحادثات الأقدم من 90 يوماً؟')">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="purge_old">
        <button type="submit" class="u-btn u-btn-danger u-btn-sm">
          <i class="fas fa-broom"></i> تنظيف القديمة
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($message): ?>
    <div class="u-alert u-alert-success u-mb-4 u-scale-in flex gap-2 items-center"><i class="fas fa-check-circle"></i> <?= e($message) ?></div>
  <?php endif; ?>

  <?php if (!$view_conv): ?>
  <!-- Stats Cards -->
  <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 u-fade-in">
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-sky-500/10 text-sky-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-comments"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي المحادثات</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($global_stats['total']) ?></div>
              </div>
          </div>
      </div>
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-calendar-day"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">محادثات اليوم</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($global_stats['today']) ?></div>
              </div>
          </div>
      </div>
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-purple-500/10 text-purple-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-envelope-open-text"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي الرسائل</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($global_stats['messages']) ?></div>
              </div>
          </div>
      </div>
      <div class="u-card overflow-hidden">
          <div class="u-card-body p-5 flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-coins"></i></div>
              <div>
                  <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">استهلاك التوكنات</div>
                  <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($global_stats['tokens']) ?></div>
              </div>
          </div>
      </div>
  </div>
  <?php endif; ?>

  <?php if ($view_conv): ?>
    <!-- عرض محادثة محددة -->
    <div class="u-card u-mb-8 u-fade-in overflow-hidden shadow-lg border border-slate-200/60 dark:border-slate-800/60 rounded-2xl flex flex-col h-[75vh]">
      <div class="u-card-header bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center py-4 px-6">
        <div class="u-card-title flex items-center gap-3">
          <div class="w-10 h-10 rounded-full bg-sky-100 dark:bg-sky-900/40 flex items-center justify-center text-sky-600">
            <i class="fas fa-robot text-xl"></i>
          </div>
          <div>
            <div class="font-black text-slate-800 dark:text-white">المحادثة #<?= (int)$view_conv['id'] ?></div>
            <div class="text-xs text-slate-500 mt-1"><?= e($view_conv['title'] ?? 'بلا عنوان') ?></div>
          </div>
        </div>
        <a href="<?= SITE_ROOT ?>/admin/ai_conversations.php" class="u-btn u-btn-secondary u-btn-sm shadow-sm hover:shadow">
          <i class="fas fa-arrow-right"></i> عودة للقائمة
        </a>
      </div>
      
      <!-- شريط معلومات المحادثة -->
      <div class="bg-white dark:bg-slate-50 py-3.5 px-6 flex flex-wrap gap-x-6 gap-y-3 text-xs font-bold text-slate-600 dark:text-slate-700 border-b border-slate-200/80 dark:border-slate-200/80">
        <div class="flex items-center gap-2" title="صاحب المحادثة">
          <div class="w-6 h-6 rounded-full overflow-hidden flex items-center justify-center bg-slate-100 dark:bg-slate-200 text-slate-500 dark:text-slate-600 border border-slate-200 dark:border-slate-300 shadow-sm">
          <?php if (!empty($view_conv['user_avatar'])): ?>
            <img src="<?= upload_url($view_conv['user_avatar']) ?>" class="w-full h-full object-cover">
          <?php else: ?>
            <i class="fas <?= $view_conv['user_id'] ? 'fa-user text-emerald-500' : 'fa-user-secret text-slate-400 dark:text-slate-500' ?> text-[10px]"></i>
          <?php endif; ?>
          </div>
          <span class="<?= $view_conv['user_id'] ? 'text-emerald-600 dark:text-emerald-700' : '' ?>"><?= e($view_conv['user_name']) ?></span>
          <?= $view_conv['user_id'] ? '<i class="fas fa-check-circle text-emerald-500 text-[10px]" title="مستخدم مسجل"></i>' : '' ?>
        </div>
        <div class="flex items-center gap-2" title="عنوان IP"><i class="fas fa-network-wired text-slate-400 dark:text-slate-500 text-sm"></i> <?= e($view_conv['ip_address'] ?? '—') ?></div>
        <div class="flex items-center gap-2" title="المزود والنموذج"><i class="fas fa-microchip text-purple-500 text-sm"></i> <?= e($view_conv['last_provider'] ?? '—') ?> <span class="opacity-50 mx-1">/</span> <span class="font-bold text-[10px] bg-purple-50 text-purple-600 border border-purple-200 dark:bg-purple-100 dark:border-purple-300 dark:text-purple-700 px-2 py-0.5 rounded"><?= e($view_conv['last_model'] ?? '—') ?></span></div>
        <div class="flex items-center gap-2" title="تاريخ الإنشاء"><i class="fas fa-calendar-alt text-amber-500 text-sm"></i> <span dir="ltr"><?= e(format_date($view_conv['created_at'])) ?></span></div>
        <div class="flex items-center gap-2" title="عدد الرسائل"><i class="fas fa-envelope-open-text text-emerald-500 text-sm"></i> <?= (int)$view_conv['messages_count'] ?> رسالة</div>
        <div class="flex items-center gap-2" title="إجمالي التوكنز المستهلكة"><i class="fas fa-coins text-yellow-500 text-sm"></i> <?= number_format($view_conv['total_tokens']) ?> توكن</div>
      </div>
      
      <!-- منطقة المحادثة (الدردشة) -->
      <div class="u-card-body flex-1 overflow-y-auto bg-slate-50 dark:bg-slate-900 p-6 flex flex-col gap-4" style="scroll-behavior: smooth;">
        <?php foreach ($view_messages as $m): ?>
          <?php 
            $role = $m['role']; 
            $isUser = $role === 'user';
            $isSystem = $role === 'system';
            
            $align = $isUser ? 'self-end flex-row-reverse' : 'self-start';
            $bg = $isUser ? 'bg-blue-500 text-white' : 'bg-[#f8fafc] dark:bg-[#f1f5f9] text-[#1e293b] dark:text-[#0f172a] border border-[#e2e8f0] dark:border-[#cbd5e1] shadow-sm';
            $radius = $isUser ? 'rounded-tl-none' : 'rounded-tr-none';
            $avatarBg = $isUser ? 'bg-blue-500 border border-blue-600 text-white' : ($isSystem ? 'bg-slate-700 border-slate-600 text-white' : 'bg-emerald-50 border border-emerald-100 dark:border-emerald-200 dark:bg-emerald-100 text-emerald-600 dark:text-emerald-700');
          ?>
          <div class="flex <?= $isUser ? 'justify-end' : 'justify-start' ?> group">
            <div class="flex <?= $isUser ? 'flex-row-reverse' : 'flex-row' ?> items-start gap-3 max-w-[80%]">
              
              <!-- الأفاتار -->
              <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 text-xs shadow-sm overflow-hidden <?= $avatarBg ?>">
                <?php if($isUser && !empty($view_conv['user_avatar'])): ?>
                    <img src="<?= upload_url($view_conv['user_avatar']) ?>" class="w-full h-full object-cover">
                <?php else: ?>
                    <i class="fas <?= $isUser ? ($view_conv['user_id'] ? 'fa-user' : 'fa-user-secret') : ($isSystem ? 'fa-cogs' : 'fa-robot') ?>"></i>
                <?php endif; ?>
              </div>
              
              <!-- فقاعة الرسالة -->
              <div class="p-4 rounded-2xl shadow-sm text-sm leading-relaxed <?= $bg ?> <?= $radius ?>">
                
                <!-- وقت ورول الرسالة -->
                <div class="text-[10px] font-bold mb-1 flex items-center gap-2 <?= $isUser ? 'text-blue-100 opacity-90' : 'text-slate-400 dark:text-slate-500' ?>">
                  <span><?= $isUser ? e($view_conv['user_name']) : ($isSystem ? 'النظام' : 'المساعد الذكي') ?></span>
                  <span class="opacity-50">&bull;</span>
                  <span dir="ltr"><?= date('h:i A', strtotime($m['created_at'])) ?></span>
                  <?php if(!$isUser && !$isSystem && !empty($m['provider'])): ?>
                    <span class="opacity-50">&bull;</span>
                    <span class="uppercase"><?= e($m['provider']) ?></span>
                  <?php endif; ?>
                </div>
                
                <!-- محتوى الرسالة -->
                <div class="whitespace-pre-wrap break-words leading-relaxed font-medium"><?= nl2br(e(preg_replace('/أصلح الخطأ$/ui', '', trim($m['content'])))) ?></div>
                
                <?php $msgTokens = ($m['tokens_in'] ?? 0) + ($m['tokens_out'] ?? 0); if ($msgTokens > 0): ?>
                <div class="text-[9px] font-bold mt-2 text-right opacity-70 flex justify-end gap-1 items-center">
                  <i class="fas fa-coins"></i> <?= number_format($msgTokens) ?> توكن
                </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        
        <?php if (empty($view_messages)): ?>
          <div class="flex-1 flex flex-col items-center justify-center text-slate-400 space-y-3">
            <div class="w-16 h-16 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-2xl"><i class="fas fa-inbox"></i></div>
            <div class="font-bold">المحادثة فارغة، لا توجد رسائل مسجلة!</div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>

    <!-- شريط الفلترة والبحث والتصفية المتقدمة -->
    <div class="bg-white dark:bg-slate-50 border border-slate-200 dark:border-slate-300 rounded-2xl p-2 mb-6 shadow-sm flex flex-col md:flex-row gap-2 u-fade-in">
        <form method="GET" id="filterForm" class="flex-1 flex flex-col md:flex-row gap-2">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-search"></i>
                </div>
                <input type="text" name="q" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800" placeholder="بحث بعنوان المحادثة أو اسم المستخدم..." value="<?= e($search) ?>" oninput="debounceFilter()">
            </div>
            
            <div class="w-full md:w-48 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-microchip"></i>
                </div>
                <select name="f_provider" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="all" <?= $filter_provider === 'all' ? 'selected' : '' ?>>كل المزودين</option>
                    <option value="openai" <?= $filter_provider === 'openai' ? 'selected' : '' ?>>OpenAI</option>
                    <option value="anthropic" <?= $filter_provider === 'anthropic' ? 'selected' : '' ?>>Anthropic</option>
                    <option value="gemini" <?= $filter_provider === 'gemini' ? 'selected' : '' ?>>Gemini</option>
                    <option value="local" <?= $filter_provider === 'local' ? 'selected' : '' ?>>Local</option>
                </select>
            </div>

            <div class="w-full md:w-48 relative">
                <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none text-slate-400 dark:text-slate-500">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <select name="f_date" class="w-full bg-slate-50 dark:bg-white border border-slate-200 dark:border-slate-300 rounded-xl pr-10 pl-4 py-3 text-sm focus:ring-2 focus:ring-sky-500 font-bold text-slate-700 dark:text-slate-800 appearance-none cursor-pointer" onchange="this.form.submit()">
                    <option value="all" <?= $filter_date === 'all' ? 'selected' : '' ?>>أي وقت</option>
                    <option value="today" <?= $filter_date === 'today' ? 'selected' : '' ?>>اليوم</option>
                    <option value="week" <?= $filter_date === 'week' ? 'selected' : '' ?>>آخر 7 أيام</option>
                    <option value="month" <?= $filter_date === 'month' ? 'selected' : '' ?>>آخر 30 يوم</option>
                </select>
            </div>

            <button type="submit" class="bg-gradient-to-r from-emerald-500 to-sky-500 hover:from-emerald-600 hover:to-sky-600 text-white px-6 py-3 rounded-xl font-bold shadow-md transition-all flex justify-center items-center gap-2">
                <i class="fas fa-filter"></i>
                <span>تصفية</span>
            </button>
            <?php if ($search || $filter_provider !== 'all' || $filter_date !== 'all'): ?>
                <a href="<?= SITE_ROOT ?>/admin/ai_conversations.php" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 px-4 py-3 rounded-xl font-bold transition-all flex justify-center items-center" title="إعادة تعيين">
                    <i class="fas fa-undo"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- سجل المحادثات (تصميم شبيه بسجل الأطباء) -->
    <div class="u-card u-fade-in overflow-hidden shadow-sm border border-slate-200/60 dark:border-slate-800/60 rounded-2xl">
        <div class="u-card-header flex justify-between items-center bg-slate-50 dark:bg-slate-800/80 border-b border-slate-100 dark:border-slate-800/50">
            <div class="u-card-title flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 dark:bg-emerald-900/40 text-emerald-500 flex items-center justify-center"><i class="fas fa-history"></i></div>
                سجل المحادثات
            </div>
            <span class="text-[9px] font-bold text-sky-600 dark:text-sky-400 bg-sky-50 dark:bg-sky-900/30 px-2.5 py-1 rounded-md border border-sky-100 dark:border-sky-800/50"><i class="fas fa-robot mr-1"></i> إجمالي: <?= number_format($total) ?> محادثة</span>
        </div>
        <div class="overflow-x-auto">
            <table class="u-table" id="conversationsTable">
                <thead>
                    <tr>
                        <th>المحادثة</th>
                        <th>المستخدم</th>
                        <th>إحصائيات الاستهلاك</th>
                        <th>المزود / النموذج</th>
                        <th>آخر تحديث</th>
                        <th style="text-align: left;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="6" class="p-8 text-center text-slate-500 font-bold">لا توجد محادثات تتطابق مع بحثك</td>
                        </tr>
                    <?php else: foreach ($rows as $r): ?>
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-850 transition">
                            <td>
                                <div style="display:flex;align-items:center;gap:12px;">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-sky-400 to-blue-500 text-white flex items-center justify-center text-sm shadow-md">
                                        <i class="fas fa-comments"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-slate-800 dark:text-white text-sm max-w-[220px] truncate" title="<?= e($r['title']) ?>"><?= e($r['title'] ?? 'محادثة بلا عنوان') ?></div>
                                        <div class="text-slate-400 dark:text-slate-500 text-[10px] mt-0.5 font-bold">محادثة #<?= (int)$r['id'] ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div class="w-8 h-8 rounded-full overflow-hidden flex items-center justify-center font-bold text-xs shadow-sm <?= $r['user_id'] ? 'bg-sky-100 text-sky-500' : 'bg-slate-100 text-slate-400 dark:bg-slate-200' ?>">
                                        <?php if (!empty($r['user_avatar'])): ?>
                                            <img src="<?= upload_url($r['user_avatar']) ?>" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <i class="fas <?= $r['user_id'] ? 'fa-user' : 'fa-user-secret text-slate-500' ?>"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="font-bold <?= $r['user_id'] ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-800 dark:text-slate-200' ?> text-sm flex items-center gap-1">
                                            <?= e($r['user_name'] ?? 'زائر غير مسجل') ?>
                                            <?= $r['user_id'] ? '<i class="fas fa-check-circle text-emerald-500 text-[10px]" title="مستخدم مسجل"></i>' : '' ?>
                                        </div>
                                        <div class="text-[10px] text-slate-400 dark:text-slate-500"><?= $r['user_id'] ? 'مستخدم مسجل بالمنصة' : 'زائر مؤقت' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="flex flex-col gap-1.5">
                                    <div>
                                        <span class="inline-flex items-center gap-1.5 text-[10px] font-bold text-white bg-emerald-500 dark:bg-emerald-600 px-2.5 py-1 rounded-md shadow-sm"><i class="fas fa-envelope-open-text opacity-80"></i> <?= (int)$r['messages_count'] ?> رسالة</span>
                                    </div>
                                    <div>
                                        <span class="inline-flex items-center gap-1.5 text-[10px] font-bold text-slate-700 dark:text-amber-300 bg-amber-100 dark:bg-amber-500/20 px-2.5 py-1 rounded-md shadow-sm"><i class="fas fa-coins opacity-80 text-amber-500"></i> <?= number_format($r['total_tokens']) ?> توكن</span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="flex flex-col">
                                    <span class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase"><i class="fas fa-microchip text-slate-400 mr-1"></i> <?= e($r['last_provider'] ?? 'غير معروف') ?></span>
                                    <span class="text-[10px] text-slate-500 mt-0.5 truncate max-w-[150px]" title="<?= e($r['last_model']) ?>"><?= e($r['last_model'] ?? '—') ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="text-xs text-slate-600 dark:text-slate-400 font-bold" dir="ltr"><?= date('Y-m-d', strtotime($r['updated_at'])) ?></div>
                                <div class="text-[10px] text-slate-400" dir="ltr"><?= date('h:i A', strtotime($r['updated_at'])) ?></div>
                            </td>
                            <td style="text-align: left;">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="?view=<?= (int)$r['id'] ?>" class="u-btn-icon" title="استعراض المحادثة" style="color: #3b82f6; background: rgba(59, 130, 246, 0.1); width: 32px; height: 32px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <?php if ($can_delete): ?>
                                        <form method="POST" class="inline" onsubmit="return confirm('هل أنت متأكد من حذف هذه المحادثة بالكامل؟ لا يمكن التراجع عن هذا الإجراء.')">
                                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                            <button class="u-btn-icon" title="حذف" style="color: #ef4444; background: rgba(239, 68, 68, 0.1); width: 32px; height: 32px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; border: none; cursor: pointer;">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
    <div style="text-align:center;margin-top:18px;display:flex;gap:6px;justify-content:center;flex-wrap:wrap;">
      <?php for ($i=1; $i<=$pages; $i++):
        if ($i > 1 && $i < $pages && abs($i - $page) > 2) {
          if ($i == 2 || $i == $pages-1) echo '<span style="padding:6px;">…</span>';
          continue;
        }
      ?>
        <a href="?p=<?= $i ?><?= $search ? '&q=' . urlencode($search) : '' ?>"
           class="u-btn <?= $i == $page ? 'u-btn-primary' : 'u-btn-secondary' ?> u-btn-sm"><?= $i ?></a>
      <?php endfor; ?>
    </div>
    <?php endif; ?>
  <?php endif; ?>
</main>

<script>
let filterTimeout;
function debounceFilter() {
    clearTimeout(filterTimeout);
    filterTimeout = setTimeout(() => {
        const form = document.getElementById('filterForm');
        const formData = new FormData(form);
        const params = new URLSearchParams();
        for (const [key, value] of formData.entries()) {
            if (value && value !== 'all') params.set(key, value);
        }
        window.location.search = params.toString();
    }, 800);
}
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
