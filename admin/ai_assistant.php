<?php
/**
 * ============================================================
 *  Admin → إعدادات المساعد الطبي الذكي
 *  - تشغيل/إيقاف
 *  - الشخصية، الرسالة الترحيبية، تعليمات النموذج
 *  - الذاكرة، الحدود اليومية، الموضع، اللون
 * ============================================================
 */

$page_title = 'المساعد الذكي - إعدادات';
$page_key   = 'admin.ai_assistant';

require_once __DIR__ . '/../includes/_unified_header.php';
require_once __DIR__ . '/../includes/ai/Assistant.php';

$me = rbac_protect_page('admin.ai_assistant', 'view');
$can_edit = rbac_can($me, 'admin.ai_assistant', 'edit') || rbac_can($me, 'admin.ai_assistant', 'manage');

$message = null;
$message_type = 'success';

// حفظ التعديلات
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit) {
    if (!csrf_check()) {
        $message = 'CSRF token غير صالح.'; $message_type = 'error';
    } else {
        try {
            $data = [
                'is_enabled'           => isset($_POST['is_enabled']) ? 1 : 0,
                'is_public_visible'    => isset($_POST['is_public_visible']) ? 1 : 0,
                'bot_name'             => trim($_POST['bot_name'] ?? 'المساعد الطبي اليمني'),
                'welcome_message'      => trim($_POST['welcome_message'] ?? ''),
                'system_prompt'        => trim($_POST['system_prompt'] ?? ''),
                'default_provider'     => trim($_POST['default_provider'] ?? 'gemini'),
                'default_model'        => trim($_POST['default_model'] ?? 'gemini-2.5-flash-lite'),
                'memory_enabled'       => isset($_POST['memory_enabled']) ? 1 : 0,
                'memory_max_messages'  => max(2, min(100, (int)($_POST['memory_max_messages'] ?? 30))),
                'daily_limit_per_user' => max(1, min(10000, (int)($_POST['daily_limit_per_user'] ?? 100))),
                'daily_limit_per_ip'   => max(1, min(10000, (int)($_POST['daily_limit_per_ip'] ?? 50))),
                'position'             => in_array($_POST['position'] ?? 'left', ['left','right'], true) ? $_POST['position'] : 'left',
                'theme_color'          => preg_match('/^#[0-9a-f]{6}$/i', $_POST['theme_color'] ?? '') ? $_POST['theme_color'] : '#0ea5e9',
            ];
            AIAssistant::saveSettings($data, $me['id']);
            log_activity($me['id'], 'ai_settings_update', 'ai', 1,
                'تحديث إعدادات المساعد الذكي', null, $data);
            $message = '✅ تم حفظ الإعدادات بنجاح.';
        } catch (Throwable $e) {
            $message = 'خطأ: ' . $e->getMessage(); $message_type = 'error';
        }
    }
}

$s = AIAssistant::settings();
$providers = DB::all("SELECT provider_key, display_name, is_active FROM ai_providers ORDER BY priority");

// إحصائيات سريعة
$stats = [
    'conversations' => (int)DB::scalar("SELECT COUNT(*) FROM ai_conversations WHERE is_deleted=0"),
    'messages'      => (int)DB::scalar("SELECT COUNT(*) FROM ai_messages"),
    'today'         => (int)DB::scalar("SELECT COUNT(*) FROM ai_messages WHERE DATE(created_at) = CURDATE()"),
    'tokens'        => (int)DB::scalar("SELECT COALESCE(SUM(total_tokens),0) FROM ai_conversations"),
];
?>

<?php $current_user = $me; include __DIR__ . '/_unified_sidebar.php'; ?>

<main class="u-main">

  <div class="u-topbar u-fade-in">
    <div class="u-topbar-left">
      <div class="u-topbar-title">
        <span class="u-page-icon" style="background:linear-gradient(135deg,#0ea5e9,#8b5cf6)">
          <i class="fas fa-robot"></i>
        </span>
        المساعد الطبي الذكي
      </div>
      <div class="u-topbar-subtitle">إعدادات الشخصية، الذاكرة، الحدود، والمظهر</div>
    </div>
    <div class="u-topbar-actions">
      <button class="u-theme-toggle" onclick="toggleTheme()" title="تبديل الوضع">
          <i class="fas fa-moon" id="theme-icon"></i>
      </button>
      <a href="<?= SITE_ROOT ?>/admin/ai_providers.php"   class="u-btn bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 border-0 u-btn-sm"
         data-rbac="admin.ai_providers::main::view">
        <i class="fas fa-plug text-purple-500"></i> مزودو الـ AI
      </a>
      <a href="<?= SITE_ROOT ?>/admin/ai_conversations.php" class="u-btn bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 border-0 u-btn-sm"
         data-rbac="admin.ai_conversations::main::view">
        <i class="fas fa-comments text-sky-500"></i> المحادثات
      </a>
    </div>
  </div>

  <?php if ($message): ?>
    <div class="u-alert <?= $message_type === 'error' ? 'u-alert-danger bg-rose-50 text-rose-700 border-rose-200' : 'u-alert-success bg-emerald-50 text-emerald-700 border-emerald-200' ?> u-mb-6 u-scale-in flex items-center gap-2">
      <i class="fas <?= $message_type === 'error' ? 'fa-exclamation-triangle' : 'fa-check-circle' ?>"></i> <?= e($message) ?>
    </div>
  <?php endif; ?>

  <!-- Stats -->
  <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8 u-fade-in">
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-sky-500/10 text-sky-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-comments"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">المحادثات</div>
          <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['conversations']) ?></div>
        </div>
      </div>
    </div>
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-purple-500/10 text-purple-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-message"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي الرسائل</div>
          <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['messages']) ?></div>
        </div>
      </div>
    </div>
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-emerald-500/10 text-emerald-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-bolt"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">رسائل اليوم</div>
          <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['today']) ?></div>
        </div>
      </div>
    </div>
    <div class="u-card overflow-hidden">
      <div class="u-card-body p-5 flex items-center gap-4">
        <div class="w-12 h-12 rounded-xl bg-amber-500/10 text-amber-500 flex items-center justify-center text-xl shrink-0"><i class="fas fa-microchip"></i></div>
        <div>
          <div class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400 tracking-wider">إجمالي التوكنات</div>
          <div class="text-2xl font-black text-slate-800 dark:text-white"><?= number_format($stats['tokens']) ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Settings form with Tabs -->
  <form method="POST" class="u-card u-mb-8 u-fade-in shadow-lg border-0 overflow-hidden" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

    <div class="u-card-header bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 p-0">
        <div class="flex overflow-x-auto hide-scrollbar" id="settings-tabs">
            <button type="button" class="tab-btn active px-6 py-4 text-sm font-bold border-b-2 border-sky-500 text-sky-600 dark:text-sky-400 whitespace-nowrap transition-colors" data-target="tab-general">
                <i class="fas fa-sliders mr-2"></i> الإعدادات العامة
            </button>
            <button type="button" class="tab-btn px-6 py-4 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 whitespace-nowrap transition-colors" data-target="tab-behavior">
                <i class="fas fa-brain mr-2"></i> الشخصية والرسائل
            </button>
            <button type="button" class="tab-btn px-6 py-4 text-sm font-bold border-b-2 border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 whitespace-nowrap transition-colors" data-target="tab-appearance">
                <i class="fas fa-paint-brush mr-2"></i> المظهر والحدود
            </button>
        </div>
    </div>

    <!-- TAB 1: General -->
    <div id="tab-general" class="tab-pane block p-6">
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        
        <label class="u-toggle">
          <input type="checkbox" name="is_enabled" <?= $s['is_enabled'] ? 'checked' : '' ?> <?= !$can_edit ? 'disabled' : '' ?>>
          <span class="u-toggle-slider"></span>
          <span class="u-toggle-text">
            <strong>تفعيل المساعد الذكي</strong>
            <small>تشغيل وعرض المساعد في الموقع</small>
          </span>
        </label>

        <label class="u-toggle">
          <input type="checkbox" name="is_public_visible" <?= $s['is_public_visible'] ? 'checked' : '' ?> <?= !$can_edit ? 'disabled' : '' ?>>
          <span class="u-toggle-slider"></span>
          <span class="u-toggle-text">
            <strong>متاح للزوار (Public)</strong>
            <small>السماح للزوار غير المسجلين بالاستخدام</small>
          </span>
        </label>

        <label class="u-toggle">
          <input type="checkbox" name="memory_enabled" <?= $s['memory_enabled'] ? 'checked' : '' ?> <?= !$can_edit ? 'disabled' : '' ?>>
          <span class="u-toggle-slider"></span>
          <span class="u-toggle-text">
            <strong>تفعيل الذاكرة السياقية</strong>
            <small>تذكّر سياق الرسائل السابقة</small>
          </span>
        </label>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">الاسم المعروض للمساعد</label>
          <input type="text" name="bot_name" class="u-input w-full bg-slate-50 dark:bg-slate-800/50"
                 value="<?= e($s['bot_name']) ?>"
                 <?= !$can_edit ? 'readonly' : '' ?>>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">المزود الافتراضي للذكاء الاصطناعي</label>
          <select name="default_provider" class="u-input w-full bg-slate-50 dark:bg-slate-800/50" <?= !$can_edit ? 'disabled' : '' ?>>
            <?php foreach ($providers as $p): ?>
              <option value="<?= e($p['provider_key']) ?>" <?= $s['default_provider']===$p['provider_key']?'selected':'' ?>
                <?= !$p['is_active'] ? 'disabled' : '' ?>>
                <?= e($p['display_name']) ?> <?= !$p['is_active'] ? '(معطّل)' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">النموذج (Model) الافتراضي</label>
          <select name="default_model" class="u-input w-full bg-slate-50 dark:bg-slate-800/50" <?= !$can_edit ? 'disabled' : '' ?>>
            <optgroup label="نماذج Google Gemini">
              <option value="gemini-2.5-flash" <?= $s['default_model'] === 'gemini-2.5-flash' ? 'selected' : '' ?>>Gemini 2.5 Flash</option>
              <option value="gemini-2.0-flash" <?= $s['default_model'] === 'gemini-2.0-flash' ? 'selected' : '' ?>>Gemini 2.0 Flash</option>
              <option value="gemini-flash-latest" <?= $s['default_model'] === 'gemini-flash-latest' ? 'selected' : '' ?>>Gemini 1.5 Flash</option>
              <option value="gemini-2.5-flash-lite" <?= $s['default_model'] === 'gemini-2.5-flash-lite' ? 'selected' : '' ?>>Gemini 2.5 Flash Lite</option>
              <option value="gemini-2.0-flash-lite" <?= $s['default_model'] === 'gemini-2.0-flash-lite' ? 'selected' : '' ?>>Gemini 2.0 Flash Lite</option>
            </optgroup>
          </select>
        </div>

      </div>
    </div>
    
    <!-- TAB 2: Behavior -->
    <div id="tab-behavior" class="tab-pane hidden p-6">
      <div class="grid grid-cols-1 gap-6">
        <div>
          <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">رسالة الترحيب الأولى</label>
          <textarea name="welcome_message" rows="3" class="u-input w-full bg-slate-50 dark:bg-slate-800/50" <?= !$can_edit ? 'readonly' : '' ?>><?= e($s['welcome_message']) ?></textarea>
          <p class="text-[11px] text-slate-500 mt-1"><i class="fas fa-info-circle"></i> هذه الرسالة تظهر للمستخدم فور فتح نافذة الدردشة لأول مرة لبدء المحادثة.</p>
        </div>
        
        <div>
          <label class="block text-sm font-bold text-slate-700 dark:text-slate-300 mb-2">تعليمات النظام (System Prompt)</label>
          <textarea name="system_prompt" rows="8" class="u-input w-full font-mono text-sm leading-relaxed bg-slate-50 dark:bg-slate-800/50 border-sky-200 focus:border-sky-500 focus:ring-sky-500/20" <?= !$can_edit ? 'readonly' : '' ?>><?= e($s['system_prompt']) ?></textarea>
          <p class="text-[11px] text-slate-500 mt-1"><i class="fas fa-info-circle"></i> هذه التعليمات تُرسل للذكاء الاصطناعي في الخلفية لتعطيه شخصيته وقيوده، ولن يراها المستخدم إطلاقاً.</p>
        </div>
      </div>
    </div>
    
    <!-- TAB 3: Appearance & Limits -->
    <div id="tab-appearance" class="tab-pane hidden p-6">
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        
        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">عدد الرسائل المحفوظة بالذاكرة</label>
          <input type="number" min="2" max="100" name="memory_max_messages" class="u-input w-full text-center bg-slate-50 dark:bg-slate-800/50"
                 value="<?= (int)$s['memory_max_messages'] ?>"
                 <?= !$can_edit ? 'readonly' : '' ?>>
          <p class="text-[10px] text-slate-500 mt-1">يحدد عمق سياق المحادثة.</p>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">الحد اليومي للرسائل (مستخدمين)</label>
          <input type="number" min="1" max="10000" name="daily_limit_per_user" class="u-input w-full text-center bg-slate-50 dark:bg-slate-800/50"
                 value="<?= (int)$s['daily_limit_per_user'] ?>"
                 <?= !$can_edit ? 'readonly' : '' ?>>
          <p class="text-[10px] text-slate-500 mt-1">للمستخدم المسجل.</p>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">الحد اليومي للرسائل (IP/زوار)</label>
          <input type="number" min="1" max="10000" name="daily_limit_per_ip" class="u-input w-full text-center bg-slate-50 dark:bg-slate-800/50"
                 value="<?= (int)$s['daily_limit_per_ip'] ?>"
                 <?= !$can_edit ? 'readonly' : '' ?>>
          <p class="text-[10px] text-slate-500 mt-1">للزائر غير المسجل.</p>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">موضع البوت في الشاشة</label>
          <select name="position" class="u-input w-full bg-slate-50 dark:bg-slate-800/50" <?= !$can_edit ? 'disabled' : '' ?>>
            <option value="left"  <?= $s['position']==='left'?'selected':''  ?>>يسار الشاشة (موصى به عربيًا)</option>
            <option value="right" <?= $s['position']==='right'?'selected':'' ?>>يمين الشاشة</option>
          </select>
        </div>
        
        <div class="col-span-1 md:col-span-2 lg:col-span-4 mt-4">
          <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5">اللون الرئيسي للواجهة (Theme Color)</label>
          <div class="flex items-center gap-4">
            <input type="color" name="theme_color" class="w-14 h-14 p-1 rounded cursor-pointer border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800"
                   value="<?= e($s['theme_color']) ?>"
                   <?= !$can_edit ? 'disabled' : '' ?>>
            <div class="text-[11px] text-slate-500">
                انقر على المربع لاختيار اللون. هذا اللون سينطبق على زر الشات، ورسائل المستخدم، والعناصر الأساسية في نافذة المحادثة.
            </div>
          </div>
        </div>

      </div>
    </div>

    <?php if ($can_edit): ?>
    <div class="p-6 bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between">
      <button type="submit" class="u-btn u-btn-primary shadow-sm hover:shadow px-8">
        <i class="fas fa-save mr-2"></i> حفظ الإعدادات بالكامل
      </button>
      <span class="text-xs text-slate-400 font-bold"><i class="fas fa-info-circle"></i> سيتم تطبيق التغييرات فوراً على جميع المستخدمين.</span>
    </div>
    <?php endif; ?>
  </form>

</main>

<style>
.u-toggle {
  display: flex; align-items: center; gap: 12px;
  padding: 14px 16px; border-radius: 12px;
  border: 1px solid var(--admin-border);
  background: var(--admin-card);
  cursor: pointer;
  transition: all 0.2s ease;
}
.u-toggle:hover {
    border-color: #0ea5e9;
    box-shadow: 0 4px 12px rgba(14, 165, 233, 0.05);
}
.u-toggle input { display: none; }
.u-toggle-slider {
  width: 44px; height: 24px; border-radius: 24px;
  background: #cbd5e1; position: relative;
  flex-shrink: 0; transition: background .3s;
}
.dark .u-toggle-slider { background: #475569; }
.u-toggle-slider::before {
  content: ''; position: absolute;
  top: 2px; right: 2px;
  width: 20px; height: 20px; border-radius: 50%;
  background: #fff; transition: transform .3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 2px 4px rgba(0,0,0,.18);
}
.u-toggle input:checked + .u-toggle-slider { background: #10b981; }
.u-toggle input:checked + .u-toggle-slider::before { transform: translateX(-20px); }
.u-toggle-text strong { display: block; font-size: 13px; color: var(--admin-text); }
.u-toggle-text small  { color: var(--admin-muted); font-size: 11px; margin-top:2px; display:block; }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // Tabs logic
    const tabs = document.querySelectorAll('.tab-btn');
    const panes = document.querySelectorAll('.tab-pane');

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            // Remove active classes
            tabs.forEach(t => {
                t.classList.remove('active', 'border-sky-500', 'text-sky-600', 'dark:text-sky-400');
                t.classList.add('border-transparent', 'text-slate-500');
            });
            panes.forEach(p => {
                p.classList.add('hidden');
                p.classList.remove('block');
            });

            // Add active classes to clicked tab
            tab.classList.add('active', 'border-sky-500', 'text-sky-600', 'dark:text-sky-400');
            tab.classList.remove('border-transparent', 'text-slate-500');
            
            // Show target pane
            const target = document.getElementById(tab.dataset.target);
            if (target) {
                target.classList.remove('hidden');
                target.classList.add('block');
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/_unified_footer.php'; ?>
